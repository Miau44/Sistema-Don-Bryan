<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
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

    public function store(Request $request, CashSession $cashSession, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $data = $request->validate([
            'direction' => ['required', 'in:send,receive'],
            'counterparty_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'reference' => ['required', 'string', 'min:3', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $declaration = $transfers->declare($cashSession, $request->user(), $data['direction'], (int) $data['counterparty_branch_id'], $data['amount'], $data['reference'], $data['idempotency_key']);

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', $declaration->status === 'matched' ? 'Declaración registrada y conciliada; pendiente de autorización de gerencia.' : 'Declaración pendiente de conciliación; no alteró la caja.');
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
