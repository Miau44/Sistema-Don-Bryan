@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div><a class="button-secondary mb-3 gap-2" href="{{ route('cash-sessions.index') }}"><span aria-hidden="true">←</span><span>Jornadas</span></a><h1 class="page-title mt-2">Reporte diario</h1></div>
    <div class="flex flex-wrap gap-2"><a class="button-secondary" href="{{ route('cash-sessions.pdf', $session) }}" target="_blank" rel="noopener">Imprimir reporte</a><a class="button-secondary" href="{{ route('cash-sessions.excel', $session) }}">Descargar Excel</a>@if($session->status === 'open')@can('operate', $session)<a class="button-primary" href="{{ route('cash-receipts.create', $session) }}">Nueva compra de oro</a>@endcan @endif</div>
</div>
@if($session->status === 'open' && (int) auth()->id() === (int) $session->user_id)
    @cannot('operate', $session)
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950" role="status">
            Esta jornada quedó abierta en su caja anterior. Puedes revisarla y cerrarla; los nuevos movimientos están deshabilitados para usar tu sucursal asignada.
        </div>
    @endcannot
@endif
<div class="report-screen">@include('cash-sessions._report-content')</div>
@if($session->status === 'open')
<script>
    const statusUrl = @json(route('cash-sessions.status', $session));
    const refreshCashStatus = async () => {
        try {
            const response = await fetch(statusUrl, {headers: {'Accept': 'application/json'}, cache: 'no-store'});
            if (!response.ok) return;
            const current = await response.json();
            const cashStatusColor = ['critical', 'low'].includes(current.status) ? current.status : 'sufficient';
            const statusDot = document.querySelector('[data-cash-status-dot]');
            const pending = document.querySelector('[data-cash-pending]');
            const toGet = document.querySelector('[data-cash-to-get]');
            const purchased = document.querySelector('[data-purchased-today]');
            const paidToday = document.querySelector('[data-paid-today]');
            const amount = document.querySelector('[data-cash-available]');
            const label = document.querySelector('[data-cash-status]');
            if (amount) {
                amount.textContent = current.available;
                amount.classList.remove('cash-status-critical', 'cash-status-low', 'cash-status-sufficient');
                amount.classList.add(`cash-status-${cashStatusColor}`);
            }
            if (statusDot) {
                statusDot.classList.remove('cash-status-dot-critical', 'cash-status-dot-low', 'cash-status-dot-sufficient');
                statusDot.classList.add(`cash-status-dot-${cashStatusColor}`);
            }
            if (pending) pending.textContent = current.pending_amount;
            if (toGet) toGet.textContent = current.cash_to_get;
            if (purchased) purchased.textContent = current.purchase_value;
            if (paidToday) paidToday.textContent = `Bs ${current.paid_today}`;
            if (label) { label.textContent = current.status === 'critical' ? 'Requiere reposición' : current.status === 'low' ? 'Saldo bajo' : 'Disponible'; label.classList.remove('cash-status-critical', 'cash-status-low', 'cash-status-sufficient'); label.classList.add(`cash-status-${cashStatusColor}`); }
        } catch (_) {}
    };
    window.setInterval(refreshCashStatus, 20000);
</script>
@endif
@endsection
