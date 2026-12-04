<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\CashShiftService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Cash shifts, cash in/out, GCash checks and the pondo setting. */
class ShiftController extends Controller
{
    private const PESOS = ['required', 'string', 'max:15'];

    public function __construct(private CashShiftService $shifts) {}

    public function index(Request $request): Response
    {
        $rows = CashShift::query()->with(['cashier:id,name', 'branch:id,name'])
            ->when($request->query('only') === 'differences', fn ($q) => $q->where('difference', '!=', 0))
            ->when($request->user()->isOwner(), fn ($q) => $q->forBranch($request->integer('branch') ?: null))
            ->latest('opened_at')->paginate(30)->withQueryString()
            ->through(fn (CashShift $s) => [
                'id' => $s->id, 'cashier' => $s->cashier->name, 'branch' => $s->branch->name,
                'opened_at' => $s->opened_at->format('D j M g:i A'), 'status' => $s->status,
                'expected' => $s->expected === null ? null : (int) $s->expected,
                'counted' => $s->counted === null ? null : (int) $s->counted,
                'difference' => $s->difference === null ? null : (int) $s->difference,
            ]);
        $waiting = CashMovement::query()->with(['requester:id,name', 'branch:id,name'])->where('status', 'waiting')->latest()->get()
            ->map(fn ($m) => $this->movement($m));

        return Inertia::render('shifts/index', [
            'shifts' => $rows, 'waitingCashOuts' => $waiting,
            'filters' => ['only' => $request->query('only'), 'branch' => $request->integer('branch') ?: null],
            'branches' => $request->user()->isOwner() ? Branch::orderBy('id')->get(['id', 'name']) : [],
        ]);
    }

    public function show(Request $request, CashShift $shift): Response
    {
        $user = $request->user();
        // cashiers see only their own shift, and only after it is closed (the count is blind)
        abort_unless($user->managesBranch($shift->branch_id) || ($shift->user_id === $user->id && ! $shift->isOpen()), 404);
        $shift->load(['cashier:id,name', 'branch:id,name', 'notes.user:id,name']);
        $sales = Sale::withoutGlobalScopes()->where('cash_shift_id', $shift->id)->orderBy('sold_at')->get();
        $refunds = SaleReturn::withoutGlobalScopes()->where('cash_shift_id', $shift->id)->where('status', 'approved')->get();
        $moves = CashMovement::withoutGlobalScopes()->with(['requester:id,name'])->where('cash_shift_id', $shift->id)->oldest()->get();
        $isOpen = $shift->isOpen();

        return Inertia::render('shifts/show', [
            'shift' => [
                'id' => $shift->id, 'cashier' => $shift->cashier->name, 'branch' => $shift->branch->name, 'status' => $shift->status,
                'opened_at' => $shift->opened_at->format('D j M Y g:i A'), 'closed_at' => $shift->closed_at?->format('D j M Y g:i A'),
                'expected_pondo' => (int) $shift->expected_pondo, 'opening_count' => (int) $shift->opening_count,
                'expected' => $isOpen ? $this->shifts->expected($shift) : (int) $shift->expected,
                'counted' => $shift->counted === null ? null : (int) $shift->counted,
                'difference' => $shift->difference === null ? null : (int) $shift->difference,
                'cash_sales' => (int) $sales->where('payment_method', PaymentMethod::Cash)->where('status.value', 'completed')->sum('total'),
                'gcash_sales' => (int) $sales->where('payment_method', PaymentMethod::Gcash)->where('status.value', 'completed')->sum('total'),
                'cash_refunds' => (int) $refunds->where('refund_method', PaymentMethod::Cash)->sum('refund_amount'),
                'sales' => $sales->map(fn ($s) => [
                    'id' => $s->id, 'receipt_no' => $s->receipt_no, 'at' => $s->sold_at->format('g:i A'), 'total' => (int) $s->total,
                    'method' => $s->payment_method->value, 'status' => $s->status->value, 'gcash_ref' => $s->gcash_ref, 'gcash_check' => $s->gcash_check, 'has_photo' => $s->gcash_photo_path !== null,
                ]),
                'movements' => $moves->map(fn ($m) => $this->movement($m)),
                'notes' => $shift->notes->map(fn ($n) => ['note' => $n->note, 'by' => $n->user->name, 'at' => $n->created_at->format('j M g:i A')]),
            ],
            'canNote' => $user->isOwner(),
            'canSeePhotos' => $user->managesBranch($shift->branch_id),
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['opening_count' => self::PESOS, 'branch_id' => ['nullable', 'exists:branches,id']]);
        $branch = Branch::findOrFail($user->isOwner() ? ($data['branch_id'] ?? Branch::orderBy('id')->value('id')) : $user->branch_id);
        $this->attempt('shift', fn () => $this->shifts->open($user, $branch, $this->pesos($data['opening_count'], 'opening_count')));

        return to_route('pos.index', $user->isOwner() ? ['branch' => $branch->id] : [])->with('success', 'Shift started.');
    }

    public function close(Request $request, CashShift $shift): RedirectResponse
    {
        abort_unless($shift->user_id === $request->user()->id, 403);
        $data = $request->validate(['counted' => self::PESOS]);
        $this->attempt('shift', fn () => $this->shifts->close($shift, $request->user(), $this->pesos($data['counted'], 'counted')));

        return to_route('shifts.show', $shift);
    }

    public function cashIn(Request $request, CashShift $shift): RedirectResponse
    {
        abort_unless($shift->user_id === $request->user()->id, 403);
        $data = $request->validate(['amount' => self::PESOS, 'reason' => ['required', 'string', 'max:120']]);
        $this->attempt('shift', fn () => $this->shifts->cashIn($shift, $request->user(), $this->pesos($data['amount'], 'amount'), $data['reason']));

        return back()->with('success', 'Cash in recorded.');
    }

    public function cashOut(Request $request, CashShift $shift): RedirectResponse
    {
        abort_unless($shift->user_id === $request->user()->id, 403);
        $data = $request->validate([
            'amount' => self::PESOS,
            'reason' => ['required', 'string', 'max:120'],
            'paid_to' => ['required', 'string', 'max:120'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], ['photo.required' => 'Take a photo of the receipt.', 'paid_to.required' => 'Type who got the money.']);
        $this->attempt('shift', fn () => $this->shifts->requestCashOut($shift, $request->user(), $this->pesos($data['amount'], 'amount'), $data['reason'], $data['paid_to'], $request->file('photo')));

        return back()->with('success', 'Cash out sent for approval. Wait for approval before handing over the money.');
    }

    public function approveCashOut(Request $request, CashMovement $movement): RedirectResponse
    {
        $this->attempt('cash_out', fn () => $this->shifts->decideCashOut($movement, $request->user(), true));

        return back()->with('success', 'Cash out approved.');
    }

    public function rejectCashOut(Request $request, CashMovement $movement): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:200']], ['note.required' => 'Type why the cash out is rejected.']);
        $this->attempt('cash_out', fn () => $this->shifts->decideCashOut($movement, $request->user(), false, $data['note']));

        return back()->with('success', 'Cash out rejected.');
    }

    public function photo(CashMovement $movement): StreamedResponse
    {
        abort_unless($movement->photo_path, 404);

        return response()->stream(function () use ($movement) {
            echo \Illuminate\Support\Facades\Storage::disk('local')->get($movement->photo_path);
        }, 200, ['Content-Type' => \Illuminate\Support\Facades\Storage::disk('local')->mimeType($movement->photo_path), 'Cache-Control' => 'private, max-age=3600']);
    }

    public function note(Request $request, CashShift $shift): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $shift->notes()->create(['user_id' => $request->user()->id, 'note' => $data['note']]);

        return back()->with('success', 'Note added.');
    }

