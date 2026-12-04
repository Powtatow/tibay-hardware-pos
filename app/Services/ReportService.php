<?php

namespace App\Services;

use App\Enums\ReturnStatus;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Stock;
use App\Models\Transfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Numbers for reports and the dashboard. Branch scopes already limit managers to their own branch. */
class ReportService
{
    /** Branches this person may see, optionally narrowed by the owner's filter. */
    public function branches(User $user, ?int $only = null)
    {
        return Branch::orderBy('id')
            ->when(! $user->isOwner(), fn ($q) => $q->whereKey($user->branch_id))
            ->when($only, fn ($q) => $q->whereKey($only))
            ->get(['id', 'name']);
    }

    public function report(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $branchId): array
    {
        $branchId = $user->isOwner() ? $branchId : null;
        $sales = fn () => Sale::query()->where('sales.status', SaleStatus::Completed)
            ->whereBetween('sales.sold_at', [$from->startOfDay(), $to->endOfDay()])
            ->forBranch($branchId);

        $branches = $this->branches($user, $branchId);
        $byBranch = $sales()->selectRaw('sales.branch_id, sum(sales.total) as total, count(*) as cnt')->groupBy('sales.branch_id')->get()->keyBy('branch_id');

        return [
            'totals' => [
                'sales' => (int) $sales()->sum('sales.total'),
                'count' => $sales()->count(),
                'discounts' => (int) $sales()->sum('sales.discount_amount'),
                'refunds' => (int) SaleReturn::query()->where('status', ReturnStatus::Approved)
                    ->whereBetween('decided_at', [$from->startOfDay(), $to->endOfDay()])->forBranch($branchId)->sum('refund_amount'),
            ],
            'byBranch' => $branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'total' => (int) ($byBranch[$b->id]->total ?? 0), 'count' => (int) ($byBranch[$b->id]->cnt ?? 0)])->values()->all(),
            'best' => $sales()->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'products.id', '=', 'sale_items.product_id')
                ->selectRaw('products.name, products.base_unit, sum(sale_items.line_total) as amount, sum(sale_items.quantity * sale_items.factor) / 1000 as qty')
                ->groupBy('products.id', 'products.name', 'products.base_unit')
                ->orderByDesc('amount')->limit(10)->get()
                ->map(fn ($r) => ['name' => $r->name, 'base_unit' => $r->base_unit, 'amount' => (int) $r->amount, 'qty' => (int) $r->qty])->all(),
            'byCashier' => $sales()->join('users', 'users.id', '=', 'sales.user_id')->join('branches', 'branches.id', '=', 'sales.branch_id')
                ->selectRaw('users.name, branches.name as branch, count(*) as cnt, sum(sales.total) as amount, sum(sales.discount_amount) as discounts')
                ->groupBy('users.id', 'users.name', 'branches.name')->orderByDesc('amount')->get()
                ->map(fn ($r) => ['name' => $r->name, 'branch' => $r->branch, 'count' => (int) $r->cnt, 'amount' => (int) $r->amount, 'discounts' => (int) $r->discounts])->all(),
            'lowStock' => $this->lowStock($branchId),
            'cashDifferences' => CashShift::query()->forBranch($branchId)->where('cash_shifts.status', 'closed')
                ->whereBetween('cash_shifts.closed_at', [$from->startOfDay(), $to->endOfDay()])
                ->join('users', 'users.id', '=', 'cash_shifts.user_id')->join('branches', 'branches.id', '=', 'cash_shifts.branch_id')
                ->selectRaw('users.name, branches.name as branch, count(*) as shifts, sum(case when difference < 0 then -difference else 0 end) as short, sum(case when difference > 0 then difference else 0 end) as over_amount')
                ->groupBy('users.id', 'users.name', 'branches.name')->orderByDesc('short')->get()
                ->map(fn ($r) => ['name' => $r->name, 'branch' => $r->branch, 'shifts' => (int) $r->shifts, 'short' => (int) $r->short, 'over' => (int) $r->over_amount])->all(),
            'stockValue' => Stock::query()->forBranch($branchId)->join('products', 'products.id', '=', 'stocks.product_id')
                ->join('branches', 'branches.id', '=', 'stocks.branch_id')
                ->selectRaw('branches.name, sum(products.cost * stocks.quantity) / 1000 as value')
                ->groupBy('branches.id', 'branches.name')->orderBy('branches.id')->get()
                ->map(fn ($r) => ['name' => $r->name, 'value' => (int) $r->value])->all(),
            'transfers' => Transfer::query()->with(['fromBranch:id,name', 'toBranch:id,name'])->withCount('items')
                ->whereBetween('sent_at', [$from->startOfDay(), $to->endOfDay()])->latest('sent_at')->limit(50)->get()
                ->map(fn ($t) => ['code' => 'TR-'.str_pad((string) $t->id, 4, '0', STR_PAD_LEFT), 'from' => $t->fromBranch->name, 'to' => $t->toBranch->name, 'items' => $t->items_count, 'status' => $t->status->value, 'sent_at' => $t->sent_at->format('d M Y')])->all(),
        ];
    }

    public function gcashCount(string $state, ?CarbonImmutable $since = null): int
    {
        return Sale::query()->where('gcash_check', $state)->when($since, fn ($q) => $q->where('sold_at', '>=', $since))->count()
            + SaleReturn::query()->where('gcash_check', $state)->when($since, fn ($q) => $q->where('decided_at', '>=', $since))->count();
    }

    public function lowStock(?int $branchId = null): array
    {
        return Stock::query()->forBranch($branchId)
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->join('branches', 'branches.id', '=', 'stocks.branch_id')
            ->where('products.active', true)
            ->whereColumn('stocks.quantity', '<=', 'products.low_stock_level')
            ->orderBy('stocks.quantity')
            ->get(['products.name', 'products.base_unit', 'branches.name as branch', 'stocks.quantity', 'products.low_stock_level'])
            ->map(fn ($r) => ['name' => $r->name, 'base_unit' => $r->base_unit, 'branch' => $r->branch, 'quantity' => (int) $r->quantity, 'level' => (int) $r->low_stock_level])->all();
    }

    public function dashboard(User $user): array
    {
        $branches = $this->branches($user);
        $today = CarbonImmutable::today();
        $start = $today->subDays(13);

        $daily = Sale::query()->where('status', SaleStatus::Completed)->where('sold_at', '>=', $start)
            ->selectRaw('date(sold_at) as d, branch_id, sum(total) as total')->groupBy('d', 'branch_id')->get();
        $todayRows = Sale::query()->where('status', SaleStatus::Completed)->where('sold_at', '>=', $today)
            ->selectRaw('branch_id, sum(total) as total, count(*) as cnt')->groupBy('branch_id')->get()->keyBy('branch_id');
        $low = collect($this->lowStock());
        $waiting = SaleReturn::query()->where('status', ReturnStatus::Waiting)->selectRaw('branch_id, count(*) as cnt')->groupBy('branch_id')->pluck('cnt', 'branch_id');

        return [
            'branches' => $branches->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'salesToday' => (int) ($todayRows[$b->id]->total ?? 0),
                'salesCount' => (int) ($todayRows[$b->id]->cnt ?? 0),
                'lowStock' => $low->where('branch', $b->name)->count(),
                'returnsWaiting' => (int) ($waiting[$b->id] ?? 0),
            ])->values()->all(),
            'last14' => collect(range(0, 13))->map(function ($i) use ($start, $daily, $branches) {
                $day = $start->addDays($i);

                return [
                    'date' => $day->toDateString(),
                    'label' => $day->isToday() ? 'Today' : ($day->day === 1 ? $day->format('j M') : (string) $day->day),
                    'full' => $day->isToday() ? 'Today' : $day->format('D j M'),
                    'byBranch' => $branches->mapWithKeys(fn ($b) => [$b->id => (int) ($daily->first(fn ($r) => $r->d === $day->toDateString() && (int) $r->branch_id === $b->id)->total ?? 0)])->all(),
                ];
            })->all(),
            'attention' => [
                'returns' => SaleReturn::query()->where('status', ReturnStatus::Waiting)->with('branch:id,name')->latest('requested_at')->limit(5)->get()
                    ->map(fn ($r) => ['id' => $r->id, 'code' => 'RT-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT), 'branch' => $r->branch->name, 'amount' => (int) $r->refund_amount, 'reason' => $r->reason])->all(),
                'transfers' => Transfer::query()->where('status', 'in_transit')->with(['fromBranch:id,name', 'toBranch:id,name'])->withCount('items')->latest('sent_at')->limit(5)->get()
                    ->map(fn ($t) => ['id' => $t->id, 'code' => 'TR-'.str_pad((string) $t->id, 4, '0', STR_PAD_LEFT), 'from' => $t->fromBranch->name, 'to' => $t->toBranch->name, 'items' => $t->items_count, 'sent_at' => $t->sent_at->format('g:i A')])->all(),
                'lowStock' => $low->count(),
                'shortShifts' => CashShift::query()->with(['cashier:id,name', 'branch:id,name'])->where('status', 'closed')
                    ->where('difference', '!=', 0)->where('closed_at', '>=', $today->subDays(7))->latest('closed_at')->limit(5)->get()
                    ->map(fn ($s) => ['id' => $s->id, 'cashier' => $s->cashier->name, 'branch' => $s->branch->name, 'difference' => (int) $s->difference, 'date' => $s->closed_at->format('D j M')])->all(),
                'cashOutsWaiting' => CashMovement::query()->where('status', 'waiting')->count(),
                'gcashUnchecked' => $this->gcashCount('unchecked'),
                'gcashNotFound' => $this->gcashCount('not_found', $today->subDays(30)),
            ],
        ];
    }
}
