@extends('layouts.app')
@section('content')
<div class="mb-6">
    <a class="text-sm text-amber-800 hover:underline" href="{{ route('cash-sessions.show', $session) }}">← Reporte diario</a>
    <h1 class="page-title mt-2">Compra de oro</h1>
    <p class="mt-2 text-sm text-stone-600">Solo BOB. El subtotal se calcula en el servidor como peso × precio por gramo; la ley se registra como dato informativo. Recibo interno, no fiscal.</p>
</div>
<section class="form-card max-w-4xl">
    <div class="grid gap-3 rounded-xl bg-stone-50 p-4 text-sm md:grid-cols-2">
        <p><strong>Sucursal:</strong> {{ $session->branch_name_snapshot }} ({{ $session->branch_code_snapshot }})</p>
        <p><strong>Responsable:</strong> {{ $session->user->name }}</p>
        <p><strong>Caja:</strong> {{ $session->cash_drawer_name_snapshot }}</p>
        <p><strong>Jornada:</strong> {{ $session->work_date->format('d/m/Y') }} · {{ $session->uuid }}</p>
    </div>
    <form method="post" action="{{ route('cash-receipts.store', $session) }}" class="mt-5 grid gap-5 md:grid-cols-2">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <input type="hidden" name="advance_amount" value="0.00">
        <label class="field-label">Cliente
            <input class="field-input" name="customer_name" maxlength="160" value="{{ old('customer_name') }}" required>
        </label>
        <label class="field-label">Procedencia
            <input class="field-input" name="origin" maxlength="160" value="{{ old('origin') }}" required>
        </label>
        <label class="field-label">Peso (gramos)
            <input class="field-input" id="weight" type="number" name="weight_total" min="0.000001" step="0.000001" value="{{ old('weight_total') }}" required>
        </label>
        <label class="field-label">Ley de máquina (%)
            <input class="field-input" type="number" name="gold_purity" min="0" max="100" step="0.000001" value="{{ old('gold_purity') }}" required>
        </label>
        <label class="field-label">Precio por gramo (Bs)
            <input class="field-input" id="price" type="number" name="price_per_gram" min="0.000001" step="0.000001" value="{{ old('price_per_gram') }}" required>
        </label>
        <div class="rounded-xl bg-amber-50 p-4">
            <p class="text-sm text-stone-600">Subtotal calculado · Bs</p>
            <p id="subtotal-preview" class="text-2xl font-semibold">0,00</p>
            <p class="mt-2 text-sm">Anticipo: Bs 0,00</p>
            <p class="font-semibold">Total por pagar: Bs <span id="total-preview">0,00</span></p>
        </div>
        <p class="field-help md:col-span-2">El anticipo solo se habilitará cuando exista un pago previo registrado y conciliable; por ahora no se aceptan anticipos.</p>
        <div class="md:col-span-2 flex flex-wrap gap-3">
            <button class="button-primary" type="submit">Confirmar compra y registrar egreso</button>
            <a class="button-secondary" href="{{ route('cash-sessions.show', $session) }}">Cancelar</a>
        </div>
    </form>
</section>
<script>
    const weight = document.getElementById('weight');
    const price = document.getElementById('price');
    const subtotal = document.getElementById('subtotal-preview');
    const total = document.getElementById('total-preview');
    const updatePreview = () => {
        const amount = (Number(weight.value) || 0) * (Number(price.value) || 0);
        const formatted = new Intl.NumberFormat('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(amount);
        subtotal.textContent = formatted;
        total.textContent = formatted;
    };
    weight.addEventListener('input', updatePreview);
    price.addEventListener('input', updatePreview);
    updatePreview();
</script>
@endsection
