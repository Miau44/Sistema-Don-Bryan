<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Models\User;
use App\Services\CashOverviewService;
use App\Services\CashReportService;
use App\Services\MoneyAmount;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(CashReportService $reports, CashOverviewService $overview): View
    {
        $user = auth()->user();
        $canViewAllCash = $user->hasPermission('cajas.ver_todas');
        $branches = $user->hasPermission('sucursales.ver_todas')
            ? Branch::query()->orderBy('code')->get()
            : ($user->hasPermission('sucursales.ver_asignada') ? $user->assignedBranches()->orderBy('code')->get() : collect());

        $todaySessions = collect();
        $cashAvailable = '0.00';
        $purchaseValueToday = '0.00';
        $purchaseCountToday = 0;
        $goldWeightToday = '0.000000';
        $pendingAmount = '0.00';
        $openSessionCount = 0;
        $closedSessionCount = 0;
        $managementBalances = null;

        if ($canViewAllCash || $user->hasPermission('cajas.ver_asignada')) {
            $sessionsQuery = CashSession::query()
                ->whereDate('work_date', today())
                ->with(['cashDrawer.branch', 'user'])
                ->orderBy('opened_at');

            if (! $canViewAllCash) {
                $sessionsQuery->whereIn('cash_drawer_id', $user->assignedCashDrawers()->select('cash_drawers.id'));
            }

            $todaySessions = $sessionsQuery->get();
            $openSessionCount = $todaySessions->where('status', 'open')->count();
            $closedSessionCount = $todaySessions->where('status', 'closed')->count();

            $dailyReportData = [];
            $purchaseCents = 0;
            foreach ($todaySessions as $session) {
                $report = $reports->forSession($session);
                $dailyReportData[$session->id] = $report;
                $purchaseCents += MoneyAmount::toCents($report['receipt_totals']['purchase_value']);
                $purchaseCountToday += $report['bob_receipts']->count();
                $goldWeightToday = MoneyAmount::addDecimals($goldWeightToday, $report['receipt_totals']['weight']);
            }
            $purchaseValueToday = MoneyAmount::fromCents($purchaseCents);

            if ($canViewAllCash) {
                $managementBalances = $overview->forManagement();
                $cashAvailable = $managementBalances['totals']['BOB']['current'] ?? '0.00';
                $pendingAmount = $managementBalances['totals']['BOB']['pending'] ?? '0.00';
            } else {
                $drawerIds = $user->assignedCashDrawers()->pluck('cash_drawers.id');
                $latestPerDrawer = CashSession::query()
                    ->whereIn('cash_drawer_id', $drawerIds)
                    ->with(['cashDrawer.branch', 'user'])
                    ->orderByDesc('work_date')
                    ->orderByDesc('opened_at')
                    ->get()
                    ->unique('cash_drawer_id');

                $cashCents = 0;
                $pendingCents = 0;
                foreach ($latestPerDrawer as $session) {
                    $report = $dailyReportData[$session->id] ?? $reports->forSession($session);
                    $cashCents += MoneyAmount::signedCents($report['cash_real']);
                    $pendingCents += MoneyAmount::toCents($report['pending_totals']['amount']);
                }
                $cashAvailable = MoneyAmount::fromCents($cashCents);
                $pendingAmount = MoneyAmount::fromCents($pendingCents);
            }
        }

        return view('dashboard', [
            'branches' => $branches,
            'drawerCount' => $user->hasPermission('cajas.ver_todas')
                ? CashDrawer::query()->count()
                : ($user->hasPermission('cajas.ver_asignada') ? $user->assignedCashDrawers()->count() : 0),
            'userCount' => $user->hasPermission('usuarios.administrar') ? User::query()->where('is_active', true)->count() : null,
            'recentAudits' => $user->hasPermission('auditoria.ver') ? AuditLog::query()->with('user')->latest('created_at')->limit(8)->get() : collect(),
            'cashAvailable' => $cashAvailable,
            'purchaseValueToday' => $purchaseValueToday,
            'purchaseCountToday' => $purchaseCountToday,
            'goldWeightToday' => $goldWeightToday,
            'pendingAmount' => $pendingAmount,
            'todaySessions' => $todaySessions,
            'openSessionCount' => $openSessionCount,
            'closedSessionCount' => $closedSessionCount,
            'managementBalances' => $managementBalances,
        ]);
    }
}
