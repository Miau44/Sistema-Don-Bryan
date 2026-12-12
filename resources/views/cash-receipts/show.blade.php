@extends('layouts.app')
@section('content')
@vite('resources/css/receipt-detail.css')
<div class="receipt-detail-page">
    @can('view', $session)
        <a class="receipt-page-back" href="{{ route('cash-sessions.show', $session) }}"><span aria-hidden="true">←</span><span>Reporte diario</span></a>
    @else
        <a class="receipt-page-back" href="{{ route('cash-sessions.index') }}"><span aria-hidden="true">←</span><span>Volver a jornadas</span></a>
    @endcan

    <header class="receipt-page-heading">
        <h1 class="receipt-page-title"><x-cash-receipt-icon name="document"/>Recibo {{ $receipt->identifier->code }}</h1>
        <nav class="receipt-page-actions" aria-label="Acciones del recibo">
            @can('operate', $session)
                @if($session->status === 'open')
                    <a class="button-secondary" href="{{ route('cash-receipts.edit', [$session, $receipt]) }}"><x-cash-receipt-icon name="edit"/>Editar recibo</a>
                @endif
            @endcan
            @if($receipt->operation_type === 'purchase' && $receipt->currency_code === 'BOB')
                <a class="button-primary" href="{{ route('cash-receipts.print', [$session, $receipt]) }}"><x-cash-receipt-icon name="printer"/>Imprimir 2 copias · térmica 80 mm</a>
            @endif
            <a class="button-secondary" href="{{ route('cash-receipts.pdf', [$session, $receipt]) }}"><x-cash-receipt-icon name="download"/>Descargar PDF</a>
        </nav>
    </header>

    <article class="report-screen receipt-detail-screen">
        @php($latestEditData = $receipt->edits->first()?->after_data ?? [])
        @php($manualAdjustmentTotal = $latestEditData['manual_adjustment_total'] ?? '0.00')

        <header class="receipt-operation-hero">
            <div class="receipt-hero-main">
                <x-cash-receipt-icon name="bars"/>
                <div>
                    <p class="receipt-operation-label">Operación de inversión en oro · comprobante interno, no es factura fiscal</p>
                    <h2 class="receipt-operation-title">Inversión en oro registrada</h2>
                </div>
            </div>
            <x-cash-receipt-icon name="verified" class="receipt-hero-verified"/>
        </header>

        <dl class="receipt-info-grid">
            <div class="receipt-info-column">
                <x-receipt-detail-field label="Código" icon="code">{{ $receipt->identifier->code }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Cliente" icon="user">
                    {{ $receipt->customer_name }}
                    @if($receipt->client_id && auth()->user()->can('clientes.ver'))
                        <a class="receipt-value-link" href="{{ route('clients.show', $receipt->client_id) }}">Ver perfil</a>
                    @endif
                </x-receipt-detail-field>
                <x-receipt-detail-field label="Sucursal / caja" icon="branch">{{ $session->branch_name_snapshot }} · {{ $session->cash_drawer_name_snapshot }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Peso total" icon="weight">{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }} g</x-receipt-detail-field>
                <x-receipt-detail-field label="Precio promedio por gramo" icon="coins">{{ $receipt->currency_code }} {{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 0) }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Ajustes adicionales acumulados" icon="plus">Bs {{ \App\Services\MoneyAmount::localized($manualAdjustmentTotal) }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Estado de compra" icon="check">
                    <span class="receipt-state {{ $receipt->status === 'confirmed' ? '' : 'is-neutral' }}">
                        @if($receipt->status === 'confirmed')<x-cash-receipt-icon name="check"/>@endif
                        {{ $receipt->status === 'confirmed' ? 'Confirmada' : ucfirst($receipt->status) }}
                    </span>
                </x-receipt-detail-field>
                <x-receipt-detail-field label="Falta pagar" icon="wallet">
                    <span class="money-value">Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</span>
                    @if($receipt->remaining_amount !== '0.00')<span class="receipt-state is-pending">Pendiente</span>@endif
                </x-receipt-detail-field>
                <x-receipt-detail-field label="Movimiento de caja" icon="movement">
                    {{ $receipt->cashMovement?->id ? 'MOV-'.str_pad((string) $receipt->cashMovement->id, 8, '0', STR_PAD_LEFT) : '—' }}
                </x-receipt-detail-field>
            </div>

            <div class="receipt-info-column">
                <x-receipt-detail-field label="Fecha y hora" icon="calendar">{{ $receipt->created_at->format('d/m/Y H:i') }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Procedencia" icon="pin">{{ $receipt->origin }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Responsable" icon="user">{{ $receipt->recordedBy->name }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Ley promedio ponderada" icon="scale">{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }} %</x-receipt-detail-field>
                <x-receipt-detail-field label="Monto total del recibo" icon="coins">Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Dinero entregado al comprar" icon="hand-coins">Bs {{ \App\Services\MoneyAmount::localized($receipt->payments->firstWhere('payment_type', 'initial')?->amount ?? '0.00') }}</x-receipt-detail-field>
                <x-receipt-detail-field label="Dinero pagado" icon="coins" tone="is-paid"><span class="money-value">Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</span></x-receipt-detail-field>
                <x-receipt-detail-field label="Estado del pago" icon="card">
                    <span class="receipt-state {{ $receipt->payment_status === 'Pagado' ? '' : ($receipt->remaining_amount !== '0.00' ? 'is-pending' : 'is-neutral') }}">
                        @if($receipt->payment_status === 'Pagado')<x-cash-receipt-icon name="check"/>@endif
                        {{ $receipt->payment_status }}
                    </span>
                </x-receipt-detail-field>
            </div>
        </dl>

        <section class="receipt-table-card">
            <h3 class="receipt-table-heading"><x-cash-receipt-icon name="bars"/>Detalle de barras de oro</h3>
            <div class="receipt-table-scroll">
                <table class="report-table receipt-detail-table receipt-bars-table">
                    <thead><tr><th>Barra</th><th>Material</th><th>Peso (g)</th><th>Ley (%)</th><th>Precio/g (Bs)</th><th class="receipt-numeric">Subtotal (Bs)</th></tr></thead>
                    <tbody>
                        @foreach($receipt->items as $item)
                            <tr>
                                <td>{{ $item->position }}</td>
                                <td>{{ \App\Models\CashReceiptItem::MATERIALS[$item->material] ?? $item->material ?? 'No registrado' }}</td>
                                <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->weight_grams, 2, 6) }}</td>
                                <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->gold_purity) }}</td>
                                <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($item->price_per_gram, 0) }}</td>
                                <td class="receipt-numeric">Bs {{ \App\Services\MoneyAmount::localized($item->subtotal) }}</td>
                            </tr>
                        @endforeach
                        <tr class="receipt-adjustment-row"><th colspan="5">Ajustes adicionales acumulados</th><th class="receipt-numeric">Bs {{ \App\Services\MoneyAmount::localized($manualAdjustmentTotal) }}</th></tr>
                        <tr class="receipt-grand-total-row"><th colspan="5">TOTAL FINAL DEL RECIBO</th><th class="receipt-numeric">Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</th></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="receipt-table-card">
            <h3 class="receipt-table-heading"><x-cash-receipt-icon name="history"/>Historial de ediciones</h3>
            <p class="receipt-table-description">Cada cambio conserva el motivo, la fecha y hora, los montos y los datos anteriores del recibo.</p>
            <div class="receipt-table-scroll">
                <table class="report-table receipt-detail-table receipt-history-table">
                    <thead><tr><th>Fecha</th><th>Hora</th><th>Responsable</th><th>Motivo</th><th class="receipt-numeric">Total anterior (Bs)</th><th class="receipt-numeric">Nuevo total (Bs)</th><th class="receipt-numeric">Cambio total (Bs)</th><th class="receipt-numeric">Monto agregado en esta edición (Bs)</th><th>Pago adicional / movimiento</th></tr></thead>
                    <tbody>
                        @forelse($receipt->edits as $edit)
                            @php($deltaCents = \App\Services\MoneyAmount::signedCents($edit->amount_delta))
                            <tr>
                                <td>{{ $edit->edited_at->format('d/m/Y') }}</td>
                                <td>{{ $edit->edited_at->format('H:i:s') }}</td>
                                <td>{{ $edit->editedBy->name }}</td>
                                <td>{{ $edit->reason }}</td>
                                <td class="receipt-numeric">Bs {{ \App\Services\MoneyAmount::localized($edit->previous_subtotal) }}</td>
                                <td class="receipt-numeric">Bs {{ \App\Services\MoneyAmount::localized($edit->new_subtotal) }}</td>
                                <td class="receipt-numeric">{{ $deltaCents > 0 ? '+' : '' }}Bs {{ \App\Services\MoneyAmount::localizedDecimal($edit->amount_delta, 2, 2) }}</td>
                                <td class="receipt-numeric">Bs {{ \App\Services\MoneyAmount::localized($edit->after_data['amount_added'] ?? '0.00') }}</td>
                                <td>
                                    @if(\App\Services\MoneyAmount::toCents($edit->additional_payment_amount) > 0)
                                        Bs {{ \App\Services\MoneyAmount::localized($edit->additional_payment_amount) }} · Egreso
                                        @if($edit->cashMovement)<a class="ml-1" href="{{ route('cash-sessions.movements.show', [$edit->cashSession, $edit->cashMovement]) }}">{{ 'MOV-'.str_pad((string) $edit->cashMovement->id, 8, '0', STR_PAD_LEFT) }}</a>@endif
                                    @else
                                        Sin pago en caja
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="empty-cell"><span class="receipt-empty-message"><x-cash-receipt-icon name="history"/>Este recibo todavía no tiene ediciones.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="receipt-table-card">
            <h3 class="receipt-table-heading"><x-cash-receipt-icon name="receipt"/>Pagos registrados</h3>
            <div class="receipt-table-scroll">
                <table class="report-table receipt-detail-table receipt-payments-table">
                    <thead><tr><th>Tipo</th><th>Fecha y hora</th><th class="receipt-numeric">Importe (Bs)</th><th>Responsable</th><th>Jornada</th><th>Movimiento</th><th>Comprobante</th></tr></thead>
                    <tbody>
                        @forelse($receipt->payments as $payment)
                            <tr>
                                <td>{{ match ($payment->payment_type) { 'initial' => 'Pago al registrar compra', 'edit_adjustment' => 'Pago adicional al editar', 'management' => 'Pago directo de Gerencia', default => 'Pago de caja' } }}</td>
                                <td>{{ $payment->paid_at->format('d/m/Y H:i') }}</td>
                                <td class="receipt-numeric">Bs {{ \App\Services\MoneyAmount::localized($payment->amount) }}</td>
                                <td>{{ $payment->recordedBy->name }}</td>
                                <td>{{ $payment->cashSession?->work_date?->format('d/m/Y') ?? 'Fuera de caja de sucursal' }}{{ $payment->cashSession ? ' · '.$payment->cashSession->cash_drawer_code_snapshot : '' }}</td>
                                <td>{{ $payment->cashMovement?->id ? 'MOV-'.str_pad((string) $payment->cashMovement->id, 8, '0', STR_PAD_LEFT) : ($payment->external_reference ?? 'Sin movimiento de caja') }}</td>
                                <td><a href="{{ route('cash-receipts.payments.print', [$session, $receipt, $payment]) }}"><x-cash-receipt-icon name="print-small"/>{{ $payment->voucher_code }} · Imprimir</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="empty-cell"><span class="receipt-empty-message"><x-cash-receipt-icon name="receipt"/>No hay pagos vinculados para este recibo.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if($receipt->remaining_amount !== '0.00')
            @if($paymentSession)
                <form class="receipt-form-card mt-5 rounded-xl border border-amber-200 bg-amber-50 p-5" method="post" action="{{ route('cash-receipts.installments.store', [$paymentSession, $receipt]) }}">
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
                <p class="receipt-form-card mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4">Falta pagar: Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}. Abre una jornada autorizada de esta sucursal para registrar el siguiente pago.</p>
            @endif
        @endif

        @if($receipt->remaining_amount !== '0.00')
            @can('recibos.pago_directo')
                <form class="receipt-form-card mt-5 rounded-xl border border-indigo-200 bg-indigo-50 p-5" method="post" action="{{ route('cash-receipts.management-payment.store', $receipt) }}">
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
</div>
@endsection
