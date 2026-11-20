<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['uuid', 'cash_session_id', 'counterparty_branch_id', 'counterparty_branch_name', 'direction', 'amount', 'concept', 'observations', 'reference', 'idempotency_key', 'status', 'paired_request_id', 'created_by', 'reviewed_by', 'reviewed_at'])]
class CashTransferRequest extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'reviewed_at' => 'datetime'];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function counterpartyBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'counterparty_branch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function pairedRequest(): BelongsTo
    {
        return $this->belongsTo(self::class, 'paired_request_id');
    }
}
