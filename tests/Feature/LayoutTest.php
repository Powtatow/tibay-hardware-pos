<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\TransferStatus;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Transfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    #[Test]
    public function it_shares_alert_counts_and_branch_with_every_page(): void
    {
        $this->makeStore();
        $cashier = $this->makeUser(Role::Cashier, $this->panabo);
        $sale = Sale::withoutGlobalScopes()->create([
            'branch_id' => $this->panabo->id, 'user_id' => $cashier->id, 'receipt_no' => 'P-000001',
            'subtotal' => 77000, 'total' => 77000, 'payment_method' => PaymentMethod::Cash, 'sold_at' => now(),
        ]);
        SaleReturn::withoutGlobalScopes()->create([
            'sale_id' => $sale->id, 'branch_id' => $this->panabo->id, 'requested_by' => $cashier->id,
            'reason' => 'Dented can', 'refund_amount' => 77000, 'requested_at' => now(),
        ]);
        Transfer::withoutGlobalScopes()->create([
            'from_branch_id' => $this->tagum->id, 'to_branch_id' => $this->panabo->id, 'status' => TransferStatus::InTransit,
            'created_by' => $this->makeUser(Role::Manager, $this->tagum)->id, 'sent_at' => now(),
        ]);

        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('alerts.returnsWaiting', 1)
                ->where('alerts.transfersIncoming', 1)
                ->where('auth.branchName', 'Panabo')
                ->where('auth.user.role', 'manager'));

        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('alerts.returnsWaiting', 0)
                ->where('alerts.transfersIncoming', 0));
    }
}
