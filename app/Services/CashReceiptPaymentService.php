<?php

namespace App\Services;

use App\Models\CashReceipt;
use App\Models\CashReceiptPayment;
use App\Models\CashSession;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashReceiptPaymentService
{
    public function __construct(
        private readonly CashMovementService $movements,
        private readonly AuditLogger $audit,
    ) {}

    public function recordInstallment(
        CashReceipt $receipt,
        CashSession $paymentSession,
        User $user,
        string $amount,
        string $idempotencyKey,
    ): CashReceiptPayment {
        $amountCents = MoneyAmount::toWholeBolivianoCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'El abono debe ser mayor que cero.']);
        }

        try {
            return DB::transaction(function () use ($receipt, $paymentSession, $user, $amountCents, $idempotencyKey): CashReceiptPayment {
                $lockedReceipt = CashReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
                $lockedSession = CashSession::query()->whereKey($paymentSession->id)->lockForUpdate()->firstOrFail();
                $existing = CashReceiptPayment::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    if (! $this->matches($existing, $lockedReceipt, $lockedSession, $user, $amountCents)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para registrar otro abono.']);
                    }

                    return $existing;
                }

                $this->assertCanPay($lockedReceipt, $lockedSession, $user);
                $subtotalCents = MoneyAmount::toCents($lockedReceipt->subtotal ?? $lockedReceipt->cancelled_total);
                $paidCents = 0;
                foreach ($lockedReceipt->payments()->lockForUpdate()->get(['amount']) as $savedPayment) {
                    $paidCents += MoneyAmount::toCents($savedPayment->amount);
                }
                $remainingCents = $subtotalCents - $paidCents;
                if ($remainingCents <= 0) {
                    throw ValidationException::withMessages(['cash_receipt' => 'Este recibo ya está pagado por completo.']);
                }
                if ($amountCents > $remainingCents) {
                    throw ValidationException::withMessages(['amount' => 'El abono supera el saldo pendiente del recibo.']);
                }

                $lockedReceipt->loadMissing('identifier');
                $code = $lockedReceipt->identifier?->code ?? 'REC-'.$lockedReceipt->id;
                $movement = $this->movements->record(
                    $lockedSession,
                    $user,
                    'expense',
                    MoneyAmount::fromCents($amountCents),
                    'BOB',
                    'Abono de recibo '.$code,
                    $code,
                    $idempotencyKey,
                    'receipt_payment',
                    $idempotencyKey,
                    'Abono de compra de oro',
                );

                $payment = $lockedReceipt->payments()->create([
                    'cash_session_id' => $lockedSession->id,
                    'cash_movement_id' => $movement->id,
                    'recorded_by' => $user->id,
                    'payment_type' => 'installment',
                    'payment_sequence' => ((int) $lockedReceipt->payments()->max('payment_sequence')) + 1,
                    'amount' => MoneyAmount::fromCents($amountCents),
                    'idempotency_key' => $idempotencyKey,
                    'paid_at' => now(),
                ]);
                $newPaidCents = $paidCents + $amountCents;
                $lockedReceipt->update(['cancelled_total' => MoneyAmount::fromCents($newPaidCents)]);

                $this->audit->record('recibo_abono_registrado', $payment, metadata: [
                    'cash_receipt_id' => $lockedReceipt->id,
                    'cash_session_id' => $lockedSession->id,
                    'cash_movement_id' => $movement->id,
                    'amount' => $payment->amount,
                    'paid_total' => MoneyAmount::fromCents($newPaidCents),
                    'remaining_total' => MoneyAmount::fromCents($subtotalCents - $newPaidCents),
                ]);

                return $payment->load(['cashSession', 'cashMovement', 'recordedBy']);
            }, 5);
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if (! in_array($sqlState, ['23000', '23505'], true)) {
                throw $exception;
            }

            $existing = CashReceiptPayment::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing && $this->matches($existing, $receipt, $paymentSession, $user, $amountCents)) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function recordManagementDirectPayment(
        CashReceipt $receipt,
        User $manager,
        string $amount,
        string $reference,
        string $idempotencyKey,
    ): CashReceiptPayment {
        $amountCents = MoneyAmount::toWholeBolivianoCents($amount);
        $reference = trim($reference);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'El importe pagado debe ser mayor que cero.']);
        }
        if ($reference === '') {
            throw ValidationException::withMessages(['external_reference' => 'Indica el comprobante o la referencia del pago de Gerencia.']);
        }
        if (! $manager->hasPermission('recibos.pago_directo')) {
            throw ValidationException::withMessages(['authorization' => 'Tu cuenta no está autorizada para registrar pagos directos de Gerencia.']);
        }

        try {
            return DB::transaction(function () use ($receipt, $manager, $amountCents, $reference, $idempotencyKey): CashReceiptPayment {
                $lockedReceipt = CashReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
                $existing = CashReceiptPayment::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    if (! $this->matchesManagementDirect($existing, $lockedReceipt, $manager, $amountCents, $reference)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para otro pago directo.']);
                    }

                    return $existing;
                }

                if ($lockedReceipt->operation_type !== 'purchase' || $lockedReceipt->currency_code !== 'BOB') {
                    throw ValidationException::withMessages(['cash_receipt' => 'Solo se admite el pago directo de compras de oro en bolivianos.']);
                }
                $subtotalCents = MoneyAmount::toCents($lockedReceipt->subtotal ?? $lockedReceipt->cancelled_total);
                $paidCents = 0;
                foreach ($lockedReceipt->payments()->lockForUpdate()->get(['amount']) as $savedPayment) {
                    $paidCents += MoneyAmount::toCents($savedPayment->amount);
                }
                $remainingCents = $subtotalCents - $paidCents;
                if ($remainingCents <= 0) {
                    throw ValidationException::withMessages(['cash_receipt' => 'Esta compra ya está pagada por completo.']);
                }
                if ($amountCents > $remainingCents) {
                    throw ValidationException::withMessages(['amount' => 'El pago directo supera el importe que falta pagar.']);
                }

                $payment = $lockedReceipt->payments()->create([
                    'cash_session_id' => null,
                    'cash_movement_id' => null,
                    'recorded_by' => $manager->id,
                    'payment_type' => 'management',
                    'payment_sequence' => ((int) $lockedReceipt->payments()->max('payment_sequence')) + 1,
                    'amount' => MoneyAmount::fromCents($amountCents),
                    'idempotency_key' => $idempotencyKey,
                    'paid_at' => now(),
                    'external_reference' => $reference,
                ]);
                $newPaidCents = $paidCents + $amountCents;
                $lockedReceipt->update(['cancelled_total' => MoneyAmount::fromCents($newPaidCents)]);

                $this->audit->record('recibo_pago_directo_gerencia_registrado', $payment, metadata: [
                    'cash_receipt_id' => $lockedReceipt->id,
                    'authorized_by' => $manager->id,
                    'amount' => $payment->amount,
                    'external_reference' => $reference,
                    'paid_total' => MoneyAmount::fromCents($newPaidCents),
                    'remaining_total' => MoneyAmount::fromCents($subtotalCents - $newPaidCents),
                    'cash_movement_id' => null,
                ]);

                return $payment->load(['recordedBy']);
            }, 5);
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if (! in_array($sqlState, ['23000', '23505'], true)) {
                throw $exception;
            }

            $existing = CashReceiptPayment::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing && $this->matchesManagementDirect($existing, $receipt, $manager, $amountCents, $reference)) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function assertCanPay(CashReceipt $receipt, CashSession $session, User $user): void
    {
        if ($receipt->operation_type !== 'purchase' || $receipt->currency_code !== 'BOB') {
            throw ValidationException::withMessages(['cash_receipt' => 'Solo se admiten abonos a compras de oro en bolivianos.']);
        }

        if ($session->status !== 'open' || (int) $session->user_id !== (int) $user->id || ! $user->is_active) {
            throw ValidationException::withMessages(['cash_session' => 'El abono debe registrarse en tu jornada abierta.']);
        }

        $originBranchId = $receipt->cashSession->cashDrawer->branch_id;
        if ((int) $originBranchId !== (int) $session->cashDrawer->branch_id) {
            throw ValidationException::withMessages(['cash_session' => 'El abono debe salir de una caja de la misma sucursal de la compra.']);
        }

        if (! $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists()) {
            throw ValidationException::withMessages(['cash_session' => 'La caja no está asignada a esta cuenta.']);
        }
    }

    private function matches(
        CashReceiptPayment $payment,
        CashReceipt $receipt,
        CashSession $session,
        User $user,
        int $amountCents,
    ): bool {
        return (int) $payment->cash_receipt_id === (int) $receipt->id
            && (int) $payment->cash_session_id === (int) $session->id
            && (int) $payment->recorded_by === (int) $user->id
            && $payment->payment_type === 'installment'
            && MoneyAmount::toCents($payment->amount) === $amountCents;
    }

    private function matchesManagementDirect(
        CashReceiptPayment $payment,
        CashReceipt $receipt,
        User $manager,
        int $amountCents,
        string $reference,
    ): bool {
        return (int) $payment->cash_receipt_id === (int) $receipt->id
            && $payment->cash_session_id === null
            && $payment->cash_movement_id === null
            && (int) $payment->recorded_by === (int) $manager->id
            && $payment->payment_type === 'management'
            && MoneyAmount::toCents($payment->amount) === $amountCents
            && $payment->external_reference === $reference;
    }
}
