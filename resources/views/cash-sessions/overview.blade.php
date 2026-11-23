@extends('layouts.app')
@section('content')
<div class="mb-6"><p class="eyebrow">Gerencia</p><h1 class="page-title">Saldos por sucursal</h1><p class="mt-2 text-sm text-stone-600">Saldos y cierres en BOB.</p></div>
<section class="mb-6 grid gap-4 md:grid-cols-3"><article class="stat-card"><p class="stat-label">Consolidado actual · BOB</p><p class="stat-value tabular-nums">{{ \App\Services\MoneyAmount::localized($totals['BOB']['current'] ?? '0.00') }}</p><p class="stat-note">Últimos cierres: {{ \App\Services\MoneyAmount::localized($totals['BOB']['last_close'] ?? '0.00') }}</p></article></section>
<div class="grid gap-4 lg:grid-cols-2">
@foreach($branches as $item)
    <section class="rounded-2xl border border-stone-200 bg-white p-5">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-2"><div><p class="eyebrow">{{ $item['branch']->code }}</p><h2 class="text-lg font-semibold">{{ $item['branch']->name }}</h2></div><span class="status-pill {{ $item['has_open_session'] ? 'status-active' : 'status-inactive' }}">{{ $item['has_open_session'] ? 'Jornada abierta' : ($item['has_any_session'] ? 'Sin jornada abierta' : 'Sin saldo declarado') }}</span></div>
        <div class="grid grid-cols-2 gap-3 border-t border-stone-100 pt-3 text-sm"><div><span class="block text-xs text-stone-500">Actual · BOB</span><strong class="tabular-nums">{{ \App\Services\MoneyAmount::localized($item['current']['BOB'] ?? '0.00') }}</strong></div><div><span class="block text-xs text-stone-500">Último cierre · BOB</span><strong class="tabular-nums">{{ \App\Services\MoneyAmount::localized($item['last_close']['BOB'] ?? '0.00') }}</strong></div></div>
        @if($item['last_closed_at'])<p class="mt-4 text-xs text-stone-500">Último cierre: {{ $item['last_closed_at']->format('d/m/Y H:i') }}</p>@endif
    </section>
@endforeach
</div>
@endsection
