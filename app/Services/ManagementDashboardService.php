<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\CashSessionCountRectification;
use App\Models\CashTransferRequest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only calculations used only by the administrator's management dashboard.
 * Worker cash reports keep using CashReportService and CashOverviewService.
 */
class ManagementDashboardService
{
    private const TIMEZONE = 'America/La_Paz';

    public function __construct(private readonly CashTransferService $cashTransfers) {}

    /** @param array{period?: string, branch_id?: int|null, from?: string|null, to?: string|null} $filters
     *  @return array<string, mixed>
     */
    public function summary(int $historyDays = 7, array $filters = []): array
    {
        $historyDays = in_array($historyDays, [7, 15, 30], true) ? $historyDays : 7;
        $now = Carbon::now(self::TIMEZONE);
        $today = $now->toImmutable()->startOfDay();
        $yesterday = $today->subDay();
        $weekStart = $today->startOfWeek(Carbon::MONDAY);
        $monthStart = $today->startOfMonth();
        $historyStart = $today->subDays($historyDays - 1);
        $period = $this->periodBounds($filters, $today);
        $selectedBranchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $branches = Branch::query()
            ->with([
                'cashDrawers' => fn ($query) => $query->orderBy('code')->with([
                    'sessions' => fn ($sessions) => $sessions
                        ->with([
                            'balances' => fn ($balances) => $balances->where('currency_code', 'BOB'),
                            'counts' => fn ($counts) => $counts->where('currency_code', 'BOB'),
                        ])
                        ->orderBy('work_date')
                        ->orderBy('opened_at')
                        ->orderBy('id'),
                ]),
            ])
            ->orderBy('code')
            ->get();

        $transfers = $this->outstandingTransfers();
        $cashByBranch = $this->currentCashByBranch($branches, $transfers);
        $allPurchases = $this->emptyPurchaseSummary();
        $periodPurchases = [];
        $todayPurchases = $this->emptyPurchaseSummary();
        $yesterdayPurchases = $this->emptyPurchaseSummary();
        $weekPurchases = $this->emptyPurchaseSummary();
        $monthPurchases = $this->emptyPurchaseSummary();
        $historyByDate = [];
        $branchLifetime = [];
        foreach ($branches as $branch) {
            $branchLifetime[$branch->id] = $this->emptyPurchaseSummary();
            $periodPurchases[$branch->id] = $this->emptyPurchaseSummary();
        }

        CashReceipt::query()
            ->where('operation_type', 'purchase')
            ->where('currency_code', 'BOB')
            ->where('status', 'confirmed')
            ->with([
                'cashSession:id,cash_drawer_id,work_date',
                'cashSession.cashDrawer:id,branch_id',
                'items:id,cash_receipt_id,weight_grams,gold_purity,price_per_gram,subtotal',
                'payments:id,cash_receipt_id,amount,paid_at',
            ])
            ->orderBy('id')
            ->chunkById(300, function (Collection $receipts) use (
                &$allPurchases,
                &$periodPurchases,
                &$todayPurchases,
                &$yesterdayPurchases,
                &$weekPurchases,
                &$monthPurchases,
                &$historyByDate,
                &$branchLifetime,
                $today,
                $yesterday,
                $weekStart,
                $monthStart,
                $historyStart,
                $period,
                $selectedBranchId,
            ): void {
                foreach ($receipts as $receipt) {
                    if (! $receipt->cashSession || ! $receipt->cashSession->cashDrawer) {
                        continue;
                    }

                    $workDate = CarbonImmutable::parse($receipt->cashSession->work_date, self::TIMEZONE)->startOfDay();
                    $branchId = (int) $receipt->cashSession->cashDrawer->branch_id;
                    $metrics = $this->receiptMetrics($receipt);
                    $this->addPurchaseMetrics($allPurchases, $metrics);
                    if (isset($branchLifetime[$branchId])) {
                        $this->addPurchaseMetrics($branchLifetime[$branchId], $metrics);
                    }

                    if ($workDate->equalTo($today)) {
                        $this->addPurchaseMetrics($todayPurchases, $metrics);
                    }
                    if ($workDate->equalTo($yesterday)) {
                        $this->addPurchaseMetrics($yesterdayPurchases, $metrics);
                    }
                    if ($workDate->greaterThanOrEqualTo($weekStart) && $workDate->lessThanOrEqualTo($today)) {
                        $this->addPurchaseMetrics($weekPurchases, $metrics);
                    }
                    if ($workDate->greaterThanOrEqualTo($monthStart) && $workDate->lessThanOrEqualTo($today)) {
                        $this->addPurchaseMetrics($monthPurchases, $metrics);
                    }

                    if ($this->withinPeriod($workDate, $period) && ($selectedBranchId === null || $selectedBranchId === $branchId)) {
                        $periodPurchases[$branchId] ??= $this->emptyPurchaseSummary();
                        $this->addPurchaseMetrics($periodPurchases[$branchId], $metrics);
                    }

                    if ($workDate->greaterThanOrEqualTo($historyStart) && $workDate->lessThanOrEqualTo($today)
                        && ($selectedBranchId === null || $selectedBranchId === $branchId)) {
                        $key = $workDate->toDateString();
                        $historyByDate[$key] ??= $this->emptyPurchaseSummary();
                        $this->addPurchaseMetrics($historyByDate[$key], $metrics);
                    }
                }
            });

        $cashFlowPeriod = $this->movementFlow($period['start'], $period['end'], $selectedBranchId);
        $cashFlowToday = $this->movementFlow($today, $today, null);
        $cashFlowMonth = $this->movementFlow($monthStart, $today, null);
        $paymentsLifetime = $this->paymentTotals(null, null, null);
        $paymentsToday = $this->paymentTotals($today, $today, null);
        $paymentsMonth = $this->paymentTotals($monthStart, $today, null);
        $paymentsPeriod = $this->paymentTotals($period['start'], $period['end'], $selectedBranchId);

        $periodRows = [];
        $periodKnownCashCents = 0;
        $periodCompleteCash = true;
        $periodKnownDrawerCount = 0;
        $periodDrawerCount = 0;
        $periodTotal = $this->emptyPurchaseSummary();
        $incomePeriod = 0;
        $expensePeriod = 0;
        $pendingPeriodCents = 0;
        $flowMaximumCents = 0;
        $maxPurchaseCents = 0;
        $maxFineWeight = '0.000000';
        foreach ($branches as $branch) {
            if ($selectedBranchId !== null && (int) $branch->id !== $selectedBranchId) {
                continue;
            }

            $id = (int) $branch->id;
            $purchase = $periodPurchases[$id] ?? $this->emptyPurchaseSummary();
            $cash = $cashByBranch[$id] ?? $this->emptyCashBranch();
            $flow = $cashFlowPeriod['by_branch'][$id] ?? $this->emptyMovementFlow();
            $paidCents = $paymentsPeriod['by_branch'][$id] ?? 0;
            $pendingCents = $branchLifetime[$id]['pending_cents'] ?? 0;
            $cashDetails = collect($cash['drawers'])->map(function (array $detail) use ($cashFlowPeriod): array {
                $drawerFlow = $cashFlowPeriod['by_drawer'][(int) $detail['drawer']->id] ?? ['income_cents' => 0, 'expense_cents' => 0];

                return [
                    ...$detail,
                    'period_income' => MoneyAmount::fromCents($drawerFlow['income_cents']),
                    'period_expense' => MoneyAmount::fromCents($drawerFlow['expense_cents']),
                ];
            })->all();
            $periodKnownCashCents += $cash['known'] ? $cash['available_cents'] : 0;
            $periodCompleteCash = $periodCompleteCash && $cash['complete'];
            $periodKnownDrawerCount += $cash['known_drawer_count'];
            $periodDrawerCount += $cash['drawer_count'];
            $incomePeriod += $flow['income_cents'];
            $expensePeriod += $flow['expense_cents'];
            $pendingPeriodCents += $pendingCents;
            $flowMaximumCents = max($flowMaximumCents, $flow['income_cents'], $flow['expense_cents']);
            $maxPurchaseCents = max($maxPurchaseCents, $purchase['amount_cents']);
            if (BigDecimal::of($purchase['fine_weight'])->isGreaterThan(BigDecimal::of($maxFineWeight))) {
                $maxFineWeight = $purchase['fine_weight'];
            }
            $this->addPurchaseMetrics($periodTotal, $purchase);

            $periodRows[] = [
                'branch' => $branch,
                'cash_available' => $cash['known'] ? MoneyAmount::fromCents($cash['available_cents']) : null,
                'cash_complete' => $cash['complete'],
                'cash_known_drawer_count' => $cash['known_drawer_count'],
                'cash_drawer_count' => $cash['drawer_count'],
                'cash_details' => $cashDetails,
                'cash_issues' => $cash['issues'],
                'income' => MoneyAmount::fromCents($flow['income_cents']),
                'expense' => MoneyAmount::fromCents($flow['expense_cents']),
                'acquisition_payments' => MoneyAmount::fromCents($paidCents),
                'transfers_sent' => MoneyAmount::fromCents($flow['transfer_sent_cents']),
                'transfers_received' => MoneyAmount::fromCents($flow['transfer_received_cents']),
                'purchase_amount' => MoneyAmount::fromCents($purchase['amount_cents']),
                'purchase_base_amount' => MoneyAmount::fromCents($purchase['base_amount_cents']),
                'purchase_adjustments' => MoneyAmount::fromCents($purchase['amount_cents'] - $purchase['base_amount_cents']),
                'gross_weight' => $purchase['gross_weight'],
                'fine_weight' => $purchase['fine_weight'],
                'weighted_purity' => $this->weightedPurity($purchase),
                'weighted_price' => $this->weightedPrice($purchase),
                'acquisition_count' => $purchase['count'],
                'pending_payment' => MoneyAmount::fromCents($pendingCents),
                'purchase_bar_percentage' => $maxPurchaseCents === 0 ? 0 : $this->percentage($purchase['amount_cents'], $maxPurchaseCents),
                'fine_bar_percentage' => BigDecimal::of($maxFineWeight)->isZero() ? 0 : $this->decimalPercentage($purchase['fine_weight'], $maxFineWeight),
                'purchase_share_percentage' => $periodTotal['amount_cents'] === 0 ? '0.00' : $this->decimalPercentOf($purchase['amount_cents'], $periodTotal['amount_cents']),
            ];
        }

        foreach ($periodRows as &$row) {
            $row['purchase_bar_percentage'] = $maxPurchaseCents === 0 ? 0 : $this->percentage(MoneyAmount::toCents($row['purchase_amount']), $maxPurchaseCents);
            $row['fine_bar_percentage'] = BigDecimal::of($maxFineWeight)->isZero() ? 0 : $this->decimalPercentage($row['fine_weight'], $maxFineWeight);
            $row['purchase_share_percentage'] = $periodTotal['amount_cents'] === 0 ? '0.00' : $this->decimalPercentOf(MoneyAmount::toCents($row['purchase_amount']), $periodTotal['amount_cents']);
            $row['flow_income_bar_percentage'] = $flowMaximumCents === 0 ? 0 : $this->percentage(MoneyAmount::toCents($row['income']), $flowMaximumCents);
            $row['flow_expense_bar_percentage'] = $flowMaximumCents === 0 ? 0 : $this->percentage(MoneyAmount::toCents($row['expense']), $flowMaximumCents);
        }
        unset($row);

        $history = [];
        $maxHistoryAmount = 0;
        $maxHistoryFine = '0.000000';
        for ($daysAgo = $historyDays - 1; $daysAgo >= 0; $daysAgo--) {
            $date = $today->subDays($daysAgo);
            $day = $historyByDate[$date->toDateString()] ?? $this->emptyPurchaseSummary();
            $maxHistoryAmount = max($maxHistoryAmount, $day['amount_cents']);
            if (BigDecimal::of($day['fine_weight'])->isGreaterThan(BigDecimal::of($maxHistoryFine))) {
                $maxHistoryFine = $day['fine_weight'];
            }
            $history[] = [
                'date' => $date,
                'amount_cents' => $day['amount_cents'],
                'amount' => MoneyAmount::fromCents($day['amount_cents']),
                'fine_weight' => $day['fine_weight'],
                'gross_weight' => $day['gross_weight'],
                'count' => $day['count'],
            ];
        }
        foreach ($history as &$day) {
            $day['amount_bar_percentage'] = $maxHistoryAmount === 0 ? 0 : $this->percentage($day['amount_cents'], $maxHistoryAmount);
            $day['fine_bar_percentage'] = BigDecimal::of($maxHistoryFine)->isZero() ? 0 : $this->decimalPercentage($day['fine_weight'], $maxHistoryFine);
        }
        unset($day);

        $sessionCounts = CashSession::query()
            ->whereDate('work_date', $today->toDateString())
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status');

        $cashKnownCount = collect($cashByBranch)->sum('known_drawer_count');
        $cashDrawerCount = collect($cashByBranch)->sum('drawer_count');
        $cashComplete = $cashDrawerCount > 0 && $cashKnownCount === $cashDrawerCount;
        $cashKnownSubtotal = $cashKnownCount > 0 ? MoneyAmount::fromCents(collect($cashByBranch)->sum('available_cents')) : null;

        return [
            'updated_at' => Carbon::now(self::TIMEZONE),
            'current_date' => $today,
            'active_branch_count' => $branches->where('is_active', true)->count(),
            'branch_options' => $branches,
            'filters' => [
                'period' => $period['key'],
                'period_label' => $period['label'],
                'branch_id' => $selectedBranchId,
                'from' => $period['start']?->toDateString(),
                'to' => $period['end']?->toDateString(),
                'history_days' => $historyDays,
            ],
            'cash_available' => $cashComplete ? $cashKnownSubtotal : null,
            'cash_available_known_subtotal' => $cashKnownSubtotal,
            'cash_complete' => $cashComplete,
            'cash_known_drawer_count' => $cashKnownCount,
            'cash_drawer_count' => $cashDrawerCount,
            'cash_known_branch_count' => collect($cashByBranch)->where('known_drawer_count', '>', 0)->count(),
            'cash_total_branch_count' => $branches->count(),
            'cash_missing_details' => collect($cashByBranch)->flatMap(fn (array $row): array => collect($row['issues'])
                ->map(fn (array $issue): array => ['branch' => $row['branch']->name, ...$issue])->all())->values()->all(),
            'transit_amount' => MoneyAmount::fromCents($transfers['total_cents']),
            'transit_count' => $transfers['count'],
            'lifetime' => $this->finalizePurchaseSummary($allPurchases),
            'today' => $this->finalizePurchaseSummary($todayPurchases),
            'yesterday' => $this->finalizePurchaseSummary($yesterdayPurchases),
            'week' => $this->finalizePurchaseSummary($weekPurchases),
            'month' => $this->finalizePurchaseSummary($monthPurchases),
            'payments' => [
                'lifetime' => MoneyAmount::fromCents($paymentsLifetime['total_cents']),
                'today' => MoneyAmount::fromCents($paymentsToday['total_cents']),
                'month' => MoneyAmount::fromCents($paymentsMonth['total_cents']),
            ],
            'pending_amount' => MoneyAmount::fromCents($allPurchases['pending_cents']),
            'pending_count' => $allPurchases['pending_count'],
            'period_rows' => $periodRows,
            'period_totals' => [
                'cash_known_subtotal' => $periodKnownDrawerCount > 0 ? MoneyAmount::fromCents($periodKnownCashCents) : null,
                'cash_complete' => $periodCompleteCash && $periodDrawerCount > 0,
                'cash_known_drawer_count' => $periodKnownDrawerCount,
                'cash_drawer_count' => $periodDrawerCount,
                'income' => MoneyAmount::fromCents($incomePeriod),
                'expense' => MoneyAmount::fromCents($expensePeriod),
                'acquisition_amount' => MoneyAmount::fromCents($periodTotal['amount_cents']),
                'acquisition_base_amount' => MoneyAmount::fromCents($periodTotal['base_amount_cents']),
                'acquisition_adjustments' => MoneyAmount::fromCents($periodTotal['amount_cents'] - $periodTotal['base_amount_cents']),
                'gross_weight' => $periodTotal['gross_weight'],
                'fine_weight' => $periodTotal['fine_weight'],
                'weighted_purity' => $this->weightedPurity($periodTotal),
                'weighted_price' => $this->weightedPrice($periodTotal),
                'acquisition_count' => $periodTotal['count'],
                'pending_payment' => MoneyAmount::fromCents($pendingPeriodCents),
                'acquisition_payments' => MoneyAmount::fromCents($paymentsPeriod['total_cents']),
                'transfers_sent' => MoneyAmount::fromCents($cashFlowPeriod['totals']['transfer_sent_cents']),
                'transfers_received' => MoneyAmount::fromCents($cashFlowPeriod['totals']['transfer_received_cents']),
            ],
            'cash_flow_today' => $cashFlowToday['totals'],
            'cash_flow_month' => $cashFlowMonth['totals'],
            'history_days' => $historyDays,
            'history' => $history,
            'open_session_count' => (int) ($sessionCounts['open'] ?? 0),
            'closed_session_count' => (int) ($sessionCounts['closed'] ?? 0),
            'overdue_open_session_count' => CashSession::query()
                ->where('status', 'open')
                ->whereDate('work_date', '<', $today->toDateString())
                ->count(),
        ];
    }

