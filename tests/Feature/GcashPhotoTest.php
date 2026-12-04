<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

/** Optional photo of the customer's GCash screen: at the sale, or added later from any logged-in device. */
class GcashPhotoTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private Product $cement;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->makeStore();
        $this->cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $this->setStock($this->cement, $this->tagum, 500000);
        $this->cashier = $this->makeUser(Role::Cashier, $this->tagum);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('gcash.png', 60, 120);
    }

    private function gcashSale(?User $by = null): Sale
    {
        return app(SaleService::class)->complete($by ?? $this->cashier, $this->tagum,
            [['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '1']],
            PaymentMethod::Gcash, null, '1009 223 4456', null);
    }

    #[Test]
    public function it_saves_an_optional_photo_with_a_gcash_sale(): void
    {
        $this->actingAs($this->cashier)->post('/sales', [
            'lines' => [['product_id' => $this->cement->id, 'product_unit_id' => '', 'qty' => '1']],
            'payment_method' => 'gcash', 'gcash_ref' => '1009 223 4456', 'gcash_photo' => $this->photo(),
        ])->assertRedirect();

        $sale = Sale::withoutGlobalScopes()->firstOrFail();
        $this->assertNotNull($sale->gcash_photo_path);
        Storage::disk('local')->assertExists($sale->gcash_photo_path);

        $this->actingAs($this->cashier)->post('/sales', [
            'lines' => [['product_id' => $this->cement->id, 'product_unit_id' => '', 'qty' => '1']],
            'payment_method' => 'gcash', 'gcash_ref' => '5555',
        ])->assertRedirect();
        $this->assertNull(Sale::withoutGlobalScopes()->latest('id')->first()->gcash_photo_path);
    }

    #[Test]
    public function it_refuses_a_file_that_is_not_a_picture(): void
    {
        $this->actingAs($this->cashier)->post('/sales', [
            'lines' => [['product_id' => $this->cement->id, 'product_unit_id' => '', 'qty' => '1']],
            'payment_method' => 'gcash', 'gcash_ref' => '1009', 'gcash_photo' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors('gcash_photo');

        $this->assertSame(0, Sale::withoutGlobalScopes()->count());
    }

    #[Test]
    public function the_cashier_can_add_the_photo_later_the_same_day_from_another_device(): void
    {
        $sale = $this->gcashSale();

        $this->actingAs($this->cashier)->post("/sales/{$sale->id}/gcash-photo", ['photo' => $this->photo()])->assertRedirect();
        $this->assertNotNull($sale->fresh()->gcash_photo_path);

        // proof can't be swapped once added
        $this->actingAs($this->cashier)->post("/sales/{$sale->id}/gcash-photo", ['photo' => $this->photo()])
            ->assertSessionHasErrors(['photo' => 'This sale already has a GCash photo.']);
    }

    #[Test]
    public function only_the_sales_cashier_today_or_a_manager_can_add_it(): void
    {
        $sale = $this->gcashSale();

        $this->actingAs($this->makeUser(Role::Cashier, $this->tagum))->post("/sales/{$sale->id}/gcash-photo", ['photo' => $this->photo()])->assertForbidden();
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->post("/sales/{$sale->id}/gcash-photo", ['photo' => $this->photo()])->assertNotFound();

        Carbon::setTestNow(now()->addDay());
        $this->actingAs($this->cashier)->post("/sales/{$sale->id}/gcash-photo", ['photo' => $this->photo()])
            ->assertSessionHasErrors(['photo' => 'Only a manager or the owner can add a GCash photo after the day of the sale.']);
        $this->actingAs($this->makeUser(Role::Manager, $this->tagum))->post("/sales/{$sale->id}/gcash-photo", ['photo' => $this->photo()])->assertRedirect();
        Carbon::setTestNow();
    }

    #[Test]
    public function cash_sales_cannot_get_a_gcash_photo_and_photos_stay_private(): void
    {
        $this->onShift($this->cashier);
        $cash = app(SaleService::class)->complete($this->cashier, $this->tagum,
            [['product_id' => $this->cement->id, 'product_unit_id' => null, 'qty' => '1']], PaymentMethod::Cash, 100000, null, null);
        $this->actingAs($this->cashier)->post("/sales/{$cash->id}/gcash-photo", ['photo' => $this->photo()])
            ->assertSessionHasErrors(['photo' => 'Only GCash sales can have a GCash photo.']);

        $sale = $this->gcashSale();
        $this->actingAs($this->cashier)->post("/sales/{$sale->id}/gcash-photo", ['photo' => $this->photo()]);
        $this->actingAs($this->cashier)->get("/sales/{$sale->id}/gcash-photo")->assertOk();
        $this->actingAs($this->makeUser(Role::Manager, $this->panabo))->get("/sales/{$sale->id}/gcash-photo")->assertNotFound();
        auth()->logout();
        $this->get("/sales/{$sale->id}/gcash-photo")->assertRedirect('/login');
    }
}
