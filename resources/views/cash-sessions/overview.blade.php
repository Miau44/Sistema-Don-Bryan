@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4"><div><p class="eyebrow">Gerencia</p><h1 class="page-title">Saldos por sucursal</h1><p class="mt-2 text-sm text-stone-600">Dinero disponible según caja y compromisos de compras en BOB.</p></div><div class="flex gap-2"><a class="button-secondary" href="{{ route('cash-management-funding-requests.index') }}">Solicitudes a Gerencia</a><a class="button-primary" href="{{ route('cash-receipts.pending') }}">Control de pendientes</a></div></div>
<section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <article class="stat-card"><p class="stat-label">Dinero disponible según caja · BOB</p><p class="stat-value tabular-nums">{{ \App\Services\MoneyAmount::localized($totals['BOB']['current'] ?? '0.00') }}</p></article>
    <article class="stat-card"><p class="stat-label">Compromisos pendientes · BOB</p><p class="stat-value tabular-nums text-rose-700">{{ \App\Services\MoneyAmount::localized($totals['BOB']['pending'] ?? '0.00') }}</p></article>
    <article class="stat-card"><p class="stat-label">Después de pagar todo lo pendiente · BOB</p><p class="stat-value tabular-nums {{ str_starts_with($totals['BOB']['projected'] ?? '0.00', '-') ? 'text-rose-700' : '' }}">{{ \App\Services\MoneyAmount::localized($totals['BOB']['projected'] ?? '0.00') }}</p></article>
    <article class="stat-card"><p class="stat-label">Últimos cierres · BOB</p><p class="stat-value tabular-nums">{{ \App\Services\MoneyAmount::localized($totals['BOB']['last_close'] ?? '0.00') }}</p></article>
</section>
<div class="grid gap-4 lg:grid-cols-2">
@foreach($branches as $item)
    <section class="rounded-2xl border border-stone-200 bg-white p-5">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-2"><div><p class="eyebrow">{{ $item['branch']->code }}</p><h2 class="text-lg font-semibold">{{ $item['branch']->name }}</h2></div><span class="status-pill {{ $item['has_open_session'] ? 'status-active' : 'status-inactive' }}">{{ $item['has_open_session'] ? 'Jornada abierta' : ($item['has_any_session'] ? 'Sin jornada abierta' : 'Sin saldo declarado') }}</span></div>
        <div class="grid grid-cols-2 gap-3 border-t border-stone-100 pt-3 text-sm"><div><span class="block text-xs text-stone-500">Dinero disponible según caja · BOB</span><strong class="tabular-nums">{{ \App\Services\MoneyAmount::localized($item['current']['BOB'] ?? '0.00') }}</strong></div><div><span class="block text-xs text-stone-500">Pendiente · BOB</span><strong class="tabular-nums text-rose-700">{{ \App\Services\MoneyAmount::localized($item['pending'] ?? '0.00') }}</strong></div><div><span class="block text-xs text-stone-500">Proyectado · BOB</span><strong class="tabular-nums {{ str_starts_with($item['projected']['BOB'] ?? '0.00', '-') ? 'text-rose-700' : '' }}">{{ \App\Services\MoneyAmount::localized($item['projected']['BOB'] ?? '0.00') }}</strong><small class="block">{{ $item['pending_count'] }} compra(s) pendiente(s)</small></div><div><span class="block text-xs text-stone-500">Último cierre · BOB</span><strong class="tabular-nums">{{ \App\Services\MoneyAmount::localized($item['last_close']['BOB'] ?? '0.00') }}</strong></div></div>
        @if($item['last_closed_at'])<p class="mt-4 text-xs text-stone-500">Último cierre: {{ $item['last_closed_at']->format('d/m/Y H:i') }}</p>@endif
    </section>
@endforeach
</div>
@endsection
