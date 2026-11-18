<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('sucursales.ver_todas')
            || $user->hasPermission('sucursales.administrar')
            || ($user->hasPermission('sucursales.ver_asignada') && $user->assignedBranches()->exists());
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->hasPermission('sucursales.ver_todas')
            || $user->hasPermission('sucursales.administrar')
            || ($user->hasPermission('sucursales.ver_asignada') && $user->assignedBranches()->whereKey($branch->id)->exists());
    }

    public function manage(User $user): bool
    {
        return $user->hasPermission('sucursales.administrar');
    }
}
