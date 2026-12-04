<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $cement;

    private Product $nails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500, ['low_stock_level' => 20000]);
        $this->nails = $this->makeProduct('Common Nails 2"', 'kilo', 9500, ['low_stock_level' => 20000]);
        foreach ([$this->tagum, $this->panabo] as $b) {
            $this->setStock($this->cement, $b, 500000);
            $this->setStock($this->nails, $b, 500000);
        }
    }

    private function sell($branch, Product $p, string $qty, ?array $discount = null): Sale
    {
        return app(SaleService::class)->complete(
            $this->onShift($this->makeUser(Role::Cashier, $branch)), $branch,
            [['product_id' => $p->id, 'product_unit_id' => null, 'qty' => $qty]],
            PaymentMethod::Cash, 100_000_000, null, $discount,
        );
    }

    private function range(): string
    {
        return '?from='.now()->subDay()->toDateString().'&to='.now()->toDateString();
    }

    #[Test]
    public function it_totals_sales_and_leaves_out_voided_ones(): void
    {
        $this->sell($this->tagum, $this->cement, '10');                      // 2,650.00
        $this->sell($this->panabo, $this->nails, '10', ['type' => 'percent', 'value' => '5', 'reason' => 'suki']); // 950 - 47.50 = 902.50
        $voided = $this->sell($this->tagum, $this->cement, '4');
        app(SaleService::class)->void($voided, $this->makeUser(Role::Owner), 'test');

        $this->actingAs($this->makeUser(Role::Owner))
            ->get('/reports'.$this->range())
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->where('totals.sales', 355250)
                ->where('totals.count', 2)
                ->where('totals.discounts', 4750)
                ->where('byBranch.0.total', 265000)
                ->where('byBranch.1.total', 90250));
    }

    #[Test]
    public function it_ranks_best_sellers_by_amount(): void
    {
        $this->sell($this->tagum, $this->nails, '30');   // 2,850
        $this->sell($this->tagum, $this->cement, '20');  // 5,300

        $this->actingAs($this->makeUser(Role::Owner))
            ->get('/reports'.$this->range())
            ->assertInertia(fn (Assert $page) => $page
                ->where('best.0.name', 'Portland Cement 40kg')
                ->where('best.0.amount', 530000)
                ->where('best.0.qty', 20000)
                ->where('best.1.name', 'Common Nails 2"'));
    }

    #[Test]
    public function it_limits_a_manager_to_own_branch_numbers(): void
    {
        $this->sell($this->tagum, $this->cement, '10');
        $this->sell($this->panabo, $this->nails, '10');

        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))
            ->get('/reports'.$this->range())
            ->assertInertia(fn (Assert $page) => $page
                ->where('totals.sales', 95000)
                ->has('byBranch', 1)
                ->has('byCashier', 1));
    }

    #[Test]
    public function it_downloads_the_report_file(): void
    {
        $this->sell($this->tagum, $this->cement, '1');

        $response = $this->actingAs($this->makeUser(Role::Owner))->get('/reports/export'.$this->range());

        $response->assertOk();
        $this->assertStringContainsString('tibay-report', $response->headers->get('content-disposition'));
    }

    #[Test]
    public function it_fills_the_owner_dashboard_with_both_branches(): void
    {
        $this->sell($this->tagum, $this->cement, '2');
        $this->sell($this->panabo, $this->nails, '1');

        $this->actingAs($this->makeUser(Role::Owner))
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->has('branches', 2)
                ->where('branches.0.salesToday', 53000)
                ->where('branches.0.salesCount', 1)
                ->where('branches.1.salesToday', 9500)
                ->has('last14', 14)
                ->where('last14.13.byBranch.'.$this->tagum->id, 53000));
    }

    #[Test]
    public function it_sends_a_cashier_from_dashboard_to_the_cashier_screen(): void
    {
        $this->actingAs($this->makeUser(Role::Cashier, $this->tagum))->get('/dashboard')->assertRedirect('/pos');
    }
}
