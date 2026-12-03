<?php

namespace Tests\Feature\Sales;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class PaperSaleTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $cement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->setStock($this->cement, $this->tagum, 5000);
        Carbon::setTestNow('2026-12-03 15:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function paper(string $soldAt, string $qty = '2', ?Role $role = Role::Manager)
    {
        return $this->actingAs($this->makeUser($role, $this->tagum))->post('/sales/paper', [
            'sold_at' => $soldAt,
            'lines' => [['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => $qty]],
            'payment_method' => 'cash', 'cash_given' => '1000',
        ]);
    }

    #[Test]
    public function it_records_a_paper_sale_with_its_real_time(): void
    {
        $this->paper('2026-12-03T10:30')->assertRedirect();

        $sale = Sale::withoutGlobalScopes()->firstOrFail();
        $this->assertTrue($sale->is_paper);
        $this->assertSame('2026-12-03 10:30', $sale->sold_at->format('Y-m-d H:i'));
        $this->assertSame(1, StockLog::withoutGlobalScopes()->where('reason', 'paper_sale')->count());
        $this->assertSame(3000, $this->stockOf($this->cement, $this->tagum));
    }

    #[Test]
    public function it_refuses_a_future_time_and_older_than_30_days(): void
    {
        $this->paper('2026-12-03T15:30')->assertSessionHasErrors(['sold_at' => 'The sale time cannot be in the future.']);
        $this->paper('2026-11-02T10:00')->assertSessionHasErrors(['sold_at' => 'Paper sales older than 30 days cannot be entered.']);
        $this->assertSame(0, Sale::withoutGlobalScopes()->count());
    }

    #[Test]
    public function it_still_refuses_going_below_zero(): void
    {
        $this->paper('2026-12-03T10:30', '6')->assertSessionHasErrors('sale');
    }

    #[Test]
    public function it_stops_a_cashier(): void
    {
        $this->paper('2026-12-03T10:30', '1', Role::Cashier)->assertForbidden();
    }

    #[Test]
    public function it_shows_the_paper_sale_screen(): void
    {
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->get('/sales/paper')
            ->assertInertia(fn (Assert $page) => $page->component('pos/index')->where('paper', true));
    }
}
