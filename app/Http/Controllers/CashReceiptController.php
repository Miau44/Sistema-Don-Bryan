<?php

namespace App\Http\Controllers;

use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Services\CashReceiptService;
use App\Services\CashReceiptPaymentService;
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
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, CashSession $cashSession, CashReceiptService $receipts): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'min:2', 'max:160'],
            'origin' => ['required', 'string', 'min:2', 'max:160'],
            'weight_total' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,6})?$/'],
            'price_per_gram' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,6})?$/'],
            'gold_purity' => ['required', 'string', 'regex:/^(?:100(?:\.0{1,6})?|(?:\d|[1-9]\d)(?:\.\d{1,6})?)$/'],
            'payment_option' => ['required', Rule::in(['full', 'partial', 'none'])],
            'initial_payment_amount' => ['exclude_unless:payment_option,partial', 'required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $data['operation_type'] = 'purchase';
        $data['currency_code'] = 'BOB';
        $receipt = $receipts->create($cashSession, $request->user(), $data);

        return redirect()->route('cash-receipts.show', [$cashSession, $receipt])->with('status', 'Recibo confirmado; solo se registró como pagado el efectivo realmente entregado.');
    }

    public function show(CashSession $cashSession, CashReceipt $cashReceipt): View
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        $cashReceipt->load(['identifier', 'recordedBy', 'currency', 'cashMovement', 'payments.cashSession', 'payments.recordedBy', 'payments.cashMovement']);
        $paymentSession = CashSession::query()
            ->where('cash_drawer_id', $cashSession->cash_drawer_id)
            ->where('user_id', auth()->id())
            ->where('status', 'open')
            ->first();

        return view('cash-receipts.show', [
            'session' => $cashSession,
            'receipt' => $cashReceipt,
            'paymentSession' => $paymentSession,
            'paymentIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function storeInstallment(Request $request, CashSession $cashSession, CashReceipt $cashReceipt, CashReceiptPaymentService $payments): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $payments->recordInstallment($cashReceipt, $cashSession, $request->user(), $data['amount'], $data['idempotency_key']);
        $receiptSession = $cashReceipt->cashSession()->firstOrFail();

        return redirect()->route('cash-receipts.show', [$receiptSession, $cashReceipt])->with('status', 'Abono registrado en la jornada abierta; saldo y estado actualizados.');
    }

    public function storeManagementDirectPayment(Request $request, CashReceipt $cashReceipt, CashReceiptPaymentService $payments): RedirectResponse
    {
        Gate::authorize('recibos.pago_directo');
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'external_reference' => ['required', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $payments->recordManagementDirectPayment(
            $cashReceipt,
            $request->user(),
            $data['amount'],
            $data['external_reference'],
            $data['idempotency_key'],
        );
        $receiptSession = $cashReceipt->cashSession()->firstOrFail();

        return redirect()->route('cash-receipts.show', [$receiptSession, $cashReceipt])->with('status', 'Pago directo de Gerencia registrado con su referencia; no modificó la caja de la sucursal.');
    }

    public function pdf(CashSession $cashSession, CashReceipt $cashReceipt)
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        $cashReceipt->load(['identifier', 'recordedBy', 'currency', 'cashMovement', 'payments', 'cashSession.cashDrawer.branch']);

        return Pdf::loadView('cash-receipts.pdf', ['receipt' => $cashReceipt])
            ->setPaper('a5', 'portrait')
            ->download('recibo-'.$cashReceipt->uuid.'.pdf');
    }

    public function print(CashSession $cashSession, CashReceipt $cashReceipt): View
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        abort_unless($cashReceipt->operation_type === 'purchase' && $cashReceipt->currency_code === 'BOB', 404);
        $cashReceipt->load(['identifier', 'recordedBy', 'cashSession.cashDrawer.branch']);

        return view('cash-receipts.thermal', ['receipt' => $cashReceipt]);
    }

    private function authorizeReceipt(CashSession $cashSession, CashReceipt $cashReceipt): void
    {
        abort_unless((int) $cashReceipt->cash_session_id === (int) $cashSession->id, 404);
        Gate::authorize('view', $cashSession);
    }
}
