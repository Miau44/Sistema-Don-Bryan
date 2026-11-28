<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashDrawerAssignment;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use LogicException;

class DemonstrationStaffOfficeSeeder extends Seeder
{
    private const STAFF = [
        1 => ['name' => 'Gabriela', 'branch' => 'SUC-03', 'drawer' => 'CAJA-02'],
        2 => ['name' => 'Sonia', 'branch' => 'SUC-02', 'drawer' => 'CAJA-01'],
        3 => ['name' => 'Yuli', 'branch' => 'SUC-07', 'drawer' => 'CAJA-01'],
        4 => ['name' => 'Dana', 'branch' => 'SUC-04', 'drawer' => 'CAJA-01'],
        5 => ['name' => 'Jesús', 'branch' => 'SUC-01', 'drawer' => 'CAJA-01'],
        6 => ['name' => 'Viki', 'branch' => 'SUC-06', 'drawer' => 'CAJA-01'],
    ];

    private const OFFICES = [
        'SUC-01' => 'Oficina Kollasuyo',
        'SUC-02' => 'Oficina Garita 1',
        'SUC-03' => 'Oficina Garita 2',
        'SUC-04' => 'Oficina Cementerio',
        'SUC-06' => 'Oficina Ceja 1',
        'SUC-07' => 'Oficina Garita 3',
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'development'])) {
            throw new LogicException('La configuración de trabajadores demostrativos solo se permite en desarrollo.');
        }

        $branches = [];
        foreach (self::OFFICES as $code => $name) {
            $branches[$code] = Branch::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_active' => true],
            );
        }

        $this->retireUnmappedDemoOffice();

        $workers = [];
        foreach (self::STAFF as $number => $configuration) {
            $email = sprintf('trabajador%02d@demo.local', $number);
            $worker = User::query()->withTrashed()->firstOrNew(['email' => $email]);
            if (! $worker->exists) {
                $worker->password = Hash::make('Demo1234!');
            }
            $worker->fill(['name' => $configuration['name'], 'role' => 'trabajador', 'is_active' => true]);
            $worker->save();
            $worker->restore();
            $workers[$number] = $worker;
        }

        $adminId = User::query()->where('email', 'admin@demo.local')->value('id');
        $drawers = [];
        foreach ($branches as $code => $branch) {
            $drawerCode = $code === 'SUC-03' ? 'CAJA-01' : 'CAJA-01';
            $drawers[$code][$drawerCode] = CashDrawer::query()->updateOrCreate(
                ['branch_id' => $branch->id, 'code' => $drawerCode],
                ['name' => 'Caja principal', 'is_active' => true],
            );
        }

        $sharedOffice = $branches['SUC-03'];
        $drawers['SUC-03']['CAJA-02'] = CashDrawer::query()->updateOrCreate(
            ['branch_id' => $sharedOffice->id, 'code' => 'CAJA-02'],
            ['name' => 'Caja 02', 'is_active' => true],
        );

        foreach ($drawers as $officeDrawers) {
            foreach ($officeDrawers as $drawer) {
                $drawer->currencies()->syncWithoutDetaching([Currency::query()->whereKey('BOB')->value('code')]);
            }
        }

        $now = now();
        foreach (self::STAFF as $number => $configuration) {
            $worker = $workers[$number];
            $targetDrawer = $drawers[$configuration['branch']][$configuration['drawer']];
            $activeAssignments = CashDrawerAssignment::query()
                ->where('user_id', $worker->id)
                ->where('starts_at', '<=', $now)
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
                ->orderBy('id')
                ->get();
            $keptTargetAssignment = false;
            foreach ($activeAssignments as $assignment) {
                if ((int) $assignment->cash_drawer_id === (int) $targetDrawer->id && ! $keptTargetAssignment) {
                    $keptTargetAssignment = true;

                    continue;
                }
                $assignment->update(['ends_at' => $now]);
            }

            if (! $keptTargetAssignment) {
                CashDrawerAssignment::query()->create([
                    'cash_drawer_id' => $targetDrawer->id,
                    'user_id' => $worker->id,
                    'starts_at' => $now,
                    'assigned_by' => $adminId,
                ]);
            }
        }

    }

    private function retireUnmappedDemoOffice(): void
    {
        $branch = Branch::query()->where('code', 'SUC-05')->first();
        if (! $branch || ! in_array($branch->name, [
            'Sucursal Demo 05',
            'Oficina pendiente de identificar (SUC-05)',
            'Sucursal fuera de operación (SUC-05)',
        ], true)) {
            return;
        }

        $branch->update(['name' => 'Sucursal fuera de operación (SUC-05)', 'is_active' => false]);
        $branch->cashDrawers()->update(['is_active' => false]);
    }
}
