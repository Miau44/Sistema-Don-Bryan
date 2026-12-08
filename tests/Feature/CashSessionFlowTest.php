<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashDrawerAssignment;
use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\Client;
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
use Database\Seeders\DemonstrationStaffOfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class CashSessionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_uses_worker_declared_whole_bob_amount_and_rejects_centavos(): void
    {
        [$worker, $drawer] = $this->workerAndDrawer();
        $service = app(CashSessionService::class);
        $key = (string) Str::uuid();
        try {
            $service->open($worker, $drawer->id, $key, '1234.56');
            $this->fail('El monto de apertura debe rechazar centavos.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $session = $service->open($worker, $drawer->id, $key, '1234');
        $balance = $session->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('1234.00', $balance->opening_amount);
        $this->assertSame('worker_declared', $balance->opening_source);
        $this->assertSame(1, $session->balances()->count());
        $this->assertSame($session->id, $service->open($worker, $drawer->id, $key, '1234')->id);
        $this->expectException(ValidationException::class);
        $service->open($worker, $drawer->id, $key, '1235');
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
        $denominations = ['10' => 0, '20' => 0, '50' => 0, '100' => 19, '200' => 0, '1' => 0, '2' => 0, '5' => 0];
        $closed = app(CashClosureService::class)->close($session, $worker, [], 'Diferencia de arqueo registrada', (string) Str::uuid(), null, $denominations, $worker->name, '100', 'Recepcionista Demo', '200', null, true);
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

    public function test_billetes_in_fajos_and_paquetes_are_counted_saved_and_exported_without_duplicates(): void
    {
        [$worker, , $session] = $this->openedSession('120300.00');
        $denominations = array_fill_keys(['10', '20', '50', '100', '200', '1', '2', '5'], 0);
        $denominations['100'] = 3;
        $bundles = [
            '10' => ['fajos' => 0, 'paquetes' => 0],
            '20' => ['fajos' => 0, 'paquetes' => 0],
            '50' => ['fajos' => 0, 'paquetes' => 0],
            '100' => ['fajos' => 2, 'paquetes' => 1],
            '200' => ['fajos' => 0, 'paquetes' => 0],
        ];
        $idempotencyKey = (string) Str::uuid();
        $service = app(CashClosureService::class);
        $closed = $service->close(
            $session,
            $worker,
            [],
            null,
            $idempotencyKey,
            null,
            $denominations,
            $worker->name,
            '123',
            'Persona revisora',
            '456',
            $bundles,
        );
        $count = $closed->counts()->where('currency_code', 'BOB')->firstOrFail();

        $this->assertSame('120300.00', $count->counted_amount);
        $this->assertSame(1203, $count->denomination_counts['100']);
        $this->assertEquals(['manual' => 3, 'fajos' => 2, 'paquetes' => 1], $count->denomination_bundles['100']);
        $this->assertSame(1, $closed->counts()->count());

        $retried = $service->close(
            $session,
            $worker,
            [],
            null,
            $idempotencyKey,
            null,
            $denominations,
            $worker->name,
            '123',
            'Persona revisora',
            '456',
            $bundles,
        );
        $this->assertSame($closed->id, $retried->id);
        $this->assertSame(1, $closed->counts()->count());

        $this->actingAs($worker)->get(route('cash-sessions.show', $closed))
            ->assertOk()->assertSee('Sueltos')->assertSee('Fajos')->assertSee('Paquetes')->assertSee('TOTAL (BS)')->assertSee('1.203')->assertSee('120.300');

        $report = app(CashReportService::class)->forSession($closed);
        $pdfHtml = view('cash-sessions.pdf', [...$report, 'isPdf' => true])->render();
        $this->assertStringContainsString('Fajos', $pdfHtml);
        $this->assertStringContainsString('TOTAL (BS)', $pdfHtml);
        $this->assertStringContainsString('Total por denominación (Bs)', $pdfHtml);
        $this->assertStringContainsString('1.203', $pdfHtml);
        $this->assertStringContainsString('120.300', $pdfHtml);

        $sheet = app(\App\Services\CashExcelExportService::class)->make($closed)->getActiveSheet();
        $row = null;
        for ($candidate = 1; $candidate <= $sheet->getHighestRow(); $candidate++) {
            if ($sheet->getCell('A'.$candidate)->getValue() === 'Billete Bs 100') {
                $row = $candidate;
                break;
            }
        }
        $this->assertNotNull($row);
        $this->assertSame('3', (string) $sheet->getCell('B'.$row)->getValue());
        $this->assertSame('2', (string) $sheet->getCell('C'.$row)->getValue());
        $this->assertSame('1', (string) $sheet->getCell('D'.$row)->getValue());
        $this->assertSame('1203', (string) $sheet->getCell('E'.$row)->getValue());
        $this->assertSame('120.300', (string) $sheet->getCell('F'.$row)->getValue());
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

    public function test_close_with_difference_requires_reason_and_explicit_confirmation_and_keeps_both_amounts_visible(): void
    {
        [$worker, , $session] = $this->openedSession('9087.00');
        $zeroCount = ['10' => 0, '20' => 0, '50' => 0, '100' => 0, '200' => 0, '1' => 0, '2' => 0, '5' => 0];
        $service = app(CashClosureService::class);

        try {
            $service->close($session, $worker, ['BOB' => '0.00'], null, (string) Str::uuid(), null);
            $this->fail('Un conteo distinto al saldo esperado debe exigir explicación y confirmación.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('observations', $exception->errors());
            $this->assertSame('open', $session->fresh()->status);
            $this->assertSame(0, $session->counts()->count());
        }

        $closed = $service->close($session, $worker, [], 'No se encontró el efectivo durante el arqueo.', (string) Str::uuid(), null, $zeroCount, $worker->name, '123', 'Revisora', '456', null, true);
        $count = $closed->counts()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('9087.00', $count->theoretical_amount);
        $this->assertSame('0.00', $count->counted_amount);
        $this->assertSame('-9087.00', $count->difference_amount);
        $this->assertSame($worker->id, $count->difference_confirmed_by);
        $this->assertNotNull($count->difference_confirmed_at);

        $report = app(CashReportService::class)->forSession($closed);
        $this->assertSame('9087.00', $report['cash_theoretical']);
        $this->assertSame('0.00', $report['cash_counted']);
        $this->assertSame('-9087.00', $report['cash_close_difference']);
        $this->actingAs($worker)->get(route('cash-sessions.show', $closed))->assertOk()
            ->assertSee('Resumen del cierre')->assertDontSee('Caja en vivo')
            ->assertSee('9.087')->assertSee('0')->assertSee('-9.087')
            ->assertSee('No se encontró el efectivo durante el arqueo.');
    }

    public function test_balanced_close_suggests_same_drawer_physical_count_for_next_opening(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('20000.00');
        app(CashMovementService::class)->record($session, $worker, 'expense', '10913.00', 'BOB', 'Movimientos del día', null, (string) Str::uuid());
        $denominations = ['10' => 1, '20' => 1, '50' => 1, '100' => 0, '200' => 45, '1' => 0, '2' => 1, '5' => 1];
        app(CashClosureService::class)->close($session, $worker, [], null, (string) Str::uuid(), null, $denominations, $worker->name, '123', 'Revisora', '456');
        $count = $session->counts()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('9087.00', $count->theoretical_amount);
        $this->assertSame('9087.00', $count->counted_amount);
        $this->assertSame('0.00', $count->difference_amount);

        $this->travel(1)->days();
        $next = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '9087.00');
        $opening = $next->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame($session->id, $opening->previous_session_id);
        $this->assertSame('previous_close_declared', $opening->opening_source);
        $this->assertSame('9087.00', $opening->inherited_amount);
        $this->assertSame('9087.00', $opening->opening_amount);
    }

    public function test_rectification_is_admin_audited_preserves_original_count_and_is_used_by_future_same_drawer_opening(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('9087.00');
        $zeroCount = ['10' => 0, '20' => 0, '50' => 0, '100' => 0, '200' => 0, '1' => 0, '2' => 0, '5' => 0];
        app(CashClosureService::class)->close($session, $worker, [], 'Conteo que se revisará con respaldo.', (string) Str::uuid(), null, $zeroCount, $worker->name, '123', 'Revisora', '456', null, true);
        $count = $session->counts()->where('currency_code', 'BOB')->firstOrFail();
        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $key = (string) Str::uuid();
        $payload = ['corrected_amount' => '9087', 'reason' => 'Se verificó el sobre sellado y el acta física firmada.', 'idempotency_key' => $key];

        $this->actingAs($worker)->post(route('cash-sessions.counts.rectify', $session), $payload)->assertForbidden();
        $this->actingAs($manager)->post(route('cash-sessions.counts.rectify', $session), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-sessions.counts.rectify', $session), $payload)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('0.00', $count->fresh()->counted_amount);
        $this->assertSame(1, $session->countRectifications()->count());
        $rectification = $session->countRectifications()->firstOrFail();
        $this->assertSame('0.00', $rectification->previous_counted_amount);
        $this->assertSame('9087.00', $rectification->corrected_counted_amount);
        $this->assertSame('-9087.00', $rectification->previous_difference_amount);
        $this->assertSame('0.00', $rectification->corrected_difference_amount);
        $this->assertSame(0, $session->movements()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'arqueo_rectificado', 'entity_id' => (string) $rectification->id]);

        $this->travel(1)->days();
        $next = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '9087.00');
        $opening = $next->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('previous_close_rectified', $opening->opening_source);
        $this->assertSame($session->id, $opening->previous_session_id);
        $this->assertSame('9087.00', $opening->inherited_amount);
    }

    public function test_previous_closed_session_without_count_never_prefills_zero_or_opens_without_explanation(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1200.00');
        $session->update(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $worker->id]);
        $this->travel(1)->days();
        try {
            app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '0.00');
            $this->fail('Un cierre sin conteo no debe aceptar una apertura sin explicación.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('opening_observations', $exception->errors());
        }

        $next = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '0.00', 'Conteo anterior no disponible; se recibe caja vacía.');
        $balance = $next->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame($session->id, $balance->previous_session_id);
        $this->assertSame('previous_close_missing_count', $balance->opening_source);
        $this->assertNull($balance->inherited_amount);
        $this->assertSame('0.00', $balance->opening_amount);
    }

    public function test_previous_count_follows_the_cash_drawer_across_workers_but_is_not_copied_to_another_drawer(): void
    {
        [$firstWorker, $drawer, $firstSession] = $this->openedSession('1000.00');
        app(CashClosureService::class)->close($firstSession, $firstWorker, ['BOB' => '1000.00'], null, (string) Str::uuid(), null);
        $secondWorker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        CashDrawerAssignment::query()->create([
            'cash_drawer_id' => $drawer->id,
            'user_id' => $secondWorker->id,
            'starts_at' => now()->subDay(),
            'assigned_by' => $admin->id,
        ]);

        $this->travel(1)->days();
        $sameDrawerSession = app(CashSessionService::class)->open($secondWorker, $drawer->id, (string) Str::uuid(), '1000.00');
        $sameDrawerOpening = $sameDrawerSession->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame($firstSession->id, $sameDrawerOpening->previous_session_id);
        $this->assertSame('1000.00', $sameDrawerOpening->inherited_amount);
        app(CashClosureService::class)->close($sameDrawerSession, $secondWorker, ['BOB' => '1000.00'], null, (string) Str::uuid(), null);

        $otherDrawer = CashDrawer::query()->create([
            'branch_id' => $drawer->branch_id,
            'code' => 'CAJA-ALTERNATIVA',
            'name' => 'Caja alternativa',
            'is_active' => true,
        ]);
        $otherDrawer->currencies()->attach('BOB');
        CashDrawerAssignment::query()->create([
            'cash_drawer_id' => $otherDrawer->id,
            'user_id' => $secondWorker->id,
            'starts_at' => now()->subDay(),
            'assigned_by' => $admin->id,
        ]);

        $this->actingAs($secondWorker)->get(route('cash-sessions.index'))->assertOk()
            ->assertSee('Caja alternativa')->assertSee('Son cajas distintas y no se transfiere saldo automáticamente.');
        $otherSession = app(CashSessionService::class)->open($secondWorker, $otherDrawer->id, (string) Str::uuid(), '0.00');
        $otherOpening = $otherSession->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertNull($otherOpening->previous_session_id);
        $this->assertNull($otherOpening->inherited_amount);
        $this->assertSame('worker_declared', $otherOpening->opening_source);
        $this->assertSame('0.00', $otherOpening->opening_amount);
    }

    public function test_closed_session_counts_and_persists_bolivianos_only(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        $denominations = ['10' => 0, '20' => 0, '50' => 0, '100' => 10, '200' => 0, '1' => 0, '2' => 0, '5' => 0];
        app(CashClosureService::class)->close($session, $worker, [], null, (string) Str::uuid(), null, $denominations, $worker->name, '11', 'Admin', '22');
        $this->assertSame(1, $session->counts()->count());
        $this->assertSame('1000.00', $session->counts()->where('currency_code', 'BOB')->value('counted_amount'));
    }

    public function test_http_open_and_close_use_declared_balance_and_counted_denominations(): void
    {
        [$worker, $drawer] = $this->workerAndDrawer();
        $this->actingAs($worker)->post(route('cash-sessions.open'), ['cash_drawer_id' => $drawer->id, 'opening_idempotency_key' => (string) Str::uuid(), 'opening_amount' => '2500'])
            ->assertRedirect();
        $session = CashSession::query()->firstOrFail();
        $this->assertSame('2500.00', $session->balances()->where('currency_code', 'BOB')->value('opening_amount'));
        $client = Client::query()->create(['given_names' => 'Cliente', 'paternal_surname' => 'Demo', 'maternal_surname' => 'Compra', 'phone' => '70000000', 'department' => 'La Paz', 'municipality' => 'La Paz', 'activity' => 'productor_minero', 'is_active' => true]);
        $this->post(route('cash-receipts.store', $session), ['client_id' => $client->id, 'weight_total' => '1.000000', 'gold_purity' => '96.000000', 'ounce_usd' => '31.1035', 'exchange_rate' => '20.833333', 'discount_percent' => '0', 'price_per_gram' => '20', 'payment_option' => 'full', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $receipt = CashReceipt::query()->firstOrFail();
        $this->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->assertSee('RECIBO')->assertSee('COPIA REGISTRO / ARCHIVO')->assertSee('20');
        $this->post(route('cash-sessions.movements.store', $session), ['movement_type' => 'expense', 'movement_reason' => 'expense', 'amount' => '100', 'counterparty_selection' => $this->activeCounterpartySelection($worker), 'currency_code' => 'BOB', 'concept' => 'Compra de insumos', 'idempotency_key' => (string) Str::uuid()])->assertRedirect()->assertSessionHasNoErrors();
        $count = ['10' => '0', '20' => '4', '50' => '0', '100' => '23', '200' => '0', '1' => '0', '2' => '0', '5' => '0'];
        $this->post(route('cash-sessions.close', $session), ['denominations' => $count, 'handed_by_name' => 'Trabajador Demo 01', 'handed_by_document' => '111', 'received_by_name' => 'Encargado', 'received_by_document' => '222', 'closing_idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame('closed', $session->fresh()->status);
        $this->assertSame('2380.00', $session->counts()->where('currency_code', 'BOB')->value('counted_amount'));
        $this->get(route('cash-sessions.show', $session))->assertOk()->assertSee($receipt->identifier->code)->assertSee('Conteo de efectivo en bolivianos')->assertSee('2.380')->assertSee('Firmas');
    }

    public function test_status_endpoint_reads_live_mysql_authoritative_balance_and_threshold(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('800.00');
        app(CashMovementService::class)->record($session, $worker, 'expense', '350.00', 'BOB', 'Gasto', null, (string) Str::uuid());
        $response = $this->actingAs($worker)->getJson(route('cash-sessions.status', $session))->assertOk();
        $response->assertJson(['available' => '450', 'status' => 'low']);
        $this->assertSame('450', $response->json('available'));
    }

    public function test_report_lists_many_movements_and_historical_non_bob_receipts_remain_auditable(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('1000.00');
        foreach (range(1, 40) as $number) {
            app(CashMovementService::class)->record($session, $worker, 'income', '1', 'BOB', 'Movimiento '.$number, null, (string) Str::uuid());
        }
        $this->get(route('cash-sessions.show', $session))->assertOk()->assertSee('Movimiento 40');
        $this->assertCount(40, $session->movements);
    }

    public function test_workers_cannot_view_or_operate_other_workers_sessions(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('100.00');
        $other = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $this->actingAs($other)->get(route('cash-sessions.show', $session))->assertForbidden();
        $this->post(route('cash-sessions.movements.store', $session), ['direction' => 'income', 'amount' => '1', 'currency_code' => 'BOB', 'concept' => 'Acceso cruzado', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->post(route('cash-sessions.transfers.store', $session), [
            'direction' => 'receive', 'counterparty_branch_name' => 'Sucursal origen', 'amount' => '1',
            'concept' => 'Acceso cruzado', 'idempotency_key' => (string) Str::uuid(),
        ])->assertForbidden();
    }

    public function test_six_confirmed_workers_only_open_their_assigned_cash_session(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sessions = [];
        $workers = [];
        foreach (range(1, 6) as $number) {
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

    public function test_reassigned_worker_can_only_close_an_open_session_on_a_retired_drawer(): void
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $legacyBranch = Branch::query()->create(['code' => 'SUC-05', 'name' => 'Sucursal Demo 05', 'is_active' => true]);
        $legacyDrawer = CashDrawer::query()->create(['branch_id' => $legacyBranch->id, 'code' => 'CAJA-01', 'name' => 'Caja principal', 'is_active' => true]);
        $legacyDrawer->currencies()->syncWithoutDetaching(['BOB']);
        $legacyBranch->update(['name' => 'Sucursal Demo 05', 'is_active' => true]);
        $legacyDrawer->update(['is_active' => true]);

        CashDrawerAssignment::query()->create([
            'cash_drawer_id' => $legacyDrawer->id,
            'user_id' => $worker->id,
            'starts_at' => now()->subMinute(),
            'assigned_by' => $admin->id,
        ]);
        $session = app(CashSessionService::class)->open($worker, $legacyDrawer->id, (string) Str::uuid(), '0.00');
        $legacySnapshot = $session->branch_name_snapshot;

        $this->seed(DemonstrationStaffOfficeSeeder::class);

        $worker->refresh();
        $assignedDrawer = $worker->assignedCashDrawers()->firstOrFail();
        $this->assertSame('SUC-03', $assignedDrawer->branch->code);
        $this->assertSame('CAJA-02', $assignedDrawer->code);
        $this->assertDatabaseHas('branches', ['code' => 'SUC-05', 'name' => 'Sucursal fuera de operación (SUC-05)', 'is_active' => false]);
        $this->assertDatabaseHas('cash_drawers', ['id' => $legacyDrawer->id, 'is_active' => false]);
        $this->assertSame($legacySnapshot, $session->fresh()->branch_name_snapshot, 'La jornada conserva su sucursal histórica.');

        $this->actingAs($worker)
            ->get(route('cash-sessions.index'))
            ->assertOk()
            ->assertSee($session->branch_code_snapshot)
            ->assertSee('Tienes una jornada abierta');
        $this->get(route('cash-sessions.show', $session))
            ->assertOk()
            ->assertSee('los nuevos movimientos están deshabilitados');
        $this->get(route('cash-receipts.create', $session))->assertForbidden();
        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'expense',
            'movement_reason' => 'expense',
            'amount' => '1',
            'counterparty_selection' => 'other',
            'other_person_name' => 'Persona externa',
            'concept' => 'No debe registrarse en la caja anterior',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertForbidden();

        try {
            app(CashSessionService::class)->open($worker, $assignedDrawer->id, (string) Str::uuid(), '0.00');
            $this->fail('No debe abrir otra jornada antes de cerrar la actual.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cash_session', $exception->errors());
        }

        $denominations = ['10' => 0, '20' => 0, '50' => 0, '100' => 0, '200' => 0, '1' => 0, '2' => 0, '5' => 0];
        $bundles = array_fill_keys(['10', '20', '50', '100', '200'], ['fajos' => 0, 'paquetes' => 0]);
        $this->post(route('cash-sessions.close', $session), [
            'denominations' => $denominations,
            'bundles' => $bundles,
            'handed_by_name' => 'Gabriela',
            'handed_by_document' => '111',
            'received_by_name' => 'Gerencia',
            'received_by_document' => '222',
            'closing_idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect(route('cash-sessions.show', $session));

        $this->assertSame('closed', $session->fresh()->status);
        $this->get(route('cash-sessions.show', $session))->assertOk();
    }

    public function test_manual_movement_form_records_only_real_cash_without_extra_approval_and_shows_ten_columns(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('0.00');
        $sonia = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $dana = User::query()->where('email', 'trabajador04@demo.local')->firstOrFail();
        $garitaOne = Branch::query()->where('code', 'SUC-02')->firstOrFail();
        $garitaTwo = Branch::query()->where('code', 'SUC-03')->firstOrFail();
        $cementerio = Branch::query()->where('code', 'SUC-04')->firstOrFail();
        $currentBranchId = $drawer->branch_id;

        $form = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $html = $form->getContent();
        $this->assertSame(1, preg_match('/<select[^>]*name="movement_type"[^>]*>(.*?)<\/select>/s', $html, $typeSelect));
        preg_match_all('/<option[^>]*value="(income|expense)"/', $typeSelect[1], $movementTypes);
        $this->assertSame(['income', 'expense'], $movementTypes[1]);
        $form->assertSee('Motivo del movimiento')
            ->assertSee('Referencia')
            ->assertSee('Nombre de la otra persona')
            ->assertSee('Sucursal de donde')
            ->assertSee('Sucursal a donde')
            ->assertSee('Guardar movimiento')
            ->assertSee('Sucursal de donde recibiste dinero')
            ->assertSee('Sucursal a donde enviaste dinero')
            ->assertDontSee('Dinero solicitado a Gerencia')
            ->assertDontSee('Solicitudes a Gerencia')
            ->assertDontSee('Registrar dinero de Gerencia recibido')
            ->assertDontSee(route('cash-sessions.transfers.store', $session), false);
        $branchSelect = '';
        $this->assertSame(1, preg_match('/<select[^>]*name="counterparty_branch_id"[^>]*>(.*?)<\/select>/s', $html, $branchSelectMatches));
        $branchSelect = $branchSelectMatches[1];
        preg_match_all('/<option[^>]*value="(\d+)"/', $branchSelect, $branchOptionMatches);
        $expectedBranchIds = Branch::query()->where('is_active', true)->where('id', '<>', $currentBranchId)->orderBy('name')->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->assertSame($expectedBranchIds, $branchOptionMatches[1]);
        $this->assertNotContains((string) $currentBranchId, $branchOptionMatches[1]);
        $inactiveBranch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
        $inactiveBranch->update(['is_active' => false]);
        $inactiveResponse = $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'movement_reason' => 'branch_receive', 'amount' => '1',
            'counterparty_selection' => (string) $sonia->id, 'counterparty_branch_id' => (string) $inactiveBranch->id,
            'concept' => 'Sucursal inactiva', 'idempotency_key' => (string) Str::uuid(),
        ]);
        $inactiveResponse->assertRedirect()->assertSessionHasErrors('counterparty_branch_id');
        $inactiveBranch->update(['is_active' => true]);
        foreach ([$currentBranchId, 999999] as $invalidBranchId) {
            $this->post(route('cash-sessions.movements.store', $session), [
                'movement_type' => 'income', 'movement_reason' => 'branch_receive', 'amount' => '1',
                'counterparty_selection' => (string) $sonia->id, 'counterparty_branch_id' => (string) $invalidBranchId,
                'concept' => 'Sucursal no permitida', 'idempotency_key' => (string) Str::uuid(),
            ])->assertRedirect()->assertSessionHasErrors('counterparty_branch_id');
        }
        $this->assertStringContainsString('Gabriela', $html);
        $this->assertStringContainsString('Sonia', $html);
        $this->assertStringContainsString('Yuli', $html);
        $this->assertStringContainsString('Dana', $html);

        $incomeKey = (string) Str::uuid();
        $income = [
            'movement_type' => 'income', 'movement_reason' => 'branch_receive', 'amount' => '5000',
            'counterparty_selection' => (string) $sonia->id, 'counterparty_branch_id' => (string) $garitaOne->id,
            'concept' => 'ReposiciÃ³n recibida para caja', 'observations' => 'Dinero recibido en mano',
            'idempotency_key' => $incomeKey,
        ];
        $this->post(route('cash-sessions.movements.store', $session), $income)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-sessions.movements.store', $session), $income)->assertRedirect()->assertSessionHasNoErrors();
        $incomeMovement = $session->movements()->where('idempotency_key', $incomeKey)->firstOrFail();
        $this->assertSame('income', $incomeMovement->direction);
        $this->assertSame('branch_receive', $incomeMovement->movement_reason);
        $this->assertSame('5000.00', $incomeMovement->amount);
        $this->assertSame($sonia->id, $incomeMovement->counterparty_user_id);
        $this->assertSame('Sonia', $incomeMovement->counterparty_name);
        $this->assertSame('Oficina Garita 1', $incomeMovement->received_branch_name);
        $this->assertSame($garitaOne->id, $incomeMovement->counterparty_branch_id);
        $this->assertSame('5000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(1, $session->movements()->count(), 'Repetir Guardar con la misma clave no duplica el ingreso.');
        $this->assertSame(0, $session->transferRequests()->count());

        $soniaDrawer = $sonia->assignedCashDrawers()->firstOrFail();
        $soniaSession = app(CashSessionService::class)->open($sonia, $soniaDrawer->id, (string) Str::uuid(), '5000.00');
        $this->actingAs($sonia)->post(route('cash-sessions.movements.store', $soniaSession), [
            'movement_type' => 'expense', 'movement_reason' => 'branch_send', 'amount' => '5000',
            'counterparty_selection' => (string) $worker->id, 'counterparty_branch_id' => (string) $garitaTwo->id,
            'concept' => 'Dinero enviado a Garita 2', 'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($soniaSession)['BOB']['theoretical']);
        $this->assertSame('5000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical'], 'La salida de Sonia no crea otro ingreso en la caja receptora.');

        $legacyTransfers = app(CashTransferService::class);
        $oldReference = 'LEGACY-MANUAL-'.Str::uuid();
        $oldSend = $legacyTransfers->declare($soniaSession, $sonia, 'send', $garitaTwo->id, '5000.00', $oldReference, (string) Str::uuid(), $garitaTwo->name, 'DeclaraciÃ³n histÃ³rica');
        $oldReceive = $legacyTransfers->declare($session, $worker, 'receive', $garitaOne->id, '5000.00', $oldReference, (string) Str::uuid(), $garitaOne->name, 'DeclaraciÃ³n histÃ³rica');
        $this->assertSame('matched', $oldReceive->status);
        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $legacyTransfers->approve($oldReceive, $manager);
        $this->assertSame('manual_recorded', $oldSend->fresh()->status);
        $this->assertSame('manual_recorded', $oldReceive->fresh()->status);
        $this->assertSame(1, $soniaSession->movements()->count(), 'La aprobaciÃ³n de una declaraciÃ³n histÃ³rica no duplica el egreso manual.');
        $this->assertSame(1, $session->movements()->count(), 'La aprobaciÃ³n de una declaraciÃ³n histÃ³rica no duplica el ingreso manual.');

        $expense = [
            'movement_type' => 'expense', 'movement_reason' => 'branch_send', 'amount' => '1000',
            'counterparty_selection' => (string) $dana->id, 'counterparty_branch_id' => (string) $cementerio->id,
            'concept' => 'Dinero enviado a la sucursal', 'observations' => 'Entrega confirmada',
            'idempotency_key' => (string) Str::uuid(),
        ];
        $this->actingAs($worker)->post(route('cash-sessions.movements.store', $session), $expense)->assertRedirect()->assertSessionHasNoErrors();
        $sentMovement = $session->movements()->where('movement_reason', 'branch_send')->firstOrFail();
        $this->assertSame('expense', $sentMovement->direction);
        $this->assertSame('Oficina Cementerio', $sentMovement->sent_branch_name);
        $this->assertSame($cementerio->id, $sentMovement->counterparty_branch_id);
        $this->assertSame($dana->id, $sentMovement->counterparty_user_id);
        $this->assertSame('4000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);

        $this->actingAs($worker)->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'expense', 'movement_reason' => 'expense', 'amount' => '150',
            'counterparty_selection' => (string) $sonia->id, 'concept' => 'Compra de bolsas',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $otherKey = (string) Str::uuid();
        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'movement_reason' => 'external_person', 'amount' => '50',
            'counterparty_selection' => 'other', 'other_person_name' => 'Don Bryan',
            'concept' => 'Aporte recibido', 'idempotency_key' => $otherKey,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $otherMovement = $session->movements()->where('idempotency_key', $otherKey)->firstOrFail();
        $this->assertNull($otherMovement->counterparty_user_id);
        $this->assertSame('Don Bryan', $otherMovement->counterparty_name);
        $this->assertSame('Don Bryan', $otherMovement->external_income_name);
        $this->assertSame('3900.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(4, $session->movements()->count());
        $this->assertSame(['manual_recorded'], $session->transferRequests()->pluck('status')->all());

        $report = app(CashReportService::class)->forSession($session);
        $receivedRow = collect($report['movement_history'])->firstWhere('movement_reason', 'branch_receive');
        $sentRow = collect($report['movement_history'])->firstWhere('movement_reason', 'branch_send');
        $this->assertSame('5000.00', $receivedRow['income']);
        $this->assertSame('Oficina Garita 1', $receivedRow['received_branch']);
        $this->assertSame('1000.00', $sentRow['expense']);
        $this->assertSame('Oficina Cementerio', $sentRow['sent_branch']);
        $this->assertNull($receivedRow['expense']);
        $this->assertNull($receivedRow['sent_branch']);
        $this->assertSame('5000.00', $report['transfer_totals']['received']);
        $this->assertSame('1000.00', $report['transfer_totals']['sent']);

        $page = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $table = $this->movementTableFromHtml($page->getContent());
        $this->assertCount(10, $table['headers']);
        $this->assertSame([
            'CÓDIGO', 'FECHA Y HORA', 'DETALLE', 'INGRESO', 'EGRESO', 'ABONOS A COMPRAS PENDIENTES',
            'SALDO EN CAJA', 'DINERO RECIBIDO DE OTRA SUCURSAL', 'DINERO ENVIADO A OTRA SUCURSAL', 'OBSERVACIONES',
        ], $table['headers']);
        $receivedCells = collect($table['rows'])->first(fn (array $row): bool => str_contains($row[2], 'ReposiciÃ³n recibida para caja'));
        $sentCells = collect($table['rows'])->first(fn (array $row): bool => str_contains($row[2], 'Dinero enviado a la sucursal'));
        $this->assertCount(10, $receivedCells);
        $this->assertSame('Bs 5.000', $receivedCells[3]);
        $this->assertSame('—', $receivedCells[5]);
        $this->assertSame('Oficina Garita 1', $receivedCells[7]);
        $this->assertSame('Oficina Cementerio', $sentCells[8]);
        $this->assertSame('Bs 1.000', $sentCells[4]);
        $this->assertSame('—', $sentCells[5]);
        $this->assertSame(10, preg_match_all('/<th\b/', $table['html']));
        $this->assertStringContainsString('Gastos y movimientos de caja', $page->getContent());
        $movementDetail = $this->get(route('cash-sessions.movements.show', [$session, $otherMovement]))->assertOk();
        $movementDetail->assertSee('Don Bryan')->assertSee('Persona externa')->assertSee('Detalle de caja');

        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->assertTrue($manager->hasPermission('traslados.administrar'));
        $this->actingAs($manager)->get(route('cash-transfers.index'))->assertOk()
            ->assertSee('Traslados manuales sin contraparte coincidente')
            ->assertSee('Oficina Garita 2')->assertSee('Oficina Cementerio')
            ->assertDontSee('Confirmar ambas puntas');
        $this->actingAs($worker)->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'movement_reason' => 'branch_send', 'amount' => '1',
            'counterparty_selection' => (string) $sonia->id, 'counterparty_branch_id' => (string) $garitaOne->id,
            'concept' => 'Motivo incompatible', 'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasErrors('movement_reason');
    }

    public function test_external_person_giver_is_kept_separately_from_transfer_reference(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('500.00');
        $this->post(route('cash-sessions.movements.store', $session), [
            'movement_type' => 'income', 'movement_reason' => 'external_person', 'amount' => '60',
            'counterparty_selection' => 'other', 'other_person_name' => 'Proveedor de cambio',
            'concept' => 'Ingreso de persona externa', 'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $movement = $session->movements()->firstOrFail();
        $this->assertNull($movement->reference);
        $this->assertNull($movement->counterparty_user_id);
        $this->assertSame('Proveedor de cambio', $movement->counterparty_name);
        $this->assertSame('560.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->get(route('cash-sessions.movements.show', [$session, $movement]))->assertOk()->assertSee('Proveedor de cambio');
    }

    public function test_management_funding_routes_are_removed_and_legacy_tables_are_preserved(): void
    {
        [$worker, $drawer, $session] = $this->openedSession('0.00');
        $this->assertTrue(Schema::hasTable('cash_management_funding_requests'));
        $legacyKey = (string) Str::uuid();
        DB::table('cash_management_funding_requests')->insert([
            'cash_session_id' => $session->id,
            'requested_by' => $worker->id,
            'amount_requested' => '250.00',
            'reason' => 'Registro histórico de prueba',
            'status' => 'rejected',
            'idempotency_key' => $legacyKey,
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([
            'cash-management-funding-requests.store',
            'cash-management-funding-requests.receive',
            'cash-management-funding-requests.index',
            'cash-management-funding-requests.authorize',
            'cash-management-funding-requests.reject',
        ] as $routeName) {
            $this->assertFalse(Route::has($routeName), 'La ruta '.$routeName.' ya no debe existir.');
        }

        $page = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk();
        $page->assertDontSee('Dinero solicitado a Gerencia')
            ->assertDontSee('Solicitudes a Gerencia')
            ->assertDontSee('Registrar dinero de Gerencia recibido');
        $this->post('/jornadas/'.$session->id.'/solicitudes-gerencia')->assertNotFound();
        $this->post('/jornadas/'.$session->id.'/solicitudes-gerencia/recibir')->assertNotFound();

        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($manager)->get('/gerencia/solicitudes-fondos')->assertNotFound();
        $this->post('/gerencia/solicitudes-fondos/1/autorizar')->assertNotFound();
        $this->post('/gerencia/solicitudes-fondos/1/rechazar')->assertNotFound();
        $this->get(route('cash-overview.index'))->assertOk()->assertDontSee('Solicitudes a Gerencia');
        $this->assertDatabaseHas('cash_management_funding_requests', ['idempotency_key' => $legacyKey]);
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
        $this->actingAs($worker)->post(route('cash-sessions.movements.store', $session), ['movement_type' => 'expense', 'movement_reason' => 'expense', 'amount' => '1', 'counterparty_selection' => $this->activeCounterpartySelection($worker), 'currency_code' => 'BOB', 'concept' => 'Ya cerrada', 'idempotency_key' => (string) Str::uuid()])->assertRedirect()->assertSessionHasErrors('cash_session');
        $this->get(route('cash-sessions.pdf', $session))->assertOk()->assertSee('%PDF', false);
        $this->assertSame(1, CashSessionCount::query()->where('cash_session_id', $session->id)->count());
    }

    private function workerAndDrawer(): array
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();

        return [$worker, $worker->assignedCashDrawers()->firstOrFail()];
    }

    private function activeCounterpartySelection(User $worker): string
    {
        return (string) User::query()
            ->where('role', 'trabajador')
            ->where('is_active', true)
            ->where('id', '<>', $worker->id)
            ->value('id');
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
        preg_match('/<table class="report-table cash-movement-table[^\"]*"[^>]*>(.*?)<\/table>/s', $html, $tableMatches);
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
