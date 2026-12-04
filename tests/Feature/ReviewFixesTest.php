<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

/** Regression tests for the final review findings. */
class ReviewFixesTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
    }

    #[Test]
    public function it_allows_exactly_the_cashier_limit_when_rounding_goes_up(): void
    {
        // 5% of 10.10 = 0.505 -> rounds to 0.51, which must still count as 5%
        $item = $this->makeProduct('Teflon Tape', 'piece', 1010);
        $this->setStock($item, $this->tagum, 10000);

        $sale = app(SaleService::class)->complete(
            $this->onShift($this->makeUser(Role::Cashier, $this->tagum)), $this->tagum,
            [['product_id' => $item->id, 'product_unit_id' => null, 'qty' => '1']],
            PaymentMethod::Cash, 100000, null, ['type' => 'percent', 'value' => '5', 'reason' => 'suki'],
        );

        $this->assertSame(51, (int) $sale->discount_amount);
    }

    #[Test]
    public function it_logs_out_a_user_who_was_turned_off_during_their_session(): void
    {
        $cashier = $this->makeUser(Role::Cashier, $this->tagum);
        $this->actingAs($cashier)->get('/pos')->assertOk();

        $cashier->update(['active' => false]);

        $this->get('/pos')->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    public function it_refuses_a_transfer_with_a_unit_that_no_longer_exists(): void
    {
        $nails = $this->makeProduct('Common Nails 2"', 'kilo', 9500);
        $box = $this->addUnit($nails, 'box (25 kg)', 25000, 225000);
        $this->setStock($nails, $this->tagum, 86000);
        $staleId = $box->id;
        $box->delete();

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->post('/transfers', ['to_branch_id' => $this->panabo->id, 'items' => [['product_id' => $nails->id, 'product_unit_id' => $staleId, 'qty' => '2']]])
            ->assertSessionHasErrors(['transfer' => 'Pick a unit for Common Nails 2" again.']);

        $this->assertSame(86000, $this->stockOf($nails, $this->tagum));
    }
}