    public function gcash(Request $request): Response
    {
        $show = $request->query('show', 'unchecked');
        $map = fn (string $kind) => fn ($r) => [
            'kind' => $kind, 'id' => $r->id, 'ref' => $r->gcash_ref, 'has_photo' => $kind === 'sale' && $r->gcash_photo_path !== null, 'branch' => $r->branch->name, 'check' => $r->gcash_check,
            'amount' => (int) ($kind === 'sale' ? $r->total : $r->refund_amount),
            'label' => $kind === 'sale' ? "Sale {$r->receipt_no}" : 'Refund RT-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT),
            'at' => ($kind === 'sale' ? $r->sold_at : $r->decided_at)->format('D j M g:i A'),
            'sort' => ($kind === 'sale' ? $r->sold_at : $r->decided_at)->timestamp,
        ];
        $filter = fn ($q) => $show === 'all' ? $q->whereNotNull('gcash_check') : $q->where('gcash_check', $show);
        $rows = Sale::query()->with('branch:id,name')->tap($filter)->latest('sold_at')->limit(200)->get()->map($map('sale'))
            ->concat(SaleReturn::query()->with('branch:id,name')->tap($filter)->latest('decided_at')->limit(100)->get()->map($map('refund')))
            ->sortByDesc('sort')->values();

        return Inertia::render('gcash/index', ['rows' => $rows, 'show' => $show]);
    }

    public function checkSale(Request $request, Sale $sale): RedirectResponse
    {
        return $this->check($request, $sale);
    }

    public function checkReturn(Request $request, SaleReturn $return): RedirectResponse
    {
        return $this->check($request, $return);
    }

    public function branches(): Response
    {
        return Inertia::render('branches/index', ['branches' => Branch::orderBy('id')->get(['id', 'name', 'pondo'])
            ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'pondo' => number_format($b->pondo / 100, 2, '.', '')])]);
    }

    public function saveBranches(Request $request): RedirectResponse
    {
        $data = $request->validate(['pondo' => ['required', 'array'], 'pondo.*' => self::PESOS]);
        foreach ($data['pondo'] as $id => $value) {
            Branch::whereKey($id)->update(['pondo' => $this->pesos($value, "pondo.{$id}")]);
        }

        return back()->with('success', 'Pondo saved. It applies to shifts started from now on.');
    }

    private function check(Request $request, Sale|SaleReturn $row): RedirectResponse
    {
        $data = $request->validate(['result' => ['required', 'in:found,not_found']]);
        $this->attempt('gcash', fn () => $this->shifts->checkGcash($row, $request->user(), $data['result'] === 'found'));

        return back();
    }

    private function movement(CashMovement $m): array
    {
        return [
            'id' => $m->id, 'type' => $m->type, 'amount' => (int) $m->amount, 'reason' => $m->reason, 'paid_to' => $m->paid_to,
            'status' => $m->status, 'by' => $m->requester->name, 'branch' => $m->branch?->name, 'at' => $m->created_at->format('D j M g:i A'),
            'has_photo' => (bool) $m->photo_path, 'decision_note' => $m->decision_note, 'user_id' => $m->user_id,
        ];
    }

    private function pesos(string $value, string $field): int
    {
        try {
            return Money::fromInput($value);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function attempt(string $key, callable $fn): mixed
    {
        try {
            return $fn();
        } catch (SaleRuleViolation $e) {
            throw ValidationException::withMessages([$key => $e->getMessage()]);
        }
    }
}
