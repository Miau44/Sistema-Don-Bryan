<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cash_session_id', 'currency_code', 'theoretical_amount', 'counted_amount', 'difference_amount', 'denomination_counts', 'denomination_bundles', 'handed_by_name', 'handed_by_document', 'received_by_name', 'received_by_document', 'difference_confirmed_by', 'difference_confirmed_at'])]
class CashSessionCount extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'theoretical_amount' => 'decimal:2',
            'counted_amount' => 'decimal:2',
            'difference_amount' => 'decimal:2',
            'denomination_counts' => 'array',
            'denomination_bundles' => 'array',
            'difference_confirmed_at' => 'datetime',
        ];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function differenceConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'difference_confirmed_by');
    }
}
