@extends('layouts.app')
@section('content')
<div class="mb-6">
    <a class="text-sm text-orange-700 hover:underline" href="{{ route('cash-sessions.show', $session) }}">← Reporte diario</a>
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
    <form method="post" action="{{ route('cash-receipts.store', $session) }}" class="mt-5 grid gap-5 md:grid-cols-2" data-cash-receipt-form>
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
        <fieldset class="field-label md:col-span-2">
            <legend>¿Cuánto dinero entregaste al cliente?</legend>
            <p class="mb-3 text-sm font-normal text-stone-600">Elige una opción. La compra se registrará por su valor completo.</p>
            <div class="grid gap-3 md:grid-cols-3">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="payment_option" value="full" @checked(old('payment_option') === 'full') required>
                    <span><strong class="block">Pagar toda la compra</strong><span class="text-sm text-stone-600">Entregarás el valor completo ahora.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="payment_option" value="partial" @checked(old('payment_option') === 'partial') required>
                    <span><strong class="block">Entregar solamente una parte</strong><span class="text-sm text-stone-600">Indica cuánto entregarás ahora.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="payment_option" value="none" @checked(old('payment_option') === 'none') required>
                    <span><strong class="block">Registrar la compra sin pagar todavía</strong><span class="text-sm text-stone-600">El pago quedará pendiente.</span></span>
                </label>
            </div>
            <p id="payment-option-hint" class="mt-2 text-sm font-medium text-orange-700">Selecciona cómo pagarás esta compra.</p>
            @error('payment_option')<span class="mt-2 block text-sm text-rose-700">{{ $message }}</span>@enderror
            <label class="mt-4 block max-w-sm" data-partial-payment-field hidden>Importe que entregarás hoy (Bs)
                <input class="field-input mt-1" id="initial-payment" type="text" inputmode="decimal" data-format-number="2" name="initial_payment_amount" value="{{ old('initial_payment_amount') }}" disabled>
                <span class="field-help">Punto para miles y coma para centavos.</span>
                <span id="initial-payment-error" class="mt-2 block text-sm text-rose-700" role="alert" hidden></span>
                @error('initial_payment_amount')<span class="mt-2 block text-sm text-rose-700">{{ $message }}</span>@enderror
            </label>
        </fieldset>
        <div class="rounded-xl border border-orange-200 bg-orange-50 p-4 md:col-span-2">
            <p class="text-sm text-stone-600">Subtotal calculado · Bs</p>
            <p id="subtotal-preview" class="text-2xl font-semibold">0,00</p>
            <p class="mt-2 text-sm">Dinero que entregarás hoy: Bs <span id="initial-preview">0,00</span></p>
            <p class="font-semibold">Falta pagar: Bs <span id="remaining-preview">0,00</span></p>
        </div>
        <div class="md:col-span-2 flex flex-wrap gap-3">
            <button class="button-primary" type="submit">Confirmar compra y dinero entregado</button>
            <a class="button-secondary" href="{{ route('cash-sessions.show', $session) }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
