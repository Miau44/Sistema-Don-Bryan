<?php

namespace App\Http\Controllers;

use App\Services\CashOverviewService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CashOverviewController extends Controller
{
    public function __invoke(CashOverviewService $overview): View
    {
        Gate::authorize('cajas.ver_todas');

        return view('cash-sessions.overview', $overview->forManagement());
    }
}
