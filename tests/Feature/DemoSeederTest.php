<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_a_working_demo_store(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(['Tagum', 'Panabo'], Branch::orderBy('id')->pluck('name')->all());
        $this->assertSame(6, User::where('email', 'like', '%@tibay.test')->count());
        $this->assertGreaterThanOrEqual(300, Product::count());
        $this->assertSame(0, Product::whereHas('stocks', null, '<', 2)->count());
    }
}
