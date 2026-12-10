<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['given_names', 'paternal_surname', 'maternal_surname', 'ci', 'phone', 'department', 'municipality', 'association', 'activity', 'merma_reference', 'material_reference', 'observations', 'is_active', 'registered_by', 'registered_branch_id'])]
class Client extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public const ACTIVITIES = [
        'productor_minero' => 'Productor minero',
        'rescatista' => 'Rescatista',
        'otro' => 'Otro',
    ];

    public function fullName(): string
    {
        return collect([$this->given_names, $this->paternal_surname, $this->maternal_surname])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode(' ');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CashReceipt::class, 'client_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function registeredBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'registered_branch_id');
    }
}
