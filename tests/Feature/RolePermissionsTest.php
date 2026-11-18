<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_configured_role_can_access_only_its_granted_admin_area(): void
    {
        $this->seed(RoleSeeder::class);
        Role::query()->create([
            'code' => 'supervisor',
            'name' => 'Supervisor de prueba',
            'permissions' => ['usuarios.administrar'],
            'requires_cash_assignment' => false,
            'is_system' => false,
            'is_active' => true,
        ]);
        $user = User::factory()->create(['role' => 'supervisor']);

        $this->actingAs($user)->get(route('staff.index'))->assertOk();
        $this->get(route('branches.create'))->assertForbidden();
    }

    public function test_user_manager_cannot_promote_a_user_to_administrator(): void
    {
        $this->seed(RoleSeeder::class);
        Role::query()->create([
            'code' => 'supervisor',
            'name' => 'Supervisor de prueba',
            'permissions' => ['usuarios.administrar'],
            'requires_cash_assignment' => false,
            'is_system' => false,
            'is_active' => true,
        ]);
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $this->actingAs($supervisor)->post(route('staff.store'), [
            'name' => 'Cuenta elevada',
            'email' => 'elevated@example.test',
            'role' => 'administrador',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'elevated@example.test']);
    }

    public function test_user_manager_cannot_change_or_disable_an_administrator(): void
    {
        $this->seed(RoleSeeder::class);
        Role::query()->create([
            'code' => 'supervisor',
            'name' => 'Supervisor de prueba',
            'permissions' => ['usuarios.administrar'],
            'requires_cash_assignment' => false,
            'is_system' => false,
            'is_active' => true,
        ]);
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $admin = User::factory()->administrator()->create();

        $this->actingAs($supervisor)->put(route('staff.update', $admin), [
            'name' => 'Cuenta alterada',
            'email' => 'changed-admin@example.test',
            'role' => 'administrador',
            'password' => '',
            'password_confirmation' => '',
        ])->assertForbidden();

        $this->patch(route('staff.toggle', $admin), ['reason' => 'Intento no autorizado'])
            ->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'email' => $admin->email, 'is_active' => true]);
    }

    public function test_administrator_can_create_a_worker_and_assign_a_cash_drawer(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $drawerId = CashDrawer::query()->value('id');

        $this->actingAs($admin)->post(route('staff.store'), [
            'name' => 'Trabajador creado en prueba',
            'email' => 'new-worker@example.test',
            'role' => 'trabajador',
            'cash_drawer_id' => $drawerId,
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
        ])->assertRedirect(route('staff.index'));

        $this->assertDatabaseHas('users', ['email' => 'new-worker@example.test', 'role' => 'trabajador']);
        $this->assertDatabaseHas('cash_drawer_assignments', ['cash_drawer_id' => $drawerId, 'user_id' => User::query()->where('email', 'new-worker@example.test')->value('id'), 'ends_at' => null]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'usuario_creado',
            'entity_type' => User::class,
        ]);
    }

    public function test_administrator_can_create_stage_zero_configuration_records(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $branch = Branch::query()->firstOrFail();

        $this->actingAs($admin)->post(route('branches.store'), [
            'code' => 'SUC-NEW',
            'name' => 'Sucursal de prueba',
            'address' => 'Dirección ficticia',
        ])->assertRedirect(route('branches.index'));

        $this->post(route('cash-drawers.store'), [
            'branch_id' => $branch->id,
            'code' => 'CAJA-TEST',
            'name' => 'Caja de prueba',
            'currencies' => ['BOB', 'USD'],
        ])->assertRedirect(route('cash-drawers.index'));

        $this->post(route('roles.store'), [
            'code' => 'auditor_demo',
            'name' => 'Auditor de prueba',
            'permissions' => ['auditoria.ver'],
        ])->assertRedirect();

        $this->post(route('operation-types.store'), [
            'code' => 'CONTROL_DEMO',
            'name' => 'Control de prueba',
            'scope' => 'global',
        ])->assertRedirect();

        $this->assertDatabaseHas('branches', ['code' => 'SUC-NEW']);
        $this->assertDatabaseHas('cash_drawers', ['branch_id' => $branch->id, 'code' => 'CAJA-TEST']);
        $this->assertDatabaseHas('roles', ['code' => 'auditor_demo']);
        $this->assertDatabaseHas('operation_types', ['code' => 'CONTROL_DEMO']);
    }

    public function test_disabled_user_cannot_continue_using_an_authenticated_session(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_administrator_can_open_stage_zero_management_screens(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();

        $this->actingAs($admin);
        foreach ([
            'dashboard',
            'branches.index',
            'branches.create',
            'cash-drawers.index',
            'cash-drawers.create',
            'staff.index',
            'staff.create',
            'audit.index',
            'operation-types.index',
            'roles.index',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }
    }
}
