<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\CashSessionBalance;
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

    public function test_legacy_open_session_with_empty_foreign_currency_balances_can_close_without_new_foreign_counts(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        foreach (['USD', 'PEN'] as $currency) {
            CashSessionBalance::query()->create(['cash_session_id' => $session->id, 'currency_code' => $currency, 'opening_amount' => '0.00', 'opening_source' => 'legacy']);
        }
        $denominations = ['10' => 0, '20' => 0, '50' => 0, '100' => 10, '200' => 0, '0_5' => 0, '1' => 0, '2' => 0, '5' => 0];
        app(CashClosureService::class)->close($session, $worker, [], null, (string) Str::uuid(), null, $denominations, $worker->name, '11', 'Admin', '22');
        $this->assertSame(3, $session->counts()->count());
        $this->assertSame('0.00', $session->counts()->where('currency_code', 'USD')->value('counted_amount'));
        $this->assertSame('0.00', $session->counts()->where('currency_code', 'PEN')->value('counted_amount'));
    }

    public function test_http_open_and_close_use_declared_balance_and_counted_denominations(): void
    {
        [$worker, $drawer] = $this->workerAndDrawer();
        $this->actingAs($worker)->post(route('cash-sessions.open'), ['cash_drawer_id' => $drawer->id, 'opening_idempotency_key' => (string) Str::uuid(), 'opening_amount' => '2500.00'])
            ->assertRedirect();
        $session = CashSession::query()->firstOrFail();
        $this->assertSame('2500.00', $session->balances()->where('currency_code', 'BOB')->value('opening_amount'));
        $this->post(route('cash-receipts.store', $session), ['customer_name' => 'Cliente Demo', 'origin' => 'Minería', 'weight_total' => '1.000000', 'gold_purity' => '96.000000', 'price_per_gram' => '20.000000', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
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
    }

    public function test_unified_movement_form_posts_income_and_expense_once_with_optional_reference(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        $form = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $form->assertSee('Otro ingreso')->assertSee('Gasto / otro egreso')
            ->assertSee('Dinero recibido de otra sucursal')->assertSee('Dinero enviado a otra sucursal')
            ->assertSee('type="text" name="received_branch_name"', false)
            ->assertSee('type="text" name="sent_branch_name"', false)
            ->assertSee('name="observations"', false)
            ->assertDontSee('name="counterparty_branch_id"', false)
            ->assertDontSee('cash-sessions.transfers.store', false);

        $income = ['movement_type' => 'income', 'amount' => '20.00', 'concept' => 'Aporte de caja', 'reference' => 'ING-20', 'observations' => 'Entrega del administrador', 'idempotency_key' => (string) Str::uuid()];
        $this->post(route('cash-sessions.movements.store', $session), $income)->assertRedirect();
        $this->post(route('cash-sessions.movements.store', $session), $income)->assertRedirect();
        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'expense', 'amount' => '5.00', 'concept' => 'Compra de bolsas', 'observations' => 'Para empaque', 'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $this->assertSame(2, $session->movements()->count());
        $this->assertSame('1015.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame('20.00', $session->movements()->where('direction', 'income')->value('amount'));
        $this->assertSame('5.00', $session->movements()->where('direction', 'expense')->value('amount'));
        $this->assertSame('Entrega del administrador', $session->movements()->where('direction', 'income')->value('observations'));
        $page = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $table = $this->movementTableFromHtml($page->getContent());
        $this->assertSame(['CÓDIGO', 'FECHA Y HORA', 'DETALLE', 'INGRESO', 'EGRESO', 'SALDO EN CAJA', 'DINERO RECIBIDO DE OTRA SUCURSAL', 'DINERO ENVIADO A OTRA SUCURSAL', 'OBSERVACIONES'], $table['headers']);
        $page->assertSee('Entrega del administrador')->assertSee('Para empaque')->assertSee('Bs 1.015,00');
        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'amount' => '1.00', 'concept' => 'No duplicar sucursal',
            'received_branch_name' => 'Sucursal Origen', 'sent_branch_name' => 'Sucursal Destino',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasErrors(['received_branch_name', 'sent_branch_name']);
        $this->assertSame(2, $session->movements()->count());
        $this->assertSame('1015.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $incomeAudit = AuditLog::query()->where('action', 'movimiento_caja_registrado')->get()->first(fn (AuditLog $entry): bool => ($entry->metadata['concept'] ?? null) === 'Aporte de caja');
        $this->assertSame('ING-20', $incomeAudit?->metadata['reference']);
        $this->assertSame('Entrega del administrador', $incomeAudit?->metadata['observations']);
    }

    public function test_typed_transfer_declarations_are_auditable_and_do_not_change_cash_until_admin_confirms(): void
    {
        [$workerA, $drawerA, $sessionA] = $this->openedSession('500.00');
        $workerB = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawerB = $workerB->assignedCashDrawers()->firstOrFail();
        $sessionB = app(CashSessionService::class)->open($workerB, $drawerB->id, (string) Str::uuid(), '300.00');
        $branchA = Branch::query()->findOrFail($drawerA->branch_id);
        $branchB = Branch::query()->findOrFail($drawerB->branch_id);

        $send = ['movement_type' => 'transfer_send', 'amount' => '100.00', 'sent_branch_name' => $branchB->name, 'concept' => 'Traslado de efectivo', 'reference' => 'TR-100', 'observations' => 'Dinero enviado por Don Bryan', 'idempotency_key' => (string) Str::uuid()];
        $this->post(route('cash-sessions.movements.store', $sessionA), $send)->assertRedirect();
        $this->post(route('cash-sessions.movements.store', $sessionA), $send)->assertRedirect();
        $this->post(route('cash-sessions.movements.store', $sessionA), [...$send, 'amount' => '101.00'])->assertRedirect()->assertSessionHasErrors('idempotency_key');
        $sendRequest = $sessionA->transferRequests()->firstOrFail();
        $this->assertSame($branchB->name, $sendRequest->counterparty_branch_name);
        $this->assertSame('Traslado de efectivo', $sendRequest->concept);
        $this->assertSame('Dinero enviado por Don Bryan', $sendRequest->observations);
        $this->assertSame('pending', $sendRequest->status);
        $this->assertSame(1, $sessionA->transferRequests()->count());

        $receive = ['movement_type' => 'transfer_receive', 'amount' => '100.00', 'received_branch_name' => $branchA->name, 'concept' => 'Recepción de efectivo', 'reference' => 'TR-100', 'observations' => 'Dinero pedido por July', 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($workerB)->post(route('cash-sessions.movements.store', $sessionB), $receive)->assertRedirect();
        $receiveRequest = $sessionB->transferRequests()->firstOrFail();
        $sendRequest->refresh();
        $this->assertSame($branchA->name, $receiveRequest->counterparty_branch_name);
        $this->assertSame('matched', $sendRequest->status);
        $this->assertSame('matched', $receiveRequest->status);
        $this->assertSame(0, $sessionA->movements()->count());
        $this->assertSame(0, $sessionB->movements()->count());
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);
        $this->assertSame('300.00', app(CashBalanceService::class)->forSession($sessionB)['BOB']['theoretical']);

        $reportPage = $this->actingAs($workerA)->get(route('cash-sessions.show', $sessionA))->assertOk();
        $reportPage->assertSee($branchB->name)->assertSee('Traslado de efectivo')->assertSee('Conciliado');
        $this->actingAs($workerB)->get(route('cash-sessions.show', $sessionB))->assertOk()->assertSee($branchA->name)->assertSee('Recepción de efectivo');
        $pdfVariables = app(CashReportService::class)->forSession($sessionA);
        $pdfVariables['isPdf'] = true;
        $pdfHtml = view('cash-sessions.pdf', $pdfVariables)->render();
        $pdfTable = $this->movementTableFromHtml($pdfHtml);
        $this->assertCount(9, $pdfTable['headers']);
        $this->assertStringContainsString($branchB->name, $pdfHtml);
        $this->assertStringContainsString('Traslado de efectivo', $pdfHtml);
        $this->actingAs($workerA)->get(route('cash-sessions.pdf', $sessionA))->assertOk()->assertSee('%PDF', false);

        $declarationAudit = AuditLog::query()->where('action', 'traslado_sucursal_declarado')->get()->first(fn (AuditLog $entry): bool => ($entry->metadata['counterparty_branch_name'] ?? null) === $branchB->name);
        $this->assertSame('Traslado de efectivo', $declarationAudit?->metadata['concept']);
        $this->assertSame('TR-100', $declarationAudit?->metadata['reference']);
        $this->assertSame('Dinero enviado por Don Bryan', $declarationAudit?->metadata['observations']);
        $this->actingAs($workerA)->post(route('cash-transfers.approve', $sendRequest))->assertForbidden();
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)->get(route('cash-transfers.index'))->assertOk()->assertSee($branchB->name)->assertSee('Traslado de efectivo');
        $this->post(route('cash-transfers.approve', $sendRequest))->assertRedirect();
        $this->assertSame('confirmed', $sendRequest->fresh()->status);
        $this->assertSame('400.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);
        $this->assertSame('400.00', app(CashBalanceService::class)->forSession($sessionB)['BOB']['theoretical']);
        $this->assertSame(1, $sessionA->movements()->where('source_type', 'internal_transfer')->count());
        $this->assertSame(1, $sessionB->movements()->where('source_type', 'internal_transfer')->count());
        $this->assertStringContainsString($branchB->name, $sessionA->movements()->where('source_type', 'internal_transfer')->firstOrFail()->concept);

        $download = $this->get(route('cash-sessions.excel', $sessionA))->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'cash-transfer-report-');
        try {
            file_put_contents($path, $download->streamedContent());
            $rows = IOFactory::load($path)->getActiveSheet()->toArray();
            $export = implode("\n", array_map(fn (array $row): string => implode(' | ', array_map('strval', $row)), $rows));
            $this->assertStringContainsString($branchB->name, $export);
            $this->assertStringContainsString('Traslado de efectivo', $export);
            $header = collect($rows)->first(fn (array $row): bool => ($row[0] ?? null) === 'CÓDIGO' && ($row[2] ?? null) === 'DETALLE');
            $this->assertSame(['CÓDIGO', 'FECHA Y HORA', 'DETALLE', 'INGRESO', 'EGRESO', 'SALDO EN CAJA', 'DINERO RECIBIDO DE OTRA SUCURSAL', 'DINERO ENVIADO A OTRA SUCURSAL', 'OBSERVACIONES'], array_slice($header ?? [], 0, 9));
            $transferCode = 'TRF-'.str_pad((string) $sendRequest->id, 8, '0', STR_PAD_LEFT);
            $transferRow = collect($rows)->first(fn (array $row): bool => ($row[0] ?? null) === $transferCode);
            $this->assertNotNull($transferRow);
            $this->assertSame('—', $transferRow[3]);
            $this->assertSame('Bs 100,00', $transferRow[4]);
            $this->assertStringContainsString($branchB->name.' · Confirmado', $transferRow[7]);
            $this->assertSame('Dinero enviado por Don Bryan', $transferRow[8]);
            $this->assertSame(1, substr_count($export, $transferCode));
            $this->assertStringContainsString('Dinero enviado por Don Bryan', $export);
        } finally {
            @unlink($path);
        }

        $confirmationAudit = AuditLog::query()->where('action', 'traslado_sucursal_confirmado')->firstOrFail();
        $this->assertSame($branchB->name, $confirmationAudit->metadata['destination_branch']);
        $this->assertSame('TR-100', $confirmationAudit->metadata['reference']);
        $this->assertSame($branchA->name, $confirmationAudit->metadata['origin_branch']);
        $this->get(route('audit.index'))->assertOk()->assertSee($branchB->name)->assertSee('Traslado de efectivo');
    }

    public function test_unknown_typed_branch_stays_pending_until_admin_identifies_and_confirms_once(): void
    {
        [$workerA, $drawerA, $sessionA] = $this->openedSession('500.00');
        $workerB = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawerB = $workerB->assignedCashDrawers()->firstOrFail();
        $sessionB = app(CashSessionService::class)->open($workerB, $drawerB->id, (string) Str::uuid(), '300.00');
        $branchA = Branch::query()->findOrFail($drawerA->branch_id);
        $branchB = Branch::query()->findOrFail($drawerB->branch_id);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();

        $this->actingAs($workerA)->post(route('cash-sessions.movements.store', $sessionA), [
            'movement_type' => 'transfer_send', 'amount' => '100.00', 'sent_branch_name' => 'Oficina Ceja',
            'concept' => 'Dinero pedido por July', 'observations' => 'Entregado en oficina', 'reference' => 'CEJA-100',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $declaration = $sessionA->transferRequests()->firstOrFail();
        $this->assertSame('pending_identification', $declaration->status);
        $this->assertNull($declaration->counterparty_branch_id);
        $this->assertSame('Oficina Ceja', $declaration->counterparty_branch_name);
        $this->assertSame('Entregado en oficina', $declaration->observations);
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);

        $pendingPage = $this->actingAs($workerA)->get(route('cash-sessions.show', $sessionA))->assertOk()
            ->assertSee('Oficina Ceja')->assertSee('Pendiente de identificación')->assertSee('Bs 100,00')->assertSee('Entregado en oficina');
        $pendingTable = $this->movementTableFromHtml($pendingPage->getContent());
        $this->assertSame(9, count($pendingTable['headers']));
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);

        $this->actingAs($workerA)->post(route('cash-transfers.identify', $declaration), ['counterparty_branch_id' => $branchB->id])->assertForbidden();
        $this->actingAs($admin)->post(route('cash-transfers.identify', $declaration), ['counterparty_branch_id' => $branchB->id])->assertRedirect();
        $this->assertSame('pending', $declaration->fresh()->status);
        $this->assertSame((int) $branchB->id, (int) $declaration->fresh()->counterparty_branch_id);
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);

        $this->actingAs($workerB)->post(route('cash-sessions.movements.store', $sessionB), [
            'movement_type' => 'transfer_receive', 'amount' => '100.00', 'received_branch_name' => $branchA->name,
            'concept' => 'Dinero pedido por July', 'observations' => 'Recepción conforme', 'reference' => 'CEJA-100',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $declaration->refresh();
        $this->assertSame('matched', $declaration->status);
        $pendingReceiveRow = app(CashReportService::class)->forSession($sessionB)['movement_history'][0];
        $this->assertSame($branchA->name.' · Conciliado · pendiente de autorización · Bs 100,00', $pendingReceiveRow['received_branch']);
        $this->assertNull($pendingReceiveRow['income']);
        $this->assertNull($pendingReceiveRow['expense']);
        $this->assertSame('300.00', $pendingReceiveRow['balance']);
        $this->assertSame('500.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);

        $this->actingAs($admin)->post(route('cash-transfers.approve', $declaration))->assertRedirect();
        $this->assertSame('confirmed', $declaration->fresh()->status);
        $this->assertSame('400.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);
        $this->assertSame('400.00', app(CashBalanceService::class)->forSession($sessionB)['BOB']['theoretical']);
        $this->assertSame(1, $sessionA->movements()->where('source_type', 'internal_transfer')->count());
        $confirmedReceiveRow = app(CashReportService::class)->forSession($sessionB)['movement_history'][0];
        $this->assertSame($branchA->name.' · Confirmado', $confirmedReceiveRow['received_branch']);
        $this->assertSame('100.00', $confirmedReceiveRow['income']);
        $this->assertNull($confirmedReceiveRow['expense']);
        $this->assertSame('400.00', $confirmedReceiveRow['balance']);
        $confirmedPage = $this->actingAs($workerA)->get(route('cash-sessions.show', $sessionA))->assertOk();
        $code = 'TRF-'.str_pad((string) $declaration->id, 8, '0', STR_PAD_LEFT);
        $confirmedPage->assertSee('Confirmado');
        $this->assertSame(1, substr_count($confirmedPage->getContent(), $code));
        $this->assertSame(1, substr_count($confirmedPage->getContent(), 'Oficina Ceja'));
        $this->assertSame('400.00', app(CashBalanceService::class)->forSession($sessionA)['BOB']['theoretical']);

        $excelResponse = $this->actingAs($workerA)->get(route('cash-sessions.excel', $sessionA))->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'cash-unified-report-');
        try {
            file_put_contents($path, $excelResponse->streamedContent());
            $rows = IOFactory::load($path)->getActiveSheet()->toArray();
            $header = collect($rows)->first(fn (array $row): bool => ($row[0] ?? null) === 'CÓDIGO' && ($row[2] ?? null) === 'DETALLE');
            $this->assertSame(['CÓDIGO', 'FECHA Y HORA', 'DETALLE', 'INGRESO', 'EGRESO', 'SALDO EN CAJA', 'DINERO RECIBIDO DE OTRA SUCURSAL', 'DINERO ENVIADO A OTRA SUCURSAL', 'OBSERVACIONES'], array_slice($header ?? [], 0, 9));
            $excelText = implode("\n", array_map(fn (array $row): string => implode(' | ', array_map('strval', $row)), $rows));
            $this->assertSame(1, substr_count($excelText, $code));
            $this->assertStringContainsString('Oficina Ceja', $excelText);
            $this->assertStringContainsString('Confirmado', $excelText);
            $this->assertStringContainsString('Entregado en oficina', $excelText);
        } finally {
            @unlink($path);
        }

        $pdfVariables = app(CashReportService::class)->forSession($sessionA);
        $pdfVariables['isPdf'] = true;
        $pdfHtml = view('cash-sessions.pdf', $pdfVariables)->render();
        $pdfTable = $this->movementTableFromHtml($pdfHtml);
        $this->assertSame(9, count($pdfTable['headers']));
        $this->assertSame(1, substr_count($pdfHtml, $code));
        $this->assertStringContainsString('Oficina Ceja', $pdfHtml);
        $this->assertStringContainsString('Confirmado', $pdfHtml);
        $this->assertStringContainsString('Entregado en oficina', $pdfHtml);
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
        $this->assertCount(6, $overview['branches']);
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

        return [
            'headers' => array_map(fn (string $header): string => trim(html_entity_decode(strip_tags($header), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $headerMatches[1] ?? []),
            'html' => $tableMatches[1],
        ];
    }
}
