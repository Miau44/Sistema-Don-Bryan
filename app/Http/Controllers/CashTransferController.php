<?php

namespace App\Http\Controllers;

use App\Models\CashTransferRequest;
use App\Services\CashTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CashTransferController extends Controller
{
    public function index(): View
    {
        Gate::authorize('traslados.administrar');
        $requests = CashTransferRequest::query()->with(['cashSession.cashDrawer.branch', 'counterpartyBranch', 'creator', 'reviewer', 'pairedRequest.cashSession.cashDrawer.branch'])->orderByRaw("CASE WHEN status = 'matched' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")->orderBy('created_at')->paginate(40);

        return view('cash-transfers.index', compact('requests'));
    }

    public function approve(CashTransferRequest $cashTransferRequest, Request $request, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('traslados.administrar');
        $transfers->approve($cashTransferRequest, $request->user());

        return back()->with('status', 'Traslado conciliado y confirmado en ambas cajas.');
    }

    public function reject(CashTransferRequest $cashTransferRequest, Request $request, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('traslados.administrar');
        $transfers->reject($cashTransferRequest, $request->user());

        return back()->with('status', 'Declaración de traslado rechazada sin efecto financiero.');
    }
}
