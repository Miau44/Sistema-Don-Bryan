<?php

namespace Tests\Feature;

use App\Models\CashReceipt;
use App\Models\User;
use App\Services\CashReceiptService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use App\Services\CashClosureService;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrintDocumentLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_use_bolivian_office_landscape_and_watermark_does_not_change_pagination(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->withoutVite();

        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open(
            $worker,
            (int) $drawer->id,
            (string) Str::uuid(),
            '20000000',
        );

        $items = [];
        foreach (range(1, 12) as $index) {
            $items[] = [
                'material' => ['asogue', 'pepa', 'charque'][$index % 3],
                'weight_grams' => '2.500000',
                'gold_purity' => $index % 2 === 0 ? '98.750000' : '96.500000',
                'price_per_gram' => '400000',
            ];
        }

        $receipt = app(CashReceiptService::class)->create($session, $worker, [
            'operation_type' => 'purchase',
            'currency_code' => 'BOB',
            'items' => $items,
            'customer_name' => 'Cliente de prueba con nombre extenso para verificar saltos de línea',
            'material_origin' => 'Localidad de prueba, La Paz',
            'payment_option' => 'full',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $receipt->load(['identifier', 'items', 'payments', 'edits']);
        $this->assertSame(12, $receipt->items->count());
        $this->assertSame('12000000.00', $receipt->subtotal);

        $pendingReceipt = $this->createReceipt($session, $worker, [[
            'material' => 'pepa',
            'weight_grams' => '5.000000',
            'gold_purity' => '95.500000',
            'price_per_gram' => '400000',
        ]], 'partial', '500000', 'Cliente con saldo pendiente');

        $additionalWorkers = [];
        foreach ([2, 3] as $number) {
            $additionalWorker = User::query()->where('email', sprintf('trabajador%02d@demo.local', $number))->firstOrFail();
            $additionalDrawer = $additionalWorker->assignedCashDrawers()->firstOrFail();
            $additionalSession = app(CashSessionService::class)->open(
                $additionalWorker,
                (int) $additionalDrawer->id,
                (string) Str::uuid(),
                '2000000',
            );
            $this->createReceipt($additionalSession, $additionalWorker, [
                ['material' => 'charque', 'weight_grams' => '3.500000', 'gold_purity' => '97.250000', 'price_per_gram' => '100000'],
                ['material' => 'fundido', 'weight_grams' => '4.250000', 'gold_purity' => '99.000000', 'price_per_gram' => '120000'],
            ]);
            $additionalWorkers[] = $additionalWorker;
        }

        $closingWorker = User::query()->where('email', 'trabajador04@demo.local')->firstOrFail();
        $closingDrawer = $closingWorker->assignedCashDrawers()->firstOrFail();
        $closedSession = app(CashSessionService::class)->open(
            $closingWorker,
            (int) $closingDrawer->id,
            (string) Str::uuid(),
            '1000',
        );
        $closedSession = app(CashClosureService::class)->close(
            $closedSession,
            $closingWorker,
            ['BOB' => '1000'],
            null,
            (string) Str::uuid(),
            null,
        );
        $this->assertSame('closed', $closedSession->status);

        $workerPdfResponse = $this->actingAs($worker)
            ->get(route('cash-sessions.pdf', $session))
            ->assertOk();
        $workerPdf = $workerPdfResponse->getContent();
        $this->assertOfficeLandscapePdf($workerPdf);
        $this->assertLessThanOrEqual(2, $this->pdfPageCount($workerPdf));

        $reportData = app(CashReportService::class)->forSession($session, 'all');
        $workerHtml = view('cash-sessions.pdf', $reportData)->render();
        $this->assertStringContainsString('font-size: 7.6pt', $workerHtml);
        $this->assertStringContainsString('font-size: 6.4pt', $workerHtml);
        $this->assertStringContainsString('font-size: 20pt', $workerHtml);
        $this->assertStringContainsString($receipt->identifier->code, $workerHtml);
        $this->assertStringContainsString('12.000.000', $workerHtml);
        $this->assertSame(1, substr_count($workerHtml, 'class="watermark watermark-symbol"'));
        $this->assertSame(1, substr_count($workerHtml, 'class="watermark watermark-pot"'));

        $withoutWatermarkHtml = str_replace(
            '</style>',
            '.watermark { display: none !important; }\n</style>',
            $workerHtml,
        );
        $withoutWatermarkPdf = Pdf::loadHTML($withoutWatermarkHtml)
            ->setPaper([0, 0, 612.283464567, 935.433070866], 'landscape')
            ->output();
        $this->assertSame($this->pdfPageCount($workerPdf), $this->pdfPageCount($withoutWatermarkPdf));

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->actingAs($admin)
            ->get(route('cash-sessions.show', $session))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('cash-sessions.pdf', $session))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('cash-sessions.global-report'))
            ->assertOk();

        $globalPdf = $this->actingAs($admin)
            ->get(route('cash-sessions.global-report.pdf'))
            ->assertOk()
            ->getContent();
        $this->assertOfficeLandscapePdf($globalPdf);
        $this->assertLessThanOrEqual(count(app(\App\Services\CashDailyReportService::class)->forToday()['daily_reports']) * 2, $this->pdfPageCount($globalPdf));

        $globalData = app(\App\Services\CashDailyReportService::class)->forToday();
        $globalHtml = view('cash-sessions.global-report-pdf', $globalData)->render();
        preg_match('/<style>(.*?)<\\/style>/s', $workerHtml, $workerStyleMatch);
        preg_match('/<style>(.*?)<\\/style>/s', $globalHtml, $globalStyleMatch);
        $this->assertCount(2, $workerStyleMatch);
        $this->assertCount(2, $globalStyleMatch);
        $globalStyles = preg_replace('/\\.page-break-before\\s*\\{\\s*page-break-before:\\s*always;\\s*\\}/', '', $globalStyleMatch[1]);
        $this->assertSame(preg_replace('/\\s+/', '', $workerStyleMatch[1]), preg_replace('/\\s+/', '', $globalStyles));
        $this->assertStringContainsString('font-size: 7.6pt', $globalHtml);
        $this->assertStringContainsString('font-size: 6.4pt', $globalHtml);
        $this->assertStringContainsString('font-size: 20pt', $globalHtml);
        $this->assertStringContainsString('Valor de compras del día', $globalHtml);
        $this->assertStringContainsString('class="masthead"', $globalHtml);
        $this->assertStringContainsString('class="meta-bar"', $globalHtml);
        $this->assertStringContainsString('class="kpis', $globalHtml);
        $this->assertStringContainsString('class="closure"', $globalHtml);
        $this->assertStringContainsString('class="signatures"', $globalHtml);
        $this->assertStringContainsString('class="watermark watermark-symbol"', $globalHtml);
        $this->assertStringContainsString('class="watermark watermark-pot"', $globalHtml);
        $this->assertSame(count($globalData['daily_reports']), substr_count($globalHtml, 'class="report-content'));
        $this->assertSame(1, substr_count($globalHtml, 'class="watermark watermark-symbol"'));
        $this->assertSame(1, substr_count($globalHtml, 'class="watermark watermark-pot"'));
        $this->assertStringContainsString($receipt->identifier->code, $globalHtml);
        $this->assertStringContainsString('12.000.000', $globalHtml);
        $this->assertStringContainsString($pendingReceipt->identifier->code, $globalHtml);
        $this->assertStringContainsString($additionalWorkers[0]->name, $globalHtml);
        $this->assertStringContainsString($additionalWorkers[1]->name, $globalHtml);
        $this->assertSame($globalData['open_session_count'], substr_count($globalHtml, 'JORNADA ABIERTA'));
        $this->assertSame($globalData['closed_session_count'], substr_count($globalHtml, 'JORNADA CERRADA'));

        $thermalHtml = $this->actingAs($worker)
            ->get(route('cash-receipts.print', [$session, $receipt]))
            ->assertOk()
            ->getContent();
        $this->assertSame(2, substr_count($thermalHtml, 'class="slip'));
        $this->assertSame(2, substr_count($thermalHtml, '<th>NRO</th>'));
        $this->assertSame(2, substr_count($thermalHtml, '<th>LEY %</th>'));
        $this->assertStringNotContainsString('<th>MAT.</th>', $thermalHtml);
        $this->assertStringNotContainsString('<th>BARRA</th>', $thermalHtml);
        $this->assertStringContainsString('color: #000 !important', $thermalHtml);
        $this->assertStringContainsString('font-size: 10.5px !important', $thermalHtml);
        $this->assertStringContainsString('Consolas, "Cascadia Mono"', $thermalHtml);
        $this->assertStringContainsString('size: 80mm auto', $thermalHtml);

        $this->savePreviewArtifacts($workerPdf, $withoutWatermarkPdf, $globalPdf, $thermalHtml);
    }

    private function assertOfficeLandscapePdf(string $pdf): void
    {
        $this->assertStringStartsWith('%PDF-', $pdf);
        preg_match('/\/MediaBox\s*\[\s*([0-9.]+)\s+([0-9.]+)\s+([0-9.]+)\s+([0-9.]+)\s*\]/', $pdf, $matches);
        $this->assertCount(5, $matches, 'PDF must declare an explicit custom MediaBox.');
        $this->assertEqualsWithDelta(935.433, (float) $matches[3], 0.1, 'PDF width must be 330 mm.');
        $this->assertEqualsWithDelta(612.283, (float) $matches[4], 0.1, 'PDF height must be 216 mm.');
    }

    private function pdfPageCount(string $pdf): int
    {
        preg_match_all('/\/Type\s*\/Page\b/', $pdf, $matches);

        return count($matches[0]);
    }

    private function savePreviewArtifacts(string $workerPdf, string $noWatermarkPdf, string $globalPdf, string $thermalHtml): void
    {
        $directory = getenv('PRINT_PREVIEW_OUTPUT_DIR');
        if (! is_string($directory) || trim($directory) === '') {
            return;
        }

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($directory.'/trabajador-reporte-oficio.pdf', $workerPdf);
        file_put_contents($directory.'/trabajador-reporte-sin-marca.pdf', $noWatermarkPdf);
        file_put_contents($directory.'/admin-reporte-oficio.pdf', $globalPdf);
        file_put_contents($directory.'/recibo-termico-80mm.html', $thermalHtml);
    }

    /** @param array<int, array<string, string>> $items */
    private function createReceipt(
        \App\Models\CashSession $session,
        User $worker,
        array $items,
        string $paymentOption = 'full',
        ?string $initialPaymentAmount = null,
        string $customerName = 'Cliente de prueba',
    ): CashReceipt {
        return app(CashReceiptService::class)->create($session, $worker, [
            'operation_type' => 'purchase',
            'currency_code' => 'BOB',
            'items' => $items,
            'customer_name' => $customerName,
            'material_origin' => 'Localidad de prueba, La Paz',
            'payment_option' => $paymentOption,
            'initial_payment_amount' => $initialPaymentAmount,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }
}
