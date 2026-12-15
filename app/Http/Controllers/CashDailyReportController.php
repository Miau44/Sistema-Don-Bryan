<?php

namespace App\Http\Controllers;

use App\Services\CashDailyReportService;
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

    public function pdf(CashDailyReportService $reports)
    {
        $data = $reports->forToday();
        $filename = 'reporte-diario-gerencial-'.$data['work_date']->format('Y-m-d').'.pdf';

        return Pdf::loadView('cash-sessions.global-report-pdf', $data)
            // Oficio: 216 × 330 mm en orientación apaisada, expresado en puntos.
            ->setPaper([0, 0, 612.283464567, 935.433070866], 'landscape')
            ->stream($filename);
    }
}
