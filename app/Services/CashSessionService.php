<?php

namespace App\Services;

use App\Models\CashDemoOpeningBalance;
use App\Models\CashDrawer;
use App\Models\CashDrawerAssignment;
use App\Models\CashSession;
use App\Models\CashSessionBalance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashSessionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function open(User $user, int $cashDrawerId, string $idempotencyKey): CashSession
    {
        return DB::transaction(function () use ($user, $cashDrawerId, $idempotencyKey): CashSession {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $drawer = CashDrawer::query()->whereKey($cashDrawerId)->lockForUpdate()->firstOrFail();

            $sameRequest = CashSession::query()->where('opening_idempotency_key', $idempotencyKey)->first();
            if ($sameRequest) {
                if ((int) $sameRequest->cash_drawer_id !== (int) $drawer->id || (int) $sameRequest->user_id !== (int) $lockedUser->id) {
                    throw ValidationException::withMessages(['opening_idempotency_key' => 'La clave ya se usó para otra apertura.']);
                }

                return $sameRequest;
            }

            if (! $lockedUser->is_active || ! $lockedUser->roleDefinition?->is_active) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'La cuenta está inactiva.']);
            }

            $branch = $drawer->branch()->lockForUpdate()->firstOrFail();
            if (! $drawer->is_active || ! $branch->is_active) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'La caja o sucursal está inactiva.']);
            }

            $assignment = CashDrawerAssignment::query()
                ->where('cash_drawer_id', $drawer->id)
                ->where('user_id', $lockedUser->id)
                ->where('starts_at', '<=', now())
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->exists();
            if (! $assignment) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'No tienes una asignación vigente para esta caja.']);
            }

            $openSession = CashSession::query()
                ->where('cash_drawer_id', $drawer->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();
            if ($openSession) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'La caja ya tiene una jornada abierta.']);
            }

            $workDate = now()->toDateString();
            $todaySession = CashSession::query()
                ->where('cash_drawer_id', $drawer->id)
                ->where('work_date', $workDate)
                ->lockForUpdate()
                ->first();
            if ($todaySession) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'Esta caja ya tiene una jornada registrada para hoy.']);
            }

            $previous = CashSession::query()
                ->where('cash_drawer_id', $drawer->id)
                ->where('status', 'closed')
                ->whereDate('work_date', '<', $workDate)
                ->with('counts')
                ->orderByDesc('work_date')
                ->first();

            $session = CashSession::query()->create([
                'uuid' => (string) Str::uuid(),
                'cash_drawer_id' => $drawer->id,
                'branch_code_snapshot' => $branch->code,
                'branch_name_snapshot' => $branch->name,
                'cash_drawer_code_snapshot' => $drawer->code,
                'cash_drawer_name_snapshot' => $drawer->name,
                'user_id' => $lockedUser->id,
                'work_date' => $workDate,
                'status' => 'open',
                'opening_idempotency_key' => $idempotencyKey,
                'opened_at' => now(),
            ]);

            $currencies = $drawer->currencies()->where('currencies.is_active', true)->orderBy('currencies.code')->get();
            if ($currencies->isEmpty()) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'La caja no tiene monedas activas.']);
            }

            foreach ($currencies as $currency) {
                $previousCount = $previous?->counts->firstWhere('currency_code', $currency->code);
                $demoBalance = null;
                if (! $previousCount) {
                    $demoBalance = CashDemoOpeningBalance::query()
                        ->where('cash_drawer_id', $drawer->id)
                        ->where('currency_code', $currency->code)
                        ->first();
                }

                CashSessionBalance::query()->create([
                    'cash_session_id' => $session->id,
                    'currency_code' => $currency->code,
                    'opening_amount' => $previousCount?->counted_amount ?? $demoBalance?->amount ?? '0.00',
                    'opening_source' => $previousCount ? 'previous_close' : 'saldo_inicial_demo',
                    'previous_session_id' => $previousCount ? $previous->id : null,
                ]);
            }

            $this->audit->record('jornada_abierta', $session, metadata: [
                'cash_drawer_id' => $drawer->id,
                'work_date' => $workDate,
                'opening_sources' => $session->balances()->pluck('opening_source', 'currency_code')->all(),
            ]);

            return $session;
        }, 5);
    }
}
