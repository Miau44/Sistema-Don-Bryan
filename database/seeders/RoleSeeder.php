<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        Role::query()->updateOrCreate(['code' => 'administrador'], [
            'name' => 'Administrador',
            'permissions' => ['*'],
            'requires_cash_assignment' => false,
            'is_system' => true,
            'is_active' => true,
        ]);
        Role::query()->updateOrCreate(['code' => 'trabajador'], [
            'name' => 'Trabajador',
            'permissions' => ['sucursales.ver_asignada', 'cajas.ver_asignada', 'clientes.ver'],
            'requires_cash_assignment' => true,
            'is_system' => true,
            'is_active' => true,
        ]);
    }
}
