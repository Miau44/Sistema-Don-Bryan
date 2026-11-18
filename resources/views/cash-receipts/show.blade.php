@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div><a class="text-sm text-amber-800 hover:underline" href="{{ route('cash-sessions.show', $session) }}">← Reporte diario</a><h1 class="page-title mt-2">Recibo interno {{ $receipt->identifier->code }}</h1></div>
    <a class="button-primary" href="{{ route('cash-receipts.pdf', [$session, $receipt]) }}">Imprimir recibo PDF</a>
</div>
<article class="report-screen max-w-3xl">
    <p class="eyebrow">Recibo interno · no es factura fiscal</p>
    <h2 class="mt-2 text-2xl font-semibold">{{ $receipt->operation_type === 'sale' ? 'Venta' : 'Compra' }} · {{ $receipt->status === 'confirmed' ? 'Confirmada' : 'Anulada' }}</h2>
    <dl class="mt-6 grid gap-4 sm:grid-cols-2">
        <div><dt class="stat-label">Código</dt><dd class="font-semibold">{{ $receipt->identifier->code }}</dd></div>
        <div><dt class="stat-label">Fecha y hora</dt><dd>{{ $receipt->created_at->format('d/m/Y H:i') }}</dd></div>
        <div><dt class="stat-label">Sucursal</dt><dd>{{ $session->branch_name_snapshot }} ({{ $session->branch_code_snapshot }})</dd></div>
        <div><dt class="stat-label">Caja y jornada</dt><dd>{{ $session->cash_drawer_name_snapshot }} · {{ $session->work_date->format('d/m/Y') }}</dd></div>
        <div><dt class="stat-label">Trabajador responsable</dt><dd>{{ $receipt->recordedBy->name }}</dd></div>
        <div><dt class="stat-label">Peso total</dt><dd>{{ $receipt->weight_total }} g</dd></div>
        <div><dt class="stat-label">Precio por gramo</dt><dd>{{ $receipt->price_per_gram }} {{ $receipt->currency_code }}/g</dd></div>
        <div><dt class="stat-label">Ley reportada por máquina</dt><dd>{{ $receipt->gold_purity }} %</dd></div>
        <div><dt class="stat-label">Dinero efectivamente {{ $receipt->operation_type === 'sale' ? 'recibido' : 'pagado' }}</dt><dd class="text-xl font-semibold">{{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }} {{ $receipt->currency_code }}</dd></div>
        <div><dt class="stat-label">Movimiento de caja</dt><dd>{{ $receipt->cashMovement?->id ? 'MOV-'.str_pad((string) $receipt->cashMovement->id, 8, '0', STR_PAD_LEFT) : '—' }}</dd></div>
    </dl>
    <p class="pending-note mt-6">No se calculan peso establecido, promedio de ley, inversión ni pagos acumulados: sus reglas requieren confirmación del propietario.</p>
</article>
@endsection
