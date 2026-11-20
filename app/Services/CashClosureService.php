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
        ?array $denominations = null,
        ?string $handedByName = null,
        ?string $handedByDocument = null,
        ?string $receivedByName = null,
        ?string $receivedByDocument = null,
    ): CashSession {
        $photoPath = null;

        try {
            return DB::transaction(function () use ($session, $user, $countedAmounts, $observations, $idempotencyKey, $photo, $denominations, $handedByName, $handedByDocument, $receivedByName, $receivedByDocument, &$photoPath): CashSession {
                $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

                if ($lockedSession->status === 'closed') {
                    if ($lockedSession->closing_idempotency_key === $idempotencyKey) {
                        if ($denominations !== null) {
                            $count = $lockedSession->counts()->where('currency_code', 'BOB')->first();
                            $saved = $count?->denomination_counts ?? [];
                            ksort($saved);
                            ksort($denominations);
                            if ($saved !== $denominations
                                || $lockedSession->close_observations !== $observations
                                || $count?->handed_by_name !== $handedByName
                                || $count?->handed_by_document !== $handedByDocument
                                || $count?->received_by_name !== $receivedByName
                                || $count?->received_by_document !== $receivedByDocument) {
                                throw ValidationException::withMessages(['closing_idempotency_key' => 'La clave ya se usó para un cierre con otro conteo.']);
                            }

                            return $lockedSession;
                        }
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

                if ($denominations !== null) {
                    $denominationCents = ['10' => 1000, '20' => 2000, '50' => 5000, '100' => 10000, '200' => 20000, '0_5' => 50, '1' => 100, '2' => 200, '5' => 500];
                    $providedKeys = array_keys($denominations);
                    $expectedKeys = array_keys($denominationCents);
                    sort($providedKeys);
                    sort($expectedKeys);
                    if ($providedKeys !== $expectedKeys) {
                        throw ValidationException::withMessages(['denominations' => 'Ingresa una cantidad para cada billete y moneda.']);
                    }
                    foreach ($denominations as $key => $quantity) {
                        if (filter_var($quantity, FILTER_VALIDATE_INT) === false || (int) $quantity < 0) {
                            throw ValidationException::withMessages(['denominations.'.$key => 'La cantidad debe ser un entero no negativo.']);
                        }
                    }
                    foreach (['handed_by_name' => $handedByName, 'handed_by_document' => $handedByDocument, 'received_by_name' => $receivedByName, 'received_by_document' => $receivedByDocument] as $field => $value) {
                        if (blank($value)) {
                            throw ValidationException::withMessages([$field => 'Completa los datos de entrega y recepción.']);
                        }
                    }
                    $totalCents = 0;
                    foreach ($denominationCents as $key => $cents) {
                        $totalCents += $cents * (int) ($denominations[$key] ?? 0);
                    }
                    $countedAmounts = ['BOB' => MoneyAmount::fromCents($totalCents)];
                }

                $theoreticalBalances = $this->balances->forSession($lockedSession);
                if ($denominations !== null) {
                    foreach ($theoreticalBalances as $currencyCode => $amounts) {
                        if ($currencyCode === 'BOB') {
                            continue;
                        }
                        if (MoneyAmount::signedCents($amounts['theoretical']) !== 0) {
                            throw ValidationException::withMessages(['cash_session' => 'Esta jornada histórica tiene efectivo pendiente en otra moneda. Solicita una conciliación administrativa antes del cierre.']);
                        }
                        $countedAmounts[$currencyCode] = '0.00';
                    }
                }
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
                        'denomination_counts' => $currencyCode === 'BOB' ? $denominations : null,
                        'handed_by_name' => $handedByName,
                        'handed_by_document' => $handedByDocument,
                        'received_by_name' => $receivedByName,
                        'received_by_document' => $receivedByDocument,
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
