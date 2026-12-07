<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\CashSessionCountRectification;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashSessionCountRectificationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function rectify(CashSession $session, User $user, string $correctedAmount, string $reason, string $idempotencyKey): CashSessionCountRectification
    {
        throw_unless($user->hasPermission('cajas.administrar'), AuthorizationException::class);
        $correctedCents = MoneyAmount::toWholeBolivianoCents($correctedAmount);

        return DB::transaction(function () use ($session, $user, $correctedCents, $reason, $idempotencyKey): CashSessionCountRectification {
            $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $existing = CashSessionCountRectification::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->cash_session_id !== (int) $lockedSession->id
                    || MoneyAmount::toCents($existing->corrected_counted_amount) !== $correctedCents
                    || $existing->reason !== $reason
                    || (int) $existing->rectified_by !== (int) $user->id) {
                    throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para una rectificación con otros datos.']);
                }

                return $existing;
            }

            if ($lockedSession->status !== 'closed') {
                throw ValidationException::withMessages(['cash_session' => 'Solo se puede rectificar el conteo de una jornada cerrada.']);
            }

            $count = $lockedSession->counts()->where('currency_code', 'BOB')->lockForUpdate()->first();
            if (! $count) {
                throw ValidationException::withMessages(['cash_session' => 'No existe un conteo de bolivianos que se pueda rectificar.']);
            }

            $latest = CashSessionCountRectification::query()
                ->where('cash_session_count_id', $count->id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            $previousCents = MoneyAmount::toCents($latest?->corrected_counted_amount ?? $count->counted_amount);
            if ($previousCents === $correctedCents) {
                throw ValidationException::withMessages(['corrected_amount' => 'El importe corregido debe ser diferente del conteo vigente.']);
            }

            $theoreticalCents = MoneyAmount::signedCents($count->theoretical_amount);
            $rectification = CashSessionCountRectification::query()->create([
                'cash_session_id' => $lockedSession->id,
                'cash_session_count_id' => $count->id,
                'previous_counted_amount' => MoneyAmount::fromCents($previousCents),
                'corrected_counted_amount' => MoneyAmount::fromCents($correctedCents),
                'previous_difference_amount' => MoneyAmount::fromCents($previousCents - $theoreticalCents),
                'corrected_difference_amount' => MoneyAmount::fromCents($correctedCents - $theoreticalCents),
                'reason' => $reason,
                'rectified_by' => $user->id,
                'rectified_at' => now(),
                'idempotency_key' => $idempotencyKey ?: (string) Str::uuid(),
            ]);

            $this->audit->record('arqueo_rectificado', $rectification, reason: $reason, metadata: [
                'cash_session_id' => $lockedSession->id,
                'cash_session_count_id' => $count->id,
                'previous_counted_amount' => MoneyAmount::fromCents($previousCents),
                'corrected_counted_amount' => MoneyAmount::fromCents($correctedCents),
                'previous_difference_amount' => MoneyAmount::fromCents($previousCents - $theoreticalCents),
                'corrected_difference_amount' => MoneyAmount::fromCents($correctedCents - $theoreticalCents),
                'rectified_by' => $user->id,
                'rectified_at' => $rectification->rectified_at->toISOString(),
            ]);

            return $rectification;
        }, 5);
    }
}
