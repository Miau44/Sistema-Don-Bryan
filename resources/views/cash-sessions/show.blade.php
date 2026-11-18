@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div><a class="text-sm text-amber-800 hover:underline" href="{{ route('cash-sessions.index') }}">← Jornadas</a><h1 class="page-title mt-2">Reporte diario</h1></div>
    <div class="flex flex-wrap gap-2"><a class="button-secondary" href="{{ route('cash-sessions.pdf', $session) }}">Imprimir / PDF</a><a class="button-secondary" href="{{ route('cash-sessions.excel', $session) }}">Descargar Excel</a>@if($session->status === 'open')@can('operate', $session)<a class="button-primary" href="{{ route('cash-receipts.create', $session) }}">Nuevo recibo</a>@endcan @endif @if($session->photo_path)<a class="button-secondary" href="{{ route('cash-sessions.photo', $session) }}">Ver fotografía privada</a>@endif</div>
</div>

<div class="report-screen">
    @include('cash-sessions._report-content')
</div>

@if($session->status === 'open')
    @can('operate', $session)
        <section class="mt-8 rounded-2xl border border-stone-200 bg-white p-5">
            <h2 class="text-lg font-semibold">Registrar movimiento de caja</h2><p class="mt-1 text-sm text-stone-600">El saldo se calcula desde la apertura y los movimientos confirmados.</p>
            <form class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-5" method="post" action="{{ route('cash-sessions.movements.store', $session) }}">
                @csrf<input type="hidden" name="idempotency_key" value="{{ $movementIdempotencyKey }}">
                <label class="field-label">Tipo<select class="field-input" name="direction" required><option value="income">Ingreso</option><option value="expense">Egreso</option></select></label>
                <label class="field-label">Importe<input class="field-input" type="number" name="amount" min="0.01" max="9999999999999999.99" step="0.01" value="{{ old('amount') }}" required></label>
                <label class="field-label">Moneda<select class="field-input" name="currency_code" required>@foreach($balances as $code => $amounts)<option value="{{ $code }}">{{ $code }}</option>@endforeach</select></label>
                <label class="field-label">Concepto<input class="field-input" name="concept" maxlength="255" value="{{ old('concept') }}" required></label>
                <label class="field-label">Referencia (opcional)<input class="field-input" name="reference" maxlength="100" value="{{ old('reference') }}"></label>
                <div class="md:col-span-2 xl:col-span-5"><button class="button-primary" type="submit">Guardar movimiento</button></div>
            </form>
        </section>
    @endcan
@endif
@endsection