    /** @param Collection<int, Branch> $branches
     *  @param array<string, mixed> $transfers
     *  @return array<int, array<string, mixed>>
     */
    private function currentCashByBranch(Collection $branches, array $transfers): array
    {
        $anchors = [];
        $eligibleSessions = [];
        $countIds = [];
        $sessionDrawer = [];
        foreach ($branches as $branch) {
            foreach ($branch->cashDrawers as $drawer) {
                $latestAnchor = null;
                foreach ($drawer->sessions as $session) {
                    $sessionDrawer[$session->id] = ['branch_id' => (int) $branch->id, 'drawer_id' => (int) $drawer->id];
                    $opening = $session->balances->firstWhere('currency_code', 'BOB');
                    $count = $session->status === 'closed' ? $session->counts->firstWhere('currency_code', 'BOB') : null;

                    if ($opening) {
                        $candidate = [
                            'session' => $session,
                            'at' => $session->opened_at ?? $session->created_at,
                            'type' => 'opening',
                            'amount_cents' => MoneyAmount::toCents($opening->opening_amount),
                            'count_id' => null,
                        ];
                        if ($this->anchorIsLater($candidate, $latestAnchor)) {
                            $latestAnchor = $candidate;
                        }
                    }

                    if ($count) {
                        $candidate = [
                            'session' => $session,
                            'at' => $session->closed_at ?? $session->updated_at ?? $session->opened_at,
                            'type' => 'count',
                            'amount_cents' => MoneyAmount::toCents($count->counted_amount),
                            'count_id' => (int) $count->id,
                        ];
                        if ($this->anchorIsLater($candidate, $latestAnchor)) {
                            $latestAnchor = $candidate;
                        }
                    }
                }

                $anchors[$drawer->id] = $latestAnchor;
                if ($latestAnchor) {
                    if ($latestAnchor['count_id']) {
                        $countIds[] = $latestAnchor['count_id'];
                    }
                    $anchorSession = $latestAnchor['session'];
                    foreach ($drawer->sessions as $session) {
                        if ((int) $session->id !== (int) $anchorSession->id && ! $this->sessionIsLater($session, $anchorSession)) {
                            continue;
                        }
                        if ((int) $session->id === (int) $anchorSession->id && $latestAnchor['type'] !== 'opening') {
                            continue;
                        }
                        $eligibleSessions[] = (int) $session->id;
                    }
                }
            }
        }

        $rectifications = empty($countIds)
            ? collect()
            : CashSessionCountRectification::query()
                ->whereIn('cash_session_count_id', $countIds)
                ->orderBy('id')
                ->get()
                ->groupBy('cash_session_count_id');

        $drawerCents = [];
        $drawerSource = [];
        foreach ($anchors as $drawerId => $anchor) {
            if (! $anchor) {
                $drawerCents[$drawerId] = null;
                $drawerSource[$drawerId] = null;
                continue;
            }

            $amountCents = $anchor['amount_cents'];
            if ($anchor['count_id']) {
                $rectification = $rectifications->get($anchor['count_id'])?->last();
                if ($rectification) {
                    $amountCents = MoneyAmount::toCents($rectification->corrected_counted_amount);
                }
            }
            $drawerCents[$drawerId] = $amountCents;
            $drawerSource[$drawerId] = $anchor;
        }

        if (! empty($eligibleSessions)) {
            $now = Carbon::now(self::TIMEZONE);
            $movements = CashMovement::query()
                ->whereIn('cash_session_id', array_values(array_unique($eligibleSessions)))
                ->where('currency_code', 'BOB')
                ->where('occurred_at', '<=', $now)
                ->get(['id', 'cash_session_id', 'direction', 'amount', 'occurred_at']);

            foreach ($movements as $movement) {
                $sessionInfo = $sessionDrawer[$movement->cash_session_id] ?? null;
                if (! $sessionInfo) {
                    continue;
                }
                $drawerId = $sessionInfo['drawer_id'];
                $anchor = $drawerSource[$drawerId] ?? null;
                if (! $anchor || $drawerCents[$drawerId] === null || $movement->occurred_at->lessThan($anchor['at'])) {
                    continue;
                }
                $cents = MoneyAmount::toCents($movement->amount);
                $drawerCents[$drawerId] += $movement->direction === 'income' ? $cents : -$cents;
            }
        }

        foreach ($transfers['unrecorded_by_session'] as $sessionId => $entries) {
            $sessionInfo = $sessionDrawer[$sessionId] ?? null;
            if (! $sessionInfo) {
                continue;
            }
            $drawerId = $sessionInfo['drawer_id'];
            $anchor = $drawerSource[$drawerId] ?? null;
            if (! $anchor || $drawerCents[$drawerId] === null || ! in_array((int) $sessionId, $eligibleSessions, true)) {
                continue;
            }
            foreach ($entries as $entry) {
                if ($entry['created_at'] && Carbon::parse($entry['created_at'])->lessThan($anchor['at'])) {
                    continue;
                }
                $drawerCents[$drawerId] -= $entry['amount_cents'];
            }
        }

        $result = [];
        foreach ($branches as $branch) {
            $knownCents = 0;
            $knownCount = 0;
            $drawerCount = 0;
            $details = [];
            $issues = [];
            foreach ($branch->cashDrawers as $drawer) {
                $drawerCount++;
                $amount = $drawerCents[$drawer->id] ?? null;
                $anchor = $drawerSource[$drawer->id] ?? null;
                if ($amount === null) {
                    if ($drawer->sessions->isEmpty()) {
                        $reason = 'No hay jornadas registradas ni un saldo inicial o conteo anterior verificable.';
                    } else {
                        $reason = 'Las jornadas de esta caja no tienen una apertura en BOB ni un conteo de cierre utilizable.';
                    }
                    $issues[] = ['drawer' => $drawer->name, 'reason' => $reason];
                    $details[] = ['drawer' => $drawer, 'amount' => null, 'source' => null, 'reason' => $reason];
                    continue;
                }

                $knownCount++;
                $knownCents += $amount;
                $anchorSession = $anchor['session'];
                $source = $anchor['type'] === 'count'
                    ? 'Conteo de cierre del '.CarbonImmutable::parse($anchorSession->work_date)->format('d/m/Y')
                    : 'Apertura del '.CarbonImmutable::parse($anchorSession->work_date)->format('d/m/Y');
                if ($anchorSession->work_date->toDateString() !== Carbon::now(self::TIMEZONE)->toDateString()) {
                    $source .= ' y movimientos posteriores';
                } elseif ($anchor['type'] === 'opening') {
                    $source .= ' más movimientos de la jornada';
                }
                if ($anchor['count_id'] && $rectifications->get($anchor['count_id'])?->isNotEmpty()) {
                    $source .= ' (conteo rectificado)';
                }
                $latestSession = $drawer->sessions->last();
                if ($latestSession && $this->sessionIsLater($latestSession, $anchorSession)) {
                    $latestOpening = $latestSession->balances->firstWhere('currency_code', 'BOB');
                    $latestCount = $latestSession->status === 'closed'
                        ? $latestSession->counts->firstWhere('currency_code', 'BOB')
                        : null;
                    if (! $latestOpening && ! $latestCount) {
                        $source .= '; jornada del '.$latestSession->work_date->format('d/m/Y').' sin apertura ni conteo BOB, continuada desde el saldo anterior';
                    }
                }
                $details[] = ['drawer' => $drawer, 'amount' => MoneyAmount::fromCents($amount), 'source' => $source, 'reason' => null];
            }
            if ($drawerCount === 0) {
                $issues[] = ['drawer' => null, 'reason' => 'La sucursal no tiene cajas registradas.'];
            }
            $result[$branch->id] = [
                'branch' => $branch,
                'known' => $knownCount > 0,
                'complete' => $drawerCount > 0 && $knownCount === $drawerCount,
                'available_cents' => $knownCents,
                'known_drawer_count' => $knownCount,
                'drawer_count' => $drawerCount,
                'drawers' => $details,
                'issues' => $issues,
            ];
        }

        return $result;
    }

