<?php

namespace Tests\Feature;

use App\Models\CashReceipt;
use App\Models\CashReceiptPayment;
use App\Models\CashSession;
use App\Models\InternalIdentifier;
use App\Models\User;
use App\Services\CashBalanceService;
use App\Services\CashClosureService;
use App\Services\CashReceiptService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use App\Services\MoneyAmount;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class CashReceiptFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_decimal_product_is_exact_and_rounds_to_cents(): void
    {
        $this->assertSame(811300, MoneyAmount::multiplyDecimalsToCents('6.100000', '1330.000000'));
        $this->assertSame(100, MoneyAmount::multiplyDecimalsToCents('0.333333', '3.000000'));
        $this->assertSame('100', MoneyAmount::localizedDecimal('100.000000'));
        $this->assertSame('6,1', MoneyAmount::localizedDecimal('6.100000'));
        $this->assertSame('1.330,00', MoneyAmount::localizedDecimal('1330.000000', 2, 2));
        $this->assertSame('1.331,00', MoneyAmount::localizedRoundedDecimal('1330.999999', 2));
    }

    public function test_purchase_calculates_subtotal_and_posts_one_bob_expense(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $receipt = $this->receipt($session, $worker, ['weight_total' => '6.100000', 'price_per_gram' => '1330.000000', 'gold_purity' => '96.000000']);

        $this->assertSame('8113.00', $receipt->subtotal);
        $this->assertSame('8113.00', $receipt->cancelled_total);
        $this->assertSame('BOB', $receipt->currency_code);
        $this->assertSame('purchase', $receipt->operation_type);
        $this->assertSame('expense', $receipt->cashMovement->direction);
        $this->assertSame('11887.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(1, $session->movements()->count());
    }

    public function test_progressive_weight_and_paid_amount_are_correct_by_stable_receipt_order(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $first = $this->receipt($session, $worker, ['weight_total' => '6.100000', 'price_per_gram' => '1330.000000']);
        $second = $this->receipt($session, $worker, ['weight_total' => '2.000000', 'price_per_gram' => '1500.000000']);
        $report = app(CashReportService::class)->forSession($session);

        $this->assertSame('6.100000', $report['receipt_running'][$first->id]['weight']);
        $this->assertSame('8113.00', $report['receipt_running'][$first->id]['paid']);
        $this->assertSame('8.100000', $report['receipt_running'][$second->id]['weight']);
        $this->assertSame('11113.00', $report['receipt_running'][$second->id]['paid']);
        $this->assertSame('11113.00', $report['balances']['BOB']['expense']);
        $this->assertSame('8887.00', $report['balances']['BOB']['theoretical']);
    }

    public function test_http_purchase_ignores_client_amount_and_prints_two_copies_of_same_receipt(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $payload = $this->httpData(['weight_total' => '6.100000', 'price_per_gram' => '1330.000000', 'gold_purity' => '96.000000', 'cancelled_total' => '0.01', 'currency_code' => 'USD', 'operation_type' => 'sale']);
        $response = $this->actingAs($worker)->post(route('cash-receipts.store', $session), $payload);
        $receipt = CashReceipt::query()->firstOrFail();
        $response->assertRedirect(route('cash-receipts.show', [$session, $receipt]));
        $this->assertSame('8113.00', $receipt->fresh()->cancelled_total);
        $this->assertSame('purchase', $receipt->fresh()->operation_type);
        $this->assertSame('BOB', $receipt->fresh()->currency_code);

        $html = $this->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->getContent();
        $this->assertStringContainsString('COPIA CLIENTE', $html);
        $this->assertStringContainsString('COPIA REGISTRO / ARCHIVO', $html);
        $this->assertStringContainsString('page-break-before: always', $html);
        $clientStart = strpos($html, '<article class="slip');
        $recordStart = strpos($html, 'COPIA REGISTRO / ARCHIVO', $clientStart);
        $recordEnd = strpos($html, '</article>', $recordStart);
        $this->assertNotFalse($clientStart);
        $this->assertNotFalse($recordStart);
        $this->assertNotFalse($recordEnd);
        $clientCopy = substr($html, $clientStart, $recordStart - $clientStart);
        $recordCopy = substr($html, $recordStart, $recordEnd - $recordStart);
        $receiptCode = $receipt->identifier->code;
        $this->assertStringNotContainsString($receiptCode, $clientCopy);
        $this->assertSame(1, substr_count($recordCopy, $receiptCode));
        $this->assertStringNotContainsString('MISMO RECIBO', $html);
        $titleStart = strpos($html, '<title>');
        $titleEnd = strpos($html, '</title>', $titleStart);
        $this->assertStringNotContainsString($receiptCode, substr($html, $titleStart, $titleEnd - $titleStart));
        $this->assertStringContainsString('<th>PESO<br>(g)</th>', $html);
        $this->assertStringContainsString('6,10', $html);
        $this->assertStringContainsString('1.330,00', $html);
        $this->assertStringContainsString('8.113,00', $html);
        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(1, $session->movements()->count());
        $this->get(route('cash-receipts.show', [$session, $receipt]))->assertOk()->assertSee('Imprimir 2 copias');
    }

    public function test_initial_partial_payment_is_recorded_as_a_cash_payment_and_updates_receipt_status(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $this->actingAs($worker)->get(route('cash-receipts.create', $session))->assertOk()
            ->assertSee('name="initial_payment_amount"', false)
            ->assertSee('Pago inicial o anticipo');
        $this->actingAs($worker)->post(route('cash-receipts.store', $session), $this->httpData(['initial_payment_amount' => '10.00']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $receipt = CashReceipt::query()->firstOrFail();
        $this->assertSame('100.00', $receipt->subtotal);
        $this->assertSame('10.00', $receipt->cancelled_total);
        $this->assertSame('10.00', $receipt->advance_amount);
        $this->assertSame('90.00', $receipt->remaining_amount);
        $this->assertSame('Parcial', $receipt->payment_status);
        $this->assertSame(1, CashReceiptPayment::query()->where('cash_receipt_id', $receipt->id)->count());
        $this->assertSame('initial', $receipt->payments()->firstOrFail()->payment_type);
        $this->assertSame('10.00', $receipt->payments()->firstOrFail()->amount);
        $this->assertSame('9990.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('10.00', $report['receipt_totals']['paid']);
        $this->assertSame('Parcial', $report['receipt_running'][$receipt->id]['payment_status']);
        $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('<th>Estado</th>', false)->assertSee('Parcial');

        $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))->assertOk()
            ->assertSee('Parcial')->assertSee('90,00')->assertSee('Guardar abono');
    }

    public function test_installment_on_a_later_day_is_audited_and_idempotent(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, ['initial_payment_amount' => '30.00']);
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '970.00'], null, (string) Str::uuid(), null);

        $this->travelTo(now()->addDay());
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $nextSession = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '970.00');
        $paymentPage = $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))->assertOk();
        $paymentPage->assertSee(route('cash-receipts.installments.store', [$nextSession, $receipt]), false);
        $payload = ['amount' => '70.00', 'idempotency_key' => (string) Str::uuid()];

        $this->post(route('cash-receipts.installments.store', [$nextSession, $receipt]), ['amount' => '71.00', 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect()->assertSessionHasErrors('amount');
        $this->assertSame('970.00', app(CashBalanceService::class)->forSession($nextSession)['BOB']['theoretical']);

        $this->post(route('cash-receipts.installments.store', [$nextSession, $receipt]), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-receipts.installments.store', [$nextSession, $receipt]), $payload)->assertRedirect()->assertSessionHasNoErrors();

        $receipt->refresh();
        $this->assertSame('100.00', $receipt->cancelled_total);
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('Pagado', $receipt->payment_status);
        $this->assertSame(2, $receipt->payments()->count());
        $this->assertSame('900.00', app(CashBalanceService::class)->forSession($nextSession)['BOB']['theoretical']);
        $installment = $receipt->payments()->where('payment_type', 'installment')->firstOrFail();
        $this->assertSame('70.00', $installment->amount);
        $this->assertSame((int) $nextSession->id, (int) $installment->cash_session_id);
        $this->assertSame(1, $nextSession->movements()->where('source_type', 'receipt_payment')->count());
        $this->assertSame(1, \App\Models\AuditLog::query()->where('action', 'recibo_abono_registrado')->count());

        $show = $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))->assertOk();
        $show->assertSee('Pagado')->assertSee('Abono')->assertDontSee('Guardar abono');
    }

    public function test_insufficient_cash_rejects_purchase_without_consuming_code_or_creating_movement(): void
    {
        [$worker, $session] = $this->openSession('100.00');
        try {
            $this->receipt($session, $worker, ['weight_total' => '1.000000', 'price_per_gram' => '101.000000']);
            $this->fail('El egreso superior al efectivo debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertSame(0, CashReceipt::query()->count());
        $this->assertSame(0, $session->movements()->count());
        $this->assertSame(0, InternalIdentifier::query()->whereHas('operationType', fn ($q) => $q->where('code', 'RECIBO'))->count());
    }

    public function test_idempotency_reprint_and_repeat_http_submission_never_duplicate_cash(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $key = (string) Str::uuid();
        $data = $this->receiptData(['idempotency_key' => $key, 'weight_total' => '1.000000', 'price_per_gram' => '100.000000']);
        $service = app(CashReceiptService::class);
        $first = $service->create($session, $worker, $data);
        $retry = $service->create($session, $worker, $data);
        $this->assertSame($first->id, $retry->id);
        $this->get(route('cash-receipts.print', [$session, $first]))->assertOk();
        $this->get(route('cash-receipts.print', [$session, $first]))->assertOk();
        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(1, $session->movements()->count());
        $this->assertSame('900.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_employee_cannot_view_receipt_from_another_branch(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker);
        $other = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $this->actingAs($other)->get(route('cash-receipts.show', [$session, $receipt]))->assertForbidden();
    }

    public function test_pdf_and_xlsx_are_generated_from_the_persisted_report(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $first = $this->receipt($session, $worker, ['weight_total' => '6.100000', 'price_per_gram' => '1330.000000', 'gold_purity' => '96.000000']);
        $this->receipt($session, $worker, ['weight_total' => '2.000000', 'price_per_gram' => '1500.000000']);
        $this->get(route('cash-sessions.pdf', $session))->assertOk()->assertSee('%PDF', false);
        $this->get(route('cash-receipts.pdf', [$session, $first]))->assertOk()->assertSee('%PDF', false);
        $pdfVariables = app(CashReportService::class)->forSession($session);
        $pdfVariables['isPdf'] = true;
        $pdfHtml = view('cash-sessions.pdf', $pdfVariables)->render();
        $this->assertStringContainsString('<th>Estado</th>', $pdfHtml);
        $this->assertStringContainsString('94,91358 %', $pdfHtml);
        $this->assertStringContainsString('APERTURA', $pdfHtml);
        $download = $this->get(route('cash-sessions.excel', $session))->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'cash-report-');
        try {
            file_put_contents($path, $download->streamedContent());
            $sheet = IOFactory::load($path)->getSheetByName('Reporte Diario');
            $this->assertSame($first->identifier->code, $sheet->getCell('A7')->getValue());
            $this->assertSame('6,1', $sheet->getCell('D7')->getValue());
            $this->assertSame('8,1', $sheet->getCell('I8')->getValue());
            $this->assertSame('11.113,00', $sheet->getCell('J8')->getValue());
            $this->assertSame('94,91358 %', $sheet->getCell('K9')->getValue());
            $this->assertSame('Pagado', $sheet->getCell('L7')->getValue());
            $this->assertSame('APERTURA', $sheet->getCell('A13')->getValue());
            $this->assertSame('Bs 20.000,00', $sheet->getCell('F13')->getValue());
        } finally {
            @unlink($path);
        }
    }

    private function openSession(string $openingAmount): array
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $this->actingAs($worker);
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), $openingAmount);

        return [$worker, $session];
    }

    private function receipt(CashSession $session, User $worker, array $overrides = []): CashReceipt
    {
        return app(CashReceiptService::class)->create($session, $worker, array_merge($this->receiptData(), $overrides));
    }

    private function receiptData(array $overrides = []): array
    {
        return array_merge(['operation_type' => 'purchase', 'currency_code' => 'BOB', 'weight_total' => '1.000000', 'price_per_gram' => '100.000000', 'gold_purity' => '91.600000', 'customer_name' => 'Valerto', 'origin' => 'Minero', 'advance_amount' => '0.00', 'idempotency_key' => (string) Str::uuid()], $overrides);
    }

    private function httpData(array $overrides = []): array
    {
        return array_merge(['customer_name' => 'Valerto', 'origin' => 'Minero', 'weight_total' => '1.000000', 'price_per_gram' => '100.000000', 'gold_purity' => '91.600000', 'idempotency_key' => (string) Str::uuid()], $overrides);
    }
}
