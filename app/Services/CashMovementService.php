<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashMovementService
{
    public function __construct(
        private readonly CashBalanceService $balances,
        private readonly AuditLogger $audit,
    ) {}

    public function record(
        CashSession $session,
        User $user,
        string $direction,
        string $amount,
        string $currencyCode,
        string $concept,
        ?string $reference,
        string $idempotencyKey,
        string $sourceType = 'manual',
        ?string $sourceId = null,
        ?string $observations = null,
        ?string $receivedBranchName = null,
        ?string $sentBranchName = null,
        ?string $incomeSource = null,
        ?string $externalIncomeName = null,
        ?string $movementReason = null,
        ?int $counterpartyUserId = null,
        ?string $counterpartyName = null,
        ?int $counterpartyBranchId = null,
    ): CashMovement {
        $amountCents = in_array($sourceType, ['receipt', 'receipt_payment'], true)
            ? MoneyAmount::toCents($amount)
            : MoneyAmount::toWholeBolivianoCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'El importe debe ser mayor que cero.']);
        }

        if (! in_array($direction, ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['direction' => 'El tipo de movimiento no es válido.']);
        }

        if ($currencyCode !== 'BOB') {
            throw ValidationException::withMessages(['currency_code' => 'Los movimientos nuevos de caja deben ser en bolivianos.']);
        }

        try {
            return DB::transaction(function () use ($session, $user, $direction, $amountCents, $currencyCode, $concept, $reference, $idempotencyKey, $sourceType, $sourceId, $observations, $receivedBranchName, $sentBranchName, $incomeSource, $externalIncomeName, $movementReason, $counterpartyUserId, $counterpartyName, $counterpartyBranchId): CashMovement {
                $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
                $existing = CashMovement::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    if (! $this->matches($existing, $lockedSession, $direction, $amountCents, $currencyCode, $concept, $reference, $user, $sourceType, $sourceId, $observations, $receivedBranchName, $sentBranchName, $incomeSource, $externalIncomeName, $movementReason, $counterpartyUserId, $counterpartyName, $counterpartyBranchId)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para otro movimiento.']);
                    }

                    return $existing;
                }

                $this->assertOpenSessionBelongsToUser($lockedSession, $user, $sourceType);
                $currencyEnabled = $lockedSession->cashDrawer->currencies()
                    ->where('currencies.code', $currencyCode)
                    ->where('currencies.is_active', true)
                    ->exists();
                if (! $currencyEnabled) {
                    throw ValidationException::withMessages(['currency_code' => 'La moneda no está habilitada para esta caja.']);
                }

                $isBranchMovement = in_array($movementReason, ['branch_receive', 'branch_send'], true);
                if ($isBranchMovement !== ($counterpartyBranchId !== null)) {
                    throw ValidationException::withMessages(['counterparty_branch_id' => 'Selecciona una sucursal válida para el movimiento entre sucursales.']);
                }
                if ($counterpartyBranchId !== null) {
                    $counterpartyBranch = Branch::query()->whereKey($counterpartyBranchId)->lockForUpdate()->first();
                    if (! $counterpartyBranch?->is_active || (int) $counterpartyBranch->id === (int) $lockedSession->cashDrawer->branch_id) {
                        throw ValidationException::withMessages(['counterparty_branch_id' => 'Selecciona una sucursal activa distinta de la sucursal actual.']);
                    }
                    $receivedBranchName = $movementReason === 'branch_receive' ? $counterpartyBranch->name : null;
                    $sentBranchName = $movementReason === 'branch_send' ? $counterpartyBranch->name : null;
                }

                $current = $this->balances->theoreticalCents($lockedSession, $currencyCode);
                if ($direction === 'expense' && $amountCents > $current) {
                    $message = in_array($sourceType, ['receipt', 'receipt_payment'], true)
                        ? 'El efectivo registrado no alcanza para este pago. Registra y confirma primero la reposición mediante el flujo de traslados autorizado.'
                        : 'El egreso supera el efectivo disponible en esta moneda.';
                    throw ValidationException::withMessages(['amount' => $message]);
                }
                $next = $current + ($direction === 'income' ? $amountCents : -$amountCents);
                if (abs($next) > MoneyAmount::MAX_CENTS) {
                    throw ValidationException::withMessages(['amount' => 'El movimiento supera el saldo máximo permitido.']);
                }

                $movement = $lockedSession->movements()->create([
                    'currency_code' => $currencyCode,
                    'direction' => $direction,
                    'amount' => MoneyAmount::fromCents($amountCents),
                    'concept' => $concept,
                    'observations' => $observations,
                    'reference' => $reference,
                    'received_branch_name' => $receivedBranchName,
                    'sent_branch_name' => $sentBranchName,
                    'income_source' => $incomeSource,
                    'external_income_name' => $externalIncomeName,
                    'movement_reason' => $movementReason,
                    'counterparty_user_id' => $counterpartyUserId,
                    'counterparty_name' => $counterpartyName,
                    'counterparty_branch_id' => $counterpartyBranchId,
                    'idempotency_key' => $idempotencyKey,
                    'occurred_at' => now(),
                    'created_by' => $user->id,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                ]);

                $this->audit->record('movimiento_caja_registrado', $movement, metadata: [
                    'cash_session_id' => $lockedSession->id,
                    'direction' => $direction,
                    'amount' => $movement->amount,
                    'currency_code' => $currencyCode,
                    'concept' => $movement->concept,
                    'observations' => $movement->observations,
                    'reference' => $movement->reference,
                    'received_branch_name' => $movement->received_branch_name,
                    'sent_branch_name' => $movement->sent_branch_name,
                    'income_source' => $movement->income_source,
                    'external_income_name' => $movement->external_income_name,
                    'movement_reason' => $movement->movement_reason,
                    'counterparty_user_id' => $movement->counterparty_user_id,
                    'counterparty_name' => $movement->counterparty_name,
                    'counterparty_branch_id' => $movement->counterparty_branch_id,
                    'received_by_user_id' => $user->id,
                    'received_by_name' => $user->name,
                ]);

                return $movement;
            }, 5);
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if (! in_array($sqlState, ['23000', '23505'], true)) {
                throw $exception;
            }

            $existing = CashMovement::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing && $this->matches($existing, $session, $direction, $amountCents, $currencyCode, $concept, $reference, $user, $sourceType, $sourceId, $observations, $receivedBranchName, $sentBranchName, $incomeSource, $externalIncomeName, $movementReason, $counterpartyUserId, $counterpartyName, $counterpartyBranchId)) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function assertOpenSessionBelongsToUser(CashSession $session, User $user, string $sourceType): void
    {
        $authorizedTransfer = $sourceType === 'internal_transfer' && $user->hasPermission('traslados.administrar');
        if ($session->status !== 'open' || (! $authorizedTransfer && (int) $session->user_id !== (int) $user->id)) {
            throw ValidationException::withMessages(['cash_session' => 'La jornada está cerrada o no te pertenece.']);
        }
    }

    private function matches(
        CashMovement $movement,
        CashSession $session,
        string $direction,
        int $amountCents,
        string $currencyCode,
        string $concept,
        ?string $reference,
        User $user,
        string $sourceType,
        ?string $sourceId,
        ?string $observations,
        ?string $receivedBranchName,
        ?string $sentBranchName,
        ?string $incomeSource,
        ?string $externalIncomeName,
        ?string $movementReason,
        ?int $counterpartyUserId,
        ?string $counterpartyName,
        ?int $counterpartyBranchId,
    ): bool {
        return (int) $movement->cash_session_id === (int) $session->id
            && $movement->direction === $direction
            && MoneyAmount::toCents($movement->amount) === $amountCents
            && $movement->currency_code === $currencyCode
            && $movement->concept === $concept
            && $movement->reference === $reference
            && (int) $movement->created_by === (int) $user->id
            && $movement->source_type === $sourceType
            && $movement->source_id === $sourceId
            && $movement->observations === $observations
            && $movement->received_branch_name === $receivedBranchName
            && $movement->sent_branch_name === $sentBranchName
            && $movement->income_source === $incomeSource
            && $movement->external_income_name === $externalIncomeName
            && $movement->movement_reason === $movementReason
            && (int) ($movement->counterparty_user_id ?? 0) === (int) ($counterpartyUserId ?? 0)
            && $movement->counterparty_name === $counterpartyName
            && (int) ($movement->counterparty_branch_id ?? 0) === (int) ($counterpartyBranchId ?? 0);
    }
}
