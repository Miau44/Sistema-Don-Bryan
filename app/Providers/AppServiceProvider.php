<?php

namespace App\Providers;

use App\Http\Middleware\EnsureActiveUser;
use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Models\Role;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\CashDrawerPolicy;
use App\Policies\CashSessionPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(CashDrawer::class, CashDrawerPolicy::class);
        Gate::policy(CashSession::class, CashSessionPolicy::class);
        foreach (Role::PERMISSIONS as $permission => $_label) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
        Gate::define('clientes.ver', fn (User $user): bool => $user->isAdmin() && $user->hasPermission('clientes.ver'));
        Gate::define('clientes.administrar', fn (User $user): bool => $user->isAdmin() && $user->hasPermission('clientes.administrar'));
        Gate::define('operaciones.reiniciar_datos', fn (User $user): bool => $user->isAdmin() && $user->hasPermission('cajas.ver_todas'));
        Livewire::setUpdateRoute(fn ($handle, $path) => Route::post($path, $handle)->middleware(['web', 'auth', EnsureActiveUser::class]));
    }
}
