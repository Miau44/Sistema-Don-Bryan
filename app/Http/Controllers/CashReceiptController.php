<?php

namespace App\Http\Controllers;

use App\Models\CashReceipt;
use App\Models\CashReceiptPayment;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\CashReceiptItem;
use App\Services\CashReceiptService;
use App\Services\CashReceiptPaymentService;
use App\Services\CashBalanceService;
use App\Services\MoneyAmount;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashReceiptController extends Controller
{
    public function create(CashSession $cashSession, CashBalanceService $balances): View
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);
        $cashAvailableCents = $balances->theoreticalCents($cashSession, 'BOB');
        $selectedClient = old('client_id') ? Client::query()->where('is_active', true)->find(old('client_id')) : null;

        return view('cash-receipts.create', [
            'session' => $cashSession->load(['cashDrawer.branch', 'user']),
            'idempotencyKey' => (string) Str::uuid(),
            'anonymousReceipt' => false,
            'cashAvailable' => MoneyAmount::fromCents($cashAvailableCents),
            'cashAvailableCents' => (string) $cashAvailableCents,
            'items' => old('items', []),
            'selectedClient' => $selectedClient,
            'selectedClientPayload' => $selectedClient ? array_filter([
                    'id' => $selectedClient->id,
                    'full_name' => $selectedClient->fullName(),
                    ...(auth()->user()->can('clientes.ver') ? [
                        'ci' => $selectedClient->ci,
                        'phone' => $selectedClient->phone,
                        'municipality' => $selectedClient->municipality,
                        'department' => $selectedClient->department,
                        'activity' => Client::ACTIVITIES[$selectedClient->activity] ?? $selectedClient->activity,
                        'origin' => $selectedClient->municipality.', '.$selectedClient->department,
                        'merma_reference' => $selectedClient->merma_reference,
                        'material_reference' => $selectedClient->material_reference,
                    ] : []),
                ], fn ($value): bool => $value !== null) : null,
            'departments' => ['Beni', 'Chuquisaca', 'Cochabamba', 'La Paz', 'Oruro', 'Pando', 'Potosí', 'Santa Cruz', 'Tarija'],
        ]);
    }

    public function edit(CashSession $cashSession, CashReceipt $cashReceipt, CashBalanceService $balances): View
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open' && (int) $cashReceipt->cash_session_id === (int) $cashSession->id, 404);
        $cashAvailableCents = $balances->theoreticalCents($cashSession, 'BOB');
        $cashReceipt->load(['identifier', 'client', 'items', 'payments', 'edits']);
        $hasInitialPayment = $cashReceipt->payments->contains(static fn (CashReceiptPayment $payment): bool => $payment->payment_type === 'initial');
        $anonymousReceipt = $cashReceipt->client_id === null;
        $latestEditData = $cashReceipt->edits->first()?->after_data ?? [];
        $manualAdjustmentCents = MoneyAmount::toCents((string) ($latestEditData['manual_adjustment_total'] ?? '0.00'));
        $selectedClient = old('client_id')
            ? Client::withTrashed()->find(old('client_id'))
            : $cashReceipt->client()->withTrashed()->first();
        $items = $cashReceipt->items->map(fn (CashReceiptItem $item): array => [
            'material' => $item->material,
            'weight_grams' => $item->weight_grams,
            'gold_purity' => $item->gold_purity,
            'price_per_gram' => rtrim(rtrim((string) $item->price_per_gram, '0'), '.'),
            'subtotal' => $item->subtotal,
        ])->all();
        $distributionPayments = $cashReceipt->payments->map(fn (CashReceiptPayment $payment): array => [
            'id' => (int) $payment->id,
            'type' => $payment->payment_type,
            'rectifiable' => $payment->payment_type === 'initial'
                || (! $hasInitialPayment
                    && $payment->payment_type === 'installment'
                    && (int) $payment->cash_session_id === (int) $cashReceipt->cash_session_id),
            'label' => match ($payment->payment_type) {
                'initial' => 'Pago inicial',
                'edit_adjustment' => 'Registro histórico de caja',
                'installment' => ! $hasInitialPayment && (int) $payment->cash_session_id === (int) $cashReceipt->cash_session_id
                    ? 'Abono de caja rectificable'
                    : 'Abono protegido',
                'management' => 'Pago directo de Gerencia protegido',
                default => 'Otro pago protegido',
            },
            'amount_cents' => (string) MoneyAmount::toCents((string) $payment->amount),
        ])->values()->all();

        return view('cash-receipts.create', [
            'session' => $cashSession->load(['cashDrawer.branch', 'user']),
            'receipt' => $cashReceipt,
            'editing' => true,
            'anonymousReceipt' => $anonymousReceipt,
            'idempotencyKey' => (string) Str::uuid(),
            'cashAvailable' => MoneyAmount::fromCents($cashAvailableCents),
            'cashAvailableCents' => (string) $cashAvailableCents,
            'manualAdjustmentCents' => $manualAdjustmentCents,
            'originalSubtotalCents' => (string) MoneyAmount::toCents((string) ($cashReceipt->subtotal ?? $cashReceipt->cancelled_total)),
            'paidAmountCents' => (string) MoneyAmount::toCents($cashReceipt->paid_amount),
            'distributionPayments' => $distributionPayments,
            'items' => old('items', $items),
            'selectedClient' => $selectedClient,
            'selectedClientPayload' => $selectedClient ? array_filter([
                    'id' => $selectedClient->id,
                    'full_name' => $selectedClient->fullName(),
                    ...(auth()->user()->can('clientes.ver') ? [
                        'ci' => $selectedClient->ci,
                        'phone' => $selectedClient->phone,
                        'municipality' => $selectedClient->municipality,
                        'department' => $selectedClient->department,
                        'activity' => Client::ACTIVITIES[$selectedClient->activity] ?? $selectedClient->activity,
                        'origin' => $selectedClient->municipality.', '.$selectedClient->department,
                        'merma_reference' => $selectedClient->merma_reference,
                        'material_reference' => $selectedClient->material_reference,
                    ] : []),
                ], fn ($value): bool => $value !== null) : null,
            'departments' => ['Beni', 'Chuquisaca', 'Cochabamba', 'La Paz', 'Oruro', 'Pando', 'Potosí', 'Santa Cruz', 'Tarija'],
        ]);
    }

    public function update(Request $request, CashSession $cashSession, CashReceipt $cashReceipt, CashReceiptService $receipts): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open' && (int) $cashReceipt->cash_session_id === (int) $cashSession->id, 404);
        $data = $request->validate([
            'customer_mode' => ['required', Rule::in(['registered', 'occasional'])],
            'client_id' => ['exclude_unless:customer_mode,registered', 'required', 'integer', Rule::exists('clients', 'id')],
            'material_origin' => ['required', 'string', 'max:160'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.material' => ['nullable', Rule::in(array_keys(CashReceiptItem::MATERIALS))],
            'items.*.weight_grams' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,6})?$/'],
            'items.*.price_per_gram' => ['required', 'string', 'regex:/^\d{1,12}$/'],
            'items.*.gold_purity' => ['required', 'string', 'regex:/^(?:100(?:\.0{1,6})?|(?:\d|[1-9]\d)(?:\.\d{1,6})?)$/'],
            'financial_confirmation' => ['nullable', Rule::in(['1'])],
            'distribution_confirmation' => ['nullable', Rule::in(['1'])],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $data['amount_added'] = '0';
        if ($data['customer_mode'] === 'occasional') {
            $data['client_id'] = null;
        }
        $edit = $receipts->edit($cashReceipt, $cashSession, $request->user(), $data);

        return redirect()->route('cash-receipts.show', [$cashSession, $cashReceipt])
            ->with('status', 'Recibo actualizado. El cambio quedó registrado en el historial.'.($edit->cash_movement_id ? ' El pago adicional quedó registrado como egreso.' : ''));
    }

    public function store(Request $request, CashSession $cashSession, CashReceiptService $receipts): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);

        $data = $request->validate([
            'customer_mode' => ['required', Rule::in(['registered', 'occasional'])],
            'client_id' => ['exclude_unless:customer_mode,registered', 'required', 'integer', Rule::exists('clients', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'customer_name' => ['exclude_unless:customer_mode,occasional', 'required', 'string', 'max:160'],
            'material_origin' => ['required', 'string', 'max:160'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.material' => ['required_with:items', Rule::in(array_keys(CashReceiptItem::MATERIALS))],
            'items.*.weight_grams' => ['required_with:items', 'string', 'regex:/^\d{1,12}(?:\.\d{1,6})?$/'],
            'items.*.price_per_gram' => ['required_with:items', 'string', 'regex:/^\d{1,12}$/'],
            'items.*.gold_purity' => ['required_with:items', 'string', 'regex:/^(?:100(?:\.0{1,6})?|(?:\d|[1-9]\d)(?:\.\d{1,6})?)$/'],
            'weight_total' => ['required_without:items', 'string', 'regex:/^\d{1,12}(?:\.\d{1,6})?$/'],
            'price_per_gram' => ['required_without:items', 'string', 'regex:/^\d{1,12}$/'],
            'gold_purity' => ['required_without:items', 'string', 'regex:/^(?:100(?:\.0{1,6})?|(?:\d|[1-9]\d)(?:\.\d{1,6})?)$/'],
            'payment_option' => ['required', Rule::in(['full', 'partial', 'none'])],
            'initial_payment_amount' => ['exclude_unless:payment_option,partial', 'required', 'string', 'regex:/^\d{1,16}$/'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        if ($data['customer_mode'] === 'registered') {
            $client = Client::query()->where('is_active', true)->findOrFail($data['client_id']);
            $data['customer_name'] = $client->fullName();
        } else {
            $data['client_id'] = null;
            $data['customer_name'] = trim($data['customer_name']);
        }
        $data['material_origin'] = trim($data['material_origin']);
        $data['operation_type'] = 'purchase';
        $data['currency_code'] = 'BOB';
        $receipt = $receipts->create($cashSession, $request->user(), $data);

        return redirect()->route('cash-receipts.show', [$cashSession, $receipt])->with('status', 'Recibo confirmado; solo se registró como pagado el efectivo realmente entregado.');
    }

    public function show(CashSession $cashSession, CashReceipt $cashReceipt): View
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        $cashReceipt->load(['identifier', 'recordedBy', 'currency', 'cashMovement', 'items', 'payments.cashSession', 'payments.recordedBy', 'payments.cashMovement', 'edits']);
        $paymentSession = CashSession::query()
            ->whereHas('cashDrawer', fn ($query) => $query->where('branch_id', $cashSession->cashDrawer->branch_id))
            ->where('user_id', auth()->id())
            ->where('status', 'open')
            ->whereHas('cashDrawer.assignments', fn ($query) => $query->where('user_id', auth()->id())->where('starts_at', '<=', now())->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now())))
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
        $this->authorizePendingReceiptDay($cashSession, $cashReceipt);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,16}$/'],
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
            'amount' => ['required', 'string', 'regex:/^\d{1,16}$/'],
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
        $cashReceipt->load(['identifier', 'recordedBy', 'currency', 'cashMovement', 'items', 'payments', 'edits', 'cashSession.cashDrawer.branch']);

        return Pdf::loadView('cash-receipts.pdf', ['receipt' => $cashReceipt])
            ->setPaper('a5', 'portrait')
            ->download('recibo-'.$cashReceipt->uuid.'.pdf');
    }

    public function print(CashSession $cashSession, CashReceipt $cashReceipt): View
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        abort_unless($cashReceipt->operation_type === 'purchase' && $cashReceipt->currency_code === 'BOB', 404);
        $cashReceipt->load(['identifier', 'recordedBy', 'items', 'payments', 'edits', 'cashSession.cashDrawer.branch']);

        return view('cash-receipts.thermal', ['receipt' => $cashReceipt]);
    }

    public function printCertificate(CashSession $cashSession, CashReceipt $cashReceipt)
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        $certificate = base64_decode((string) config('printing.qz_certificate_base64'), true);
        abort_unless($certificate && str_contains($certificate, 'BEGIN CERTIFICATE'), 503, 'La firma de impresión directa no está configurada.');

        return response($certificate, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    public function printSignature(Request $request, CashSession $cashSession, CashReceipt $cashReceipt)
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        $data = $request->validate([
            'request' => ['required', 'string', 'size:64', 'regex:/\A[a-fA-F0-9]{64}\z/'],
            'payload' => ['required', 'string', 'max:250000'],
        ]);
        abort_unless(hash_equals(hash('sha256', $data['payload']), strtolower($data['request'])), 422);
        $message = json_decode($data['payload'], true);
        abort_unless(is_array($message) && in_array($message['call'] ?? null, ['printers.find', 'print'], true), 422);
        if ($message['call'] === 'print') {
            $params = $message['params'] ?? null;
            abort_unless(is_array($params) && is_string($params['printer'] ?? null) && is_array($params['data'] ?? null), 422);
            $items = $params['data'];
            $isReceipt = count($items) === 2 && collect($items)->every(fn ($item) => is_array($item)
                && ($item['type'] ?? null) === 'pixel'
                && ($item['format'] ?? null) === 'html'
                && ($item['flavor'] ?? null) === 'plain'
                && is_string($item['data'] ?? null));
            $isCut = count($items) === 1 && is_array($items[0])
                && ($items[0]['type'] ?? null) === 'raw'
                && ($items[0]['format'] ?? null) === 'command'
                && ($items[0]['flavor'] ?? null) === 'hex'
                && ($items[0]['data'] ?? null) === '1D5600';
            abort_unless($isReceipt || $isCut, 422);
        }
        $privateKeyPem = base64_decode((string) config('printing.qz_private_key_base64'), true);
        $privateKey = $privateKeyPem ? openssl_pkey_get_private($privateKeyPem) : false;
        abort_unless($privateKey, 503, 'La firma de impresión directa no está configurada.');
        abort_unless(openssl_sign($data['request'], $signature, $privateKey, OPENSSL_ALGO_SHA512), 503);

        return response(base64_encode($signature), 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    public function printPayment(CashSession $cashSession, CashReceipt $cashReceipt, CashReceiptPayment $cashReceiptPayment): View
    {
        $this->authorizeReceipt($cashSession, $cashReceipt);
        abort_unless((int) $cashReceiptPayment->cash_receipt_id === (int) $cashReceipt->id, 404);
        $cashReceipt->load('identifier');
        $cashReceiptPayment->load('recordedBy');

        $paidCents = 0;
        foreach ($cashReceipt->payments()->where('id', '<=', $cashReceiptPayment->id)->get(['amount']) as $payment) {
            $paidCents += MoneyAmount::toCents($payment->amount);
        }
        $subtotalCents = MoneyAmount::toCents($cashReceipt->subtotal ?? $cashReceipt->cancelled_total);

        return view('cash-receipts.payment-thermal', [
            'receipt' => $cashReceipt,
            'payment' => $cashReceiptPayment,
            'voucherCode' => $cashReceiptPayment->voucher_code,
            'paidAtPayment' => MoneyAmount::fromCents($paidCents),
            'remainingAtPayment' => MoneyAmount::fromCents(max(0, $subtotalCents - $paidCents)),
        ]);
    }

    private function authorizeReceipt(CashSession $cashSession, CashReceipt $cashReceipt): void
    {
        abort_unless((int) $cashReceipt->cash_session_id === (int) $cashSession->id, 404);
        $this->authorizePendingReceiptVisibility($cashSession, $cashReceipt);
        if (Gate::allows('view', $cashSession)) {
            return;
        }

        $user = auth()->user();
        abort_unless($user->hasPermission('cajas.ver_asignada')
            && $user->assignedCashDrawers()->where('branch_id', $cashSession->cashDrawer->branch_id)->exists(), 403);
    }

    private function authorizePendingReceiptVisibility(CashSession $cashSession, CashReceipt $cashReceipt): void
    {
        $user = auth()->user();
        if ($user->hasPermission('cajas.ver_todas') || ! $this->isPendingPurchase($cashReceipt)) {
            return;
        }

        $paymentSession = CashSession::query()
            ->whereHas('cashDrawer', fn ($query) => $query->where('branch_id', $cashSession->cashDrawer->branch_id))
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->first();

        if ($paymentSession) {
            $receiptSession = $cashReceipt->cashSession()->firstOrFail();
            abort_unless($receiptSession->work_date->isSameDay($paymentSession->work_date), 403);

            return;
        }

        abort_unless($cashSession->status === 'open', 403);
    }

    private function authorizePendingReceiptDay(CashSession $paymentSession, CashReceipt $cashReceipt): void
    {
        $user = auth()->user();
        if ($user->hasPermission('cajas.ver_todas') || ! $this->isPendingPurchase($cashReceipt)) {
            return;
        }

        $receiptSession = $cashReceipt->cashSession()->firstOrFail();
        abort_unless($receiptSession->work_date->isSameDay($paymentSession->work_date), 403);
    }

    private function isPendingPurchase(CashReceipt $cashReceipt): bool
    {
        return $cashReceipt->operation_type === 'purchase'
            && $cashReceipt->currency_code === 'BOB'
            && MoneyAmount::toCents($cashReceipt->remaining_amount) > 0;
    }
}
