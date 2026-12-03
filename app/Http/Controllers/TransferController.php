<?php

namespace App\Http\Controllers;

use App\Enums\TransferStatus;
use App\Exceptions\InsufficientStock;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TransferController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $rows = Transfer::query()
            ->with(['fromBranch:id,name', 'toBranch:id,name'])
            ->withCount('items')
            ->orderByRaw("case when status = 'in_transit' then 0 else 1 end")
            ->latest('sent_at')
            ->limit(100)
            ->get()
            ->map(fn (Transfer $t) => [
                'id' => $t->id,
                'code' => $this->code($t),
                'from' => $t->fromBranch->name,
                'to' => $t->toBranch->name,
                'incoming' => ! $user->isOwner() && $t->to_branch_id === $user->branch_id,
                'items_count' => $t->items_count,
                'status' => $t->status->value,
                'sent_at' => $t->sent_at->isToday() ? 'today '.$t->sent_at->format('g:i A') : $t->sent_at->format('j M'),
            ]);

        return Inertia::render('transfers/index', ['transfers' => $rows]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $from = $user->isOwner() ? Branch::find($request->integer('from')) ?? Branch::orderBy('id')->first() : $user->branch;

        return Inertia::render('transfers/create', [
            'from' => $from->only(['id', 'name']),
            'branches' => Branch::orderBy('id')->get(['id', 'name']),
            'canPickFrom' => $user->isOwner(),
            'products' => Product::where('active', true)->with('units')->orderBy('name')->get()
                ->map(fn ($p) => [
                    'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'base_unit' => $p->base_unit,
                    'stock' => (int) Stock::withoutGlobalScopes()->where(['product_id' => $p->id, 'branch_id' => $from->id])->value('quantity'),
                    'units' => $p->units->map->only(['id', 'name', 'factor'])->values(),
                ]),
        ]);
    }

    public function store(Request $request, TransferService $service): RedirectResponse
    {
        $user = $request->user();
        $fromId = $user->isOwner() ? (int) $request->input('from_branch_id') : $user->branch_id;
        $data = $request->validate([
            'from_branch_id' => [Rule::requiredIf($user->isOwner()), 'nullable', 'exists:branches,id'],
            'to_branch_id' => ['required', 'exists:branches,id', Rule::notIn([$fromId])],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.qty' => ['required', 'string', 'max:20'],
        ], ['to_branch_id.not_in' => 'Pick a different branch to send to.']);

        try {
            $transfer = $service->send(Branch::findOrFail($fromId), Branch::findOrFail($data['to_branch_id']), $data['items'], $user);
        } catch (SaleRuleViolation|InsufficientStock $e) {
            throw ValidationException::withMessages(['transfer' => $e->getMessage()]);
        }

        return to_route('transfers.show', $transfer)->with('success', 'Stock sent. It is on the way.');
    }

    public function show(Request $request, Transfer $transfer): Response
    {
        $transfer->load(['items.product:id,name,base_unit', 'fromBranch:id,name', 'toBranch:id,name', 'sender:id,name']);
        $user = $request->user();
        $toNow = Stock::withoutGlobalScopes()->where('branch_id', $transfer->to_branch_id)
            ->whereIn('product_id', $transfer->items->pluck('product_id'))->pluck('quantity', 'product_id');
        $inTransit = $transfer->status === TransferStatus::InTransit;

        return Inertia::render('transfers/show', [
            'transfer' => [
                'id' => $transfer->id,
                'code' => $this->code($transfer),
                'from' => $transfer->fromBranch->name,
                'to' => $transfer->toBranch->name,
                'status' => $transfer->status->value,
                'sent_at' => $transfer->sent_at->format('j M g:i A'),
                'sender' => $transfer->sender->name,
                'received_at' => $transfer->received_at?->format('j M g:i A'),
                'cancelled_at' => $transfer->cancelled_at?->format('j M g:i A'),
                'items' => $transfer->items->map(fn ($i) => [
                    'name' => $i->product->name,
                    'base_unit' => $i->product->base_unit,
                    'quantity' => (int) $i->quantity,
                    'to_now' => (int) ($toNow[$i->product_id] ?? 0),
                ]),
            ],
            'canReceive' => $inTransit && $user->managesBranch($transfer->to_branch_id),
            'canCancel' => $inTransit && $user->managesBranch($transfer->from_branch_id),
        ]);
    }

    public function receive(Request $request, Transfer $transfer, TransferService $service): RedirectResponse
    {
        abort_unless($request->user()->managesBranch($transfer->to_branch_id), 403);

        return $this->act(fn () => $service->receive($transfer, $request->user()), $transfer, 'Received. Stock added.');
    }

    public function cancel(Request $request, Transfer $transfer, TransferService $service): RedirectResponse
    {
        abort_unless($request->user()->managesBranch($transfer->from_branch_id), 403);

        return $this->act(fn () => $service->cancel($transfer, $request->user()), $transfer, 'Cancelled. Stock is back.');
    }

    private function act(callable $fn, Transfer $transfer, string $message): RedirectResponse
    {
        try {
            $fn();
        } catch (SaleRuleViolation|InsufficientStock $e) {
            throw ValidationException::withMessages(['transfer' => $e->getMessage()]);
        }

        return to_route('transfers.show', $transfer)->with('success', $message);
    }

    private function code(Transfer $t): string
    {
        return 'TR-'.str_pad((string) $t->id, 4, '0', STR_PAD_LEFT);
    }
}
