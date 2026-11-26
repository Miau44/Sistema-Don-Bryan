<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashTransferRequest;
use App\Services\CashTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CashTransferController extends Controller
{
    public function index(CashTransferService $transfers): View
    {
        Gate::authorize('traslados.administrar');
        $requests = CashTransferRequest::query()->with(['cashSession.cashDrawer.branch', 'counterpartyBranch', 'creator', 'reviewer', 'pairedRequest.cashSession.cashDrawer.branch'])->orderByRaw("CASE WHEN status = 'matched' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")->orderBy('created_at')->paginate(40);
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();
        $manualTransferWarnings = $transfers->unmatchedManualMovements();

        return view('cash-transfers.index', compact('requests', 'branches', 'manualTransferWarnings'));
    }

    public function identify(CashTransferRequest $cashTransferRequest, Request $request, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('traslados.administrar');
        $data = $request->validate(['counterparty_branch_id' => ['required', 'integer', 'exists:branches,id']]);
        $branch = Branch::query()->findOrFail($data['counterparty_branch_id']);
        $transfers->identifyCounterpartyBranch($cashTransferRequest, $branch, $request->user());

        return back()->with('status', 'Sucursal identificada. La declaración continúa pendiente de conciliación y autorización.');
    }

    public function approve(CashTransferRequest $cashTransferRequest, Request $request, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('traslados.administrar');
        $result = $transfers->approve($cashTransferRequest, $request->user());

        if ($result->status === 'manual_recorded') {
            return back()->with('status', 'Ya existe un movimiento manual coincidente. No se creó ningún movimiento adicional.');
        }

        return back()->with('status', 'Traslado conciliado y confirmado en ambas cajas.');
    }

    public function reject(CashTransferRequest $cashTransferRequest, Request $request, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('traslados.administrar');
        $transfers->reject($cashTransferRequest, $request->user());

        return back()->with('status', 'Declaración de traslado rechazada sin efecto financiero.');
    }
}
