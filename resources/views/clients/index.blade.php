@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Directorio comercial</p>
        <h1 class="page-title">Clientes</h1>
        <p class="mt-2 text-stone-600">Busca clientes y consulta su historial de compras.</p>
    </div>
    @can('clientes.administrar')<a class="button-primary" href="{{ route('clients.create') }}">+ Nuevo cliente</a>@endcan
</div>

<form class="form-card mb-5 grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end" method="get" action="{{ route('clients.index') }}">
    <label class="field-label">Buscar por nombre, CI o celular<input class="field-input" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></label>
    <label class="field-label">Estado<select class="field-input" name="status"><option value="activo" @selected(($filters['status'] ?? 'activo') === 'activo')>Activos</option><option value="inactivo" @selected(($filters['status'] ?? '') === 'inactivo')>Inactivos</option><option value="todos" @selected(($filters['status'] ?? '') === 'todos')>Todos</option></select></label>
    <button class="button-secondary" type="submit">Buscar</button>
</form>

<div class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
    <table class="report-table client-data-table client-index-table">
        <thead><tr><th>Nombre completo</th><th>CI</th><th>Celular</th><th>Procedencia</th><th>Actividad</th><th>Registrado por</th><th>Oficina / sucursal</th><th>Estado</th><th>Acciones</th></tr></thead>
        <tbody>
            @forelse($clients as $client)
                <tr>
                    <td class="font-semibold" data-label="Nombre completo"><a class="text-orange-700 hover:underline" href="{{ route('clients.show', $client) }}">{{ $client->fullName() }}</a></td>
                    <td data-label="CI">{{ $client->ci ?: '—' }}</td>
                    <td data-label="Celular">{{ $client->phone ?: '—' }}</td>
                    <td data-label="Procedencia">{{ $client->municipality }}, {{ $client->department }}</td>
                    <td data-label="Actividad">{{ \App\Models\Client::ACTIVITIES[$client->activity] ?? $client->activity }}</td>
                    <td data-label="Registrado por">{{ $client->registeredBy?->name ?? ($client->registered_by ? 'Usuario eliminado' : 'Registro histórico') }}</td>
                    <td data-label="Oficina / sucursal">{{ $client->registeredBranch?->name ?? 'Sin sucursal registrada' }}</td>
                    <td data-label="Estado"><span class="status-pill {{ $client->is_active ? 'status-active' : 'status-inactive' }}">{{ $client->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                    <td class="client-actions-cell" data-label="Acciones">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <a class="text-sm font-medium text-orange-700 hover:underline" href="{{ route('clients.show', $client) }}">Ver perfil</a>
                            @can('clientes.administrar')
                                <a class="text-sm font-medium text-orange-700 hover:underline" href="{{ route('clients.edit', $client) }}">Editar</a>
                                <form class="flex flex-wrap items-center gap-2" method="post" action="{{ route('clients.toggle', $client) }}">
                                    @csrf @method('PATCH')
                                    <input class="field-input !mt-0 !w-36 !py-1" name="reason" placeholder="Motivo" aria-label="Motivo para cambiar el estado de {{ $client->fullName() }}" required minlength="5">
                                    <button class="text-sm font-medium {{ $client->is_active ? 'text-rose-700' : 'text-emerald-700' }} underline" type="submit">{{ $client->is_active ? 'Desactivar' : 'Reactivar' }}</button>
                                </form>
                            @endcan
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-cell">No se encontraron clientes.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-5">{{ $clients->links() }}</div>
@endsection
