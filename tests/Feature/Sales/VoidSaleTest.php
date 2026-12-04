<?php

namespace Tests\Feature\Sales;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\SaleStatus;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class VoidSaleTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $cement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->setStock($this->cement, $this->tagum, 50000);
    }

    private function sell(?CarbonImmutable $at = null): Sale
    {
        return app(SaleService::class)->complete(
            $this->onShift($this->makeUser(Role::Cashier, $this->tagum)), $this->tagum,
            [['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '10']],
            PaymentMethod::Cash, 300000, null, null, $at,
        );
    }

    #[Test]
    public function it_puts_stock_back_when_a_sale_is_voided(): void
    {
        $sale = $this->sell();
        $this->assertSame(40000, $this->stockOf($this->cement, $this->tagum));

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->post("/sales/{$sale->id}/void", ['reason' => 'Wrong item rung up'])
            ->assertRedirect("/sales/{$sale->id}");

        $this->assertSame(50000, $this->stockOf($this->cement, $this->tagum));
        $this->assertSame(SaleStatus::Voided, $sale->fresh()->status);
        $this->assertSame('Wrong item rung up', $sale->fresh()->void_reason);
    }

    #[Test]
    public function it_refuses_to_void_a_sale_from_yesterday(): void
    {
        Carbon::setTestNow('2026-12-02 23:59:00');
        $sale = $this->sell(CarbonImmutable::now());
        Carbon::setTestNow('2026-12-03 00:01:00');

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->post("/sales/{$sale->id}/void", ['reason' => 'Late'])
            ->assertSessionHasErrors(['sale' => 'A sale can only be voided on the day it was made.']);

        $this->assertSame(SaleStatus::Completed, $sale->fresh()->status);
        Carbon::setTestNow();
    }

    #[Test]
    public function it_stops_a_cashier_from_voiding(): void
    {
        $sale = $this->sell();

        $this->actingAs($this->makeUser(Role::Cashier, $this->tagum))
            ->post("/sales/{$sale->id}/void", ['reason' => 'x'])
            ->assertForbidden();
    }

    #[Test]
    public function it_needs_a_reason_and_refuses_to_void_twice(): void
    {
        $sale = $this->sell();
        $manager = $this->makeUser(Role::Manager, $this->tagum);

        $this->actingAs($manager)->post("/sales/{$sale->id}/void", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post("/sales/{$sale->id}/void", ['reason' => 'Wrong item']);
        $this->actingAs($manager)->post("/sales/{$sale->id}/void", ['reason' => 'Again'])
            ->assertSessionHasErrors(['sale' => 'This sale is already voided.']);

        $this->assertSame(50000, $this->stockOf($this->cement, $this->tagum));
    }

    #[Test]
    public function it_lists_sales_with_filters(): void
    {
        $this->sell();
        $voided = $this->sell();
        app(SaleService::class)->void($voided, $this->makeUser(Role::Owner), 'Test');

        $this->actingAs($this->makeUser(Role::Owner))
            ->get('/sales?status=voided')
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales/index')
                ->has('sales.data', 1)
                ->where('sales.data.0.status', 'voided')
                ->where('sales.data.0.branch', 'Tagum'));
    }
}
