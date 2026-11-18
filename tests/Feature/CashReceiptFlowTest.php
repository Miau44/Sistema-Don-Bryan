<?php

namespace Tests\Feature;

use App\Models\CashDemoOpeningBalance;
use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\CodeSequence;
use App\Models\InternalIdentifier;
use App\Models\User;
use App\Services\CashBalanceService;
use App\Services\CashClosureService;
use App\Services\CashOverviewService;
use App\Services\CashReceiptService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class CashReceiptFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_sale_and_purchase_create_linked_receipts_and_cash_movements(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $sale = $this->receipt($session, $worker, ['operation_type' => 'sale', 'cancelled_total' => '2000.00']);
        $this->assertSame('12000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $purchase = $this->receipt($session, $worker, ['operation_type' => 'purchase', 'cancelled_total' => '3000.00']);

        $this->assertNotSame($sale->identifier->code, $purchase->identifier->code);
        $this->assertSame('receipt', $sale->cashMovement->source_type);
        $this->assertSame((string) $sale->id, $sale->cashMovement->source_id);
        $this->assertSame($sale->cashMovement->id, $sale->cash_movement_id);
        $this->assertSame('income', $sale->cashMovement->direction);
        $this->assertSame('expense', $purchase->cashMovement->direction);
        $this->assertSame('9000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $report = app(CashReportService::class)->forSession($session);
        $this->assertCount(2, $report['receipts']);
        $this->assertSame('2000.00', $report['totals']['BOB']['income']);
        $this->assertSame('3000.00', $report['totals']['BOB']['expense']);
        $this->assertCount(0, $report['cash_movements']);
        $this->assertSame('9000.00', $report['balances']['BOB']['theoretical']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'recibo_comercial_confirmado', 'user_id' => $worker->id]);
    }

    public function test_receipt_and_movement_are_idempotent_and_50_receipts_are_reported(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $key = (string) Str::uuid();
        $payload = ['operation_type' => 'sale', 'cancelled_total' => '1.00', 'idempotency_key' => $key];
        $first = $this->receipt($session, $worker, $payload);
        $retry = $this->receipt($session, $worker, $payload);
        $this->assertSame($first->id, $retry->id);
        $this->assertSame($first->cash_movement_id, $retry->cash_movement_id);
        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(1, $session->movements()->count());

        foreach (range(2, 50) as $number) {
            $this->receipt($session, $worker, [
                'operation_type' => $number % 2 === 0 ? 'sale' : 'purchase',
                'cancelled_total' => '1.00',
                'weight_total' => sprintf('%d.250000', $number),
            ]);
        }

        $report = app(CashReportService::class)->forSession($session);
        $codes = $report['receipts']->map(fn ($receipt) => $receipt->identifier->code);
        $this->assertCount(50, $report['receipts']);
        $this->assertCount(50, $codes->unique());
        $this->assertSame(50, $session->movements()->count());
        $this->assertSame(50, InternalIdentifier::query()->whereHas('operationType', fn ($query) => $query->where('code', 'RECIBO'))->count());
        $this->get(route('cash-sessions.show', $session))->assertOk()->assertSee($codes->last());
    }

    public function test_http_double_submit_persists_one_receipt_and_only_its_paid_amount(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $data = $this->formData(['operation_type' => 'sale', 'cancelled_total' => '2000.00']);

        $first = $this->actingAs($worker)->post(route('cash-receipts.store', $session), $data);
        $first->assertRedirect();
        $second = $this->post(route('cash-receipts.store', $session), $data);
        $second->assertRedirect();

        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(1, $session->movements()->count());
        $this->assertSame('12000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $receipt = CashReceipt::query()->firstOrFail();
        $second->assertRedirect(route('cash-receipts.show', [$session, $receipt]));
    }

    public function test_receipt_cash_effects_remain_separate_by_currency(): void
    {
        [$worker, $session] = $this->openSession('10000.00', ['USD' => '20.00', 'PEN' => '30.00']);

        $this->receipt($session, $worker, ['operation_type' => 'sale', 'currency_code' => 'USD', 'cancelled_total' => '10.25']);
        $this->receipt($session, $worker, ['operation_type' => 'purchase', 'currency_code' => 'PEN', 'cancelled_total' => '5.50']);

        $balances = app(CashBalanceService::class)->forSession($session);
        $this->assertSame('10000.00', $balances['BOB']['theoretical']);
        $this->assertSame('30.25', $balances['USD']['theoretical']);
        $this->assertSame('24.50', $balances['PEN']['theoretical']);
    }

    public function test_receipt_codes_are_globally_unique_across_branches(): void
    {
        [$workerOne, $sessionOne] = $this->openSession('10000.00');
        $first = $this->receipt($sessionOne, $workerOne);
        $workerTwo = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $drawerTwo = $workerTwo->assignedCashDrawers()->firstOrFail();
        $this->actingAs($workerTwo);
        $sessionTwo = app(CashSessionService::class)->open($workerTwo, $drawerTwo->id, (string) Str::uuid());
        $second = $this->receipt($sessionTwo, $workerTwo);

        $this->assertNotSame($first->identifier->code, $second->identifier->code);
        $this->assertSame('global', $first->identifier->operationType->scope);
        $this->assertSame(1, CodeSequence::query()->where('scope_key', 'GLOBAL')->count());
        $this->assertSame(2, InternalIdentifier::query()->whereHas('operationType', fn ($query) => $query->where('code', 'RECIBO'))->count());
    }

    public function test_overspending_rolls_back_receipt_identifier_and_cash_movement(): void
    {
        [$worker, $session] = $this->openSession('10000.00');

        try {
            $this->receipt($session, $worker, ['operation_type' => 'purchase', 'cancelled_total' => '10000.01']);
            $this->fail('Un pago sin saldo suficiente debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertSame(0, CashReceipt::query()->count());
        $this->assertSame(0, $session->movements()->count());
        $this->assertSame(0, InternalIdentifier::query()->whereHas('operationType', fn ($query) => $query->where('code', 'RECIBO'))->count());
    }

    public function test_worker_cannot_view_or_create_a_receipt_in_another_branch(): void
    {
        [$workerOne, $sessionOne] = $this->openSession('10000.00');
        $receipt = $this->receipt($sessionOne, $workerOne);
        $workerTwo = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();

        $this->actingAs($workerTwo)->get(route('cash-receipts.show', [$sessionOne, $receipt]))->assertForbidden();
        $this->post(route('cash-receipts.store', $sessionOne), $this->formData())->assertForbidden();
        $this->assertSame(1, CashReceipt::query()->count());
    }

    public function test_admin_can_view_receipts_and_report_lists_each_receipt_code(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['operation_type' => 'sale', 'cancelled_total' => '2000.00']);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();

        $this->actingAs($admin)->get(route('cash-receipts.show', [$session, $receipt]))
            ->assertOk()
            ->assertSee($receipt->identifier->code)
            ->assertSee('2.000,00');
        $this->get(route('cash-sessions.show', $session))
            ->assertOk()
            ->assertSee($receipt->identifier->code)
            ->assertSee('Campos pendientes de fórmula');
    }

    public function test_management_consolidates_confirmed_receipt_movements_per_currency(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $this->receipt($session, $worker, ['operation_type' => 'sale', 'cancelled_total' => '2000.00']);
        $this->receipt($session, $worker, ['operation_type' => 'purchase', 'cancelled_total' => '3000.00']);
        app(CashClosureService::class)->close(
            $session,
            $worker,
            ['BOB' => '9000.00', 'USD' => '0.00', 'PEN' => '0.00'],
            null,
            (string) Str::uuid(),
            null,
        );

        $summary = app(CashOverviewService::class)->forManagement();
        $this->assertCount(6, $summary['branches']);
        $this->assertSame('14000.00', $summary['totals']['BOB']['current']);
        $this->assertSame('9000.00', $summary['totals']['BOB']['last_close']);
        $this->assertSame('0.00', $summary['totals']['USD']['current']);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)->get(route('cash-overview.index'))->assertOk()->assertSee('14.000,00');
    }

    public function test_closed_report_pdf_receipt_pdf_and_generated_xlsx_share_persisted_values(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $sale = $this->receipt($session, $worker, ['operation_type' => 'sale', 'cancelled_total' => '2000.00']);
        $purchase = $this->receipt($session, $worker, ['operation_type' => 'purchase', 'cancelled_total' => '3000.00']);
        app(CashClosureService::class)->close(
            $session,
            $worker,
            ['BOB' => '9000.00', 'USD' => '0.00', 'PEN' => '0.00'],
            'Cierre de recibos ficticios',
            (string) Str::uuid(),
            null,
        );
        $session->refresh();

        $this->actingAs($worker)->get(route('cash-sessions.show', $session))
            ->assertOk()
            ->assertSee($sale->identifier->code)
            ->assertSee($purchase->identifier->code)
            ->assertSee('9.000,00');
        $this->get(route('cash-sessions.pdf', $session))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('%PDF', false);
        $this->get(route('cash-receipts.pdf', [$session, $sale]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('%PDF', false);
        $excelResponse = $this->get(route('cash-sessions.excel', $session));
        $this->assertSame(200, $excelResponse->getStatusCode(), print_r($excelResponse->headers->all(), true));
        $excelResponse->assertDownload('reporte-diario-'.$session->uuid.'.xlsx');

        $binary = $excelResponse->streamedContent();
        $this->assertSame("PK\x03\x04", substr($binary, 0, 4));
        $path = tempnam(sys_get_temp_dir(), 'cash-report-');
        try {
            file_put_contents($path, $binary);
            $opened = IOFactory::load($path);
            $sheet = $opened->getSheetByName('Reporte Diario');
            $this->assertNotNull($sheet);
            $this->assertSame($sale->identifier->code, $sheet->getCell('A8')->getValue());
            $this->assertSame('10.125000', $sheet->getCell('B8')->getValue());
            $this->assertSame('2000.00', $sheet->getCell('D8')->getValue());
            $this->assertSame('Pendiente de definición', $sheet->getCell('G8')->getValue());
            $this->assertSame('Venta', $sheet->getCell('N8')->getValue());
            $this->assertSame('9000.00', $sheet->getCell('E13')->getValue());
            $this->assertSame('9000.00', $sheet->getCell('F13')->getValue());
            $this->assertSame($purchase->identifier->code, $sheet->getCell('A9')->getValue());
        } finally {
            @unlink($path);
        }
    }

    public function test_closed_session_does_not_accept_new_receipts(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        app(CashClosureService::class)->close(
            $session,
            $worker,
            ['BOB' => '10000.00', 'USD' => '0.00', 'PEN' => '0.00'],
            null,
            (string) Str::uuid(),
            null,
        );

        $this->actingAs($worker)->post(route('cash-receipts.store', $session), $this->formData())
            ->assertNotFound();
        $this->assertSame(0, CashReceipt::query()->count());
    }

    /** @return array{User, CashSession} */
    private function openSession(string $openingAmount, array $otherOpeningAmounts = []): array
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        CashDemoOpeningBalance::query()->where('cash_drawer_id', $drawer->id)->where('currency_code', 'BOB')->update(['amount' => $openingAmount]);
        foreach ($otherOpeningAmounts as $currency => $amount) {
            CashDemoOpeningBalance::query()->where('cash_drawer_id', $drawer->id)->where('currency_code', $currency)->update(['amount' => $amount]);
        }
        $this->actingAs($worker);
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid());

        return [$worker, $session];
    }

    private function receipt(CashSession $session, User $worker, array $overrides = []): CashReceipt
    {
        return app(CashReceiptService::class)->create($session, $worker, $this->formData($overrides));
    }

    private function formData(array $overrides = []): array
    {
        return array_merge([
            'operation_type' => 'sale',
            'currency_code' => 'BOB',
            'weight_total' => '10.125000',
            'price_per_gram' => '200.500000',
            'cancelled_total' => '100.00',
            'gold_purity' => '91.600000',
            'idempotency_key' => (string) Str::uuid(),
        ], $overrides);
    }
}
