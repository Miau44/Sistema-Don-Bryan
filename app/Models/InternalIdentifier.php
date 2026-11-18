<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['operation_type_id', 'scope_key', 'year', 'sequence_number', 'code', 'created_by'])]
class InternalIdentifier extends Model
{
    public $timestamps = false;

    public function operationType(): BelongsTo
    {
        return $this->belongsTo(OperationType::class);
    }
}