    private function anchorIsLater(array $candidate, ?array $current): bool
    {
        if (! $current) {
            return true;
        }
        $candidateAt = Carbon::parse($candidate['at']);
        $currentAt = Carbon::parse($current['at']);
        if ($candidateAt->greaterThan($currentAt)) {
            return true;
        }
        if ($candidateAt->lessThan($currentAt)) {
            return false;
        }
        if ((int) $candidate['session']->id !== (int) $current['session']->id) {
            return (int) $candidate['session']->id > (int) $current['session']->id;
        }

        return $candidate['type'] === 'count' && $current['type'] !== 'count';
    }

    private function sessionIsLater(CashSession $candidate, CashSession $current): bool
    {
        $candidateDate = $candidate->work_date?->toDateString() ?? '';
        $currentDate = $current->work_date?->toDateString() ?? '';
        if ($candidateDate !== $currentDate) {
            return $candidateDate > $currentDate;
        }
        if ($candidate->opened_at?->equalTo($current->opened_at)) {
            return (int) $candidate->id > (int) $current->id;
        }

        return $candidate->opened_at?->greaterThan($current->opened_at) ?? ((int) $candidate->id > (int) $current->id);
    }

    /** @return array<string, mixed> */
    private function outstandingTransfers(): array
    {
        $requests = CashTransferRequest::query()
            ->where('direction', 'send')
            ->whereIn('status', ['pending_identification', 'pending', 'matched'])
            ->with(['cashSession.cashDrawer', 'counterpartyBranch', 'pairedRequest.counterpartyBranch'])
            ->orderBy('id')
            ->get();
        $sessionIds = $requests
            ->flatMap(fn (CashTransferRequest $request) => [$request->cash_session_id, $request->pairedRequest?->cash_session_id])
            ->filter()->unique()->values();
        $manualMovements = $sessionIds->isEmpty() ? collect() : CashMovement::query()
            ->whereIn('cash_session_id', $sessionIds)
            ->where('currency_code', 'BOB')
            ->where('source_type', 'manual')
            ->whereIn('movement_reason', ['branch_send', 'branch_receive'])
            ->whereIn('direction', ['expense', 'income'])
            ->get(['id', 'cash_session_id', 'currency_code', 'direction', 'amount', 'sent_branch_name', 'received_branch_name', 'movement_reason'])
            ->groupBy('cash_session_id');
        $unmatchedManualSends = collect($this->cashTransfers->unmatchedManualMovements())
            ->filter(fn (array $transfer): bool => $transfer['movement']->movement_reason === 'branch_send' && $transfer['movement']->direction === 'expense')
            ->keyBy(fn (array $transfer): int => (int) $transfer['movement']->id);

        $totalCents = 0;
        $count = 0;
        $unrecordedBySession = [];
        foreach ($requests as $request) {
            if ($request->status === 'matched'
                && ($request->pairedRequest?->status !== 'matched'
                    || $request->pairedRequest?->direction !== 'receive'
                    || (int) $request->pairedRequest?->paired_request_id !== (int) $request->id
                    || MoneyAmount::toCents($request->pairedRequest->amount) !== MoneyAmount::toCents($request->amount))) {
                continue;
            }

            $movement = $this->manualTransferMovement($request, $manualMovements);
            if ($movement && ! $unmatchedManualSends->has((int) $movement->id)) {
                continue;
            }

            $amountCents = MoneyAmount::toCents($request->amount);
            $totalCents += $amountCents;
            $count++;
            if (! $movement) {
                $unrecordedBySession[$request->cash_session_id][] = [
                    'amount_cents' => $amountCents,
                    'created_at' => $request->created_at,
                ];
            }
        }

        foreach ($unmatchedManualSends as $manualSend) {
            $movement = $manualSend['movement'];
            $alreadyCounted = $requests->contains(function (CashTransferRequest $request) use ($movement, $manualMovements): bool {
                return (int) $request->cash_session_id === (int) $movement->cash_session_id
                    && MoneyAmount::toCents($request->amount) === MoneyAmount::toCents($movement->amount)
                    && $this->manualTransferMovement($request, $manualMovements)?->id === $movement->id;
            });
            if ($alreadyCounted) {
                continue;
            }
            $totalCents += MoneyAmount::toCents($movement->amount);
            $count++;
        }

        return ['total_cents' => $totalCents, 'count' => $count, 'unrecorded_by_session' => $unrecordedBySession];
    }

