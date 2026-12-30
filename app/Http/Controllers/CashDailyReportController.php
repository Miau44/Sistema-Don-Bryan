<?php

namespace App\Http\Controllers;

use App\Services\CashDailyReportService;
use App\Services\CashReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashDailyReportController extends Controller
{
    public function __invoke(Request $request, CashDailyReportService $reports): View
    {
        $data = $reports->forToday();

        return view(
            $request->boolean('fragment') ? 'cash-sessions.global-report-content' : 'cash-sessions.global-report',
            $data,
        );
    }

    public function pdf(CashDailyReportService $reports, CashReportService $cashReports)
    {
        $data = $reports->forToday();
        foreach ($data['daily_reports'] as &$daily) {
            $daily['report']['receipt_edits'] = $cashReports->receiptEditsForSession($daily['session']);
        }
        unset($daily);
        $filename = 'reporte-diario-gerencial-'.$data['work_date']->format('Y-m-d').'.pdf';

        $pdf = Pdf::loadView('cash-sessions.global-report-pdf', $data)
            // Oficio: 216 × 330 mm en orientación apaisada, expresado en puntos.
            ->setPaper([0, 0, 612.283464567, 935.433070866], 'landscape');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $footerText = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $footerWidth = $dompdf->getFontMetrics()->getTextWidth('Página 88 de 88', $font, 12);
        $rightMargin = 8 * 72 / 25.4;
        $canvas->page_text(
            $canvas->get_width() - $rightMargin - $footerWidth,
            $canvas->get_height() - 8 * 72 / 25.4,
            $footerText,
            $font,
            12,
            [0.20, 0.28, 0.38],
        );

        return $pdf->stream($filename);
    }

    public function managerSheetPdf(CashDailyReportService $reports)
    {
        $data = $reports->forToday();
        $data['manager_sheet_pdf'] = true;
        $filename = 'planilla-gerencial-'.$data['work_date']->format('Y-m-d').'.pdf';

        $pdf = Pdf::loadView('cash-sessions.global-manager-sheet-pdf', $data)
            ->setPaper([0, 0, 612.283464567, 935.433070866], 'landscape');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $footerText = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $footerWidth = $dompdf->getFontMetrics()->getTextWidth('Página 88 de 88', $font, 12);
        $rightMargin = 8 * 72 / 25.4;
        $canvas->page_text(
            $canvas->get_width() - $rightMargin - $footerWidth,
            $canvas->get_height() - 8 * 72 / 25.4,
            $footerText,
            $font,
            12,
            [0.20, 0.28, 0.38],
        );

        return $pdf->stream($filename);
    }
}
