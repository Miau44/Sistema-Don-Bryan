<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CashDemoOpeningBalance;
use App\Models\CashDrawer;
use App\Models\CashDrawerAssignment;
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
            throw new LogicException('Los datos demostrativos están bloqueados en producción.');
        }

        $this->call(RoleSeeder::class);

        $currencies = [
            ['code' => 'BOB', 'name' => 'Bolivianos'],
            ['code' => 'USD', 'name' => 'Dólares estadounidenses'],
            ['code' => 'PEN', 'name' => 'Soles peruanos'],
        ];
        foreach ($currencies as $currency) {
            Currency::query()->updateOrCreate(['code' => $currency['code']], [...$currency, 'is_active' => true]);
        }

        $admin = User::query()->withTrashed()->updateOrCreate(
            ['email' => 'admin@demo.local'],
            ['name' => 'Administrador Demo', 'role' => 'administrador', 'password' => Hash::make('Demo1234!'), 'is_active' => true, 'deleted_at' => null],
        );
        $admin->restore();

        foreach (range(1, 6) as $number) {
            $branch = Branch::query()->updateOrCreate(
                ['code' => sprintf('SUC-%02d', $number)],
                ['name' => sprintf('Sucursal Demo %02d', $number), 'address' => 'Dirección ficticia de demostración', 'is_active' => true],
            );
            $worker = User::query()->withTrashed()->updateOrCreate(
                ['email' => sprintf('trabajador%02d@demo.local', $number)],
                ['name' => sprintf('Trabajador Demo %02d', $number), 'role' => 'trabajador', 'password' => Hash::make('Demo1234!'), 'is_active' => true, 'deleted_at' => null],
            );
            $worker->restore();

            $drawer = CashDrawer::query()->updateOrCreate(
                ['branch_id' => $branch->id, 'code' => 'CAJA-01'],
                ['name' => 'Caja principal', 'is_active' => true],
            );
            $drawer->currencies()->sync(['BOB', 'USD', 'PEN']);
            foreach (['BOB' => '1000.00', 'USD' => '0.00', 'PEN' => '0.00'] as $currencyCode => $amount) {
                CashDemoOpeningBalance::query()->updateOrCreate(
                    ['cash_drawer_id' => $drawer->id, 'currency_code' => $currencyCode],
                    ['amount' => $amount, 'source' => 'saldo_inicial_demo'],
                );
            }
            CashDrawerAssignment::query()->updateOrCreate(
                ['cash_drawer_id' => $drawer->id, 'user_id' => $worker->id, 'ends_at' => null],
                ['starts_at' => now()->subYear(), 'assigned_by' => $admin->id],
            );
        }

        foreach ([
            ['code' => 'CONTROL', 'name' => 'Control interno', 'scope' => 'global'],
            ['code' => 'SUCURSAL', 'name' => 'Registro por sucursal', 'scope' => 'branch'],
            ['code' => 'RECIBO', 'name' => 'Recibo comercial interno', 'scope' => 'global'],
        ] as $type) {
            OperationType::query()->updateOrCreate(['code' => $type['code']], [...$type, 'is_system' => true, 'is_active' => true]);
        }
    }
}
