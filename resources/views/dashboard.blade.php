@extends('layouts.app')
@section('content')
<div class="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow">{{ now()->format('d/m/Y') }} · America/La_Paz</p><h1 class="page-title">Panel de operación</h1><p class="mt-2 text-stone-600">Hola, {{ auth()->user()->name }}. Acceso como {{ auth()->user()->role }}.</p></div>
    @can('sucursales.administrar')<a class="button-primary" href="{{ route('branches.create') }}">+ Nueva sucursal</a>@endcan
</div>
<section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <article class="stat-card"><p class="stat-label">Sucursales visibles</p><p class="stat-value">{{ $branches->count() }}</p><p class="stat-note">{{ auth()->user()->hasPermission('sucursales.ver_todas') ? 'Configuradas en el sistema' : 'Asignadas a tu usuario' }}</p></article>
    <article class="stat-card"><p class="stat-label">Cajas visibles</p><p class="stat-value">{{ $drawerCount }}</p><p class="stat-note">Configuración de caja y monedas</p></article>
    @if($userCount !== null)<article class="stat-card"><p class="stat-label">Usuarios activos</p><p class="stat-value">{{ $userCount }}</p><p class="stat-note">Administradores y trabajadores</p></article>@endif
</section>
@canany(['sucursales.ver_todas', 'sucursales.ver_asignada', 'sucursales.administrar'])<livewire:branch-directory />@endcanany
@canany(['cajas.ver_asignada', 'cajas.ver_todas'])<div class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-5"><div><p class="font-semibold text-amber-950">Reporte diario y caja</p><p class="mt-1 text-sm text-amber-900">Abre una jornada, registra movimientos, realiza arqueo y consulta el reporte imprimible.</p></div><a class="button-primary" href="{{ route('cash-sessions.index') }}">Ir a jornadas</a></div>@endcanany
@can('auditoria.ver')
<section class="mt-8 rounded-2xl border border-stone-200 bg-white"><div class="border-b border-stone-100 px-5 py-4"><h2 class="font-semibold">Actividad reciente</h2></div>
@forelse($recentAudits as $entry)<div class="flex flex-wrap justify-between gap-x-4 gap-y-1 border-b border-stone-100 px-5 py-3 text-sm last:border-b-0"><span>{{ str_replace('_', ' ', $entry->action) }} <span class="text-stone-500">· {{ class_basename($entry->entity_type) }} #{{ $entry->entity_id }}</span></span><time class="text-stone-500">{{ $entry->created_at?->format('d/m/Y H:i') }}</time></div>@empty<p class="px-5 py-4 text-sm text-stone-500">Todavía no hay acciones registradas.</p>@endforelse</section>
@endcan
@endsection
