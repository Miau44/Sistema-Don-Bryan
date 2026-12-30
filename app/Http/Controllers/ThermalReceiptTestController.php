<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ThermalReceiptTestController extends Controller
{
    public function index(): View
    {
        abort_unless(auth()->user()->role === 'trabajador', 404);

        return view('cash-receipts.test-print');
    }
}
