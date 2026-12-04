<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Exceptions\InsufficientStock;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));

        $sales = Sale::query()
            ->with(['branch:id,name', 'cashier:id,name'])
            ->when($user->isOwner(), fn ($q) => $q->forBranch($request->integer('branch') ?: null))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('date'), fn ($q, $d) => $q->whereDate('sold_at', $d))
            ->when($search !== '', fn ($q) => $q->where('receipt_no', 'like', "%{$search}%"))
            ->latest('sold_at')->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Sale $s) => [
                'id' => $s->id,
                'receipt_no' => $s->receipt_no,
                'sold_at' => $s->sold_at->format('d M Y g:i A'),
                'branch' => $s->branch->name,
                'cashier' => $s->cashier->name,
                'total' => (int) $s->total,
                'payment_method' => $s->payment_method->value,
                'status' => $s->status->value,
                'is_paper' => $s->is_paper,
            ]);

        return Inertia::render('sales/index', [
            'sales' => $sales,
            'branches' => $user->isOwner() ? Branch::orderBy('id')->get(['id', 'name']) : [],
            'filters' => [
                'q' => $search, 'status' => $request->query('status'), 'date' => $request->query('date'),
                'branch' => $request->integer('branch') ?: null,
            ],
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        $sale->load(['items.product:id,name', 'branch:id,name', 'cashier:id,name', 'returns' => fn ($q) => $q->latest()]);
        $user = $request->user();

        return Inertia::render('sales/show', [
            'sale' => [
                'id' => $sale->id,
                'receipt_no' => $sale->receipt_no,
                'sold_at' => $sale->sold_at->format('d M Y g:i A'),
                'branch' => $sale->branch->name,
                'cashier' => $sale->cashier->name,
                'subtotal' => (int) $sale->subtotal,
                'discount_amount' => (int) $sale->discount_amount,
                'discount_reason' => $sale->discount_reason,
                'total' => (int) $sale->total,
                'payment_method' => $sale->payment_method->value,
                'gcash_ref' => $sale->gcash_ref,
                'has_gcash_photo' => $sale->gcash_photo_path !== null,
                'status' => $sale->status->value,
                'void_reason' => $sale->void_reason,
                'is_paper' => $sale->is_paper,
                'items' => $sale->items->map(fn ($i) => [
                    'id' => $i->id, 'name' => $i->product->name, 'unit_name' => $i->unit_name,
                    'quantity' => (int) $i->quantity, 'unit_price' => (int) $i->unit_price, 'line_total' => (int) $i->line_total,
                ]),
                'returns' => $sale->returns->map(fn ($r) => ['id' => $r->id, 'status' => $r->status->value, 'refund_amount' => (int) $r->refund_amount]),
            ],
            'canVoid' => $user->managesBranch($sale->branch_id) && $sale->status === SaleStatus::Completed
                && ($sale->sold_at->isSameDay(now()) || ($sale->is_paper && $sale->created_at->isSameDay(now()))),
            'canAddGcashPhoto' => $sale->payment_method === PaymentMethod::Gcash && $sale->gcash_photo_path === null
                && ($user->managesBranch($sale->branch_id) || ($sale->user_id === $user->id && $sale->sold_at->isSameDay(now()))),
            'canReturn' => $sale->status === SaleStatus::Completed && $sale->sold_at->gte(now()->subDays(7)),
        ]);
    }

    /** Optional proof photo for a GCash sale. Added once: by its cashier on the sale day, or by a manager/owner any time. */
    public function addGcashPhoto(Request $request, Sale $sale): RedirectResponse
    {
        $user = $request->user();
        $isOwnSale = $sale->user_id === $user->id;
        abort_unless($isOwnSale || $user->managesBranch($sale->branch_id), 403);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']], ['photo.required' => 'Take a photo of the GCash screen.']);

        $rule = match (true) {
            $sale->payment_method !== PaymentMethod::Gcash => 'Only GCash sales can have a GCash photo.',
            $sale->gcash_photo_path !== null => 'This sale already has a GCash photo.',
            ! $user->managesBranch($sale->branch_id) && ! $sale->sold_at->isSameDay(now()) => 'Only a manager or the owner can add a GCash photo after the day of the sale.',
            default => null,
        };
        if ($rule) {
            throw ValidationException::withMessages(['photo' => $rule]);
        }

        $sale->update(['gcash_photo_path' => $request->file('photo')->store('gcash', 'local')]);

        return back()->with('success', 'GCash photo saved.');
    }

    public function gcashPhoto(Sale $sale): StreamedResponse
    {
        abort_unless($sale->gcash_photo_path, 404);
        $disk = Storage::disk('local');

        return response()->stream(fn () => print ($disk->get($sale->gcash_photo_path)), 200, [
            'Content-Type' => $disk->mimeType($sale->gcash_photo_path), 'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function void(Request $request, Sale $sale, SaleService $sales): RedirectResponse
    {
        abort_unless($request->user()->managesBranch($sale->branch_id), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Type why the sale is voided.']);

        try {
            $sales->void($sale, $request->user(), $data['reason']);
        } catch (SaleRuleViolation|InsufficientStock $e) {
            throw ValidationException::withMessages(['sale' => $e->getMessage()]);
        }

        return to_route('sales.show', $sale)->with('success', 'Sale voided. Stock is back.');
    }
}
