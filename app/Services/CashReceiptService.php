<?php

namespace App\Services;

use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\OperationType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CashReceiptService
{
    public function __construct(
        private readonly CashMovementService $movements,
        private readonly InternalCodeGenerator $codes,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{operation_type?: string, currency_code?: string, weight_total: string, price_per_gram: string, gold_purity: string, customer_name: string, origin: string, advance_amount?: string, idempotency_key: string} $data */
    public function create(CashSession $session, User $user, array $data): CashReceipt
    {
        $data['operation_type'] ??= 'purchase';
        $data['currency_code'] ??= 'BOB';
        $weight = $this->normalizeDecimal($data['weight_total'], 6, 'weight_total');
        $price = $this->normalizeDecimal($data['price_per_gram'], 6, 'price_per_gram');
        $purity = $this->normalizeDecimal($data['gold_purity'], 6, 'gold_purity');
        try {
            $subtotalCents = MoneyAmount::multiplyDecimalsToCents($weight, $price);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['weight_total' => 'El subtotal supera el límite monetario permitido.']);
        }
        $advanceCents = MoneyAmount::toCents($data['advance_amount'] ?? '0.00');
        $cancelledCents = $subtotalCents - $advanceCents;

        if (! $this->isPositive($weight)) {
            throw ValidationException::withMessages(['weight_total' => 'El peso debe ser mayor que cero.']);
        }
        if (! $this->isPositive($price)) {
            throw ValidationException::withMessages(['price_per_gram' => 'El precio por gramo debe ser mayor que cero.']);
        }
        if ($this->exceedsPurityRange($purity)) {
            throw ValidationException::withMessages(['gold_purity' => 'La ley debe estar entre 0 y 100 por ciento.']);
        }
        if ($advanceCents > 0) {
            throw ValidationException::withMessages(['advance_amount' => 'No se admiten anticipos hasta que exista un registro financiero verificable del pago.']);
        }
        if ($cancelledCents <= 0) {
            throw ValidationException::withMessages(['weight_total' => 'El subtotal debe ser mayor que cero.']);
        }
        if (($data['operation_type'] ?? 'purchase') !== 'purchase' || ($data['currency_code'] ?? 'BOB') !== 'BOB') {
            throw ValidationException::withMessages(['operation_type' => 'Solo se admiten compras de oro pagadas en bolivianos.']);
        }

        try {
            return DB::transaction(function () use ($session, $user, $data, $weight, $price, $purity, $subtotalCents, $advanceCents, $cancelledCents): CashReceipt {
                $lockedSession = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
                $existing = CashReceipt::query()
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    $this->assertSameRequest($existing, $lockedSession, $user, $data, $weight, $price, $purity, $cancelledCents);

                    return $existing->load(['identifier', 'cashMovement']);
                }

                $this->assertCanCreate($lockedSession, $user, $data['currency_code']);

                $operationType = OperationType::query()->where('code', 'RECIBO')->first();
                if (! $operationType || ! $operationType->is_active) {
                    throw ValidationException::withMessages(['operation_type' => 'La generación de recibos está deshabilitada.']);
                }

                $identifier = $this->codes->next(
                    $operationType,
                    createdBy: $user,
                );
                $receipt = CashReceipt::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'internal_identifier_id' => $identifier->id,
                    'cash_session_id' => $lockedSession->id,
                    'recorded_by' => $user->id,
                    'operation_type' => $data['operation_type'],
                    'currency_code' => $data['currency_code'],
                    'weight_total' => $weight,
                    'price_per_gram' => $price,
                    'cancelled_total' => MoneyAmount::fromCents($cancelledCents),
                    'subtotal' => MoneyAmount::fromCents($subtotalCents),
                    'advance_amount' => MoneyAmount::fromCents($advanceCents),
                    'customer_name' => trim($data['customer_name']),
                    'origin' => trim($data['origin']),
                    'gold_purity' => $purity,
                    'idempotency_key' => $data['idempotency_key'],
                    'status' => 'confirmed',
                ]);

                $movement = $this->movements->record(
                    $lockedSession,
                    $user,
                    'expense',
                    MoneyAmount::fromCents($cancelledCents),
                    $data['currency_code'],
                    ucfirst($data['operation_type']).' · recibo '.$identifier->code,
                    $identifier->code,
                    $data['idempotency_key'],
                    'receipt',
                    (string) $receipt->id,
                );
                $receipt->update(['cash_movement_id' => $movement->id]);

                $this->audit->record('recibo_comercial_confirmado', $receipt, metadata: [
                    'code' => $identifier->code,
                    'operation_type' => $receipt->operation_type,
                    'cash_session_id' => $lockedSession->id,
                    'cash_movement_id' => $movement->id,
                    'currency_code' => $receipt->currency_code,
                    'cancelled_total' => $receipt->cancelled_total,
                ]);

                return $receipt->load(['identifier', 'cashMovement']);
            }, 5);
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if (! in_array($sqlState, ['23000', '23505'], true)) {
                throw $exception;
            }

            $existing = CashReceipt::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                $this->assertSameRequest($existing, $session, $user, $data, $weight, $price, $purity, $cancelledCents);

                return $existing->load(['identifier', 'cashMovement']);
            }

            throw $exception;
        }
    }

    private function assertCanCreate(CashSession $session, User $user, string $currencyCode): void
    {
        if ($session->status !== 'open' || (int) $session->user_id !== (int) $user->id || ! $user->is_active) {
            throw ValidationException::withMessages(['cash_session' => 'Solo el responsable activo puede registrar recibos en su jornada abierta.']);
        }

        if (! $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists()) {
            throw ValidationException::withMessages(['cash_session' => 'La caja ya no está asignada a esta cuenta.']);
        }

        $enabled = $session->cashDrawer->currencies()
            ->where('currencies.code', $currencyCode)
            ->where('currencies.is_active', true)
            ->exists();
        if ($currencyCode !== 'BOB' || ! $enabled || ! $session->balances()->where('currency_code', 'BOB')->exists()) {
            throw ValidationException::withMessages(['currency_code' => 'La moneda no está habilitada para esta jornada.']);
        }
    }

    private function assertSameRequest(
        CashReceipt $receipt,
        CashSession $session,
        User $user,
        array $data,
        string $weight,
        string $price,
        string $purity,
        int $cancelledCents,
    ): void {
        $same = (int) $receipt->cash_session_id === (int) $session->id
            && (int) $receipt->recorded_by === (int) $user->id
            && $receipt->operation_type === $data['operation_type']
            && $receipt->currency_code === $data['currency_code']
            && $receipt->weight_total === $weight
            && $receipt->price_per_gram === $price
            && $receipt->gold_purity === $purity
            && MoneyAmount::toCents($receipt->cancelled_total) === $cancelledCents
            && $receipt->customer_name === trim($data['customer_name'])
            && $receipt->origin === trim($data['origin']);

        if (! $same) {
            throw ValidationException::withMessages(['idempotency_key' => 'La clave ya se usó para un recibo con otros datos.']);
        }
    }

    private function normalizeDecimal(string $value, int $scale, string $field): string
    {
        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,'.$scale.'}))?$/', $value, $parts)) {
            throw ValidationException::withMessages([$field => 'Usa un número decimal válido con hasta '.$scale.' decimales.']);
        }

        $whole = ltrim($parts[1], '0') ?: '0';
        $fraction = str_pad($parts[2] ?? '', $scale, '0');

        return $whole.'.'.$fraction;
    }

    private function isPositive(string $value): bool
    {
        [$whole, $fraction] = explode('.', $value, 2);

        return trim($whole.$fraction, '0') !== '';
    }

    private function exceedsPurityRange(string $value): bool
    {
        [$whole, $fraction] = explode('.', $value, 2);

        return (int) $whole > 100 || ((int) $whole === 100 && trim($fraction, '0') !== '');
    }
}
