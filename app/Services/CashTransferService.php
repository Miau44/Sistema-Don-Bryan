<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CashTransferRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashTransferService
{
    public function __construct(private readonly CashMovementService $movements, private readonly AuditLogger $audit) {}

    /** @return array<int, array{movement: CashMovement, origin: string, destination: string}> */
    public function unmatchedManualMovements(): array
    {
        $waiting = ['send' => [], 'receive' => []];

        CashMovement::query()
            ->where('source_type', 'manual')
            ->where('currency_code', 'BOB')
            ->whereIn('movement_reason', ['branch_send', 'branch_receive'])
            ->with(['cashSession'])
            ->orderBy('id')
            ->chunkById(500, function ($movements) use (&$waiting): void {
                foreach ($movements as $movement) {
                    $direction = $movement->movement_reason === 'branch_send' ? 'send' : 'receive';
                    $branch = $movement->cashSession->branch_name_snapshot;
                    $origin = $direction === 'send' ? $branch : $movement->received_branch_name;
                    $destination = $direction === 'send' ? $movement->sent_branch_name : $branch;
                    if (blank($origin) || blank($destination)) {
                        continue;
                    }

                    $key = implode('|', [
                        $this->normalizeManualBranchName($origin),
                        $this->normalizeManualBranchName($destination),
                        (string) MoneyAmount::toCents($movement->amount),
                    ]);
                    $opposite = $direction === 'send' ? 'receive' : 'send';
                    if (! empty($waiting[$opposite][$key])) {
                        array_shift($waiting[$opposite][$key]);
                        if ($waiting[$opposite][$key] === []) {
                            unset($waiting[$opposite][$key]);
                        }

                        continue;
                    }

                    $waiting[$direction][$key][] = [
                        'movement' => $movement,
                        'origin' => $origin,
                        'destination' => $destination,
                    ];
                }
            });

        $warnings = array_merge(...array_values(array_map(
            static fn (array $group): array => array_merge(...array_values($group ?: [[]])),
            $waiting,
        )));

        return array_values(array_filter($warnings, static fn (array $warning): bool => isset($warning['movement'])));
    }

    public function declareFromTypedBranchName(
        CashSession $session,
        User $user,
        string $direction,
        string $counterpartyBranchName,
        string $amount,
        ?string $reference,
        string $idempotencyKey,
        string $concept,
        ?string $observations = null,
    ): CashTransferRequest {
        $label = trim($counterpartyBranchName);
        if ($label === '') {
            throw ValidationException::withMessages(['counterparty_branch_name' => 'Escribe el nombre de la sucursal.']);
        }

        $ownBranchId = (int) $session->cashDrawer()->value('branch_id');
        $normalizedLabel = $this->normalizeBranchLabel($label);
        $matches = Branch::query()->where('is_active', true)->get()->filter(fn (Branch $branch): bool => in_array($normalizedLabel, [
            $this->normalizeBranchLabel($branch->name),
            $this->normalizeBranchLabel($branch->code),
        ], true));

        if ($matches->count() === 1 && (int) $matches->first()->id === $ownBranchId) {
            throw ValidationException::withMessages(['counterparty_branch_name' => 'La sucursal contraparte debe ser distinta a la sucursal de esta caja.']);
        }

        $counterpartyBranchId = $matches->count() === 1 ? (int) $matches->first()->id : null;

        return $this->declare(
            $session,
            $user,
            $direction,
            $counterpartyBranchId,
            $amount,
            $reference,
            $idempotencyKey,
            $label,
            $concept,
            $observations,
        );
    }

    public function declare(
        CashSession $session,
        User $user,
        string $direction,
        ?int $counterpartyBranchId,
        string $amount,
        ?string $reference,
        string $idempotencyKey,
        ?string $counterpartyBranchName = null,
        ?string $concept = null,
        ?string $observations = null,
    ): CashTransferRequest {
        $amountCents = MoneyAmount::toWholeBolivianoCents($amount);
        if ($amountCents <= 0 || ! in_array($direction, ['send', 'receive'], true)) {
            throw ValidationException::withMessages(['amount' => 'Ingresa una direcciÃ³n e importe vÃ¡lidos.']);
        }

        $branch = $counterpartyBranchId === null ? null : Branch::query()->whereKey($counterpartyBranchId)->where('is_active', true)->first();
        $counterpartyBranchName = trim((string) ($counterpartyBranchName ?? $branch?->name));
        $reference = trim((string) $reference);
        $concept = trim((string) $concept);
        $observations = blank($observations) ? null : trim($observations);

        if ($counterpartyBranchName === '') {
            throw ValidationException::withMessages(['counterparty_branch_name' => 'Escribe el nombre de la sucursal.']);
        }

        return DB::transaction(function () use ($session, $user, $direction, $counterpartyBranchId, $counterpartyBranchName, $amountCents, $reference, $concept, $observations, $idempotencyKey): CashTransferRequest {
            $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($lockedSession->status !== 'open' || (int) $lockedSession->user_id !== (int) $user->id) {
                throw ValidationException::withMessages(['cash_session' => 'Solo puedes declarar traslados en tu jornada abierta.']);
            }

            $ownBranchId = (int) $lockedSession->cashDrawer()->value('branch_id');
            if ($counterpartyBranchId !== null
                && ($ownBranchId === $counterpartyBranchId || ! Branch::query()->whereKey($counterpartyBranchId)->where('is_active', true)->exists())) {
                throw ValidationException::withMessages(['counterparty_branch_name' => 'La sucursal identificada no es válida para esta declaración.']);
            }

            $existing = CashTransferRequest::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                $sameRequest = (int) $existing->cash_session_id === (int) $lockedSession->id
                    && (int) $existing->created_by === (int) $user->id
                    && $existing->direction === $direction
                    && MoneyAmount::toCents($existing->amount) === $amountCents
                    && $existing->counterparty_branch_name === $counterpartyBranchName
                    && $existing->reference === $reference
                    && $existing->concept === ($concept !== '' ? $concept : null)
                    && $existing->observations === $observations;
                if (! $sameRequest) {
                    throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para otra declaración de traslado.']);
                }

                return $existing;
            }

            $request = CashTransferRequest::query()->create([
                'uuid' => (string) Str::uuid(),
                'cash_session_id' => $lockedSession->id,
                'counterparty_branch_id' => $counterpartyBranchId,
                'counterparty_branch_name' => $counterpartyBranchName,
                'direction' => $direction,
                'amount' => MoneyAmount::fromCents($amountCents),
                'concept' => $concept !== '' ? $concept : null,
                'observations' => $observations,
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'status' => $counterpartyBranchId === null ? 'pending_identification' : 'pending',
                'created_by' => $user->id,
            ]);
            $this->audit->record('traslado_sucursal_declarado', $request, metadata: [
                'direction' => $direction,
                'amount' => $request->amount,
                'reference' => $request->reference,
                'concept' => $request->concept,
                'observations' => $request->observations,
                'counterparty_branch_name' => $request->counterparty_branch_name,
                'counterparty_branch_id' => $request->counterparty_branch_id,
                'status' => $request->status,
            ]);

            return $counterpartyBranchId === null ? $request : $this->matchPending($request);
        }, 5);
    }

    public function identifyCounterpartyBranch(CashTransferRequest $transfer, Branch $branch, User $admin): CashTransferRequest
    {
        if (! $admin->hasPermission('traslados.administrar')) {
            throw ValidationException::withMessages(['transfer' => 'Se requiere autorizaciÃ³n de gerencia.']);
        }

        return DB::transaction(function () use ($transfer, $branch): CashTransferRequest {
            $request = CashTransferRequest::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending_identification' || $request->counterparty_branch_id !== null) {
                throw ValidationException::withMessages(['transfer' => 'Esta declaraciÃ³n ya fue identificada o resuelta.']);
            }

            $lockedBranch = Branch::query()->whereKey($branch->id)->where('is_active', true)->firstOrFail();
            $ownBranchId = (int) $request->cashSession->cashDrawer()->value('branch_id');
            if ($ownBranchId === (int) $lockedBranch->id) {
                throw ValidationException::withMessages(['counterparty_branch_id' => 'La sucursal contraparte debe ser distinta a la sucursal de origen.']);
            }

            $request->update(['counterparty_branch_id' => $lockedBranch->id, 'status' => 'pending']);
            $this->audit->record('traslado_sucursal_identificado', $request, metadata: [
                'typed_name' => $request->counterparty_branch_name,
                'counterparty_branch_id' => $lockedBranch->id,
                'counterparty_branch_code' => $lockedBranch->code,
                'counterparty_branch_name' => $lockedBranch->name,
            ]);

            return $this->matchPending($request->refresh());
        }, 5);
    }

    public function approve(CashTransferRequest $transfer, User $admin): CashTransferRequest
    {
        if (! $admin->hasPermission('traslados.administrar')) {
            throw ValidationException::withMessages(['transfer' => 'Se requiere autorizaciÃ³n de gerencia.']);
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
                throw ValidationException::withMessages(['transfer' => 'La conciliaciÃ³n de ambas declaraciones no es vÃ¡lida.']);
            }

            $send = $first->direction === 'send' ? $first : $second;
            $receive = $first->direction === 'receive' ? $first : $second;
            if (MoneyAmount::toCents($send->amount) !== MoneyAmount::toCents($receive->amount)) {
                throw ValidationException::withMessages(['transfer' => 'Los importes de las sucursales no coinciden.']);
            }

            if ($this->hasManualMovementFor($send) || $this->hasManualMovementFor($receive)) {
                $now = now();
                foreach ([$first, $second] as $request) {
                    $request->update(['status' => 'manual_recorded', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
                }
                $this->audit->record('traslado_reemplazado_por_movimiento_manual', $first, metadata: [
                    'paired_request_id' => $second->id,
                    'amount' => $send->amount,
                    'manual_movement_detected' => true,
                    'cash_movement_created' => false,
                ]);

                return $first->refresh();
            }

            $originSession = CashSession::query()->whereKey($send->cash_session_id)->lockForUpdate()->firstOrFail();
            $destinationSession = CashSession::query()->whereKey($receive->cash_session_id)->lockForUpdate()->firstOrFail();
            if ($originSession->status !== 'open' || $destinationSession->status !== 'open') {
                throw ValidationException::withMessages(['transfer' => 'Ambas jornadas deben seguir abiertas para confirmar el traslado. No se alterÃ³ ningÃºn saldo.']);
            }

            $originBranchId = (int) $originSession->cashDrawer()->value('branch_id');
            $destinationBranchId = (int) $destinationSession->cashDrawer()->value('branch_id');
            if ((int) $send->counterparty_branch_id !== $destinationBranchId || (int) $receive->counterparty_branch_id !== $originBranchId) {
                throw ValidationException::withMessages(['transfer' => 'Las sucursales identificadas no coinciden con las dos jornadas. No se alterÃ³ ningÃºn saldo.']);
            }

            $sendConcept = trim(($send->concept ?: 'Traslado').' · Enviado a '.$send->counterparty_branch_name);
            $receiveConcept = trim(($receive->concept ?: 'Traslado').' · Recibido de '.$receive->counterparty_branch_name);
            $this->movements->record($originSession, $admin, 'expense', $send->amount, 'BOB', $sendConcept, $send->reference !== '' ? $send->reference : null, (string) Str::uuid(), 'internal_transfer', (string) $send->id, $send->observations);
            $this->movements->record($destinationSession, $admin, 'income', $receive->amount, 'BOB', $receiveConcept, $receive->reference !== '' ? $receive->reference : null, (string) Str::uuid(), 'internal_transfer', (string) $receive->id, $receive->observations);

            $now = now();
            $first->update(['status' => 'confirmed', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $second->update(['status' => 'confirmed', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $this->audit->record('traslado_sucursal_confirmado', $first, metadata: [
                'paired_request_id' => $second->id,
                'amount' => $send->amount,
                'reference' => $send->reference,
                'concept' => $send->concept,
                'observations' => $send->observations,
                'origin_branch' => $originSession->branch_name_snapshot,
                'destination_branch' => $send->counterparty_branch_name,
            ]);

            return $first->refresh();
        }, 5);
    }

    public function reject(CashTransferRequest $transfer, User $admin): void
    {
        if (! $admin->hasPermission('traslados.administrar')) {
            throw ValidationException::withMessages(['transfer' => 'Se requiere autorizaciÃ³n de gerencia.']);
        }

        DB::transaction(function () use ($transfer, $admin): void {
            $request = CashTransferRequest::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if (! in_array($request->status, ['pending', 'pending_identification', 'matched'], true)) {
                throw ValidationException::withMessages(['transfer' => 'Este traslado ya fue resuelto.']);
            }

            $peer = $request->paired_request_id ? CashTransferRequest::query()->whereKey($request->paired_request_id)->lockForUpdate()->first() : null;
            $now = now();
            $request->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $peer?->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $this->audit->record('traslado_sucursal_rechazado', $request);
        });
    }

    private function matchPending(CashTransferRequest $request): CashTransferRequest
    {
        if ($request->status !== 'pending' || $request->counterparty_branch_id === null) {
            return $request->refresh();
        }

        $ownBranchId = (int) $request->cashSession->cashDrawer()->value('branch_id');
        $candidateQuery = CashTransferRequest::query()
            ->where('status', 'pending')
            ->whereKeyNot($request->id)
            ->where('direction', $request->direction === 'send' ? 'receive' : 'send')
            ->where('reference', $request->reference)
            ->where('amount', $request->amount)
            ->where('counterparty_branch_id', $ownBranchId)
            ->with('cashSession.cashDrawer')
            ->lockForUpdate()
            ->orderBy('id');

        if ($request->reference === '') {
            $candidateQuery->where('concept', $request->concept);
        }

        $candidates = $candidateQuery->get()
            ->filter(fn (CashTransferRequest $candidate): bool => (int) $candidate->cashSession->cashDrawer->branch_id === (int) $request->counterparty_branch_id)
            ->values();

        if ($candidates->count() !== 1) {
            return $request->refresh();
        }

        $candidate = $candidates->first();
        $request->update(['status' => 'matched', 'paired_request_id' => $candidate->id]);
        $candidate->update(['status' => 'matched', 'paired_request_id' => $request->id]);
        $this->audit->record('traslado_sucursal_conciliado', $request, metadata: [
            'paired_request_id' => $candidate->id,
            'amount' => $request->amount,
            'reference' => $request->reference,
        ]);

        return $request->refresh();
    }

    private function hasManualMovementFor(CashTransferRequest $request): bool
    {
        $request->loadMissing('counterpartyBranch');
        $names = array_values(array_unique(array_filter([
            trim((string) $request->counterparty_branch_name),
            trim((string) $request->counterpartyBranch?->name),
            trim((string) $request->counterpartyBranch?->code),
        ])));
        $reason = $request->direction === 'send' ? 'branch_send' : 'branch_receive';
        $field = $request->direction === 'send' ? 'sent_branch_name' : 'received_branch_name';
        $direction = $request->direction === 'send' ? 'expense' : 'income';

        return CashMovement::query()
            ->where('cash_session_id', $request->cash_session_id)
            ->where('source_type', 'manual')
            ->where('movement_reason', $reason)
            ->where('direction', $direction)
            ->where('amount', $request->amount)
            ->whereIn($field, $names)
            ->exists();
    }

    private function normalizeManualBranchName(string $name): string
    {
        $ascii = strtolower(Str::ascii(trim($name)));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }

    private function normalizeBranchLabel(string $label): string
    {
        $ascii = Str::lower(Str::ascii(trim($label)));

        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }
}
