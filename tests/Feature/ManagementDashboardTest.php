<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Branch;
use App\Models\User;
use App\Services\CashMovementService;
use App\Services\CashReceiptService;
use App\Services\CashSessionService;
use App\Services\CashTransferService;
use App\Services\ManagementDashboardService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManagementDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_dashboard_is_limited_to_the_administrator_and_updates_by_fragment(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Control de inversiones en oro')
            ->assertSee('Resumen consolidado de las sucursales')
            ->assertSee('Información no disponible')
            ->assertSee('6</strong> sucursales activas', false)
            ->assertSee('Capital operativo total');

        $this->actingAs($admin)
            ->get(route('dashboard', ['dashboard_fragment' => 1, 'purchase_days' => 15]))
            ->assertOk()
            ->assertSee('Oro fino comprado por día')
            ->assertSee('Últimos 15 días')
            ->assertDontSee('Actividad reciente');

        $this->actingAs($worker)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Panel principal')
            ->assertDontSee('Control de inversiones en oro')
            ->assertDontSee('Distribución del capital por sucursal');
    }

    public function test_dashboard_calculates_fine_gold_and_periods_from_confirmed_receipts(): void
    {
        $initialTime = Carbon::now('America/La_Paz');
        $this->travelTo($initialTime->copy()->subDay()->setTime(12, 0));
        $this->seed(DatabaseSeeder::class);

        $yesterdayWorker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $yesterdayDrawer = $yesterdayWorker->assignedCashDrawers()->firstOrFail();
        $yesterdaySession = app(CashSessionService::class)->open($yesterdayWorker, $yesterdayDrawer->id, (string) Str::uuid(), '50000');
        $this->createReceipt($yesterdayWorker, $yesterdaySession, [
            ['material' => 'asogue', 'weight_grams' => '5', 'gold_purity' => '96', 'price_per_gram' => '1000'],
        ]);

        $this->travelTo($initialTime);
        $todayWorker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $todayDrawer = $todayWorker->assignedCashDrawers()->firstOrFail();
        $todaySession = app(CashSessionService::class)->open($todayWorker, $todayDrawer->id, (string) Str::uuid(), '100000');
        $this->createReceipt($todayWorker, $todaySession, [
            ['material' => 'pepa', 'weight_grams' => '10', 'gold_purity' => '98', 'price_per_gram' => '1000'],
            ['material' => 'fundido', 'weight_grams' => '2', 'gold_purity' => '100', 'price_per_gram' => '1000'],
        ]);

        $summary = app(ManagementDashboardService::class)->summary(7);

        $this->assertSame(6, $summary['active_branch_count']);
        $this->assertSame($summary['current_date']->toDateString(), $todaySession->work_date->toDateString());
        $this->assertSame('12000.00', $summary['today']['amount']);
        $this->assertSame('11.800000', $summary['today']['fine_weight']);
        $this->assertSame('12.000000', $summary['today']['gross_weight']);
        $this->assertSame(1, $summary['today']['count']);
        $this->assertSame('5000.00', $summary['yesterday']['amount']);
        $this->assertSame('4.800000', $summary['yesterday']['fine_weight']);
        $this->assertSame('17000.00', $summary['month']['amount']);
        $this->assertCount(7, $summary['history']);
        $this->assertSame(0, $summary['history'][0]['count']);
        $this->assertFalse($summary['inventory_cost_available']);
        $this->assertFalse($summary['fine_inventory_available']);
        $this->assertNull($summary['cash_available']);
    }

    public function test_declared_transfer_is_not_deducted_twice_after_manual_movement(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz'));
        $this->seed(DatabaseSeeder::class);

        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        $destination = Branch::query()->where('code', 'SUC-01')->firstOrFail();
        app(CashTransferService::class)->declare(
            $session,
            $worker,
            'send',
            (int) $destination->id,
            '2000',
            'REF-TEST-001',
            (string) Str::uuid(),
            $destination->name,
        );

        $dashboard = app(ManagementDashboardService::class);
        $beforeMovement = $dashboard->summary(7);
        $branchBeforeMovement = collect($beforeMovement['branches'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');
        $this->assertSame('48000.00', $branchBeforeMovement['available']);
        $this->assertSame('2000.00', $beforeMovement['transit_amount']);

        app(CashMovementService::class)->record(
            $session,
            $worker,
            'expense',
            '2000',
            'BOB',
            'Traslado declarado',
            'REF-TEST-001',
            (string) Str::uuid(),
            movementReason: 'branch_send',
            sentBranchName: $destination->name,
            counterpartyBranchId: (int) $destination->id,
        );

        $afterMovement = $dashboard->summary(7);
        $branchAfterMovement = collect($afterMovement['branches'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');
        $this->assertSame('48000.00', $branchAfterMovement['available']);
        $this->assertSame('2000.00', $afterMovement['transit_amount']);
    }

    /** @param array<int, array<string, string>> $items */
    private function createReceipt(User $worker, CashSession $session, array $items): void
    {
        app(CashReceiptService::class)->create($session, $worker, [
            'operation_type' => 'purchase',
            'currency_code' => 'BOB',
            'customer_name' => 'Cliente de prueba',
            'origin' => '',
            'items' => $items,
            'payment_option' => 'none',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }
}
