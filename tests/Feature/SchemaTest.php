<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_refuses_a_second_stock_row_for_the_same_product_and_branch(): void
    {
        $branch = Branch::create(['name' => 'Tagum', 'receipt_prefix' => 'A']);
        $product = Product::create([
            'category_id' => Category::create(['name' => 'Cement & steel'])->id,
            'sku' => 'CEM-040', 'name' => 'Portland Cement 40kg', 'base_unit' => 'bag',
            'price' => 26500, 'cost' => 22000, 'low_stock_level' => 20000,
        ]);

        Stock::create(['product_id' => $product->id, 'branch_id' => $branch->id, 'quantity' => 0]);

        $this->expectException(QueryException::class);
        Stock::create(['product_id' => $product->id, 'branch_id' => $branch->id, 'quantity' => 0]);
    }
}
