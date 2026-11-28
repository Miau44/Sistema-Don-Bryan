@extends('layouts.app')
@section('content')
<div class="mb-6">
    <p class="eyebrow">Gerencia · seis sucursales</p>
    <h1 class="page-title">Control de pendientes</h1>
    <p class="mt-2 max-w-3xl text-sm text-stone-600">Los saldos se calculan desde el subtotal de cada compra y los pagos persistidos. Los traslados confirmados aumentan el efectivo de caja, pero no cuentan como pago al cliente.</p>
</div>

<section class="mb-6 grid gap-4 sm:grid-cols-2">
    <article class="stat-card"><p class="stat-label">Importe total pendiente</p><p class="stat-value tabular-nums text-rose-700">Bs {{ \App\Services\MoneyAmount::localized($pending_amount) }}</p></article>
    <article class="stat-card"><p class="stat-label">Compras pendientes</p><p class="stat-value tabular-nums">{{ \App\Services\MoneyAmount::localizedInteger($pending_count) }}</p></article>
</section>

<form class="form-card mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-5" method="get" action="{{ route('cash-receipts.pending') }}">
    <label class="field-label">Estado
        <select class="field-input" name="status">
            <option value="pending" @selected(($filters['status'] ?? 'pending') === 'pending')>Pendientes</option>
            <option value="paid" @selected(($filters['status'] ?? '') === 'paid')>Pagados</option>
            <option value="all" @selected(($filters['status'] ?? '') === 'all')>Todos</option>
        </select>
    </label>
    <label class="field-label">Sucursal
        <select class="field-input" name="branch_id">
            <option value="">Todas</option>
            @foreach($branches as $branch)
                <option value="{{ $branch->id }}" @selected((string)($filters['branch_id'] ?? '') === (string)$branch->id)>{{ $branch->code }} · {{ $branch->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field-label">Compra desde<input class="field-input" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
    <label class="field-label">Compra hasta<input class="field-input" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
    <label class="field-label">Cliente<input class="field-input" name="customer" maxlength="160" value="{{ $filters['customer'] ?? '' }}"></label>
    <label class="field-label">Código de recibo<input class="field-input" name="code" maxlength="64" value="{{ $filters['code'] ?? '' }}"></label>
    <div class="flex items-end gap-3"><button class="button-primary" type="submit">Filtrar</button><a class="button-secondary" href="{{ route('cash-receipts.pending') }}">Limpiar</a></div>
</form>

<section class="report-section">
    @include('cash-receipts._pending-table', ['pending_receipts' => $receipts])
    <div class="mt-4">{{ $receipts->links() }}</div>
</section>
@endsection
