<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ounce_usd', 'exchange_rate', 'discount_percent', 'updated_by'])]
class GoldPricingSetting extends Model
{
    protected function casts(): array
    {
        return [
            'ounce_usd' => 'decimal:6',
            'exchange_rate' => 'decimal:6',
            'discount_percent' => 'decimal:6',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
