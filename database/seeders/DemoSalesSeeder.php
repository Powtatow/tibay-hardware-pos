<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\StockReason;
use App\Exceptions\InsufficientStock;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use App\Services\SaleService;
use App\Services\StockService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** 60 days of made-up sales, oldest first so receipt numbers follow time. */
class DemoSalesSeeder extends Seeder
{
    public function run(SaleService $sales): void
    {
        mt_srand(3);
        $products = Product::with('units')->get();
        // a few items sell far more often (cement, nails, hollow blocks, wire, pipes)
        $popular = $products->filter(fn ($p) => preg_match('/Cement 40kg|Common Nails|Hollow Block|THHN|PVC Pipe|Deformed Bar|Plywood/', $p->name))->values();

        foreach (Branch::orderBy('id')->get() as $branch) {
            $cashiers = User::where('branch_id', $branch->id)->where('role', Role::Cashier)->get();
            $perDay = $branch->receipt_prefix === 'A' ? [14, 26] : [8, 16];

            for ($daysAgo = 60; $daysAgo >= 0; $daysAgo--) {
                $day = CarbonImmutable::today()->subDays($daysAgo);
                if ($daysAgo % 7 === 0) {
                    $this->weeklyDelivery($branch);
                }
                $count = mt_rand(...$perDay) - ($day->isSunday() ? 6 : 0);
                $times = collect(range(1, max(1, $count)))->map(fn () => $day->setTime(mt_rand(8, 17), mt_rand(0, 59)))
                    ->filter(fn ($t) => $t->isPast()) // today: only sales up to now
                    ->sort()->values();

                foreach ($times as $time) {
                    $lines = [];
                    foreach (range(1, mt_rand(1, 4)) as $_) {
                        $p = mt_rand(0, 2) ? $popular->random() : $products->random();
                        $unit = $p->units->isNotEmpty() && mt_rand(0, 4) === 0 ? $p->units->first() : null;
                        $lines[] = ['product_id' => $p->id, 'product_unit_id' => $unit?->id, 'qty' => (string) ($unit ? 1 : mt_rand(1, $p->base_unit === 'meter' ? 30 : 12))];
                    }
                    $discount = mt_rand(0, 6) === 0 ? ['type' => 'percent', 'value' => (string) mt_rand(2, 5), 'reason' => 'suki'] : null;
                    $gcash = mt_rand(0, 3) === 0;

                    try {
                        $sale = $sales->complete(
                            $cashiers->random(), $branch, $lines,
                            $gcash ? PaymentMethod::Gcash : PaymentMethod::Cash,
                            $gcash ? null : 100_000_000,
                            $gcash ? (string) mt_rand(1000000000, 9999999999) : null,
                            $discount, $time,
                        );
                        if (! $gcash) {
                            // make the demo cash look real: customer paid the next round ₱100
                            $paid = (int) ceil($sale->total / 10000) * 10000;
                            $sale->update(['cash_given' => $paid, 'change' => $paid - $sale->total]);
                        }
                    } catch (InsufficientStock|SaleRuleViolation) {
                        // ran out in the made-up history; skip like a customer who walked away
                    }
                }
            }
        }
    }

    /** Made-up supplier delivery: refill items that fell under 3x their low-stock level. */
    private function weeklyDelivery(Branch $branch): void
    {
        $owner = User::where('role', Role::Owner)->firstOrFail();
        $stock = app(StockService::class);
        DB::transaction(function () use ($branch, $owner, $stock) {
            $low = Stock::withoutGlobalScopes()->with('product')->where('branch_id', $branch->id)
                ->whereColumn('quantity', '<', DB::raw('3 * (select low_stock_level from products where products.id = stocks.product_id)'))
                ->get();
            foreach ($low as $row) {
                $stock->change($row->product, $branch, max(1000, $row->product->low_stock_level * 6), StockReason::Adjustment, $owner, null, 'Supplier delivery');
            }
        });
    }
}
