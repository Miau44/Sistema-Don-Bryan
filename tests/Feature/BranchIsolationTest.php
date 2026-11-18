<?php

namespace Tests\Feature;

use App\Livewire\BranchDirectory;
use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashDrawerAssignment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BranchIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_only_lists_and_opens_assigned_branch(): void
    {
        [$worker, $ownBranch] = $this->workerWithBranch('worker-a@example.test');
        $otherBranch = Branch::factory()->create(['code' => 'SUC-OTHER']);
        $siblingDrawer = CashDrawer::factory()->create(['branch_id' => $ownBranch->id, 'code' => 'CAJA-PRIVADA']);

        $this->actingAs($worker)->get(route('branches.index'))
            ->assertOk()->assertSee($ownBranch->name)->assertDontSee($otherBranch->name);

        $this->get(route('branches.show', $ownBranch))->assertOk();
        $this->get(route('branches.show', $otherBranch))->assertForbidden();
        $this->get(route('cash-drawers.index'))->assertOk()->assertDontSee($siblingDrawer->code);
        $this->get(route('cash-drawers.show', $siblingDrawer))->assertForbidden();
    }

    public function test_administrator_can_view_all_branches(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->administrator()->create();
        $branch = Branch::factory()->create(['code' => 'SUC-ADMIN']);

        $this->actingAs($admin)->get(route('branches.index'))
            ->assertOk()->assertSee($branch->name);
    }

    public function test_worker_cannot_open_admin_user_management(): void
    {
        [$worker] = $this->workerWithBranch('worker-c@example.test');

        $this->actingAs($worker)->get(route('staff.index'))->assertForbidden();
    }

    public function test_livewire_branch_directory_only_returns_assigned_branches(): void
    {
        [$worker, $ownBranch] = $this->workerWithBranch('worker-livewire@example.test');
        $otherBranch = Branch::factory()->create(['code' => 'SUC-LIVEWIRE-OTHER']);

        Livewire::actingAs($worker)->test(BranchDirectory::class)
            ->assertSee($ownBranch->name)
            ->assertDontSee($otherBranch->name);
    }

    public function test_expired_assignment_does_not_grant_branch_access(): void
    {
        [$worker] = $this->workerWithBranch('worker-expired@example.test');
        $formerBranch = Branch::factory()->create(['code' => 'SUC-FORMER']);
        $formerDrawer = CashDrawer::factory()->create(['branch_id' => $formerBranch->id]);
        CashDrawerAssignment::query()->create([
            'cash_drawer_id' => $formerDrawer->id,
            'user_id' => $worker->id,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
            'assigned_by' => null,
        ]);

        $this->actingAs($worker)->get(route('branches.show', $formerBranch))->assertForbidden();
    }

    /** @return array{User, Branch} */
    private function workerWithBranch(string $email): array
    {
        $this->seed(RoleSeeder::class);
        $branch = Branch::factory()->create();
        $drawer = CashDrawer::factory()->create(['branch_id' => $branch->id]);
        $worker = User::factory()->create(['email' => $email]);
        CashDrawerAssignment::query()->create([
            'cash_drawer_id' => $drawer->id,
            'user_id' => $worker->id,
            'starts_at' => now()->subDay(),
            'assigned_by' => null,
        ]);

        return [$worker, $branch];
    }
}
