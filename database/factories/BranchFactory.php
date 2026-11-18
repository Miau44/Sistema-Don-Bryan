<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Branch> */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->bothify('SUC-###'));

        return ['code' => $code, 'name' => 'Sucursal '.$code, 'address' => null, 'is_active' => true];
    }
}
