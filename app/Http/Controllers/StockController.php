<?php

namespace App\Http\Controllers;

use App\Enums\AdjustmentReason;
use App\Enums\StockReason;
use App\Exceptions\InsufficientStock;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockLog;
use App\Services\SaleService;
use App\Services\StockService;
use App\Support\Qty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Stock fixes (damaged, lost, recount) and the read-only stock diary. */
class StockController extends Controller
{
    public function adjustPage(Request $request): Response
    {
        return Inertia::render('stock/adjust', [
            'branches' => $request->user()->isOwner() ? Branch::orderBy('id')->get(['id', 'name']) : [],
            'products' => Product::orderBy('name')->get(['id', 'name', 'sku', 'base_unit']),
            'reasons' => array_map(fn ($r) => $r->value, AdjustmentReason::cases()),
            'productId' => $request->integer('product') ?: null,
        ]);
    }

    public function adjust(Request $request, StockService $stock): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'branch_id' => [Rule::requiredIf($user->isOwner()), 'nullable', 'exists:branches,id'],
            'product_id' => ['required', 'exists:products,id'],
            'direction' => ['required', 'in:add,remove'],
            'qty' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'reason' => ['required', Rule::enum(AdjustmentReason::class)],
            'note' => [Rule::requiredIf($request->input('reason') === AdjustmentReason::Other->value), 'nullable', 'string', 'max:200'],
        ], ['note.required' => 'Write a short note when the reason is Other.', 'qty.regex' => 'Enter a quantity like 2 or 2.5.']);

        $branch = Branch::findOrFail($user->isOwner() ? $data['branch_id'] : $user->branch_id);
        $product = Product::findOrFail($data['product_id']);
        $change = Qty::fromInput($data['qty']) * ($data['direction'] === 'remove' ? -1 : 1);
        if ($change === 0) {
            throw ValidationException::withMessages(['qty' => 'Enter a quantity above 0.']);
        }

        try {
            DB::transaction(function () use ($branch, $product, $change, $data, $user, $stock) {
                $adj = StockAdjustment::withoutGlobalScopes()->create([
                    'branch_id' => $branch->id, 'product_id' => $product->id, 'change' => $change,
                    'reason' => $data['reason'], 'note' => $data['note'] ?? null, 'user_id' => $user->id,
                ]);
                $note = ucfirst($data['reason']).(($data['note'] ?? '') !== '' ? ': '.$data['note'] : '');
                $stock->change($product, $branch, $change, StockReason::Adjustment, $user, $adj, $note);
            });
        } catch (InsufficientStock $e) {
            throw ValidationException::withMessages(['qty' => $e->getMessage()]);
        }

        return to_route('diary.index')->with('success', 'Stock fixed and written in the diary.');
    }

    public function diary(Request $request): Response
    {
        $user = $request->user();
        $logs = StockLog::query()
            ->with(['product:id,name,base_unit', 'branch:id,name', 'user:id,name'])
            ->when($user->isOwner(), fn ($q) => $q->forBranch($request->integer('branch') ?: null))
            ->when($request->integer('product'), fn ($q, $p) => $q->where('product_id', $p))
            ->when($request->query('reason'), fn ($q, $r) => $q->where('reason', $r))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (StockLog $l) => [
                'id' => $l->id,
                'at' => $l->created_at->format('d M Y g:i A'),
                'product' => $l->product->name,
                'base_unit' => $l->product->base_unit,
                'branch' => $l->branch->name,
                'change' => (int) $l->change,
                'balance_after' => (int) $l->balance_after,
                'reason' => $l->reason->value,
                'note' => $l->note,
                'user' => $l->user->name,
                'link' => match ($l->ref_type) {
                    'App\Models\Sale' => "/sales/{$l->ref_id}",
                    'App\Models\SaleReturn' => "/returns/{$l->ref_id}",
                    'App\Models\Transfer' => "/transfers/{$l->ref_id}",
                    default => null,
                },
            ]);

        return Inertia::render('diary/index', [
            'logs' => $logs,
            'branches' => $user->isOwner() ? Branch::orderBy('id')->get(['id', 'name']) : [],
            'reasons' => array_map(fn ($r) => $r->value, StockReason::cases()),
            'filters' => $request->only(['branch', 'product', 'reason', 'from', 'to']),
        ]);
    }
}
