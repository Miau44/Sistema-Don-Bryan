<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\CashReceiptPayment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

class CashReportService
{
    public function __construct(
        private readonly CashBalanceService $balances,
        private readonly CashReceiptPendingService $pendingReceipts,
    ) {}

    /** @return array{session: CashSession, balances: array<string, array{opening: string, income: string, expense: string, theoretical: string}>, totals: array<string, array{income: string, expense: string}>, previous_differences: array<string, string>, movement_balances: array<int, string>} */
    public function forSession(CashSession $session): array
    {
        $cutoff = $session->status === 'closed' && $session->closed_at ? $session->closed_at : now();
        $session->load([
            'cashDrawer.branch',
            'user',
            'closedBy',
            'balances' => fn ($query) => $query->where('currency_code', 'BOB')->with('currency'),
            'balances.previousSession.counts' => fn ($query) => $query->where('currency_code', 'BOB')->with('currency'),
            'counts' => fn ($query) => $query->where('currency_code', 'BOB')->with('currency'),
            'movements' => fn ($query) => $query->where('currency_code', 'BOB')->with(['currency', 'createdBy', 'receipt.identifier'])->orderBy('occurred_at')->orderBy('id'),
            'receipts' => fn ($query) => $query->where('currency_code', 'BOB')->with([
                'identifier',
                'recordedBy',
                'currency',
                'cashMovement',
                'payments' => fn ($payments) => $payments->where('paid_at', '<=', $cutoff),
            ])->orderBy('created_at')->orderBy('id'),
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
        $receiptPaidCumulativeCents = 0;
        $purchaseValueCents = 0;
        $pendingForDayCents = 0;
        $weightedPurityTotal = BigDecimal::of('0');
        $weightForAverage = BigDecimal::of('0');
        $bobReceipts = $session->receipts->filter(fn ($receipt) => $receipt->operation_type === 'purchase' && $receipt->currency_code === 'BOB')->values();
        $legacyReceipts = $session->receipts
            ->filter(fn ($receipt) => $receipt->currency_code === 'BOB' && $receipt->operation_type !== 'purchase')
            ->values();
        foreach ($bobReceipts as $receipt) {
            $weightTotal = MoneyAmount::addDecimals($weightTotal, $receipt->weight_total);
            $subtotalCents = MoneyAmount::toCents($receipt->subtotal ?? $receipt->cancelled_total);
            $paidForReceiptCents = MoneyAmount::toCents($receipt->paid_amount);
            $remainingForReceiptCents = max(0, $subtotalCents - $paidForReceiptCents);
            $receiptPaidCumulativeCents += $paidForReceiptCents;
            $purchaseValueCents += $subtotalCents;
            $pendingForDayCents += $remainingForReceiptCents;
            $receiptWeight = BigDecimal::of($receipt->weight_total);
            $weightForAverage = $weightForAverage->plus($receiptWeight);
            $weightedPurityTotal = $weightedPurityTotal->plus($receiptWeight->multipliedBy($receipt->gold_purity));
            $receiptRunning[$receipt->id] = [
                'weight' => $weightTotal,
                'paid' => MoneyAmount::fromCents($paidForReceiptCents),
                'paid_cumulative' => MoneyAmount::fromCents($receiptPaidCumulativeCents),
                'pending' => MoneyAmount::fromCents($remainingForReceiptCents),
                'payment_status' => $receipt->payment_status,
                'last_paid_at' => $receipt->payments->last()?->paid_at,
            ];
        }
        $paidCents = 0;
        foreach (CashReceiptPayment::query()->where('cash_session_id', $session->id)->where('paid_at', '<=', $cutoff)->orderBy('id')->cursor() as $payment) {
            $paidCents += MoneyAmount::toCents($payment->amount);
        }
        $averagePurity = $weightForAverage->isZero()
            ? null
            : (string) $weightedPurityTotal->dividedBy($weightForAverage, 6, RoundingMode::HalfUp)->toScale(6, RoundingMode::HalfUp);
        $bob = $balances['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'];
        $branch = $session->cashDrawer->branch;
        $availableCents = MoneyAmount::signedCents($bob['theoretical']);
        $criticalCents = MoneyAmount::toCents((string) ($branch->cash_critical_threshold ?? '100.00'));
        $warningCents = MoneyAmount::toCents((string) ($branch->cash_warning_threshold ?? '500.00'));
        $cashStatus = $availableCents <= $criticalCents ? 'critical' : ($availableCents <= $warningCents ? 'low' : 'sufficient');
        $pendingSnapshot = $this->pendingReceipts->snapshotForDrawer($session, $cutoff);
        $bobCount = $session->counts->firstWhere('currency_code', 'BOB');
        $realCashCents = $session->status === 'closed' && $bobCount
            ? MoneyAmount::toCents($bobCount->counted_amount)
            : $availableCents;
        $pendingCents = MoneyAmount::toCents($pendingSnapshot['amount']);
        $projectedCents = $realCashCents - $pendingCents;
        $cashToGetCents = max(0, $pendingCents - $realCashCents);
        $manualCents = ['income' => 0, 'expense' => 0];
        $transferCents = ['income' => 0, 'expense' => 0];
        $managementFundingReceivedCents = 0;
        foreach ($session->movements->where('currency_code', 'BOB') as $movement) {
            if (in_array($movement->source_type, ['receipt', 'receipt_payment'], true)) {
                continue;
            }
            if ($movement->source_type === 'internal_transfer') {
                $transferCents[$movement->direction] += MoneyAmount::toCents($movement->amount);
            } elseif ($movement->source_type === 'management_funding_request') {
                $managementFundingReceivedCents += MoneyAmount::toCents($movement->amount);
            } else {
                $manualCents[$movement->direction] += MoneyAmount::toCents($movement->amount);
            }
        }
        $movementHistory = $this->movementHistory($session, $balances['BOB']['opening'] ?? '0.00');

        return [
            'session' => $session,
            'balances' => $balances,
            'totals' => $totals,
            'previous_differences' => $previousDifferences,
            'movement_balances' => $movementBalances,
            'movement_history' => $movementHistory,
            'cash_movements' => $session->movements->where('currency_code', 'BOB')->where('source_type', '!=', 'receipt')->values(),
            'receipts' => $session->receipts,
            'bob_receipts' => $bobReceipts,
            'legacy_receipts' => $legacyReceipts,
            'transfer_requests' => $session->transferRequests,
            'receipt_running' => $receiptRunning,
            'receipt_totals' => [
                'weight' => $weightTotal,
                'purchase_value' => MoneyAmount::fromCents($purchaseValueCents),
                'paid' => MoneyAmount::fromCents($paidCents),
                'pending' => MoneyAmount::fromCents($pendingForDayCents),
                'pending_count' => $bobReceipts->filter(fn ($receipt) => $receiptRunning[$receipt->id]['payment_status'] === 'Pendiente')->count(),
                'average_purity' => $averagePurity,
            ],
            'pending_receipts' => $pendingSnapshot['pending_receipts'],
            'pending_totals' => [
                'count' => $pendingSnapshot['count'],
                'amount' => $pendingSnapshot['amount'],
                'paid_accumulated' => $pendingSnapshot['paid_amount'],
            ],
            'cash_real' => MoneyAmount::fromCents($realCashCents),
            'cash_projected' => MoneyAmount::fromCents($projectedCents),
            'cash_to_get' => MoneyAmount::fromCents($cashToGetCents),
            'cash_status' => $cashStatus,
            'cash_thresholds' => ['critical' => MoneyAmount::fromCents($criticalCents), 'warning' => MoneyAmount::fromCents($warningCents)],
            'manual_totals' => ['income' => MoneyAmount::fromCents($manualCents['income']), 'expense' => MoneyAmount::fromCents($manualCents['expense'])],
            'transfer_totals' => ['received' => MoneyAmount::fromCents($transferCents['income']), 'sent' => MoneyAmount::fromCents($transferCents['expense'])],
            'management_funding_totals' => ['received' => MoneyAmount::fromCents($managementFundingReceivedCents)],
        ];
    }

    /** @return array<int, array{code: string, occurred_at: Carbon, detail: string, income: ?string, expense: ?string, balance: string, received_branch: ?string, sent_branch: ?string, observations: ?string, status: string}> */
    private function movementHistory(CashSession $session, string $openingAmount): array
    {
        $transferRequests = $session->transferRequests;
        $linkedTransferIds = $transferRequests->keyBy(fn ($request): string => (string) $request->id);
        $events = [];

        foreach ($session->movements->where('currency_code', 'BOB') as $movement) {
            if ($movement->source_type === 'internal_transfer' && $linkedTransferIds->has((string) $movement->source_id)) {
                continue;
            }
            $events[] = [
                'occurred_at' => $movement->occurred_at,
                'id' => (int) $movement->id,
                'kind' => 'movement',
                'item' => $movement,
            ];
        }

        foreach ($transferRequests as $transfer) {
            $events[] = [
                'occurred_at' => $transfer->status === 'confirmed' ? ($transfer->reviewed_at ?? $transfer->created_at) : $transfer->created_at,
                'id' => (int) $transfer->id,
                'kind' => 'transfer',
                'item' => $transfer,
            ];
        }

        usort($events, function (array $left, array $right): int {
            $timeOrder = strcmp($left['occurred_at']->format('U.u'), $right['occurred_at']->format('U.u'));

            return $timeOrder !== 0 ? $timeOrder : (($left['kind'] <=> $right['kind']) ?: ($left['id'] <=> $right['id']));
        });

        $balanceCents = MoneyAmount::toCents($openingAmount);
        $rows = [[
            'code' => 'APERTURA',
            'occurred_at' => $session->opened_at,
            'detail' => 'Saldo inicial de la jornada',
            'income' => null,
            'expense' => null,
            'balance' => $openingAmount,
            'received_branch' => null,
            'sent_branch' => null,
            'observations' => null,
            'status' => 'confirmed',
        ]];
        foreach ($events as $event) {
            if ($event['kind'] === 'movement') {
                $movement = $event['item'];
                $receipt = $movement->receipt;
                $cents = MoneyAmount::toCents($movement->amount);
                $balanceCents += $movement->direction === 'income' ? $cents : -$cents;
                $rows[] = [
                    'code' => $receipt?->identifier?->code ?? 'MOV-'.str_pad((string) $movement->id, 8, '0', STR_PAD_LEFT),
                    'occurred_at' => $movement->occurred_at,
                    'detail' => $receipt
                        ? 'Compra de oro · '.($receipt->customer_name ?? 'Cliente')
                        : match ($movement->income_source) {
                            'external' => 'Ingreso externo · Entregó: '.$movement->external_income_name.' · Recibió: '.$movement->createdBy?->name.' · '.$movement->concept,
                            'owner_funds' => 'Aporte personal del propietario · Entregó: '.$movement->external_income_name.' · Recibió: '.$movement->createdBy?->name.' · '.$movement->concept,
                            'management' => 'Aporte de Gerencia · Entregó: '.$movement->external_income_name.' · Recibió: '.$movement->createdBy?->name.' · '.$movement->concept,
                            default => $movement->concept,
                        },
                    'income' => $movement->direction === 'income' ? $movement->amount : null,
                    'expense' => $movement->direction === 'expense' ? $movement->amount : null,
                    'balance' => MoneyAmount::fromCents($balanceCents),
                    'received_branch' => $movement->received_branch_name,
                    'sent_branch' => $movement->sent_branch_name,
                    'observations' => $movement->observations,
                    'status' => 'confirmed',
                ];

                continue;
            }

            $transfer = $event['item'];
            $confirmed = $transfer->status === 'confirmed';
            $counterparty = $transfer->counterparty_branch_name ?: $transfer->counterpartyBranch?->name ?: 'Sucursal pendiente de identificar';
            $statusLabels = [
                'pending_identification' => 'Pendiente de identificación',
                'pending' => 'Pendiente de contraparte',
                'matched' => 'Conciliado · pendiente de autorización',
                'rejected' => 'Rechazado',
            ];
            $branchValue = $confirmed
                ? $counterparty.' · Confirmado'
                : $counterparty.' · '.($statusLabels[$transfer->status] ?? $transfer->status).' · Bs '.MoneyAmount::localized($transfer->amount);
            if ($confirmed) {
                $cents = MoneyAmount::toCents($transfer->amount);
                $balanceCents += $transfer->direction === 'receive' ? $cents : -$cents;
            }

            $rows[] = [
                'code' => 'TRF-'.str_pad((string) $transfer->id, 8, '0', STR_PAD_LEFT),
                'occurred_at' => $event['occurred_at'],
                'detail' => $transfer->concept ?: ($transfer->direction === 'receive' ? 'Movimiento de ingreso' : 'Movimiento de egreso'),
                'income' => $confirmed && $transfer->direction === 'receive' ? $transfer->amount : null,
                'expense' => $confirmed && $transfer->direction === 'send' ? $transfer->amount : null,
                'balance' => MoneyAmount::fromCents($balanceCents),
                'received_branch' => $transfer->direction === 'receive' ? $branchValue : null,
                'sent_branch' => $transfer->direction === 'send' ? $branchValue : null,
                'observations' => $transfer->observations,
                'status' => $transfer->status,
            ];
        }

        return $rows;
    }
}
