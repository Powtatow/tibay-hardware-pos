<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Stock;
use App\Models\User;
use App\Services\CashShiftService;

/** Small builders for a two-branch store used across feature tests. */
trait StoreFixtures
{
    protected Branch $tagum;

    protected Branch $panabo;

    protected function makeStore(): void
    {
        $this->tagum = Branch::create(['name' => 'Tagum', 'receipt_prefix' => 'A']);
        $this->panabo = Branch::create(['name' => 'Panabo', 'receipt_prefix' => 'P']);
    }

    protected function makeUser(Role $role, ?Branch $branch = null, array $extra = []): User
    {
        return User::factory()->create([
            'role' => $role,
            'branch_id' => $role === Role::Owner ? null : ($branch ?? $this->tagum)->id,
            ...$extra,
        ]);
    }

    protected function makeProduct(string $name, string $baseUnit, int $priceCentavos, array $extra = []): Product
    {
        $category = Category::firstOrCreate(['name' => $extra['category'] ?? 'General']);
        unset($extra['category']);

        return Product::create([
            'category_id' => $category->id,
            'sku' => $extra['sku'] ?? strtoupper(substr(preg_replace('/\W/', '', $name), 0, 6)).'-'.random_int(100, 999),
            'name' => $name,
            'base_unit' => $baseUnit,
            'price' => $priceCentavos,
            'cost' => intdiv($priceCentavos * 8, 10),
            'low_stock_level' => 0,
            ...array_diff_key($extra, ['sku' => 1]),
        ]);
    }

    protected function addUnit(Product $product, string $name, int $factorMilli, int $priceCentavos): ProductUnit
    {
        return $product->units()->create(['name' => $name, 'factor' => $factorMilli, 'price' => $priceCentavos]);
    }

    /** Makes sure the user has an open cash shift at the branch (cash sales need one). */
    protected function onShift(User $user, ?Branch $branch = null): User
    {
        $branch ??= $user->branch_id ? Branch::find($user->branch_id) : $this->tagum;
        $shifts = app(CashShiftService::class);
        $shifts->openShiftOf($user, $branch) ?? $shifts->open($user, $branch, (int) $branch->pondo);

        return $user;
    }

    /** Sets stock directly (test setup only; real code goes through StockService). */
    protected function setStock(Product $product, Branch $branch, int $milli): void
    {
        Stock::withoutGlobalScopes()->updateOrCreate(
            ['product_id' => $product->id, 'branch_id' => $branch->id],
            ['quantity' => $milli],
        );
    }

    protected function stockOf(Product $product, Branch $branch): int
    {
        return (int) Stock::withoutGlobalScopes()
            ->where(['product_id' => $product->id, 'branch_id' => $branch->id])
            ->value('quantity');
    }
}
