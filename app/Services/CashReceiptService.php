<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashReceipt;
use App\Models\CashReceiptEdit;
use App\Models\CashReceiptItem;
use App\Models\CashReceiptPayment;
use App\Models\Client;
use App\Models\CashSession;
use App\Models\OperationType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class CashReceiptService
{
    public function __construct(
        private readonly CashMovementService $movements,
        private readonly CashBalanceService $balances,
        private readonly InternalCodeGenerator $codes,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(CashSession $session, User $user, array $data): CashReceipt
    {
        $data['operation_type'] ??= 'purchase';
        $data['currency_code'] ??= 'BOB';
        $data['material_origin'] = trim((string) ($data['material_origin'] ?? ''));
        if ($data['material_origin'] === '') {
            throw ValidationException::withMessages(['material_origin' => 'Indica la procedencia del material para esta compra.']);
        }
        $normalizedItems = $this->normalizeItems($data);
        $data['items'] = $normalizedItems['rows'];
        $data['weight_total'] = $normalizedItems['weight_total'];
        $data['price_per_gram'] = $normalizedItems['price_per_gram'];
        $data['gold_purity'] = $normalizedItems['gold_purity'];
        $weight = $normalizedItems['weight_total'];
        $price = $normalizedItems['price_per_gram'];
        $purity = $normalizedItems['gold_purity'];
        $subtotalCents = $normalizedItems['subtotal_cents'];
        $paymentOption = $data['payment_option'] ?? '';
        $initialPaymentCents = match ($paymentOption) {
            'full' => $subtotalCents,
            'none' => 0,
            'partial' => isset($data['initial_payment_amount']) && trim((string) $data['initial_payment_amount']) !== ''
                ? MoneyAmount::toWholeBolivianoCents((string) $data['initial_payment_amount'])
                : throw ValidationException::withMessages(['initial_payment_amount' => 'Indica cuánto dinero entregarás al cliente.']),
            default => throw ValidationException::withMessages(['payment_option' => 'Elige si pagarás toda la compra, una parte o nada todavía.']),
        };
        $advanceCents = $initialPaymentCents < $subtotalCents ? $initialPaymentCents : 0;

        if (! $this->isPositive($weight)) {
            throw ValidationException::withMessages(['weight_total' => 'El peso debe ser mayor que cero.']);
        }
        if (! $this->isPositive($price)) {
            throw ValidationException::withMessages(['price_per_gram' => 'El precio por gramo debe ser mayor que cero.']);
        }
        if ($this->exceedsPurityRange($purity)) {
            throw ValidationException::withMessages(['gold_purity' => 'La ley debe estar entre 0 y 100 por ciento.']);
        }
        if ($subtotalCents <= 0) {
            throw ValidationException::withMessages(['weight_total' => 'El subtotal debe ser mayor que cero.']);
        }
        if ($initialPaymentCents > $subtotalCents) {
            throw ValidationException::withMessages(['initial_payment_amount' => 'El dinero entregado no puede superar el valor total de la compra.']);
        }
        if ($paymentOption === 'partial' && $initialPaymentCents === 0) {
            throw ValidationException::withMessages(['initial_payment_amount' => 'Para entregar una parte, escribe un importe mayor que cero.']);
        }
        if ($paymentOption === 'partial' && $initialPaymentCents === $subtotalCents) {
            throw ValidationException::withMessages(['payment_option' => 'Elige “Pagar toda la compra” si entregarás el importe completo.']);
        }
        if (($data['operation_type'] ?? 'purchase') !== 'purchase' || ($data['currency_code'] ?? 'BOB') !== 'BOB') {
            throw ValidationException::withMessages(['operation_type' => 'Solo se admiten compras de oro pagadas en bolivianos.']);
        }

        try {
            return DB::transaction(function () use ($session, $user, $data, $weight, $price, $purity, $subtotalCents, $advanceCents, $initialPaymentCents): CashReceipt {
                $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
                $existing = CashReceipt::query()
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    $this->assertSameRequest($existing, $lockedSession, $user, $data, $weight, $price, $purity, $initialPaymentCents);

                    return $existing->load(['identifier', 'cashMovement', 'items']);
                }

                $this->assertCanCreate($lockedSession, $user, $data['currency_code']);
                $client = isset($data['client_id'])
                    ? Client::query()->whereKey($data['client_id'])->lockForUpdate()->firstOrFail()
                    : null;
                if ($client && ! $client->is_active) {
                    throw ValidationException::withMessages(['client_id' => 'El cliente está inactivo; selecciona un cliente activo.']);
                }

                $operationType = OperationType::query()->where('code', 'RECIBO')->first();
                if (! $operationType || ! $operationType->is_active) {
                    throw ValidationException::withMessages(['operation_type' => 'La generación de recibos está deshabilitada.']);
                }

                $identifier = $this->codes->next(
                    $operationType,
                    createdBy: $user,
                );
                $receipt = CashReceipt::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'internal_identifier_id' => $identifier->id,
                    'cash_session_id' => $lockedSession->id,
                    'recorded_by' => $user->id,
                    'client_id' => $client?->id,
                    'operation_type' => $data['operation_type'],
                    'currency_code' => $data['currency_code'],
                    'weight_total' => $weight,
                    'price_per_gram' => $price,
                    'cancelled_total' => MoneyAmount::fromCents($initialPaymentCents),
                    'subtotal' => MoneyAmount::fromCents($subtotalCents),
                    'advance_amount' => MoneyAmount::fromCents($advanceCents),
                    'customer_name' => $client?->fullName() ?? trim($data['customer_name']),
                    'material_origin' => trim($data['material_origin']),
                    'gold_purity' => $purity,
                    'idempotency_key' => $data['idempotency_key'],
                    'status' => 'confirmed',
                ]);

                foreach ($data['items'] as $position => $item) {
                    $receipt->items()->create([
                        'position' => $position + 1,
                        'material' => $item['material'],
                        'weight_grams' => $item['weight_grams'],
                        'gold_purity' => $item['gold_purity'],
                        'price_per_gram' => $item['price_per_gram'],
                        'subtotal' => $item['subtotal'],
                    ]);
                }

                $movement = null;
                if ($initialPaymentCents > 0) {
                    $movement = $this->movements->record(
                        $lockedSession,
                        $user,
                        'expense',
                        MoneyAmount::fromCents($initialPaymentCents),
                        $data['currency_code'],
                        ucfirst($data['operation_type']).' · recibo '.$identifier->code,
                        $identifier->code,
                        $data['idempotency_key'],
                        'receipt',
                        (string) $receipt->id,
                    );
                    $receipt->update(['cash_movement_id' => $movement->id]);
                    $payment = CashReceiptPayment::query()->create([
                        'cash_receipt_id' => $receipt->id,
                        'cash_session_id' => $lockedSession->id,
                        'cash_movement_id' => $movement->id,
                        'recorded_by' => $user->id,
                        'payment_type' => 'initial',
                        'payment_sequence' => 1,
                        'amount' => MoneyAmount::fromCents($initialPaymentCents),
                        'idempotency_key' => $data['idempotency_key'],
                        'paid_at' => now(),
                    ]);
                }

                $this->audit->record('recibo_comercial_confirmado', $receipt, metadata: [
                    'code' => $identifier->code,
                    'operation_type' => $receipt->operation_type,
                    'cash_session_id' => $lockedSession->id,
                    'cash_movement_id' => $movement?->id,
                    'currency_code' => $receipt->currency_code,
                    'initial_payment_amount' => MoneyAmount::fromCents($initialPaymentCents),
                    'remaining_amount' => MoneyAmount::fromCents($subtotalCents - $initialPaymentCents),
                ]);
                if (isset($payment)) {
                    $this->audit->record('recibo_pago_registrado', $payment, metadata: [
                        'cash_receipt_id' => $receipt->id,
                        'cash_session_id' => $lockedSession->id,
                        'cash_movement_id' => $movement?->id,
                        'payment_type' => 'initial',
                        'amount' => $payment->amount,
                    ]);
                }

                return $receipt->load(['identifier', 'cashMovement', 'items']);
            }, 5);
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if (! in_array($sqlState, ['23000', '23505'], true)) {
                throw $exception;
            }

            $existing = CashReceipt::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                $this->assertSameRequest($existing, $session, $user, $data, $weight, $price, $purity, $initialPaymentCents);

                return $existing->load(['identifier', 'cashMovement', 'items']);
            }

            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function edit(CashReceipt $receipt, CashSession $session, User $user, array $data): CashReceiptEdit
    {
        $data['material_origin'] = trim((string) ($data['material_origin'] ?? ''));
        if ($data['material_origin'] === '') {
            throw ValidationException::withMessages(['material_origin' => 'Indica la procedencia del material para este recibo.']);
        }
        $normalizedItems = $this->normalizeItems(['items' => $data['items']]);
        $barsSubtotalCents = $normalizedItems['subtotal_cents'];
        $amountAddedCents = MoneyAmount::toWholeBolivianoCents((string) ($data['amount_added'] ?? '0'));
        $reason = trim((string) $data['reason']);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Explica el motivo de la edición con al menos cinco caracteres.']);
        }

        return DB::transaction(function () use ($receipt, $session, $user, $data, $normalizedItems, $barsSubtotalCents, $amountAddedCents, $reason): CashReceiptEdit {
            $lockedReceipt = CashReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $existingEdit = CashReceiptEdit::query()->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($existingEdit) {
                if ((int) $existingEdit->cash_receipt_id !== (int) $lockedReceipt->id
                    || (int) $existingEdit->edited_by !== (int) $user->id
                    || $existingEdit->reason !== $reason) {
                    throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para otra edición de recibo.']);
                }

                return $existingEdit->load('cashMovement');
            }

            $this->assertCanEdit($lockedReceipt, $lockedSession, $user);
            $previousEdit = CashReceiptEdit::query()
                ->where('cash_receipt_id', $lockedReceipt->id)
                ->orderByDesc('edited_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            $previousEditData = $previousEdit?->after_data ?? [];
            $manualAdjustmentCents = MoneyAmount::toCents((string) ($previousEditData['manual_adjustment_total'] ?? '0.00'));
            if ($amountAddedCents > MoneyAmount::MAX_CENTS - $manualAdjustmentCents) {
                throw ValidationException::withMessages(['amount_added' => 'El monto acumulado supera el lÃ­mite permitido.']);
            }
            $newManualAdjustmentCents = $manualAdjustmentCents + $amountAddedCents;
            if ($barsSubtotalCents > MoneyAmount::MAX_CENTS - $newManualAdjustmentCents) {
                throw ValidationException::withMessages(['amount_added' => 'El total final supera el lÃ­mite permitido.']);
            }
            $newSubtotalCents = $barsSubtotalCents + $newManualAdjustmentCents;
            $clientId = $data['client_id'] ?? null;
            $client = $clientId === null
                ? null
                : Client::withTrashed()->whereKey($clientId)->lockForUpdate()->firstOrFail();
            $sameClient = ($lockedReceipt->client_id === null && $client === null)
                || ($client !== null && (int) $lockedReceipt->client_id === (int) $client->id);
            if ($lockedReceipt->client_id !== null && $client === null) {
                throw ValidationException::withMessages(['client_id' => 'Selecciona el cliente asociado a este recibo.']);
            }
            if ($client && (! $client->is_active || $client->trashed()) && ! $sameClient) {
                throw ValidationException::withMessages(['client_id' => 'Selecciona un cliente activo para cambiar el recibo.']);
            }
            $customerName = $client
                ? ($sameClient && ($client->trashed() || ! $client->is_active) ? $lockedReceipt->customer_name : $client->fullName())
                : ($sameClient ? $lockedReceipt->customer_name : 'Cliente ocasional');
            $materialOrigin = trim((string) $data['material_origin']);
            $oldSubtotalCents = MoneyAmount::toCents((string) ($lockedReceipt->subtotal ?? $lockedReceipt->cancelled_total));
            $paidCents = 0;
            $paymentRows = $lockedReceipt->payments()->lockForUpdate()->get();
            foreach ($paymentRows as $payment) {
                $paidCents += MoneyAmount::toCents($payment->amount);
            }
            $editHistory = CashReceiptEdit::query()
                ->where('cash_receipt_id', $lockedReceipt->id)
                ->orderBy('edited_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $financialCorrection = null;
            if ($newSubtotalCents !== $oldSubtotalCents) {
                if (($data['financial_confirmation'] ?? null) !== '1') {
                    throw ValidationException::withMessages(['financial_confirmation' => 'Confirma que el total corregido corresponde al dinero realmente entregado al cliente.']);
                }

                $financialCorrection = $this->reconcileFinancialPayments(
                    $lockedReceipt,
                    $lockedSession,
                    $paymentRows,
                    $editHistory,
                    $newSubtotalCents,
                    $paidCents,
                    $data,
                );
                $amountDeltaCents = $newSubtotalCents - $oldSubtotalCents;
                $currentBalance = $this->balances->forSession($lockedSession)['BOB'];
                $availableCents = MoneyAmount::signedCents($currentBalance['theoretical']);
                $projectedBalanceCents = $availableCents - $amountDeltaCents;
                $expenseCents = MoneyAmount::toCents($currentBalance['expense']);
                if ($amountDeltaCents > 0 && $amountDeltaCents > max(0, $availableCents)) {
                    throw ValidationException::withMessages(['items' => 'La corrección requiere Bs '.MoneyAmount::localized(MoneyAmount::fromCents($amountDeltaCents)).' adicionales y la caja no tiene suficiente efectivo disponible.']);
                }
                if (($amountDeltaCents > 0 && $amountDeltaCents > MoneyAmount::MAX_CENTS - $expenseCents)
                    || abs($projectedBalanceCents) > MoneyAmount::MAX_CENTS) {
                    throw ValidationException::withMessages(['items' => 'La corrección supera el límite permitido para el saldo o los movimientos de caja.']);
                }
                $financialCorrection['delta_cents'] = $amountDeltaCents;
            } elseif ($newSubtotalCents < $paidCents) {
                throw ValidationException::withMessages(['items' => 'El total final no puede ser menor al dinero que ya se entregó al cliente.']);
            }
            $lockedReceipt->load('items');
            $beforeData = $this->receiptSnapshot($lockedReceipt, $paidCents, $manualAdjustmentCents);
            $newReceiptData = [
                'client_id' => $client?->id,
                'customer_name' => $customerName,
                'material_origin' => $materialOrigin,
                'weight_total' => $normalizedItems['weight_total'],
                'price_per_gram' => $normalizedItems['price_per_gram'],
                'gold_purity' => $normalizedItems['gold_purity'],
                'subtotal' => MoneyAmount::fromCents($newSubtotalCents),
            ];
            $newRows = array_map(static fn (array $item): array => [
                'material' => $item['material'],
                'weight_grams' => $item['weight_grams'],
                'gold_purity' => $item['gold_purity'],
                'price_per_gram' => $item['price_per_gram'],
                'subtotal' => $item['subtotal'],
            ], $normalizedItems['rows']);
            $receiptDataUnchanged = [
                'client_id' => $lockedReceipt->client_id === null ? null : (int) $lockedReceipt->client_id,
                'customer_name' => $lockedReceipt->customer_name,
                'material_origin' => $lockedReceipt->material_origin,
                'weight_total' => $lockedReceipt->weight_total,
                'price_per_gram' => $lockedReceipt->price_per_gram,
                'gold_purity' => $lockedReceipt->gold_purity,
                'subtotal' => (string) $lockedReceipt->subtotal,
            ] === $newReceiptData;
            $oldRows = $lockedReceipt->items->map(static fn (CashReceiptItem $item): array => [
                'material' => $item->material,
                'weight_grams' => $item->weight_grams,
                'gold_purity' => $item->gold_purity,
                'price_per_gram' => $item->price_per_gram,
                'subtotal' => $item->subtotal,
            ])->all();
            if ($receiptDataUnchanged && $oldRows === $newRows && $financialCorrection === null) {
                throw ValidationException::withMessages(['reason' => 'No hay cambios para guardar en este recibo.']);
            }

            $newPaidCents = $financialCorrection === null ? $paidCents : $newSubtotalCents;
            $correctionDetails = null;
            if ($financialCorrection !== null) {
                $rectifiedPayments = array_map(static fn (array $row): array => [
                    'payment_id' => (int) $row['payment']->id,
                    'cash_movement_id' => (int) $row['movement']->id,
                    'payment_type' => $row['payment']->payment_type,
                    'payment_amount_before' => MoneyAmount::fromCents($row['payment_before_cents']),
                    'payment_amount_after' => MoneyAmount::fromCents($row['payment_after_cents']),
                    'movement_amount_before' => MoneyAmount::fromCents($row['movement_before_cents']),
                    'movement_amount_after' => MoneyAmount::fromCents($row['movement_after_cents']),
                    'difference' => MoneyAmount::fromCents($row['payment_after_cents'] - $row['payment_before_cents']),
                ], $financialCorrection['rectifications']);
                $correctionDetails = [
                    'difference' => MoneyAmount::fromCents($financialCorrection['delta_cents']),
                    'rectified_payments' => $rectifiedPayments,
                ];
                if (count($rectifiedPayments) === 1) {
                    $correctionDetails += $rectifiedPayments[0];
                }
                $beforeData['financial_correction'] = $correctionDetails;
            }

            $lockedReceipt->update([
                ...$newReceiptData,
                'cancelled_total' => MoneyAmount::fromCents($newPaidCents),
                'advance_amount' => $financialCorrection === null
                    ? $lockedReceipt->advance_amount
                    : MoneyAmount::fromCents($financialCorrection['advance_cents']),
            ]);
            $lockedReceipt->items()->delete();
            foreach ($normalizedItems['rows'] as $position => $item) {
                $lockedReceipt->items()->create([
                    'position' => $position + 1,
                    ...$item,
                ]);
            }

            if ($financialCorrection !== null) {
                foreach ($financialCorrection['rectifications'] as $row) {
                    $row['payment']->update(['amount' => MoneyAmount::fromCents($row['payment_after_cents'])]);
                    $row['movement']->update(['amount' => MoneyAmount::fromCents($row['movement_after_cents'])]);
                }
            }

            $lockedReceipt->load('items');
            $afterData = $this->receiptSnapshot($lockedReceipt, $newPaidCents, $newManualAdjustmentCents);
            $afterData['amount_added'] = '0.00';
            if ($correctionDetails !== null) {
                $afterData['financial_correction'] = $correctionDetails;
            }

            $edit = CashReceiptEdit::query()->create([
                'cash_receipt_id' => $lockedReceipt->id,
                'cash_session_id' => $lockedSession->id,
                'edited_by' => $user->id,
                'idempotency_key' => $data['idempotency_key'],
                'reason' => $reason,
                'previous_subtotal' => MoneyAmount::fromCents($oldSubtotalCents),
                'new_subtotal' => MoneyAmount::fromCents($newSubtotalCents),
                'amount_delta' => MoneyAmount::fromCents($newSubtotalCents - $oldSubtotalCents),
                'additional_payment_amount' => '0.00',
                'before_data' => $beforeData,
                'after_data' => $afterData,
                'edited_at' => now(),
            ]);

            if ($financialCorrection !== null) {
                foreach ($financialCorrection['rectifications'] as $index => $row) {
                    $this->audit->record('movimiento_caja_rectificado', $row['movement'], reason: $reason, metadata: [
                        'cash_receipt_id' => $lockedReceipt->id,
                        'cash_receipt_edit_id' => $edit->id,
                        'cash_receipt_payment_id' => $row['payment']->id,
                        'payment_type' => $row['payment']->payment_type,
                        'previous_amount' => $correctionDetails['rectified_payments'][$index]['movement_amount_before'],
                        'corrected_amount' => $correctionDetails['rectified_payments'][$index]['movement_amount_after'],
                        'difference' => $correctionDetails['rectified_payments'][$index]['difference'],
                    ]);
                }
            }

            $this->audit->record('recibo_editado', $edit, reason: $reason, metadata: [
                'cash_receipt_id' => $lockedReceipt->id,
                'cash_session_id' => $lockedSession->id,
                'cash_movement_ids' => array_column($correctionDetails['rectified_payments'] ?? [], 'cash_movement_id'),
                'cash_receipt_payment_ids' => array_column($correctionDetails['rectified_payments'] ?? [], 'payment_id'),
                ...((count($correctionDetails['rectified_payments'] ?? []) === 1) ? [
                    'cash_movement_id' => $correctionDetails['rectified_payments'][0]['cash_movement_id'],
                    'cash_receipt_payment_id' => $correctionDetails['rectified_payments'][0]['payment_id'],
                ] : []),
                'previous_subtotal' => $edit->previous_subtotal,
                'new_subtotal' => $edit->new_subtotal,
                'amount_delta' => $edit->amount_delta,
                'additional_payment_amount' => $edit->additional_payment_amount,
                'financial_correction' => $correctionDetails,
                'amount_added' => MoneyAmount::fromCents($amountAddedCents),
                'manual_adjustment_total' => MoneyAmount::fromCents($newManualAdjustmentCents),
                'edited_by' => $user->id,
            ]);

            return $edit->load('cashMovement');
        }, 5);
    }

    private function assertCanEdit(CashReceipt $receipt, CashSession $session, User $user): void
    {
        if ($receipt->operation_type !== 'purchase' || $receipt->currency_code !== 'BOB') {
            throw ValidationException::withMessages(['cash_receipt' => 'Solo se pueden editar compras de oro en bolivianos.']);
        }
        if ($receipt->status !== 'confirmed') {
            throw ValidationException::withMessages(['cash_receipt' => 'Solo se pueden editar recibos confirmados.']);
        }
        if ((int) $receipt->cash_session_id !== (int) $session->id
            || $session->status !== 'open'
            || (int) $session->user_id !== (int) $user->id
            || ! $user->is_active
            || ! $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists()) {
            throw ValidationException::withMessages(['cash_session' => 'El recibo solo se puede editar en tu jornada abierta y asignada.']);
        }
    }

    /** @return array{rectifications: array<int, array<string, mixed>>, delta_cents: int, advance_cents: int} */
    private function reconcileFinancialPayments(
        CashReceipt $receipt,
        CashSession $session,
        \Illuminate\Database\Eloquent\Collection $paymentRows,
        \Illuminate\Database\Eloquent\Collection $editHistory,
        int $newSubtotalCents,
        int $paidCents,
        array $data,
    ): array {
        $error = 'No se puede corregir el importe de forma segura porque los pagos, movimientos o el historial de este recibo no coinciden. Puedes guardar cambios que no alteren su importe o solicitar una revisión de Gerencia.';
        $movementIds = $paymentRows->pluck('cash_movement_id')->filter()
            ->merge($editHistory->pluck('cash_movement_id')->filter())->unique()->values();
        $movements = CashMovement::query()->whereIn('id', $movementIds)->lockForUpdate()->get()->keyBy('id');
        $historyValidation = $this->validateReceiptEditHistory($receipt, $editHistory, $paymentRows, $movements, $error);
        $historyByKey = $historyValidation['by_key'];
        $correctionChains = $historyValidation['correction_chains'];

        $currentSubtotalCents = MoneyAmount::toCents((string) ($receipt->subtotal ?? $receipt->cancelled_total));
        $cancelledTotalCents = MoneyAmount::toCents((string) $receipt->cancelled_total);
        if ($currentSubtotalCents !== $paidCents || $cancelledTotalCents !== $paidCents) {
            throw ValidationException::withMessages(['items' => 'La corrección económica solo se permite cuando el recibo está completamente pagado y el total coincide con la suma de sus pagos. Las deudas reales deben conservarse.']);
        }

        $cashCandidates = [];
        $historicalEditCandidates = [];
        $protectedCents = 0;
        $initialPayment = null;
        $hasInitialPayment = $paymentRows->contains(static fn (CashReceiptPayment $payment): bool => $payment->payment_type === 'initial');
        foreach ($paymentRows as $payment) {
            $paymentCents = MoneyAmount::toCents((string) $payment->amount);
            $movement = $payment->cash_movement_id === null ? null : $movements->get((int) $payment->cash_movement_id);
            if ($paymentCents < 0) {
                throw ValidationException::withMessages(['items' => $error]);
            }
            if ($paymentCents === 0 && ! in_array($payment->payment_type, ['initial', 'edit_adjustment', 'installment'], true)) {
                throw ValidationException::withMessages(['items' => $error]);
            }

            if (in_array($payment->payment_type, ['initial', 'edit_adjustment', 'installment'], true)) {
                if ($movement === null
                    || (int) $movement->cash_session_id !== (int) $payment->cash_session_id
                    || $movement->currency_code !== 'BOB'
                    || $movement->direction !== 'expense'
                    || $movement->idempotency_key !== $payment->idempotency_key
                    || (int) $movement->created_by !== (int) $payment->recorded_by
                    || MoneyAmount::toCents((string) $movement->amount) !== $paymentCents) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
            }

            if ($payment->payment_type === 'initial') {
                if ($initialPayment !== null
                    || $receipt->cash_movement_id === null
                    || (int) $receipt->cash_movement_id !== (int) $movement->id
                    || (int) $payment->cash_session_id !== (int) $session->id
                    || (int) $payment->recorded_by !== (int) $receipt->recorded_by
                    || $movement->source_type !== 'receipt'
                    || $movement->source_id !== (string) $receipt->id
                    || (int) $movement->created_by !== (int) $receipt->recorded_by) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $initialPayment = $payment;
                $initialCorrectionChain = $correctionChains[(int) $payment->id] ?? [];
                $this->validatePaymentCorrectionChain($payment, $movement, $initialCorrectionChain, $error);
                if ($paymentCents === 0 && $initialCorrectionChain === []) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $cashCandidates[] = ['payment' => $payment, 'movement' => $movement, 'before_cents' => $paymentCents, 'after_cents' => $paymentCents];
                continue;
            }

            if ($payment->payment_type === 'edit_adjustment') {
                $originEdit = $historyByKey[$payment->idempotency_key] ?? null;
                if ($originEdit === null
                    || MoneyAmount::toCents((string) $originEdit->additional_payment_amount) <= 0
                    || $originEdit->cash_movement_id === null
                    || (int) $originEdit->cash_movement_id !== (int) $movement->id
                    || (int) $originEdit->cash_session_id !== (int) $payment->cash_session_id
                    || (int) $originEdit->cash_session_id !== (int) $session->id
                    || (int) $originEdit->edited_by !== (int) $payment->recorded_by
                    || $movement->source_type !== 'receipt_edit_payment'
                    || $movement->source_id !== $originEdit->idempotency_key) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $this->historicalPaymentAmountCents($payment, $movement, $originEdit, $paymentRows, $correctionChains, $error);
                $historicalEditCandidates[] = ['payment' => $payment, 'movement' => $movement, 'before_cents' => $paymentCents, 'after_cents' => 0];
                continue;
            }

            if ($payment->payment_type === 'installment') {
                if ($movement->source_type !== 'receipt_payment' || $movement->source_id !== $payment->idempotency_key) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $paymentCorrectionChain = $correctionChains[(int) $payment->id] ?? [];
                $this->validatePaymentCorrectionChain($payment, $movement, $paymentCorrectionChain, $error);
                if ($paymentCents === 0 && $paymentCorrectionChain === []) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                if (! $hasInitialPayment
                    && (int) $payment->cash_session_id === (int) $session->id
                    && (int) $payment->recorded_by === (int) $session->user_id) {
                    $cashCandidates[] = ['payment' => $payment, 'movement' => $movement, 'before_cents' => $paymentCents, 'after_cents' => $paymentCents];
                } else {
                    $protectedCents += $paymentCents;
                }
                continue;
            }

            if ($payment->payment_type === 'management') {
                if ($payment->cash_movement_id !== null || $payment->cash_session_id !== null || trim((string) $payment->external_reference) === '') {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $protectedCents += $paymentCents;
                continue;
            }

            throw ValidationException::withMessages(['items' => $error]);
        }

        $advanceCents = MoneyAmount::toCents((string) ($receipt->advance_amount ?? '0.00'));
        if (($receipt->cash_movement_id !== null && $initialPayment === null)
            || ($advanceCents > 0 && ($initialPayment === null || $advanceCents !== MoneyAmount::toCents((string) $initialPayment->amount)))) {
            throw ValidationException::withMessages(['items' => $error]);
        }
        $rectifiableCents = array_sum(array_column($cashCandidates, 'before_cents'))
            + array_sum(array_column($historicalEditCandidates, 'before_cents'));
        if ($rectifiableCents + $protectedCents !== $paidCents) {
            throw ValidationException::withMessages(['items' => $error]);
        }
        $targetCashCents = $newSubtotalCents - $protectedCents;
        if ($targetCashCents < 0) {
            throw ValidationException::withMessages(['items' => 'El total corregido no puede ser menor que los pagos directos de Gerencia o los abonos protegidos de otras jornadas.']);
        }
        if ($cashCandidates === [] && $targetCashCents > 0) {
            throw ValidationException::withMessages(['items' => 'No existe un pago de caja rectificable para aplicar esta corrección. Los pagos directos de Gerencia y los abonos registrados en otras jornadas se conservan sin cambios.']);
        }

        $cashCandidateCents = array_sum(array_column($cashCandidates, 'before_cents'));
        $cashDeltaCents = $targetCashCents - $cashCandidateCents;
        if ($cashDeltaCents > 0) {
            $lastIndex = count($cashCandidates) - 1;
            if ($cashDeltaCents > MoneyAmount::MAX_CENTS - $cashCandidates[$lastIndex]['after_cents']) {
                throw ValidationException::withMessages(['items' => 'El importe corregido supera el límite permitido para un pago de caja.']);
            }
            $cashCandidates[$lastIndex]['after_cents'] += $cashDeltaCents;
        } elseif ($cashDeltaCents < 0) {
            $remainingToReduce = -$cashDeltaCents;
            for ($index = count($cashCandidates) - 1; $index >= 0 && $remainingToReduce > 0; $index--) {
                $reduction = min($remainingToReduce, $cashCandidates[$index]['after_cents']);
                $cashCandidates[$index]['after_cents'] -= $reduction;
                $remainingToReduce -= $reduction;
            }
            if ($remainingToReduce > 0) {
                throw ValidationException::withMessages(['items' => 'No se pudo distribuir la reducción entre los pagos de caja rectificables.']);
            }
        }

        if ($paymentRows->count() > 1 && ($data['distribution_confirmation'] ?? null) !== '1') {
            throw ValidationException::withMessages(['distribution_confirmation' => 'Confirma la distribución exacta mostrada entre los pagos de caja del recibo.']);
        }

        $rectifications = array_values(array_filter(
            [...$cashCandidates, ...$historicalEditCandidates],
            static fn (array $row): bool => $row['after_cents'] !== $row['before_cents'],
        ));
        $initialAfterCents = $initialPayment === null ? 0 : MoneyAmount::toCents((string) $initialPayment->amount);
        foreach ($cashCandidates as $candidate) {
            if ($candidate['payment']->payment_type === 'initial') {
                $initialAfterCents = $candidate['after_cents'];
                break;
            }
        }

        return [
            'rectifications' => array_map(static fn (array $row): array => [
                'payment' => $row['payment'],
                'movement' => $row['movement'],
                'payment_before_cents' => $row['before_cents'],
                'payment_after_cents' => $row['after_cents'],
                'movement_before_cents' => MoneyAmount::toCents((string) $row['movement']->amount),
                'movement_after_cents' => $row['after_cents'],
            ], $rectifications),
            'delta_cents' => $newSubtotalCents - $currentSubtotalCents,
            'advance_cents' => $advanceCents > 0 ? $initialAfterCents : 0,
        ];
    }

    /** @return array{by_key: array<string, CashReceiptEdit>, correction_chains: array<int, array<int, array{edit_id: int, entry: array<string, mixed>}>>} */
    private function validateReceiptEditHistory(
        CashReceipt $receipt,
        \Illuminate\Database\Eloquent\Collection $editHistory,
        \Illuminate\Database\Eloquent\Collection $paymentRows,
        \Illuminate\Support\Collection $movements,
        string $error,
    ): array {
        $historyByKey = [];
        $correctionChains = [];
        $paymentsByKey = $paymentRows->keyBy('idempotency_key');
        $paymentsById = $paymentRows->keyBy('id');
        $previousSubtotalCents = null;
        foreach ($editHistory as $edit) {
            $beforeData = is_array($edit->before_data) ? $edit->before_data : [];
            $afterData = is_array($edit->after_data) ? $edit->after_data : [];
            $previousCents = MoneyAmount::toCents((string) $edit->previous_subtotal);
            $newCents = MoneyAmount::toCents((string) $edit->new_subtotal);
            if (($previousSubtotalCents !== null && $previousSubtotalCents !== $previousCents)
                || $newCents - $previousCents !== MoneyAmount::signedCents((string) $edit->amount_delta)
                || (isset($beforeData['subtotal']) && MoneyAmount::toCents((string) $beforeData['subtotal']) !== $previousCents)
                || (isset($afterData['subtotal']) && MoneyAmount::toCents((string) $afterData['subtotal']) !== $newCents)) {
                throw ValidationException::withMessages(['items' => $error]);
            }
            $previousSubtotalCents = $newCents;
            $historyByKey[$edit->idempotency_key] = $edit;

            $additionalCents = MoneyAmount::toCents((string) $edit->additional_payment_amount);
            if ($additionalCents > 0) {
                $payment = $paymentsByKey->get($edit->idempotency_key);
                $movement = $edit->cash_movement_id === null ? null : $movements->get((int) $edit->cash_movement_id);
                if ($payment === null || $payment->payment_type !== 'edit_adjustment' || $movement === null
                    || (int) $payment->cash_movement_id !== (int) $movement->id
                    || ! isset($beforeData['paid_total'], $afterData['paid_total'])
                    || MoneyAmount::toCents((string) ($beforeData['paid_total'] ?? '-1')) + $additionalCents
                        !== MoneyAmount::toCents((string) ($afterData['paid_total'] ?? '-2'))) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
            } elseif ($edit->cash_movement_id !== null) {
                throw ValidationException::withMessages(['items' => $error]);
            }

            $correction = $afterData['financial_correction'] ?? null;
            $correctionEntries = $this->financialCorrectionEntries($correction);
            if ($correction !== null && $correctionEntries === []) {
                throw ValidationException::withMessages(['items' => $error]);
            }
            $correctionDeltaCents = 0;
            foreach ($correctionEntries as $entry) {
                if (! isset($entry['payment_id'], $entry['cash_movement_id'], $entry['payment_amount_before'], $entry['payment_amount_after'], $entry['movement_amount_before'], $entry['movement_amount_after'])
                    || MoneyAmount::toCents((string) $entry['payment_amount_after']) !== MoneyAmount::toCents((string) $entry['movement_amount_after'])) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $correctedPayment = $paymentsById->get((int) $entry['payment_id']);
                if ($correctedPayment === null
                    || ! in_array($correctedPayment->payment_type, ['initial', 'edit_adjustment', 'installment'], true)
                    || (int) $correctedPayment->cash_movement_id !== (int) $entry['cash_movement_id']) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $correctionChains[(int) $correctedPayment->id][] = ['edit_id' => (int) $edit->id, 'entry' => $entry];
                $entryDeltaCents = MoneyAmount::toCents((string) $entry['payment_amount_after'])
                    - MoneyAmount::toCents((string) $entry['payment_amount_before']);
                if (isset($entry['difference']) && MoneyAmount::signedCents((string) $entry['difference']) !== $entryDeltaCents) {
                    throw ValidationException::withMessages(['items' => $error]);
                }
                $correctionDeltaCents += $entryDeltaCents;
            }
            if ($correction !== null
                && (! isset($correction['difference'])
                    || MoneyAmount::signedCents((string) $correction['difference']) !== $correctionDeltaCents)) {
                throw ValidationException::withMessages(['items' => $error]);
            }
        }

        if ($previousSubtotalCents !== null
            && $previousSubtotalCents !== MoneyAmount::toCents((string) ($receipt->subtotal ?? $receipt->cancelled_total))) {
            throw ValidationException::withMessages(['items' => $error]);
        }

        return ['by_key' => $historyByKey, 'correction_chains' => $correctionChains];
    }

    private function historicalPaymentAmountCents(
        CashReceiptPayment $payment,
        CashMovement $movement,
        CashReceiptEdit $originEdit,
        \Illuminate\Database\Eloquent\Collection $paymentRows,
        array $correctionChains,
        string $error,
    ): int {
        $expectedPaymentCents = MoneyAmount::toCents((string) $originEdit->additional_payment_amount);
        $expectedMovementCents = $expectedPaymentCents;
        $correctionChain = $correctionChains[(int) $payment->id] ?? [];
        foreach ($correctionChain as $correctionRow) {
            if ($correctionRow['edit_id'] <= (int) $originEdit->id) {
                continue;
            }
            $entry = $correctionRow['entry'];
            if ((int) ($entry['cash_movement_id'] ?? 0) !== (int) $movement->id
                || MoneyAmount::toCents((string) ($entry['payment_amount_before'] ?? '-1')) !== $expectedPaymentCents
                || MoneyAmount::toCents((string) ($entry['movement_amount_before'] ?? '-1')) !== $expectedMovementCents) {
                throw ValidationException::withMessages(['items' => $error]);
            }
            $expectedPaymentCents = MoneyAmount::toCents((string) $entry['payment_amount_after']);
            $expectedMovementCents = MoneyAmount::toCents((string) $entry['movement_amount_after']);
        }
        $originBeforeData = is_array($originEdit->before_data) ? $originEdit->before_data : [];
        $historicalPriorPaidCents = 0;
        foreach ($paymentRows as $priorPayment) {
            if ((int) $priorPayment->payment_sequence >= (int) $payment->payment_sequence) {
                continue;
            }
            $priorPaymentCents = MoneyAmount::toCents((string) $priorPayment->amount);
            foreach ($correctionChains[(int) $priorPayment->id] ?? [] as $priorCorrection) {
                if ($priorCorrection['edit_id'] <= (int) $originEdit->id) {
                    continue;
                }
                $entry = $priorCorrection['entry'];
                $priorPaymentCents += MoneyAmount::toCents((string) $entry['payment_amount_before'])
                    - MoneyAmount::toCents((string) $entry['payment_amount_after']);
            }
            $historicalPriorPaidCents += $priorPaymentCents;
        }
        if (! isset($originBeforeData['paid_total'])
            || MoneyAmount::toCents((string) $originBeforeData['paid_total']) !== $historicalPriorPaidCents) {
            throw ValidationException::withMessages(['items' => $error]);
        }
        if ($expectedPaymentCents !== MoneyAmount::toCents((string) $payment->amount)
            || $expectedMovementCents !== MoneyAmount::toCents((string) $movement->amount)) {
            throw ValidationException::withMessages(['items' => $error]);
        }

        return $expectedPaymentCents;
    }

    private function validatePaymentCorrectionChain(
        CashReceiptPayment $payment,
        CashMovement $movement,
        array $correctionChain,
        string $error,
    ): void {
        $expectedPaymentCents = null;
        $expectedMovementCents = null;
        foreach ($correctionChain as $correctionRow) {
            $entry = $correctionRow['entry'];
            $paymentBeforeCents = MoneyAmount::toCents((string) $entry['payment_amount_before']);
            $movementBeforeCents = MoneyAmount::toCents((string) $entry['movement_amount_before']);
            if ((int) $entry['cash_movement_id'] !== (int) $movement->id
                || ($expectedPaymentCents !== null && $paymentBeforeCents !== $expectedPaymentCents)
                || ($expectedMovementCents !== null && $movementBeforeCents !== $expectedMovementCents)) {
                throw ValidationException::withMessages(['items' => $error]);
            }
            $expectedPaymentCents = MoneyAmount::toCents((string) $entry['payment_amount_after']);
            $expectedMovementCents = MoneyAmount::toCents((string) $entry['movement_amount_after']);
        }
        if (($expectedPaymentCents === null && MoneyAmount::toCents((string) $payment->amount) === 0)
            || ($expectedPaymentCents !== null
                && ($expectedPaymentCents !== MoneyAmount::toCents((string) $payment->amount)
                    || $expectedMovementCents !== MoneyAmount::toCents((string) $movement->amount)))) {
            throw ValidationException::withMessages(['items' => $error]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function financialCorrectionEntries(mixed $correction): array
    {
        if (! is_array($correction)) {
            return [];
        }
        if (isset($correction['rectified_payments']) && is_array($correction['rectified_payments'])) {
            return array_values($correction['rectified_payments']);
        }
        if (isset($correction['payment_id'])) {
            return [$correction];
        }

        return [];
    }

    /** @return array<string, mixed> */
    private function receiptSnapshot(CashReceipt $receipt, int $paidCents, int $manualAdjustmentCents): array
    {
        return [
            'client_id' => $receipt->client_id === null ? null : (int) $receipt->client_id,
            'customer_name' => $receipt->customer_name,
            'material_origin' => $receipt->material_origin,
            'weight_total' => $receipt->weight_total,
            'price_per_gram' => $receipt->price_per_gram,
            'gold_purity' => $receipt->gold_purity,
            'subtotal' => (string) ($receipt->subtotal ?? $receipt->cancelled_total),
            'manual_adjustment_total' => MoneyAmount::fromCents($manualAdjustmentCents),
            'paid_total' => MoneyAmount::fromCents($paidCents),
            'items' => $receipt->items->map(static fn (CashReceiptItem $item): array => [
                'position' => $item->position,
                'material' => $item->material,
                'weight_grams' => $item->weight_grams,
                'gold_purity' => $item->gold_purity,
                'price_per_gram' => $item->price_per_gram,
                'subtotal' => $item->subtotal,
            ])->values()->all(),
        ];
    }

    /** @return array{rows: array<int, array{weight_grams: string, gold_purity: string, price_per_gram: string, subtotal: string}>, weight_total: string, price_per_gram: string, gold_purity: string, subtotal_cents: int} */
    private function normalizeItems(array $data): array
    {
        $sourceItems = $data['items'] ?? [[
            'weight_grams' => $data['weight_total'] ?? '',
            'gold_purity' => $data['gold_purity'] ?? '',
            'price_per_gram' => $data['price_per_gram'] ?? '',
        ]];
        if (! is_array($sourceItems) || $sourceItems === []) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos una barra a la compra.']);
        }

        $rows = [];
        $weightTotal = BigDecimal::of('0');
        $weightedPurity = BigDecimal::of('0');
        $subtotalCents = 0;
        foreach (array_values($sourceItems) as $index => $source) {
            if (! is_array($source)) {
                throw ValidationException::withMessages(['items.'.$index => 'La barra de oro no es válida.']);
            }
            $weightKey = array_key_exists('weight_grams', $source) ? 'weight_grams' : 'weight_total';
            $weight = $this->normalizeDecimal((string) ($source[$weightKey] ?? ''), 6, 'items.'.$index.'.weight_grams');
            $price = $this->normalizeWholeDecimal((string) ($source['price_per_gram'] ?? ''), 'items.'.$index.'.price_per_gram');
            $purity = $this->normalizeDecimal((string) ($source['gold_purity'] ?? ''), 6, 'items.'.$index.'.gold_purity');
            $material = $source['material'] ?? null;
            if ($material !== null && ! array_key_exists($material, CashReceiptItem::MATERIALS)) {
                throw ValidationException::withMessages(['items.'.$index.'.material' => 'Selecciona un tipo de material válido.']);
            }
            if (! $this->isPositive($weight)) {
                throw ValidationException::withMessages(['items.'.$index.'.weight_grams' => 'El peso debe ser mayor que cero.']);
            }
            if (! $this->isPositive($price)) {
                throw ValidationException::withMessages(['items.'.$index.'.price_per_gram' => 'El precio por gramo debe ser mayor que cero.']);
            }
            if ($this->exceedsPurityRange($purity)) {
                throw ValidationException::withMessages(['items.'.$index.'.gold_purity' => 'La ley debe estar entre 0 y 100 por ciento.']);
            }

            try {
                $itemSubtotalCents = MoneyAmount::roundCentsToWholeBoliviano(MoneyAmount::multiplyDecimalsToCents($weight, $price));
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['items.'.$index.'.weight_grams' => 'El subtotal de la barra supera el límite permitido.']);
            }
            if ($itemSubtotalCents <= 0) {
                throw ValidationException::withMessages(['items.'.$index.'.weight_grams' => 'El subtotal de la barra debe ser mayor que cero.']);
            }
            if ($subtotalCents > MoneyAmount::MAX_CENTS - $itemSubtotalCents) {
                throw ValidationException::withMessages(['items' => 'El valor total supera el limite permitido.']);
            }

            $subtotalCents += $itemSubtotalCents;
            $weightDecimal = BigDecimal::of($weight);
            $weightTotal = $weightTotal->plus($weightDecimal);
            $weightedPurity = $weightedPurity->plus($weightDecimal->multipliedBy($purity));
            $rows[] = [
                'material' => $material,
                'weight_grams' => $weight,
                'gold_purity' => $purity,
                'price_per_gram' => $price,
                'subtotal' => MoneyAmount::fromCents($itemSubtotalCents),
            ];
        }

        if ($weightTotal->compareTo(BigDecimal::of('1000000000000')) >= 0) {
            throw ValidationException::withMessages(['items' => 'El peso total supera el maximo permitido.']);
        }

        return [
            'rows' => $rows,
            'weight_total' => (string) $weightTotal->toScale(6, RoundingMode::Unnecessary),
            'price_per_gram' => count($rows) === 1
                ? $rows[0]['price_per_gram']
                : (string) BigDecimal::of(MoneyAmount::fromCents($subtotalCents))
                    ->dividedBy($weightTotal, 6, RoundingMode::HalfUp)
                    ->toScale(6, RoundingMode::HalfUp),
            'gold_purity' => count($rows) === 1
                ? $rows[0]['gold_purity']
                : (string) $weightedPurity
                    ->dividedBy($weightTotal, 6, RoundingMode::HalfUp)
                    ->toScale(6, RoundingMode::HalfUp),
            'subtotal_cents' => $subtotalCents,
        ];
    }

    private function assertCanCreate(CashSession $session, User $user, string $currencyCode): void
    {
        if ($session->status !== 'open' || (int) $session->user_id !== (int) $user->id || ! $user->is_active) {
            throw ValidationException::withMessages(['cash_session' => 'Solo el responsable activo puede registrar recibos en su jornada abierta.']);
        }

        if (! $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists()) {
            throw ValidationException::withMessages(['cash_session' => 'La caja ya no está asignada a esta cuenta.']);
        }

        $enabled = $session->cashDrawer->currencies()
            ->where('currencies.code', $currencyCode)
            ->where('currencies.is_active', true)
            ->exists();
        if ($currencyCode !== 'BOB' || ! $enabled || ! $session->balances()->where('currency_code', 'BOB')->exists()) {
            throw ValidationException::withMessages(['currency_code' => 'La moneda no está habilitada para esta jornada.']);
        }
    }

    private function assertSameRequest(
        CashReceipt $receipt,
        CashSession $session,
        User $user,
        array $data,
        string $weight,
        string $price,
        string $purity,
        int $initialPaymentCents,
    ): void {
        $initialPaymentAmount = $receipt->payments()->where('payment_type', 'initial')->value('amount');
        $savedInitialPaymentCents = $initialPaymentAmount !== null
            ? MoneyAmount::toCents($initialPaymentAmount)
            : MoneyAmount::toCents($receipt->cancelled_total);
        $savedItems = $receipt->items()->orderBy('position')->get();
        $sameItems = $savedItems->count() === count($data['items']);
        foreach ($data['items'] as $position => $item) {
            $savedItem = $savedItems->get($position);
            $sameItems = $sameItems
                && $savedItem !== null
                && $savedItem->weight_grams === $item['weight_grams']
                && $savedItem->material === $item['material']
                && $savedItem->gold_purity === $item['gold_purity']
                && $savedItem->price_per_gram === $item['price_per_gram'];
        }
        $same = (int) $receipt->cash_session_id === (int) $session->id
            && (int) $receipt->recorded_by === (int) $user->id
            && $receipt->operation_type === $data['operation_type']
            && $receipt->currency_code === $data['currency_code']
            && $receipt->weight_total === $weight
            && $receipt->price_per_gram === $price
            && $receipt->gold_purity === $purity
            && $sameItems
            && $savedInitialPaymentCents === $initialPaymentCents
            && (int) ($receipt->client_id ?? 0) === (int) ($data['client_id'] ?? 0)
            && $receipt->material_origin === trim($data['material_origin'])
            && (isset($data['client_id']) || $receipt->customer_name === trim($data['customer_name']));

        if (! $same) {
            throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para un recibo con otros datos.']);
        }
    }

    private function normalizeDecimal(string $value, int $scale, string $field): string
    {
        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,'.$scale.'}))?$/', $value, $parts)) {
            throw ValidationException::withMessages([$field => 'Usa un número decimal válido con hasta '.$scale.' decimales.']);
        }

        $whole = ltrim($parts[1], '0') ?: '0';
        $fraction = str_pad($parts[2] ?? '', $scale, '0');

        return $whole.'.'.$fraction;
    }

    private function normalizeWholeDecimal(string $value, string $field): string
    {
        if (! preg_match('/^(\d{1,12})(?:\.0{1,6})?$/', $value, $parts)) {
            throw ValidationException::withMessages([$field => 'El precio por gramo debe expresarse en bolivianos enteros.']);
        }

        return (ltrim($parts[1], '0') ?: '0').'.000000';
    }

    private function isPositive(string $value): bool
    {
        [$whole, $fraction] = explode('.', $value, 2);

        return trim($whole.$fraction, '0') !== '';
    }

    private function exceedsPurityRange(string $value): bool
    {
        [$whole, $fraction] = explode('.', $value, 2);

        return (int) $whole > 100 || ((int) $whole === 100 && trim($fraction, '0') !== '');
    }
}
