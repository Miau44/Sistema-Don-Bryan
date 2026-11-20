@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div><a class="text-sm text-amber-800 hover:underline" href="{{ route('cash-sessions.show', $session) }}">← Reporte diario</a><h1 class="page-title mt-2">Recibo {{ $receipt->identifier->code }}</h1></div>
    <div class="flex flex-wrap gap-2">@if($receipt->operation_type === 'purchase' && $receipt->currency_code === 'BOB')<a class="button-primary" href="{{ route('cash-receipts.print', [$session, $receipt]) }}">Imprimir 2 copias · térmica 80 mm</a>@endif<a class="button-secondary" href="{{ route('cash-receipts.pdf', [$session, $receipt]) }}">Descargar PDF</a></div>
</div>
<article class="report-screen max-w-3xl">
    <p class="eyebrow">Compra de oro · comprobante interno, no es factura fiscal</p>
    <h2 class="mt-2 text-2xl font-semibold">Compra confirmada en Bs</h2>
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
        <div><dt class="stat-label">Anticipo</dt><dd>Bs {{ \App\Services\MoneyAmount::localized($receipt->advance_amount ?? '0.00') }}</dd></div>
        <div><dt class="stat-label">Total pagado ahora</dt><dd class="text-xl font-semibold">Bs {{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }}</dd></div>
        <div><dt class="stat-label">Movimiento de caja</dt><dd>{{ $receipt->cashMovement?->id ? 'MOV-'.str_pad((string) $receipt->cashMovement->id, 8, '0', STR_PAD_LEFT) : '—' }}</dd></div>
    </dl>
</article>
@endsection
