<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['cash_receipt_id', 'cash_session_id', 'edited_by', 'cash_movement_id', 'idempotency_key', 'reason', 'previous_subtotal', 'new_subtotal', 'amount_delta', 'additional_payment_amount', 'before_data', 'after_data', 'edited_at'])]
class CashReceiptEdit extends Model
{
    protected function casts(): array
    {
        return [
            'previous_subtotal' => 'decimal:2',
            'new_subtotal' => 'decimal:2',
            'amount_delta' => 'decimal:2',
            'additional_payment_amount' => 'decimal:2',
            'before_data' => 'array',
            'after_data' => 'array',
            'edited_at' => 'datetime',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(CashReceipt::class, 'cash_receipt_id');
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function editedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class);
    }
}
