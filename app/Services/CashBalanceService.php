<?php

namespace App\Services;

use App\Models\CashSession;
use DomainException;

class CashBalanceService
{
    /** @return array<string, array{opening: string, income: string, expense: string, theoretical: string}> */
    public function forSession(CashSession $session): array
    {
        $balances = [];

        foreach ($session->balances()->with('currency')->orderBy('currency_code')->get() as $opening) {
            if ($opening->currency_code !== 'BOB') {
                throw new DomainException('Las jornadas solo admiten saldos en bolivianos.');
            }

            $balances[$opening->currency_code] = [
                'opening_cents' => MoneyAmount::toCents($opening->opening_amount),
                'income_cents' => 0,
                'expense_cents' => 0,
            ];
        }

        foreach ($session->movements()->orderBy('id')->cursor() as $movement) {
            if ($movement->currency_code !== 'BOB') {
                throw new DomainException('Las jornadas solo admiten movimientos en bolivianos.');
            }

            if (! isset($balances[$movement->currency_code])) {
                throw new DomainException('El movimiento usa una moneda que no está en el saldo de apertura.');
            }

            $cents = MoneyAmount::toCents($movement->amount);
            $key = $movement->direction === 'income' ? 'income_cents' : 'expense_cents';
            $balances[$movement->currency_code][$key] += $cents;
            if ($balances[$movement->currency_code][$key] > MoneyAmount::MAX_CENTS) {
                throw new DomainException('El total de movimientos supera el límite decimal admitido.');
            }
        }

        $result = [];
        foreach ($balances as $currencyCode => $balance) {
            $theoretical = $balance['opening_cents'] + $balance['income_cents'] - $balance['expense_cents'];
            if (abs($theoretical) > MoneyAmount::MAX_CENTS) {
                throw new DomainException('El saldo supera el límite decimal admitido.');
            }

            $result[$currencyCode] = [
                'opening' => MoneyAmount::fromCents($balance['opening_cents']),
                'income' => MoneyAmount::fromCents($balance['income_cents']),
                'expense' => MoneyAmount::fromCents($balance['expense_cents']),
                'theoretical' => MoneyAmount::fromCents($theoretical),
            ];
        }

        return $result;
    }

    public function theoreticalCents(CashSession $session, string $currencyCode): int
    {
        $balances = $this->forSession($session);
        if (! isset($balances[$currencyCode])) {
            throw new DomainException('La moneda no está habilitada para esta jornada.');
        }

        return MoneyAmount::signedCents($balances[$currencyCode]['theoretical']);
    }
}
