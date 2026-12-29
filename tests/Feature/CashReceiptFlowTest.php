<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\CashReceipt;
use App\Models\CashReceiptItem;
use App\Models\CashReceiptPayment;
use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\CashTransferRequest;
use App\Models\InternalIdentifier;
use App\Models\User;
use App\Services\CashBalanceService;
use App\Services\AuditLogger;
use App\Services\CashClosureService;
use App\Services\CashReceiptPaymentService;
use App\Services\CashReceiptPendingService;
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

    public function test_thermal_printing_signs_qz_hash_for_authorized_receipt(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker);
        $this->withoutVite();

        $this->get(route('cash-receipts.print', [$session, $receipt]))
            ->assertOk()
            ->assertSee('data-direct-print', false)
            ->assertSee('data-browser-print', false);

        $certificateUrl = route('cash-receipts.print.certificate', [$session, $receipt]);
        $signatureUrl = route('cash-receipts.print.signature', [$session, $receipt]);
        $this->get($certificateUrl)->assertStatus(503);
        $payload = json_encode(['call' => 'printers.find', 'params' => [], 'timestamp' => now()->valueOf()]);
        $hash = hash('sha256', $payload);
        $this->postJson($signatureUrl, ['request' => $hash, 'payload' => $payload])->assertStatus(503);

        $keyOptions = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $windowsConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($windowsConfig)) {
            $keyOptions['config'] = $windowsConfig;
        }
        $key = openssl_pkey_new($keyOptions);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $privateKey, null, $keyOptions);
        $publicKey = openssl_pkey_get_details($key)['key'];
        config()->set('printing.qz_certificate_base64', base64_encode("-----BEGIN CERTIFICATE-----\nTEST\n-----END CERTIFICATE-----"));
        config()->set('printing.qz_private_key_base64', base64_encode($privateKey));

        $this->get($certificateUrl)->assertOk()->assertSee('BEGIN CERTIFICATE');
        $signature = base64_decode($this->postJson($signatureUrl, ['request' => $hash, 'payload' => $payload])->assertOk()->getContent(), true);
        $this->assertSame(1, openssl_verify($hash, $signature, $publicKey, OPENSSL_ALGO_SHA512));
        $this->postJson($signatureUrl, ['request' => 'arbitrary JSON', 'payload' => $payload])->assertStatus(422);
        $this->postJson($signatureUrl, ['request' => str_repeat('a', 64), 'payload' => $payload])->assertStatus(422);
        $dangerousPayload = json_encode(['call' => 'file.write', 'params' => [], 'timestamp' => now()->valueOf()]);
        $this->postJson($signatureUrl, ['request' => hash('sha256', $dangerousPayload), 'payload' => $dangerousPayload])->assertStatus(422);
    }

    public function test_branch_pending_survives_three_days_and_payments_get_distinct_thermal_vouchers(): void
    {
        [$firstWorker, $dayOne] = $this->openSession('35000.00');
        $branchId = $dayOne->cashDrawer->branch_id;
        $receipt = $this->receipt($dayOne, $firstWorker, [
            'weight_total' => '50.000000', 'price_per_gram' => '700',
            'payment_option' => 'partial', 'initial_payment_amount' => '10000',
        ]);
        $this->assertSame('35000.00', $receipt->subtotal);
        $this->assertSame('25000.00', $receipt->remaining_amount);
        $firstPayment = $receipt->payments()->firstOrFail();
        $this->assertSame($receipt->identifier->code.'-A', $firstPayment->voucher_code);
        app(CashClosureService::class)->close($dayOne, $firstWorker, ['BOB' => '25000.00'], null, (string) Str::uuid(), null);

        $secondWorker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $secondDrawer = CashDrawer::query()->create(['branch_id' => $branchId, 'code' => 'CAJA-SEGUNDA', 'name' => 'Segunda caja', 'is_active' => true]);
        $secondDrawer->currencies()->attach('BOB');
        $secondDrawer->assignments()->create(['user_id' => $secondWorker->id, 'starts_at' => now()->subMinute()]);
        $this->travelTo(now()->addDay()->startOfDay()->addHours(9));
        $dayTwo = app(CashSessionService::class)->open($secondWorker, $secondDrawer->id, (string) Str::uuid(), '15000.00');
        $this->actingAs($secondWorker)->get(route('cash-sessions.show', $dayTwo))->assertOk()->assertSee($receipt->identifier->code)->assertSee('25.000');
        $this->get(route('cash-receipts.show', [$dayOne, $receipt]))->assertOk()->assertSee('Registrar pago');
        $reportTwoBefore = app(CashReportService::class)->forSession($dayTwo);
        $this->assertSame(1, $reportTwoBefore['pending_totals']['count']);
        $this->assertSame('0.00', $reportTwoBefore['receipt_totals']['purchase_value']);

        $key = (string) Str::uuid();
        $paymentTwo = app(CashReceiptPaymentService::class)->recordInstallment($receipt, $dayTwo, $secondWorker, '15000.00', $key);
        $retry = app(CashReceiptPaymentService::class)->recordInstallment($receipt, $dayTwo, $secondWorker, '15000.00', $key);
        $this->assertSame($paymentTwo->id, $retry->id);
        $this->assertSame($receipt->identifier->code.'-B', $paymentTwo->voucher_code);
        $this->assertSame('10000.00', $receipt->fresh()->remaining_amount);
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($dayTwo)['BOB']['theoretical']);
        $this->assertSame(1, $dayTwo->movements()->where('source_type', 'receipt_payment')->count());
        $this->assertSame('15000.00', collect(app(CashReportService::class)->forSession($dayTwo)['movement_history'])->firstWhere('detail', 'Abono a compra pendiente')['installment_payment']);
        $this->assertSame('0.00', app(CashReportService::class)->forSession($dayTwo)['receipt_totals']['purchase_value']);
        app(CashClosureService::class)->close($dayTwo, $secondWorker, ['BOB' => '0.00'], null, (string) Str::uuid(), null);

        $this->travelTo(now()->addDay()->startOfDay()->addHours(9));
        $dayThree = app(CashSessionService::class)->open($firstWorker, $dayOne->cash_drawer_id, (string) Str::uuid(), '25000.00');
        $this->actingAs($firstWorker)->get(route('cash-sessions.show', $dayThree))->assertOk()->assertSee($receipt->identifier->code)->assertSee('10.000');
        $paymentThree = app(CashReceiptPaymentService::class)->recordInstallment($receipt, $dayThree, $firstWorker, '10000.00', (string) Str::uuid());
        $this->assertSame($receipt->identifier->code.'-C', $paymentThree->voucher_code);
        $this->assertSame('Pagado', $receipt->fresh()->payment_status);
        $this->assertSame('0.00', $receipt->fresh()->remaining_amount);
        $thermal = $this->actingAs($firstWorker)->get(route('cash-receipts.print', [$dayOne, $receipt]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($thermal, '<td>10.000,00</td>'));
        $this->assertSame(2, substr_count($thermal, '<td>25.000,00</td>'));
        $this->assertStringNotContainsString('SALDO PENDIENTE:', $thermal);
        $this->assertSame('10000.00', $receipt->fresh()->advance_amount);
        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(3, CashReceiptPayment::query()->count());
        $this->assertSame('0.00', app(CashReportService::class)->forSession($dayThree)['receipt_totals']['purchase_value']);
        $this->assertCount(0, app(CashReportService::class)->forSession($dayThree)['pending_receipts']);
        $this->assertCount(1, app(CashReportService::class)->forSession($dayThree, 'paid')['control_receipts']);
        $historical = app(CashReportService::class)->forSession($dayOne->fresh());
        $this->assertSame('25000.00', $historical['pending_totals']['amount']);
        $this->assertSame('10000.00', $historical['receipt_totals']['paid']);
        $this->assertSame('35000.00', $historical['receipt_totals']['purchase_value']);
        $managerPaid = app(CashReceiptPendingService::class)->forManagement(['status' => 'paid']);
        $managerPending = app(CashReceiptPendingService::class)->forManagement(['status' => 'pending']);
        $this->assertTrue($managerPaid['receipts']->getCollection()->contains('id', $receipt->id));
        $this->assertFalse($managerPending['receipts']->getCollection()->contains('id', $receipt->id));

        foreach ([[$firstPayment, '-A', 'PENDIENTE'], [$paymentTwo, '-B', 'PENDIENTE'], [$paymentThree, '-C', 'PAGADO']] as [$payment, $suffix, $state]) {
            $html = $this->get(route('cash-receipts.payments.print', [$dayOne, $receipt, $payment]))->assertOk()->getContent();
            $this->assertSame(2, substr_count($html, '<article class="slip'));
            $archive = strpos($html, 'COPIA REGISTRO / ARCHIVO');
            $this->assertNotFalse($archive);
            $this->assertStringNotContainsString($receipt->identifier->code, substr($html, 0, $archive));
            $this->assertStringContainsString($receipt->identifier->code.$suffix, substr($html, $archive));
            $this->assertStringContainsString($state, $html);
        }
    }

    public function test_purchase_without_initial_money_gets_voucher_a_on_its_first_later_payment(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, ['payment_option' => 'none']);
        $this->assertSame(0, $receipt->payments()->count());

        $payment = app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '25.00', (string) Str::uuid());

        $this->assertSame(1, $payment->payment_sequence);
        $this->assertSame($receipt->identifier->code.'-A', $payment->voucher_code);
        $this->assertSame(1, $receipt->payments()->count());
    }

    public function test_decimal_product_is_exact_and_money_rounds_to_whole_bolivianos(): void
    {
        $this->assertSame(811300, MoneyAmount::multiplyDecimalsToCents('6.100000', '1330.000000'));
        $this->assertSame(100, MoneyAmount::multiplyDecimalsToCents('0.333333', '3.000000'));
        $this->assertSame('100', MoneyAmount::localizedDecimal('100.000000'));
        $this->assertSame('6,1', MoneyAmount::localizedDecimal('6.100000'));
        $this->assertSame('1.330,00', MoneyAmount::localizedDecimal('1330.000000', 2, 2));
        $this->assertSame('1.331,00', MoneyAmount::localizedRoundedDecimal('1330.999999', 2));
        $this->assertSame(12300, MoneyAmount::toWholeBolivianoCents('123'));
        $this->assertSame(100, MoneyAmount::roundCentsToWholeBoliviano(149));
        $this->assertSame(200, MoneyAmount::roundCentsToWholeBoliviano(150));
        $this->assertSame('1.235', MoneyAmount::localized('1234.50'));
    }

    public function test_purchase_calculates_subtotal_and_posts_one_bob_expense(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $receipt = $this->receipt($session, $worker, ['weight_total' => '6.100000', 'price_per_gram' => '1330', 'gold_purity' => '96.000000']);

        $this->assertSame('8113.00', $receipt->subtotal);
        $this->assertSame('8113.00', $receipt->cancelled_total);
        $this->assertMatchesRegularExpression('/^RE-'.now()->format('Y').'-\d{5}$/', $receipt->identifier->code);
        $this->assertSame('BOB', $receipt->currency_code);
        $this->assertSame('purchase', $receipt->operation_type);
        $this->assertSame('expense', $receipt->cashMovement->direction);
        $this->assertSame('11887.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(1, $session->movements()->count());
    }

    public function test_multi_item_purchase_keeps_one_receipt_one_initial_payment_and_exact_daily_totals(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $data = $this->receiptData([
            'items' => [
                ['weight_grams' => '6.100000', 'gold_purity' => '96.000000', 'price_per_gram' => '1330'],
                ['weight_grams' => '4.500000', 'gold_purity' => '90.000000', 'price_per_gram' => '1150'],
                ['weight_grams' => '2.000000', 'gold_purity' => '80.000000', 'price_per_gram' => '1400'],
            ],
            'payment_option' => 'partial',
            'initial_payment_amount' => '10000',
        ]);

        $receipt = app(CashReceiptService::class)->create($session, $worker, $data);
        $retry = app(CashReceiptService::class)->create($session, $worker, $data);

        $this->assertSame($receipt->id, $retry->id);
        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(3, CashReceiptItem::query()->where('cash_receipt_id', $receipt->id)->count());
        $this->assertSame(['1', '2', '3'], $receipt->items->pluck('position')->map(fn ($position) => (string) $position)->all());
        $this->assertSame('12.600000', $receipt->weight_total);
        $this->assertSame('16088.00', $receipt->subtotal);
        $this->assertSame('10000.00', $receipt->paid_amount);
        $this->assertSame('6088.00', $receipt->remaining_amount);
        $this->assertSame(1, CashReceiptPayment::query()->where('cash_receipt_id', $receipt->id)->count());
        $this->assertSame(1, $session->movements()->where('source_type', 'receipt')->count());
        $this->assertSame('10000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);

        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('12.600000', $report['receipt_totals']['weight']);
        $this->assertSame('16088.00', $report['receipt_totals']['purchase_value']);
        $this->assertSame('10000.00', $report['receipt_totals']['paid']);
        $this->assertSame('6088.00', $report['receipt_totals']['pending']);

        $dailyHtml = $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('Peso de barra (g)')->assertSee('Precio por gramo (Bs)')->assertSee('Subtotal de barra (Bs)')
            ->getContent();
        foreach (['1.330', '1.150', '1.400', '8.113', '5.175', '2.800'] as $itemAmount) {
            $this->assertStringContainsString($itemAmount, $dailyHtml);
        }

        $dailyPdfHtml = view('cash-sessions.pdf', [...$report, 'isPdf' => true])->render();
        $this->assertStringContainsString('Peso de barra (g)', $dailyPdfHtml);
        $this->assertStringContainsString('1.150', $dailyPdfHtml);

        $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))
            ->assertOk()->assertSee('Detalle de barras de oro')->assertSee('6,10')->assertSee('4,50')->assertSee('2,00')
            ->assertSee('8.113')->assertSee('5.175')->assertSee('2.800');
        $thermal = $this->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->getContent();
        $this->assertSame(1, substr_count($thermal, 'COPIA'));
        $this->assertSame(2, substr_count($thermal, '<td>6,10</td>'));
        $this->assertSame(2, substr_count($thermal, '<td>4,50</td>'));
        $this->assertSame(2, substr_count($thermal, '<td>2,00</td>'));
        $this->assertStringContainsString('SUBTOTAL:', $thermal);
        $this->assertStringContainsString('TOTAL:</td><td>6.088,00</td>', $thermal);
        $this->assertStringNotContainsString('SALDO PENDIENTE:', $thermal);
        $this->assertStringContainsString('6.088,00', $thermal);
        $this->assertStringContainsString('SUBTOTAL:</td><td>16.088,00</td>', $thermal);
        $this->assertStringContainsString('ANTICIPO:</td><td>10.000,00</td>', $thermal);
        $this->assertSame(1, substr_count($thermal, $receipt->identifier->code));

        $pdfHtml = view('cash-receipts.pdf', ['receipt' => $receipt->load(['identifier', 'recordedBy', 'currency', 'items', 'payments', 'cashSession.cashDrawer.branch'])])->render();
        $this->assertStringContainsString('5.175', $pdfHtml);
        $this->assertStringContainsString('TOTAL:</td>', $pdfHtml);
        $this->assertSame(1, $session->movements()->count());
    }

    public function test_thermal_receipt_uses_uniform_large_monospace_text_and_zero_advance_for_full_payment(): void
    {
        [$worker, $session] = $this->openSession('2000000.00');
        $receipt = $this->receipt($session, $worker, [
            'customer_name' => 'Cliente con nombre excepcionalmente largo para validar el ajuste de línea',
            'material_origin' => 'Comunidad de procedencia con nombre bastante extenso',
            'items' => [
                ['material' => 'pepa', 'weight_grams' => '1000.123456', 'gold_purity' => '99.950000', 'price_per_gram' => '1500'],
                ['material' => 'fundido', 'weight_grams' => '0.250000', 'gold_purity' => '98.500000', 'price_per_gram' => '1200'],
            ],
        ]);
        $this->assertSame('0.00', $receipt->advance_amount);
        $this->withoutVite();

        $html = $this->actingAs($worker)->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->getContent();
        $previewDirectory = getenv('THERMAL_PREVIEW_OUTPUT_DIR');
        if (is_string($previewDirectory) && trim($previewDirectory) !== '') {
            if (! is_dir($previewDirectory)) mkdir($previewDirectory, 0777, true);
            file_put_contents($previewDirectory.'/recibo-termico-preview.html', $html);
        }
        $this->assertSame(2, substr_count($html, '<th>NRO</th>'));
        $this->assertSame(2, substr_count($html, '<th>LEY %</th>'));
        $this->assertStringNotContainsString('<th>MAT.</th>', $html);
        $this->assertStringNotContainsString('<td>Pepa</td>', $html);
        $this->assertStringContainsString('Cliente con nombre excepcionalmente largo para validar el ajuste de línea', $html);
        $this->assertSame('1500485.00', $receipt->subtotal);
        $this->assertSame(4, substr_count($html, '<td>1.500.485,00</td>'));
        $this->assertSame(2, substr_count($html, '<td>1.500,00</td>'));
        $this->assertStringContainsString('ANTICIPO:</td><td>0,00</td>', $html);
        $this->assertStringContainsString('TOTAL:</td><td>1.500.485,00</td>', $html);
        $this->assertStringNotContainsString('SUBTOTAL DE BARRAS:', $html);
        $this->assertStringNotContainsString('TOTAL PAGADO:', $html);
        $this->assertStringNotContainsString('SALDO PENDIENTE:', $html);
        $this->assertStringContainsString('font-size: 10.5px !important', $html);
        $this->assertStringContainsString('Consolas, "Cascadia Mono"', $html);
        $this->assertStringContainsString('size: 80mm auto', $html);
    }

    public function test_thermal_receipt_keeps_real_advance_after_the_purchase_is_later_paid_in_full(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $receipt = $this->receipt($session, $worker, [
            'weight_total' => '12.000000',
            'price_per_gram' => '1000',
            'payment_option' => 'partial',
            'initial_payment_amount' => '3000',
        ]);
        $this->withoutVite();

        $initialPrint = $this->actingAs($worker)->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($initialPrint, '<td>3.000,00</td>'));
        $this->assertSame(2, substr_count($initialPrint, '<td>9.000,00</td>'));

        app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '9000.00', (string) Str::uuid());
        $receipt->refresh()->load('payments');
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('3000.00', $receipt->advance_amount);

        $settledPrint = $this->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($settledPrint, '<td>3.000,00</td>'));
        $this->assertSame(2, substr_count($settledPrint, '<td>9.000,00</td>'));
        $this->assertStringNotContainsString('SALDO PENDIENTE:', $settledPrint);
    }

    public function test_each_item_subtotal_rounds_half_up_before_receipt_total_is_summed(): void
    {
        [$worker, $session] = $this->openSession('100.00');
        $receipt = app(CashReceiptService::class)->create($session, $worker, $this->receiptData([
            'items' => [
                ['weight_grams' => '1.490000', 'gold_purity' => '91.600000', 'price_per_gram' => '1'],
                ['weight_grams' => '1.500000', 'gold_purity' => '91.600000', 'price_per_gram' => '1'],
            ],
        ]));

        $this->assertSame(['1.00', '2.00'], $receipt->items->pluck('subtotal')->all());
        $this->assertSame('3.00', $receipt->subtotal);
        $this->assertSame('97.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_form_and_existing_session_status_show_current_authorized_cash_balance(): void
    {
        [$worker, $session] = $this->openSession('20000.00');

        $this->actingAs($worker)->get(route('cash-receipts.create', $session))->assertOk()
            ->assertSee('DINERO DISPONIBLE EN CAJA')->assertSee('20.000');
        app(\App\Services\CashMovementService::class)->record(
            $session,
            $worker,
            'expense',
            '3500.00',
            'BOB',
            'Movimiento de prueba desde otra pantalla',
            null,
            (string) Str::uuid(),
        );

        $this->actingAs($worker)->getJson(route('cash-sessions.status', $session))->assertOk()->assertJson(['available' => '16.500']);
        $this->get(route('cash-receipts.create', $session))->assertOk()->assertSee('16.500');

        try {
            $this->receipt($session, $worker, ['weight_total' => '1.000000', 'price_per_gram' => '20000']);
            $this->fail('La compra no puede entregar mas efectivo que el saldo vigente.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertSame(0, CashReceipt::query()->count());
        $this->assertSame(1, $session->movements()->count());

        $receipt = $this->receipt($session, $worker, [
            'weight_total' => '1.000000',
            'price_per_gram' => '20000',
            'payment_option' => 'partial',
            'initial_payment_amount' => '16500',
        ]);
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame('3500.00', $receipt->remaining_amount);
        $this->getJson(route('cash-sessions.status', $session))->assertOk()->assertJson(['available' => '0']);
    }

    public function test_multiple_items_allow_full_payment_or_no_initial_payment_without_extra_movements(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $items = [
            ['weight_grams' => '1.000000', 'gold_purity' => '96.000000', 'price_per_gram' => '100'],
            ['weight_grams' => '0.500000', 'gold_purity' => '91.600000', 'price_per_gram' => '200'],
        ];
        $fullyPaid = $this->receipt($session, $worker, ['items' => $items, 'payment_option' => 'full']);
        $this->assertSame('200.00', $fullyPaid->subtotal);
        $this->assertSame(1, $fullyPaid->payments()->count());
        $this->assertSame(1, $session->movements()->count());

        $unpaid = $this->receipt($session, $worker, ['items' => $items, 'payment_option' => 'none']);
        $this->assertSame('0.00', $unpaid->paid_amount);
        $this->assertSame('200.00', $unpaid->remaining_amount);
        $this->assertSame(0, $unpaid->payments()->count());
        $this->assertSame(2, CashReceipt::query()->count());
        $this->assertSame(1, $session->movements()->count());
        $this->assertSame('200.00', app(CashReportService::class)->forSession($session)['receipt_totals']['pending']);
    }

    public function test_multi_item_purchase_accepts_later_installment_on_the_same_receipt(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, [
            'items' => [
                ['weight_grams' => '2.000000', 'gold_purity' => '96.000000', 'price_per_gram' => '1000'],
                ['weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '2000'],
            ],
            'payment_option' => 'partial',
            'initial_payment_amount' => '1000',
        ]);

        $installment = app(CashReceiptPaymentService::class)->recordInstallment(
            $receipt,
            $session,
            $worker,
            '500.00',
            (string) Str::uuid(),
        );
        $receipt->refresh();
        $report = app(CashReportService::class)->forSession($session);

        $this->assertSame($receipt->identifier->code.'-B', $installment->voucher_code);
        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(2, $receipt->items()->count());
        $this->assertSame(2, $receipt->payments()->count());
        $this->assertSame('4000.00', $receipt->subtotal);
        $this->assertSame('1500.00', $receipt->paid_amount);
        $this->assertSame('2500.00', $receipt->remaining_amount);
        $this->assertSame(1, $session->movements()->where('source_type', 'receipt')->count());
        $this->assertSame(1, $session->movements()->where('source_type', 'receipt_payment')->count());
        $this->assertSame('4000.00', $report['receipt_totals']['purchase_value']);
        $this->assertSame('1500.00', $report['receipt_totals']['paid']);
        $this->assertSame('2500.00', $report['pending_totals']['amount']);
        $this->assertSame(1, $report['pending_totals']['count']);
    }

    public function test_historical_receipt_item_backfill_is_idempotent(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker);
        $receipt->items()->delete();

        $migration = require database_path('migrations/2026_12_01_000001_create_cash_receipt_items_table.php');
        $migration->up();
        $migration->up();

        $items = CashReceiptItem::query()->where('cash_receipt_id', $receipt->id)->get();
        $this->assertCount(1, $items);
        $this->assertSame('1.000000', $items->first()->weight_grams);
        $this->assertSame('91.600000', $items->first()->gold_purity);
        $this->assertSame('100.000000', $items->first()->price_per_gram);
        $this->assertSame('100.00', $items->first()->subtotal);
    }

    public function test_receipt_code_sequence_increments_and_stays_unique(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $first = $this->receipt($session, $worker);
        $second = $this->receipt($session, $worker);
        $expectedFirst = 'RE-'.now()->format('Y').'-00001';
        $expectedSecond = 'RE-'.now()->format('Y').'-00002';

        $this->assertSame($expectedFirst, $first->identifier->code);
        $this->assertSame($expectedSecond, $second->identifier->code);
        $this->assertSame(2, InternalIdentifier::query()->whereHas('operationType', fn ($query) => $query->where('code', 'RECIBO'))->distinct('code')->count('code'));
    }

    public function test_purchase_value_can_exceed_cash_when_only_the_delivered_amount_is_paid(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $receipt = $this->receipt($session, $worker, [
            'weight_total' => '1.000000',
            'price_per_gram' => '35733',
            'payment_option' => 'partial',
            'initial_payment_amount' => '20000',
        ]);

        $this->assertSame('35733.00', $receipt->subtotal);
        $this->assertSame('20000.00', $receipt->paid_amount);
        $this->assertSame('15733.00', $receipt->remaining_amount);
        $this->assertSame('Pendiente', $receipt->payment_status);
        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('0.00', $report['cash_real']);
        $this->assertSame('-15733.00', $report['cash_projected']);
        $this->assertSame('15733.00', $report['cash_to_get']);
        $this->assertSame('35733.00', $report['receipt_totals']['purchase_value']);
        $this->assertSame('20000.00', $report['receipt_totals']['paid']);
        $this->assertSame(1, $session->movements()->count());
        $this->assertSame(1, $receipt->payments()->count());

        $thermalResponse = $this->actingAs($worker)->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()
            ->assertSee('COPIA REGISTRO / ARCHIVO')
            ->assertSee('NRO')->assertSee('PESO')->assertSee('LEY %')->assertSee('PRECIO/G')->assertSee('SUB-TOTAL')->assertSee('ONZA')
            ->assertSee('SUBTOTAL:')->assertSee('ANTICIPO:')->assertSee('TOTAL:')
            ->assertSee('35.733,00')->assertSee('20.000,00')->assertSee('15.733,00')
            ->assertDontSee('MAT.')->assertDontSee('SUBTOTAL DE BARRAS:')->assertDontSee('TOTAL PAGADO:')
            ->assertDontSee('SALDO PENDIENTE:');
        $thermal = $thermalResponse->getContent();
        $this->assertSame(2, substr_count($thermal, 'class="slip'));
        $recordCode = $receipt->identifier->code;
        $archiveStart = strpos($thermal, 'COPIA REGISTRO / ARCHIVO');
        $this->assertNotFalse($archiveStart);
        $customerCopyEnd = strpos($thermal, '<article class="slip second">');
        $this->assertNotFalse($customerCopyEnd);
        $customerCopyStart = strpos($thermal, '<article class="slip');
        $this->assertStringNotContainsString($recordCode, substr($thermal, $customerCopyStart, $customerCopyEnd - $customerCopyStart));
        $this->assertStringContainsString($recordCode, substr($thermal, $archiveStart));
        $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('Total comprado hoy')
            ->assertDontSee('Si pagamos todo lo pendiente')
            ->assertDontSee('Falta dinero para terminar de pagar las compras');
        $this->get(route('cash-sessions.status', $session))->assertOk()->assertJsonMissingPath('projected');
        $pdfHtml = view('cash-sessions.pdf', [...$report, 'isPdf' => true])->render();
        $this->assertStringNotContainsString('Si pagamos todo lo pendiente', $pdfHtml);
        $excel = app(\App\Services\CashExcelExportService::class)->make($session)->getActiveSheet();
        $excelValues = array_merge(...array_map('array_values', $excel->toArray()));
        $this->assertNotContains('Si pagamos todo lo pendiente', $excelValues);
    }

    public function test_progressive_weight_and_paid_amount_are_correct_by_stable_receipt_order(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $first = $this->receipt($session, $worker, ['weight_total' => '6.100000', 'price_per_gram' => '1330']);
        $second = $this->receipt($session, $worker, ['weight_total' => '2.000000', 'price_per_gram' => '1500']);
        $report = app(CashReportService::class)->forSession($session);

        $this->assertSame('6.100000', $report['receipt_running'][$first->id]['weight']);
        $this->assertSame('8113.00', $report['receipt_running'][$first->id]['paid']);
        $this->assertSame('8.100000', $report['receipt_running'][$second->id]['weight']);
        $this->assertSame('3000.00', $report['receipt_running'][$second->id]['paid']);
        $this->assertSame('11113.00', $report['receipt_running'][$second->id]['paid_cumulative']);
        $this->assertSame('11113.00', $report['balances']['BOB']['expense']);
        $this->assertSame('8887.00', $report['balances']['BOB']['theoretical']);
    }

    public function test_http_purchase_ignores_client_amount_and_prints_two_copies_of_same_receipt(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $payload = $this->httpData(['weight_total' => '6.100000', 'price_per_gram' => '1330', 'gold_purity' => '96.000000', 'cancelled_total' => '0.01', 'currency_code' => 'USD', 'operation_type' => 'sale']);
        $response = $this->actingAs($worker)->post(route('cash-receipts.store', $session), $payload);
        $receipt = CashReceipt::query()->firstOrFail();
        $response->assertRedirect(route('cash-receipts.show', [$session, $receipt]));
        $this->assertSame('8113.00', $receipt->fresh()->cancelled_total);
        $this->assertSame('purchase', $receipt->fresh()->operation_type);
        $this->assertSame('BOB', $receipt->fresh()->currency_code);
        $this->assertSame('Minero', $receipt->fresh()->material_origin);
        $receipt->update(['origin' => 'La Paz, La Paz']);

        $html = $this->get(route('cash-receipts.print', [$session, $receipt]))->assertOk()->getContent();
        $this->assertStringContainsString('RECIBO', $html);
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
        $this->assertStringContainsString('<th>PESO</th>', $html);
        $this->assertStringContainsString('6,10', $html);
        $this->assertStringContainsString('1.330', $html);
        $this->assertStringContainsString('8.113', $html);
        $this->assertSame(2, substr_count($html, 'Procedencia:'));
        $this->assertStringNotContainsString('La Paz, La Paz', $html);
        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(1, $session->movements()->count());
        $this->get(route('cash-receipts.show', [$session, $receipt]))
            ->assertOk()
            ->assertSee('Imprimir 2 copias')
            ->assertSee('Procedencia del material')
            ->assertSee('Minero')
            ->assertDontSee('La Paz, La Paz');
    }

    public function test_purchase_requires_material_origin_for_each_receipt(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $payload = $this->httpData(['material_origin' => '']);

        $this->actingAs($worker)
            ->post(route('cash-receipts.store', $session), $payload)
            ->assertSessionHasErrors('material_origin');

        $this->assertSame(0, CashReceipt::query()->count());
        $this->assertSame(0, $session->movements()->count());
    }

    public function test_editing_receipt_updates_the_material_origin_and_preserves_it_in_edit_history(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $receipt = $this->receipt($session, $worker, ['material_origin' => 'Murillo']);

        $this->actingAs($worker)
            ->put(route('cash-receipts.update', [$session, $receipt]), [
                'customer_mode' => 'occasional',
                'material_origin' => 'Caranavi',
                'items' => [[
                    'material' => 'pepa',
                    'weight_grams' => '1.000000',
                    'gold_purity' => '91.600000',
                    'price_per_gram' => '100',
                ]],
                'payment_option' => 'none',
                'reason' => 'Corregir procedencia del material',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Caranavi', $receipt->fresh()->material_origin);
        $this->assertSame('100.00', $receipt->payments()->firstOrFail()->amount);
        $this->assertSame('100.00', $session->movements()->firstOrFail()->amount);
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(1, $session->movements()->count());
        $edit = $receipt->edits()->firstOrFail();
        $this->assertSame('Murillo', $edit->before_data['material_origin']);
        $this->assertSame('Caranavi', $edit->after_data['material_origin']);
        $this->get(route('cash-receipts.show', [$session, $receipt]))
            ->assertOk()
            ->assertSee('Procedencia del material')
            ->assertSee('Caranavi')
            ->assertDontSee('La Paz, La Paz');
    }

    public function test_receipt_edit_rectifies_the_original_initial_payment_and_expense_down_without_adding_rows(): void
    {
        [$worker, $session] = $this->openSession('7000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $receiptId = $receipt->id;
        $identifierId = $receipt->internal_identifier_id;
        $receiptCode = $receipt->identifier->code;
        $receiptMovementId = $receipt->cash_movement_id;
        $payment = $receipt->payments()->firstOrFail();
        $paymentId = $payment->id;
        $movement = CashMovement::query()->findOrFail($payment->cash_movement_id);
        $editData = $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '4500']],
            'reason' => 'Corregir precio digitado por error',
        ]);

        $this->actingAs($worker)
            ->put(route('cash-receipts.update', [$session, $receipt]), $editData)
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
            ->assertSessionHasNoErrors();

        $receipt->refresh();
        $payment->refresh();
        $movement->refresh();
        $this->assertSame($receiptId, $receipt->id);
        $this->assertSame($identifierId, $receipt->internal_identifier_id);
        $this->assertSame($receiptCode, $receipt->identifier->code);
        $this->assertSame($receiptMovementId, $receipt->cash_movement_id);
        $this->assertSame($paymentId, $payment->id);
        $this->assertSame('4500.00', $receipt->subtotal);
        $this->assertSame('4500.00', $receipt->cancelled_total);
        $this->assertSame('0.00', $receipt->advance_amount);
        $this->assertSame('4500.00', $receipt->paid_amount);
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('Pagado', $receipt->payment_status);
        $this->assertSame('4500.00', $payment->amount);
        $this->assertSame('4500.00', $movement->amount);
        $this->assertSame('expense', $movement->direction);
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(1, $session->movements()->count());
        $this->assertSame('2500.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);

        $edit = $receipt->edits()->firstOrFail();
        $correction = $edit->after_data['financial_correction'];
        $this->assertSame(0, MoneyAmount::toCents($edit->additional_payment_amount));
        $this->assertNull($edit->cash_movement_id);
        $this->assertSame((int) $payment->id, $correction['payment_id']);
        $this->assertSame((int) $movement->id, $correction['cash_movement_id']);
        $this->assertSame('5000.00', $correction['payment_amount_before']);
        $this->assertSame('4500.00', $correction['payment_amount_after']);
        $this->assertSame('5000.00', $correction['movement_amount_before']);
        $this->assertSame('4500.00', $correction['movement_amount_after']);
        $this->assertSame('-500.00', $correction['difference']);
        $this->assertSame('5000.00', $edit->before_data['paid_total']);
        $this->assertSame('4500.00', $edit->after_data['paid_total']);

        $movementAudit = AuditLog::query()->where('action', 'movimiento_caja_rectificado')->firstOrFail();
        $this->assertSame((string) $worker->id, (string) $movementAudit->user_id);
        $this->assertSame('5000.00', $movementAudit->metadata['previous_amount']);
        $this->assertSame('4500.00', $movementAudit->metadata['corrected_amount']);
        $this->assertSame('-500.00', $movementAudit->metadata['difference']);

        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('4500.00', $report['receipt_totals']['purchase_value']);
        $this->assertSame('4500.00', $report['receipt_totals']['paid']);
        $this->assertSame('0.00', $report['receipt_totals']['pending']);
        $this->assertSame('2500.00', $report['cash_theoretical']);
        $this->assertSame(0, app(CashReceiptPendingService::class)->forManagement(['status' => 'pending'])['pending_count']);
        $this->get(route('cash-sessions.pdf', $session))->assertOk()->assertSee('%PDF', false);
        $pdfViewData = $report;
        $pdfViewData['isPdf'] = true;
        $pdfViewData['receipt_edits'] = app(CashReportService::class)->receiptEditsForSession($session);
        $pdfHtml = view('cash-sessions.pdf', $pdfViewData)->render();
        $this->assertStringNotContainsString('Pago adicional / movimiento', $pdfHtml);
        $this->assertStringNotContainsString('Egreso original rectificado', $pdfHtml);
        $excelDownload = $this->get(route('cash-sessions.excel', $session))->assertOk()->assertDownload();
        $excelPath = tempnam(sys_get_temp_dir(), 'cash-receipt-correction-');
        try {
            file_put_contents($excelPath, $excelDownload->streamedContent());
            $excel = IOFactory::load($excelPath)->getSheetByName('Reporte Diario');
            $this->assertSame('4.500', $excel->getCell('G7')->getValue());
            $this->assertSame('4.500', $excel->getCell('L7')->getValue());
            $this->assertSame('0', $excel->getCell('M7')->getValue());
        } finally {
            @unlink($excelPath);
        }

        $this->put(route('cash-receipts.update', [$session, $receipt]), $editData)
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $receipt->edits()->count());
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(1, $session->movements()->count());

        $closedSession = app(CashClosureService::class)->close($session, $worker, ['BOB' => '2500.00'], null, (string) Str::uuid(), null);
        $this->assertSame('closed', $closedSession->status);
        $closedReport = app(CashReportService::class)->forSession($closedSession);
        $this->assertSame('2500.00', $closedReport['cash_real']);
        $this->assertSame('0.00', $closedReport['receipt_totals']['pending']);
    }

    public function test_receipt_edit_rectifies_the_original_initial_payment_and_expense_up(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $payment = $receipt->payments()->firstOrFail();
        $movement = CashMovement::query()->findOrFail($payment->cash_movement_id);

        $this->actingAs($worker)
            ->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '5500']],
            ]))
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
            ->assertSessionHasNoErrors();

        $this->assertSame('5500.00', $receipt->fresh()->subtotal);
        $this->assertSame('5500.00', $payment->fresh()->amount);
        $this->assertSame('5500.00', $movement->fresh()->amount);
        $this->assertSame('4500.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame('0.00', $receipt->fresh()->remaining_amount);
    }

    public function test_receipt_edit_can_correct_the_same_initial_payment_up_and_down_consecutively(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $payment = $receipt->payments()->firstOrFail();
        $movement = CashMovement::query()->findOrFail($payment->cash_movement_id);

        foreach (['5200', '4800'] as $price) {
            $this->actingAs($worker)
                ->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
                    'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => $price]],
                ]))
                ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
                ->assertSessionHasNoErrors();
        }

        $this->assertSame('4800.00', $receipt->fresh()->subtotal);
        $this->assertSame('4800.00', $receipt->fresh()->paid_amount);
        $this->assertSame('4800.00', $payment->fresh()->amount);
        $this->assertSame('4800.00', $movement->fresh()->amount);
        $this->assertSame('5200.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(2, $receipt->edits()->count());
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(1, $session->movements()->count());
    }

    public function test_receipt_edit_protects_a_real_installment_while_correcting_the_initial_payment(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'partial',
            'initial_payment_amount' => '30',
        ]);
        app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '70', (string) Str::uuid());
        $this->actingAs($worker)
            ->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '120']],
                'distribution_confirmation' => '1',
            ]))
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
            ->assertSessionHasNoErrors();

        $receipt->refresh();
        $payments = $receipt->payments()->orderBy('payment_sequence')->get();
        $this->assertSame('120.00', $receipt->subtotal);
        $this->assertSame('120.00', $receipt->cancelled_total);
        $this->assertSame('50.00', $payments[0]->amount);
        $this->assertSame('70.00', $payments[1]->amount);
        $this->assertSame('50.00', CashMovement::query()->findOrFail($payments[0]->cash_movement_id)->amount);
        $this->assertSame('70.00', CashMovement::query()->findOrFail($payments[1]->cash_movement_id)->amount);
        $this->assertSame('50.00', $receipt->advance_amount);

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'material_origin' => 'Localidad corregida',
        ]))
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Localidad corregida', $receipt->fresh()->material_origin);
        $this->assertSame('120.00', $receipt->fresh()->subtotal);
        $this->assertSame(['50.00', '70.00'], $receipt->payments()->orderBy('payment_sequence')->pluck('amount')->all());
    }

    public function test_receipt_edit_blocks_economic_correction_for_a_real_pending_balance(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'partial',
            'initial_payment_amount' => '30',
        ]);
        $payment = $receipt->payments()->firstOrFail();
        $movement = CashMovement::query()->findOrFail($payment->cash_movement_id);
        $data = $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '120']],
        ]);

        $this->actingAs($worker)
            ->put(route('cash-receipts.update', [$session, $receipt]), $data)
            ->assertRedirect()
            ->assertSessionHasErrors('items');

        $this->assertSame('100.00', $receipt->fresh()->subtotal);
        $this->assertSame('30.00', $receipt->fresh()->cancelled_total);
        $this->assertSame('70.00', $receipt->fresh()->remaining_amount);
        $this->assertSame('30.00', $payment->fresh()->amount);
        $this->assertSame('30.00', $movement->fresh()->amount);

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'material_origin' => 'Procedencia pendiente corregida',
        ]))
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Procedencia pendiente corregida', $receipt->fresh()->material_origin);
        $this->assertSame('70.00', $receipt->fresh()->remaining_amount);
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(1, $session->movements()->count());
    }

    public function test_receipt_edit_rejects_an_upward_correction_when_cash_is_insufficient_and_changes_nothing(): void
    {
        [$worker, $session] = $this->openSession('5000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $payment = $receipt->payments()->firstOrFail();
        $movement = CashMovement::query()->findOrFail($payment->cash_movement_id);

        $this->actingAs($worker)
            ->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '5500']],
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('items');

        $this->assertSame('5000.00', $receipt->fresh()->subtotal);
        $this->assertSame('5000.00', $payment->fresh()->amount);
        $this->assertSame('5000.00', $movement->fresh()->amount);
        $this->assertSame(0, $receipt->edits()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'movimiento_caja_rectificado')->count());
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_receipt_edit_reconciles_multiple_legacy_edit_payments_across_consecutive_corrections(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $this->addLegacyEditPayment($receipt, $session, $worker, '6000', '1000');
        $this->addLegacyEditPayment($receipt, $session, $worker, '7000', '1000');
        $paymentIds = $receipt->payments()->pluck('id')->all();
        $movementIds = $receipt->payments()->pluck('cash_movement_id')->all();

        $this->actingAs($worker)->get(route('cash-receipts.edit', [$session, $receipt]))->assertOk()
            ->assertSee('data-payment-distribution', false)
            ->assertSee('distribution_confirmation', false);
        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '6500']],
        ]))->assertRedirect()->assertSessionHasErrors('distribution_confirmation');
        $this->assertSame('7000.00', $receipt->fresh()->subtotal);
        $this->assertSame(2, $receipt->edits()->count());

        foreach ([['6500', '1'], ['7200', '1'], ['6300', '1']] as [$price, $confirmDistribution]) {
            $correctionRequest = $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => $price]],
                'distribution_confirmation' => $confirmDistribution,
            ]);
            $this->put(route('cash-receipts.update', [$session, $receipt]), $correctionRequest)
                ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();
            if ($price === '6500') {
                $this->put(route('cash-receipts.update', [$session, $receipt]), $correctionRequest)
                    ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();
                $this->assertSame(3, $receipt->edits()->count());
                $this->assertSame(3, $receipt->payments()->count());
                $this->assertSame(3, $session->movements()->count());
            }
        }

        $receipt->refresh();
        $payments = $receipt->payments()->orderBy('payment_sequence')->get();
        $this->assertSame('6300.00', $receipt->subtotal);
        $this->assertSame('6300.00', $receipt->cancelled_total);
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('Pagado', $receipt->payment_status);
        $this->assertSame($paymentIds, $payments->pluck('id')->all());
        $this->assertSame($movementIds, $payments->pluck('cash_movement_id')->all());
        $this->assertSame(['6300.00', '0.00', '0.00'], $payments->pluck('amount')->all());
        foreach ($payments as $payment) {
            $this->assertSame($payment->amount, $payment->cashMovement->amount);
        }
        $this->assertSame(5, $receipt->edits()->count());
        $this->assertSame(3, $receipt->payments()->count());
        $this->assertSame(3, $session->movements()->count());
        $this->assertSame('13700.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $lastCorrection = $receipt->edits()->firstOrFail()->after_data['financial_correction'];
        $this->assertSame([(int) $payments[0]->id], array_column($lastCorrection['rectified_payments'], 'payment_id'));
        $this->assertSame([(int) $payments[0]->cash_movement_id], array_column($lastCorrection['rectified_payments'], 'cash_movement_id'));
        $this->assertSame('7200.00', $lastCorrection['rectified_payments'][0]['payment_amount_before']);
        $this->assertSame('6300.00', $lastCorrection['rectified_payments'][0]['payment_amount_after']);
        $this->assertSame(5, AuditLog::query()->where('action', 'movimiento_caja_rectificado')->count());

        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('6300.00', $report['receipt_totals']['purchase_value']);
        $this->assertSame('6300.00', $report['receipt_totals']['paid']);
        $this->assertSame('0.00', $report['receipt_totals']['pending']);
        $pdfHtml = view('cash-sessions.pdf', [
            ...$report,
            'isPdf' => true,
            'receipt_edits' => app(CashReportService::class)->receiptEditsForSession($session),
        ])->render();
        $this->assertStringNotContainsString('Pago adicional / movimiento', $pdfHtml);
        $this->assertStringNotContainsString('Pago adicional por edición de recibo', $pdfHtml);
        $this->get(route('cash-sessions.pdf', $session))->assertOk()->assertSee('%PDF', false);
        $excelDownload = $this->get(route('cash-sessions.excel', $session))->assertOk()->assertDownload();
        $excelPath = tempnam(sys_get_temp_dir(), 'legacy-receipt-correction-');
        try {
            file_put_contents($excelPath, $excelDownload->streamedContent());
            $excel = IOFactory::load($excelPath)->getSheetByName('Reporte Diario');
            $this->assertSame('6.300', $excel->getCell('G7')->getValue());
            $this->assertSame('6.300', $excel->getCell('L7')->getValue());
            $this->assertSame('0', $excel->getCell('M7')->getValue());
        } finally {
            @unlink($excelPath);
        }
        $closedSession = app(CashClosureService::class)->close($session, $worker, ['BOB' => '13700.00'], null, (string) Str::uuid(), null);
        $closedReport = app(CashReportService::class)->forSession($closedSession);
        $this->assertSame('closed', $closedSession->status);
        $this->assertSame('13700.00', $closedReport['cash_real']);
        $this->assertSame('6300.00', $closedReport['receipt_totals']['purchase_value']);
        $this->assertSame('6300.00', $closedReport['receipt_totals']['paid']);
    }

    public function test_receipt_edit_supports_historical_advance_and_preserves_its_amount(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'partial',
            'initial_payment_amount' => '30',
        ]);
        $this->addLegacyEditPayment($receipt, $session, $worker, '100', '70');

        foreach (['120', '80'] as $price) {
            $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => $price]],
                'distribution_confirmation' => '1',
            ]))->assertRedirect()->assertSessionHasNoErrors();
        }

        $receipt->refresh();
        $payments = $receipt->payments()->orderBy('payment_sequence')->get();
        $this->assertSame('80.00', $receipt->subtotal);
        $this->assertSame('80.00', $receipt->paid_amount);
        $this->assertSame('80.00', $receipt->advance_amount);
        $this->assertSame(['80.00', '0.00'], $payments->pluck('amount')->all());
        $this->assertSame($payments->pluck('amount')->all(), $payments->map(fn ($payment) => $payment->cashMovement->amount)->all());
        $this->assertSame(3, $receipt->edits()->count());
    }

    public function test_legacy_receipt_correction_rejects_additional_amount_when_cash_is_insufficient(): void
    {
        [$worker, $session] = $this->openSession('7000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $this->addLegacyEditPayment($receipt, $session, $worker, '6000', '1000');
        $paymentAmounts = $receipt->payments()->pluck('amount')->all();
        $movementAmounts = $session->movements()->pluck('amount')->all();
        $editCount = $receipt->edits()->count();

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '7500']],
            'distribution_confirmation' => '1',
        ]))->assertRedirect()->assertSessionHasErrors('items');

        $this->assertSame('6000.00', $receipt->fresh()->subtotal);
        $this->assertSame('6000.00', $receipt->fresh()->cancelled_total);
        $this->assertSame($paymentAmounts, $receipt->payments()->pluck('amount')->all());
        $this->assertSame($movementAmounts, $session->movements()->pluck('amount')->all());
        $this->assertSame($editCount, $receipt->edits()->count());
        $this->assertSame('1000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_legacy_payment_rectification_rolls_back_receipt_payment_and_movement_when_audit_fails(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $this->addLegacyEditPayment($receipt, $session, $worker, '6000', '1000');
        $paymentsBefore = $receipt->payments()->pluck('amount', 'id')->all();
        $movementsBefore = $session->movements()->pluck('amount', 'id')->all();
        $editsBefore = $receipt->edits()->count();
        $audit = \Mockery::mock(AuditLogger::class);
        $audit->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit unavailable'));
        app()->instance(AuditLogger::class, $audit);

        try {
            app(CashReceiptService::class)->edit($receipt, $session, $worker, $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '5500']],
                'distribution_confirmation' => '1',
            ]));
            $this->fail('El fallo de auditoría debe revertir toda la rectificación histórica.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit unavailable', $exception->getMessage());
        }

        $this->assertSame('6000.00', $receipt->fresh()->subtotal);
        $this->assertSame('6000.00', $receipt->fresh()->cancelled_total);
        $this->assertSame($paymentsBefore, $receipt->payments()->pluck('amount', 'id')->all());
        $this->assertSame($movementsBefore, $session->movements()->pluck('amount', 'id')->all());
        $this->assertSame($editsBefore, $receipt->edits()->count());
        $this->assertSame('4000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_receipt_edit_protects_direct_management_payment_during_historical_correction(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'partial',
            'initial_payment_amount' => '30',
        ]);
        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $managementPayment = app(CashReceiptPaymentService::class)->recordManagementDirectPayment(
            $receipt,
            $manager,
            '70',
            'GER-HIST-070',
            (string) Str::uuid(),
        );
        $initialPayment = $receipt->payments()->where('payment_type', 'initial')->firstOrFail();

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '120']],
            'distribution_confirmation' => '1',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('120.00', $receipt->fresh()->subtotal);
        $this->assertSame('50.00', $initialPayment->fresh()->amount);
        $this->assertSame('70.00', $managementPayment->fresh()->amount);
        $this->assertNull($managementPayment->fresh()->cash_movement_id);
        $this->assertSame('50.00', CashMovement::query()->findOrFail($initialPayment->cash_movement_id)->amount);
        $this->assertSame(1, $receipt->payments()->where('payment_type', 'management')->count());
        $this->assertSame(1, $session->movements()->count());
    }

    public function test_historical_payment_rows_can_be_corrected_to_zero_without_deleting_movements(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '1000']);
        $this->addLegacyEditPayment($receipt, $session, $worker, '2000', '1000');
        $paymentsBefore = $receipt->payments()->orderBy('payment_sequence')->get();
        $paymentIds = $paymentsBefore->pluck('id')->all();
        $movementIds = $paymentsBefore->pluck('cash_movement_id')->all();

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '2']],
            'distribution_confirmation' => '1',
        ]))->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();

        $payments = $receipt->payments()->orderBy('payment_sequence')->get();
        $this->assertSame('2.00', $receipt->fresh()->subtotal);
        $this->assertSame(['2.00', '0.00'], $payments->pluck('amount')->all());
        $this->assertSame($paymentIds, $payments->pluck('id')->all());
        $this->assertSame($movementIds, $payments->pluck('cash_movement_id')->all());
        $this->assertSame($payments->pluck('amount')->all(), $payments->map(fn ($payment) => $payment->cashMovement->amount)->all());
        $this->assertSame(2, $session->movements()->count());
        $report = app(CashReportService::class)->forSession($session);
        $this->assertNotContains('MOV-'.str_pad((string) $payments->last()->cash_movement_id, 8, '0', STR_PAD_LEFT), array_column($report['movement_history'], 'code'));
        $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))
            ->assertOk()->assertDontSee('Pago histórico de caja');
        $zeroPayment = $payments->last();
        $this->get(route('cash-sessions.movements.show', [$session, $zeroPayment->cashMovement]))
            ->assertOk()->assertSee('Egreso histórico asociado a recibo')->assertDontSee('Pago adicional');
        $this->actingAs($worker)->get(route('cash-receipts.payments.print', [$session, $receipt, $zeroPayment]))
            ->assertOk()->assertSee('Pagado ahora:')->assertSee('Bs 0');

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '3']],
            'distribution_confirmation' => '1',
        ]))->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();
        $paymentsAfterRecovery = $receipt->payments()->orderBy('payment_sequence')->get();
        $this->assertSame('3.00', $receipt->fresh()->subtotal);
        $this->assertSame('0.00', $receipt->fresh()->remaining_amount);
        $this->assertSame(['3.00', '0.00'], $paymentsAfterRecovery->pluck('amount')->all());
        $this->assertSame($paymentIds, $paymentsAfterRecovery->pluck('id')->all());
        $this->assertSame($movementIds, $paymentsAfterRecovery->pluck('cash_movement_id')->all());
        $this->assertSame($paymentsAfterRecovery->pluck('amount')->all(), $paymentsAfterRecovery->map(fn ($payment) => $payment->cashMovement->amount)->all());
        $this->assertSame(3, $receipt->edits()->count());
        $this->assertSame(2, $receipt->payments()->count());
        $this->assertSame(2, $session->movements()->count());
    }

    public function test_initial_payment_can_be_corrected_to_zero_while_management_payment_stays_unchanged(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'partial',
            'initial_payment_amount' => '30',
        ]);
        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $managementPayment = app(CashReceiptPaymentService::class)->recordManagementDirectPayment(
            $receipt,
            $manager,
            '70',
            'GER-ZERO-070',
            (string) Str::uuid(),
        );
        $initialPayment = $receipt->payments()->where('payment_type', 'initial')->firstOrFail();
        $initialMovement = $initialPayment->cashMovement;

        foreach (['70', '80'] as $price) {
            $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => $price]],
                'distribution_confirmation' => '1',
            ]))->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();
        }

        $receipt->refresh();
        $this->assertSame('80.00', $receipt->subtotal);
        $this->assertSame('80.00', $receipt->cancelled_total);
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('Pagado', $receipt->payment_status);
        $this->assertSame('10.00', $initialPayment->fresh()->amount);
        $this->assertSame('10.00', $initialMovement->fresh()->amount);
        $this->assertSame('70.00', $managementPayment->fresh()->amount);
        $this->assertNull($managementPayment->fresh()->cash_movement_id);
        $this->assertSame(1, $session->movements()->count());
        $this->assertSame(2, $receipt->payments()->count());
        $this->assertSame(2, $receipt->edits()->count());
    }

    public function test_receipt_without_initial_payment_can_correct_same_session_installment_up_and_down(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'none',
        ]);
        $payment = app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '100', (string) Str::uuid());
        $movement = $payment->cashMovement;
        $paymentId = $payment->id;
        $movementId = $movement->id;

        $this->get(route('cash-receipts.edit', [$session, $receipt]))->assertOk()
            ->assertSee('data-receipt-distribution', false)
            ->assertSee('Abono de caja rectificable')
            ->assertSee('rectifiable', false);
        $downCorrection = $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '80']],
        ]);
        $this->put(route('cash-receipts.update', [$session, $receipt]), $downCorrection)
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();

        $payment->refresh();
        $movement->refresh();
        $receipt->refresh();
        $this->assertSame('80.00', $receipt->subtotal);
        $this->assertSame('80.00', $receipt->cancelled_total);
        $this->assertSame('80.00', $receipt->paid_amount);
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('0.00', $receipt->advance_amount);
        $this->assertSame('Pagado', $receipt->payment_status);
        $this->assertSame($paymentId, $payment->id);
        $this->assertSame($movementId, $movement->id);
        $this->assertSame('80.00', $payment->amount);
        $this->assertSame('80.00', $movement->amount);
        $this->assertSame('receipt_payment', $movement->source_type);
        $this->assertSame('920.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $downAudit = $receipt->edits()->firstOrFail()->after_data['financial_correction']['rectified_payments'][0];
        $this->assertSame('installment', $downAudit['payment_type']);
        $this->assertSame('100.00', $downAudit['payment_amount_before']);
        $this->assertSame('80.00', $downAudit['payment_amount_after']);
        $this->assertSame('100.00', $downAudit['movement_amount_before']);
        $this->assertSame('80.00', $downAudit['movement_amount_after']);
        $this->assertSame('-20.00', $downAudit['difference']);

        $upCorrection = $this->editData($receipt->fresh(), [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '120']],
        ]);
        $this->put(route('cash-receipts.update', [$session, $receipt]), $upCorrection)
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();
        $this->put(route('cash-receipts.update', [$session, $receipt]), $upCorrection)
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();

        $receipt->refresh();
        $this->assertSame('120.00', $receipt->subtotal);
        $this->assertSame('120.00', $receipt->paid_amount);
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('120.00', $payment->fresh()->amount);
        $this->assertSame('120.00', $movement->fresh()->amount);
        $this->assertSame('880.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(2, $receipt->edits()->count());
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(1, $session->movements()->count());
        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('120.00', $report['receipt_totals']['paid']);
        $this->assertSame('0.00', $report['receipt_totals']['pending']);
    }

    public function test_receipt_without_initial_payment_requires_distribution_confirmation_for_multiple_installments(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'none',
        ]);
        app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '30', (string) Str::uuid());
        app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '70', (string) Str::uuid());
        $paymentsBefore = $receipt->payments()->orderBy('payment_sequence')->get();
        $idsBefore = $paymentsBefore->pluck('id')->all();
        $movementIdsBefore = $paymentsBefore->pluck('cash_movement_id')->all();
        $correctionData = $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '80']],
        ]);

        $this->put(route('cash-receipts.update', [$session, $receipt]), $correctionData)
            ->assertRedirect()->assertSessionHasErrors('distribution_confirmation');
        $this->assertSame(['30.00', '70.00'], $receipt->payments()->orderBy('payment_sequence')->pluck('amount')->all());
        $this->assertSame(0, $receipt->edits()->count());

        $correctionData['distribution_confirmation'] = '1';
        $this->put(route('cash-receipts.update', [$session, $receipt]), $correctionData)
            ->assertRedirect(route('cash-receipts.show', [$session, $receipt]))->assertSessionHasNoErrors();
        $payments = $receipt->payments()->orderBy('payment_sequence')->get();
        $this->assertSame('80.00', $receipt->fresh()->subtotal);
        $this->assertSame(['30.00', '50.00'], $payments->pluck('amount')->all());
        $this->assertSame($idsBefore, $payments->pluck('id')->all());
        $this->assertSame($movementIdsBefore, $payments->pluck('cash_movement_id')->all());
        $this->assertSame($payments->pluck('amount')->all(), $payments->map(fn ($row) => $row->cashMovement->amount)->all());
        $this->assertSame('920.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame(2, $receipt->payments()->count());
        $this->assertSame(2, $session->movements()->count());
    }

    public function test_receipt_with_only_management_payment_cannot_change_economic_total(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'none',
        ]);
        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $managementPayment = app(CashReceiptPaymentService::class)->recordManagementDirectPayment(
            $receipt,
            $manager,
            '100',
            'GER-NO-CASH-100',
            (string) Str::uuid(),
        );

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '80']],
        ]))->assertRedirect()->assertSessionHasErrors('items');

        $this->assertSame('100.00', $receipt->fresh()->subtotal);
        $this->assertSame('100.00', $managementPayment->fresh()->amount);
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(0, $session->movements()->count());
        $this->assertSame(0, $receipt->edits()->count());
    }

    public function test_receipt_without_initial_payment_rejects_upward_installment_correction_with_insufficient_cash(): void
    {
        [$worker, $session] = $this->openSession('100.00');
        $receipt = $this->receipt($session, $worker, [
            'price_per_gram' => '100',
            'payment_option' => 'none',
        ]);
        $payment = app(CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $worker, '100', (string) Str::uuid());
        $movement = $payment->cashMovement;

        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '120']],
        ]))->assertRedirect()->assertSessionHasErrors('items');

        $this->assertSame('100.00', $receipt->fresh()->subtotal);
        $this->assertSame('100.00', $payment->fresh()->amount);
        $this->assertSame('100.00', $movement->fresh()->amount);
        $this->assertSame(0, $receipt->edits()->count());
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_edit_form_has_no_payment_modes_and_purchase_creation_keeps_them(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker);

        $this->actingAs($worker)->get(route('cash-receipts.create', $session))->assertOk()
            ->assertSee('name="payment_option" value="full"', false)
            ->assertSee('name="payment_option" value="partial"', false)
            ->assertSee('name="payment_option" value="none"', false);
        $this->get(route('cash-sessions.status', $session))->assertOk()->assertJsonPath('available_cents', '90000');
        $this->get(route('cash-receipts.edit', [$session, $receipt]))->assertOk()
            ->assertDontSee('name="payment_option"', false)
            ->assertSee('data-financial-confirmation', false)
            ->assertSee('Importe anterior')
            ->assertSee('Importe corregido')
            ->assertSee('Efecto en caja');
    }

    public function test_edit_financial_change_requires_explicit_confirmation(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $payment = $receipt->payments()->firstOrFail();
        $movement = CashMovement::query()->findOrFail($payment->cash_movement_id);
        $data = $this->editData($receipt, [
            'financial_confirmation' => null,
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '4500']],
        ]);

        $this->actingAs($worker)
            ->put(route('cash-receipts.update', [$session, $receipt]), $data)
            ->assertRedirect()
            ->assertSessionHasErrors('financial_confirmation');

        $this->assertSame('5000.00', $receipt->fresh()->subtotal);
        $this->assertSame('5000.00', $payment->fresh()->amount);
        $this->assertSame('5000.00', $movement->fresh()->amount);
    }

    public function test_edit_financial_changes_are_rejected_after_the_session_is_closed(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '5000.00'], null, (string) Str::uuid(), null);

        $this->actingAs($worker)->get(route('cash-receipts.edit', [$session, $receipt]))->assertNotFound();
        $this->put(route('cash-receipts.update', [$session, $receipt]), $this->editData($receipt, [
            'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '4500']],
        ]))->assertNotFound();
        $this->assertSame('5000.00', $receipt->fresh()->subtotal);
        $this->assertSame('5000.00', $receipt->payments()->firstOrFail()->amount);
        $this->assertSame('5000.00', $session->movements()->firstOrFail()->amount);
    }

    public function test_edit_financial_correction_rolls_back_all_rows_if_audit_fails(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $receipt = $this->receipt($session, $worker, ['price_per_gram' => '5000']);
        $payment = $receipt->payments()->firstOrFail();
        $movement = CashMovement::query()->findOrFail($payment->cash_movement_id);
        $audit = \Mockery::mock(AuditLogger::class);
        $audit->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit unavailable'));
        app()->instance(AuditLogger::class, $audit);

        try {
            app(CashReceiptService::class)->edit($receipt, $session, $worker, $this->editData($receipt, [
                'items' => [['material' => 'pepa', 'weight_grams' => '1.000000', 'gold_purity' => '91.600000', 'price_per_gram' => '4500']],
            ]));
            $this->fail('The audit failure must abort the full receipt correction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit unavailable', $exception->getMessage());
        }

        $this->assertSame('5000.00', $receipt->fresh()->subtotal);
        $this->assertSame('5000.00', $payment->fresh()->amount);
        $this->assertSame('5000.00', $movement->fresh()->amount);
        $this->assertSame(0, $receipt->edits()->count());
        $this->assertSame('5000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_initial_partial_payment_is_recorded_as_a_cash_payment_and_updates_receipt_status(): void
    {
        [$worker, $session] = $this->openSession('10000.00');
        $this->actingAs($worker)->get(route('cash-receipts.create', $session))->assertOk()
            ->assertSee('name="initial_payment_amount"', false)
            ->assertSee('¿Cuánto dinero entregarás al cliente?')
            ->assertSee('Pagar toda la compra')
            ->assertSee('Entregar solamente una parte')
            ->assertSee('Registrar la compra sin pagar todavía');
        $this->actingAs($worker)->post(route('cash-receipts.store', $session), $this->httpData(['payment_option' => '']))
            ->assertRedirect()->assertSessionHasErrors('payment_option');
        $this->actingAs($worker)->post(route('cash-receipts.store', $session), $this->httpData(['price_per_gram' => '100.50']))
            ->assertRedirect()->assertSessionHasErrors('price_per_gram');
        $this->actingAs($worker)->post(route('cash-receipts.store', $session), $this->httpData(['payment_option' => 'partial', 'initial_payment_amount' => '10.50']))
            ->assertRedirect()->assertSessionHasErrors('initial_payment_amount');
        $this->actingAs($worker)->post(route('cash-receipts.store', $session), $this->httpData(['payment_option' => 'partial', 'initial_payment_amount' => '10']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $receipt = CashReceipt::query()->firstOrFail();
        $this->assertSame('100.00', $receipt->subtotal);
        $this->assertSame('10.00', $receipt->cancelled_total);
        $this->assertSame('10.00', $receipt->advance_amount);
        $this->assertSame('90.00', $receipt->remaining_amount);
        $this->assertSame('Pendiente', $receipt->payment_status);
        $this->assertSame(1, CashReceiptPayment::query()->where('cash_receipt_id', $receipt->id)->count());
        $this->assertSame('initial', $receipt->payments()->firstOrFail()->payment_type);
        $this->assertSame('10.00', $receipt->payments()->firstOrFail()->amount);
        $this->assertSame('9990.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('10.00', $report['receipt_totals']['paid']);
        $this->assertSame('Pendiente', $report['receipt_running'][$receipt->id]['payment_status']);
        $this->actingAs($worker)->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('<th>Estado</th>', false)->assertSee('Pendiente')->assertDontSee('Parcial');

        $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))->assertOk()
            ->assertSee('Pendiente')->assertSee('90')->assertSee('Registrar pago')->assertDontSee('Parcial');
    }

    public function test_full_purchase_with_limited_cash_tracks_pending_and_later_replenishment_payment_without_rewriting_monday(): void
    {
        [$worker, $mondaySession] = $this->openSession('5000.00');
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $otherWorker = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $otherDrawer = $otherWorker->assignedCashDrawers()->firstOrFail();
        $otherSession = app(CashSessionService::class)->open($otherWorker, $otherDrawer->id, (string) Str::uuid(), '5000.00');

        $receipt = $this->receipt($mondaySession, $worker, [
            'customer_name' => 'Cliente pendiente E2E',
            'weight_total' => '1.000000',
            'price_per_gram' => '10000',
            'payment_option' => 'partial',
            'initial_payment_amount' => '5000',
        ]);

        $this->assertSame('10000.00', $receipt->subtotal);
        $this->assertSame('5000.00', $receipt->paid_amount);
        $this->assertSame('5000.00', $receipt->remaining_amount);
        $this->assertSame('Pendiente', $receipt->payment_status);
        $this->assertSame('confirmed', $receipt->status);
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($mondaySession)['BOB']['theoretical']);

        $thermal = $this->get(route('cash-receipts.print', [$mondaySession, $receipt]))->assertOk()->getContent();
        $this->assertStringContainsString('COPIA REGISTRO / ARCHIVO', $thermal);
        $this->assertStringContainsString('10.000', $thermal);
        $this->assertStringContainsString('5.000', $thermal);
        $this->assertStringContainsString('SUBTOTAL:', $thermal);
        $this->assertStringContainsString('ANTICIPO:', $thermal);
        $this->assertStringContainsString('TOTAL:', $thermal);
        $recordCode = $receipt->identifier->code;
        $recordCopyStart = strpos($thermal, 'COPIA REGISTRO / ARCHIVO');
        $this->assertNotFalse($recordCopyStart);
        $this->assertStringNotContainsString($recordCode, substr($thermal, 0, $recordCopyStart));
        $this->assertStringContainsString($recordCode, substr($thermal, $recordCopyStart));
        $this->get(route('cash-receipts.pdf', [$mondaySession, $receipt]))->assertOk()->assertSee('%PDF', false);

        $monday = app(CashReportService::class)->forSession($mondaySession);
        $this->assertSame('10000.00', $monday['receipt_totals']['purchase_value']);
        $this->assertSame('5000.00', $monday['receipt_totals']['paid']);
        $this->assertSame('5000.00', $monday['receipt_totals']['pending']);
        $this->assertSame('5000.00', $monday['pending_totals']['amount']);
        $this->assertSame(1, $monday['pending_totals']['count']);
        $this->assertSame('5000.00', $monday['pending_totals']['paid_accumulated']);
        $this->assertSame('0.00', $monday['cash_real']);
        $this->assertSame('-5000.00', $monday['cash_projected']);
        $pdfReportHtml = view('cash-sessions.pdf', [...$monday, 'isPdf' => true])->render();
        $this->assertStringContainsString('Control de pendientes al corte', $pdfReportHtml);
        $this->assertStringContainsString('Pagos acumulados al corte', $pdfReportHtml);
        $this->assertStringContainsString('10.000', $pdfReportHtml);
        $this->assertStringContainsString('5.000', $pdfReportHtml);
        $this->assertStringNotContainsString('Parcial', $pdfReportHtml);

        $pendingExcel = $this->get(route('cash-sessions.excel', $mondaySession))->assertOk()->assertDownload();
        $pendingExcelPath = tempnam(sys_get_temp_dir(), 'cash-pending-');
        try {
            file_put_contents($pendingExcelPath, $pendingExcel->streamedContent());
            $pendingSheet = IOFactory::load($pendingExcelPath)->getSheetByName('Reporte Diario');
            $pendingRow = null;
            for ($row = 1; $row <= $pendingSheet->getHighestRow(); $row++) {
                if ($pendingSheet->getCell('A'.$row)->getValue() === $receipt->identifier->code
                    && $pendingSheet->getCell('H'.$row)->getValue() === 'Pendiente') {
                    $pendingRow = $row;
                }
            }
            $this->assertNotNull($pendingRow);
            $this->assertSame('10.000', $pendingSheet->getCell('E'.$pendingRow)->getValue());
            $this->assertSame('5.000', $pendingSheet->getCell('F'.$pendingRow)->getValue());
            $this->assertSame('5.000', $pendingSheet->getCell('G'.$pendingRow)->getValue());
            $this->assertSame('Pendiente', $pendingSheet->getCell('H'.$pendingRow)->getValue());
            $this->assertSame('Pagar saldo pendiente', $pendingSheet->getCell('J'.$pendingRow)->getValue());
            $this->assertSame(route('cash-receipts.show', [$mondaySession, $receipt]), $pendingSheet->getCell('J'.$pendingRow)->getHyperlink()->getUrl());
        } finally {
            @unlink($pendingExcelPath);
        }

        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $branch = $drawer->branch;
        $this->actingAs($manager)->get(route('cash-receipts.pending'))->assertOk()
            ->assertSee('Cliente pendiente E2E')->assertSee('5.000');
        $this->get(route('cash-receipts.pending', ['branch_id' => $otherDrawer->branch_id]))
            ->assertOk()->assertDontSee('Cliente pendiente E2E');
        $this->actingAs($worker)->get(route('cash-receipts.pending'))->assertForbidden();

        app(CashClosureService::class)->close($mondaySession, $worker, ['BOB' => '0.00'], 'Cierre lunes', (string) Str::uuid(), null);
        app(CashClosureService::class)->close($otherSession, $otherWorker, ['BOB' => '5000.00'], 'Cierre lunes', (string) Str::uuid(), null);
        $this->assertSame('0.00', $mondaySession->counts()->where('currency_code', 'BOB')->value('counted_amount'));

        $this->travelTo(now()->addDay()->startOfDay()->addHours(9));
        $tuesdaySession = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '0.00');
        $otherTuesdaySession = app(CashSessionService::class)->open($otherWorker, $otherDrawer->id, (string) Str::uuid(), '5000.00');
        $otherBranch = $otherDrawer->branch;

        $receive = [
            'direction' => 'receive', 'counterparty_branch_name' => $otherBranch->name,
            'amount' => '5000', 'reference' => 'REPO-5000-E2E', 'concept' => 'Reposición para compra pendiente',
            'idempotency_key' => (string) Str::uuid(),
        ];
        $send = [
            'direction' => 'send', 'counterparty_branch_name' => $branch->name,
            'amount' => '5000', 'reference' => 'REPO-5000-E2E', 'concept' => 'Reposición para compra pendiente',
            'idempotency_key' => (string) Str::uuid(),
        ];
        $this->actingAs($worker)->post(route('cash-sessions.transfers.store', $tuesdaySession), $receive)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-sessions.transfers.store', $tuesdaySession), $receive)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($tuesdaySession)['BOB']['theoretical']);
        $this->actingAs($otherWorker)->post(route('cash-sessions.transfers.store', $otherTuesdaySession), $send)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-sessions.transfers.store', $otherTuesdaySession), $send)->assertRedirect()->assertSessionHasNoErrors();

        $requests = CashTransferRequest::query()->where('reference', 'REPO-5000-E2E')->get();
        $this->assertCount(2, $requests);
        $this->assertSame(['matched'], $requests->pluck('status')->unique()->values()->all());
        $this->assertSame(0, $tuesdaySession->movements()->count());
        $this->actingAs($worker)->post(route('cash-transfers.approve', $requests->first()))->assertForbidden();
        $this->actingAs($manager)->post(route('cash-transfers.approve', $requests->first()))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('cash-transfers.approve', $requests->first()))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $requests->first()->fresh()->status);
        $this->assertSame(1, $tuesdaySession->movements()->where('source_type', 'internal_transfer')->count());
        $this->assertSame(1, $otherTuesdaySession->movements()->where('source_type', 'internal_transfer')->count());
        $this->assertSame('5000.00', app(CashBalanceService::class)->forSession($tuesdaySession)['BOB']['theoretical']);
        $receipt->refresh();
        $this->assertSame('5000.00', $receipt->paid_amount);
        $this->assertSame('5000.00', $receipt->remaining_amount);
        $this->assertSame('Pendiente', $receipt->payment_status);
        $this->assertSame(1, $receipt->payments()->count());
        $afterReplenishment = app(CashReportService::class)->forSession($tuesdaySession);
        $this->assertSame('0.00', $afterReplenishment['receipt_totals']['paid']);
        $this->assertSame('5000.00', $afterReplenishment['pending_totals']['amount']);
        $this->assertSame('5000.00', $afterReplenishment['pending_totals']['paid_accumulated']);
        $this->assertSame('5000.00', $afterReplenishment['cash_real']);
        $this->assertSame('0.00', $afterReplenishment['cash_projected']);

        $paymentKey = (string) Str::uuid();
        $this->actingAs($worker)->post(route('cash-receipts.installments.store', [$tuesdaySession, $receipt]), [
            'amount' => '5000', 'idempotency_key' => $paymentKey,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-receipts.installments.store', [$tuesdaySession, $receipt]), [
            'amount' => '5000', 'idempotency_key' => $paymentKey,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $receipt->refresh();
        $this->assertSame('Pagado', $receipt->payment_status);
        $this->assertSame('0.00', $receipt->remaining_amount);
        $this->assertSame('10000.00', $receipt->paid_amount);
        $this->assertSame(2, $receipt->payments()->count());
        $installment = $receipt->payments()->where('payment_type', 'installment')->firstOrFail();
        $this->assertSame($worker->id, $installment->recorded_by);
        $this->assertSame($tuesdaySession->id, $installment->cash_session_id);
        $this->assertSame($installment->cash_movement_id, $installment->cashMovement->id);
        $this->assertNotNull($installment->paid_at);
        $this->assertSame(1, $tuesdaySession->movements()->where('source_type', 'receipt_payment')->count());
        $this->assertSame('5000.00', $tuesdaySession->movements()->where('source_type', 'receipt_payment')->value('amount'));
        $this->assertSame('0.00', app(CashBalanceService::class)->forSession($tuesdaySession)['BOB']['theoretical']);
        $this->assertSame(0, app(CashReceiptPendingService::class)->currentForDrawer($drawer->id)['count']);

        $mondayAfterTuesday = app(CashReportService::class)->forSession($mondaySession->fresh());
        $this->assertSame('5000.00', $mondayAfterTuesday['receipt_totals']['paid']);
        $this->assertSame('5000.00', $mondayAfterTuesday['receipt_totals']['pending']);
        $this->assertSame('5000.00', $mondayAfterTuesday['pending_totals']['paid_accumulated']);
        $this->assertSame('Pendiente', $mondayAfterTuesday['receipt_running'][$receipt->id]['payment_status']);
        $this->assertSame('0.00', $mondayAfterTuesday['cash_real']);
        $this->assertSame('-5000.00', $mondayAfterTuesday['cash_projected']);
        $this->assertSame(0, $tuesdaySession->counts()->count());

        $tuesday = app(CashReportService::class)->forSession($tuesdaySession->fresh());
        $this->assertSame('0.00', $tuesday['receipt_totals']['purchase_value']);
        $this->assertSame('5000.00', $tuesday['receipt_totals']['paid']);
        $this->assertSame('0.00', $tuesday['receipt_totals']['pending']);
        $this->assertSame('10000.00', $tuesday['pending_totals']['paid_accumulated']);
        $installmentRow = collect($tuesday['movement_history'])->firstWhere('detail', 'Abono a compra pendiente');
        $this->assertSame('5000.00', $installmentRow['expense']);
        $this->assertSame('5000.00', $installmentRow['installment_payment']);
        $this->assertSame('0.00', $installmentRow['balance']);
        $this->assertSame(1, $tuesdaySession->movements()->where('source_type', 'receipt_payment')->count());
        $tuesdayPage = $this->actingAs($worker)->get(route('cash-sessions.show', $tuesdaySession))->assertOk();
        preg_match('/<table class="report-table cash-movement-table[^\"]*"[^>]*>(.*?)<\\/table>/s', $tuesdayPage->getContent(), $movementTable);
        $this->assertNotEmpty($movementTable);
        $this->assertSame(10, preg_match_all('/<th\\b/', $movementTable[1]));
        $this->assertStringContainsString('Bs 5.000', strip_tags($tuesdayPage->getContent()));
        $tuesdayPdfHtml = view('cash-sessions.pdf', [...$tuesday, 'isPdf' => true])->render();
        $this->assertStringContainsString('<th>Abonos a compras pendientes</th>', $tuesdayPdfHtml);
        $this->assertStringContainsString('Abono a compra pendiente', $tuesdayPdfHtml);
        $tuesdayExcel = $this->get(route('cash-sessions.excel', $tuesdaySession))->assertOk()->assertDownload();
        $tuesdayExcelPath = tempnam(sys_get_temp_dir(), 'cash-installment-');
        try {
            file_put_contents($tuesdayExcelPath, $tuesdayExcel->streamedContent());
            $tuesdaySheet = IOFactory::load($tuesdayExcelPath)->getSheetByName('Reporte Diario');
            $movementHeaderRow = null;
            $installmentExcelRow = null;
            for ($row = 1; $row <= $tuesdaySheet->getHighestRow(); $row++) {
                if ($tuesdaySheet->getCell('A'.$row)->getValue() === 'CÓDIGO'
                    && $tuesdaySheet->getCell('F'.$row)->getValue() === 'ABONOS A COMPRAS PENDIENTES') {
                    $movementHeaderRow = $row;
                }
                if ($tuesdaySheet->getCell('C'.$row)->getValue() === 'Abono a compra pendiente') {
                    $installmentExcelRow = $row;
                }
            }
            $this->assertNotNull($movementHeaderRow);
            $this->assertSame('SALDO EN CAJA', $tuesdaySheet->getCell('G'.$movementHeaderRow)->getValue());
            $this->assertSame('DINERO RECIBIDO DE OTRA SUCURSAL', $tuesdaySheet->getCell('H'.$movementHeaderRow)->getValue());
            $this->assertNotNull($installmentExcelRow);
            $this->assertSame('Bs 5.000', $tuesdaySheet->getCell('E'.$installmentExcelRow)->getValue());
            $this->assertSame('Bs 5.000', $tuesdaySheet->getCell('F'.$installmentExcelRow)->getValue());
            $this->assertSame('Bs 0', $tuesdaySheet->getCell('G'.$installmentExcelRow)->getValue());
        } finally {
            @unlink($tuesdayExcelPath);
        }
    }

    public function test_purchase_can_be_confirmed_without_a_cash_payment_and_overpayment_never_creates_money(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $withoutInitialPayment = $this->receipt($session, $worker, ['payment_option' => 'none']);
        $this->assertSame('confirmed', $withoutInitialPayment->status);
        $this->assertSame('0.00', $withoutInitialPayment->paid_amount);
        $this->assertSame('100.00', $withoutInitialPayment->remaining_amount);
        $this->assertSame('Pendiente', $withoutInitialPayment->payment_status);
        $this->assertNull($withoutInitialPayment->cash_movement_id);
        $this->assertSame(0, $withoutInitialPayment->payments()->count());
        $this->assertSame(0, $session->movements()->count());

        try {
            $this->receipt($session, $worker, [
                'weight_total' => '1.000000', 'price_per_gram' => '2000', 'initial_payment_amount' => '1500',
                'payment_option' => 'partial',
            ]);
            $this->fail('No debe registrar un pago inicial mayor al efectivo real disponible.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertSame(1, CashReceipt::query()->count());
        $this->assertSame(0, $session->movements()->count());
        $this->assertSame('1000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
    }

    public function test_installment_on_a_later_day_is_audited_and_idempotent(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, ['payment_option' => 'partial', 'initial_payment_amount' => '30']);
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '970.00'], null, (string) Str::uuid(), null);

        $this->travelTo(now()->addDay());
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $nextSession = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '970.00');
        $paymentPage = $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))->assertOk();
        $paymentPage->assertSee(route('cash-receipts.installments.store', [$nextSession, $receipt]), false);
        $payload = ['amount' => '70', 'idempotency_key' => (string) Str::uuid()];

        $this->post(route('cash-receipts.installments.store', [$nextSession, $receipt]), ['amount' => '71', 'idempotency_key' => (string) Str::uuid()])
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
        $this->assertSame(1, AuditLog::query()->where('action', 'recibo_abono_registrado')->count());

        $show = $this->actingAs($worker)->get(route('cash-receipts.show', [$session, $receipt]))->assertOk();
        $show->assertSee('Pagado')->assertSee('Abono')->assertDontSee('Guardar abono');
    }

    public function test_authorized_management_direct_payment_reduces_debt_without_creating_branch_cash(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, ['payment_option' => 'none']);
        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $key = (string) Str::uuid();
        $payload = ['amount' => '30', 'external_reference' => 'GER-REC-2026-030', 'idempotency_key' => $key];

        $this->actingAs($worker)->post(route('cash-receipts.management-payment.store', $receipt), $payload)->assertForbidden();
        $this->actingAs($manager)->get(route('cash-receipts.show', [$session, $receipt]))->assertOk()
            ->assertSee('Pago directo de Gerencia')->assertSee('sin crear ingresos o egresos ficticios');
        $this->post(route('cash-receipts.management-payment.store', $receipt), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('cash-receipts.management-payment.store', $receipt), $payload)->assertRedirect()->assertSessionHasNoErrors();

        $payment = $receipt->payments()->where('payment_type', 'management')->firstOrFail();
        $this->assertSame('30.00', $payment->amount);
        $this->assertSame('GER-REC-2026-030', $payment->external_reference);
        $this->assertNull($payment->cash_session_id);
        $this->assertNull($payment->cash_movement_id);
        $this->assertSame((int) $manager->id, (int) $payment->recorded_by);
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(0, $session->movements()->count());
        $this->assertSame('1000.00', app(CashBalanceService::class)->forSession($session)['BOB']['theoretical']);
        $this->assertSame('30.00', $receipt->fresh()->paid_amount);
        $this->assertSame('70.00', $receipt->fresh()->remaining_amount);
        $this->assertSame('Pendiente', $receipt->fresh()->payment_status);

        $report = app(CashReportService::class)->forSession($session);
        $this->assertSame('0.00', $report['receipt_totals']['paid']);
        $this->assertSame('30.00', $report['pending_totals']['paid_accumulated']);
        $this->assertSame('70.00', $report['pending_totals']['amount']);
        $audit = AuditLog::query()->where('action', 'recibo_pago_directo_gerencia_registrado')->firstOrFail();
        $this->assertSame('GER-REC-2026-030', $audit->metadata['external_reference']);
        $this->assertSame((int) $manager->id, (int) $audit->metadata['authorized_by']);
        $this->assertNull($audit->metadata['cash_movement_id']);
    }

    public function test_management_direct_payment_after_close_does_not_rewrite_closed_day_report(): void
    {
        [$worker, $session] = $this->openSession('1000.00');
        $receipt = $this->receipt($session, $worker, ['payment_option' => 'none']);
        app(CashClosureService::class)->close($session, $worker, ['BOB' => '1000.00'], 'Cierre previo', (string) Str::uuid(), null);
        $manager = User::query()->where('email', 'admin@demo.local')->firstOrFail();

        $this->travelTo(now()->addDay()->startOfDay()->addHours(10));
        app(CashReceiptPaymentService::class)->recordManagementDirectPayment($receipt, $manager, '40.00', 'GER-DIA-2-040', (string) Str::uuid());
        $this->travelTo(now()->addHours(1));
        app(CashReceiptPaymentService::class)->recordManagementDirectPayment($receipt, $manager, '60.00', 'GER-DIA-2-060', (string) Str::uuid());

        $closedReport = app(CashReportService::class)->forSession($session->fresh());
        $this->assertSame('0.00', $closedReport['receipt_totals']['paid']);
        $this->assertSame('100.00', $closedReport['receipt_totals']['pending']);
        $this->assertSame('0.00', $closedReport['pending_totals']['paid_accumulated']);
        $this->assertSame('100.00', $closedReport['pending_totals']['amount']);
        $this->assertSame('1000.00', $closedReport['cash_real']);
        $this->assertSame(2, $receipt->payments()->where('payment_type', 'management')->count());
    }

    public function test_insufficient_cash_rejects_purchase_without_consuming_code_or_creating_movement(): void
    {
        [$worker, $session] = $this->openSession('100.00');
        try {
            $this->receipt($session, $worker, ['weight_total' => '1.000000', 'price_per_gram' => '101']);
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
        $data = $this->receiptData(['idempotency_key' => $key, 'weight_total' => '1.000000', 'price_per_gram' => '100']);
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
        $otherDrawer = $other->assignedCashDrawers()->firstOrFail();
        $otherSession = app(CashSessionService::class)->open($other, $otherDrawer->id, (string) Str::uuid(), '1000.00');
        $this->post(route('cash-receipts.installments.store', [$otherSession, $receipt]), [
            'amount' => '1', 'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasErrors('cash_session');
        $this->assertSame(1, $receipt->payments()->count());
        $this->assertSame(0, $otherSession->movements()->count());
    }

    public function test_pdf_and_xlsx_are_generated_from_the_persisted_report(): void
    {
        [$worker, $session] = $this->openSession('20000.00');
        $first = $this->receipt($session, $worker, ['weight_total' => '6.100000', 'price_per_gram' => '1330', 'gold_purity' => '96.000000']);
        $this->receipt($session, $worker, ['weight_total' => '2.000000', 'price_per_gram' => '1500']);
        $pending = $this->receipt($session, $worker, [
            'weight_total' => '1.000000', 'price_per_gram' => '10',
            'payment_option' => 'partial', 'initial_payment_amount' => '5',
        ]);
        $this->post(route('cash-receipts.installments.store', [$session, $pending]), [
            'amount' => '5', 'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('cash-sessions.pdf', $session))->assertOk()->assertSee('%PDF', false);
        $this->get(route('cash-receipts.pdf', [$session, $first]))->assertOk()->assertSee('%PDF', false);
        $pdfVariables = app(CashReportService::class)->forSession($session);
        $pdfVariables['isPdf'] = true;
        $pdfHtml = view('cash-sessions.pdf', $pdfVariables)->render();
        $this->assertStringContainsString('<th>Estado</th>', $pdfHtml);
        $this->assertStringContainsString('<th>Abonos a compras pendientes</th>', $pdfHtml);
        $this->assertStringContainsString('Abono a compra pendiente', $pdfHtml);
        $this->assertStringContainsString('94,549451 %', $pdfHtml);
        $this->assertStringContainsString('APERTURA', $pdfHtml);
        $download = $this->get(route('cash-sessions.excel', $session))->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'cash-report-');
        try {
            file_put_contents($path, $download->streamedContent());
            $sheet = IOFactory::load($path)->getSheetByName('Reporte Diario');
            $this->assertSame($first->identifier->code, $sheet->getCell('A7')->getValue());
            $this->assertSame('6,1', $sheet->getCell('D7')->getValue());
            $this->assertSame('8,1', $sheet->getCell('I8')->getValue());
            $this->assertSame('11.113', $sheet->getCell('J8')->getValue());
            $this->assertSame('3.000', $sheet->getCell('K8')->getValue());
            $this->assertSame('94,549451 %', $sheet->getCell('M10')->getValue());
            $this->assertSame('Pagado', $sheet->getCell('N7')->getValue());
            $movementHeaderRow = null;
            $installmentExcelRow = null;
            $initialPurchaseRow = null;
            for ($row = 1; $row <= $sheet->getHighestRow(); $row++) {
                if ($sheet->getCell('A'.$row)->getValue() === 'CÓDIGO'
                    && $sheet->getCell('F'.$row)->getValue() === 'ABONOS A COMPRAS PENDIENTES') {
                    $movementHeaderRow = $row;
                }
                if ($sheet->getCell('C'.$row)->getValue() === 'Abono a compra pendiente') {
                    $installmentExcelRow = $row;
                }
                if ($sheet->getCell('C'.$row)->getValue() === 'Compra de oro') {
                    $initialPurchaseRow = $row;
                }
            }
            $this->assertNotNull($movementHeaderRow);
            $this->assertSame('SALDO EN CAJA', $sheet->getCell('G'.$movementHeaderRow)->getValue());
            $this->assertSame('DINERO ENVIADO A OTRA SUCURSAL', $sheet->getCell('I'.$movementHeaderRow)->getValue());
            $this->assertNotNull($installmentExcelRow);
            $this->assertSame('Bs 5', $sheet->getCell('E'.$installmentExcelRow)->getValue());
            $this->assertSame('Bs 5', $sheet->getCell('F'.$installmentExcelRow)->getValue());
            $this->assertNotNull($initialPurchaseRow);
            $this->assertSame('—', $sheet->getCell('F'.$initialPurchaseRow)->getValue(), 'El pago inicial no debe figurar como abono posterior.');
            $openingRow = null;
            for ($row = 1; $row <= $sheet->getHighestRow(); $row++) {
                if ($sheet->getCell('A'.$row)->getValue() === 'APERTURA') {
                    $openingRow = $row;
                    break;
                }
            }
            $this->assertNotNull($openingRow);
            $this->assertSame('Bs 20.000', $sheet->getCell('G'.$openingRow)->getValue());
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

    private function addLegacyEditPayment(CashReceipt $receipt, CashSession $session, User $worker, string $newSubtotal, string $additionalAmount): array
    {
        $receipt->refresh()->load(['identifier', 'items', 'payments']);
        $previousSubtotalCents = MoneyAmount::toCents((string) $receipt->subtotal);
        $previousPaidCents = MoneyAmount::toCents((string) $receipt->paid_amount);
        $newSubtotalCents = MoneyAmount::toCents($newSubtotal);
        $additionalCents = MoneyAmount::toCents($additionalAmount);
        $idempotencyKey = (string) Str::uuid();
        $movement = app(\App\Services\CashMovementService::class)->record(
            $session,
            $worker,
            'expense',
            $additionalAmount,
            'BOB',
            'Pago adicional al editar recibo '.$receipt->identifier->code,
            $receipt->identifier->code,
            $idempotencyKey,
            'receipt_edit_payment',
            $idempotencyKey,
            'Pago entregado durante la edición histórica de prueba.',
        );
        $paidAfterCents = $previousPaidCents + $additionalCents;
        $edit = \App\Models\CashReceiptEdit::query()->create([
            'cash_receipt_id' => $receipt->id,
            'cash_session_id' => $session->id,
            'edited_by' => $worker->id,
            'cash_movement_id' => $movement->id,
            'idempotency_key' => $idempotencyKey,
            'reason' => 'Edición económica histórica de prueba',
            'previous_subtotal' => MoneyAmount::fromCents($previousSubtotalCents),
            'new_subtotal' => MoneyAmount::fromCents($newSubtotalCents),
            'amount_delta' => MoneyAmount::fromCents($newSubtotalCents - $previousSubtotalCents),
            'additional_payment_amount' => MoneyAmount::fromCents($additionalCents),
            'before_data' => [
                'subtotal' => MoneyAmount::fromCents($previousSubtotalCents),
                'paid_total' => MoneyAmount::fromCents($previousPaidCents),
                'manual_adjustment_total' => '0.00',
            ],
            'after_data' => [
                'subtotal' => MoneyAmount::fromCents($newSubtotalCents),
                'paid_total' => MoneyAmount::fromCents($paidAfterCents),
                'manual_adjustment_total' => '0.00',
                'amount_added' => '0.00',
            ],
            'edited_at' => now(),
        ]);
        $payment = $receipt->payments()->create([
            'cash_session_id' => $session->id,
            'cash_movement_id' => $movement->id,
            'recorded_by' => $worker->id,
            'payment_type' => 'edit_adjustment',
            'payment_sequence' => ((int) $receipt->payments()->max('payment_sequence')) + 1,
            'amount' => MoneyAmount::fromCents($additionalCents),
            'idempotency_key' => $idempotencyKey,
            'paid_at' => now(),
        ]);
        $receipt->update([
            'weight_total' => '1.000000',
            'price_per_gram' => $newSubtotal,
            'gold_purity' => '91.600000',
            'subtotal' => MoneyAmount::fromCents($newSubtotalCents),
            'cancelled_total' => MoneyAmount::fromCents($paidAfterCents),
        ]);
        $receipt->items()->delete();
        $receipt->items()->create([
            'position' => 1,
            'material' => 'pepa',
            'weight_grams' => '1.000000',
            'gold_purity' => '91.600000',
            'price_per_gram' => $newSubtotal,
            'subtotal' => MoneyAmount::fromCents($newSubtotalCents),
        ]);

        return [$edit, $payment, $movement];
    }

    private function receipt(CashSession $session, User $worker, array $overrides = []): CashReceipt
    {
        return app(CashReceiptService::class)->create($session, $worker, array_merge($this->receiptData(), $overrides));
    }

    private function receiptData(array $overrides = []): array
    {
        return array_merge(['operation_type' => 'purchase', 'currency_code' => 'BOB', 'weight_total' => '1.000000', 'price_per_gram' => '100', 'gold_purity' => '91.600000', 'customer_name' => 'Valerto', 'material_origin' => 'Minero', 'payment_option' => 'full', 'idempotency_key' => (string) Str::uuid()], $overrides);
    }

    private function editData(CashReceipt $receipt, array $overrides = []): array
    {
        $receipt->loadMissing('items');
        $items = $receipt->items->map(static fn (CashReceiptItem $item): array => [
            'material' => $item->material,
            'weight_grams' => $item->weight_grams,
            'gold_purity' => $item->gold_purity,
            'price_per_gram' => rtrim(rtrim((string) $item->price_per_gram, '0'), '.'),
        ])->all();

        return array_merge([
            'customer_mode' => 'occasional',
            'material_origin' => $receipt->material_origin,
            'items' => $items,
            'reason' => 'Corregir un error de registro',
            'financial_confirmation' => '1',
            'idempotency_key' => (string) Str::uuid(),
        ], $overrides);
    }

    private function httpData(array $overrides = []): array
    {
        $client = Client::query()->create(['given_names' => 'Cliente', 'paternal_surname' => 'Prueba', 'maternal_surname' => 'Sistema', 'phone' => '70000000', 'department' => 'La Paz', 'municipality' => 'La Paz', 'activity' => 'productor_minero', 'is_active' => true]);

        return array_merge(['customer_mode' => 'registered', 'client_id' => $client->id, 'customer_name' => 'Valerto', 'material_origin' => 'Minero', 'weight_total' => '1.000000', 'price_per_gram' => '100', 'gold_purity' => '91.600000', 'payment_option' => 'full', 'idempotency_key' => (string) Str::uuid()], $overrides);
    }
}
