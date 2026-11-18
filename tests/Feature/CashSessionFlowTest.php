<?php

namespace Tests\Feature;

use App\Models\CashDemoOpeningBalance;
use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Models\CashSessionCount;
use App\Models\User;
use App\Services\CashBalanceService;
use App\Services\CashClosureService;
use App\Services\CashMovementService;
use App\Services\CashOverviewService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CashSessionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_opening_keeps_three_currencies_separate_and_prevents_duplicate_journals(): void
    {
        [$worker, $drawer] = $this->demoWorkerAndDrawer();
        $key = (string) Str::uuid();
        $service = app(CashSessionService::class);

        $session = $service->open($worker, $drawer->id, $key);
        $this->assertSame('open', $session->status);
        $this->assertDatabaseHas('cash_session_balances', [
            'cash_session_id' => $session->id,
            'currency_code' => 'BOB',
            'opening_amount' => '1000.00',
            'opening_source' => 'saldo_inicial_demo',
        ]);
        $this->assertDatabaseHas('cash_session_balances', ['cash_session_id' => $session->id, 'currency_code' => 'USD', 'opening_amount' => '0.00']);
        $this->assertDatabaseHas('cash_session_balances', ['cash_session_id' => $session->id, 'currency_code' => 'PEN', 'opening_amount' => '0.00']);
        $this->assertSame($session->id, $service->open($worker, $drawer->id, $key)->id);
        $this->assertSame(1, CashSession::query()->count());

        try {
            $service->open($worker, $drawer->id, (string) Str::uuid());
            $this->fail('No debe permitirse una segunda jornada para la misma caja y fecha.');
        } catch (ValidationException) {
            $this->assertSame(1, CashSession::query()->count());
        }
    }

    public function test_expense_updates_derived_balance_and_retry_does_not_duplicate(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        $service = app(CashMovementService::class);
        $key = (string) Str::uuid();

        $first = $service->record($session, $worker, 'expense', '50.00', 'BOB', 'Compra de útiles de demostración', 'REF-50', $key);
        $retry = $service->record($session, $worker, 'expense', '50.00', 'BOB', 'Compra de útiles de demostración', 'REF-50', $key);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame(1, $session->movements()->count());
        $balances = app(CashBalanceService::class)->forSession($session);
        $this->assertSame('950.00', $balances['BOB']['theoretical']);
        $this->assertSame('0.00', $balances['USD']['theoretical']);
        $this->assertSame('0.00', $balances['PEN']['theoretical']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'movimiento_caja_registrado', 'user_id' => $worker->id]);

        try {
            $service->record($session, $worker, 'income', '50.00', 'BOB', 'Contenido distinto', null, $key);
            $this->fail('Una clave idempotente no debe aceptar un payload diferente.');
        } catch (ValidationException) {
            $this->assertSame(1, $session->movements()->count());
        }
    }

    public function test_currency_movements_never_change_another_currency_balance(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        $service = app(CashMovementService::class);

        $service->record($session, $worker, 'income', '120.25', 'USD', 'Ingreso ficticio USD', null, (string) Str::uuid());
        $service->record($session, $worker, 'income', '80.50', 'PEN', 'Ingreso ficticio PEN', null, (string) Str::uuid());
        $balances = app(CashBalanceService::class)->forSession($session);
        $report = app(CashReportService::class)->forSession($session);

        $this->assertSame('1000.00', $balances['BOB']['theoretical']);
        $this->assertSame('120.25', $balances['USD']['theoretical']);
        $this->assertSame('80.50', $balances['PEN']['theoretical']);
        $usdMovementId = $session->movements()->where('currency_code', 'USD')->value('id');
        $this->assertSame('120.25', $report['movement_balances'][$usdMovementId]);
    }

    public function test_expense_cannot_make_a_currency_balance_negative(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();

        try {
            app(CashMovementService::class)->record($session, $worker, 'expense', '1000.01', 'BOB', 'Exceso', null, (string) Str::uuid());
            $this->fail('Un egreso mayor al efectivo disponible debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertSame(0, $session->movements()->count());
    }

    public function test_close_records_difference_and_next_opening_inherits_counted_cash(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        app(CashMovementService::class)->record($session, $worker, 'expense', '50.00', 'BOB', 'Egreso ficticio', null, (string) Str::uuid());
        $closingKey = (string) Str::uuid();
        $service = app(CashClosureService::class);
        $counts = ['BOB' => '900.00', 'USD' => '0.00', 'PEN' => '0.00'];

        $closed = $service->close($session, $worker, $counts, 'Diferencia ficticia de prueba', $closingKey, null);
        $this->assertSame('closed', $closed->status);
        $this->assertDatabaseHas('cash_session_counts', [
            'cash_session_id' => $session->id,
            'currency_code' => 'BOB',
            'theoretical_amount' => '950.00',
            'counted_amount' => '900.00',
            'difference_amount' => '-50.00',
        ]);
        $this->assertSame($session->id, $service->close($session, $worker, $counts, 'Diferencia ficticia de prueba', $closingKey, null)->id);
        $this->assertSame(3, CashSessionCount::query()->where('cash_session_id', $session->id)->count());

        try {
            $service->close($session, $worker, ['BOB' => '950.00', 'USD' => '0.00', 'PEN' => '0.00'], 'Otro conteo', $closingKey, null);
            $this->fail('La clave de cierre no debe aceptar datos diferentes.');
        } catch (ValidationException) {
            $this->assertSame(3, CashSessionCount::query()->where('cash_session_id', $session->id)->count());
        }

        $this->travel(1)->days();
        $next = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid());
        $bobOpening = $next->balances()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('900.00', $bobOpening->opening_amount);
        $this->assertSame('previous_close', $bobOpening->opening_source);
        $this->assertSame($session->id, $bobOpening->previous_session_id);
        $report = app(CashReportService::class)->forSession($next);
        $this->assertSame('-50.00', $report['previous_differences']['BOB']);
    }

    public function test_next_day_opens_from_the_previous_declared_balance(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        app(CashMovementService::class)->record($session, $worker, 'expense', '50.00', 'BOB', 'Egreso de prueba', null, (string) Str::uuid());
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '950.00', 'USD' => '0.00', 'PEN' => '0.00'], null, (string) Str::uuid(), null);

        $this->travel(1)->days();
        $next = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid());

        $this->assertSame('950.00', $next->balances()->where('currency_code', 'BOB')->value('opening_amount'));
    }

    public function test_closed_journal_rejects_ordinary_movements(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '1000.00', 'USD' => '0.00', 'PEN' => '0.00'], null, (string) Str::uuid(), null);

        $this->actingAs($worker)->post(route('cash-sessions.movements.store', $session), [
            'direction' => 'income',
            'amount' => '1.00',
            'currency_code' => 'BOB',
            'concept' => 'Intento posterior al cierre',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasErrors('cash_session');
        $this->assertSame(0, $session->movements()->count());
    }

    public function test_worker_cannot_view_or_change_another_workers_journal(): void
    {
        [$workerA, $drawerA, $sessionA] = $this->openedDemoSession();
        $workerB = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();

        $this->actingAs($workerB)->get(route('cash-sessions.show', $sessionA))->assertForbidden();
        $this->post(route('cash-sessions.movements.store', $sessionA), [
            'direction' => 'income',
            'amount' => '5.00',
            'currency_code' => 'BOB',
            'concept' => 'Acceso cruzado',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertForbidden();
        $this->assertSame(0, $sessionA->movements()->count());
    }

    public function test_count_photo_is_private_and_pdf_uses_persisted_report(): void
    {
        Storage::fake('local');
        [$worker, $drawer, $session] = $this->openedDemoSession();
        $image = UploadedFile::fake()->image('efectivo.png');
        app(CashClosureService::class)->close(
            $session,
            $worker,
            ['BOB' => '1000.00', 'USD' => '0.00', 'PEN' => '0.00'],
            null,
            (string) Str::uuid(),
            $image,
        );
        $session->refresh();

        $this->actingAs($worker)->get(route('cash-sessions.photo', $session))->assertOk();
        Storage::disk('local')->assertExists($session->photo_path);
        $otherWorker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $this->actingAs($otherWorker)->get(route('cash-sessions.photo', $session))->assertForbidden();
        $this->actingAs($worker);
        $this->get(route('cash-sessions.pdf', $session))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('%PDF', false);
        $this->get(route('cash-sessions.show', $session))
            ->assertOk()
            ->assertSee('Firmas')
            ->assertSee('Responsable de caja')
            ->assertSee('Revisión y recepción del cierre');
    }

    public function test_worker_can_open_record_and_close_from_the_web_screens(): void
    {
        [$worker, $drawer] = $this->demoWorkerAndDrawer();

        $this->post(route('cash-sessions.open'), [
            'cash_drawer_id' => $drawer->id,
            'opening_idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $session = CashSession::query()->firstOrFail();
        $this->assertSame($worker->id, $session->user_id);

        $this->post(route('cash-sessions.movements.store', $session), [
            'direction' => 'expense',
            'amount' => '50.00',
            'currency_code' => 'BOB',
            'concept' => 'Egreso de demostración',
            'reference' => 'DEMO-50',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect(route('cash-sessions.show', $session));

        $this->get(route('cash-sessions.show', $session))->assertOk()->assertSee('950,00');
        $this->post(route('cash-sessions.close', $session), [
            'counted_amounts' => ['BOB' => '950.00', 'USD' => '0.00', 'PEN' => '0.00'],
            'closing_idempotency_key' => (string) Str::uuid(),
            'observations' => 'Cierre de demostración',
        ])->assertRedirect(route('cash-sessions.show', $session));
        $this->assertSame('closed', $session->fresh()->status);
    }

    public function test_daily_report_renders_all_movements_without_a_fixed_row_limit(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        $service = app(CashMovementService::class);
        foreach (range(1, 40) as $number) {
            $service->record($session, $worker, 'income', '0.01', 'BOB', 'Movimiento demo '.$number, null, (string) Str::uuid());
        }

        $this->get(route('cash-sessions.show', $session))->assertOk()->assertSee('Movimiento demo 40');
        $this->assertSame(40, $session->movements()->count());
    }

    public function test_open_journal_blocks_deactivation_and_assignment_changes(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $otherWorker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $this->actingAs($admin);

        $this->patch(route('cash-drawers.toggle', $drawer), ['reason' => 'Prueba de jornada activa'])
            ->assertSessionHasErrors('cash_drawer');
        $this->patch(route('branches.toggle', $drawer->branch), ['reason' => 'Prueba de jornada activa'])
            ->assertSessionHasErrors('branch');
        $this->patch(route('staff.toggle', $worker), ['reason' => 'Prueba de jornada activa'])
            ->assertSessionHasErrors('user');
        $this->put(route('cash-drawers.update', $drawer), [
            'branch_id' => $drawer->branch_id,
            'code' => $drawer->code,
            'name' => $drawer->name,
            'currencies' => ['BOB', 'USD', 'PEN'],
            'user_id' => $otherWorker->id,
        ])->assertSessionHasErrors('user_id');
        $this->assertSame('open', $session->fresh()->status);
    }

    public function test_report_keeps_branch_and_drawer_names_as_opened(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $branch = $drawer->branch;

        $this->actingAs($admin)->put(route('branches.update', $branch), [
            'code' => 'SUC-01-EDIT',
            'name' => 'Sucursal renombrada',
            'address' => 'Dirección ficticia',
        ])->assertRedirect();
        $this->put(route('cash-drawers.update', $drawer), [
            'branch_id' => $branch->id,
            'code' => 'CAJA-RENAMED',
            'name' => 'Caja renombrada',
            'currencies' => ['BOB', 'USD', 'PEN'],
            'user_id' => $worker->id,
        ])->assertRedirect();

        $this->actingAs($worker)->get(route('cash-sessions.show', $session))
            ->assertOk()
            ->assertSee('Sucursal Demo 01')
            ->assertSee('CAJA-01');
    }

    public function test_manager_overview_reports_six_branches_and_separate_totals(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $overview = app(CashOverviewService::class)->forManagement();

        $this->assertCount(6, $overview['branches']);
        $this->assertSame('6000.00', $overview['totals']['BOB']['current']);
        $this->assertSame('0.00', $overview['totals']['USD']['current']);
        $this->assertSame('0.00', $overview['totals']['PEN']['current']);
        $this->actingAs($admin)->get(route('cash-overview.index'))->assertOk()->assertSee('6.000,00');
    }

    public function test_manager_consolidated_balance_matches_closed_branch_cash(): void
    {
        [$worker, $drawer, $session] = $this->openedDemoSession();
        app(CashMovementService::class)->record($session, $worker, 'expense', '50.00', 'BOB', 'Egreso de prueba', null, (string) Str::uuid());
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '950.00', 'USD' => '0.00', 'PEN' => '0.00'], null, (string) Str::uuid(), null);

        $overview = app(CashOverviewService::class)->forManagement();
        $this->assertSame('5950.00', $overview['totals']['BOB']['current']);
        $this->assertSame('950.00', $overview['totals']['BOB']['last_close']);
        $this->assertSame('0.00', $overview['totals']['USD']['current']);
    }

    /** @return array{User, CashDrawer, CashSession} */
    private function openedDemoSession(): array
    {
        [$user, $drawer] = $this->demoWorkerAndDrawer();
        $session = app(CashSessionService::class)->open($user, $drawer->id, (string) Str::uuid());

        return [$user, $drawer, $session];
    }

    /** @return array{User, CashDrawer} */
    private function demoWorkerAndDrawer(): array
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $this->actingAs($user);
        $drawer = $user->assignedCashDrawers()->firstOrFail();
        $this->assertSame('1000.00', CashDemoOpeningBalance::query()->where('cash_drawer_id', $drawer->id)->where('currency_code', 'BOB')->value('amount'));

        return [$user, $drawer];
    }
}
