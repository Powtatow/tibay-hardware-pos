<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Exceptions\InsufficientStock;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashShiftService;
use App\Services\SaleService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class PosController extends Controller
{
    public function index(Request $request): Response
    {
        $branch = $this->sellingBranch($request->user(), $request->integer('branch') ?: null) ?? Branch::orderBy('id')->firstOrFail();

        return Inertia::render('pos/index', [
            'branch' => $branch->only(['id', 'name']),
            'branches' => $request->user()->isOwner() ? Branch::orderBy('id')->get(['id', 'name']) : [],
            'products' => $this->catalog($branch),
            'discountLimit' => $request->user()->discountLimitBasisPoints(),
            'paper' => false,
            // no expected cash here: the closing count is blind
            'shift' => ($shift = app(CashShiftService::class)->openShiftOf($request->user(), $branch)) ? [
                'id' => $shift->id,
                'opened_at' => $shift->opened_at->format('g:i A'),
                'opening_count' => (int) $shift->opening_count,
                'pondo' => (int) $shift->expected_pondo,
                'waitingCashOuts' => $shift->movements()->withoutGlobalScopes()->where('status', 'waiting')->count(),
            ] : null,
            'pondo' => (int) $branch->pondo,
        ]);
    }

    /** Same screen, plus the real date/time, for sales written on paper during an outage. */
    public function paperPage(Request $request): Response
    {
        return $this->index($request)->with('paper', true);
    }

    public function paperStore(Request $request, SaleService $sales): RedirectResponse
    {
        $request->validate(['sold_at' => ['required', 'date']], ['sold_at.required' => 'Enter when the sale happened.']);
        $soldAt = CarbonImmutable::parse($request->input('sold_at'));
        if ($soldAt->isFuture()) {
            throw ValidationException::withMessages(['sold_at' => 'The sale time cannot be in the future.']);
        }
        if ($soldAt->lt(now()->subDays(30))) {
            throw ValidationException::withMessages(['sold_at' => 'Paper sales older than 30 days cannot be entered.']);
        }

        return $this->store($request, $sales, $soldAt);
    }

    public function store(Request $request, SaleService $sales, ?CarbonImmutable $paperTime = null): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'branch_id' => [Rule::requiredIf($user->isOwner()), 'nullable', 'integer', 'exists:branches,id'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.product_unit_id' => ['nullable', 'integer'],
            'lines.*.qty' => ['required', 'string', 'max:20'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'cash_given' => ['nullable', 'string', 'max:20'],
            'gcash_ref' => ['nullable', 'string', 'max:40'],
            'discount' => ['nullable', 'array'],
            'discount.type' => ['nullable', 'in:percent,amount'],
            'discount.value' => ['nullable', 'string', 'max:20'],
            'discount.reason' => ['nullable', 'string', 'max:60'],
            'gcash_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], ['branch_id.required' => 'Pick which branch this sale is for.', 'gcash_photo.image' => 'The GCash photo must be a picture (jpg, png or webp).']);

        $branch = $this->sellingBranch($user, $data['branch_id'] ?? null);

        try {
            $cash = ($data['cash_given'] ?? '') === '' ? null : Money::fromInput($data['cash_given']);
            $sale = $sales->complete($user, $branch, $data['lines'], PaymentMethod::from($data['payment_method']), $cash, $data['gcash_ref'] ?? null, $data['discount'] ?? null, $paperTime, $paperTime !== null);
        } catch (SaleRuleViolation|InsufficientStock|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['sale' => $e->getMessage()]);
        }

        if ($sale->payment_method === PaymentMethod::Gcash && $request->hasFile('gcash_photo')) {
            $sale->update(['gcash_photo_path' => $request->file('gcash_photo')->store('gcash', 'local')]);
        }

        return to_route('sales.receipt', $sale);
    }

    public function receipt(Sale $sale): Response
    {
        $sale->load(['items', 'branch', 'cashier:id,name']);

        return Inertia::render('sales/receipt', [
            'sale' => [
                ...$sale->only(['id', 'receipt_no', 'discount_reason', 'gcash_ref', 'is_paper']),
                'subtotal' => (int) $sale->subtotal,
                'discount_amount' => (int) $sale->discount_amount,
                'total' => (int) $sale->total,
                'cash_given' => $sale->cash_given === null ? null : (int) $sale->cash_given,
                'change' => $sale->change === null ? null : (int) $sale->change,
                'payment_method' => $sale->payment_method->value,
                'status' => $sale->status->value,
                'sold_at' => $sale->sold_at->format('d M Y g:i A'),
                'cashier' => $sale->cashier->name,
                'branch' => $sale->branch->only(['name', 'address', 'phone']),
                'items' => $sale->items->map(fn ($i) => [
                    'name' => $i->product()->value('name'),
                    'unit_name' => $i->unit_name,
                    'quantity' => (int) $i->quantity,
                    'unit_price' => (int) $i->unit_price,
                    'line_total' => (int) $i->line_total,
                ]),
            ],
        ]);
    }

    /** Owner picks a branch; everyone else sells from their own. */
    private function sellingBranch(User $user, ?int $branchId): ?Branch
    {
        if (! $user->isOwner()) {
            return Branch::findOrFail($user->branch_id);
        }

        return $branchId ? Branch::findOrFail($branchId) : null;
    }

    private function catalog(Branch $branch): array
    {
        return Product::query()
            ->where('active', true)
            ->with(['units', 'category:id,name'])
            ->with(['stocks' => fn ($q) => $q->withoutGlobalScopes()->where('branch_id', $branch->id)])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'category' => $p->category?->name,
                'base_unit' => $p->base_unit,
                'price' => (int) $p->price,
                'low_stock_level' => (int) $p->low_stock_level,
                'stock' => (int) ($p->stocks->first()->quantity ?? 0),
                'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (int) $u->factor, 'price' => (int) $u->price])->values(),
            ])
            ->all();
    }
}
