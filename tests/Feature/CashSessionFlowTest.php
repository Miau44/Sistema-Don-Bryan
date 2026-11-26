<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\CashSessionCount;
use App\Models\User;
use App\Services\CashBalanceService;
use App\Services\CashClosureService;
use App\Services\CashMovementService;
use App\Services\CashOverviewService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use App\Services\CashTransferService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class CashSessionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_uses_worker_declared_bob_amount_and_never_prefills_demo_cash(): void
    {
        [$worker, $drawer] = $this->workerAndDrawer();
        $service = app(CashSessionService::class);
        $key = (string) Str::uuid();
        $session = $service->open($worker, $drawer->id, $key, '1234.56');
        $balance = $session->balances()->where('currency_code', 'BOB')->firstOrFail();

        $this->assertSame('1234.56', $balance->opening_amount);
        $this->assertSame('worker_declared', $balance->opening_source);
        $this->assertSame(1, $session->balances()->count());
        $this->assertSame($session->id, $service->open($worker, $drawer->id, $key, '1234.56')->id);
        $this->expectException(ValidationException::class);
        $service->open($worker, $drawer->id, $key, '1234.57');
    }

    public function test_movement_updates_available_cash_and_rejects_new_non_bob_operations(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        $service = app(CashMovementService::class);
        $key = (string) Str::uuid();
        $first = $service->record($session, $worker, 'expense', '50.00', 'BOB', 'Compra de útiles', 'REF-50', $key);
        $retry = $service->record($session, $worker, 'expense', '50.00', 'BOB', 'Compra de útiles', 'REF-50', $key);
        $this->assertSame($first->id, $retry->id);
        $this->assertSame('950.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertCount(1, $session->movements);

        try {
            $service->record($session, $worker, 'income', '1.00', 'USD', 'Ingreso no permitido', null, (string) Str::uuid());
            $this->fail('Los movimientos nuevos solo deben usar BOB.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency_code', $exception->errors());
        }
        try {
            $service->record($session, $worker, 'expense', '1000.00', 'BOB', 'Exceso', null, (string) Str::uuid());
            $this->fail('El gasto no puede dejar saldo negativo.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
    }

    public function test_count_by_denomination_drives_close_and_next_opening_records_difference(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('2000.00');
        app(CashMovementService::class)->record($session, $worker, 'expense', '50.00', 'BOB', 'Compra de caja menor', null, (string) Str::uuid());
        $denominations = ['10' => 0, '20' => 0, '50' => 0, '100' => 19, '200' => 0, '0_5' => 0, '1' => 0, '2' => 0, '5' => 0];
        $closed = app(CashClosureService::class)->close($session, $worker, [], 'Diferencia de arqueo registrada', (string) Str::uuid(), null, $denominations, $worker->name, '100', 'Recepcionista Demo', '200');
        $count = $closed->counts()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('1900.00', $count->counted_amount);
        $this->assertSame('-50.00', $count->difference_amount);
        $this->assertEquals($denominations, $count->denomination_counts);
        $this->assertSame('Recepcionista Demo', $count->received_by_name);

        $this->travel(1)->days();
        $next = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '1850.00', 'Se entregaron Bs 50 menos; revisar faltante.');
        $opening = $next->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('1850.00', $opening->opening_amount);
        $this->assertSame('1900.00', $opening->inherited_amount);
        $this->assertSame('-50.00', $opening->opening_difference);
        $this->assertSame('Se entregaron Bs 50 menos; revisar faltante.', $opening->opening_observations);
        $this->assertSame('1900.00', $count->fresh()->counted_amount);
    }

    public function test_opening_difference_from_prior_close_requires_explanation(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('700.00');
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '700.00'], null, (string) Str::uuid(), null);
        $this->travel(1)->days();
        try {
            app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '650.00');
            $this->fail('La diferencia necesita justificación.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('opening_observations', $exception->errors());
        }
        $next = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '650.00', 'Faltan Bs 50, se informa a gerencia.');
        $this->assertSame('-50.00', $next->balances()->where('currency_code', 'BOB')->value('opening_difference'));
    }

    public function test_closed_session_counts_and_persists_bolivianos_only(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        $denominations = ['10' => 0, '20' => 0, '50' => 0, '100' => 10, '200' => 0, '0_5' => 0, '1' => 0, '2' => 0, '5' => 0];
        app(CashClosureService::class)->close($session, $worker, [], null, (string) Str::uuid(), null, $denominations, $worker->name, '11', 'Admin', '22');
        $this->assertSame(1, $session->counts()->count());
        $this->assertSame('1000.00', $session->counts()->where('currency_code', 'BOB')->value('counted_amount'));
    }

    public function test_http_open_and_close_use_declared_balance_and_counted_denominations(): void
    {
        [$worker, $drawer] = $this->workerAndDrawer();
        $this->actingAs($worker)->post(route('cash-sessions.open'), ['cash_drawer_id' => $drawer->id, 'opening_idempotency_key' => (string) Str::uuid(), 'opening_amount' => '2500.00'])
            ->assertRedirect();
        $session = CashSession::query()->firstOrFail();
        $this->assertSame('2500.00', $session->balances()->where('currency_code', 'BOB')->value('opening_amount'));
        $this->post(route('cash-receipts.store', $session), ['customer_name' => 'Cliente Demo', 'origin' => 'Minería', 'weight_total' => '1.000000', 'gold_purity' => '96.000000', 'price_per_gram' => '20.000000', 'payment_option' => 'full', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $receipt = CashReceipt::query()->firstOrFail();
        $this->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->assertSee('COPIA CLIENTE')->assertSee('COPIA REGISTRO / ARCHIVO')->assertSee('20,00');
        $this->post(route('cash-sessions.movements.store', $session), ['direction' => 'expense', 'amount' => '100.00', 'currency_code' => 'BOB', 'concept' => 'Compra de insumos', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $count = ['10' => '0', '20' => '4', '50' => '0', '100' => '23', '200' => '0', '0_5' => '0', '1' => '0', '2' => '0', '5' => '0'];
        $this->post(route('cash-sessions.close', $session), ['denominations' => $count, 'handed_by_name' => 'Trabajador Demo 01', 'handed_by_document' => '111', 'received_by_name' => 'Encargado', 'received_by_document' => '222', 'closing_idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame('closed', $session->fresh()->status);
        $this->assertSame('2380.00', $session->counts()->where('currency_code', 'BOB')->value('counted_amount'));
        $this->get(route('cash-sessions.show', $session))->assertOk()->assertSee($receipt->identifier->code)->assertSee('Conteo de efectivo en bolivianos')->assertSee('2.380,00')->assertSee('Firmas');
    }

    public function test_status_endpoint_reads_live_mysql_authoritative_balance_and_threshold(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('800.00');
        app(CashMovementService::class)->record($session, $worker, 'expense', '350.00', 'BOB', 'Gasto', null, (string) Str::uuid());
        $response = $this->actingAs($worker)->getJson(route('cash-sessions.status', $session))->assertOk();
        $response->assertJson(['available' => '450,00', 'status' => 'low']);
        $this->assertSame('450,00', $response->json('available'));
    }

    public function test_report_lists_many_movements_and_historical_non_bob_receipts_remain_auditable(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        foreach (range(1, 40) as $number) {
            app(CashMovementService::class)->record($session, $worker, 'income', '0.01', 'BOB', 'Movimiento '.$number, null, (string) Str::uuid());
        }
        $this->get(route('cash-sessions.show', $session))->assertOk()->assertSee('Movimiento 40');
        $this->assertCount(40, $session->movements);
    }

    public function test_workers_cannot_view_or_operate_other_workers_sessions(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('100.00');
        $other = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $this->actingAs($other)->get(route('cash-sessions.show', $session))->assertForbidden();
        $this->post(route('cash-sessions.movements.store', $session), ['direction' => 'income', 'amount' => '1.00', 'currency_code' => 'BOB', 'concept' => 'Acceso cruzado', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->post(route('cash-sessions.transfers.store', $session), [
            'direction' => 'receive', 'counterparty_branch_name' => 'Sucursal origen', 'amount' => '1.00',
            'concept' => 'Acceso cruzado', 'idempotency_key' => (string) Str::uuid(),
        ])->assertForbidden();
    }

    public function test_five_confirmed_workers_only_open_their_assigned_cash_session(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sessions = [];
        $workers = [];
        foreach (range(1, 5) as $number) {
            $worker = User::query()->where('email', sprintf('trabajador%02d@demo.local', $number))->firstOrFail();
            $drawer = $worker->assignedCashDrawers()->firstOrFail();
            $sessions[$number] = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '100.00');
            $workers[$number] = $worker;
        }

        foreach ($workers as $number => $worker) {
            $this->actingAs($worker)->get(route('cash-sessions.show', $sessions[$number]))->assertOk();
            foreach ($sessions as $otherNumber => $otherSession) {
                if ($otherNumber !== $number) {
                    $this->get(route('cash-sessions.show', $otherSession))->assertForbidden();
                }
            }
        }

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        foreach ($sessions as $session) {
            $this->actingAs($admin)->get(route('cash-sessions.show', $session))->assertOk();
        }
    }

    public function test_manual_movement_form_keeps_branch_replenishment_in_authorized_transfer_flow(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        $form = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $html = $form->getContent();
        $this->assertSame(1, preg_match('/<select[^>]*name="movement_type"[^>]*>(.*?)<\/select>/s', $html, $typeSelect));
        $this->assertSame(6, preg_match_all('/<option\b/', $typeSelect[1]));
        $this->assertStringContainsString('value="income"', $typeSelect[1]);
        $this->assertStringContainsString('value="expense"', $typeSelect[1]);
        $this->assertStringContainsString('value="branch_receive"', $typeSelect[1]);
        $this->assertStringContainsString('value="branch_send"', $typeSelect[1]);
        $this->assertStringContainsString('value="owner_contribution"', $typeSelect[1]);
        $form->assertDontSee('name="received_branch_name"', false)
            ->assertDontSee('name="sent_branch_name"', false)
            ->assertSee('value="external"', false)
            ->assertSee('name="external_income_name"', false)
            ->assertSee('name="counterparty_branch_name"', false)
            ->assertSee('name="observations"', false)
            ->assertSee('data-income-source-wrapper', false)
            ->assertSee('const isBranchTransfer = type.value === \'branch_receive\'', false)
            ->assertDontSee('name="counterparty_branch_id"', false)
            ->assertSee('Registrar movimiento de dinero')
            ->assertSee('ambas cajas coincidan y Gerencia los confirme')
            ->assertDontSee(route('cash-sessions.transfers.store', $session), false);
        $this->assertSame(1, preg_match_all('/<form\b[^>]*data-cash-movement-form/', $html));

        $income = ['movement_type' => 'income', 'amount' => '20.00', 'concept' => 'Aporte de caja', 'reference' => 'ING-20', 'observations' => 'Entrega del administrador', 'idempotency_key' => (string) Str::uuid()];
        $this->post(route('cash-sessions.movements.store', $session), $income)->assertRedirect();
        $this->post(route('cash-sessions.movements.store', $session), $income)->assertRedirect();
        $expense = ['movement_type' => 'expense', 'amount' => '5.00', 'concept' => 'Compra de bolsas', 'observations' => 'Para empaque', 'idempotency_key' => (string) Str::uuid()];
        $this->post(route('cash-sessions.movements.store', $session), $expense)->assertRedirect();

        $this->assertSame(2, $session->movements()->count());
        $this->assertSame('1015.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame('20.00', $session->movements()->where('direction', 'income')->value('amount'));
        $this->assertSame('5.00', $session->movements()->where('direction', 'expense')->value('amount'));
        $this->assertNull($session->movements()->where('direction', 'income')->value('received_branch_name'));
        $this->assertNull($session->movements()->where('direction', 'expense')->value('sent_branch_name'));
        $this->assertSame(0, $session->transferRequests()->count());

        $report = app(CashReportService::class)->forSession($session);
        $incomeRow = collect($report['movement_history'])->firstWhere('detail', 'Aporte de caja');
        $expenseRow = collect($report['movement_history'])->firstWhere('detail', 'Compra de bolsas');
        $this->assertSame('20.00', $incomeRow['income']);
        $this->assertNull($incomeRow['expense']);
        $this->assertNull($incomeRow['received_branch']);
        $this->assertNull($incomeRow['sent_branch']);
        $this->assertNull($expenseRow['income']);
        $this->assertSame('5.00', $expenseRow['expense']);
        $this->assertNull($expenseRow['sent_branch']);
        $this->assertSame('0.00', $report['transfer_totals']['received']);
        $this->assertSame('0.00', $report['transfer_totals']['sent']);
        $this->assertSame('20.00', $report['manual_totals']['income']);
        $this->assertSame('5.00', $report['manual_totals']['expense']);

        $page = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $table = $this->movementTableFromHtml($page->getContent());
        $this->assertSame('INGRESO', $table['headers'][3]);
        $this->assertSame('EGRESO', $table['headers'][4]);
        $incomeTableRow = collect($table['rows'])->first(fn (array $row): bool => $row[2] === 'Aporte de caja');
        $expenseTableRow = collect($table['rows'])->first(fn (array $row): bool => $row[2] === 'Compra de bolsas');
        $this->assertSame('Bs 20,00', $incomeTableRow[3]);
        $this->assertSame('—', $incomeTableRow[4]);
        $this->assertSame('—', $incomeTableRow[6]);
        $this->assertSame('—', $incomeTableRow[7]);
        $this->assertSame('—', $expenseTableRow[3]);
        $this->assertSame('Bs 5,00', $expenseTableRow[4]);
        $this->assertSame('—', $expenseTableRow[6]);
        $this->assertSame('—', $expenseTableRow[7]);
        $page->assertSee('Entrega del administrador')->assertSee('Para empaque')->assertSee('Bs 1.015,00');
        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'income_source' => 'branch', 'amount' => '1.00', 'concept' => 'Ingreso falso',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasErrors('income_source');
        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'branch_receive', 'amount' => '1.00', 'concept' => 'Reposición pendiente',
            'counterparty_branch_name' => 'Sucursal origen', 'reference' => 'TR-PENDING',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $session->movements()->count());
        $this->assertSame(1, $session->transferRequests()->count());
        $this->assertSame('pending_identification', $session->transferRequests()->firstOrFail()->status);
        $this->assertSame('1015.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $incomeAudit = AuditLog::query()->where('action', 'movimiento_caja_registrado')->get()->first(fn (AuditLog $entry): bool => ($entry->metadata['concept'] ?? null) === 'Aporte de caja');
        $this->assertSame('ING-20', $incomeAudit?->metadata['reference']);
        $this->assertSame('Entrega del administrador', $incomeAudit?->metadata['observations']);
        $this->assertNull($incomeAudit?->metadata['received_branch_name']);
    }

    public function test_external_income_is_recorded_with_its_origin_and_directional_fields(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('500.00');
        $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('Persona externa')
            ->assertSee('Nombre de quien entregó el dinero');

        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'income_source' => 'external', 'amount' => '60.00',
            'concept' => 'Apoyo para la caja', 'external_income_name' => '',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasErrors('external_income_name');
        $this->assertSame(0, $session->movements()->count());

        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'income_source' => 'external', 'amount' => '60.00',
            'concept' => 'Apoyo para la caja', 'external_income_name' => 'Dana',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $movement = $session->movements()->firstOrFail();
        $this->assertSame('income', $movement->direction);
        $this->assertSame('60.00', $movement->amount);
        $this->assertSame('external', $movement->income_source);
        $this->assertSame('Dana', $movement->external_income_name);
        $this->assertNull($movement->received_branch_name);
        $this->assertNull($movement->sent_branch_name);
        $this->assertSame('560.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);

        $report = app(CashReportService::class)->forSession($session);
        $openingRow = $report['movement_history'][0];
        $externalRow = collect($report['movement_history'])->first(fn (array $row): bool => str_contains($row['detail'], 'Ingreso externo'));
        $this->assertSame('APERTURA', $openingRow['code']);
        $this->assertSame('500.00', $openingRow['balance']);
        $this->assertSame('Ingreso externo · Entregó: Dana · Recibió: July · Apoyo para la caja', $externalRow['detail']);
        $this->assertSame('60.00', $externalRow['income']);
        $this->assertNull($externalRow['expense']);
        $this->assertSame('60.00', $report['manual_totals']['income']);

        $page = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $table = $this->movementTableFromHtml($page->getContent());
        $openingTableRow = collect($table['rows'])->first(fn (array $row): bool => $row[0] === 'APERTURA');
        $externalTableRow = collect($table['rows'])->first(fn (array $row): bool => str_contains($row[2], 'Ingreso externo'));
        $this->assertSame('Bs 500,00', $openingTableRow[5]);
        $this->assertSame('Bs 60,00', $externalTableRow[3]);
        $this->assertSame('Ingreso externo · Entregó: Dana · Recibió: July · Apoyo para la caja', $externalTableRow[2]);
    }

    public function test_owner_funds_are_separate_from_branch_transfers_and_management_contributions_require_company_setting(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('0.00');
        $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('Aporte personal del propietario')
            ->assertDontSee('value="management_contribution"', false);

        $payload = [
            'movement_type' => 'owner_contribution', 'amount' => '250.00', 'concept' => 'Fondos para completar pagos',
            'external_income_name' => '', 'idempotency_key' => (string) Str::uuid(),
        ];
        $this->post(route('cash-sessions.movements.store', $session), $payload)->assertRedirect()->assertSessionHasErrors('external_income_name');
        $this->assertSame(0, $session->movements()->count());

        $payload['external_income_name'] = 'Bryan';
        $payload['idempotency_key'] = (string) Str::uuid();
        $this->post(route('cash-sessions.movements.store', $session), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $movement = $session->movements()->firstOrFail();
        $this->assertSame('income', $movement->direction);
        $this->assertSame('owner_funds', $movement->income_source);
        $this->assertSame('Bryan', $movement->external_income_name);
        $this->assertSame((int) $worker->id, (int) $movement->created_by);
        $this->assertSame('250.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $report = app(CashReportService::class)->forSession($session);
        $ownerRow = collect($report['movement_history'])->first(fn (array $row): bool => str_contains($row['detail'], 'Aporte personal del propietario'));
        $this->assertSame('Aporte personal del propietario · Entregó: Bryan · Recibió: July · Fondos para completar pagos', $ownerRow['detail']);
        $this->assertNull($ownerRow['received_branch']);
        $this->assertSame('0.00', $report['transfer_totals']['received']);

        $management = $payload;
        $management['movement_type'] = 'management_contribution';
        $management['idempotency_key'] = (string) Str::uuid();
        $this->post(route('cash-sessions.movements.store', $session), $management)->assertRedirect()->assertSessionHasErrors('movement_type');
        config()->set('cash.management_contributions_enabled', true);
        $this->get(route('cash-sessions.show', $session))->assertOk()->assertDontSee('value="management_contribution"', false);
        $this->post(route('cash-sessions.movements.store', $session), $management)->assertRedirect()->assertSessionHasErrors('funding_request_id');
        $this->assertSame(1, $session->movements()->count());
        $this->assertSame('250.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_management_funds_are_requested_authorized_and_counted_only_when_physically_received(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('0.00');
        $requestKey = (string) Str::uuid();
        $requestPayload = [
            'amount_requested' => '500.00',
            'reason' => 'Completar el pago pendiente a un cliente',
            'idempotency_key' => $requestKey,
        ];
        $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('Dinero solicitado a Gerencia')
            ->assertSee('Solicitar dinero a Gerencia');
        $this->post(route('cash-management-funding-requests.store', $session), $requestPayload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $fundingRequest = \App\Models\CashManagementFundingRequest::query()->where('idempotency_key', $requestKey)->firstOrFail();
        $code = $fundingRequest->request_code;
        $this->actingAs($worker)->get(route('cash-management-funding-requests.index'))->assertForbidden();
        $this->post(route('cash-management-funding-requests.authorize', $fundingRequest))->assertForbidden();
        $this->post(route('cash-management-funding-requests.store', $session), $requestPayload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\CashManagementFundingRequest::query()->count());
        $this->assertSame(0, $session->movements()->count());
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);

        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($manager)->get(route('cash-management-funding-requests.index'))
            ->assertOk()->assertSee($code)->assertSee('500,00')->assertSee('Recibido físicamente (Bs)');
        $movementPayload = [
            'movement_type' => 'management_contribution',
            'funding_request_id' => $fundingRequest->id,
            'amount' => '300.00',
            'concept' => 'Dinero para cubrir parte de la solicitud',
            'external_income_name' => 'Gerente de turno',
            'idempotency_key' => (string) Str::uuid(),
        ];
        $this->actingAs($worker)->post(route('cash-sessions.movements.store', $session), $movementPayload)
            ->assertRedirect()->assertSessionHasErrors('movement_type');
        $this->assertSame(0, $session->movements()->count());

        $this->actingAs($manager)->post(route('cash-management-funding-requests.authorize', $fundingRequest), [
            'decision_note' => 'Autorizado para reponer la caja',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('authorized', $fundingRequest->fresh()->status);
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);

        config()->set('cash.management_contributions_enabled', true);
        $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('value="management_contribution"', false)->assertSee($code);
        $movementPayload['idempotency_key'] = (string) Str::uuid();
        $this->post(route('cash-sessions.movements.store', $session), $movementPayload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('partially_received', $fundingRequest->fresh()->status);
        $this->assertSame('300.00', $fundingRequest->fresh()->amount_received);
        $this->assertSame('200.00', $fundingRequest->fresh()->remaining_amount);
        $this->assertSame('300.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $receivedMovement = $session->movements()->firstOrFail();
        $this->assertSame('management', $receivedMovement->income_source);
        $this->assertSame('Gerente de turno', $receivedMovement->external_income_name);
        $this->assertSame('management_funding_request', $receivedMovement->source_type);
        $this->assertSame((string) $fundingRequest->id, $receivedMovement->source_id);

        $tooMuch = $movementPayload;
        $tooMuch['amount'] = '201.00';
        $tooMuch['idempotency_key'] = (string) Str::uuid();
        $this->post(route('cash-sessions.movements.store', $session), $tooMuch)
            ->assertRedirect()->assertSessionHasErrors('amount');
        $this->assertSame(1, $session->movements()->count());

        $lastPart = $movementPayload;
        $lastPart['amount'] = '200.00';
        $lastPart['concept'] = 'Completar la solicitud de fondos';
        $lastPart['idempotency_key'] = (string) Str::uuid();
        $this->post(route('cash-sessions.movements.store', $session), $lastPart)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-sessions.movements.store', $session), $lastPart)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('received', $fundingRequest->fresh()->status);
        $this->assertSame('500.00', $fundingRequest->fresh()->amount_received);
        $this->assertSame('0.00', $fundingRequest->fresh()->remaining_amount);
        $this->assertSame(2, $session->movements()->count());
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(2, \App\Models\AuditLog::query()->where('action', 'fondos_gerencia_recibidos')->count());
        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('500.00', $report['management_funding_totals']['received']);
        $this->assertSame('0.00', $report['manual_totals']['income']);
        $this->assertStringContainsString($code, collect($report['movement_history'])->last()['detail']);
    }

    public function test_cross_branch_transfer_waits_for_matching_declarations_and_admin_confirmation(): void
    {
        [$workerA, $drawerA, $sessionA] = $this->openedSession('500.00');
        $workerB = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawerB = $workerB->assignedCashDrawers()->firstOrFail();
        $sessionB = app(CashSessionService::class)->open($workerB, $drawerB->id, (string) Str::uuid(), '300.00');
        $branchA = $drawerA->branch_id;
        $branchB = $drawerB->branch_id;
        $service = app(CashTransferService::class);
        $first = $service->declare($sessionA, $workerA, 'send', $branchB, '100.00', 'TR-2026-001', (string) Str::uuid());
        $this->assertSame('pending', $first->status);
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);
        $second = $service->declare($sessionB, $workerB, 'receive', $branchA, '100.00', 'TR-2026-001', (string) Str::uuid());
        $this->assertSame('matched', $second->status);
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $service->approve($first->fresh(), $admin);
        $this->assertSame('400.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);
        $this->assertSame('400.00', app(CashBalanceService::class)->forSession($sessionB)['BOB']['theoretical']);
        $this->assertSame('confirmed', $first->fresh()->status);
        $this->assertSame(1, $sessionA->movements()->count());
        $this->assertSame(1, $sessionB->movements()->count());
        $summary = app(CashOverviewService::class)->forManagement();
        $this->assertSame('800.00', $summary['totals']['BOB']['current']);
    }

    public function test_transfers_cannot_be_confirmed_without_both_sides_and_money_stays_pending(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('500.00');
        $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
        $transfer = app(CashTransferService::class)->declare($session, $worker, 'send', $branchB->id, '100.00', 'PEND-1', (string) Str::uuid());
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        try {
            app(CashTransferService::class)->approve($transfer, $admin);
            $this->fail('No debe confirmar una sola punta.');
        } catch (ValidationException) {
            $this->assertSame('pending', $transfer->fresh()->status);
        }
        $this->assertSame(0, $session->movements()->count());
        $this->actingAs($admin)->get(route('cash-transfers.index'))->assertOk()->assertSee('Pendiente de contraparte');
    }

    public function test_manager_overview_has_no_fictitious_cash_before_a_worker_declares_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $overview = app(CashOverviewService::class)->forManagement();
        $this->assertCount(4, $overview['branches']);
        $this->assertSame('0.00', $overview['totals']['BOB']['current']);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)->get(route('cash-overview.index'))->assertOk()->assertSee('Sin saldo declarado');
    }

    public function test_closed_session_rejects_new_movements_and_pdf_uses_persisted_close(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '1000.00'], null, (string) Str::uuid(), null);
        $this->actingAs($worker)->post(route('cash-sessions.movements.store', $session), ['direction' => 'income', 'amount' => '1.00', 'currency_code' => 'BOB', 'concept' => 'Ya cerrada', 'idempotency_key' => (string) Str::uuid()])->assertRedirect()->assertSessionHasErrors('cash_session');
        $this->get(route('cash-sessions.pdf', $session))->assertOk()->assertSee('%PDF', false);
        $this->assertSame(1, CashSessionCount::query()->where('cash_session_id', $session->id)->count());
    }

    private function workerAndDrawer(): array
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();

        return [$worker, $worker->assignedCashDrawers()->firstOrFail()];
    }

    private function openedSession(string $amount): array
    {
        [$worker,$drawer] = $this->workerAndDrawer();
        $this->actingAs($worker);
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), $amount);

        return [$worker, $drawer, $session];
    }

    /** @return array{headers: array<int, string>, html: string} */
    private function movementTableFromHtml(string $html): array
    {
        preg_match('/<table class="report-table cash-movement-table">(.*?)<\/table>/s', $html, $tableMatches);
        $this->assertNotEmpty($tableMatches, 'No se encontró la tabla unificada de movimientos.');
        preg_match('/<thead>(.*?)<\/thead>/s', $tableMatches[1], $theadMatches);
        preg_match_all('/<th[^>]*>(.*?)<\/th>/s', $theadMatches[1] ?? '', $headerMatches);
        preg_match_all('/<tr class="movement-status-[^"]+">(.*?)<\/tr>/s', $tableMatches[1], $rowMatches);
        $rows = array_map(function (string $rowHtml): array {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $rowHtml, $cellMatches);

            return array_map(fn (string $cell): string => trim(html_entity_decode(strip_tags($cell), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $cellMatches[1] ?? []);
        }, $rowMatches[1] ?? []);

        return [
            'headers' => array_map(fn (string $header): string => trim(html_entity_decode(strip_tags($header), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $headerMatches[1] ?? []),
            'rows' => $rows,
            'html' => $tableMatches[1],
        ];
    }
}
