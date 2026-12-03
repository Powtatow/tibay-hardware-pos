<?php

namespace App\Http\Controllers;

use App\Exports\SalesReportExport;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function dashboard(Request $request, ReportService $reports): Response|RedirectResponse
    {
        if (! $request->user()->isOwner() && ! $request->user()->isManager()) {
            return to_route('pos.index');
        }

        $hour = now()->hour;

        return Inertia::render('dashboard', [
            ...$reports->dashboard($request->user()),
            'greeting' => ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening')).', '.strtok($request->user()->name, ' '),
            'today' => now()->format('l, j M Y'),
        ]);
    }

    public function index(Request $request, ReportService $reports): Response
    {
        [$from, $to, $branch] = $this->filters($request);

        return Inertia::render('reports/index', [
            ...$reports->report($request->user(), $from, $to, $branch),
            'branches' => $reports->branches($request->user()),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch' => $branch],
            'canPickBranch' => $request->user()->isOwner(),
        ]);
    }

    public function export(Request $request, ReportService $reports): BinaryFileResponse
    {
        [$from, $to, $branch] = $this->filters($request);
        $period = $from->format('Y-m-d').' to '.$to->format('Y-m-d');

        return Excel::download(
            new SalesReportExport($reports->report($request->user(), $from, $to, $branch), $period),
            "tibay-report-{$from->format('Ymd')}-{$to->format('Ymd')}.xlsx",
        );
    }

    /** Defaults to last month; dates outside a sane range fall back to it. */
    private function filters(Request $request): array
    {
        $parse = fn ($v, $fallback) => rescue(fn () => $v ? CarbonImmutable::parse($v) : $fallback, $fallback, false);
        $from = $parse($request->query('from'), CarbonImmutable::today()->subMonthNoOverflow()->startOfMonth());
        $to = $parse($request->query('to'), CarbonImmutable::today()->subMonthNoOverflow()->endOfMonth());
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to, $request->integer('branch') ?: null];
    }
}
