<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cash_receipt_id', 'position', 'material', 'weight_grams', 'gold_purity', 'price_per_gram', 'subtotal'])]
class CashReceiptItem extends Model
{
    public const MATERIALS = [
        'asogue' => 'Asogue',
        'pepa' => 'Pepa',
        'charque' => 'Charque',
        'joya' => 'Joya',
        'fundido' => 'Fundido',
        'plomo' => 'Plomo',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'weight_grams' => 'decimal:6',
            'gold_purity' => 'decimal:6',
            'price_per_gram' => 'decimal:6',
            'subtotal' => 'decimal:2',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(CashReceipt::class, 'cash_receipt_id');
    }
}
