<?php

namespace App\Services;

use App\Models\CashReceipt;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CashSessionCountRectification;
use App\Models\CashTransferRequest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ManagementDashboardService
{
    private const TIMEZONE = 'America/La_Paz';

    public function __construct(private readonly CashOverviewService $cashOverview) {}

    /** @return array<string, mixed> */
    public function summary(int $historyDays = 7, ?array $cashOverview = null): array
    {
        $historyDays = in_array($historyDays, [7, 15, 30], true) ? $historyDays : 7;
        $today = Carbon::now(self::TIMEZONE)->toImmutable()->startOfDay();
        $yesterday = $today->subDay();
        $monthStart = $today->startOfMonth();
        $historyStart = $today->subDays($historyDays - 1);
        $queryStart = $monthStart->lessThan($historyStart) ? $monthStart : $historyStart;
        if ($yesterday->lessThan($queryStart)) {
            $queryStart = $yesterday;
        }

        $cash = $cashOverview ?? $this->cashOverview->forManagement();
        $transit = $this->outstandingTransfers();
        $branchRows = [];
        $cashConsolidationComplete = $cash['branches'] !== [];
        $cashCents = 0;
        $pendingCents = 0;
        $pendingCount = 0;
        $activeBranchCount = 0;

        $latestCountIds = collect($cash['branches'])
            ->flatMap(fn (array $branchBalance) => $branchBalance['branch']->cashDrawers
                ->map(fn ($drawer) => $drawer->sessions->first())
                ->filter(fn ($session) => $session?->status === 'closed')
                ->map(fn ($session) => $session->counts->firstWhere('currency_code', 'BOB')?->id))
            ->filter()
            ->unique()
            ->values();
        $rectifications = $latestCountIds->isEmpty()
            ? collect()
            : CashSessionCountRectification::query()
                ->whereIn('cash_session_count_id', $latestCountIds)
                ->orderBy('id')
                ->get()
                ->groupBy('cash_session_count_id');

        foreach ($cash['branches'] as $branchBalance) {
            $branch = $branchBalance['branch'];
            $activeBranchCount += $branch->is_active ? 1 : 0;
            $branchCashCents = MoneyAmount::toCents($branchBalance['current']['BOB'] ?? '0.00');
            $branchCashComplete = true;
            $trackedDrawers = 0;

            foreach ($branch->cashDrawers as $drawer) {
                $latest = $drawer->sessions->first();
                if (! $drawer->is_active && ! $latest) {
                    continue;
                }
                $trackedDrawers++;

                if (! $latest) {
                    $branchCashComplete = false;

                    continue;
                }

                if ($latest->status === 'open') {
                    if (! $latest->balances()->where('currency_code', 'BOB')->exists()) {
                        $branchCashComplete = false;
                    }

                    continue;
                }

                if ($latest->status !== 'closed') {
                    $branchCashComplete = false;

                    continue;
                }

                $count = $latest->counts->firstWhere('currency_code', 'BOB');
                if (! $count) {
                    $branchCashComplete = false;

                    continue;
                }

                $latestRectification = $rectifications->get($count->id)?->last();
                if ($latestRectification) {
                    $branchCashCents += MoneyAmount::toCents($latestRectification->corrected_counted_amount)
                        - MoneyAmount::toCents($count->counted_amount);
                }
            }

            if ($branch->is_active && $trackedDrawers === 0) {
                $branchCashComplete = false;
            }

            $branchPendingCents = MoneyAmount::toCents($branchBalance['pending']);
            $pendingCount += (int) $branchBalance['pending_count'];
            $branchTransitCents = $transit['by_branch'][$branch->id] ?? 0;
            $availableCents = $branchCashCents - $branchPendingCents - $branchTransitCents;

            if ($branchCashComplete) {
                $cashCents += $branchCashCents;
                $pendingCents += $branchPendingCents;
            } else {
                $cashConsolidationComplete = false;
            }

            $branchRows[] = [
                'branch' => $branch,
                'cash_recorded' => $branchCashComplete ? MoneyAmount::fromCents($branchCashCents) : null,
                'pending' => MoneyAmount::fromCents($branchPendingCents),
                'transit_out' => MoneyAmount::fromCents($branchTransitCents),
                'available' => $branchCashComplete ? MoneyAmount::fromCents($availableCents) : null,
                'cash_complete' => $branchCashComplete,
                'available_bar_percentage' => null,
            ];
        }

        $largestAvailableCents = 0;
        foreach ($branchRows as $branchRow) {
            if ($branchRow['available'] !== null) {
                $largestAvailableCents = max($largestAvailableCents, abs(MoneyAmount::signedCents($branchRow['available'])));
            }
        }
        foreach ($branchRows as &$branchRow) {
            $branchRow['available_bar_percentage'] = $branchRow['available'] === null || $largestAvailableCents === 0
                ? null
                : (int) BigDecimal::of((string) abs(MoneyAmount::signedCents($branchRow['available'])))
                    ->multipliedBy('100')
                    ->dividedBy((string) $largestAvailableCents, 0, RoundingMode::HalfUp)
                    ->toScale(0, RoundingMode::HalfUp)
                    ->__toString();
        }
        unset($branchRow);

        $cashAvailable = $cashConsolidationComplete
            ? MoneyAmount::fromCents($cashCents - $pendingCents - $transit['total_cents'])
            : null;
        $cashRecorded = $cashConsolidationComplete ? MoneyAmount::fromCents($cashCents) : null;
        $pendingAmount = $cash['totals']['BOB']['pending'] ?? '0.00';
        $purchaseSummaries = $this->purchasesByWorkDate($queryStart, $today);

        $todaySummary = $purchaseSummaries[$today->toDateString()] ?? $this->emptyPurchaseSummary();
        $yesterdaySummary = $purchaseSummaries[$yesterday->toDateString()] ?? $this->emptyPurchaseSummary();
        $monthSummary = $this->emptyPurchaseSummary();
        foreach ($purchaseSummaries as $workDate => $summary) {
            if ($workDate >= $monthStart->toDateString() && $workDate <= $today->toDateString()) {
                $monthSummary = $this->addPurchaseSummaries($monthSummary, $summary);
            }
        }

        $history = [];
        for ($daysAgo = $historyDays - 1; $daysAgo >= 0; $daysAgo--) {
            $date = $today->subDays($daysAgo);
            $daily = $purchaseSummaries[$date->toDateString()] ?? $this->emptyPurchaseSummary();
            $history[] = [
                'date' => $date,
                'fine_weight' => $daily['fine_weight'],
                'gross_weight' => $daily['gross_weight'],
                'amount' => MoneyAmount::fromCents($daily['amount_cents']),
                'count' => $daily['count'],
            ];
        }

        $maxFineWeight = '0.000000';
        foreach ($history as $day) {
            if (BigDecimal::of($day['fine_weight'])->isGreaterThan(BigDecimal::of($maxFineWeight))) {
                $maxFineWeight = $day['fine_weight'];
            }
        }
        foreach ($history as &$day) {
            $day['bar_height'] = BigDecimal::of($maxFineWeight)->isZero()
                ? 0
                : (int) BigDecimal::of($day['fine_weight'])
                    ->dividedBy($maxFineWeight, 4, RoundingMode::HalfUp)
                    ->multipliedBy('100')
                    ->toScale(0, RoundingMode::HalfUp)
                    ->__toString();
        }
        unset($day);

        $sessionCounts = CashSession::query()
            ->whereDate('work_date', $today->toDateString())
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status');

        return [
            'updated_at' => Carbon::now(self::TIMEZONE),
            'current_date' => $today,
            'active_branch_count' => $activeBranchCount,
            'branches' => $branchRows,
            'cash_recorded' => $cashRecorded,
            'cash_available' => $cashAvailable,
            'cash_complete' => $cashConsolidationComplete,
            'pending_amount' => $pendingAmount,
            'pending_count' => $pendingCount,
            'missing_cash_branches' => collect($branchRows)->where('cash_complete', false)->pluck('branch.name')->all(),
            'transit_amount' => MoneyAmount::fromCents($transit['total_cents']),
            'transit_count' => $transit['count'],
            'inventory_cost_available' => false,
            'fine_inventory_available' => false,
            'today' => [
                ...$todaySummary,
                'amount' => MoneyAmount::fromCents($todaySummary['amount_cents']),
                'fine_weight_kg' => $this->kilograms($todaySummary['fine_weight']),
            ],
            'yesterday' => [
                ...$yesterdaySummary,
                'amount' => MoneyAmount::fromCents($yesterdaySummary['amount_cents']),
                'fine_weight_kg' => $this->kilograms($yesterdaySummary['fine_weight']),
            ],
            'month' => [
                ...$monthSummary,
                'amount' => MoneyAmount::fromCents($monthSummary['amount_cents']),
            ],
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

    /** @return array{total_cents: int, count: int, by_branch: array<int, int>} */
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
            ->filter()
            ->unique()
            ->values();
        $manualMovements = $sessionIds->isEmpty()
            ? collect()
            : CashMovement::query()
                ->whereIn('cash_session_id', $sessionIds)
                ->where('currency_code', 'BOB')
                ->where('source_type', 'manual')
                ->whereIn('movement_reason', ['branch_send', 'branch_receive'])
                ->whereIn('direction', ['expense', 'income'])
                ->get(['cash_session_id', 'currency_code', 'direction', 'amount', 'sent_branch_name', 'received_branch_name', 'movement_reason'])
                ->groupBy('cash_session_id');

        $totalCents = 0;
        $unrecordedByBranch = [];
        $count = 0;
        foreach ($requests as $request) {
            if ($request->status === 'matched'
                && ($request->pairedRequest?->status !== 'matched'
                    || $request->pairedRequest?->direction !== 'receive'
                    || MoneyAmount::toCents($request->pairedRequest->amount) !== MoneyAmount::toCents($request->amount))) {
                continue;
            }

            $amountCents = MoneyAmount::toCents($request->amount);
            $branchId = (int) $request->cashSession->cashDrawer->branch_id;
            $totalCents += $amountCents;
            $manualMovementAlreadyDeducted = $this->hasManualTransferMovement($request, $manualMovements)
                || ($request->pairedRequest && $this->hasManualTransferMovement($request->pairedRequest, $manualMovements));
            if (! $manualMovementAlreadyDeducted) {
                $unrecordedByBranch[$branchId] = ($unrecordedByBranch[$branchId] ?? 0) + $amountCents;
            }
            $count++;
        }

        return ['total_cents' => $totalCents, 'count' => $count, 'by_branch' => $unrecordedByBranch];
    }

    private function hasManualTransferMovement(CashTransferRequest $request, Collection $manualMovements): bool
    {
        $direction = $request->direction === 'send' ? 'expense' : 'income';
        $reason = $request->direction === 'send' ? 'branch_send' : 'branch_receive';
        $branchField = $request->direction === 'send' ? 'sent_branch_name' : 'received_branch_name';
        $branchNames = array_values(array_unique(array_filter([
            trim((string) $request->counterparty_branch_name),
            trim((string) $request->counterpartyBranch?->name),
            trim((string) $request->counterpartyBranch?->code),
        ])));

        return $manualMovements->get($request->cash_session_id, collect())->contains(
            fn (CashMovement $movement): bool => $movement->direction === $direction
                && $movement->movement_reason === $reason
                && MoneyAmount::toCents($movement->amount) === MoneyAmount::toCents($request->amount)
                && in_array(trim((string) $movement->{$branchField}), $branchNames, true),
        );
    }

    /** @return array<string, array{amount_cents: int, count: int, gross_weight: string, fine_weight: string}> */
    private function purchasesByWorkDate(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $summaries = [];
        $receipts = CashReceipt::query()
            ->where('operation_type', 'purchase')
            ->where('currency_code', 'BOB')
            ->where('status', 'confirmed')
            ->whereHas('cashSession', fn ($query) => $query
                ->whereDate('work_date', '>=', $from->toDateString())
                ->whereDate('work_date', '<=', $to->toDateString()))
            ->with([
                'cashSession:id,work_date',
                'items:id,cash_receipt_id,weight_grams,gold_purity',
            ])
            ->get(['id', 'cash_session_id', 'subtotal', 'cancelled_total', 'weight_total', 'gold_purity']);

        foreach ($receipts as $receipt) {
            $workDate = $receipt->cashSession->work_date->toDateString();
            $summaries[$workDate] ??= $this->emptyPurchaseSummary();
            $summaries[$workDate]['count']++;
            $summaries[$workDate]['amount_cents'] += MoneyAmount::toCents((string) ($receipt->subtotal ?? $receipt->cancelled_total ?? '0.00'));

            if ($receipt->items->isNotEmpty()) {
                foreach ($receipt->items as $item) {
                    $summaries[$workDate]['gross_weight'] = MoneyAmount::addDecimals($summaries[$workDate]['gross_weight'], (string) $item->weight_grams);
                    $summaries[$workDate]['fine_weight'] = MoneyAmount::addDecimals(
                        $summaries[$workDate]['fine_weight'],
                        $this->fineWeight((string) $item->weight_grams, (string) $item->gold_purity),
                    );
                }

                continue;
            }

            $summaries[$workDate]['gross_weight'] = MoneyAmount::addDecimals($summaries[$workDate]['gross_weight'], (string) $receipt->weight_total);
            $summaries[$workDate]['fine_weight'] = MoneyAmount::addDecimals(
                $summaries[$workDate]['fine_weight'],
                $this->fineWeight((string) $receipt->weight_total, (string) $receipt->gold_purity),
            );
        }

        return $summaries;
    }

    private function fineWeight(string $grossWeight, string $purityPercent): string
    {
        return BigDecimal::of($grossWeight)
            ->multipliedBy($purityPercent)
            ->dividedBy('100', 6, RoundingMode::HalfUp)
            ->toScale(6, RoundingMode::HalfUp)
            ->__toString();
    }

    private function kilograms(string $grams): string
    {
        return BigDecimal::of($grams)
            ->dividedBy('1000', 3, RoundingMode::HalfUp)
            ->toScale(3, RoundingMode::HalfUp)
            ->__toString();
    }

    /** @return array{amount_cents: int, count: int, gross_weight: string, fine_weight: string} */
    private function emptyPurchaseSummary(): array
    {
        return ['amount_cents' => 0, 'count' => 0, 'gross_weight' => '0.000000', 'fine_weight' => '0.000000'];
    }

    /** @param array{amount_cents: int, count: int, gross_weight: string, fine_weight: string} $left
     *  @param array{amount_cents: int, count: int, gross_weight: string, fine_weight: string} $right
     *  @return array{amount_cents: int, count: int, gross_weight: string, fine_weight: string}
     */
    private function addPurchaseSummaries(array $left, array $right): array
    {
        return [
            'amount_cents' => $left['amount_cents'] + $right['amount_cents'],
            'count' => $left['count'] + $right['count'],
            'gross_weight' => MoneyAmount::addDecimals($left['gross_weight'], $right['gross_weight']),
            'fine_weight' => MoneyAmount::addDecimals($left['fine_weight'], $right['fine_weight']),
        ];
    }
}
