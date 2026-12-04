<?php

namespace App\Http\Middleware;

use App\Enums\ReturnStatus;
use App\Enums\Role;
use App\Enums\TransferStatus;
use App\Models\CashMovement;
use App\Models\SaleReturn;
use App\Services\ReportService;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    /** Badge counts for the menu. Branch scopes already limit what managers see. */
    private function alerts(Request $request): array
    {
        $user = $request->user();
        if (! $user || $user->role === Role::Cashier) {
            return ['returnsWaiting' => 0, 'transfersIncoming' => 0, 'cashOutsWaiting' => 0, 'gcashUnchecked' => 0];
        }

        return [
            'returnsWaiting' => SaleReturn::where('status', ReturnStatus::Waiting)->count(),
            'transfersIncoming' => Transfer::where('status', TransferStatus::InTransit)
                ->when(! $user->isOwner(), fn ($q) => $q->where('to_branch_id', $user->branch_id))
                ->count(),
            'cashOutsWaiting' => CashMovement::where('status', 'waiting')->count(),
            'gcashUnchecked' => app(ReportService::class)->gcashCount('unchecked'),
        ];
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'branchName' => fn () => $request->user()?->branch?->name ?? ($request->user() ? 'All branches' : null),
            ],
            'alerts' => fn () => $this->alerts($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
