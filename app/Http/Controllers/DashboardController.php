<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $user = auth()->user();
        $branches = $user->hasPermission('sucursales.ver_todas')
            ? Branch::query()->orderBy('code')->get()
            : ($user->hasPermission('sucursales.ver_asignada') ? $user->assignedBranches()->orderBy('code')->get() : collect());

        return view('dashboard', [
            'branches' => $branches,
            'drawerCount' => $user->hasPermission('cajas.ver_todas')
                ? CashDrawer::query()->count()
                : ($user->hasPermission('cajas.ver_asignada') ? $user->assignedCashDrawers()->count() : 0),
            'userCount' => $user->hasPermission('usuarios.administrar') ? User::query()->where('is_active', true)->count() : null,
            'recentAudits' => $user->hasPermission('auditoria.ver') ? AuditLog::query()->with('user')->latest('created_at')->limit(8)->get() : collect(),
        ]);
    }
}
