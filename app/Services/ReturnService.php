<?php

namespace App\Services;

use App\Enums\ItemCondition;
use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use App\Enums\SaleStatus;
use App\Enums\StockReason;
use App\Exceptions\SaleRuleViolation;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReturnService
{
    public const DAYS = 7;

    public function __construct(private StockService $stock, private SaleService $sales, private CashShiftService $shifts) {}

    /** Quantity (thousandths of the sold unit) still returnable per sale item, counting waiting + approved returns. */
    public function remaining(Sale $sale): array
    {
        $taken = ReturnItem::query()
            ->whereIn('sale_item_id', $sale->items()->pluck('id'))
            ->whereHas('saleReturn', fn ($q) => $q->withoutGlobalScopes()->whereIn('status', [ReturnStatus::Waiting, ReturnStatus::Approved]))
            ->selectRaw('sale_item_id, sum(quantity) as qty')
            ->groupBy('sale_item_id')
            ->pluck('qty', 'sale_item_id');

        return $sale->items()->get()->mapWithKeys(fn ($i) => [$i->id => (int) $i->quantity - (int) ($taken[$i->id] ?? 0)])->all();
    }

    /** @param list<array{sale_item_id:int, qty:string, condition:string}> $items */
    public function request(Sale $sale, User $by, array $items, string $reason): SaleReturn
    {
        if (trim($reason) === '') {
            throw new SaleRuleViolation("Type the customer's reason for the return.");
        }
        if ($items === []) {
            throw new SaleRuleViolation('Pick at least one item to return.');
        }

        return DB::transaction(function () use ($sale, $by, $items, $reason) {
            $sale = Sale::withoutGlobalScopes()->lockForUpdate()->findOrFail($sale->id);
            if ($sale->status !== SaleStatus::Completed) {
                throw new SaleRuleViolation('This sale was voided, so it cannot be returned.');
            }
            if ($sale->sold_at->lt(now()->subDays(self::DAYS))) {
                throw new SaleRuleViolation('Returns are only accepted within '.self::DAYS.' days of the sale.');
            }

            $saleItems = $sale->items()->with('product:id,name')->get()->keyBy('id');
            $remaining = $this->remaining($sale);
            $rows = [];
            foreach ($items as $line) {
                $item = $saleItems[(int) ($line['sale_item_id'] ?? 0)] ?? throw new SaleRuleViolation('That item is not on this sale.');
                try {
                    $qty = Qty::fromInput((string) ($line['qty'] ?? ''));
                } catch (InvalidArgumentException $e) {
                    throw new SaleRuleViolation($e->getMessage());
                }
                if ($qty <= 0) {
                    continue;
                }
                if ($qty > $remaining[$item->id]) {
                    throw new SaleRuleViolation('Only '.Qty::format($remaining[$item->id])." left to return for {$item->product->name}.");
                }
                $remaining[$item->id] -= $qty;
                $condition = ItemCondition::tryFrom((string) ($line['condition'] ?? '')) ?? throw new SaleRuleViolation('Pick Good or Damaged for each item.');

                // share of the line, then share of the discount (two roundings keep the numbers small)
                $lineShare = intdiv(2 * (int) $item->line_total * $qty + (int) $item->quantity, 2 * (int) $item->quantity);
                $refund = $sale->subtotal > 0 ? intdiv(2 * $lineShare * (int) $sale->total + (int) $sale->subtotal, 2 * (int) $sale->subtotal) : 0;
                $rows[] = ['sale_item_id' => $item->id, 'quantity' => $qty, 'condition' => $condition, 'refund_line' => $refund];
            }
            if ($rows === []) {
                throw new SaleRuleViolation('Pick at least one item to return.');
            }

            $alreadyRefunded = (int) SaleReturn::withoutGlobalScopes()->where('sale_id', $sale->id)
                ->whereIn('status', [ReturnStatus::Waiting, ReturnStatus::Approved])->sum('refund_amount');
            $refund = min(array_sum(array_column($rows, 'refund_line')), (int) $sale->total - $alreadyRefunded);

            $return = SaleReturn::withoutGlobalScopes()->create([
                'sale_id' => $sale->id,
                'branch_id' => $sale->branch_id,
                'requested_by' => $by->id,
                'reason' => trim($reason),
                'status' => ReturnStatus::Waiting,
                'refund_amount' => max(0, $refund),
                'requested_at' => now(),
            ]);
            $return->items()->createMany($rows);

            return $return;
        });
    }

    public function approve(SaleReturn $return, User $by, PaymentMethod $method, ?string $gcashRef): SaleReturn
    {
        $this->mayDecide($return, $by);
        $gcashRef = trim((string) $gcashRef);
        if ($method === PaymentMethod::Gcash && $gcashRef === '') {
            throw new SaleRuleViolation('Type the GCash reference number for the refund.');
        }

        return DB::transaction(function () use ($return, $by, $method, $gcashRef) {
            $return = $this->lockWaiting($return);
            // a cash refund comes out of the drawer of the cashier who asked for the return
            $shift = null;
            if ($method === PaymentMethod::Cash) {
                $shift = $this->shifts->openShiftOf(User::findOrFail($return->requested_by), $return->branch)
                    ?? throw new SaleRuleViolation('The cashier who asked for this return has no open shift. Refund by GCash, or have them start a shift.');
            }
            $return->update([
                'status' => ReturnStatus::Approved, 'decided_by' => $by->id, 'decided_at' => now(),
                'refund_method' => $method, 'gcash_ref' => $method === PaymentMethod::Gcash ? $gcashRef : null,
                'cash_shift_id' => $shift?->id, 'gcash_check' => $method === PaymentMethod::Gcash ? 'unchecked' : null,
            ]);

            $branch = $return->sale()->withoutGlobalScopes()->first()->branch;
            foreach ($return->items()->with('saleItem.product')->get() as $ri) {
                $base = $this->sales->baseQty((int) $ri->quantity, (int) $ri->saleItem->factor);
                if ($ri->condition === ItemCondition::Good) {
                    $this->stock->change($ri->saleItem->product, $branch, $base, StockReason::ReturnGood, $by, $return);
                } else {
                    $this->stock->logOnly($ri->saleItem->product, $branch, StockReason::ReturnDamaged, $by, $return, $base);
                }
            }

            return $return;
        });
    }

    public function reject(SaleReturn $return, User $by, string $note): SaleReturn
    {
        $this->mayDecide($return, $by);
        if (trim($note) === '') {
            throw new SaleRuleViolation('Type why the return is rejected.');
        }

        return DB::transaction(function () use ($return, $by, $note) {
            $return = $this->lockWaiting($return);
            $return->update(['status' => ReturnStatus::Rejected, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => trim($note)]);

            return $return;
        });
    }

    private function mayDecide(SaleReturn $return, User $by): void
    {
        if (! $by->managesBranch($return->branch_id)) {
            throw new SaleRuleViolation('Only a manager of this branch or the owner can decide returns.');
        }
    }

    private function lockWaiting(SaleReturn $return): SaleReturn
    {
        $return = SaleReturn::withoutGlobalScopes()->lockForUpdate()->findOrFail($return->id);
        if ($return->status !== ReturnStatus::Waiting) {
            throw new SaleRuleViolation('This return was already decided.');
        }

        return $return;
    }
}
