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
            ->assertSee('Sin datos verificados')
            ->assertSee('Capital operativo total: —')
            ->assertSee('la suma de cifras visibles puede diferir')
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
        $this->assertSame('17000.00', $summary['lifetime']['amount']);
        $this->assertSame(2, $summary['lifetime']['count']);
        $this->assertSame('17.000000', $summary['lifetime']['gross_weight']);
        $this->assertSame('16.600000', $summary['lifetime']['fine_weight']);
        $this->assertCount(7, $summary['history']);
        $this->assertSame(0, $summary['history'][0]['count']);
        $this->assertFalse($summary['inventory_cost_available']);
        $this->assertFalse($summary['fine_inventory_available']);
        $this->assertNull($summary['cash_available']);

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bs 12.000')
            ->assertSee('Bs 17.000')
            ->assertDontSee('Bs 12.000,00')
            ->assertSee('11,80 g')
            ->assertSee('16,60 g');
    }

    public function test_admin_money_display_uses_whole_bolivianos_without_changing_stored_precision(): void
    {
        $expected = [
            '0.00' => '0',
            '500.00' => '500',
            '12000.00' => '12.000',
            '3320560.00' => '3.320.560',
            '15250000.00' => '15.250.000',
        ];

        foreach ($expected as $storedAmount => $displayAmount) {
            $this->assertSame($displayAmount, \App\Services\MoneyAmount::localized($storedAmount));
        }

        $storedAmount = '1234.50';
        $this->assertSame('1.235', \App\Services\MoneyAmount::localized($storedAmount));
        $this->assertSame('1234.50', $storedAmount);
        $this->assertSame('1,234567', \App\Services\MoneyAmount::localizedDecimal('1.234567', 2, 6));
        $this->assertSame('1', \App\Services\MoneyAmount::localized('1.00'));
        $this->assertSame('1', \App\Services\MoneyAmount::localized('0.50'));
        $visibleItems = array_sum(array_map(
            fn (string $amount): int => (int) str_replace('.', '', \App\Services\MoneyAmount::localized($amount)),
            ['0.50', '0.50'],
        ));
        $visibleTotal = (int) str_replace('.', '', \App\Services\MoneyAmount::localized('1.00'));
        $this->assertSame(2, $visibleItems);
        $this->assertSame(1, $visibleTotal);
        $this->assertNotSame($visibleItems, $visibleTotal);
    }

    public function test_dashboard_shows_known_cash_subtotal_and_identifies_missing_drawers(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz'));
        $this->seed(DatabaseSeeder::class);

        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');

        $summary = app(ManagementDashboardService::class)->summary(7);
        $knownBranch = collect($summary['branches'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');

        $this->assertFalse($summary['cash_complete']);
        $this->assertNull($summary['cash_available']);
        $this->assertSame('50000.00', $summary['cash_available_known_subtotal']);
        $this->assertSame(1, $summary['cash_verified_branch_count']);
        $this->assertSame('50000.00', $knownBranch['available']);
        $this->assertNotEmpty($summary['missing_cash_details']);
        $missingOffice = collect($summary['missing_cash_details'])->firstWhere('branch', 'Oficina Kollasuyo');
        $this->assertSame('Caja principal', $missingOffice['drawer']);
        $this->assertStringContainsString('No tiene jornadas registradas', $missingOffice['reason']);

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Subtotal conocido de 1 de 6 sucursales')
            ->assertSee('Ver cajas pendientes de verificación')
            ->assertSee('No tiene jornadas registradas; falta un saldo inicial verificable.');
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

    public function test_unmatched_manual_branch_send_is_counted_as_transit_once(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz'));
        $this->seed(DatabaseSeeder::class);

        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        $destination = Branch::query()->where('code', 'SUC-01')->firstOrFail();

        app(CashMovementService::class)->record(
            $session,
            $worker,
            'expense',
            '2000',
            'BOB',
            'Traslado manual sin recepción confirmada',
            'REF-MANUAL-001',
            (string) Str::uuid(),
            movementReason: 'branch_send',
            sentBranchName: $destination->name,
            counterpartyBranchId: (int) $destination->id,
        );

        $summary = app(ManagementDashboardService::class)->summary(7);
        $origin = collect($summary['branches'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');

        $this->assertSame('48000.00', $origin['available']);
        $this->assertSame('48000.00', $summary['cash_available_known_subtotal']);
        $this->assertSame('2000.00', $summary['transit_amount']);
        $this->assertSame(1, $summary['transit_count']);
    }

    public function test_completed_internal_transfer_stops_counting_as_transit_and_does_not_reduce_cash_twice(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz'));
        $this->seed(DatabaseSeeder::class);

        $sender = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $senderDrawer = $sender->assignedCashDrawers()->firstOrFail();
        $senderSession = app(CashSessionService::class)->open($sender, $senderDrawer->id, (string) Str::uuid(), '50000');
        $senderBranch = $senderDrawer->branch;

        $receiver = User::query()->where('email', 'trabajador05@demo.local')->firstOrFail();
        $receiverDrawer = $receiver->assignedCashDrawers()->firstOrFail();
        $receiverSession = app(CashSessionService::class)->open($receiver, $receiverDrawer->id, (string) Str::uuid(), '40000');
        $receiverBranch = $receiverDrawer->branch;

        $transfers = app(CashTransferService::class);
        $send = $transfers->declare($senderSession, $sender, 'send', (int) $receiverBranch->id, '2000', 'REF-APPROVE-001', (string) Str::uuid(), $receiverBranch->name);
        $transfers->declare($receiverSession, $receiver, 'receive', (int) $senderBranch->id, '2000', 'REF-APPROVE-001', (string) Str::uuid(), $senderBranch->name);

        $beforeApproval = app(ManagementDashboardService::class)->summary(7);
        $this->assertSame('2000.00', $beforeApproval['transit_amount']);
        $this->assertSame('88000.00', $beforeApproval['cash_available_known_subtotal']);

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $transfers->approve($send, $admin);

        $afterApproval = app(ManagementDashboardService::class)->summary(7);
        $this->assertSame('0.00', $afterApproval['transit_amount']);
        $this->assertSame('90000.00', $afterApproval['cash_available_known_subtotal']);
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
