<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cash_session_id', 'currency_code', 'opening_amount', 'opening_source', 'previous_session_id', 'inherited_amount', 'opening_difference', 'opening_observations'])]
class CashSessionBalance extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['opening_amount' => 'decimal:2', 'inherited_amount' => 'decimal:2', 'opening_difference' => 'decimal:2'];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function previousSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'previous_session_id');
    }
}