    private function manualTransferMovement(CashTransferRequest $request, Collection $manualMovements): ?CashMovement
    {
        $branchField = 'sent_branch_name';
        $branchNames = array_values(array_unique(array_filter([
            trim((string) $request->counterparty_branch_name),
            trim((string) $request->counterpartyBranch?->name),
            trim((string) $request->counterpartyBranch?->code),
        ])));

        return $manualMovements->get($request->cash_session_id, collect())->first(
            fn (CashMovement $movement): bool => $movement->direction === 'expense'
                && $movement->movement_reason === 'branch_send'
                && MoneyAmount::toCents($movement->amount) === MoneyAmount::toCents($request->amount)
                && in_array(trim((string) $movement->{$branchField}), $branchNames, true),
        );
    }

    /** @return array{by_branch: array<int, array<string, int>>, by_drawer: array<int, array{income_cents: int, expense_cents: int}>, totals: array<string, int>} */
    private function movementFlow(?CarbonImmutable $from, ?CarbonImmutable $to, ?int $branchId): array
    {
        $query = CashMovement::query()
            ->join('cash_sessions', 'cash_sessions.id', '=', 'cash_movements.cash_session_id')
            ->join('cash_drawers', 'cash_drawers.id', '=', 'cash_sessions.cash_drawer_id')
            ->where('cash_movements.currency_code', 'BOB')
            ->select([
                'cash_movements.direction', 'cash_movements.amount', 'cash_movements.source_type', 'cash_movements.movement_reason',
                'cash_drawers.id as drawer_id', 'cash_drawers.branch_id', 'cash_sessions.work_date',
            ]);
        if ($from) {
            $query->whereDate('cash_sessions.work_date', '>=', $from->toDateString());
        }
        if ($to) {
            $query->whereDate('cash_sessions.work_date', '<=', $to->toDateString());
        }
        if ($branchId !== null) {
            $query->where('cash_drawers.branch_id', $branchId);
        }

        $rows = [];
        $drawerRows = [];
        $totals = $this->emptyMovementFlow();
        foreach ($query->orderBy('cash_movements.id')->cursor() as $movement) {
            $id = (int) $movement->branch_id;
            $drawerId = (int) $movement->drawer_id;
            $rows[$id] ??= $this->emptyMovementFlow();
            $cents = MoneyAmount::toCents((string) $movement->amount);
            $drawerRows[$drawerId] ??= ['income_cents' => 0, 'expense_cents' => 0];
            $drawerDirection = $movement->direction === 'income' ? 'income_cents' : 'expense_cents';
            $drawerRows[$drawerId][$drawerDirection] += $cents;
            $isTransfer = $movement->source_type === 'internal_transfer' || in_array($movement->movement_reason, ['branch_receive', 'branch_send'], true);
            $isAcquisitionPayment = in_array($movement->source_type, ['receipt', 'receipt_payment', 'receipt_edit_payment'], true);

            if ($isTransfer) {
                $key = $movement->direction === 'income' ? 'transfer_received_cents' : 'transfer_sent_cents';
            } elseif ($isAcquisitionPayment) {
                continue;
            } else {
                $key = $movement->direction === 'income' ? 'income_cents' : 'expense_cents';
            }
            $rows[$id][$key] += $cents;
            $totals[$key] += $cents;
        }

        return ['by_branch' => $rows, 'by_drawer' => $drawerRows, 'totals' => $totals];
    }

