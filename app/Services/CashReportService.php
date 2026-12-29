<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashReceipt;
use App\Models\CashReceiptEdit;
use App\Models\CashReceiptPayment;
use App\Models\CashSession;
use App\Models\CashTransferRequest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class CashReportService
{
    public function __construct(
        private readonly CashBalanceService $balances,
        private readonly CashReceiptPendingService $pendingReceipts,
    ) {}

    /** @return array{session: CashSession, balances: array<string, array{opening: string, income: string, expense: string, theoretical: string}>, totals: array<string, array{income: string, expense: string}>, previous_differences: array<string, string>, movement_balances: array<int, string>} */
    public function forSession(CashSession $session, string $paymentFilter = 'pending'): array
    {
        $cutoff = $session->status === 'closed' && $session->closed_at ? $session->closed_at : now();
        $session->load([
            'cashDrawer.branch',
            'user',
            'closedBy',
            'balances' => fn ($query) => $query->where('currency_code', 'BOB')->with('currency'),
            'balances.previousSession.counts' => fn ($query) => $query->where('currency_code', 'BOB')->with('currency'),
            'counts' => fn ($query) => $query->where('currency_code', 'BOB')->with('currency'),
            'countRectifications' => fn ($query) => $query->orderBy('id'),
            'movements' => fn ($query) => $query->where('currency_code', 'BOB')->with(['currency', 'createdBy', 'counterpartyUser', 'receipt.identifier', 'receiptPayment.receipt.identifier'])->orderBy('occurred_at')->orderBy('id'),
            'receipts' => fn ($query) => $query->where('currency_code', 'BOB')->with([
                'identifier',
                'recordedBy',
                'currency',
                'cashMovement',
                'items',
                'edits',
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
        $barSubtotalTotalCents = 0;
        $adjustmentTotalCents = 0;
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
            $latestEditData = $receipt->edits->first()?->after_data ?? [];
            $adjustmentCents = MoneyAmount::toCents((string) ($latestEditData['manual_adjustment_total'] ?? '0.00'));
            $barSubtotalCents = $receipt->items->isNotEmpty()
                ? $receipt->items->sum(fn ($item): int => MoneyAmount::toCents($item->subtotal))
                : max(0, $subtotalCents - $adjustmentCents);
            $paidForReceiptCents = MoneyAmount::toCents($receipt->paid_amount);
            $remainingForReceiptCents = max(0, $subtotalCents - $paidForReceiptCents);
            $receiptPaidCumulativeCents += $paidForReceiptCents;
            $purchaseValueCents += $subtotalCents;
            $barSubtotalTotalCents += $barSubtotalCents;
            $adjustmentTotalCents += $adjustmentCents;
            $pendingForDayCents += $remainingForReceiptCents;
            $receiptWeight = BigDecimal::of($receipt->weight_total);
            $weightForAverage = $weightForAverage->plus($receiptWeight);
            $weightedPurityTotal = $weightedPurityTotal->plus($receiptWeight->multipliedBy($receipt->gold_purity));
            $receiptRunning[$receipt->id] = [
                'weight' => $weightTotal,
                'paid' => MoneyAmount::fromCents($paidForReceiptCents),
                'paid_cumulative' => MoneyAmount::fromCents($receiptPaidCumulativeCents),
                'pending' => MoneyAmount::fromCents($remainingForReceiptCents),
                'bar_subtotal' => MoneyAmount::fromCents($barSubtotalCents),
                'adjustment' => MoneyAmount::fromCents($adjustmentCents),
                'subtotal' => MoneyAmount::fromCents($subtotalCents),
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
        $includePreviousDays = auth()->user()?->hasPermission('cajas.ver_todas') ?? false;
        $pendingSnapshot = $this->pendingReceipts->snapshotForBranch($session, $cutoff, $includePreviousDays);
        $controlReceipts = match ($paymentFilter) {
            'paid' => $pendingSnapshot['receipts']->reject(fn (CashReceipt $receipt) => MoneyAmount::toCents($receipt->remaining_amount) > 0)->values(),
            'all' => $pendingSnapshot['receipts'],
            default => $pendingSnapshot['pending_receipts'],
        };
        $bobCount = $session->counts->firstWhere('currency_code', 'BOB');
        $cashTheoretical = $session->status === 'closed' && $bobCount
            ? MoneyAmount::fromCents(MoneyAmount::signedCents($bobCount->theoretical_amount))
            : $bob['theoretical'];
        $countRectification = $bobCount
            ? $session->countRectifications->where('cash_session_count_id', $bobCount->id)->last()
            : null;
        $effectiveCountCents = $countRectification
            ? MoneyAmount::toCents($countRectification->corrected_counted_amount)
            : ($bobCount ? MoneyAmount::toCents($bobCount->counted_amount) : null);
        $closeDifferenceCents = $countRectification
            ? MoneyAmount::signedCents($countRectification->corrected_difference_amount)
            : ($bobCount ? MoneyAmount::signedCents($bobCount->difference_amount) : null);
        $realCashCents = $session->status === 'closed' && $bobCount
            ? ($effectiveCountCents ?? $availableCents)
            : $availableCents;
        $pendingCents = MoneyAmount::toCents($pendingSnapshot['amount']);
        $projectedCents = $realCashCents - $pendingCents;
        $cashToGetCents = max(0, $pendingCents - $realCashCents);
        $manualCents = ['income' => 0, 'expense' => 0];
        $transferCents = ['income' => 0, 'expense' => 0];
        foreach ($session->movements->where('currency_code', 'BOB') as $movement) {
            if (in_array($movement->source_type, ['receipt', 'receipt_payment', 'receipt_edit_payment'], true)) {
                continue;
            }
            if ($movement->source_type === 'internal_transfer' || in_array($movement->movement_reason, ['branch_receive', 'branch_send'], true)) {
                $transferCents[$movement->direction] += MoneyAmount::toCents($movement->amount);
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
                'bar_subtotal' => MoneyAmount::fromCents($barSubtotalTotalCents),
                'adjustments' => MoneyAmount::fromCents($adjustmentTotalCents),
                'purchase_value' => MoneyAmount::fromCents($purchaseValueCents),
                'paid' => MoneyAmount::fromCents($paidCents),
                'pending' => MoneyAmount::fromCents($pendingForDayCents),
                'pending_count' => $bobReceipts->filter(fn ($receipt) => $receiptRunning[$receipt->id]['payment_status'] === 'Pendiente')->count(),
                'average_purity' => $averagePurity,
            ],
            'pending_receipts' => $pendingSnapshot['pending_receipts'],
            'control_receipts' => $controlReceipts,
            'payment_filter' => $paymentFilter,
            'pending_totals' => [
                'count' => $pendingSnapshot['count'],
                'amount' => $pendingSnapshot['amount'],
                'paid_accumulated' => $pendingSnapshot['paid_amount'],
            ],
            'cash_real' => MoneyAmount::fromCents($realCashCents),
            'cash_theoretical' => $cashTheoretical,
            'cash_counted_original' => $bobCount?->counted_amount,
            'cash_counted' => $effectiveCountCents === null ? null : MoneyAmount::fromCents($effectiveCountCents),
            'cash_close_difference' => $closeDifferenceCents === null ? null : MoneyAmount::fromCents($closeDifferenceCents),
            'cash_count_rectification' => $countRectification,
            'cash_projected' => MoneyAmount::fromCents($projectedCents),
            'cash_to_get' => MoneyAmount::fromCents($cashToGetCents),
            'cash_status' => $cashStatus,
            'cash_thresholds' => ['critical' => MoneyAmount::fromCents($criticalCents), 'warning' => MoneyAmount::fromCents($warningCents)],
            'manual_totals' => ['income' => MoneyAmount::fromCents($manualCents['income']), 'expense' => MoneyAmount::fromCents($manualCents['expense'])],
            'transfer_totals' => ['received' => MoneyAmount::fromCents($transferCents['income']), 'sent' => MoneyAmount::fromCents($transferCents['expense'])],
        ];
    }

    /** @return Collection<int, CashReceiptEdit> */
    public function receiptEditsForSession(CashSession $session): Collection
    {
        return CashReceiptEdit::query()
            ->where('cash_session_id', $session->id)
            ->with(['receipt.identifier', 'editedBy', 'cashMovement'])
            ->orderBy('edited_at')
            ->orderBy('id')
            ->get();
    }

    /** @return array<int, array{code: string, occurred_at: Carbon, detail: string, income: ?string, expense: ?string, installment_payment: ?string, balance: string, received_branch: ?string, sent_branch: ?string, observations: ?string, counterparty_name: ?string, counterparty_user_id: ?int, movement_reason: ?string, movement: ?CashMovement, receipt_code?: ?string, status: string}> */
    private function movementHistory(CashSession $session, string $openingAmount): array
    {
        $transferRequests = $session->transferRequests->keyBy(fn ($request): string => (string) $request->id);
        $events = $session->movements
            ->where('currency_code', 'BOB')
            ->reject(fn (CashMovement $movement): bool => $movement->source_type === 'receipt_edit_payment'
                && MoneyAmount::toCents((string) $movement->amount) === 0)
            ->sortBy(fn ($movement): string => $movement->occurred_at->format('U.u').sprintf('%012d', $movement->id))
            ->values();

        $balanceCents = MoneyAmount::toCents($openingAmount);
        $rows = [[
            'code' => 'APERTURA',
            'occurred_at' => $session->opened_at,
            'detail' => 'Saldo inicial de la jornada',
            'income' => null,
            'expense' => null,
            'installment_payment' => null,
            'balance' => $openingAmount,
            'received_branch' => null,
            'sent_branch' => null,
            'observations' => null,
            'counterparty_name' => null,
            'counterparty_user_id' => null,
            'movement_reason' => null,
            'movement' => null,
            'status' => 'confirmed',
        ]];

        foreach ($events as $movement) {
            $receipt = $movement->receipt;
            $payment = $movement->receiptPayment;
            $transfer = $movement->source_type === 'internal_transfer'
                ? $transferRequests->get((string) $movement->source_id)
                : null;
            $amountCents = MoneyAmount::toCents($movement->amount);
            $balanceCents += $movement->direction === 'income' ? $amountCents : -$amountCents;
            $branchName = $transfer?->counterparty_branch_name ?: $transfer?->counterpartyBranch?->name;
            $receivedBranch = $movement->received_branch_name
                ?? ($transfer?->direction === 'receive' ? $branchName : null);
            $sentBranch = $movement->sent_branch_name
                ?? ($transfer?->direction === 'send' ? $branchName : null);
            $receiptCode = $receipt?->identifier?->code ?? $payment?->receipt?->identifier?->code;

            $rows[] = [
                'code' => $receipt && $movement->source_type === 'receipt'
                    ? ($receipt->identifier?->code ?? 'REC-'.$receipt->id)
                    : ($transfer ? 'TRF-'.str_pad((string) $transfer->id, 8, '0', STR_PAD_LEFT) : 'MOV-'.str_pad((string) $movement->id, 8, '0', STR_PAD_LEFT)),
                'occurred_at' => $movement->occurred_at,
                'detail' => $this->movementDetail($movement, $receipt, $payment, $transfer),
                'income' => $movement->direction === 'income' ? $movement->amount : null,
                'expense' => $movement->direction === 'expense' ? $movement->amount : null,
                'installment_payment' => $movement->source_type === 'receipt_payment' ? $movement->amount : null,
                'balance' => MoneyAmount::fromCents($balanceCents),
                'received_branch' => $receivedBranch,
                'sent_branch' => $sentBranch,
                'observations' => $movement->observations,
                'counterparty_name' => $movement->counterparty_name ?? $movement->external_income_name,
                'counterparty_user_id' => $movement->counterparty_user_id,
                'movement_reason' => $movement->movement_reason,
                'movement' => $movement,
                'receipt_code' => $receiptCode,
                'status' => 'confirmed',
            ];
        }

        return $rows;
    }

    private function movementDetail(CashMovement $movement, ?CashReceipt $receipt, ?CashReceiptPayment $payment, ?CashTransferRequest $transfer): string
    {
        if ($movement->source_type === 'receipt_edit_payment') {
            return 'Egreso histórico asociado a recibo';
        }

        if ($movement->source_type === 'receipt_payment') {
            return 'Abono a compra pendiente';
        }

        if ($movement->source_type === 'receipt' && $receipt) {
            return 'Compra de oro';
        }

        if ($transfer) {
            return $transfer->concept ?: 'Traslado entre sucursales';
        }

        if ($movement->source_type === 'management_funding_request') {
            return 'Persona externa · Dinero recibido de Gerencia';
        }

        $reason = match ($movement->movement_reason) {
            'external_person' => 'Persona externa',
            'branch_receive' => 'Dinero recibido de otra sucursal',
            'branch_send' => 'Dinero enviado a otra sucursal',
            'expense' => 'Gastos',
            default => in_array($movement->income_source, ['external', 'owner_funds', 'management'], true)
                ? 'Persona externa'
                : null,
        };

        if ($reason === null) {
            return $movement->concept;
        }

        $concept = trim((string) $movement->concept);

        return $concept === '' || $concept === $reason ? $reason : $reason.' · '.$concept;
    }
}
