<?php

namespace App\Services;

use App\Models\CashManagementFundingRequest;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashManagementFundingService
{
    public function __construct(
        private readonly CashMovementService $movements,
        private readonly AuditLogger $audit,
    ) {}

    public function request(CashSession $session, User $worker, string $amount, string $reason, string $idempotencyKey): CashManagementFundingRequest
    {
        $amountCents = MoneyAmount::toCents($amount);
        $reason = trim($reason);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount_requested' => 'El importe solicitado debe ser mayor que cero.']);
        }
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Explica brevemente para qué se necesita el dinero.']);
        }

        return DB::transaction(function () use ($session, $worker, $amountCents, $reason, $idempotencyKey): CashManagementFundingRequest {
            $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $existing = CashManagementFundingRequest::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->cash_session_id !== (int) $lockedSession->id
                    || (int) $existing->requested_by !== (int) $worker->id
                    || MoneyAmount::toCents($existing->amount_requested) !== $amountCents
                    || $existing->reason !== $reason) {
                    throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para otra solicitud de fondos.']);
                }

                return $existing;
            }
            if ($lockedSession->status !== 'open'
                || (int) $lockedSession->user_id !== (int) $worker->id
                || ! $worker->is_active
                || ! $worker->assignedCashDrawers()->whereKey($lockedSession->cash_drawer_id)->exists()) {
                throw ValidationException::withMessages(['cash_session' => 'Solo la responsable de una jornada abierta puede solicitar fondos para su caja.']);
            }

            $fundingRequest = CashManagementFundingRequest::query()->create([
                'cash_session_id' => $lockedSession->id,
                'requested_by' => $worker->id,
                'amount_requested' => MoneyAmount::fromCents($amountCents),
                'reason' => $reason,
                'status' => 'pending',
                'idempotency_key' => $idempotencyKey,
                'requested_at' => now(),
            ]);
            $this->audit->record('fondos_gerencia_solicitados', $fundingRequest, metadata: [
                'cash_session_id' => $lockedSession->id,
                'requested_by' => $worker->id,
                'amount_requested' => $fundingRequest->amount_requested,
                'reason' => $reason,
                'cash_movement_id' => null,
            ]);

            return $fundingRequest;
        }, 5);
    }

    public function decide(CashManagementFundingRequest $fundingRequest, User $manager, bool $authorize, ?string $note = null): CashManagementFundingRequest
    {
        if (! $manager->hasPermission('cajas.administrar')) {
            throw ValidationException::withMessages(['authorization' => 'Tu cuenta no está autorizada para decidir solicitudes de fondos.']);
        }

        return DB::transaction(function () use ($fundingRequest, $manager, $authorize, $note): CashManagementFundingRequest {
            $lockedRequest = CashManagementFundingRequest::query()->whereKey($fundingRequest->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status !== 'pending') {
                throw ValidationException::withMessages(['funding_request' => 'Esta solicitud ya tiene una decisión registrada.']);
            }
            $lockedRequest->update([
                'status' => $authorize ? 'authorized' : 'rejected',
                'authorized_by' => $manager->id,
                'decision_note' => trim((string) $note) ?: null,
                'authorized_at' => $authorize ? now() : null,
                'rejected_at' => $authorize ? null : now(),
            ]);
            $this->audit->record(
                $authorize ? 'fondos_gerencia_solicitud_autorizada' : 'fondos_gerencia_solicitud_rechazada',
                $lockedRequest,
                metadata: [
                    'authorized_by' => $manager->id,
                    'amount_requested' => $lockedRequest->amount_requested,
                    'decision_note' => $lockedRequest->decision_note,
                    'cash_movement_id' => null,
                ],
            );

            return $lockedRequest;
        }, 5);
    }

    public function receive(
        CashManagementFundingRequest $fundingRequest,
        CashSession $session,
        User $worker,
        string $amount,
        string $giverName,
        string $idempotencyKey,
    ): CashMovement {
        $amountCents = MoneyAmount::toCents($amount);
        $giverName = trim($giverName);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'El importe recibido debe ser mayor que cero.']);
        }
        if ($giverName === '') {
            throw ValidationException::withMessages(['external_income_name' => 'Indica quién entregó físicamente el dinero.']);
        }
        if (! config('cash.management_contributions_enabled')) {
            throw ValidationException::withMessages(['movement_type' => 'La empresa todavía no habilitó los aportes de Gerencia.']);
        }

        try {
            return DB::transaction(function () use ($fundingRequest, $session, $worker, $amountCents, $giverName, $idempotencyKey): CashMovement {
                $lockedRequest = CashManagementFundingRequest::query()->whereKey($fundingRequest->id)->lockForUpdate()->firstOrFail();
                $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
                $code = $lockedRequest->request_code;
                $concept = 'Aporte de Gerencia · '.$code;
                $existing = CashMovement::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    if ((int) $existing->cash_session_id !== (int) $lockedSession->id
                        || (int) $existing->created_by !== (int) $worker->id
                        || $existing->direction !== 'income'
                        || MoneyAmount::toCents($existing->amount) !== $amountCents
                        || $existing->currency_code !== 'BOB'
                        || $existing->concept !== $concept
                        || $existing->reference !== $code
                        || $existing->source_type !== 'management_funding_request'
                        || $existing->source_id !== (string) $lockedRequest->id
                        || $existing->income_source !== 'management'
                        || $existing->external_income_name !== $giverName) {
                        throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para otro ingreso de Gerencia.']);
                    }

                    return $existing;
                }
                if ((int) $lockedRequest->cash_session_id !== (int) $lockedSession->id
                    || (int) $lockedSession->user_id !== (int) $worker->id
                    || ! $worker->is_active
                    || $lockedSession->status !== 'open'
                    || ! $worker->assignedCashDrawers()->whereKey($lockedSession->cash_drawer_id)->exists()) {
                    throw ValidationException::withMessages(['cash_session' => 'El dinero debe recibirse en la caja abierta de la responsable asignada.']);
                }
                if (! in_array($lockedRequest->status, ['authorized', 'partially_received'], true)) {
                    throw ValidationException::withMessages(['funding_request_id' => 'Gerencia debe autorizar la solicitud antes de recibir el dinero.']);
                }
                $receivedCents = 0;
                foreach ($lockedRequest->cashMovements()->lockForUpdate()->get(['amount']) as $savedMovement) {
                    $receivedCents += MoneyAmount::toCents($savedMovement->amount);
                }
                $remainingCents = MoneyAmount::toCents($lockedRequest->amount_requested) - $receivedCents;
                if ($amountCents > $remainingCents) {
                    throw ValidationException::withMessages(['amount' => 'El importe recibido supera el dinero que Gerencia autorizó para esta solicitud.']);
                }

                $movement = $this->movements->record(
                    $lockedSession,
                    $worker,
                    'income',
                    MoneyAmount::fromCents($amountCents),
                    'BOB',
                    $concept,
                    $code,
                    $idempotencyKey,
                    'management_funding_request',
                    (string) $lockedRequest->id,
                    'Dinero recibido físicamente de Gerencia',
                    incomeSource: 'management',
                    externalIncomeName: $giverName,
                    movementReason: 'external_person',
                    counterpartyName: $giverName,
                );
                $newReceivedCents = $receivedCents + $amountCents;
                $lockedRequest->update([
                    'status' => $newReceivedCents === MoneyAmount::toCents($lockedRequest->amount_requested)
                        ? 'received'
                        : 'partially_received',
                ]);
                $this->audit->record('fondos_gerencia_recibidos', $lockedRequest, metadata: [
                    'cash_session_id' => $lockedSession->id,
                    'received_by' => $worker->id,
                    'delivered_by_name' => $giverName,
                    'amount_received' => MoneyAmount::fromCents($amountCents),
                    'amount_received_total' => MoneyAmount::fromCents($newReceivedCents),
                    'amount_remaining' => MoneyAmount::fromCents(MoneyAmount::toCents($lockedRequest->amount_requested) - $newReceivedCents),
                    'cash_movement_id' => $movement->id,
                ]);

                return $movement;
            }, 5);
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if (! in_array($sqlState, ['23000', '23505'], true)) {
                throw $exception;
            }
            $existing = CashMovement::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing
                && (int) $existing->cash_session_id === (int) $session->id
                && (int) $existing->created_by === (int) $worker->id
                && $existing->currency_code === 'BOB'
                && $existing->concept === 'Aporte de Gerencia · '.$fundingRequest->request_code
                && $existing->reference === $fundingRequest->request_code
                && $existing->source_type === 'management_funding_request'
                && $existing->source_id === (string) $fundingRequest->id
                && $existing->income_source === 'management'
                && $existing->external_income_name === $giverName
                && MoneyAmount::toCents($existing->amount) === $amountCents) {
                return $existing;
            }

            throw $exception;
        }
    }
}
