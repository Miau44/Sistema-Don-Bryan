@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        @can('view', $session)
            <a class="button-secondary mb-3 gap-2" href="{{ route('cash-sessions.show', $session) }}"><span aria-hidden="true">←</span><span>Reporte diario</span></a>
        @else
            <a class="button-secondary mb-3 gap-2" href="{{ route('cash-sessions.index') }}"><span aria-hidden="true">←</span><span>Volver a jornadas</span></a>
        @endcan
        <h1 class="page-title mt-2">Recibo {{ $receipt->identifier->code }}</h1>
    </div>
    <div class="flex flex-wrap gap-2">@can('operate', $session)@if($session->status === 'open')<a class="button-secondary" href="{{ route('cash-receipts.edit', [$session, $receipt]) }}">Editar recibo</a>@endif @endcan @if($receipt->operation_type === 'purchase' && $receipt->currency_code === 'BOB')<a class="button-primary" href="{{ route('cash-receipts.print', [$session, $receipt]) }}">Imprimir 2 copias · térmica 80 mm</a>@endif<a class="button-secondary" href="{{ route('cash-receipts.pdf', [$session, $receipt]) }}">Descargar PDF</a></div>
</div>
<article class="report-screen receipt-detail-screen">
    @php($latestEditData = $receipt->edits->first()?->after_data ?? [])
    @php($manualAdjustmentTotal = $latestEditData['manual_adjustment_total'] ?? '0.00')
    <p class="eyebrow">Compra de oro · comprobante interno, no es factura fiscal</p>
    <h2 class="mt-2 text-2xl font-semibold">Compra registrada en Bs</h2>
    <dl class="mt-6 grid gap-4 sm:grid-cols-2">
        <div><dt class="stat-label">Código</dt><dd class="font-semibold">{{ $receipt->identifier->code }}</dd></div>
        <div><dt class="stat-label">Fecha y hora</dt><dd>{{ $receipt->created_at->format('d/m/Y H:i') }}</dd></div>
        <div><dt class="stat-label">Cliente</dt><dd>{{ $receipt->customer_name }} @if($receipt->client_id && auth()->user()->can('clientes.ver'))<a class="ml-2 text-sm text-orange-700 underline" href="{{ route('clients.show', $receipt->client_id) }}">Ver perfil</a>@endif</dd></div>
        <div><dt class="stat-label">Procedencia</dt><dd>{{ $receipt->origin }}</dd></div>
        <div><dt class="stat-label">Sucursal / caja</dt><dd>{{ $session->branch_name_snapshot }} · {{ $session->cash_drawer_name_snapshot }}</dd></div>
        <div><dt class="stat-label">Responsable</dt><dd>{{ $receipt->recordedBy->name }}</dd></div>
        <div><dt class="stat-label">Peso total</dt><dd>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }} g</dd></div>
        <div><dt class="stat-label">Ley promedio ponderada</dt><dd>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }} %</dd></div>
        <div><dt class="stat-label">Precio promedio por gramo</dt><dd>{{ $receipt->currency_code }} {{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 0) }}</dd></div>
        <div><dt class="stat-label">Monto total del recibo</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</dd></div>
        <div><dt class="stat-label">Ajustes adicionales acumulados</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($manualAdjustmentTotal) }}</dd></div>
        <div><dt class="stat-label">Dinero entregado al comprar</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($receipt->payments->firstWhere('payment_type', 'initial')?->amount ?? '0.00') }}</dd></div>
        <div><dt class="stat-label">Estado de compra</dt><dd class="font-semibold">{{ $receipt->status === 'confirmed' ? 'Confirmada' : ucfirst($receipt->status) }}</dd></div>
        <div><dt class="stat-label">Dinero pagado</dt><dd class="text-xl font-semibold">Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</dd></div>
        <div><dt class="stat-label">Falta pagar</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</dd></div>
        <div><dt class="stat-label">Estado del pago</dt><dd class="font-semibold">{{ $receipt->payment_status }}</dd></div>
        <div><dt class="stat-label">Movimiento de caja</dt><dd>{{ $receipt->cashMovement?->id ? 'MOV-'.str_pad((string) $receipt->cashMovement->id, 8, '0', STR_PAD_LEFT) : '—' }}</dd></div>
    </dl>

    <section class="mt-8">
        <h3 class="text-lg font-semibold">Detalle de barras de oro</h3>
        <div class="mt-3 overflow-x-auto">
            <table class="report-table receipt-detail-table">
                <thead><tr><th>Barra</th><th>Material</th><th>Peso (g)</th><th>Ley (%)</th><th>Precio/g (Bs)</th><th>Subtotal (Bs)</th></tr></thead>
                <tbody>
                    @foreach($receipt->items as $item)
                        <tr>
                            <td>{{ $item->position }}</td>
                            <td>{{ \App\Models\CashReceiptItem::MATERIALS[$item->material] ?? $item->material ?? 'No registrado' }}</td>
                            <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->weight_grams, 2, 6) }}</td>
                            <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->gold_purity) }}</td>
                            <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($item->price_per_gram, 0) }}</td>
                            <td>Bs {{ \App\Services\MoneyAmount::localized($item->subtotal) }}</td>
                        </tr>
                    @endforeach
                    <tr><th colspan="5">Ajustes adicionales acumulados</th><th>Bs {{ \App\Services\MoneyAmount::localized($manualAdjustmentTotal) }}</th></tr>
                    <tr><th colspan="5">TOTAL FINAL DEL RECIBO</th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</th></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-8">
        <h3 class="text-lg font-semibold">Historial de ediciones</h3>
        <p class="mt-1 text-sm text-stone-600">Cada cambio conserva el motivo, la fecha y hora, los montos y los datos anteriores del recibo.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="report-table receipt-detail-table">
                <thead><tr><th>Fecha</th><th>Hora</th><th>Responsable</th><th>Motivo</th><th>Total anterior (Bs)</th><th>Nuevo total (Bs)</th><th>Cambio total (Bs)</th><th>Monto agregado en esta edición (Bs)</th><th>Pago adicional / movimiento</th></tr></thead>
                <tbody>
                    @forelse($receipt->edits as $edit)
                        @php($deltaCents = \App\Services\MoneyAmount::signedCents($edit->amount_delta))
                        <tr>
                            <td>{{ $edit->edited_at->format('d/m/Y') }}</td>
                            <td>{{ $edit->edited_at->format('H:i:s') }}</td>
                            <td>{{ $edit->editedBy->name }}</td>
                            <td>{{ $edit->reason }}</td>
                            <td>Bs {{ \App\Services\MoneyAmount::localized($edit->previous_subtotal) }}</td>
                            <td>Bs {{ \App\Services\MoneyAmount::localized($edit->new_subtotal) }}</td>
                            <td>{{ $deltaCents > 0 ? '+' : '' }}Bs {{ \App\Services\MoneyAmount::localizedDecimal($edit->amount_delta, 2, 2) }}</td>
                            <td>Bs {{ \App\Services\MoneyAmount::localized($edit->after_data['amount_added'] ?? '0.00') }}</td>
                            <td>
                                @if(\App\Services\MoneyAmount::toCents($edit->additional_payment_amount) > 0)
                                    Bs {{ \App\Services\MoneyAmount::localized($edit->additional_payment_amount) }} · Egreso
                                    @if($edit->cashMovement)<a class="ml-1 text-orange-700 underline" href="{{ route('cash-sessions.movements.show', [$edit->cashSession, $edit->cashMovement]) }}">{{ 'MOV-'.str_pad((string) $edit->cashMovement->id, 8, '0', STR_PAD_LEFT) }}</a>@endif
                                @else
                                    Sin pago en caja
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="empty-cell">Este recibo todavía no tiene ediciones.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-8">
        <h3 class="text-lg font-semibold">Pagos registrados</h3>
        <div class="mt-3 overflow-x-auto">
            <table class="report-table receipt-detail-table">
                <thead><tr><th>Tipo</th><th>Fecha y hora</th><th>Importe (Bs)</th><th>Responsable</th><th>Jornada</th><th>Movimiento</th><th>Comprobante</th></tr></thead>
                <tbody>
                    @forelse($receipt->payments as $payment)
                        <tr>
                            <td>{{ match ($payment->payment_type) { 'initial' => 'Pago al registrar compra', 'edit_adjustment' => 'Pago adicional al editar', 'management' => 'Pago directo de Gerencia', default => 'Pago de caja' } }}</td>
                            <td>{{ $payment->paid_at->format('d/m/Y H:i') }}</td>
                            <td>Bs {{ \App\Services\MoneyAmount::localized($payment->amount) }}</td>
                            <td>{{ $payment->recordedBy->name }}</td>
                            <td>{{ $payment->cashSession?->work_date?->format('d/m/Y') ?? 'Fuera de caja de sucursal' }}{{ $payment->cashSession ? ' · '.$payment->cashSession->cash_drawer_code_snapshot : '' }}</td>
                            <td>{{ $payment->cashMovement?->id ? 'MOV-'.str_pad((string) $payment->cashMovement->id, 8, '0', STR_PAD_LEFT) : ($payment->external_reference ?? 'Sin movimiento de caja') }}</td>
                            <td><a class="text-orange-700 underline" href="{{ route('cash-receipts.payments.print', [$session, $receipt, $payment]) }}">{{ $payment->voucher_code }} · Imprimir</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-cell">No hay pagos vinculados para este recibo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($receipt->remaining_amount !== '0.00')
        @if($paymentSession)
            <form class="mt-8 rounded-xl border border-amber-200 bg-amber-50 p-5" method="post" action="{{ route('cash-receipts.installments.store', [$paymentSession, $receipt]) }}">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $paymentIdempotencyKey }}">
                <h3 class="text-lg font-semibold">Pagar saldo pendiente</h3>
                <p class="mt-1 text-sm">Se descontará de la caja de la jornada abierta {{ $paymentSession->work_date->format('d/m/Y') }}.</p>
                <label class="field-label mt-4">Importe del abono (Bs)
                    <input class="field-input" type="text" inputmode="numeric" data-format-number="0" name="amount" value="{{ old('amount', \App\Services\MoneyAmount::localized($receipt->remaining_amount)) }}" required>
                    <span class="field-help">Falta pagar: Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}.</span>
                </label>
                <button class="button-primary mt-4" type="submit">Registrar pago</button>
            </form>
        @else
            <p class="mt-8 rounded-xl bg-amber-50 p-4">Falta pagar: Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}. Abre una jornada autorizada de esta sucursal para registrar el siguiente pago.</p>
        @endif
    @endif

    @if($receipt->remaining_amount !== '0.00')
        @can('recibos.pago_directo')
            <form class="mt-6 rounded-xl border border-indigo-200 bg-indigo-50 p-5" method="post" action="{{ route('cash-receipts.management-payment.store', $receipt) }}">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <h3 class="text-lg font-semibold">Pago directo de Gerencia</h3>
                <p class="mt-1 text-sm">Úsalo solo si Gerencia ya entregó ese dinero directamente al cliente. Se actualizará lo que falta pagar, sin crear ingresos o egresos ficticios en la caja de la sucursal.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="field-label">Importe pagado directamente (Bs)
                        <input class="field-input" type="text" inputmode="numeric" data-format-number="0" name="amount" value="{{ old('amount', \App\Services\MoneyAmount::localized($receipt->remaining_amount)) }}" required>
                    </label>
                    <label class="field-label">Comprobante o referencia del pago
                        <input class="field-input" name="external_reference" maxlength="100" value="{{ old('external_reference') }}" required>
                    </label>
                </div>
                <button class="button-secondary mt-4" type="submit">Confirmar pago directo de Gerencia</button>
            </form>
        @endcan
    @endif
</article>
@endsection
