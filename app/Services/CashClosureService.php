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
        ?array $bundles = null,
        bool $confirmDifference = false,
    ): CashSession {
        $photoPath = null;

        try {
            return DB::transaction(function () use ($session, $user, $countedAmounts, $observations, $idempotencyKey, $photo, $denominations, $bundles, $handedByName, $handedByDocument, $receivedByName, $receivedByDocument, $confirmDifference, &$photoPath): CashSession {
                $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
                $bundleCounts = null;
                if ($denominations !== null) {
                    [$denominations, $bundleCounts] = $this->normalizeDenominationCounts($denominations, $bundles);
                }

                if ($lockedSession->status === 'closed') {
                    if ($lockedSession->closing_idempotency_key === $idempotencyKey) {
                        if ($denominations !== null) {
                            $count = $lockedSession->counts()->where('currency_code', 'BOB')->first();
                            $saved = $count?->denomination_counts ?? [];
                            if (($saved['0_5'] ?? 0) === 0 || ($saved['0_5'] ?? null) === '0') unset($saved['0_5']);
                            ksort($saved);
                            ksort($denominations);
                            if ($saved !== $denominations
                                || ($count?->denomination_bundles ?? null) !== $bundleCounts
                                || $lockedSession->close_observations !== $observations
                                || $count?->handed_by_name !== $handedByName
                                || $count?->handed_by_document !== $handedByDocument
                                || $count?->received_by_name !== $receivedByName
                                || $count?->received_by_document !== $receivedByDocument
                                || (bool) $count?->difference_confirmed_at !== $confirmDifference) {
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
                            || (bool) $lockedSession->photo_path !== (bool) $photo
                            || (bool) $lockedSession->counts()->whereNotNull('difference_confirmed_at')->exists() !== $confirmDifference) {
                            throw ValidationException::withMessages(['closing_idempotency_key' => 'La clave ya se usó para un cierre con otros datos.']);
                        }

                        return $lockedSession;
                    }

                    throw ValidationException::withMessages(['cash_session' => 'La jornada ya está cerrada y no puede modificarse.']);
                }

                $canCloseForAnotherWorker = $user->isAdmin() && $user->hasPermission('cajas.ver_todas');
                $isSessionOwner = (int) $lockedSession->user_id === (int) $user->id;

                if ($lockedSession->status !== 'open' || (! $isSessionOwner && ! $canCloseForAnotherWorker)) {
                    throw ValidationException::withMessages(['cash_session' => 'La jornada no está abierta o no te pertenece.']);
                }

                if ($denominations !== null) {
                    $denominationCents = ['10' => 1000, '20' => 2000, '50' => 5000, '100' => 10000, '200' => 20000, '1' => 100, '2' => 200, '5' => 500];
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
                $currencyCodes = array_keys($theoreticalBalances);
                if (array_diff($currencyCodes, array_keys($countedAmounts)) || array_diff(array_keys($countedAmounts), $currencyCodes)) {
                    throw ValidationException::withMessages(['counted_amounts' => 'Ingresa un conteo para cada moneda de la caja y ninguna otra.']);
                }

                $countRows = [];
                $auditDifferences = [];
                foreach ($theoreticalBalances as $currencyCode => $amounts) {
                    $countedCents = MoneyAmount::toWholeBolivianoCents($countedAmounts[$currencyCode]);
                    $theoreticalCents = MoneyAmount::signedCents($amounts['theoretical']);
                    $differenceCents = $countedCents - $theoreticalCents;
                    $countRows[] = [
                        'cash_session_id' => $lockedSession->id,
                        'currency_code' => $currencyCode,
                        'theoretical_amount' => $amounts['theoretical'],
                        'counted_amount' => MoneyAmount::fromCents($countedCents),
                        'difference_amount' => MoneyAmount::fromCents($differenceCents),
                        'denomination_counts' => $currencyCode === 'BOB' ? $denominations : null,
                        'denomination_bundles' => $currencyCode === 'BOB' ? $bundleCounts : null,
                        'handed_by_name' => $handedByName,
                        'handed_by_document' => $handedByDocument,
                        'received_by_name' => $receivedByName,
                        'received_by_document' => $receivedByDocument,
                    ];
                    $auditDifferences[$currencyCode] = MoneyAmount::fromCents($differenceCents);
                }

                $hasDifference = collect($auditDifferences)->contains(fn (string $difference): bool => MoneyAmount::signedCents($difference) !== 0);
                if ($hasDifference && (! $confirmDifference || blank($observations))) {
                    throw ValidationException::withMessages([
                        'confirm_difference' => 'La diferencia no puede confirmarse sin marcar la casilla de revisión.',
                        'observations' => 'Explica la diferencia entre el saldo esperado y el dinero contado.',
                    ]);
                }
                $differenceConfirmedAt = $hasDifference ? now() : null;
                foreach ($countRows as &$countRow) {
                    if (MoneyAmount::signedCents($countRow['difference_amount']) !== 0) {
                        $countRow['difference_confirmed_by'] = $user->id;
                        $countRow['difference_confirmed_at'] = $differenceConfirmedAt;
                    }
                }
                unset($countRow);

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

                $this->audit->record('jornada_cerrada', $lockedSession, metadata: [
                    'differences' => $auditDifferences,
                    'difference_confirmed' => $hasDifference && $confirmDifference,
                    'difference_confirmed_by' => $hasDifference ? $user->id : null,
                    'difference_confirmed_at' => $differenceConfirmedAt?->toISOString(),
                    'close_observations' => $observations,
                ]);

                return $lockedSession;
            }, 5);
        } catch (Throwable $exception) {
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, int|string> $manualCounts
     * @param array<string, array{fajos: int|string, paquetes: int|string}>|null $bundles
     * @return array{0: array<string, int>, 1: array<string, array{manual: int, fajos: int, paquetes: int}>|null}
     */
    private function normalizeDenominationCounts(array $manualCounts, ?array $bundles): array
    {
        $denominationCents = ['10' => 1000, '20' => 2000, '50' => 5000, '100' => 10000, '200' => 20000, '1' => 100, '2' => 200, '5' => 500];
        if (array_key_exists('0_5', $manualCounts)) {
            if (filter_var($manualCounts['0_5'], FILTER_VALIDATE_INT) !== 0) {
                throw ValidationException::withMessages(['denominations.0_5' => 'Ya no se admite el conteo de monedas de centavos.']);
            }
            unset($manualCounts['0_5']);
        }
        $billKeys = ['10', '20', '50', '100', '200'];
        $providedKeys = array_keys($manualCounts);
        $expectedKeys = array_keys($denominationCents);
        sort($providedKeys);
        sort($expectedKeys);
        if ($providedKeys !== $expectedKeys) {
            throw ValidationException::withMessages(['denominations' => 'Ingresa una cantidad para cada billete y moneda.']);
        }

        $effectiveCounts = [];
        $breakdown = $bundles === null ? null : [];
        foreach ($denominationCents as $key => $unitCents) {
            $manual = $manualCounts[$key];
            if (filter_var($manual, FILTER_VALIDATE_INT) === false || (int) $manual < 0) {
                throw ValidationException::withMessages(['denominations.'.$key => 'La cantidad debe ser un entero no negativo.']);
            }

            $fajos = 0;
            $packages = 0;
            if ($bundles !== null && in_array((string) $key, $billKeys, true)) {
                $billBundles = $bundles[$key] ?? null;
                if (! is_array($billBundles)) {
                    throw ValidationException::withMessages(['bundles.'.$key => 'Completa las cantidades de fajos y paquetes.']);
                }
                $providedBundleTypes = array_keys($billBundles);
                $expectedBundleTypes = ['fajos', 'paquetes'];
                sort($providedBundleTypes);
                sort($expectedBundleTypes);
                if ($providedBundleTypes !== $expectedBundleTypes) {
                    throw ValidationException::withMessages(['bundles.'.$key => 'Completa las cantidades de fajos y paquetes.']);
                }
                foreach (['fajos', 'paquetes'] as $bundleType) {
                    $quantity = $billBundles[$bundleType];
                    if (filter_var($quantity, FILTER_VALIDATE_INT) === false || (int) $quantity < 0) {
                        throw ValidationException::withMessages(['bundles.'.$key.'.'.$bundleType => 'Ingresa un número entero igual o mayor que cero.']);
                    }
                    if ($bundleType === 'fajos') {
                        $fajos = (int) $quantity;
                    } else {
                        $packages = (int) $quantity;
                    }
                }

                $breakdown[$key] = ['manual' => (int) $manual, 'fajos' => $fajos, 'paquetes' => $packages];
            }

            $effectiveCounts[$key] = (int) $manual
                + ($fajos * (int) config('cash_count.bundle_sizes.fajo', 100))
                + ($packages * (int) config('cash_count.bundle_sizes.paquete', 1000));
        }

        if ($bundles !== null) {
            $bundleKeys = array_map('strval', array_keys($bundles));
            sort($bundleKeys);
            $expectedBillKeys = array_map('strval', $billKeys);
            sort($expectedBillKeys);
            if ($bundleKeys !== $expectedBillKeys) {
                throw ValidationException::withMessages(['bundles' => 'Completa el conteo de fajos y paquetes para cada denominación de billetes.']);
            }
            foreach ($breakdown as &$billBreakdown) {
                ksort($billBreakdown);
            }
            unset($billBreakdown);
            ksort($breakdown);
        }

        return [$effectiveCounts, $breakdown];
    }
}
