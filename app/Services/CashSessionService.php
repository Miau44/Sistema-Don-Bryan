<?php

namespace App\Services;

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

    public function open(User $user, int $cashDrawerId, string $idempotencyKey, string $declaredAmount, ?string $observations = null): CashSession
    {
        $declaredCents = MoneyAmount::toWholeBolivianoCents($declaredAmount);

        return DB::transaction(function () use ($user, $cashDrawerId, $idempotencyKey, $declaredCents, $observations): CashSession {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $drawer = CashDrawer::query()->whereKey($cashDrawerId)->lockForUpdate()->firstOrFail();

            $sameRequest = CashSession::query()->where('opening_idempotency_key', $idempotencyKey)->first();
            if ($sameRequest) {
                if ((int) $sameRequest->cash_drawer_id !== (int) $drawer->id || (int) $sameRequest->user_id !== (int) $lockedUser->id) {
                    throw ValidationException::withMessages(['opening_idempotency_key' => 'La clave ya se usó para otra apertura.']);
                }

                $savedBalance = $sameRequest->balances()->where('currency_code', 'BOB')->first();
                if (! $savedBalance || MoneyAmount::toCents($savedBalance->opening_amount) !== $declaredCents || $savedBalance->opening_observations !== $observations) {
                    throw ValidationException::withMessages(['opening_idempotency_key' => 'La clave ya se usó con otros datos de apertura.']);
                }

                return $sameRequest;
            }

            if (! $lockedUser->is_active || ! $lockedUser->roleDefinition?->is_active) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'La cuenta está inactiva.']);
            }

            $existingOpenSession = CashSession::query()
                ->where('user_id', $lockedUser->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();
            if ($existingOpenSession) {
                throw ValidationException::withMessages(['cash_session' => 'Cierra tu jornada abierta antes de iniciar otra.']);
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

            $openedAt = now('America/La_Paz');
            $workDate = $openedAt->toDateString();
            $previous = CashSession::query()
                ->where('cash_drawer_id', $drawer->id)
                ->where('status', 'closed')
                ->whereDate('work_date', '<=', $workDate)
                ->with('counts')
                ->orderByDesc('work_date')
                ->orderByDesc('closed_at')
                ->orderByDesc('id')
                ->first();
            $sameDayReopen = $previous?->work_date?->toDateString() === $workDate;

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
                'opened_at' => $openedAt,
            ]);

            $bob = $drawer->currencies()->where('currencies.code', 'BOB')->where('currencies.is_active', true)->exists();
            if (! $bob) {
                throw ValidationException::withMessages(['cash_drawer_id' => 'La caja no tiene bolivianos activos.']);
            }

            $previousCount = $previous?->counts->firstWhere('currency_code', 'BOB');
            $rectification = $previousCount
                ? $previous?->countRectifications()->where('cash_session_count_id', $previousCount->id)->orderByDesc('id')->first()
                : null;
            $inheritedAmount = $rectification?->corrected_counted_amount ?? $previousCount?->counted_amount;
            $differenceCents = $inheritedAmount === null ? 0 : $declaredCents - MoneyAmount::toCents($inheritedAmount);
            if (($differenceCents !== 0 || ($previous && $inheritedAmount === null)) && blank($observations)) {
                $message = $sameDayReopen
                    ? 'Explica qué ocurrió con el efectivo del cierre anterior para dejarlo registrado.'
                    : 'Explica la diferencia con el cierre anterior para dejarla registrada.';
                throw ValidationException::withMessages(['opening_observations' => $message]);
            }

            CashSessionBalance::query()->create([
                'cash_session_id' => $session->id,
                'currency_code' => 'BOB',
                'opening_amount' => MoneyAmount::fromCents($declaredCents),
                'opening_source' => $sameDayReopen
                    ? 'same_day_reopen'
                    : ($rectification
                        ? 'previous_close_rectified'
                        : ($previousCount ? 'previous_close_declared' : ($previous ? 'previous_close_missing_count' : 'worker_declared'))),
                'previous_session_id' => $previous?->id,
                'inherited_amount' => $inheritedAmount,
                'opening_difference' => MoneyAmount::fromCents($differenceCents),
                'opening_observations' => $observations,
            ]);

            $this->audit->record('jornada_abierta', $session, metadata: [
                'cash_drawer_id' => $drawer->id,
                'work_date' => $workDate,
                'opening_sources' => $session->balances()->pluck('opening_source', 'currency_code')->all(),
                'declared_amount' => MoneyAmount::fromCents($declaredCents),
                'inherited_amount' => $inheritedAmount,
                'opening_difference' => MoneyAmount::fromCents($differenceCents),
                'opening_observations' => $observations,
                'previous_session_id' => $previous?->id,
                'previous_count_available' => $inheritedAmount !== null,
                'previous_count_rectified' => $rectification !== null,
                'same_day_reopen' => $sameDayReopen,
            ]);

            return $session;
        }, 5);
    }
}
