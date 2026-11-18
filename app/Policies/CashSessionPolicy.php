<?php

namespace App\Policies;

use App\Models\CashSession;
use App\Models\User;

class CashSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('cajas.ver_todas')
            || ($user->hasPermission('cajas.ver_asignada') && $user->assignedCashDrawers()->exists());
    }

    public function view(User $user, CashSession $session): bool
    {
        return $user->hasPermission('cajas.ver_todas')
            || ($user->hasPermission('cajas.ver_asignada') && $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists());
    }

    public function operate(User $user, CashSession $session): bool
    {
        return $user->hasPermission('cajas.ver_asignada')
            && (int) $session->user_id === (int) $user->id
            && $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists();
    }
}
