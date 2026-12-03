<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class UserAdminTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->owner = $this->makeUser(Role::Owner);
    }

    #[Test]
    public function it_adds_a_cashier_to_panabo(): void
    {
        $this->actingAs($this->owner)->post('/users', [
            'name' => 'Rhea Cruz', 'email' => 'rhea@tibay.test', 'role' => 'cashier', 'branch_id' => $this->panabo->id, 'password' => 'start-1234',
        ])->assertRedirect('/users');

        $u = User::where('email', 'rhea@tibay.test')->firstOrFail();
        $this->assertSame(Role::Cashier, $u->role);
        $this->assertSame($this->panabo->id, $u->branch_id);
        $this->assertNotNull($u->email_verified_at);
        $this->assertTrue(Hash::check('start-1234', $u->password));
    }

    #[Test]
    public function it_needs_a_branch_for_manager_and_cashier_and_clears_it_for_owner(): void
    {
        $this->actingAs($this->owner)->post('/users', [
            'name' => 'No Branch', 'email' => 'nb@tibay.test', 'role' => 'manager', 'branch_id' => null, 'password' => 'start-1234',
        ])->assertSessionHasErrors('branch_id');

        $this->actingAs($this->owner)->post('/users', [
            'name' => 'Co Owner', 'email' => 'co@tibay.test', 'role' => 'owner', 'branch_id' => $this->tagum->id, 'password' => 'start-1234',
        ]);
        $this->assertNull(User::where('email', 'co@tibay.test')->value('branch_id'));
    }

    #[Test]
    public function it_changes_role_and_turns_a_user_off_instead_of_deleting(): void
    {
        $cashier = $this->makeUser(Role::Cashier, $this->tagum);

        $this->actingAs($this->owner)->put("/users/{$cashier->id}", [
            'name' => $cashier->name, 'email' => $cashier->email, 'role' => 'manager', 'branch_id' => $this->tagum->id, 'active' => false,
        ])->assertRedirect('/users');

        $fresh = $cashier->fresh();
        $this->assertSame(Role::Manager, $fresh->role);
        $this->assertFalse($fresh->active);
        $this->assertSame(2, User::count());
    }

    #[Test]
    public function it_stops_the_owner_turning_off_their_own_account(): void
    {
        $this->actingAs($this->owner)->put("/users/{$this->owner->id}", [
            'name' => $this->owner->name, 'email' => $this->owner->email, 'role' => 'owner', 'branch_id' => null, 'active' => false,
        ])->assertSessionHasErrors('active');

        $this->assertTrue($this->owner->fresh()->active);
    }

    #[Test]
    public function it_stops_a_manager(): void
    {
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->get('/users')->assertForbidden();
    }

    #[Test]
    public function it_lists_users_for_the_owner(): void
    {
        $this->makeUser(Role::Cashier, $this->tagum);

        $this->actingAs($this->owner)->get('/users')->assertInertia(fn (Assert $page) => $page->component('users/index')->has('users', 2)->has('branches', 2));
    }
}
