@extends('layouts.app')
@section('content')
<div class="mb-6">
    <a class="text-sm text-amber-800 hover:underline" href="{{ route('cash-sessions.show', $session) }}">← Reporte diario</a>
    <h1 class="page-title mt-2">Nuevo recibo</h1>
    <p class="mt-2 text-sm text-stone-600">Recibo interno, no es factura fiscal. Al confirmarlo, su importe efectivamente pagado o recibido se registrará en caja dentro de la misma transacción.</p>
</div>

<section class="form-card max-w-4xl">
    <div class="grid gap-3 rounded-xl bg-stone-50 p-4 text-sm md:grid-cols-2">
        <p><strong>Sucursal:</strong> {{ $session->branch_name_snapshot }} ({{ $session->branch_code_snapshot }})</p>
        <p><strong>Responsable:</strong> {{ $session->user->name }}</p>
        <p><strong>Caja:</strong> {{ $session->cash_drawer_name_snapshot }}</p>
        <p><strong>Jornada:</strong> {{ $session->work_date->format('d/m/Y') }} · {{ $session->uuid }}</p>
    </div>
    <div class="pending-note">Peso × precio por gramo no se usa para calcular el importe. Los pagos acumulados y otros campos derivados quedan pendientes de definición.</div>
    <form method="post" action="{{ route('cash-receipts.store', $session) }}" class="grid gap-5 md:grid-cols-2">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <label class="field-label">Tipo de operación
            <select class="field-input" name="operation_type" required>
                <option value="sale" @selected(old('operation_type') === 'sale')>Venta · ingreso a caja</option>
                <option value="purchase" @selected(old('operation_type', 'purchase') === 'purchase')>Compra · egreso de caja</option>
            </select>
        </label>
        <label class="field-label">Moneda
            <select class="field-input" name="currency_code" required>
                @foreach($currencies as $balance)
                    <option value="{{ $balance->currency_code }}" @selected(old('currency_code', $balance->currency_code === 'BOB' ? 'BOB' : null) === $balance->currency_code)>{{ $balance->currency_code }} — {{ $balance->currency->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field-label">Peso total del material (gramos)
            <input class="field-input" type="number" name="weight_total" min="0.000001" max="999999999999.999999" step="0.000001" value="{{ old('weight_total') }}" required>
        </label>
        <label class="field-label">Precio por gramo
            <input class="field-input" type="number" name="price_per_gram" min="0.000001" max="999999999999.999999" step="0.000001" value="{{ old('price_per_gram') }}" required>
        </label>
        <label class="field-label">Cancelado total · importe efectivamente pagado/recibido
            <input class="field-input" type="number" name="cancelled_total" min="0.01" max="9999999999999999.99" step="0.01" value="{{ old('cancelled_total') }}" required>
        </label>
        <label class="field-label">Ley del oro (%) · lectura de máquina
            <input class="field-input" type="number" name="gold_purity" min="0" max="100" step="0.000001" value="{{ old('gold_purity') }}" required>
        </label>
        <div class="md:col-span-2 flex flex-wrap gap-3">
            <button class="button-primary" type="submit">Confirmar recibo y movimiento de caja</button>
            <a class="button-secondary" href="{{ route('cash-sessions.show', $session) }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
