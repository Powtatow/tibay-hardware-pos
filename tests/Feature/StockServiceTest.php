<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StockReason;
use App\Exceptions\InsufficientStock;
use App\Models\StockLog;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\StoreFixtures;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStore();
        $this->stock = app(StockService::class);
    }

    #[Test]
    public function it_adds_and_removes_stock_and_writes_a_diary_row(): void
    {
        $cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $user = $this->makeUser(Role::Manager);

        DB::transaction(fn () => $this->stock->change($cement, $this->tagum, 142000, StockReason::Adjustment, $user));
        $log = DB::transaction(fn () => $this->stock->change($cement, $this->tagum, -10000, StockReason::Sale, $user));

        $this->assertSame(132000, $this->stockOf($cement, $this->tagum));
        $this->assertSame(2, StockLog::withoutGlobalScopes()->count());
        $this->assertSame(132000, (int) $log->balance_after);
        $this->assertSame(-10000, (int) $log->change);
    }

    #[Test]
    public function it_refuses_to_go_below_zero_and_changes_nothing(): void
    {
        $plywood = $this->makeProduct('Plywood 1/4" 4x8 ft', 'sheet', 42000);
        $this->setStock($plywood, $this->tagum, 5000);

        try {
            DB::transaction(fn () => $this->stock->change($plywood, $this->tagum, -6000, StockReason::Sale, $this->makeUser(Role::Cashier)));
            $this->fail('Expected InsufficientStock');
        } catch (InsufficientStock $e) {
            $this->assertSame('Not enough stock: Plywood 1/4" 4x8 ft has 5 sheet left.', $e->getMessage());
        }

        $this->assertSame(5000, $this->stockOf($plywood, $this->tagum));
        $this->assertSame(0, StockLog::withoutGlobalScopes()->count());
    }

    #[Test]
    public function it_handles_decimal_quantities_exactly(): void
    {
        $wire = $this->makeProduct('THHN Wire 3.5mm2', 'meter', 3800);
        $this->setStock($wire, $this->tagum, 1240000);

        DB::transaction(fn () => $this->stock->change($wire, $this->tagum, -2500, StockReason::Sale, $this->makeUser(Role::Cashier)));

        $this->assertSame(1237500, $this->stockOf($wire, $this->tagum));
    }

    #[Test]
    public function it_creates_the_stock_row_when_missing(): void
    {
        $nails = $this->makeProduct('Common Nails 2"', 'kilo', 9500);

        DB::transaction(fn () => $this->stock->change($nails, $this->panabo, 25000, StockReason::TransferIn, $this->makeUser(Role::Owner)));

        $this->assertSame(25000, $this->stockOf($nails, $this->panabo));
    }

    #[Test]
    public function it_logs_without_changing_stock_for_damaged_returns(): void
    {
        $paint = $this->makeProduct('Latex Paint White 4L', 'can', 68000);
        $this->setStock($paint, $this->panabo, 4000);

        $log = DB::transaction(fn () => $this->stock->logOnly($paint, $this->panabo, StockReason::ReturnDamaged, $this->makeUser(Role::Owner), null, 1000));

        $this->assertSame(4000, $this->stockOf($paint, $this->panabo));
        $this->assertSame(0, (int) $log->change);
        $this->assertSame('1 can returned damaged', $log->note);
    }

    #[Test]
    public function it_never_lets_diary_rows_be_edited_or_deleted(): void
    {
        $cement = $this->makeProduct('Portland Cement 40kg', 'bag', 26500);
        $log = DB::transaction(fn () => $this->stock->change($cement, $this->tagum, 1000, StockReason::Adjustment, $this->makeUser(Role::Owner)));

        $this->expectException(LogicException::class);
        $log->update(['change' => 5]);
    }

}
