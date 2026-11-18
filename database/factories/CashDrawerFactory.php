<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\CashDrawer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CashDrawer> */
class CashDrawerFactory extends Factory
{
    protected $model = CashDrawer::class;

    public function definition(): array
    {
        return ['branch_id' => Branch::factory(), 'code' => 'CAJA-01', 'name' => 'Caja principal', 'is_active' => true];
    }
}