    /** @return array{total_cents: int, by_branch: array<int, int>} */
    private function paymentTotals(?CarbonImmutable $from, ?CarbonImmutable $to, ?int $branchId): array
    {
        $query = \App\Models\CashReceiptPayment::query()
            ->join('cash_receipts', 'cash_receipts.id', '=', 'cash_receipt_payments.cash_receipt_id')
            ->join('cash_sessions as receipt_sessions', 'receipt_sessions.id', '=', 'cash_receipts.cash_session_id')
            ->join('cash_drawers as receipt_drawers', 'receipt_drawers.id', '=', 'receipt_sessions.cash_drawer_id')
            ->leftJoin('cash_sessions as payment_sessions', 'payment_sessions.id', '=', 'cash_receipt_payments.cash_session_id')
            ->leftJoin('cash_drawers as payment_drawers', 'payment_drawers.id', '=', 'payment_sessions.cash_drawer_id')
            ->where('cash_receipts.operation_type', 'purchase')
            ->where('cash_receipts.currency_code', 'BOB')
            ->where('cash_receipts.status', 'confirmed')
            ->selectRaw('cash_receipt_payments.amount, COALESCE(payment_drawers.branch_id, receipt_drawers.branch_id) AS branch_id');
        if ($from) {
            $query->where('cash_receipt_payments.paid_at', '>=', $from->startOfDay());
        }
        if ($to) {
            $query->where('cash_receipt_payments.paid_at', '<', $to->addDay()->startOfDay());
        }
        if ($branchId !== null) {
            $query->whereRaw('COALESCE(payment_drawers.branch_id, receipt_drawers.branch_id) = ?', [$branchId]);
        }

        $byBranch = [];
        $totalCents = 0;
        foreach ($query->orderBy('cash_receipt_payments.id')->cursor() as $payment) {
            $id = (int) $payment->branch_id;
            $cents = MoneyAmount::toCents((string) $payment->amount);
            $totalCents += $cents;
            $byBranch[$id] = ($byBranch[$id] ?? 0) + $cents;
        }

        return ['total_cents' => $totalCents, 'by_branch' => $byBranch];
    }

