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
        <label class="field-label">Cliente
            <input class="field-input" name="customer_name" maxlength="160" value="{{ old('customer_name') }}" required>
        </label>
        <label class="field-label">Procedencia
            <input class="field-input" name="origin" maxlength="160" value="{{ old('origin') }}" required>
        </label>
        <label class="field-label">Peso (gramos)
            <input class="field-input" id="weight" type="text" inputmode="decimal" data-format-number="6" name="weight_total" value="{{ old('weight_total') }}" required>
        </label>
        <label class="field-label">Ley de máquina (%)
            <input class="field-input" type="text" inputmode="decimal" data-format-number="6" name="gold_purity" value="{{ old('gold_purity') }}" required>
        </label>
        <label class="field-label">Precio por gramo (Bs)
            <input class="field-input" id="price" type="text" inputmode="decimal" data-format-number="6" name="price_per_gram" value="{{ old('price_per_gram') }}" required>
        </label>
        <label class="field-label">Pago inicial o anticipo (Bs)
            <input class="field-input" id="initial-payment" type="text" inputmode="decimal" data-format-number="2" name="initial_payment_amount" value="{{ old('initial_payment_amount') }}">
            <span class="field-help">Si pagas todo ahora, déjalo vacío. Para pagar en cuotas, escribe cuánto entregas hoy.</span>
        </label>
        <div class="rounded-xl bg-amber-50 p-4">
            <p class="text-sm text-stone-600">Subtotal calculado · Bs</p>
            <p id="subtotal-preview" class="text-2xl font-semibold">0,00</p>
            <p class="mt-2 text-sm">Pago inicial: Bs <span id="initial-preview">0,00</span></p>
            <p class="font-semibold">Saldo pendiente: Bs <span id="remaining-preview">0,00</span></p>
        </div>
        <div class="md:col-span-2 flex flex-wrap gap-3">
            <button class="button-primary" type="submit">Confirmar compra y registrar egreso</button>
            <a class="button-secondary" href="{{ route('cash-sessions.show', $session) }}">Cancelar</a>
        </div>
    </form>
</section>
<script>
    const weight = document.getElementById('weight');
    const price = document.getElementById('price');
    const initialPayment = document.getElementById('initial-payment');
    const subtotal = document.getElementById('subtotal-preview');
    const initialPreview = document.getElementById('initial-preview');
    const remainingPreview = document.getElementById('remaining-preview');
    const parseNumber = (value) => {
        const normalized = value.trim().includes(',')
            ? value.trim().replace(/\s/g, '').replace(/\./g, '').replace(',', '.')
            : value.trim().replace(/\s/g, '');
        return /^\d*(?:\.\d*)?$/.test(normalized) ? normalized : '';
    };
    const updatePreview = () => {
        const weightValue = parseNumber(weight.value);
        const priceValue = parseNumber(price.value);
        const amount = (Number(weightValue) || 0) * (Number(priceValue) || 0);
        const formatted = new Intl.NumberFormat('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(amount);
        const enteredPayment = parseNumber(initialPayment.value);
        const paymentAmount = enteredPayment === '' ? amount : Math.max(0, Number(enteredPayment) || 0);
        const formattedPayment = new Intl.NumberFormat('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(paymentAmount);
        const formattedRemaining = new Intl.NumberFormat('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(Math.max(0, amount - paymentAmount));
        subtotal.textContent = formatted;
        initialPreview.textContent = formattedPayment;
        remainingPreview.textContent = formattedRemaining;
    };
    weight.addEventListener('input', updatePreview);
    price.addEventListener('input', updatePreview);
    initialPayment.addEventListener('input', updatePreview);
    updatePreview();
</script>
@endsection
