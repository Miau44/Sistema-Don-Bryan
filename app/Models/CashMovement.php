<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['cash_session_id', 'currency_code', 'direction', 'amount', 'concept', 'observations', 'reference', 'received_branch_name', 'sent_branch_name', 'income_source', 'external_income_name', 'movement_reason', 'counterparty_user_id', 'counterparty_name', 'counterparty_branch_id', 'idempotency_key', 'occurred_at', 'created_by', 'source_type', 'source_id'])]
class CashMovement extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'occurred_at' => 'datetime'];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function counterpartyUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counterparty_user_id');
    }

    public function counterpartyBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'counterparty_branch_id');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(CashReceipt::class);
    }

    public function receiptPayment(): HasOne
    {
        return $this->hasOne(CashReceiptPayment::class);
    }
}
