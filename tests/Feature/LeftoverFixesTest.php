<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\SaleStatus;
use App\Exceptions\SaleRuleViolation;
use App\Models\Product;
use App\Services\SaleService;
use App\Support\Money;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class LeftoverFixesTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $cement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->setStock($this->cement, $this->tagum, 500000);
    }

    #[Test]
    public function a_mistyped_paper_sale_can_be_voided_on_the_day_it_was_entered(): void
    {
        Carbon::setTestNow('2026-12-04 15:00:00');
        $manager = $this->makeUser(Role::Manager, $this->tagum);
        $paper = app(SaleService::class)->complete($manager, $this->tagum,
            [['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '3']],
            PaymentMethod::Cash, 100000, null, null, CarbonImmutable::parse('2026-12-01 10:00'), true);

        app(SaleService::class)->void($paper, $manager, 'Typed the wrong quantity');

        $this->assertSame(SaleStatus::Voided, $paper->fresh()->status);
        $this->assertSame(500000, $this->stockOf($this->cement, $this->tagum));

        // the next day it is locked like any other sale
        $paper2 = app(SaleService::class)->complete($manager, $this->tagum,
            [['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '1']],
            PaymentMethod::Cash, 100000, null, null, CarbonImmutable::parse('2026-12-01 11:00'), true);
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->expectException(SaleRuleViolation::class);
        app(SaleService::class)->void($paper2, $manager, 'Too late');
    }

    #[Test]
    public function huge_numbers_get_a_message_instead_of_a_crash(): void
    {
        foreach (['99999999999999999999', '1000000000'] as $tooBig) {
            try {
                Money::fromInput($tooBig);
                $this->fail("Money accepted {$tooBig}");
            } catch (InvalidArgumentException $e) {
                $this->assertSame('That amount is too big.', $e->getMessage());
            }
        }
        $this->assertSame(9999999999, Money::fromInput('99,999,999.99'));

        $this->expectExceptionMessage('That quantity is too big.');
        Qty::fromInput('1000000');
    }

    #[Test]
    public function the_cashier_screen_shows_a_message_for_a_huge_quantity_or_total(): void
    {
        $cashier = $this->onShift($this->makeUser(Role::Cashier, $this->tagum));

        $this->actingAs($cashier)->post('/sales', [
            'lines' => [['product_id' => $this->cement->id, 'product_unit_id' => '', 'qty' => '99999999999999999999']],
            'payment_method' => 'cash', 'cash_given' => '99999999999999999999',
        ])->assertSessionHasErrors('sale');

        $plywood = $this->makeProduct('Marine Plywood 3/4"', 'sheet', 999999999); // 9,999,999.99 each
        $this->setStock($plywood, $this->tagum, 99999000);
        $this->actingAs($cashier)->post('/sales', [
            'lines' => [['product_id' => $plywood->id, 'product_unit_id' => '', 'qty' => '2']],
            'payment_method' => 'gcash', 'gcash_ref' => '1',
        ])->assertSessionHasErrors(['sale' => 'One sale can be at most ₱10,000,000.00. Split it into smaller sales.']);
    }
}
