<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['uuid', 'internal_identifier_id', 'cash_session_id', 'recorded_by', 'operation_type', 'currency_code', 'weight_total', 'price_per_gram', 'cancelled_total', 'gold_purity', 'idempotency_key', 'status', 'cash_movement_id', 'customer_name', 'origin', 'subtotal', 'advance_amount'])]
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

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class);
    }
}
