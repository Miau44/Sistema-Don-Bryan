<?php

namespace App\Policies;

use App\Models\CashDrawer;
use App\Models\User;

class CashDrawerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('cajas.ver_todas')
            || $user->hasPermission('cajas.administrar')
            || ($user->hasPermission('cajas.ver_asignada') && $user->assignedCashDrawers()->exists());
    }

    public function view(User $user, CashDrawer $drawer): bool
    {
        return $user->hasPermission('cajas.ver_todas')
            || $user->hasPermission('cajas.administrar')
            || ($user->hasPermission('cajas.ver_asignada') && $user->assignedCashDrawers()->whereKey($drawer->id)->exists());
    }

    public function manage(User $user): bool
    {
        return $user->hasPermission('cajas.administrar');
    }

    public function openSession(User $user, CashDrawer $drawer): bool
    {
        return $drawer->is_active
            && $drawer->branch()->where('is_active', true)->exists()
            && $user->hasPermission('cajas.ver_asignada')
            && $user->assignedCashDrawers()->whereKey($drawer->id)->exists();
    }
}
