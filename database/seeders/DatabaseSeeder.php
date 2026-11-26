<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\OperationType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use LogicException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new LogicException('Los datos de demostración están bloqueados en producción.');
        }

        $this->call(RoleSeeder::class);

        foreach ([['code' => 'BOB', 'name' => 'Bolivianos']] as $currency) {
            Currency::query()->updateOrCreate(['code' => $currency['code']], [...$currency, 'is_active' => true]);
        }

        $admin = User::query()->withTrashed()->firstOrCreate(
            ['email' => 'admin@demo.local'],
            ['name' => 'Administrador Demo', 'role' => 'administrador', 'password' => Hash::make('Demo1234!'), 'is_active' => true],
        );
        $admin->restore();

        $this->call(DemonstrationStaffOfficeSeeder::class);

        foreach ([
            ['code' => 'CONTROL', 'name' => 'Control interno', 'scope' => 'global'],
            ['code' => 'SUCURSAL', 'name' => 'Registro por sucursal', 'scope' => 'branch'],
            ['code' => 'RECIBO', 'name' => 'Recibo comercial interno', 'scope' => 'global'],
        ] as $type) {
            OperationType::query()->updateOrCreate(['code' => $type['code']], [...$type, 'is_system' => true, 'is_active' => true]);
        }
    }
}
