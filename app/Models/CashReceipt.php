<?php

namespace App\Models;

use App\Services\MoneyAmount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['uuid', 'internal_identifier_id', 'cash_session_id', 'recorded_by', 'client_id', 'operation_type', 'currency_code', 'weight_total', 'price_per_gram', 'cancelled_total', 'gold_purity', 'idempotency_key', 'status', 'cash_movement_id', 'customer_name', 'origin', 'subtotal', 'advance_amount', 'ounce_usd', 'exchange_rate', 'discount_percent', 'pricing_applied_at'])]
class CashReceipt extends Model
{
    protected function casts(): array
    {
        return [
            'weight_total' => 'decimal:6',
            'price_per_gram' => 'decimal:6',
            'cancelled_total' => 'decimal:2',
            'gold_purity' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'advance_amount' => 'decimal:2',
            'ounce_usd' => 'decimal:6',
            'exchange_rate' => 'decimal:6',
            'discount_percent' => 'decimal:6',
            'pricing_applied_at' => 'datetime',
        ];
    }

    public function identifier(): BelongsTo
    {
        return $this->belongsTo(InternalIdentifier::class, 'internal_identifier_id');
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CashReceiptPayment::class)->orderBy('paid_at')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CashReceiptItem::class, 'cash_receipt_id')->orderBy('position')->orderBy('id');
    }

    public function getRemainingAmountAttribute(): string
    {
        $subtotalCents = MoneyAmount::toCents($this->subtotal ?? $this->cancelled_total ?? '0.00');
        $paidCents = MoneyAmount::toCents($this->paid_amount);

        return MoneyAmount::fromCents(max(0, $subtotalCents - $paidCents));
    }

    public function getPaidAmountAttribute(): string
    {
        if ($this->operation_type !== 'purchase') {
            return (string) ($this->cancelled_total ?? '0.00');
        }

        if ($this->relationLoaded('payments')) {
            $paidCents = $this->payments->sum(fn (CashReceiptPayment $payment): int => MoneyAmount::toCents($payment->amount));

            return MoneyAmount::fromCents($paidCents);
        }

        if (array_key_exists('paid_total', $this->attributes)) {
            return MoneyAmount::fromCents(MoneyAmount::toCents((string) ($this->attributes['paid_total'] ?? '0.00')));
        }

        return MoneyAmount::fromCents(MoneyAmount::toCents((string) ($this->payments()->sum('amount') ?: '0.00')));
    }

    public function getLastPaidAtAttribute(): ?Carbon
    {
        if ($this->relationLoaded('payments')) {
            return $this->payments->last()?->paid_at;
        }

        $value = $this->attributes['last_paid_at'] ?? null;

        return $value === null ? null : Carbon::parse($value);
    }

    public function getPaymentStatusAttribute(): string
    {
        return MoneyAmount::toCents($this->remaining_amount) === 0 ? 'Pagado' : 'Pendiente';
    }
}
