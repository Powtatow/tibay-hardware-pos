<?php

namespace App\Services;

use App\Enums\StockReason;
use App\Enums\TransferStatus;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Send takes stock out of the sender; receive puts it into the receiver; cancel puts it back. Each step is all-or-nothing. */
class TransferService
{
    public function __construct(private StockService $stock, private SaleService $sales) {}

    /** @param list<array{product_id:int, product_unit_id:?int, qty:string}> $items */
    public function send(Branch $from, Branch $to, array $items, User $by): Transfer
    {
        if ($from->is($to)) {
            throw new SaleRuleViolation('Pick a different branch to send to.');
        }
        if (! $by->managesBranch($from)) {
            throw new SaleRuleViolation('Only a manager of the sending branch or the owner can send stock.');
        }
        if ($items === []) {
            throw new SaleRuleViolation('Add at least one item to send.');
        }

        return DB::transaction(function () use ($from, $to, $items, $by) {
            $transfer = Transfer::withoutGlobalScopes()->create([
                'from_branch_id' => $from->id, 'to_branch_id' => $to->id, 'status' => TransferStatus::InTransit,
                'created_by' => $by->id, 'sent_at' => now(),
            ]);

            foreach ($items as $line) {
                $product = Product::with('units')->find($line['product_id'] ?? 0) ?? throw new SaleRuleViolation('One of the items no longer exists.');
                try {
                    $qty = Qty::fromInput((string) ($line['qty'] ?? ''));
                } catch (InvalidArgumentException $e) {
                    throw new SaleRuleViolation($e->getMessage());
                }
                if ($qty <= 0) {
                    throw new SaleRuleViolation("Enter how many {$product->name} to send.");
                }
                $unit = ($line['product_unit_id'] ?? null)
                    ? ($product->units->firstWhere('id', (int) $line['product_unit_id']) ?? throw new SaleRuleViolation("Pick a unit for {$product->name} again."))
                    : null;
                $base = $this->sales->baseQty($qty, $unit ? (int) $unit->factor : Qty::ONE);

                $transfer->items()->create(['product_id' => $product->id, 'quantity' => $base]);
                $this->stock->change($product, $from, -$base, StockReason::TransferOut, $by, $transfer);
            }

            return $transfer;
        });
    }

    public function receive(Transfer $transfer, User $by): Transfer
    {
        return DB::transaction(function () use ($transfer, $by) {
            $transfer = $this->lockInTransit($transfer);
            if (! $by->managesBranch($transfer->to_branch_id)) {
                throw new SaleRuleViolation('Only the receiving branch manager or the owner can receive.');
            }
            $transfer->update(['status' => TransferStatus::Received, 'received_by' => $by->id, 'received_at' => now()]);
            $this->move($transfer, $transfer->toBranch, StockReason::TransferIn, $by);

            return $transfer;
        });
    }

    public function cancel(Transfer $transfer, User $by): Transfer
    {
        return DB::transaction(function () use ($transfer, $by) {
            $transfer = $this->lockInTransit($transfer);
            if (! $by->managesBranch($transfer->from_branch_id)) {
                throw new SaleRuleViolation('Only the sending branch manager or the owner can cancel.');
            }
            $transfer->update(['status' => TransferStatus::Cancelled, 'cancelled_by' => $by->id, 'cancelled_at' => now()]);
            $this->move($transfer, $transfer->fromBranch, StockReason::TransferCancel, $by);

            return $transfer;
        });
    }

    private function move(Transfer $transfer, Branch $into, StockReason $reason, User $by): void
    {
        foreach ($transfer->items()->with('product')->get() as $item) {
            $this->stock->change($item->product, $into, (int) $item->quantity, $reason, $by, $transfer);
        }
    }

    private function lockInTransit(Transfer $transfer): Transfer
    {
        $transfer = Transfer::withoutGlobalScopes()->lockForUpdate()->findOrFail($transfer->id);
        if ($transfer->status !== TransferStatus::InTransit) {
            throw new SaleRuleViolation('This transfer is no longer in transit.');
        }

        return $transfer;
    }
}
