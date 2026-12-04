<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\SaleRuleViolation;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class CashShiftTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $cement;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->makeStore();
        $this->tagum->update(['pondo' => 300000]);
        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->setStock($this->cement, $this->tagum, 500000);
        $this->cashier = $this->makeUser(Role::Cashier, $this->tagum);
    }

    private function open(?User $u = null, string $count = '3,000')
    {
        return $this->actingAs($u ?? $this->cashier)->post('/shifts', ['opening_count' => $count]);
    }

    private function shift(?User $u = null): CashShift
    {
        return CashShift::withoutGlobalScopes()->where('user_id', ($u ?? $this->cashier)->id)->latest('id')->firstOrFail();
    }

    private function sell(PaymentMethod $m = PaymentMethod::Cash, string $qty = '2', ?User $u = null): Sale
    {
        return app(SaleService::class)->complete(
            $u ?? $this->cashier, $this->tagum,
            [['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => $qty]],
            $m, $m === PaymentMethod::Cash ? 10_000_000 : null, $m === PaymentMethod::Gcash ? '1009 223 4456' : null, null,
        );
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('receipt.png', 60, 80);
    }

    #[Test]
    public function it_refuses_a_cash_sale_without_an_open_shift_but_allows_gcash(): void
    {
        try {
            $this->sell();
            $this->fail('cash sale without shift should fail');
        } catch (SaleRuleViolation $e) {
            $this->assertSame('Start your shift first: count the pondo before taking cash.', $e->getMessage());
        }

        $this->assertSame('gcash', $this->sell(PaymentMethod::Gcash)->payment_method->value);
    }

    #[Test]
    public function it_records_the_opening_difference_against_the_branch_pondo(): void
    {
        $this->open(null, '2,950')->assertRedirect('/pos');

        $s = $this->shift();
        $this->assertSame(295000, (int) $s->opening_count);
        $this->assertSame(300000, (int) $s->expected_pondo);
    }

    #[Test]
    public function it_works_out_expected_cash_from_everything_that_touched_the_drawer(): void
    {
        $this->open();
        $s = $this->shift();

        $this->sell();                                      // + 530.00 cash
        $this->sell(PaymentMethod::Gcash);                  // GCash: not in drawer
        $voided = $this->sell(qty: '1');                    // voided: not counted
        app(SaleService::class)->void($voided, $this->makeUser(Role::Owner), 'wrong item');
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/cash-in", ['amount' => '100', 'reason' => 'Extra coins']);
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/cash-out", ['amount' => '200', 'reason' => 'Delivery', 'paid_to' => 'Driver Juan', 'photo' => $this->photo()]);
        $out = CashMovement::where('type', 'out')->firstOrFail();
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->post("/cash-outs/{$out->id}/approve")->assertRedirect();
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/cash-out", ['amount' => '50', 'reason' => 'Snacks', 'paid_to' => 'Store', 'photo' => $this->photo()]); // stays waiting

        // 3,000 + 530 + 100 - 200 = 3,430.00 ; cashier counts 3,429.00 -> short 1.00
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/close", ['counted' => '3,429'])->assertRedirect("/shifts/{$s->id}");

        $s->refresh();
        $this->assertSame(343000, (int) $s->expected);
        $this->assertSame(-100, (int) $s->difference);
        $this->assertSame('closed', $s->status);
    }

    #[Test]
    public function it_shows_a_one_peso_shortage_to_manager_and_owner_only(): void
    {
        $this->open();
        $s = $this->shift();
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/close", ['counted' => '2,999']);

        foreach ([$this->makeUser(Role::Manager, $this->tagum), $this->makeUser(Role::Owner)] as $viewer) {
            $this->actingAs($viewer)->get('/shifts?only=differences')->assertInertia(fn (Assert $p) => $p
                ->component('shifts/index')->has('shifts.data', 1)->where('shifts.data.0.difference', -100));
        }
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->get('/shifts')
            ->assertInertia(fn (Assert $p) => $p->has('shifts.data', 0));
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->get("/shifts/{$s->id}")->assertNotFound();
    }

    #[Test]
    public function it_locks_a_closed_shift(): void
    {
        $this->open();
        $s = $this->shift();
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/close", ['counted' => '3,000']);

        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/close", ['counted' => '9,999'])
            ->assertSessionHasErrors(['shift' => 'This shift is already closed.']);
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/cash-in", ['amount' => '5', 'reason' => 'x'])
            ->assertSessionHasErrors('shift');
        $this->assertSame(0, (int) $s->fresh()->difference);
    }

    #[Test]
    public function it_allows_one_open_shift_per_person_and_only_they_can_close_it(): void
    {
        $this->open();
        $this->open()->assertSessionHasErrors(['shift' => 'You already have an open shift.']);

        $s = $this->shift();
        $this->actingAs($this->makeUser(Role::Cashier, $this->tagum))->post("/shifts/{$s->id}/close", ['counted' => '3,000'])->assertForbidden();
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->post("/shifts/{$s->id}/close", ['counted' => '3,000'])->assertForbidden();
    }

    #[Test]
    public function it_charges_a_cash_refund_to_the_requesters_open_shift(): void
    {
        $this->open();
        $sale = $this->sell();
        $item = $sale->items()->first();
        $this->actingAs($this->cashier)->post('/returns', ['sale_id' => $sale->id, 'reason' => 'Extra bag', 'items' => [['sale_item_id' => $item->id, 'qty' => '1', 'condition' => 'good']]]);
        $r = SaleReturn::withoutGlobalScopes()->firstOrFail();
        $owner = $this->makeUser(Role::Owner);

        $s = $this->shift();
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/close", ['counted' => '3,530']);
        $this->actingAs($owner)->post("/returns/{$r->id}/approve", ['refund_method' => 'cash'])
            ->assertSessionHasErrors(['return' => 'The cashier who asked for this return has no open shift. Refund by GCash, or have them start a shift.']);

        $this->open(null, '3,000');
        $this->actingAs($owner)->post("/returns/{$r->id}/approve", ['refund_method' => 'cash'])->assertRedirect();
        $s2 = $this->shift();
        $this->assertSame($s2->id, $r->fresh()->cash_shift_id);

        $this->actingAs($this->cashier)->post("/shifts/{$s2->id}/close", ['counted' => '2,735']);
        $this->assertSame(0, (int) $s2->fresh()->difference); // 3,000 - 265.00
    }

    #[Test]
    public function it_needs_a_photo_and_another_person_to_approve_a_cash_out(): void
    {
        $this->open();
        $s = $this->shift();

        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/cash-out", ['amount' => '500', 'reason' => 'Delivery', 'paid_to' => 'Driver'])
            ->assertSessionHasErrors('photo');

        $manager = $this->makeUser(Role::Manager, $this->tagum);
        $this->open($manager);
        $ms = $this->shift($manager);
        $this->actingAs($manager)->post("/shifts/{$ms->id}/cash-out", ['amount' => '500', 'reason' => 'Delivery', 'paid_to' => 'Driver', 'photo' => $this->photo()]);
        $mine = CashMovement::firstOrFail();

        $this->actingAs($manager)->post("/cash-outs/{$mine->id}/approve")
            ->assertSessionHasErrors(['cash_out' => 'Someone else must approve your own cash out.']);
        $this->actingAs($this->cashier)->post("/cash-outs/{$mine->id}/approve")->assertForbidden();
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->post("/cash-outs/{$mine->id}/approve")->assertNotFound();
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->get("/cash-outs/{$mine->id}/photo")->assertNotFound();

        $this->actingAs($this->makeUser(Role::Owner))->post("/cash-outs/{$mine->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($this->makeUser(Role::Owner))->get("/cash-outs/{$mine->id}/photo")->assertOk();
    }

    #[Test]
    public function it_lets_only_manager_or_owner_check_gcash_and_only_once(): void
    {
        $sale = $this->sell(PaymentMethod::Gcash);

        $this->actingAs($this->cashier)->post("/gcash/sales/{$sale->id}", ['result' => 'found'])->assertForbidden();

        $manager = $this->makeUser(Role::Manager, $this->tagum);
        $this->actingAs($manager)->post("/gcash/sales/{$sale->id}", ['result' => 'not_found'])->assertRedirect();
        $this->actingAs($manager)->post("/gcash/sales/{$sale->id}", ['result' => 'found'])
            ->assertSessionHasErrors(['gcash' => 'This payment was already checked.']);
        $this->assertSame('not_found', $sale->fresh()->gcash_check);

        $this->actingAs($this->makeUser(Role::Owner))->get('/gcash?show=not_found')
            ->assertInertia(fn (Assert $p) => $p->component('gcash/index')->has('rows', 1)->where('rows.0.ref', '1009 223 4456'));
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->post("/gcash/sales/{$sale->id}", ['result' => 'found'])->assertNotFound();
    }

    #[Test]
    public function it_hides_expected_cash_from_the_cashier_while_the_shift_is_open(): void
    {
        $this->open();
        $this->sell();

        $this->actingAs($this->cashier)->get('/pos')->assertInertia(fn (Assert $p) => $p
            ->where('shift.opening_count', 300000)
            ->missing('shift.expected'));
    }

    #[Test]
    public function it_puts_shortages_cash_outs_and_gcash_on_the_dashboard_reports_and_badges(): void
    {
        $this->open();
        $s = $this->shift();
        $this->sell(PaymentMethod::Gcash);
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/cash-out", ['amount' => '200', 'reason' => 'Delivery', 'paid_to' => 'Driver', 'photo' => $this->photo()]);
        $this->actingAs($this->cashier)->post("/shifts/{$s->id}/close", ['counted' => '2,950']);
        $owner = $this->makeUser(Role::Owner);

        $this->actingAs($owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
            ->where('attention.shortShifts.0.difference', -5000)
            ->where('attention.cashOutsWaiting', 1)
            ->where('attention.gcashUnchecked', 1)
            ->where('alerts.cashOutsWaiting', 1)
            ->where('alerts.gcashUnchecked', 1));

        $this->actingAs($owner)->get('/reports?from='.now()->toDateString().'&to='.now()->toDateString())->assertInertia(fn (Assert $p) => $p
            ->where('cashDifferences.0.short', 5000)
            ->where('cashDifferences.0.shifts', 1));
    }

    #[Test]
    public function it_lets_only_the_owner_set_the_pondo_and_add_notes(): void
    {
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->put('/branches', ['pondo' => [$this->tagum->id => '5,000']])->assertForbidden();
        $this->actingAs($this->makeUser(Role::Owner))->put('/branches', ['pondo' => [$this->tagum->id => '5,000']])->assertRedirect();
        $this->assertSame(500000, (int) $this->tagum->fresh()->pondo);

        $this->open(null, '5,000');
        $s = $this->shift();
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->post("/shifts/{$s->id}/notes", ['note' => 'x'])->assertForbidden();
        $this->actingAs($this->makeUser(Role::Owner))->post("/shifts/{$s->id}/notes", ['note' => 'Paid back 200 on 5 Dec'])->assertRedirect();
    }
}
