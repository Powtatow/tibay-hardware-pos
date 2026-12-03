<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\StockAdjustment;
use App\Models\StockLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class AdjustmentTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
    }

    #[Test]
    public function it_adjusts_stock_with_a_reason_and_writes_the_diary(): void
    {
        $cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->setStock($cement, $this->tagum, 50000);

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->post('/stock/adjust', ['product_id' => $cement->id, 'direction' => 'remove', 'qty' => '2', 'reason' => 'damaged'])
            ->assertRedirect('/diary');

        $this->assertSame(48000, $this->stockOf($cement, $this->tagum));
        $this->assertSame(-2000, (int) StockAdjustment::withoutGlobalScopes()->value('change'));
        $this->assertSame(1, StockLog::withoutGlobalScopes()->where('reason', 'adjustment')->count());
    }

    #[Test]
    public function it_needs_a_note_for_other_and_refuses_going_below_zero(): void
    {
        $cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->setStock($cement, $this->tagum, 1000);
        $manager = $this->makeUser(Role::Manager, $this->tagum);

        $this->actingAs($manager)->post('/stock/adjust', ['product_id' => $cement->id, 'direction' => 'add', 'qty' => '1', 'reason' => 'other', 'note' => ''])
            ->assertSessionHasErrors('note');
        $this->actingAs($manager)->post('/stock/adjust', ['product_id' => $cement->id, 'direction' => 'remove', 'qty' => '5', 'reason' => 'lost'])
            ->assertSessionHasErrors('qty');
        $this->assertSame(1000, $this->stockOf($cement, $this->tagum));
    }

    #[Test]
    public function it_stops_a_cashier(): void
    {
        $cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);

        $this->actingAs($this->makeUser(Role::Cashier, $this->tagum))
            ->post('/stock/adjust', ['product_id' => $cement->id, 'direction' => 'add', 'qty' => '1', 'reason' => 'recount'])
            ->assertForbidden();
    }

    #[Test]
    public function it_shows_only_own_branch_diary_to_a_manager(): void
    {
        $cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->post('/stock/adjust', ['product_id' => $cement->id, 'direction' => 'add', 'qty' => '3', 'reason' => 'recount']);
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))
            ->post('/stock/adjust', ['product_id' => $cement->id, 'direction' => 'add', 'qty' => '5', 'reason' => 'recount']);

        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))
            ->get('/diary')
            ->assertInertia(fn (Assert $page) => $page
                ->component('diary/index')
                ->has('logs.data', 1)
                ->where('logs.data.0.change', 5000)
                ->where('logs.data.0.branch', 'Panabo'));
    }
}
