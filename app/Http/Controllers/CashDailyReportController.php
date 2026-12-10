<?php

namespace App\Http\Controllers;

use App\Services\CashDailyReportService;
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
}
