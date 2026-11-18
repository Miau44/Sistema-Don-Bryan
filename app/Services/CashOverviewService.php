<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Models\Currency;
use DomainException;

class CashOverviewService
{
    public function __construct(private readonly CashBalanceService $balances) {}

    /** @return array{currencies: array<int, string>, branches: array<int, array<string, mixed>>, totals: array<string, array{current: string, last_close: string}>} */
    public function forManagement(): array
    {
        $currencyCodes = Currency::query()->whereIn('code', ['BOB', 'USD', 'PEN'])->orderBy('code')->pluck('code')->all();
        $branches = Branch::query()
            ->with(['cashDrawers' => fn ($query) => $query->with([
                'demoOpeningBalances',
                'sessions' => fn ($sessions) => $sessions->with('counts')->orderByDesc('work_date'),
            ])])
            ->orderBy('code')
            ->get();

        $result = [];
        $totalCents = [];
        $closedTotalCents = [];
        foreach ($currencyCodes as $code) {
            $totalCents[$code] = 0;
            $closedTotalCents[$code] = 0;
        }

        foreach ($branches as $branch) {
            $currentCents = array_fill_keys($currencyCodes, 0);
            $lastCloseCents = array_fill_keys($currencyCodes, 0);
            $hasOpenSession = false;
            $hasAnySession = false;
            $lastClosedAt = null;

            foreach ($branch->cashDrawers as $drawer) {
                $this->addDrawerCurrentBalance($drawer, $currencyCodes, $currentCents, $hasOpenSession, $hasAnySession, $lastClosedAt);
                $this->addDrawerLastClose($drawer, $currencyCodes, $lastCloseCents, $lastClosedAt);
            }

            $current = [];
            $lastClose = [];
            foreach ($currencyCodes as $code) {
                if (abs($currentCents[$code]) > MoneyAmount::MAX_CENTS || abs($lastCloseCents[$code]) > MoneyAmount::MAX_CENTS) {
                    throw new DomainException('El consolidado supera el límite decimal admitido.');
                }
                $current[$code] = MoneyAmount::fromCents($currentCents[$code]);
                $lastClose[$code] = MoneyAmount::fromCents($lastCloseCents[$code]);
                $totalCents[$code] += $currentCents[$code];
                $closedTotalCents[$code] += $lastCloseCents[$code];
            }

            $result[] = [
                'branch' => $branch,
                'current' => $current,
                'last_close' => $lastClose,
                'has_open_session' => $hasOpenSession,
                'has_any_session' => $hasAnySession,
                'last_closed_at' => $lastClosedAt,
            ];
        }

        $totals = [];
        foreach ($currencyCodes as $code) {
            $totals[$code] = [
                'current' => MoneyAmount::fromCents($totalCents[$code]),
                'last_close' => MoneyAmount::fromCents($closedTotalCents[$code]),
            ];
        }

        return ['currencies' => $currencyCodes, 'branches' => $result, 'totals' => $totals];
    }

    /** @param array<string, int> $balances */
    private function addDrawerCurrentBalance(CashDrawer $drawer, array $currencyCodes, array &$balances, bool &$hasOpenSession, bool &$hasAnySession, mixed &$lastClosedAt): void
    {
        /** @var CashSession|null $latest */
        $latest = $drawer->sessions->first();
        $hasAnySession = $hasAnySession || $drawer->sessions->isNotEmpty();
        if ($latest?->status === 'open') {
            $hasOpenSession = true;
            foreach ($this->balances->forSession($latest) as $code => $amounts) {
                if (array_key_exists($code, $balances)) {
                    $balances[$code] += MoneyAmount::signedCents($amounts['theoretical']);
                }
            }

            return;
        }

        if ($latest?->status === 'closed') {
            foreach ($latest->counts as $count) {
                if (array_key_exists($count->currency_code, $balances)) {
                    $balances[$count->currency_code] += MoneyAmount::toCents($count->counted_amount);
                }
            }

            $lastClosedAt = $this->later($lastClosedAt, $latest->closed_at);

            return;
        }

        foreach ($drawer->demoOpeningBalances as $opening) {
            if (array_key_exists($opening->currency_code, $balances)) {
                $balances[$opening->currency_code] += MoneyAmount::toCents($opening->amount);
            }
        }
    }

    /** @param array<string, int> $balances */
    private function addDrawerLastClose(CashDrawer $drawer, array $currencyCodes, array &$balances, mixed &$lastClosedAt): void
    {
        /** @var CashSession|null $closed */
        $closed = $drawer->sessions->firstWhere('status', 'closed');
        if (! $closed) {
            return;
        }

        foreach ($closed->counts as $count) {
            if (array_key_exists($count->currency_code, $balances)) {
                $balances[$count->currency_code] += MoneyAmount::toCents($count->counted_amount);
            }
        }
        $lastClosedAt = $this->later($lastClosedAt, $closed->closed_at);
    }

    private function later(mixed $current, mixed $candidate): mixed
    {
        if (! $candidate) {
            return $current;
        }

        return ! $current || $candidate->greaterThan($current) ? $candidate : $current;
    }
}
