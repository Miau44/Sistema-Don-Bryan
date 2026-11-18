<?php

namespace App\Http\Controllers;

use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Services\CashReceiptService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashReceiptController extends Controller
{
    public function create(CashSession $cashSession): View
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);

        return view('cash-receipts.create', [
            'session' => $cashSession->load(['cashDrawer.branch', 'user']),
            'currencies' => $cashSession->balances()->with('currency')->orderBy('currency_code')->get(),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, CashSession $cashSession, CashReceiptService $receipts): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);

        $currencyCodes = $cashSession->balances()->pluck('currency_code')->all();
        $data = $request->validate([
            'operation_type' => ['required', Rule::in(['purchase', 'sale'])],
            'currency_code' => ['required', Rule::in($currencyCodes)],
            'weight_total' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,6})?$/'],
            'price_per_gram' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,6})?$/'],
            'cancelled_total' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'gold_purity' => ['required', 'string', 'regex:/^(?:100(?:\.0{1,6})?|(?:\d|[1-9]\d)(?:\.\d{1,6})?)$/'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $receipt = $receipts->create($cashSession, $request->user(), $data);

        return redirect()->route('cash-receipts.show', [$cashSession, $receipt])->with('status', 'Recibo interno confirmado y registrado en caja.');
    }

    public function show(CashSession $cashSession, CashReceipt $cashReceipt): View
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);

        return view('cash-receipts.show', [
            'session' => $cashSession,
            'receipt' => $cashReceipt->load(['identifier', 'recordedBy', 'currency', 'cashMovement']),
        ]);
    }

    public function pdf(CashSession $cashSession, CashReceipt $cashReceipt)
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        $cashReceipt->load(['identifier', 'recordedBy', 'currency', 'cashMovement', 'cashSession.cashDrawer.branch']);

        return Pdf::loadView('cash-receipts.pdf', ['receipt' => $cashReceipt])
            ->setPaper('a5', 'portrait')
            ->download('recibo-'.$cashReceipt->uuid.'.pdf');
    }

    private function authorizeReceipt(CashSession $cashSession, CashReceipt $cashReceipt): void
    {
        abort_unless((int) $cashReceipt->cash_session_id === (int) $cashSession->id, 404);
        Gate::authorize('view', $cashSession);
    }
}