    /** @return array<string, mixed> */
    private function receiptMetrics(CashReceipt $receipt): array
    {
        $grossWeight = '0.000000';
        $fineWeight = '0.000000';
        $baseCents = 0;
        if ($receipt->items->isNotEmpty()) {
            foreach ($receipt->items as $item) {
                $weight = (string) $item->weight_grams;
                $grossWeight = MoneyAmount::addDecimals($grossWeight, $weight);
                $fineWeight = MoneyAmount::addDecimals($fineWeight, $this->fineWeight($weight, (string) $item->gold_purity));
                $baseCents += MoneyAmount::toCents((string) $item->subtotal);
            }
        } else {
            $grossWeight = (string) $receipt->weight_total;
            $fineWeight = $this->fineWeight($grossWeight, (string) $receipt->gold_purity);
            $baseCents = MoneyAmount::multiplyDecimalsToCents($grossWeight, (string) $receipt->price_per_gram);
        }

        $amountCents = MoneyAmount::toCents((string) ($receipt->subtotal ?? $receipt->cancelled_total ?? '0.00'));
        $paidCents = $receipt->payments->sum(fn ($payment): int => MoneyAmount::toCents((string) $payment->amount));

        return [
            'amount_cents' => $amountCents,
            'base_amount_cents' => $baseCents,
            'paid_cents' => $paidCents,
            'pending_cents' => max(0, $amountCents - $paidCents),
            'count' => 1,
            'pending_count' => $amountCents > $paidCents ? 1 : 0,
            'gross_weight' => $grossWeight,
            'fine_weight' => $fineWeight,
        ];
    }

