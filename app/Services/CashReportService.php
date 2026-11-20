<?php

namespace App\Services;

use App\Models\CashSession;

class CashReportService
{
    public function __construct(private readonly CashBalanceService $balances) {}

    /** @return array{session: CashSession, balances: array<string, array{opening: string, income: string, expense: string, theoretical: string}>, totals: array<string, array{income: string, expense: string}>, previous_differences: array<string, string>, movement_balances: array<int, string>} */
    public function forSession(CashSession $session): array
    {
        $session->load([
            'cashDrawer.branch',
            'user',
            'closedBy',
            'balances.currency',
            'balances.previousSession.counts.currency',
            'counts.currency',
            'movements' => fn ($query) => $query->with(['currency', 'createdBy'])->orderBy('occurred_at')->orderBy('id'),
            'receipts' => fn ($query) => $query->with(['identifier', 'recordedBy', 'currency', 'cashMovement'])->orderBy('created_at')->orderBy('id'),
            'transferRequests' => fn ($query) => $query->with(['counterpartyBranch', 'creator', 'reviewer', 'pairedRequest'])->orderBy('created_at')->orderBy('id'),
        ]);

        $balances = $this->balances->forSession($session);
        $totalsCents = [];
        foreach (array_keys($balances) as $currencyCode) {
            $totalsCents[$currencyCode] = ['income' => 0, 'expense' => 0];
        }

        foreach ($session->movements as $movement) {
            $column = $movement->direction === 'income' ? 'income' : 'expense';
            $totalsCents[$movement->currency_code][$column] += MoneyAmount::toCents($movement->amount);
            if ($totalsCents[$movement->currency_code][$column] > MoneyAmount::MAX_CENTS) {
                throw new \DomainException('El total del reporte supera el límite decimal admitido.');
            }
        }

        $totals = [];
        foreach ($totalsCents as $currencyCode => $amounts) {
            $totals[$currencyCode] = [
                'income' => MoneyAmount::fromCents($amounts['income']),
                'expense' => MoneyAmount::fromCents($amounts['expense']),
            ];
        }

        $previousDifferences = [];
        foreach ($session->balances as $balance) {
            $previousCount = $balance->previousSession?->counts->firstWhere('currency_code', $balance->currency_code);
            if ($previousCount) {
                $previousDifferences[$balance->currency_code] = $previousCount->difference_amount;
            }
        }

        $runningCents = [];
        foreach ($session->balances as $balance) {
            $runningCents[$balance->currency_code] = MoneyAmount::toCents($balance->opening_amount);
        }
        $movementBalances = [];
        foreach ($session->movements as $movement) {
            $cents = MoneyAmount::toCents($movement->amount);
            $runningCents[$movement->currency_code] += $movement->direction === 'income' ? $cents : -$cents;
            $movementBalances[$movement->id] = MoneyAmount::fromCents($runningCents[$movement->currency_code]);
        }

        $receiptRunning = [];
        $weightTotal = '0.000000';
        $paidCents = 0;
        $bobReceipts = $session->receipts->filter(fn ($receipt) => $receipt->operation_type === 'purchase' && $receipt->currency_code === 'BOB')->values();
        $legacyReceipts = $session->receipts->reject(fn ($receipt) => $receipt->operation_type === 'purchase' && $receipt->currency_code === 'BOB')->values();
        $legacyMovements = $session->movements->where('currency_code', '!=', 'BOB')->where('source_type', '!=', 'receipt')->values();
        foreach ($bobReceipts as $receipt) {
            $weightTotal = MoneyAmount::addDecimals($weightTotal, $receipt->weight_total);
            $paidCents += MoneyAmount::toCents($receipt->cancelled_total);
            $receiptRunning[$receipt->id] = [
                'weight' => $weightTotal,
                'paid' => MoneyAmount::fromCents($paidCents),
            ];
        }
        $bob = $balances['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'];
        $branch = $session->cashDrawer->branch;
        $availableCents = MoneyAmount::signedCents($bob['theoretical']);
        $criticalCents = MoneyAmount::toCents((string) ($branch->cash_critical_threshold ?? '100.00'));
        $warningCents = MoneyAmount::toCents((string) ($branch->cash_warning_threshold ?? '500.00'));
        $cashStatus = $availableCents <= $criticalCents ? 'critical' : ($availableCents <= $warningCents ? 'low' : 'sufficient');
        $manualCents = ['income' => 0, 'expense' => 0];
        $transferCents = ['income' => 0, 'expense' => 0];
        foreach ($session->movements->where('currency_code', 'BOB') as $movement) {
            if ($movement->source_type === 'receipt') {
                continue;
            }
            if ($movement->source_type === 'internal_transfer') {
                $transferCents[$movement->direction] += MoneyAmount::toCents($movement->amount);
            } else {
                $manualCents[$movement->direction] += MoneyAmount::toCents($movement->amount);
            }
        }

        return [
            'session' => $session,
            'balances' => $balances,
            'totals' => $totals,
            'previous_differences' => $previousDifferences,
            'movement_balances' => $movementBalances,
            'cash_movements' => $session->movements->where('currency_code', 'BOB')->where('source_type', '!=', 'receipt')->values(),
            'legacy_movements' => $legacyMovements,
            'receipts' => $session->receipts,
            'bob_receipts' => $bobReceipts,
            'legacy_receipts' => $legacyReceipts,
            'transfer_requests' => $session->transferRequests,
            'receipt_running' => $receiptRunning,
            'receipt_totals' => ['weight' => $weightTotal, 'paid' => MoneyAmount::fromCents($paidCents)],
            'cash_status' => $cashStatus,
            'cash_thresholds' => ['critical' => MoneyAmount::fromCents($criticalCents), 'warning' => MoneyAmount::fromCents($warningCents)],
            'manual_totals' => ['income' => MoneyAmount::fromCents($manualCents['income']), 'expense' => MoneyAmount::fromCents($manualCents['expense'])],
            'transfer_totals' => ['received' => MoneyAmount::fromCents($transferCents['income']), 'sent' => MoneyAmount::fromCents($transferCents['expense'])],
        ];
    }
}
