<?php

namespace Tests\Feature\Sales;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\InsufficientStock;
use App\Exceptions\SaleRuleViolation;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockLog;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class CompleteSaleTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private SaleService $sales;

    private User $cashier;

    private Product $cement;

    private Product $nails;

    private Product $pvc;

    private Product $wire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->sales = app(SaleService::class);
        $this->cashier = $this->makeUser(Role::Cashier, $this->tagum);

        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->nails = $this->makeProduct('Common Nails 2"', 'kilo', 9500);
        $this->addUnit($this->nails, 'box (25 kg)', 25000, 225000);
        $this->pvc = $this->makeProduct('PVC Pipe 1/2" x 3m', 'piece', 12000);
        $this->wire = $this->makeProduct('THHN Wire 3.5mm2', 'meter', 3800);
        foreach ([$this->cement, $this->nails, $this->pvc, $this->wire] as $p) {
            $this->setStock($p, $this->tagum, 1000000);
            $this->setStock($p, $this->panabo, 1000000);
        }
    }

    private function line(Product $p, string $qty, ?int $unitId = null): array
    {
        return ['product_id' => $p->id, 'product_unit_id' => $unitId, 'qty' => $qty];
    }

    private function cash(User $by, array $lines, int $cashGiven = 10_000_000, ?array $discount = null, $branch = null): Sale
    {
        $this->onShift($by, $branch ?? $this->tagum);

        return $this->sales->complete($by, $branch ?? $this->tagum, $lines, PaymentMethod::Cash, $cashGiven, null, $discount);
    }

    #[Test]
    public function it_completes_the_sample_sale(): void
    {
        $sale = $this->cash($this->cashier, [
            $this->line($this->cement, '10'),
            $this->line($this->nails, '2'),
            $this->line($this->pvc, '4'),
            $this->line($this->wire, '15'),
        ], 400000, ['type' => 'percent', 'value' => '3', 'reason' => 'suki']);

        $this->assertSame(389000, (int) $sale->subtotal);
        $this->assertSame(11670, (int) $sale->discount_amount);
        $this->assertSame(377330, (int) $sale->total);
        $this->assertSame(22670, (int) $sale->change);
        $this->assertSame('A-000001', $sale->receipt_no);
        $this->assertSame(1000000 - 10000, $this->stockOf($this->cement, $this->tagum));
        $this->assertSame(4, $sale->items()->count());
        $this->assertSame(4, StockLog::withoutGlobalScopes()->where('ref_id', $sale->id)->count());
    }

    #[Test]
    public function it_takes_25_kg_off_when_a_box_of_nails_is_sold(): void
    {
        $box = $this->nails->units()->first();
        $sale = $this->cash($this->cashier, [$this->line($this->nails, '1', $box->id)]);

        $this->assertSame(1000000 - 25000, $this->stockOf($this->nails, $this->tagum));
        $this->assertSame(225000, (int) $sale->total);
        $this->assertSame('box (25 kg)', $sale->items()->first()->unit_name);
    }

    #[Test]
    public function it_sells_2_5_m_of_wire(): void
    {
        $sale = $this->cash($this->cashier, [$this->line($this->wire, '2.5')]);

        $this->assertSame(9500, (int) $sale->total);
        $this->assertSame(1000000 - 2500, $this->stockOf($this->wire, $this->tagum));
    }

    #[Test]
    public function it_refuses_a_sale_that_would_go_below_zero(): void
    {
        $plywood = $this->makeProduct('Plywood 1/4"', 'sheet', 42000);
        $this->setStock($plywood, $this->tagum, 9000);

        try {
            $this->cash($this->cashier, [$this->line($this->cement, '1'), $this->line($plywood, '10')]);
            $this->fail('Expected InsufficientStock');
        } catch (InsufficientStock) {
        }

        $this->assertSame(0, Sale::withoutGlobalScopes()->count());
        $this->assertSame(1000000, $this->stockOf($this->cement, $this->tagum));
        $this->assertSame(1, (int) $this->tagum->fresh()->next_receipt_no);
    }

    #[Test]
    public function it_lets_the_second_sale_fail_when_the_first_used_up_the_stock(): void
    {
        $this->setStock($this->pvc, $this->tagum, 5000);
        $this->cash($this->cashier, [$this->line($this->pvc, '5')]);

        $this->expectException(InsufficientStock::class);
        $this->cash($this->makeUser(Role::Cashier, $this->tagum), [$this->line($this->pvc, '1')]);
    }

    #[Test]
    public function it_enforces_discount_limits(): void
    {
        $pct = fn (string $v) => ['type' => 'percent', 'value' => $v, 'reason' => 'suki'];

        try {
            $this->cash($this->cashier, [$this->line($this->cement, '1')], discount: $pct('6'));
            $this->fail('cashier 6% should fail');
        } catch (SaleRuleViolation $e) {
            $this->assertSame('Discount is over your limit of 5%.', $e->getMessage());
        }

        $manager = $this->makeUser(Role::Manager, $this->tagum);
        $this->cash($manager, [$this->line($this->cement, '1')], discount: $pct('15'));

        try {
            $this->cash($manager, [$this->line($this->cement, '1')], discount: $pct('16'));
            $this->fail('manager 16% should fail');
        } catch (SaleRuleViolation $e) {
            $this->assertSame('Discount is over your limit of 15%.', $e->getMessage());
        }

        $sale = $this->cash($this->makeUser(Role::Owner), [$this->line($this->cement, '1')], discount: $pct('40'));
        $this->assertSame(15900, (int) $sale->total);
    }

    #[Test]
    public function it_checks_a_peso_discount_against_the_percent_limit(): void
    {
        $this->expectException(SaleRuleViolation::class);
        // subtotal 1000.00, discount 60.00 = 6%
        $this->cash($this->cashier, [$this->line($this->wire, '26.316')], discount: ['type' => 'amount', 'value' => '60', 'reason' => 'suki']);
    }

    #[Test]
    public function it_refuses_odd_discounts(): void
    {
        $owner = $this->makeUser(Role::Owner);
        foreach ([
            ['type' => 'percent', 'value' => '-3', 'reason' => 'x'],
            ['type' => 'percent', 'value' => '101', 'reason' => 'x'],
            ['type' => 'amount', 'value' => '300', 'reason' => 'x'],
            ['type' => 'percent', 'value' => '3', 'reason' => ''],
        ] as $bad) {
            try {
                $this->cash($owner, [$this->line($this->cement, '1')], discount: $bad);
                $this->fail('Should refuse '.json_encode($bad));
            } catch (SaleRuleViolation) {
            }
        }
        $this->assertSame(0, Sale::withoutGlobalScopes()->count());
    }

    #[Test]
    public function it_refuses_cash_less_than_total_and_needs_a_gcash_reference(): void
    {
        try {
            $this->cash($this->cashier, [$this->line($this->cement, '1')], 26499);
            $this->fail('short cash should fail');
        } catch (SaleRuleViolation $e) {
            $this->assertSame('Cash given is less than the total.', $e->getMessage());
        }

        try {
            $this->sales->complete($this->cashier, $this->tagum, [$this->line($this->cement, '1')], PaymentMethod::Gcash, null, ' ', null);
            $this->fail('gcash without ref should fail');
        } catch (SaleRuleViolation $e) {
            $this->assertSame('Type the GCash reference number.', $e->getMessage());
        }

        $sale = $this->sales->complete($this->cashier, $this->tagum, [$this->line($this->cement, '1')], PaymentMethod::Gcash, null, '1009 223 4456', null);
        $this->assertSame('1009 223 4456', $sale->gcash_ref);
    }

    #[Test]
    public function it_numbers_receipts_per_branch(): void
    {
        $a = $this->cash($this->cashier, [$this->line($this->cement, '1')]);
        $p = $this->cash($this->makeUser(Role::Cashier, $this->panabo), [$this->line($this->cement, '1')], branch: $this->panabo);
        $a2 = $this->cash($this->cashier, [$this->line($this->cement, '1')]);

        $this->assertSame(['A-000001', 'P-000001', 'A-000002'], [$a->receipt_no, $p->receipt_no, $a2->receipt_no]);
    }

    #[Test]
    public function it_keeps_old_receipts_unchanged_after_a_price_change(): void
    {
        $sale = $this->cash($this->cashier, [$this->line($this->cement, '1')]);
        $this->cement->update(['price' => 27000]);

        $this->assertSame(26500, (int) $sale->items()->first()->unit_price);
    }

    #[Test]
    public function it_refuses_an_empty_cart_and_inactive_products(): void
    {
        try {
            $this->cash($this->cashier, []);
            $this->fail('empty cart');
        } catch (SaleRuleViolation) {
        }

        $this->pvc->update(['active' => false]);
        $this->expectException(SaleRuleViolation::class);
        $this->cash($this->cashier, [$this->line($this->pvc, '1')]);
    }

    #[Test]
    public function it_sells_through_the_cashier_screen_and_shows_the_receipt(): void
    {
        $this->actingAs($this->onShift($this->cashier));

        $this->get('/pos')->assertInertia(fn (Assert $page) => $page->component('pos/index')->has('products', 4));

        $response = $this->post('/sales', [
            'lines' => [$this->line($this->cement, '2')],
            'payment_method' => 'cash', 'cash_given' => '600',
        ]);
        $sale = Sale::firstOrFail();
        $response->assertRedirect("/sales/{$sale->id}/receipt");

        $this->get("/sales/{$sale->id}/receipt")->assertInertia(fn (Assert $page) => $page
            ->component('sales/receipt')
            ->where('sale.receipt_no', 'A-000001')
            ->where('sale.total', 53000));
    }

    #[Test]
    public function it_shows_sale_errors_back_on_the_cashier_screen(): void
    {
        $this->actingAs($this->onShift($this->cashier));

        $this->post('/sales', ['lines' => [$this->line($this->cement, '1')], 'payment_method' => 'cash', 'cash_given' => '100'])
            ->assertSessionHasErrors(['sale' => 'Cash given is less than the total.']);
    }

    #[Test]
    public function it_makes_the_owner_pick_a_branch_to_sell_from(): void
    {
        $this->actingAs($this->onShift($this->makeUser(Role::Owner), $this->panabo));

        $this->post('/sales', ['lines' => [$this->line($this->cement, '1')], 'payment_method' => 'cash', 'cash_given' => '300'])
            ->assertSessionHasErrors('branch_id');

        $this->post('/sales', ['branch_id' => $this->panabo->id, 'lines' => [$this->line($this->cement, '1')], 'payment_method' => 'cash', 'cash_given' => '300'])
            ->assertRedirect();
        $this->assertSame('P-000001', Sale::withoutGlobalScopes()->value('receipt_no'));
    }
}
