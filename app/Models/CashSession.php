<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['uuid', 'cash_drawer_id', 'branch_code_snapshot', 'branch_name_snapshot', 'cash_drawer_code_snapshot', 'cash_drawer_name_snapshot', 'user_id', 'work_date', 'status', 'opening_idempotency_key', 'closing_idempotency_key', 'opened_at', 'closed_at', 'closed_by', 'close_observations', 'photo_path'])]
class CashSession extends Model
{
    protected function casts(): array
    {
        return ['work_date' => 'date', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function cashDrawer(): BelongsTo
    {
        return $this->belongsTo(CashDrawer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function balances(): HasMany
    {
        return $this->hasMany(CashSessionBalance::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function counts(): HasMany
    {
        return $this->hasMany(CashSessionCount::class);
    }

    public function countRectifications(): HasMany
    {
        return $this->hasMany(CashSessionCountRectification::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CashReceipt::class);
    }

    public function transferRequests(): HasMany
    {
        return $this->hasMany(CashTransferRequest::class);
    }
}
