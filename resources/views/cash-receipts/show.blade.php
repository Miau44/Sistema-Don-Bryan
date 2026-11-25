@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div><a class="text-sm text-amber-800 hover:underline" href="{{ route('cash-sessions.show', $session) }}">← Reporte diario</a><h1 class="page-title mt-2">Recibo {{ $receipt->identifier->code }}</h1></div>
    <div class="flex flex-wrap gap-2">@if($receipt->operation_type === 'purchase' && $receipt->currency_code === 'BOB')<a class="button-primary" href="{{ route('cash-receipts.print', [$session, $receipt]) }}">Imprimir 2 copias · térmica 80 mm</a>@endif<a class="button-secondary" href="{{ route('cash-receipts.pdf', [$session, $receipt]) }}">Descargar PDF</a></div>
</div>
<article class="report-screen max-w-3xl">
    <p class="eyebrow">Compra de oro · comprobante interno, no es factura fiscal</p>
    <h2 class="mt-2 text-2xl font-semibold">Compra registrada en Bs</h2>
    <dl class="mt-6 grid gap-4 sm:grid-cols-2">
        <div><dt class="stat-label">Código</dt><dd class="font-semibold">{{ $receipt->identifier->code }}</dd></div>
        <div><dt class="stat-label">Fecha y hora</dt><dd>{{ $receipt->created_at->format('d/m/Y H:i') }}</dd></div>
        <div><dt class="stat-label">Cliente</dt><dd>{{ $receipt->customer_name }}</dd></div>
        <div><dt class="stat-label">Procedencia</dt><dd>{{ $receipt->origin }}</dd></div>
        <div><dt class="stat-label">Sucursal / caja</dt><dd>{{ $session->branch_name_snapshot }} · {{ $session->cash_drawer_name_snapshot }}</dd></div>
        <div><dt class="stat-label">Responsable</dt><dd>{{ $receipt->recordedBy->name }}</dd></div>
        <div><dt class="stat-label">Peso</dt><dd>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }} g</dd></div>
        <div><dt class="stat-label">Ley de máquina</dt><dd>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }} %</dd></div>
        <div><dt class="stat-label">Precio por gramo</dt><dd>{{ $receipt->currency_code }} {{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 2) }}</dd></div>
        <div><dt class="stat-label">Subtotal</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</dd></div>
        <div><dt class="stat-label">Anticipo inicial</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($receipt->advance_amount ?? '0.00') }}</dd></div>
        <div><dt class="stat-label">Estado de compra</dt><dd class="font-semibold">{{ $receipt->status === 'confirmed' ? 'Confirmada' : ucfirst($receipt->status) }}</dd></div>
        <div><dt class="stat-label">Total pagado hasta ahora</dt><dd class="text-xl font-semibold">Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</dd></div>
        <div><dt class="stat-label">Saldo pendiente</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</dd></div>
        <div><dt class="stat-label">Estado del pago</dt><dd class="font-semibold">{{ $receipt->payment_status }}</dd></div>
        <div><dt class="stat-label">Movimiento de caja</dt><dd>{{ $receipt->cashMovement?->id ? 'MOV-'.str_pad((string) $receipt->cashMovement->id, 8, '0', STR_PAD_LEFT) : '—' }}</dd></div>
    </dl>

    <section class="mt-8">
        <h3 class="text-lg font-semibold">Pagos registrados</h3>
        <div class="mt-3 overflow-x-auto">
            <table class="report-table">
                <thead><tr><th>Tipo</th><th>Fecha y hora</th><th>Importe (Bs)</th><th>Responsable</th><th>Jornada</th><th>Movimiento</th></tr></thead>
                <tbody>
                    @forelse($receipt->payments as $payment)
                        <tr>
                            <td>{{ $payment->payment_type === 'initial' ? 'Pago inicial' : 'Abono' }}</td>
                            <td>{{ $payment->paid_at->format('d/m/Y H:i') }}</td>
                            <td>Bs {{ \App\Services\MoneyAmount::localized($payment->amount) }}</td>
                            <td>{{ $payment->recordedBy->name }}</td>
                            <td>{{ $payment->cashSession->work_date->format('d/m/Y') }} · {{ $payment->cashSession->cash_drawer_code_snapshot }}</td>
                            <td>MOV-{{ str_pad((string) $payment->cash_movement_id, 8, '0', STR_PAD_LEFT) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-cell">No hay pagos vinculados para este recibo.</td></tr>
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
                <h3 class="text-lg font-semibold">Registrar abono</h3>
                <p class="mt-1 text-sm">Se descontará de la caja de la jornada abierta {{ $paymentSession->work_date->format('d/m/Y') }}.</p>
                <label class="field-label mt-4">Importe del abono (Bs)
                    <input class="field-input" type="text" inputmode="decimal" data-format-number="2" name="amount" value="{{ old('amount', \App\Services\MoneyAmount::localized($receipt->remaining_amount)) }}" required>
                    <span class="field-help">Saldo pendiente: Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}.</span>
                </label>
                <button class="button-primary mt-4" type="submit">Guardar abono</button>
            </form>
        @else
            <p class="mt-8 rounded-xl bg-amber-50 p-4">Saldo pendiente: Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}. Abre la jornada vigente de esta caja para registrar el siguiente abono.</p>
        @endif
    @endif
</article>
@endsection
