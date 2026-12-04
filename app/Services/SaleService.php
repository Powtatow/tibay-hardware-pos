<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockReason;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleService
{
    /** ₱10,000,000.00 in centavos: keeps discount and refund math inside a 64-bit integer. */
    public const MAX_SALE = 1_000_000_000;

    public function __construct(private StockService $stock, private CashShiftService $shifts) {}

    /**
     * @param  list<array{product_id:int, product_unit_id:?int, qty:string}>  $lines
     * @param  array{type:'percent'|'amount', value:string, reason:string}|null  $discount
     */
    public function complete(
        User $cashier,
        Branch $branch,
        array $lines,
        PaymentMethod $method,
        ?int $cashGivenCentavos,
        ?string $gcashRef,
        ?array $discount,
        ?CarbonImmutable $soldAt = null,
        bool $isPaper = false,
    ): Sale {
        if ($lines === []) {
            throw new SaleRuleViolation('The cart is empty.');
        }

        return DB::transaction(function () use ($cashier, $branch, $lines, $method, $cashGivenCentavos, $gcashRef, $discount, $soldAt, $isPaper) {
            $items = array_map(fn (array $line) => $this->priceLine($line), $lines);
            $subtotal = array_sum(array_column($items, 'line_total'));
            if ($subtotal > self::MAX_SALE) {
                throw new SaleRuleViolation('One sale can be at most ₱10,000,000.00. Split it into smaller sales.');
            }
            [$discountAmount, $discountReason] = $this->discount($cashier, $subtotal, $discount);
            $total = $subtotal - $discountAmount;

            // cash goes into a counted drawer; paper sales were already paid during the outage
            $shift = $isPaper ? null : $this->shifts->openShiftOf($cashier, $branch);
            if ($method === PaymentMethod::Cash && ! $isPaper && ! $shift) {
                throw new SaleRuleViolation('Start your shift first: count the pondo before taking cash.');
            }

            $change = null;
            if ($method === PaymentMethod::Cash) {
                if ($cashGivenCentavos === null || $cashGivenCentavos < $total) {
                    throw new SaleRuleViolation('Cash given is less than the total.');
                }
                $change = $cashGivenCentavos - $total;
                $gcashRef = null;
            } else {
                $gcashRef = trim((string) $gcashRef);
                if ($gcashRef === '') {
                    throw new SaleRuleViolation('Type the GCash reference number.');
                }
                $cashGivenCentavos = null;
            }

            $sale = Sale::withoutGlobalScopes()->create([
                'branch_id' => $branch->id,
                'user_id' => $cashier->id,
                'receipt_no' => $branch->takeReceiptNo(),
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'discount_reason' => $discountReason,
                'total' => $total,
                'payment_method' => $method,
                'cash_given' => $cashGivenCentavos,
                'change' => $change,
                'gcash_ref' => $gcashRef,
                'cash_shift_id' => $shift?->id,
                'gcash_check' => $method === PaymentMethod::Gcash ? 'unchecked' : null,
                'status' => SaleStatus::Completed,
                'is_paper' => $isPaper,
                'sold_at' => $soldAt ?? now(),
            ]);

            foreach ($items as $item) {
                /** @var Product $product */
                $product = $item['product'];
                $sale->items()->create(array_diff_key($item, ['product' => 1, 'stock_delta' => 1]) + ['product_id' => $product->id]);
                $this->stock->change($product, $branch, -$item['stock_delta'], $isPaper ? StockReason::PaperSale : StockReason::Sale, $cashier, $sale);
            }

            return $sale;
        });
    }

    public function void(Sale $sale, User $by, string $reason): Sale
    {
        if (! $by->managesBranch($sale->branch_id)) {
            throw new SaleRuleViolation('Only a manager or the owner can void a sale.');
        }
        if (trim($reason) === '') {
            throw new SaleRuleViolation('Type why the sale is voided.');
        }

        return DB::transaction(function () use ($sale, $by, $reason) {
            $sale = Sale::withoutGlobalScopes()->lockForUpdate()->findOrFail($sale->id);
            if ($sale->status === SaleStatus::Voided) {
                throw new SaleRuleViolation('This sale is already voided.');
            }
            // a paper sale is backdated, so it can also be undone on the day it was typed in
            $sameDay = $sale->sold_at->isSameDay(now()) || ($sale->is_paper && $sale->created_at->isSameDay(now()));
            if (! $sameDay) {
                throw new SaleRuleViolation('A sale can only be voided on the day it was made.');
            }
            if ($sale->returns()->withoutGlobalScopes()->exists()) {
                throw new SaleRuleViolation('This sale has a return. Handle it as a return instead.');
            }

            $sale->update(['status' => SaleStatus::Voided, 'void_reason' => trim($reason), 'voided_by' => $by->id, 'voided_at' => now()]);
            foreach ($sale->items()->with('product')->get() as $item) {
                $this->stock->change($item->product, $sale->branch, $this->baseQty((int) $item->quantity, (int) $item->factor), StockReason::Void, $by, $sale);
            }

            return $sale;
        });
    }

    /** Thousandths of the sold unit x unit factor -> thousandths of the base unit. */
    public function baseQty(int $qtyMilli, int $factorMilli): int
    {
        $raw = $qtyMilli * $factorMilli;
        if ($raw % Qty::ONE !== 0) {
            throw new SaleRuleViolation('That quantity is too precise for this unit. Use fewer decimals.');
        }

        return intdiv($raw, Qty::ONE);
    }

    private function priceLine(array $line): array
    {
        $product = Product::with('units')->find($line['product_id'] ?? 0);
        if (! $product || ! $product->active) {
            throw new SaleRuleViolation('One of the items can no longer be sold. Remove it from the cart.');
        }

        try {
            $qty = Qty::fromInput((string) ($line['qty'] ?? ''));
        } catch (InvalidArgumentException $e) {
            throw new SaleRuleViolation($e->getMessage());
        }
        if ($qty <= 0) {
            throw new SaleRuleViolation("Enter a quantity for {$product->name}.");
        }

        $unitId = $line['product_unit_id'] ?? null;
        if ($unitId) {
            $unit = $product->units->firstWhere('id', (int) $unitId) ?? throw new SaleRuleViolation("Pick a unit for {$product->name} again.");
            [$unitName, $factor, $price] = [$unit->name, (int) $unit->factor, (int) $unit->price];
        } else {
            [$unitName, $factor, $price] = [$product->base_unit, Qty::ONE, (int) $product->price];
        }

        return [
            'product' => $product,
            'unit_name' => $unitName,
            'factor' => $factor,
            'quantity' => $qty,
            'unit_price' => $price,
            'line_total' => intdiv($price * $qty + 500, Qty::ONE), // round half up to the centavo
            'stock_delta' => $this->baseQty($qty, $factor),
        ];
    }

    /** @return array{0:int,1:?string} discount centavos and reason */
    private function discount(User $cashier, int $subtotal, ?array $discount): array
    {
        $value = trim((string) ($discount['value'] ?? ''));
        if ($discount === null || $value === '' || (float) $value === 0.0) {
            return [0, null];
        }

        $reason = trim((string) ($discount['reason'] ?? ''));
        if ($reason === '') {
            throw new SaleRuleViolation('Type a reason for the discount, like "suki".');
        }

        if (($discount['type'] ?? '') === 'percent') {
            if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) || (float) $value > 100) {
                throw new SaleRuleViolation('Enter a discount between 0 and 100%.');
            }
            $basisPoints = (int) round((float) $value * 100);
            $amount = intdiv($subtotal * $basisPoints + 5000, 10000);
        } else {
            try {
                $amount = Money::fromInput($value);
            } catch (InvalidArgumentException $e) {
                throw new SaleRuleViolation($e->getMessage());
            }
            if ($amount > $subtotal) {
                throw new SaleRuleViolation('The discount is bigger than the total.');
            }
        }

        $limit = $cashier->discountLimitBasisPoints();
        // percent: compare the typed % (rounding the peso amount up must not push exactly 5% over 5%)
        $over = ($discount['type'] ?? '') === 'percent' ? $basisPoints > (int) $limit : $amount * 10000 > $limit * $subtotal;
        if ($limit !== null && $over) {
            throw new SaleRuleViolation('Discount is over your limit of '.($limit / 100).'%.');
        }

        return [$amount, $reason];
    }
}
