<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        Gate::authorize('roles.administrar');

        return view('roles.index', ['roles' => Role::query()->withCount('users')->orderBy('is_system', 'desc')->orderBy('name')->get(), 'permissions' => Role::PERMISSIONS]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('roles.administrar');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_]*$/', 'unique:roles,code'],
            'name' => ['required', 'string', 'max:100'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['required', Rule::in(array_keys(Role::PERMISSIONS))],
            'requires_cash_assignment' => ['nullable', 'boolean'],
        ]);
        $role = Role::query()->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'permissions' => array_values(array_unique($data['permissions'] ?? [])),
            'requires_cash_assignment' => $request->boolean('requires_cash_assignment'),
            'is_system' => false,
            'is_active' => true,
        ]);
        $audit->record('cargo_creado', $role, metadata: ['permissions' => $role->permissions]);

        return back()->with('status', 'Cargo creado. Ya está disponible al asignar usuarios.');
    }

    public function toggle(Role $role, Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('roles.administrar');
        abort_if($role->is_system, 422, 'Los cargos base no se pueden desactivar.');
        abort_if($role->users()->exists(), 422, 'Reasigna o desactiva sus cuentas antes de desactivar este cargo.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $role->update(['is_active' => ! $role->is_active]);
        $audit->record($role->is_active ? 'cargo_activado' : 'cargo_desactivado', $role, reason: $data['reason']);

        return back()->with('status', 'Estado del cargo actualizado.');
    }
}
