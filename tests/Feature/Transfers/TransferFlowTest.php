<?php

namespace Tests\Feature\Transfers;

use App\Enums\Role;
use App\Enums\TransferStatus;
use App\Models\Product;
use App\Models\Transfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class TransferFlowTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $cement;

    private Product $plywood;

    private Product $nails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->plywood = $this->makeProduct('Plywood 1/4"', 'sheet', 42000);
        $this->nails = $this->makeProduct('Common Nails 2"', 'kilo', 9500);
        $this->addUnit($this->nails, 'box (25 kg)', 25000, 225000);
        $this->setStock($this->cement, $this->tagum, 142000);
        $this->setStock($this->cement, $this->panabo, 58000);
        $this->setStock($this->plywood, $this->tagum, 9000);
        $this->setStock($this->nails, $this->tagum, 86000);
    }

    private function send(array $items, $to = null)
    {
        return $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->post('/transfers', ['to_branch_id' => ($to ?? $this->panabo)->id, 'items' => $items]);
    }

    #[Test]
    public function it_moves_stock_from_tagum_to_panabo_in_two_steps(): void
    {
        $this->send([
            ['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '30'],
            ['product_id' => $this->nails->id, 'product_unit_id' => $this->nails->units()->value('id'), 'qty' => '2'],
        ])->assertRedirect();

        $t = Transfer::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(TransferStatus::InTransit, $t->status);
        $this->assertSame(112000, $this->stockOf($this->cement, $this->tagum));
        $this->assertSame(58000, $this->stockOf($this->cement, $this->panabo));
        $this->assertSame(86000 - 50000, $this->stockOf($this->nails, $this->tagum));

        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))
            ->post("/transfers/{$t->id}/receive")
            ->assertRedirect("/transfers/{$t->id}");

        $this->assertSame(TransferStatus::Received, $t->fresh()->status);
        $this->assertSame(88000, $this->stockOf($this->cement, $this->panabo));
        $this->assertSame(50000, $this->stockOf($this->nails, $this->panabo));
    }

    #[Test]
    public function it_returns_stock_when_cancelled(): void
    {
        $this->send([['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '30']]);
        $t = Transfer::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->post("/transfers/{$t->id}/cancel")->assertRedirect();

        $this->assertSame(TransferStatus::Cancelled, $t->fresh()->status);
        $this->assertSame(142000, $this->stockOf($this->cement, $this->tagum));
    }

    #[Test]
    public function it_changes_nothing_if_one_item_is_short(): void
    {
        $this->send([
            ['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '30'],
            ['product_id' => $this->plywood->id, 'product_unit_id' => null, 'qty' => '50'],
        ])->assertSessionHasErrors(['transfer' => 'Not enough stock: Plywood 1/4" has 9 sheet left.']);

        $this->assertSame(142000, $this->stockOf($this->cement, $this->tagum));
        $this->assertSame(0, Transfer::withoutGlobalScopes()->count());
    }

    #[Test]
    public function it_refuses_receive_twice_cancel_after_receive_and_same_branch(): void
    {
        $this->send([['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '1']]);
        $t = Transfer::withoutGlobalScopes()->firstOrFail();
        $panaboManager = $this->makeUser(Role::Manager, $this->panabo);
        $this->actingAs($panaboManager)->post("/transfers/{$t->id}/receive");

        $this->actingAs($panaboManager)->post("/transfers/{$t->id}/receive")
            ->assertSessionHasErrors(['transfer' => 'This transfer is no longer in transit.']);
        $this->actingAs($this->makeUser(Role::Owner))->post("/transfers/{$t->id}/cancel")
            ->assertSessionHasErrors(['transfer' => 'This transfer is no longer in transit.']);
        $this->assertSame(59000, $this->stockOf($this->cement, $this->panabo));

        $this->send([['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '1']], $this->tagum)
            ->assertSessionHasErrors('to_branch_id');
    }

    #[Test]
    public function it_lets_only_the_right_side_act(): void
    {
        $this->send([['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '1']]);
        $t = Transfer::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->post("/transfers/{$t->id}/receive")->assertForbidden();
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->post("/transfers/{$t->id}/cancel")->assertForbidden();
        $this->actingAs($this->makeUser(Role::Cashier, $this->panabo))->post("/transfers/{$t->id}/receive")->assertForbidden();
    }

    #[Test]
    public function it_shows_before_and_after_numbers_to_the_receiver(): void
    {
        $this->send([['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '30']]);
        $t = Transfer::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))
            ->get("/transfers/{$t->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('transfers/show')
                ->where('transfer.items.0.quantity', 30000)
                ->where('transfer.items.0.to_now', 58000)
                ->where('canReceive', true)
                ->where('canCancel', false));
    }
}
