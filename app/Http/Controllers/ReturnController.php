<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use App\Exceptions\InsufficientStock;
use App\Exceptions\SaleRuleViolation;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReturnController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->query('status', 'waiting');

        $returns = SaleReturn::query()
            ->with(['sale:id,receipt_no', 'branch:id,name', 'requester:id,name'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('requested_at')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (SaleReturn $r) => [
                'id' => $r->id,
                'code' => $this->code($r),
                'receipt_no' => $r->sale->receipt_no,
                'branch' => $r->branch->name,
                'reason' => $r->reason,
                'refund_amount' => (int) $r->refund_amount,
                'status' => $r->status->value,
                'requested_at' => $r->requested_at->format('d M g:i A'),
                'requested_by' => $r->requester->name,
            ]);

        return Inertia::render('returns/index', ['returns' => $returns, 'status' => $status]);
    }

    public function create(Request $request, ReturnService $service): Response
    {
        $sale = $request->integer('sale') ? Sale::with('items.product:id,name')->findOrFail($request->integer('sale')) : null;
        if (! $sale && $request->query('receipt')) {
            $sale = Sale::with('items.product:id,name')->where('receipt_no', strtoupper(trim($request->query('receipt'))))->first();
        }
        $remaining = $sale ? $service->remaining($sale) : [];

        return Inertia::render('returns/create', [
            'sale' => $sale ? [
                'id' => $sale->id,
                'receipt_no' => $sale->receipt_no,
                'sold_at' => $sale->sold_at->format('d M Y g:i A'),
                'status' => $sale->status->value,
                'items' => $sale->items->map(fn ($i) => [
                    'id' => $i->id, 'name' => $i->product->name, 'unit_name' => $i->unit_name,
                    'quantity' => (int) $i->quantity, 'remaining' => $remaining[$i->id] ?? 0,
                ]),
            ] : null,
            'notFound' => ! $sale && $request->query('receipt') ? $request->query('receipt') : null,
        ]);
    }

    public function store(Request $request, ReturnService $service): RedirectResponse
    {
        $data = $request->validate([
            'sale_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.qty' => ['nullable', 'string', 'max:20'],
            'items.*.condition' => ['required', 'in:good,damaged'],
        ], ['reason.required' => "Type the customer's reason for the return."]);
        $sale = Sale::findOrFail($data['sale_id']);

        $items = array_values(array_filter($data['items'], fn ($i) => ($i['qty'] ?? '') !== ''));
        $return = $this->attempt(fn () => $service->request($sale, $request->user(), $items, $data['reason']));

        return to_route('returns.show', $return)->with('success', 'Return sent for approval.');
    }

    public function show(Request $request, SaleReturn $return): Response
    {
        $return->load(['items.saleItem.product:id,name', 'sale:id,receipt_no,sold_at', 'branch:id,name', 'requester:id,name']);

        return Inertia::render('returns/show', [
            'ret' => [
                'id' => $return->id,
                'code' => $this->code($return),
                'branch' => $return->branch->name,
                'sale_id' => $return->sale_id,
                'receipt_no' => $return->sale->receipt_no,
                'sold_at' => $return->sale->sold_at->format('j M'),
                'reason' => $return->reason,
                'status' => $return->status->value,
                'refund_amount' => (int) $return->refund_amount,
                'refund_method' => $return->refund_method?->value,
                'decision_note' => $return->decision_note,
                'requested_by' => $return->requester->name,
                'requested_at' => $return->requested_at->format('d M g:i A'),
                'items' => $return->items->map(fn ($ri) => [
                    'name' => $ri->saleItem->product->name,
                    'unit_name' => $ri->saleItem->unit_name,
                    'quantity' => (int) $ri->quantity,
                    'unit_price' => (int) $ri->saleItem->unit_price,
                    'refund_line' => (int) $ri->refund_line,
                    'condition' => $ri->condition->value,
                ]),
            ],
            'canDecide' => $return->status === ReturnStatus::Waiting && $request->user()->managesBranch($return->branch_id),
        ]);
    }

    public function approve(Request $request, SaleReturn $return, ReturnService $service): RedirectResponse
    {
        abort_unless($request->user()->managesBranch($return->branch_id), 403);
        $data = $request->validate([
            'refund_method' => ['required', Rule::enum(PaymentMethod::class)],
            'gcash_ref' => ['nullable', 'string', 'max:40'],
        ]);
        $this->attempt(fn () => $service->approve($return, $request->user(), PaymentMethod::from($data['refund_method']), $data['gcash_ref'] ?? null));

        return to_route('returns.show', $return)->with('success', 'Return approved. Refund '.number_format($return->refund_amount / 100, 2).' pesos.');
    }

    public function reject(Request $request, SaleReturn $return, ReturnService $service): RedirectResponse
    {
        abort_unless($request->user()->managesBranch($return->branch_id), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Type why the return is rejected.']);
        $this->attempt(fn () => $service->reject($return, $request->user(), $data['note']));

        return to_route('returns.show', $return)->with('success', 'Return rejected.');
    }

    private function attempt(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (SaleRuleViolation|InsufficientStock $e) {
            throw ValidationException::withMessages(['return' => $e->getMessage()]);
        }
    }

    private function code(SaleReturn $r): string
    {
        return 'RT-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT);
    }
}
