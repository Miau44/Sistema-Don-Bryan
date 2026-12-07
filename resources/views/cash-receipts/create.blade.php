@extends('layouts.app')
@section('content')
<div class="mb-6">
    <a class="text-sm text-orange-700 hover:underline" href="{{ route('cash-sessions.show', $session) }}">← Reporte diario</a>
    <h1 class="page-title mt-2">Nueva compra de oro</h1>
    <p class="mt-2 text-sm text-stone-600">Registra una o varias partidas en un solo recibo. El subtotal de cada ítem se calcula como peso × precio por gramo; la ley se conserva como dato informativo.</p>
</div>

<section class="form-card cash-receipt-card max-w-5xl">
    <div class="mb-5 rounded-2xl border border-emerald-800 bg-emerald-950 px-6 py-5 text-white shadow-lg" aria-live="polite">
        <p class="text-sm font-bold tracking-[0.14em] text-emerald-100">DINERO DISPONIBLE EN CAJA</p>
        <p class="mt-1 text-4xl font-extrabold tabular-nums sm:text-5xl">Bs <span data-cash-available>{{ \App\Services\MoneyAmount::localized($cashAvailable) }}</span></p>
        <p class="mt-2 text-sm text-emerald-100">Saldo de {{ $session->cash_drawer_name_snapshot }} · {{ $session->work_date->format('d/m/Y') }}. La deuda pendiente con clientes se muestra por separado en el reporte diario.</p>
        <p class="mt-2 text-sm font-semibold text-amber-100" data-cash-balance-error role="alert" hidden></p>
    </div>

    <div class="grid gap-3 rounded-xl bg-stone-50 p-4 text-sm md:grid-cols-2">
        <p><strong>Sucursal:</strong> {{ $session->branch_name_snapshot }} ({{ $session->branch_code_snapshot }})</p>
        <p><strong>Trabajador:</strong> {{ $session->user->name }}</p>
        <p><strong>Caja:</strong> {{ $session->cash_drawer_name_snapshot }}</p>
        <p><strong>Jornada:</strong> {{ $session->work_date->format('d/m/Y') }}</p>
    </div>

    <form method="post" action="{{ route('cash-receipts.store', $session) }}" class="cash-receipt-form mt-5 grid gap-5" data-cash-receipt-form data-status-url="{{ route('cash-sessions.status', $session) }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <script type="application/json" data-initial-items>@json($items)</script>

        <div class="grid min-w-0 gap-5 md:grid-cols-2">
            <label class="field-label">Cliente
                <input class="field-input" name="customer_name" maxlength="160" value="{{ old('customer_name') }}" required>
            </label>
            <label class="field-label">Procedencia
                <input class="field-input" name="origin" maxlength="160" value="{{ old('origin') }}" required>
            </label>
        </div>

        <section class="rounded-xl border border-stone-200 p-4" aria-labelledby="item-entry-title">
            <h2 id="item-entry-title" class="text-lg font-semibold">Partida de oro</h2>
            <div class="mt-4 grid min-w-0 gap-4 md:grid-cols-3">
                <label class="field-label">Peso (gramos)
                    <input class="field-input" id="weight" type="text" inputmode="decimal" data-format-number="6" autocomplete="off">
                </label>
                <label class="field-label">Ley de máquina (%)
                    <input class="field-input" id="purity" type="text" inputmode="decimal" data-format-number="6" autocomplete="off">
                </label>
                <label class="field-label">Precio por gramo (Bs)
                    <input class="field-input" id="price" type="text" inputmode="decimal" data-format-number="6" autocomplete="off">
                </label>
            </div>
            <p class="mt-3 text-sm text-stone-600">Subtotal del ítem: <strong>Bs <span id="item-subtotal-preview">0,00</span></strong></p>
            <button class="button-secondary mt-3" type="button" data-add-receipt-item>Guardar ítem y agregar otro</button>
            <p class="mt-2 text-sm text-rose-700" data-item-error role="alert" hidden></p>
        </section>

        <section aria-labelledby="items-list-title">
            <h2 id="items-list-title" class="text-lg font-semibold">Ítems del recibo</h2>
            <div class="mt-3 min-w-0 max-w-full overflow-x-auto">
                <table class="report-table cash-receipt-table">
                    <thead><tr><th>NR</th><th>Peso (g)</th><th>Ley (%)</th><th>Precio/g (Bs)</th><th>Subtotal (Bs)</th><th>Acciones</th></tr></thead>
                    <tbody data-cash-receipt-items>
                        <tr data-empty-items><td colspan="6" class="empty-cell">Aún no hay ítems agregados.</td></tr>
                    </tbody>
                </table>
            </div>
            <div data-cash-receipt-item-inputs></div>
        </section>

        <fieldset class="field-label cash-receipt-payment">
            <legend>¿Cuánto dinero entregarás al cliente?</legend>
            <p class="mb-3 text-sm font-normal text-stone-600">Elige una opción. La compra se registra por el valor total de todos sus ítems.</p>
            <div class="grid min-w-0 gap-3 md:grid-cols-3">
                <label class="flex min-w-0 cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="payment_option" value="full" @checked(old('payment_option') === 'full') required>
                    <span class="min-w-0 break-words"><strong class="block">Pagar toda la compra</strong><span class="text-sm text-stone-600">Entregarás el valor completo ahora.</span></span>
                </label>
                <label class="flex min-w-0 cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="payment_option" value="partial" @checked(old('payment_option') === 'partial') required>
                    <span class="min-w-0 break-words"><strong class="block">Entregar solamente una parte</strong><span class="text-sm text-stone-600">Indica cuánto entregarás ahora.</span></span>
                </label>
                <label class="flex min-w-0 cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="payment_option" value="none" @checked(old('payment_option') === 'none') required>
                    <span class="min-w-0 break-words"><strong class="block">Registrar la compra sin pagar todavía</strong><span class="text-sm text-stone-600">El pago quedará pendiente.</span></span>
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

        <section class="cash-receipt-summary grid min-w-0 gap-3 rounded-xl border border-orange-200 bg-orange-50 p-4 sm:grid-cols-2 lg:grid-cols-3" aria-live="polite">
            <p>Número de ítems: <strong data-total-item-count>0</strong></p>
            <p>Peso total acumulado: <strong><span data-total-weight>0,00</span> g</strong></p>
            <p>Valor total de la compra: <strong>Bs <span id="subtotal-preview">0,00</span></strong></p>
            <p>Dinero disponible en caja: <strong>Bs <span data-cash-available>{{ \App\Services\MoneyAmount::localized($cashAvailable) }}</span></strong></p>
            <p>Pago inicial: <strong>Bs <span id="initial-preview">0,00</span></strong></p>
            <p>Saldo pendiente: <strong>Bs <span id="remaining-preview">0,00</span></strong></p>
        </section>

        <div class="flex flex-wrap gap-3">
            <button class="button-primary" type="submit">Confirmar compra y dinero entregado</button>
            <a class="button-secondary" href="{{ route('cash-sessions.show', $session) }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
