<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CashTransferRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashTransferService
{
    public function __construct(private readonly CashMovementService $movements, private readonly AuditLogger $audit) {}

    public function declare(CashSession $session, User $user, string $direction, int $counterpartyBranchId, string $amount, string $reference, string $idempotencyKey): CashTransferRequest
    {
        $amountCents = MoneyAmount::toCents($amount);
        if ($amountCents <= 0 || ! in_array($direction, ['send', 'receive'], true)) {
            throw ValidationException::withMessages(['amount' => 'Ingresa una dirección e importe válidos.']);
        }

        return DB::transaction(function () use ($session, $user, $direction, $counterpartyBranchId, $amountCents, $reference, $idempotencyKey): CashTransferRequest {
            $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($lockedSession->status !== 'open' || (int) $lockedSession->user_id !== (int) $user->id) {
                throw ValidationException::withMessages(['cash_session' => 'Solo puedes declarar traslados en tu jornada abierta.']);
            }
            $ownBranchId = (int) $lockedSession->cashDrawer()->value('branch_id');
            if ($ownBranchId === $counterpartyBranchId || ! Branch::query()->whereKey($counterpartyBranchId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['counterparty_branch_id' => 'Selecciona una sucursal contraparte activa y distinta.']);
            }
            $existing = CashTransferRequest::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            $request = CashTransferRequest::query()->create([
                'uuid' => (string) Str::uuid(), 'cash_session_id' => $lockedSession->id,
                'counterparty_branch_id' => $counterpartyBranchId, 'direction' => $direction,
                'amount' => MoneyAmount::fromCents($amountCents), 'reference' => trim($reference),
                'idempotency_key' => $idempotencyKey, 'status' => 'pending', 'created_by' => $user->id,
            ]);
            $this->audit->record('traslado_sucursal_declarado', $request, metadata: ['direction' => $direction, 'amount' => $request->amount, 'reference' => $request->reference]);

            $candidate = CashTransferRequest::query()->where('status', 'pending')->where('id', '<>', $request->id)
                ->where('direction', $direction === 'send' ? 'receive' : 'send')->where('reference', trim($reference))
                ->where('amount', MoneyAmount::fromCents($amountCents))->where('counterparty_branch_id', $ownBranchId)
                ->with('cashSession.cashDrawer')->lockForUpdate()->orderBy('id')->get()
                ->first(fn (CashTransferRequest $item) => (int) $item->cashSession->cashDrawer->branch_id === $counterpartyBranchId);
            if ($candidate) {
                $request->update(['status' => 'matched', 'paired_request_id' => $candidate->id]);
                $candidate->update(['status' => 'matched', 'paired_request_id' => $request->id]);
                $this->audit->record('traslado_sucursal_conciliado', $request, metadata: ['paired_request_id' => $candidate->id]);
            }

            return $request->refresh();
        }, 5);
    }

    public function approve(CashTransferRequest $transfer, User $admin): CashTransferRequest
    {
        if (! $admin->hasPermission('traslados.administrar')) {
            throw ValidationException::withMessages(['transfer' => 'Se requiere autorización de gerencia.']);
        }

        return DB::transaction(function () use ($transfer, $admin): CashTransferRequest {
            $first = CashTransferRequest::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($first->status === 'confirmed') {
                return $first;
            }
            if ($first->status !== 'matched' || ! $first->paired_request_id) {
                throw ValidationException::withMessages(['transfer' => 'El traslado necesita declaraciones coincidentes de ambas sucursales. No se ha movido dinero.']);
            }
            $second = CashTransferRequest::query()->whereKey($first->paired_request_id)->lockForUpdate()->firstOrFail();
            if ($second->status !== 'matched' || (int) $second->paired_request_id !== (int) $first->id) {
                throw ValidationException::withMessages(['transfer' => 'La conciliación de ambas declaraciones no es válida.']);
            }
            $send = $first->direction === 'send' ? $first : $second;
            $receive = $first->direction === 'receive' ? $first : $second;
            if (MoneyAmount::toCents($send->amount) !== MoneyAmount::toCents($receive->amount)) {
                throw ValidationException::withMessages(['transfer' => 'Los importes de las sucursales no coinciden.']);
            }
            $originSession = CashSession::query()->whereKey($send->cash_session_id)->lockForUpdate()->firstOrFail();
            $destinationSession = CashSession::query()->whereKey($receive->cash_session_id)->lockForUpdate()->firstOrFail();
            if ($originSession->status !== 'open' || $destinationSession->status !== 'open') {
                throw ValidationException::withMessages(['transfer' => 'Ambas jornadas deben seguir abiertas para confirmar el traslado. No se alteró ningún saldo.']);
            }
            $this->movements->record($originSession, $admin, 'expense', $send->amount, 'BOB', 'Traslado a '.$receive->cashSession->branch_name_snapshot, $send->reference, (string) Str::uuid(), 'internal_transfer', (string) $send->id);
            $this->movements->record($destinationSession, $admin, 'income', $receive->amount, 'BOB', 'Traslado recibido de '.$send->cashSession->branch_name_snapshot, $receive->reference, (string) Str::uuid(), 'internal_transfer', (string) $receive->id);
            $now = now();
            $first->update(['status' => 'confirmed', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $second->update(['status' => 'confirmed', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $this->audit->record('traslado_sucursal_confirmado', $first, metadata: ['paired_request_id' => $second->id, 'amount' => $send->amount, 'reference' => $send->reference]);

            return $first->refresh();
        }, 5);
    }

    public function reject(CashTransferRequest $transfer, User $admin): void
    {
        if (! $admin->hasPermission('traslados.administrar')) {
            throw ValidationException::withMessages(['transfer' => 'Se requiere autorización de gerencia.']);
        }
        DB::transaction(function () use ($transfer, $admin): void {
            $request = CashTransferRequest::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if (! in_array($request->status, ['pending', 'matched'], true)) {
                throw ValidationException::withMessages(['transfer' => 'Este traslado ya fue resuelto.']);
            }
            $peer = $request->paired_request_id ? CashTransferRequest::query()->whereKey($request->paired_request_id)->lockForUpdate()->first() : null;
            $now = now();
            $request->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $peer?->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $this->audit->record('traslado_sucursal_rechazado', $request);
        });
    }
}
