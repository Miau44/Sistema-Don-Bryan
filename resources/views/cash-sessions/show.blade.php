@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div><a class="text-sm text-amber-800 hover:underline" href="{{ route('cash-sessions.index') }}">← Jornadas</a><h1 class="page-title mt-2">Reporte diario</h1></div>
    <div class="flex flex-wrap gap-2"><a class="button-secondary" href="{{ route('cash-sessions.pdf', $session) }}">Imprimir / PDF</a><a class="button-secondary" href="{{ route('cash-sessions.excel', $session) }}">Descargar Excel</a>@if($session->status === 'open')@can('operate', $session)<a class="button-primary" href="{{ route('cash-receipts.create', $session) }}">Nueva compra de oro</a>@endcan @endif</div>
</div>
<div class="report-screen">@include('cash-sessions._report-content')</div>
@if($session->status === 'open')
<script>
    const statusUrl = @json(route('cash-sessions.status', $session));
    const refreshCashStatus = async () => {
        try {
            const response = await fetch(statusUrl, {headers: {'Accept': 'application/json'}, cache: 'no-store'});
            if (!response.ok) return;
            const current = await response.json();
            const pending = document.querySelector('[data-cash-pending]');
            const toGet = document.querySelector('[data-cash-to-get]');
            const purchased = document.querySelector('[data-purchased-today]');
            const paidToday = document.querySelector('[data-paid-today]');
            const projectionAmount = document.querySelector('[data-cash-projected]');
            const projection = document.querySelector('[data-cash-projection]');
            const shortfallMessage = document.querySelector('[data-cash-shortfall-message]');
            const amount = document.querySelector('[data-cash-available]');
            const label = document.querySelector('[data-cash-status]');
            if (amount) amount.textContent = current.available;
            if (pending) pending.textContent = current.pending_amount;
            if (toGet) toGet.textContent = current.cash_to_get;
            if (purchased) purchased.textContent = current.purchase_value;
            if (paidToday) paidToday.textContent = `Bs ${current.paid_today}`;
            if (projectionAmount) projectionAmount.textContent = current.projected;
            const hasShortfall = current.projected.startsWith('-');
            if (projection) {
                projection.classList.toggle('border-red-700', hasShortfall);
                projection.classList.toggle('bg-red-100', hasShortfall);
                projection.classList.toggle('text-red-950', hasShortfall);
                projection.classList.toggle('border-stone-200', !hasShortfall);
                projection.classList.toggle('bg-white', !hasShortfall);
                projection.classList.toggle('text-stone-900', !hasShortfall);
            }
            if (shortfallMessage) shortfallMessage.classList.toggle('hidden', !hasShortfall);
            if (label) label.textContent = current.status === 'critical' ? 'Requiere reposición' : current.status === 'low' ? 'Saldo bajo' : 'Disponible';
        } catch (_) {}
    };
    window.setInterval(refreshCashStatus, 20000);
</script>
@endif
@endsection
