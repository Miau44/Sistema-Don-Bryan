<?php

namespace App\Models;

use App\Services\MoneyAmount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['cash_session_id', 'requested_by', 'amount_requested', 'reason', 'status', 'idempotency_key', 'authorized_by', 'requested_at', 'authorized_at', 'rejected_at', 'decision_note'])]
class CashManagementFundingRequest extends Model
{
    protected function casts(): array
    {
        return [
            'amount_requested' => 'decimal:2',
            'requested_at' => 'datetime',
            'authorized_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class, 'source_id')
            ->where('source_type', 'management_funding_request');
    }

    public function getAmountReceivedAttribute(): string
    {
        $movements = $this->relationLoaded('cashMovements')
            ? $this->cashMovements
            : $this->cashMovements()->get(['amount']);
        $receivedCents = 0;
        foreach ($movements as $movement) {
            $receivedCents += MoneyAmount::toCents($movement->amount);
        }

        return MoneyAmount::fromCents($receivedCents);
    }

    public function getRemainingAmountAttribute(): string
    {
        return MoneyAmount::fromCents(max(
            0,
            MoneyAmount::toCents($this->amount_requested) - MoneyAmount::toCents($this->amount_received),
        ));
    }

    public function getRequestCodeAttribute(): string
    {
        return 'SOL-GER-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'authorized' => 'Autorizada · falta recibir',
            'partially_received' => 'Recibida parcialmente',
            'received' => 'Recibida completa',
            'rejected' => 'No autorizada',
            default => 'Pendiente de autorización',
        };
    }
}
