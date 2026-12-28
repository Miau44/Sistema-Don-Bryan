<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\CashMovement;
use App\Models\Branch;
use App\Models\User;
use App\Services\CashMovementService;
use App\Services\CashClosureService;
use App\Services\CashReceiptService;
use App\Services\CashReceiptPaymentService;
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
            ->assertSee('Resumen de adquisiciones y control de efectivo')
            ->assertSee('Adquisiciones de oro')
            ->assertSee('Efectivo disponible en cajas')
            ->assertDontSee('Capital operativo total')
            ->assertDontSee('Inventario de oro fino')
            ->assertDontSee('Distribución del capital operativo')
            ->assertSee('6</strong> sucursales activas', false)
            ->assertSee('Evolución diaria de las compras');

        $this->actingAs($admin)
            ->get(route('dashboard', ['dashboard_fragment' => 1, 'purchase_days' => 15, 'period' => 'last30']))
            ->assertOk()
            ->assertSee('Oro fino adquirido')
            ->assertSee('Últimos 15 días')
            ->assertSee('Últimos 30 días')
            ->assertDontSee('Actividad reciente');

        $this->actingAs($worker)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Panel principal')
            ->assertDontSee('Control de inversiones en oro')
            ->assertDontSee('Resumen financiero por sucursal');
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
        $this->assertSame('97.647059', $summary['lifetime']['weighted_purity']);
        $this->assertSame('1000.000000', $summary['lifetime']['weighted_price']);
        $this->assertSame('17000.00', $summary['lifetime']['amount']);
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
        $this->assertSame('1', \App\Services\MoneyAmount::localizedRoundedDecimal('1.499999', 0));
        $this->assertSame('2', \App\Services\MoneyAmount::localizedRoundedDecimal('1.500000', 0));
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
        $knownBranch = collect($summary['period_rows'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');

        $this->assertFalse($summary['cash_complete']);
        $this->assertNull($summary['cash_available']);
        $this->assertSame('50000.00', $summary['cash_available_known_subtotal']);
        $this->assertSame(1, $summary['cash_known_branch_count']);
        $this->assertSame('50000.00', $knownBranch['cash_available']);
        $this->assertNotEmpty($summary['cash_missing_details']);
        $missingOffice = collect($summary['cash_missing_details'])->firstWhere('branch', 'Oficina Kollasuyo');
        $this->assertSame('Caja principal', $missingOffice['drawer']);
        $this->assertStringContainsString('No hay jornadas registradas', $missingOffice['reason']);

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Subtotal parcial de 1 de 7 cajas')
            ->assertSee('Ver cajas sin saldo verificable')
            ->assertSee('No hay jornadas registradas ni un saldo inicial o conteo anterior verificable.');
    }

    public function test_drawer_without_a_verifiable_balance_still_shows_its_period_income_and_expense(): void
    {
        $now = Carbon::now('America/La_Paz')->setTime(10, 0);
        $this->travelTo($now);
        $this->seed(DatabaseSeeder::class);

        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $branch = $drawer->branch;
        $session = CashSession::query()->create([
            'uuid' => (string) Str::uuid(),
            'cash_drawer_id' => $drawer->id,
            'branch_code_snapshot' => $branch->code,
            'branch_name_snapshot' => $branch->name,
            'cash_drawer_code_snapshot' => $drawer->code,
            'cash_drawer_name_snapshot' => $drawer->name,
            'user_id' => $worker->id,
            'work_date' => $now->toDateString(),
            'status' => 'open',
            'opening_idempotency_key' => (string) Str::uuid(),
            'opened_at' => $now,
        ]);
        foreach ([['income', '1200'], ['expense', '300']] as [$direction, $amount]) {
            CashMovement::query()->create([
                'cash_session_id' => $session->id,
                'currency_code' => 'BOB',
                'direction' => $direction,
                'amount' => $amount,
                'concept' => 'Movimiento legado sin saldo inicial',
                'idempotency_key' => (string) Str::uuid(),
                'occurred_at' => $now,
                'created_by' => $worker->id,
            ]);
        }

        $summary = app(ManagementDashboardService::class)->summary(7);
        $row = collect($summary['period_rows'])->first(fn (array $branchRow): bool => $branchRow['branch']->id === $branch->id);
        $drawerDetail = collect($row['cash_details'])->first(fn (array $detail): bool => $detail['drawer']->id === $drawer->id);

        $this->assertNull($row['cash_available']);
        $this->assertSame('1200.00', $drawerDetail['period_income']);
        $this->assertSame('300.00', $drawerDetail['period_expense']);

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Movimientos del período: ingresos Bs 1.200 · egresos Bs 300');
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
        $branchBeforeMovement = collect($beforeMovement['period_rows'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');
        $this->assertSame('48000.00', $branchBeforeMovement['cash_available']);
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
        $branchAfterMovement = collect($afterMovement['period_rows'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');
        $this->assertSame('48000.00', $branchAfterMovement['cash_available']);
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
        $origin = collect($summary['period_rows'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');

        $this->assertSame('48000.00', $origin['cash_available']);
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

    public function test_latest_historical_close_is_used_even_when_the_box_has_no_open_session_today(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz')->setTime(10, 0));
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        app(CashMovementService::class)->record($session, $worker, 'income', '3000', 'BOB', 'Ingreso de caja', null, (string) Str::uuid());
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '53000'], null, (string) Str::uuid(), null);

        $summary = app(ManagementDashboardService::class)->summary(7);
        $branch = collect($summary['period_rows'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');

        $this->assertSame('53000.00', $branch['cash_available']);
        $this->assertSame('Conteo de cierre del '.$session->work_date->format('d/m/Y'), $branch['cash_details'][0]['source']);
    }

    public function test_new_opening_replaces_the_old_close_and_its_movements_are_applied_once(): void
    {
        $firstDay = Carbon::now('America/La_Paz')->subDay()->setTime(10, 0);
        $this->travelTo($firstDay);
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $first = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        app(CashMovementService::class)->record($first, $worker, 'income', '3000', 'BOB', 'Ingreso', null, (string) Str::uuid());
        app(CashClosureService::class)->close($first, $worker, ['BOB' => '53000'], null, (string) Str::uuid(), null);

        $this->travelTo($firstDay->copy()->addDay());
        $second = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '54000', 'Ajuste verificado al saldo anterior.');
        app(CashMovementService::class)->record($second, $worker, 'expense', '2000', 'BOB', 'Egreso', null, (string) Str::uuid());

        $summary = app(ManagementDashboardService::class)->summary(7);
        $branch = collect($summary['period_rows'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');

        $this->assertSame('52000.00', $branch['cash_available']);
        $this->assertStringContainsString('Apertura del', $branch['cash_details'][0]['source']);
    }

    public function test_pending_receipt_is_not_subtracted_from_cash_and_abono_is_counted_once(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz')->setTime(10, 0));
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        $this->createReceipt($worker, $session, [
            ['material' => 'pepa', 'weight_grams' => '10', 'gold_purity' => '98', 'price_per_gram' => '1000'],
        ]);
        $receipt = $session->receipts()->firstOrFail();
        app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '2000', (string) Str::uuid());

        $summary = app(ManagementDashboardService::class)->summary(7);
        $branch = collect($summary['period_rows'])->first(fn (array $row): bool => $row['branch']->code === 'SUC-02');

        $this->assertSame('48000.00', $branch['cash_available']);
        $this->assertSame('10000.00', $summary['lifetime']['amount']);
        $this->assertSame('2000.00', $summary['payments']['lifetime']);
        $this->assertSame('8000.00', $summary['pending_amount']);
    }

    public function test_edited_receipt_uses_only_its_current_total_and_keeps_adjustment_separate(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz')->setTime(10, 0));
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        app(CashReceiptService::class)->create($session, $worker, [
            'operation_type' => 'purchase',
            'currency_code' => 'BOB',
            'customer_name' => 'Cliente de prueba',
            'material_origin' => 'Murillo, La Paz',
            'items' => [
                ['material' => 'pepa', 'weight_grams' => '10', 'gold_purity' => '98', 'price_per_gram' => '1000'],
            ],
            'payment_option' => 'full',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $receipt = $session->receipts()->firstOrFail();
        app(CashReceiptService::class)->edit($receipt, $session, $worker, [
            'client_id' => null,
            'material_origin' => $receipt->material_origin,
            'items' => [
                ['material' => 'pepa', 'weight_grams' => '10', 'gold_purity' => '98', 'price_per_gram' => '1000'],
            ],
            'amount_added' => '50',
            'reason' => 'Compensación por espera',
            'payment_option' => 'none',
            'financial_confirmation' => '1',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $receipt->refresh();
        $this->assertSame('10050.00', $receipt->subtotal);
        $this->assertSame('10050.00', $receipt->cancelled_total);
        $this->assertSame('10050.00', $receipt->payments()->firstOrFail()->amount);
        $this->assertSame('10050.00', $session->movements()->where('source_type', 'receipt')->firstOrFail()->amount);
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(1, $session->movements()->where('source_type', 'receipt')->count());

        $summary = app(ManagementDashboardService::class)->summary(7);

        $this->assertSame('10050.00', $summary['lifetime']['amount']);
        $this->assertSame('10000.00', \App\Services\MoneyAmount::fromCents($summary['lifetime']['base_amount_cents']));
        $this->assertSame('50.00', \App\Services\MoneyAmount::fromCents($summary['lifetime']['amount_cents'] - $summary['lifetime']['base_amount_cents']));
        $this->assertSame(1, $summary['lifetime']['count']);
    }

    public function test_period_and_branch_filters_apply_to_financial_table_and_chart_data(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz')->setTime(10, 0));
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        $this->createReceipt($worker, $session, [
            ['material' => 'pepa', 'weight_grams' => '10', 'gold_purity' => '98', 'price_per_gram' => '1000'],
        ]);

        $summary = app(ManagementDashboardService::class)->summary(7, [
            'period' => 'today',
            'branch_id' => $drawer->branch_id,
        ]);

        $this->assertSame('today', $summary['filters']['period']);
        $this->assertCount(1, $summary['period_rows']);
        $this->assertSame('SUC-02', $summary['period_rows'][0]['branch']->code);
        $this->assertSame('10000.00', $summary['period_totals']['acquisition_amount']);
        $this->assertSame('10.000000', $summary['period_totals']['gross_weight']);
    }

    public function test_cashflow_separates_purchase_payments_and_internal_transfers_from_external_movements(): void
    {
        $this->travelTo(Carbon::now('America/La_Paz')->setTime(10, 0));
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '50000');
        app(CashMovementService::class)->record($session, $worker, 'income', '1000', 'BOB', 'Ingreso externo', null, (string) Str::uuid());
        app(CashMovementService::class)->record($session, $worker, 'expense', '500', 'BOB', 'Gasto de operación', null, (string) Str::uuid());
        $this->createReceipt($worker, $session, [
            ['material' => 'pepa', 'weight_grams' => '2', 'gold_purity' => '98', 'price_per_gram' => '1000'],
        ]);
        $receipt = $session->receipts()->firstOrFail();
        app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '500', (string) Str::uuid());
        $destination = Branch::query()->where('code', 'SUC-01')->firstOrFail();
        app(CashTransferService::class)->declare(
            $session,
            $worker,
            'send',
            (int) $destination->id,
            '1000',
            'FLOW-TEST-001',
            (string) Str::uuid(),
            $destination->name,
        );
        app(CashMovementService::class)->record(
            $session,
            $worker,
            'expense',
            '1000',
            'BOB',
            'Traslado entre sucursales',
            'FLOW-TEST-001',
            (string) Str::uuid(),
            movementReason: 'branch_send',
            sentBranchName: $destination->name,
            counterpartyBranchId: (int) $destination->id,
        );

        $summary = app(ManagementDashboardService::class)->summary(7);

        $this->assertSame(100000, $summary['cash_flow_today']['income_cents']);
        $this->assertSame(50000, $summary['cash_flow_today']['expense_cents']);
        $this->assertSame('500.00', $summary['payments']['today']);
        $this->assertSame('1000.00', $summary['period_totals']['transfers_sent']);
        $this->assertSame('1000.00', $summary['transit_amount']);
    }

    /** @param array<int, array<string, string>> $items */
    private function createReceipt(User $worker, CashSession $session, array $items): void
    {
        app(CashReceiptService::class)->create($session, $worker, [
            'operation_type' => 'purchase',
            'currency_code' => 'BOB',
            'customer_name' => 'Cliente de prueba',
            'material_origin' => 'Murillo, La Paz',
            'items' => $items,
            'payment_option' => 'none',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }
}
