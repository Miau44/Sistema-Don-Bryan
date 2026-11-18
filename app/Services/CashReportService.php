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
            'receipts' => fn ($query) => $query->with(['identifier', 'recordedBy', 'currency', 'cashMovement'])->orderBy('id'),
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

        return [
            'session' => $session,
            'balances' => $balances,
            'totals' => $totals,
            'previous_differences' => $previousDifferences,
            'movement_balances' => $movementBalances,
            'cash_movements' => $session->movements->where('source_type', '!=', 'receipt')->values(),
            'receipts' => $session->receipts,
        ];
    }
}
