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
            const amount = document.querySelector('[data-cash-available]');
            const label = document.querySelector('[data-cash-status]');
            if (amount) amount.textContent = current.available;
            if (label) label.textContent = current.status === 'critical' ? '🔴 Crítico · solicitar reposición a gerencia' : current.status === 'low' ? '🟡 Bajo · solicitar reposición a gerencia' : '🟢 Suficiente';
        } catch (_) {}
    };
    window.setInterval(refreshCashStatus, 20000);
</script>
@endif
@endsection
