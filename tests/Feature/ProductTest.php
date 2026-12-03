<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
    }

    private function nailsPayload(array $over = []): array
    {
        return [
            'name' => 'Common Nails 2"', 'sku' => 'NAI-002', 'barcode' => '',
            'category_id' => Category::firstOrCreate(['name' => 'Nails & screws'])->id,
            'base_unit' => 'kilo', 'price' => '95', 'cost' => '76', 'low_stock_level' => '20', 'active' => true,
            'units' => [['name' => 'box', 'factor' => '25', 'price' => '2,250']],
            ...$over,
        ];
    }

    #[Test]
    public function it_lets_the_owner_add_a_product_with_a_box_unit(): void
    {
        $this->actingAs($this->makeUser(Role::Owner))
            ->post('/products', $this->nailsPayload())
            ->assertRedirect('/products');

        $p = Product::with('units')->firstOrFail();
        $this->assertSame(9500, (int) $p->price);
        $this->assertSame(20000, (int) $p->low_stock_level);
        $this->assertSame(1, $p->units->count());
        $this->assertSame(25000, (int) $p->units[0]->factor);
        $this->assertSame(225000, (int) $p->units[0]->price);
        $this->assertNull($p->barcode);
    }

    #[Test]
    public function it_replaces_units_on_edit(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $this->actingAs($owner)->post('/products', $this->nailsPayload());
        $p = Product::firstOrFail();

        $this->actingAs($owner)
            ->put("/products/{$p->id}", $this->nailsPayload(['price' => '98', 'units' => []]))
            ->assertRedirect('/products');

        $this->assertSame(9800, (int) $p->fresh()->price);
        $this->assertSame(0, $p->units()->count());
    }

    #[Test]
    public function it_stops_a_manager_from_editing_prices(): void
    {
        $this->actingAs($this->makeUser(Role::Manager))
            ->post('/products', $this->nailsPayload())
            ->assertForbidden();
    }

    #[Test]
    public function it_refuses_a_unit_factor_of_zero(): void
    {
        $this->actingAs($this->makeUser(Role::Owner))
            ->post('/products', $this->nailsPayload(['units' => [['name' => 'box', 'factor' => '0', 'price' => '10']]]))
            ->assertSessionHasErrors('units.0.factor');
    }

    #[Test]
    public function it_refuses_bad_prices_and_duplicate_skus(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $this->actingAs($owner)->post('/products', $this->nailsPayload());

        $this->actingAs($owner)
            ->post('/products', $this->nailsPayload(['price' => '-5', 'name' => 'Other']))
            ->assertSessionHasErrors(['price', 'sku']);
    }

    #[Test]
    public function it_shows_only_own_branch_stock_to_a_manager_and_both_to_the_owner(): void
    {
        $cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500, ['low_stock_level' => 20000]);
        $this->setStock($cement, $this->tagum, 142000);
        $this->setStock($cement, $this->panabo, 9000);

        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))
            ->get('/products')
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/index')
                ->where('branches', [['id' => $this->panabo->id, 'name' => 'Panabo']])
                ->where('products.data.0.stock.'.$this->panabo->id, 9000)
                ->missing('products.data.0.stock.'.$this->tagum->id)
                ->where('products.data.0.low', true));

        $this->actingAs($this->makeUser(Role::Owner))
            ->get('/products')
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.stock.'.$this->tagum->id, 142000)
                ->where('products.data.0.stock.'.$this->panabo->id, 9000));
    }

    #[Test]
    public function it_filters_low_stock_only(): void
    {
        $low = $this->makeProduct('Plywood 1/4"', 'sheet', 42000, ['low_stock_level' => 15000]);
        $ok = $this->makeProduct('Portland Cement 40kg', 'bag', 26500, ['low_stock_level' => 20000]);
        $this->setStock($low, $this->tagum, 9000);
        $this->setStock($ok, $this->tagum, 142000);

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->get('/products?low=1')
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.name', 'Plywood 1/4"'));
    }

}
