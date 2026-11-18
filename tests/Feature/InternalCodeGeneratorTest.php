<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\InternalIdentifier;
use App\Models\OperationType;
use App\Services\InternalCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalCodeGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_internal_identifiers_increment_and_remain_unique(): void
    {
        $type = OperationType::query()->create(['code' => 'CONTROL', 'name' => 'Control interno', 'scope' => 'global', 'is_system' => true, 'is_active' => true]);
        $generator = app(InternalCodeGenerator::class);

        $first = $generator->next($type, year: 2026);
        $second = $generator->next($type, year: 2026);

        $this->assertNotSame($first->code, $second->code);
        $this->assertSame(1, $first->sequence_number);
        $this->assertSame(2, $second->sequence_number);
        $this->assertSame(2, InternalIdentifier::query()->count());
    }

    public function test_branch_scoped_series_are_independent(): void
    {
        $type = OperationType::query()->create(['code' => 'SUCURSAL', 'name' => 'Registro por sucursal', 'scope' => 'branch', 'is_system' => true, 'is_active' => true]);
        $branchA = Branch::factory()->create(['code' => 'SUC-101']);
        $branchB = Branch::factory()->create(['code' => 'SUC-102']);
        $generator = app(InternalCodeGenerator::class);

        $a = $generator->next($type, $branchA, 2026);
        $b = $generator->next($type, $branchB, 2026);

        $this->assertSame(1, $a->sequence_number);
        $this->assertSame(1, $b->sequence_number);
        $this->assertNotSame($a->code, $b->code);
    }

    public function test_branch_codes_with_same_normalized_text_still_generate_unique_identifiers(): void
    {
        $type = OperationType::query()->create(['code' => 'SUCURSAL', 'name' => 'Registro por sucursal', 'scope' => 'branch', 'is_system' => true, 'is_active' => true]);
        $branchWithDash = Branch::factory()->create(['code' => 'SUC-A1']);
        $branchWithoutDash = Branch::factory()->create(['code' => 'SUCA1']);
        $generator = app(InternalCodeGenerator::class);

        $first = $generator->next($type, $branchWithDash, 2026);
        $second = $generator->next($type, $branchWithoutDash, 2026);

        $this->assertNotSame($first->code, $second->code);
    }
}
