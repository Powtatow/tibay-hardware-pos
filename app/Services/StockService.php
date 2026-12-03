<?php

namespace App\Services;

use App\Enums\StockReason;
use App\Exceptions\InsufficientStock;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockLog;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Model;

/**
 * The only code allowed to change stock. Callers wrap calls in DB::transaction()
 * so a multi-item sale or transfer is all-or-nothing.
 */
class StockService
{
    public function change(Product $product, Branch $branch, int $deltaMilli, StockReason $reason, User $by, ?Model $ref = null, ?string $note = null): StockLog
    {
        $stock = Stock::withoutGlobalScopes()
            ->where(['product_id' => $product->id, 'branch_id' => $branch->id])
            ->lockForUpdate()
            ->first()
            ?? Stock::withoutGlobalScopes()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'quantity' => 0]);

        $after = (int) $stock->quantity + $deltaMilli;
        if ($after < 0) {
            throw InsufficientStock::for($product, (int) $stock->quantity);
        }

        $stock->update(['quantity' => $after]);

        return $this->log($product, $branch, $deltaMilli, $after, $reason, $by, $ref, $note);
    }

    /** Diary entry with no stock change (damaged returns). */
    public function logOnly(Product $product, Branch $branch, StockReason $reason, User $by, ?Model $ref, int $qtyMilli): StockLog
    {
        $balance = (int) Stock::withoutGlobalScopes()
            ->where(['product_id' => $product->id, 'branch_id' => $branch->id])
            ->value('quantity');

        return $this->log($product, $branch, 0, $balance, $reason, $by, $ref, Qty::format($qtyMilli)." {$product->base_unit} returned damaged");
    }

    private function log(Product $product, Branch $branch, int $change, int $after, StockReason $reason, User $by, ?Model $ref, ?string $note): StockLog
    {
        return StockLog::withoutGlobalScopes()->create([
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'change' => $change,
            'balance_after' => $after,
            'reason' => $reason,
            'ref_type' => $ref?->getMorphClass(),
            'ref_id' => $ref?->getKey(),
            'note' => $note,
            'user_id' => $by->id,
        ]);
    }
}
