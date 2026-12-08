<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'given_names', 'paternal_surname', 'maternal_surname', 'has_profile_photo', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'has_profile_photo' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'administrador' && $this->is_active;
    }

    public function fullLegalName(): string
    {
        return collect([$this->given_names, $this->paternal_surname, $this->maternal_surname])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode(' ');
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active || ! $this->roleDefinition?->is_active) {
            return false;
        }

        $permissions = $this->roleDefinition?->permissions ?? [];

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    public function roleDefinition(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'code');
    }

    public function requiresCashAssignment(): bool
    {
        return (bool) $this->roleDefinition?->requires_cash_assignment;
    }

    public function drawerAssignments()
    {
        return $this->hasMany(CashDrawerAssignment::class);
    }

    public function assignedBranches()
    {
        return Branch::query()->whereIn('branches.id', $this->assignedCashDrawers()->select('cash_drawers.branch_id'));
    }

    public function assignedCashDrawers()
    {
        return CashDrawer::query()
            ->where('cash_drawers.is_active', true)
            ->whereHas('branch', fn ($query) => $query->where('is_active', true))
            ->whereHas('assignments', function ($query): void {
                $query->where('user_id', $this->getKey())
                    ->where('starts_at', '<=', now())
                    ->where(function ($query): void {
                        $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
                    });
            });
    }
}
