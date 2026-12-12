<?php

namespace App\Policies;

use App\Models\CashSession;
use App\Models\User;

class CashSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('cajas.ver_todas')
            || ($user->hasPermission('cajas.ver_asignada') && (
                $user->assignedCashDrawers()->exists()
                || CashSession::query()->where('user_id', $user->id)->exists()
            ));
    }

    public function view(User $user, CashSession $session): bool
    {
        if ($user->hasPermission('cajas.ver_todas')) {
            return true;
        }

        if (! $user->hasPermission('cajas.ver_asignada')) {
            return false;
        }

        $canAccessSession = (int) $session->user_id === (int) $user->id
            || $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists();
        $isAvailableToWorker = $session->status === 'open';

        return $canAccessSession && $isAvailableToWorker;
    }

    public function operate(User $user, CashSession $session): bool
    {
        return $user->hasPermission('cajas.ver_asignada')
            && (int) $session->user_id === (int) $user->id
            && $user->assignedCashDrawers()->whereKey($session->cash_drawer_id)->exists();
    }

    public function close(User $user, CashSession $session): bool
    {
        if ($session->status !== 'open') {
            return false;
        }

        if ($user->isAdmin() && $user->hasPermission('cajas.ver_todas')) {
            return true;
        }

        return $user->hasPermission('cajas.ver_asignada')
            && (int) $session->user_id === (int) $user->id;
    }
}