    private function periodBounds(array $filters, CarbonImmutable $today): array
    {
        $key = in_array($filters['period'] ?? null, ['today', 'yesterday', 'week', 'month', 'last30', 'all', 'custom'], true)
            ? $filters['period']
            : 'month';
        $start = null;
        $end = null;
        $label = 'Histórico';
        switch ($key) {
            case 'today': $start = $end = $today; $label = 'Hoy'; break;
            case 'yesterday': $start = $end = $today->subDay(); $label = 'Ayer'; break;
            case 'week': $start = $today->startOfWeek(Carbon::MONDAY); $end = $today; $label = 'Esta semana'; break;
            case 'month': $start = $today->startOfMonth(); $end = $today; $label = 'Este mes'; break;
            case 'last30': $start = $today->subDays(29); $end = $today; $label = 'Últimos 30 días'; break;
            case 'custom':
                try {
                    $fromValue = (string) ($filters['from'] ?? '');
                    $toValue = (string) ($filters['to'] ?? '');
                    $start = CarbonImmutable::createFromFormat('!Y-m-d', $fromValue, self::TIMEZONE);
                    $end = CarbonImmutable::createFromFormat('!Y-m-d', $toValue, self::TIMEZONE);
                    if (! $start || ! $end || $start->format('Y-m-d') !== $fromValue
                        || $end->format('Y-m-d') !== $toValue || $start->greaterThan($end)) {
                        throw new \InvalidArgumentException();
                    }
                    $label = $start->format('d/m/Y').' – '.$end->format('d/m/Y');
                } catch (\Throwable) {
                    $key = 'month';
                    $start = $today->startOfMonth();
                    $end = $today;
                    $label = 'Este mes';
                }
                break;
        }

        return ['key' => $key, 'label' => $label, 'start' => $start, 'end' => $end];
    }

