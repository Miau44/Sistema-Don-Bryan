<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cash_receipt_id', 'cash_session_id', 'cash_movement_id', 'recorded_by', 'payment_type', 'payment_sequence', 'amount', 'idempotency_key', 'paid_at', 'external_reference'])]
class CashReceiptPayment extends Model
{
    public function getVoucherCodeAttribute(): string
    {
        $sequence = (int) $this->getRawOriginal('payment_sequence');
        $letters = '';
        do {
            $sequence--;
            $letters = chr(65 + $sequence % 26).$letters;
            $sequence = intdiv($sequence, 26);
        } while ($sequence > 0);

        $this->loadMissing('receipt.identifier');

        return ($this->receipt->identifier?->code ?? 'REC-'.$this->cash_receipt_id).'-'.$letters;
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'payment_sequence' => 'integer'];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(CashReceipt::class, 'cash_receipt_id');
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
