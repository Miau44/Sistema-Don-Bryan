<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cash_session_id', 'cash_session_count_id', 'previous_counted_amount', 'corrected_counted_amount', 'previous_difference_amount', 'corrected_difference_amount', 'reason', 'rectified_by', 'rectified_at', 'idempotency_key'])]
class CashSessionCountRectification extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'previous_counted_amount' => 'decimal:2',
            'corrected_counted_amount' => 'decimal:2',
            'previous_difference_amount' => 'decimal:2',
            'corrected_difference_amount' => 'decimal:2',
            'rectified_at' => 'datetime',
        ];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function cashSessionCount(): BelongsTo
    {
        return $this->belongsTo(CashSessionCount::class);
    }

    public function rectifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rectified_by');
    }
}
