<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
    }

    private function saleIn($branch, $user): Sale
    {
        return Sale::withoutGlobalScopes()->create([
            'branch_id' => $branch->id, 'user_id' => $user->id, 'receipt_no' => $branch->receipt_prefix.'-'.random_int(1, 99999),
            'subtotal' => 100, 'total' => 100, 'payment_method' => PaymentMethod::Cash, 'sold_at' => now(),
        ]);
    }

    #[Test]
    public function it_stops_a_cashier_from_opening_owner_and_manager_pages(): void
    {
        $this->actingAs($this->makeUser(Role::Cashier));

        foreach (['/reports', '/users', '/transfers', '/stock/adjust', '/diary'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    #[Test]
    public function it_stops_a_manager_from_opening_owner_pages(): void
    {
        $this->actingAs($this->makeUser(Role::Manager));

        $this->get('/users')->assertForbidden();
    }

    #[Test]
    public function it_hides_the_other_branch_from_a_manager(): void
    {
        $cashier = $this->makeUser(Role::Cashier, $this->tagum);
        $tagumSale = $this->saleIn($this->tagum, $cashier);
        $this->saleIn($this->panabo, $this->makeUser(Role::Cashier, $this->panabo));

        $manager = $this->makeUser(Role::Manager, $this->panabo);
        $this->actingAs($manager);

        $this->get("/sales/{$tagumSale->id}")->assertNotFound();
        $this->assertSame([$this->panabo->id], Sale::query()->pluck('branch_id')->unique()->values()->all());
    }

    #[Test]
    public function it_lets_the_owner_see_both_branches(): void
    {
        $this->saleIn($this->tagum, $this->makeUser(Role::Cashier, $this->tagum));
        $this->saleIn($this->panabo, $this->makeUser(Role::Cashier, $this->panabo));

        $this->actingAs($this->makeUser(Role::Owner));

        $this->assertSame(2, Sale::query()->count());
    }

    #[Test]
    public function it_blocks_inactive_users_from_logging_in(): void
    {
        $user = $this->makeUser(Role::Cashier, null, ['active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account is turned off. Ask the owner.']);
        $this->assertGuest();
    }

    #[Test]
    public function it_gives_the_right_discount_limits(): void
    {
        $this->assertSame(500, $this->makeUser(Role::Cashier)->discountLimitBasisPoints());
        $this->assertSame(1500, $this->makeUser(Role::Manager)->discountLimitBasisPoints());
        $this->assertNull($this->makeUser(Role::Owner)->discountLimitBasisPoints());
    }

    #[Test]
    public function it_turns_off_public_sign_up(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
