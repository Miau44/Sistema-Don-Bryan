@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div>
        <a class="text-sm text-orange-700 hover:underline" href="{{ route('clients.index') }}">← Volver a clientes</a>
        <p class="eyebrow mt-3">Perfil comercial</p>
        <h1 class="page-title">{{ $client->fullName() }}</h1>
        <p class="mt-2 text-sm text-stone-500">Cliente registrado el {{ $client->created_at->format('d/m/Y') }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-3">
        <span class="status-pill {{ $client->is_active ? 'status-active' : 'status-inactive' }}">{{ $client->is_active ? 'Activo' : 'Inactivo' }}</span>
        @can('clientes.administrar')
            <a class="button-secondary" href="{{ route('clients.edit', $client) }}">Editar datos</a>
            <form method="post" action="{{ route('clients.toggle', $client) }}" class="flex items-center gap-2">
                @csrf @method('PATCH')
                <input class="field-input !mt-0 !w-44 !py-2" name="reason" placeholder="Motivo requerido" required minlength="5">
                <button class="text-sm font-medium text-stone-700 underline" type="submit">{{ $client->is_active ? 'Desactivar' : 'Reactivar' }}</button>
            </form>
        @endcan
    </div>
</div>

<section class="mb-6 grid gap-3 rounded-2xl border border-stone-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-4" aria-label="Información del cliente">
    <div><p class="stat-label">CI</p><p class="mt-1 font-medium">{{ $client->ci ?: 'No registrado' }}</p></div>
    <div><p class="stat-label">Celular</p><p class="mt-1 font-medium">{{ $client->phone ?: 'No registrado' }}</p></div>
    <div><p class="stat-label">Procedencia</p><p class="mt-1 font-medium">{{ $client->municipality }}, {{ $client->department }}</p></div>
    <div><p class="stat-label">Cooperativa o asociación</p><p class="mt-1 font-medium">{{ $client->association ?: 'No registrada' }}</p></div>
    <div><p class="stat-label">Actividad</p><p class="mt-1 font-medium">{{ \App\Models\Client::ACTIVITIES[$client->activity] ?? $client->activity }}</p></div>
    <div class="sm:col-span-2 lg:col-span-3"><p class="stat-label">Observaciones</p><p class="mt-1 font-medium">{{ $client->observations ?: '—' }}</p></div>
</section>

<section class="mb-8 grid gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Indicadores comerciales">
    <article class="stat-card"><p class="stat-label">Compras realizadas</p><p class="stat-value">{{ $stats['purchase_count'] }}</p></article>
    <article class="stat-card"><p class="stat-label">Peso registrado en compras</p><p class="stat-value">{{ $stats['weight_total'] }} g</p></article>
    <article class="stat-card"><p class="stat-label">Dinero pagado</p><p class="stat-value">Bs {{ $stats['paid_total'] }}</p></article>
    <article class="stat-card"><p class="stat-label">Ley promedio ponderada</p><p class="stat-value">{{ $stats['weighted_purity'] !== null ? $stats['weighted_purity'].' %' : '—' }}</p></article>
    <article class="stat-card"><p class="stat-label">Última compra</p><p class="stat-value !text-xl">{{ $stats['last_purchase_at'] ? \Illuminate\Support\Carbon::parse($stats['last_purchase_at'])->format('d/m/Y') : '—' }}</p></article>
    <article class="stat-card"><p class="stat-label">Sucursales con operaciones</p><p class="stat-value">{{ $stats['branch_count'] }}</p></article>
</section>

<section class="rounded-2xl border border-stone-200 bg-white p-4 sm:p-5">
    <div class="mb-4">
        <p class="eyebrow">Registro comercial</p>
        <h2 class="text-xl font-bold text-brand-navy">Historial de compras</h2>
        <p class="mt-1 text-sm text-stone-500">El sistema registra el peso de cada partida; no hay campos históricos de peso bruto o merma.</p>
    </div>
    <form class="mb-5 grid gap-3 rounded-xl bg-stone-50 p-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end" method="get">
        <label class="field-label">Desde<input class="field-input" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label class="field-label">Hasta<input class="field-input" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <label class="field-label">Sucursal<select class="field-input" name="branch_id"><option value="">Todas</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string) ($filters['branch_id'] ?? '') === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
        <label class="field-label">Material<select class="field-input" name="material"><option value="">Todos</option>@foreach(\App\Http\Controllers\ClientController::materials() as $value => $label)<option value="{{ $value }}" @selected(($filters['material'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
        <button class="button-secondary" type="submit">Filtrar</button>
    </form>

    <table class="report-table client-data-table client-history-table">
        <thead><tr><th>Fecha</th><th>Operación</th><th>Sucursal</th><th>Material</th><th>Peso registrado</th><th>Ley</th><th>Precio aplicado</th><th>Total de compra</th><th>Acciones</th></tr></thead>
        <tbody>
            @forelse($purchases as $receipt)
                <tr>
                    <td data-label="Fecha">{{ $receipt->created_at->format('d/m/Y H:i') }}</td>
                    <td class="font-semibold" data-label="Operación">{{ $receipt->identifier?->code ?? 'REC-'.$receipt->id }}</td>
                    <td data-label="Sucursal">{{ $receipt->cashSession?->cashDrawer?->branch?->name ?? $receipt->cashSession?->branch_name_snapshot ?? '—' }}</td>
                    <td data-label="Material">{{ $receipt->items->pluck('material')->filter()->unique()->map(fn ($material) => \App\Http\Controllers\ClientController::materials()[$material] ?? $material)->join(', ') ?: 'No registrado' }}</td>
                    <td data-label="Peso registrado">{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }} g</td>
                    <td data-label="Ley">{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }} %</td>
                    <td data-label="Precio aplicado">Bs {{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 2) }}/g</td>
                    <td data-label="Total de compra">Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td>
                    <td class="client-actions-cell" data-label="Acciones"><div class="flex flex-wrap gap-x-3 gap-y-2"><a class="text-sm font-medium text-orange-700 hover:underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">Detalle</a><a class="text-sm font-medium text-orange-700 hover:underline" href="{{ route('cash-receipts.print', [$receipt->cashSession, $receipt]) }}" target="_blank" rel="noopener">Imprimir</a></div></td>
                </tr>
                @if($receipt->items->count() > 1 || $receipt->pricing_applied_at)
                    <tr class="client-details-row"><td colspan="9">
                        <details>
                            <summary class="cursor-pointer text-sm font-medium text-orange-700">Ver cotización manual y detalle de partidas</summary>
                            <div class="mt-2">
                                @if($receipt->pricing_applied_at)
                                    <p class="mb-3 rounded-lg bg-orange-50 p-3 text-sm">Cotización MANUAL aplicada el {{ $receipt->pricing_applied_at->format('d/m/Y H:i:s') }}: onza troy USD {{ \App\Services\MoneyAmount::localizedDecimal($receipt->ounce_usd, 2, 6) }} · tipo de cambio Bs {{ \App\Services\MoneyAmount::localizedDecimal($receipt->exchange_rate, 2, 6) }} · descuento {{ \App\Services\MoneyAmount::localizedDecimal($receipt->discount_percent, 0, 6) }} %.</p>
                                @endif
                                <table class="report-table client-data-table client-item-details-table">
                                    <thead><tr><th>Material</th><th>Peso</th><th>Ley</th><th>Precio por gramo</th><th>Importe</th></tr></thead>
                                    <tbody>
                                        @foreach($receipt->items as $item)
                                            <tr>
                                                <td data-label="Material">{{ \App\Http\Controllers\ClientController::materials()[$item->material] ?? $item->material ?? 'No registrado' }}</td>
                                                <td data-label="Peso">{{ \App\Services\MoneyAmount::localizedDecimal($item->weight_grams) }} g</td>
                                                <td data-label="Ley">{{ \App\Services\MoneyAmount::localizedDecimal($item->gold_purity) }} %</td>
                                                <td data-label="Precio por gramo">Bs {{ \App\Services\MoneyAmount::localizedRoundedDecimal($item->price_per_gram, 2) }}</td>
                                                <td data-label="Importe">Bs {{ \App\Services\MoneyAmount::localized($item->subtotal) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    </td></tr>
                @endif
            @empty
                <tr><td colspan="9" class="empty-cell">Este cliente todavía no tiene compras asociadas.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="mt-5">{{ $purchases->links() }}</div>
</section>
@endsection
