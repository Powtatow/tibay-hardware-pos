<?php

namespace Tests\Feature\Returns;

use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use App\Enums\Role;
use App\Enums\StockReason;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockLog;
use App\Models\User;
use App\Services\SaleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class ReturnFlowTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $elbow;

    private Product $paint;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->elbow = $this->makeProduct('PVC Elbow 1/2"', 'piece', 1500);
        $this->paint = $this->makeProduct('Latex Paint White 4L', 'can', 68000);
        $this->setStock($this->elbow, $this->panabo, 100000);
        $this->setStock($this->paint, $this->panabo, 10000);
        $this->cashier = $this->onShift($this->makeUser(Role::Cashier, $this->panabo));
    }

    private function sale(array $lines, ?array $discount = null, ?CarbonImmutable $at = null): Sale
    {
        return app(SaleService::class)->complete(
            $this->cashier, $this->panabo,
            array_map(fn ($l) => ['product_id' => $l[0]->id, 'product_unit_id' => null, 'qty' => $l[1]], $lines),
            PaymentMethod::Cash, 10_000_000, null, $discount, $at,
        );
    }

    private function item(Sale $sale, Product $p): int
    {
        return $sale->items()->where('product_id', $p->id)->value('id');
    }

    private function request(Sale $sale, array $items, string $reason = 'Dented can; wrong size elbows')
    {
        return $this->actingAs($this->cashier)->post('/returns', ['sale_id' => $sale->id, 'reason' => $reason, 'items' => $items]);
    }

    #[Test]
    public function it_changes_nothing_until_approved(): void
    {
        $sale = $this->sale([[$this->elbow, '6']]);
        $this->request($sale, [['sale_item_id' => $this->item($sale, $this->elbow), 'qty' => '6', 'condition' => 'good']])
            ->assertRedirect();

        $r = SaleReturn::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(ReturnStatus::Waiting, $r->status);
        $this->assertSame(100000 - 6000, $this->stockOf($this->elbow, $this->panabo));
    }

    #[Test]
    public function it_returns_good_items_to_stock_and_logs_damaged_ones(): void
    {
        $sale = $this->sale([[$this->elbow, '6'], [$this->paint, '1']]);
        $this->request($sale, [
            ['sale_item_id' => $this->item($sale, $this->elbow), 'qty' => '6', 'condition' => 'good'],
            ['sale_item_id' => $this->item($sale, $this->paint), 'qty' => '1', 'condition' => 'damaged'],
        ]);
        $r = SaleReturn::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(77000, (int) $r->refund_amount);

        $this->actingAs($this->makeUser(Role::Owner))
            ->post("/returns/{$r->id}/approve", ['refund_method' => 'cash'])
            ->assertRedirect("/returns/{$r->id}");

        $this->assertSame(ReturnStatus::Approved, $r->fresh()->status);
        $this->assertSame(100000, $this->stockOf($this->elbow, $this->panabo));
        $this->assertSame(10000 - 1000, $this->stockOf($this->paint, $this->panabo));
        $this->assertSame(1, StockLog::withoutGlobalScopes()->where('reason', StockReason::ReturnDamaged)->count());
    }

    #[Test]
    public function it_refunds_the_discounted_price(): void
    {
        $owner = $this->onShift($this->makeUser(Role::Owner), $this->panabo);
        $sale = app(SaleService::class)->complete($owner, $this->panabo, [['product_id' => $this->paint->id, 'product_unit_id' => null, 'qty' => '1']],
            PaymentMethod::Cash, 10_000_000, null, ['type' => 'percent', 'value' => '10', 'reason' => 'contractor']);

        $this->request($sale, [['sale_item_id' => $this->item($sale, $this->paint), 'qty' => '1', 'condition' => 'good']]);

        $this->assertSame(61200, (int) SaleReturn::withoutGlobalScopes()->value('refund_amount'));
    }

    #[Test]
    public function it_blocks_returning_more_than_was_bought_counting_earlier_returns(): void
    {
        $sale = $this->sale([[$this->elbow, '6']]);
        $itemId = $this->item($sale, $this->elbow);
        $this->request($sale, [['sale_item_id' => $itemId, 'qty' => '4', 'condition' => 'good']]);
        $first = SaleReturn::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->post("/returns/{$first->id}/approve", ['refund_method' => 'cash']);

        $this->request($sale, [['sale_item_id' => $itemId, 'qty' => '3', 'condition' => 'good']])
            ->assertSessionHasErrors(['return' => 'Only 2 left to return for PVC Elbow 1/2".']);
    }

    #[Test]
    public function it_never_refunds_more_than_was_paid(): void
    {
        $sale = $this->sale([[$this->elbow, '3']]); // 3 x 15.00 = 45.00
        $itemId = $this->item($sale, $this->elbow);
        foreach (['1', '1', '1'] as $q) {
            $this->request($sale, [['sale_item_id' => $itemId, 'qty' => $q, 'condition' => 'good']]);
        }

        $this->assertSame((int) $sale->total, (int) SaleReturn::withoutGlobalScopes()->sum('refund_amount'));
    }

    #[Test]
    public function it_blocks_returns_after_7_days_and_on_voided_sales(): void
    {
        Carbon::setTestNow('2026-11-25 10:00:00');
        $old = $this->sale([[$this->elbow, '1']], at: CarbonImmutable::now());
        Carbon::setTestNow('2026-12-02 10:01:00');

        $this->request($old, [['sale_item_id' => $this->item($old, $this->elbow), 'qty' => '1', 'condition' => 'good']])
            ->assertSessionHasErrors(['return' => 'Returns are only accepted within 7 days of the sale.']);
        Carbon::setTestNow();

        $voided = $this->sale([[$this->elbow, '1']]);
        app(SaleService::class)->void($voided, $this->makeUser(Role::Owner), 'test');
        $this->request($voided, [['sale_item_id' => $this->item($voided, $this->elbow), 'qty' => '1', 'condition' => 'good']])
            ->assertSessionHasErrors('return');
    }

    #[Test]
    public function it_stops_a_cashier_and_the_other_branch_from_approving(): void
    {
        $sale = $this->sale([[$this->elbow, '1']]);
        $this->request($sale, [['sale_item_id' => $this->item($sale, $this->elbow), 'qty' => '1', 'condition' => 'good']]);
        $r = SaleReturn::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->cashier)->post("/returns/{$r->id}/approve", ['refund_method' => 'cash'])->assertForbidden();
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->post("/returns/{$r->id}/approve", ['refund_method' => 'cash'])->assertNotFound();
        $this->assertSame(ReturnStatus::Waiting, $r->fresh()->status);
    }

    #[Test]
    public function it_needs_a_note_to_reject_and_a_gcash_ref_for_gcash_refunds(): void
    {
        $sale = $this->sale([[$this->elbow, '1']]);
        $this->request($sale, [['sale_item_id' => $this->item($sale, $this->elbow), 'qty' => '1', 'condition' => 'good']]);
        $r = SaleReturn::withoutGlobalScopes()->firstOrFail();
        $manager = $this->makeUser(Role::Manager, $this->panabo);

        $this->actingAs($manager)->post("/returns/{$r->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($manager)->post("/returns/{$r->id}/approve", ['refund_method' => 'gcash', 'gcash_ref' => ''])->assertSessionHasErrors('return');

        $this->actingAs($manager)->post("/returns/{$r->id}/reject", ['note' => 'Item was used'])->assertRedirect();
        $this->assertSame(ReturnStatus::Rejected, $r->fresh()->status);
        $this->assertSame(100000 - 1000, $this->stockOf($this->elbow, $this->panabo));

        $this->actingAs($manager)->post("/returns/{$r->id}/approve", ['refund_method' => 'cash'])
            ->assertSessionHasErrors(['return' => 'This return was already decided.']);
    }

    #[Test]
    public function it_shows_the_approval_page(): void
    {
        $sale = $this->sale([[$this->elbow, '6']]);
        $this->request($sale, [['sale_item_id' => $this->item($sale, $this->elbow), 'qty' => '6', 'condition' => 'good']]);
        $r = SaleReturn::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->makeUser(Role::Owner))
            ->get("/returns/{$r->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('returns/show')
                ->where('ret.refund_amount', 9000)
                ->where('ret.items.0.condition', 'good')
                ->where('canDecide', true));
    }
}
