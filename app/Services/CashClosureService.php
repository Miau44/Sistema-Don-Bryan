<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\CashSessionCount;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class CashClosureService
{
    public function __construct(
        private readonly CashBalanceService $balances,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, string> $countedAmounts */
    public function close(
        CashSession $session,
        User $user,
        array $countedAmounts,
        ?string $observations,
        string $idempotencyKey,
        ?UploadedFile $photo,
    ): CashSession {
        $photoPath = null;

        try {
            return DB::transaction(function () use ($session, $user, $countedAmounts, $observations, $idempotencyKey, $photo, &$photoPath): CashSession {
                $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

                if ($lockedSession->status === 'closed') {
                    if ($lockedSession->closing_idempotency_key === $idempotencyKey) {
                        $savedCounts = $lockedSession->counts()->pluck('counted_amount', 'currency_code')->all();
                        ksort($savedCounts);
                        ksort($countedAmounts);
                        $sameCounts = array_keys($savedCounts) === array_keys($countedAmounts);
                        foreach ($savedCounts as $currencyCode => $savedAmount) {
                            $sameCounts = $sameCounts
                                && isset($countedAmounts[$currencyCode])
                                && MoneyAmount::toCents($savedAmount) === MoneyAmount::toCents($countedAmounts[$currencyCode]);
                        }
                        if (! $sameCounts
                            || $lockedSession->close_observations !== $observations
                            || (bool) $lockedSession->photo_path !== (bool) $photo) {
                            throw ValidationException::withMessages(['closing_idempotency_key' => 'La clave ya se usó para un cierre con otros datos.']);
                        }

                        return $lockedSession;
                    }

                    throw ValidationException::withMessages(['cash_session' => 'La jornada ya está cerrada y no puede modificarse.']);
                }

                if ($lockedSession->status !== 'open' || (int) $lockedSession->user_id !== (int) $user->id) {
                    throw ValidationException::withMessages(['cash_session' => 'La jornada no está abierta o no te pertenece.']);
                }

                $theoreticalBalances = $this->balances->forSession($lockedSession);
                $currencyCodes = array_keys($theoreticalBalances);
                if (array_diff($currencyCodes, array_keys($countedAmounts)) || array_diff(array_keys($countedAmounts), $currencyCodes)) {
                    throw ValidationException::withMessages(['counted_amounts' => 'Ingresa un conteo para cada moneda de la caja y ninguna otra.']);
                }

                $countRows = [];
                $auditDifferences = [];
                foreach ($theoreticalBalances as $currencyCode => $amounts) {
                    $countedCents = MoneyAmount::toCents($countedAmounts[$currencyCode]);
                    $theoreticalCents = MoneyAmount::signedCents($amounts['theoretical']);
                    $differenceCents = $countedCents - $theoreticalCents;
                    $countRows[] = [
                        'cash_session_id' => $lockedSession->id,
                        'currency_code' => $currencyCode,
                        'theoretical_amount' => $amounts['theoretical'],
                        'counted_amount' => MoneyAmount::fromCents($countedCents),
                        'difference_amount' => MoneyAmount::fromCents($differenceCents),
                    ];
                    $auditDifferences[$currencyCode] = MoneyAmount::fromCents($differenceCents);
                }

                if ($photo) {
                    $photoPath = $photo->store('cash-counts/'.$lockedSession->uuid, 'local');
                }

                $lockedSession->update([
                    'status' => 'closed',
                    'closed_at' => now(),
                    'closed_by' => $user->id,
                    'close_observations' => $observations,
                    'photo_path' => $photoPath,
                    'closing_idempotency_key' => $idempotencyKey,
                ]);
                foreach ($countRows as $countRow) {
                    CashSessionCount::query()->create($countRow);
                }

                $this->audit->record('jornada_cerrada', $lockedSession, metadata: ['differences' => $auditDifferences]);

                return $lockedSession;
            }, 5);
        } catch (Throwable $exception) {
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }

            throw $exception;
        }
    }
}