    private function withinPeriod(CarbonImmutable $date, array $period): bool
    {
        return (! $period['start'] || $date->greaterThanOrEqualTo($period['start']))
            && (! $period['end'] || $date->lessThanOrEqualTo($period['end']));
    }

    private function fineWeight(string $grossWeight, string $purityPercent): string
    {
        return BigDecimal::of($grossWeight)
            ->multipliedBy($purityPercent)
            ->dividedBy('100', 6, RoundingMode::HalfUp)
            ->toScale(6, RoundingMode::HalfUp)
            ->__toString();
    }

    private function weightedPurity(array $summary): ?string
    {
        $gross = BigDecimal::of($summary['gross_weight']);
        if ($gross->isZero()) {
            return null;
        }

        return (string) BigDecimal::of($summary['fine_weight'])
            ->multipliedBy('100')
            ->dividedBy($gross, 6, RoundingMode::HalfUp)
            ->toScale(6, RoundingMode::HalfUp);
    }

    private function weightedPrice(array $summary): ?string
    {
        $gross = BigDecimal::of($summary['gross_weight']);
        if ($gross->isZero()) {
            return null;
        }

        return (string) BigDecimal::of(MoneyAmount::fromCents($summary['base_amount_cents']))
            ->dividedBy($gross, 6, RoundingMode::HalfUp)
            ->toScale(6, RoundingMode::HalfUp);
    }

    private function percentage(int $value, int $maximum): int
    {
        if ($maximum <= 0) {
            return 0;
        }

        return (int) BigDecimal::of((string) max(0, $value))
            ->multipliedBy('100')
            ->dividedBy((string) $maximum, 0, RoundingMode::HalfUp)
            ->toScale(0, RoundingMode::HalfUp)
            ->__toString();
    }

    private function decimalPercentage(string $value, string $maximum): int
    {
        if (BigDecimal::of($maximum)->isZero()) {
            return 0;
        }

        return (int) BigDecimal::of($value)
            ->multipliedBy('100')
            ->dividedBy($maximum, 0, RoundingMode::HalfUp)
            ->toScale(0, RoundingMode::HalfUp)
            ->__toString();
    }

    private function decimalPercentOf(int $value, int $total): string
    {
        return (string) BigDecimal::of((string) $value)
            ->multipliedBy('100')
            ->dividedBy((string) $total, 2, RoundingMode::HalfUp)
            ->toScale(2, RoundingMode::HalfUp);
    }

    /** @return array{amount_cents: int, base_amount_cents: int, paid_cents: int, pending_cents: int, count: int, pending_count: int, gross_weight: string, fine_weight: string} */
    private function emptyPurchaseSummary(): array
    {
        return [
            'amount_cents' => 0,
            'base_amount_cents' => 0,
            'paid_cents' => 0,
            'pending_cents' => 0,
            'count' => 0,
            'pending_count' => 0,
            'gross_weight' => '0.000000',
            'fine_weight' => '0.000000',
        ];
    }

    private function addPurchaseMetrics(array &$left, array $right): void
    {
        foreach (['amount_cents', 'base_amount_cents', 'paid_cents', 'pending_cents', 'count', 'pending_count'] as $key) {
            $left[$key] += $right[$key];
        }
        $left['gross_weight'] = MoneyAmount::addDecimals($left['gross_weight'], $right['gross_weight']);
        $left['fine_weight'] = MoneyAmount::addDecimals($left['fine_weight'], $right['fine_weight']);
    }

    private function finalizePurchaseSummary(array $summary): array
    {
        return [
            ...$summary,
            'amount' => MoneyAmount::fromCents($summary['amount_cents']),
            'paid' => MoneyAmount::fromCents($summary['paid_cents']),
            'pending' => MoneyAmount::fromCents($summary['pending_cents']),
            'gross_weight' => $summary['gross_weight'],
            'fine_weight' => $summary['fine_weight'],
            'fine_weight_kg' => (string) BigDecimal::of($summary['fine_weight'])->dividedBy('1000', 3, RoundingMode::HalfUp)->toScale(3, RoundingMode::HalfUp),
            'weighted_purity' => $this->weightedPurity($summary),
            'weighted_price' => $this->weightedPrice($summary),
        ];
    }

    private function emptyMovementFlow(): array
    {
        return ['income_cents' => 0, 'expense_cents' => 0, 'transfer_sent_cents' => 0, 'transfer_received_cents' => 0];
    }

    private function emptyCashBranch(): array
    {
        return ['known' => false, 'complete' => false, 'available_cents' => 0, 'known_drawer_count' => 0, 'drawer_count' => 0, 'drawers' => [], 'issues' => []];
    }
}
