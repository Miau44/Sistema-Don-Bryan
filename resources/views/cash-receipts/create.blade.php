@extends('layouts.app')
@section('content')
<div class="mb-6">
    <a class="button-secondary mb-3 gap-2" href="{{ route('cash-sessions.show', $session) }}"><span aria-hidden="true">←</span><span>Reporte diario</span></a>
    <h1 class="page-title mt-2">{{ $editing ?? false ? 'Editar recibo '.$receipt->identifier->code : 'Nueva compra de oro' }}</h1>
    <p class="mt-2 text-sm text-stone-600">{{ ($editing ?? false) ? 'Modifica los datos de cada barra, el cliente o el pago. El motivo de la edición quedará registrado.' : 'Registra una o varias barras en un solo recibo. El subtotal de cada barra se calcula como peso × precio por gramo; la ley se conserva como dato informativo.' }}</p>
</div>

<section class="form-card cash-receipt-card cash-receipt-page w-full">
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

    <form method="post" action="{{ ($editing ?? false) ? route('cash-receipts.update', [$session, $receipt]) : route('cash-receipts.store', $session) }}" class="cash-receipt-form mt-5 grid gap-5" data-cash-receipt-form data-editing="{{ ($editing ?? false) ? 'true' : 'false' }}" data-anonymous-customer="{{ ($anonymousReceipt ?? false) ? 'true' : 'false' }}" data-paid-cents="{{ $paidAmountCents ?? '0' }}" data-adjustment-cents="{{ $manualAdjustmentCents ?? '0' }}" data-original-subtotal-cents="{{ $originalSubtotalCents ?? '0' }}" data-cash-available-cents="{{ $cashAvailableCents ?? '0' }}" data-status-url="{{ route('cash-sessions.status', $session) }}">
        @csrf
        @if($editing ?? false) @method('PUT') @endif
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <script type="application/json" data-initial-items>@json($items)</script>
        @if($editing ?? false)<script type="application/json" data-receipt-distribution>@json($distributionPayments ?? [])</script>@endif
        @foreach(['cash_receipt', 'cash_session', 'amount'] as $errorField)
            @error($errorField)<p class="rounded-lg bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ $message }}</p>@enderror
        @endforeach

        @if($editing ?? false)
            <input type="hidden" name="customer_mode" value="{{ ($anonymousReceipt ?? false) ? 'occasional' : 'registered' }}">
            @if($anonymousReceipt ?? false)
                <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-950">Este recibo pertenece a una compra ocasional y no está asociado a un perfil de cliente.</div>
            @endif
        @else
            <fieldset class="grid gap-3 sm:grid-cols-2" aria-label="Tipo de compra">
                <legend class="field-label mb-2">¿Registrar esta compra con un cliente?</legend>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="customer_mode" value="registered" @checked(old('customer_mode', 'registered') === 'registered') required>
                    <span><strong class="block">Usar cliente registrado</strong><span class="text-sm text-stone-600">Selecciona un cliente existente o registra uno nuevo.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white p-4 font-normal">
                    <input class="mt-1" type="radio" name="customer_mode" value="occasional" @checked(old('customer_mode') === 'occasional') required>
                    <span><strong class="block">Compra ocasional sin cliente</strong><span class="text-sm text-stone-600">Guarda el nombre en el recibo sin crear un perfil de cliente.</span></span>
                </label>
            </fieldset>
            <section class="rounded-xl border border-stone-200 p-4" data-occasional-customer hidden>
                <label class="field-label">Nombre del cliente
                    <input class="field-input mt-1" type="text" name="customer_name" value="{{ old('customer_name') }}" maxlength="160" autocomplete="name" data-occasional-name disabled>
                    <span class="field-help">El nombre aparecerá en el recibo y los reportes. No se creará un perfil en Clientes.</span>
                    @error('customer_name')<span class="mt-2 block text-sm text-rose-700">{{ $message }}</span>@enderror
                </label>
            </section>
        @endif

        <section class="rounded-xl border border-stone-200 p-4 sm:p-5" data-client-picker data-search-url="{{ route('clients.search') }}" data-session-id="{{ $session->id }}" data-show-client-details="{{ auth()->user()->can('clientes.ver') ? 'true' : 'false' }}" aria-labelledby="client-picker-title" @if(($anonymousReceipt ?? false) || (!($editing ?? false) && old('customer_mode') === 'occasional')) hidden @endif>
            <div class="flex flex-wrap items-end justify-between gap-3"><label class="field-label min-w-56 flex-1" id="client-picker-title">Buscar cliente por nombre, CI o celular<input class="field-input" type="search" data-client-search autocomplete="off" placeholder="Escribe para buscar"></label><button class="button-secondary" type="button" data-open-client-modal>+ Nuevo cliente</button></div>
            <input type="hidden" name="client_id" value="{{ old('client_id', $selectedClient?->id) }}" data-client-id>
            <input type="hidden" value="{{ $selectedClient?->fullName() ?? old('customer_name') }}" data-client-name>
            <script type="application/json" data-selected-client>@json($selectedClientPayload)</script>
            <ul class="mt-3 grid gap-2" data-client-results aria-live="polite"><li class="text-sm text-stone-500">Escribe al menos dos caracteres para buscar.</li></ul>
            <div class="selected-client-card mt-3 rounded-lg border p-4" data-selected-client-card hidden></div>
            <p class="mt-2 text-sm text-rose-700" data-client-selection-error role="alert" hidden>Selecciona un cliente activo antes de confirmar la compra.</p>
        </section>

        <label class="field-label">Procedencia del material (esta compra)
            <input class="field-input mt-1" type="text" name="material_origin" value="{{ old('material_origin', $receipt->material_origin ?? '') }}" maxlength="160" autocomplete="off" required>
            <span class="field-help">Indica de dónde proviene el oro adquirido. Este dato se guarda en este recibo, no en el perfil del cliente.</span>
            @error('material_origin')<span class="mt-2 block text-sm text-rose-700">{{ $message }}</span>@enderror
        </label>

        <section class="rounded-xl border border-stone-200 p-4" aria-labelledby="item-entry-title">
            <h2 id="item-entry-title" class="text-lg font-semibold">Barra de oro</h2>
            <div class="mt-4 grid min-w-0 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="field-label">Tipo de material
                        <select class="field-input" id="material"><option value="">Seleccionar material</option>@foreach(\App\Models\CashReceiptItem::MATERIALS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                    </label>
                    <label class="field-label">Peso registrado (gramos)
                    <input class="field-input" id="weight" type="text" inputmode="decimal" data-format-number="6" autocomplete="off">
                </label>
                <label class="field-label">Ley de máquina (%)
                    <input class="field-input" id="purity" type="text" inputmode="decimal" data-format-number="6" autocomplete="off">
                </label>
                <label class="field-label">Precio por gramo (Bs)
                    <input class="field-input" id="price" type="text" inputmode="numeric" data-format-number="0" autocomplete="off">
                </label>
            </div>
            <p class="mt-3 text-sm text-stone-600">Subtotal de la barra: <strong>Bs <span id="item-subtotal-preview">0</span></strong></p>
            <button class="button-secondary mt-3" type="button" data-add-receipt-item>Guardar barra y agregar otra</button>
            <p class="mt-2 text-sm text-rose-700" data-item-error role="alert" hidden></p>
        </section>

        <section aria-labelledby="items-list-title">
            <h2 id="items-list-title" class="text-lg font-semibold">Barras del recibo</h2>
            <div class="mt-3 min-w-0 max-w-full">
                <table class="report-table cash-receipt-table">
                    <thead><tr><th>Barra</th><th>Material</th><th>Peso (g)</th><th>Ley (%)</th><th>Precio por gramo (Bs)</th><th>Subtotal (Bs)</th><th>Acciones</th></tr></thead>
                    <tbody data-cash-receipt-items>
                        @forelse($items as $index => $item)
                            @php
                                $material = $item['material'] ?? '';
                                $weight = (string) ($item['weight_grams'] ?? '0');
                                $purity = (string) ($item['gold_purity'] ?? '0');
                                $price = (string) ($item['price_per_gram'] ?? '0');
                                $subtotal = isset($item['subtotal']) ? (string) $item['subtotal'] : null;
                            @endphp
                            <tr>
                                <td data-label="Barra">{{ $index + 1 }}</td>
                                <td data-label="Material">{{ \App\Models\CashReceiptItem::MATERIALS[$material] ?? 'No registrado' }}</td>
                                <td data-label="Peso (g)">{{ \App\Services\MoneyAmount::localizedDecimal($weight, 2, 6) }}</td>
                                <td data-label="Ley (%)">{{ \App\Services\MoneyAmount::localizedDecimal($purity, 0, 6) }}</td>
                                <td data-label="Precio por gramo (Bs)">{{ \App\Services\MoneyAmount::localizedDecimal($price, 0, 6) }}</td>
                                <td data-label="Subtotal (Bs)">{{ $subtotal !== null ? \App\Services\MoneyAmount::localized($subtotal) : '—' }}</td>
                                <td class="item-actions" data-label="Acciones">
                                    <button class="mr-3 text-orange-700 underline" type="button" data-item-action="edit" data-item-index="{{ $index }}">Editar</button>
                                    <button class="text-rose-700 underline" type="button" data-item-action="delete" data-item-index="{{ $index }}">Eliminar</button>
                                </td>
                            </tr>
                        @empty
                            <tr data-empty-items><td colspan="7" class="empty-cell" data-empty-cell>Aún no hay barras agregadas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
            <div data-cash-receipt-item-inputs></div>

        @if($editing ?? false)
            <section class="rounded-xl border border-amber-200 bg-amber-50 p-4" data-financial-confirmation hidden>
                <h2 class="text-lg font-semibold text-amber-950">Confirmar corrección del importe</h2>
                <p class="mt-2 text-sm text-amber-950">El importe corregido debe coincidir con todo el dinero que realmente se entregó al cliente. Se rectificarán los pagos de caja y sus egresos originales que correspondan; no se registrarán entregas nuevas.</p>
                <label class="mt-3 flex items-start gap-3 text-sm font-medium text-amber-950">
                    <input class="mt-1" type="checkbox" name="financial_confirmation" value="1" data-financial-confirmation-checkbox @checked(old('financial_confirmation') === '1')>
                    <span>Confirmo que el importe corregido corresponde al dinero realmente entregado al cliente.</span>
                </label>
                @error('financial_confirmation')<p class="mt-2 text-sm text-rose-700" role="alert">{{ $message }}</p>@enderror
                <div class="mt-4 rounded-lg border border-amber-300 bg-white p-3" data-payment-distribution hidden>
                    <h3 class="font-semibold text-amber-950">Distribución de pagos de caja</h3>
                    <p class="mt-1 text-sm text-amber-900">Revisa cuánto queda en cada comprobante después de corregir. Los abonos de esta jornada se pueden rectificar si el recibo no tuvo pago inicial; los pagos directos de Gerencia y los abonos de otras jornadas se conservan.</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="report-table min-w-full text-sm">
                            <thead><tr><th>Pago</th><th>Importe actual</th><th>Importe corregido</th><th>Estado</th></tr></thead>
                            <tbody data-payment-distribution-rows></tbody>
                        </table>
                    </div>
                    <label class="mt-3 flex items-start gap-3 text-sm font-medium text-amber-950" data-distribution-confirmation-label hidden>
                        <input class="mt-1" type="checkbox" name="distribution_confirmation" value="1" data-distribution-confirmation-checkbox @checked(old('distribution_confirmation') === '1')>
                        <span>Confirmo esta distribución de importes entre los pagos y egresos originales mostrados.</span>
                    </label>
                    @error('distribution_confirmation')<p class="mt-2 text-sm text-rose-700" role="alert">{{ $message }}</p>@enderror
                    <p class="mt-2 text-sm font-semibold text-rose-800" data-distribution-error role="alert" hidden></p>
                </div>
                <p class="mt-3 text-sm text-amber-950">Solo se rectifican pagos que coincidan con su egreso y con el historial. Si el recibo no tuvo pago inicial, los abonos de esta jornada pueden corregirse; los pagos directos de Gerencia y los abonos de otras jornadas quedan protegidos. Una fila que quede en Bs 0 conserva su comprobante y movimiento original.</p>
            </section>
        @else
            <fieldset class="field-label cash-receipt-payment">
                <legend>¿Cuánto dinero entregarás al cliente?</legend>
                <p class="mb-3 text-sm font-normal text-stone-600">Elige una opción. La compra se registra por el valor total de todas sus barras.</p>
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
                    <input class="field-input mt-1" id="initial-payment" type="text" inputmode="numeric" data-format-number="0" name="initial_payment_amount" value="{{ old('initial_payment_amount') }}" disabled>
                    <span class="field-help">Ingresa el importe en bolivianos enteros.</span>
                    <span id="initial-payment-error" class="mt-2 block text-sm text-rose-700" role="alert" hidden></span>
                    @error('initial_payment_amount')<span class="mt-2 block text-sm text-rose-700">{{ $message }}</span>@enderror
                </label>
            </fieldset>
        @endif

        @if($editing ?? false)
            <label class="field-label">Motivo de la edición
                <textarea class="field-input mt-1 min-h-24" name="reason" minlength="5" maxlength="2000" required>{{ old('reason') }}</textarea>
                <span class="field-help">La explicación, fecha, hora y montos quedarán guardados en el historial del recibo.</span>
                @error('reason')<span class="mt-2 block text-sm text-rose-700">{{ $message }}</span>@enderror
            </label>
        @endif

        <section class="cash-receipt-summary grid min-w-0 gap-3 rounded-xl border border-orange-200 bg-orange-50 p-4 sm:grid-cols-2 lg:grid-cols-3" aria-live="polite">
            <p>Número de barras: <strong data-total-item-count>0</strong></p>
            <p>Peso total acumulado: <strong><span data-total-weight>0,00</span> g</strong></p>
            <p>{{ ($editing ?? false) ? 'Importe corregido' : 'Valor total de la compra' }}: <strong>Bs <span id="subtotal-preview">0</span></strong></p>
            <p>Dinero disponible en caja: <strong>Bs <span data-cash-available>{{ \App\Services\MoneyAmount::localized($cashAvailable) }}</span></strong></p>
            @if($editing ?? false)
                <p>Importe anterior: <strong>Bs <span data-original-receipt-total>{{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</span></strong></p>
                <p>Diferencia: <strong>Bs <span data-receipt-correction-delta>0</span></strong></p>
                <p>Efecto en caja: <strong data-cash-correction-effect>Sin cambio</strong></p>
                <p>Saldo teórico después de corregir: <strong>Bs <span data-cash-correction-balance>{{ \App\Services\MoneyAmount::localized($cashAvailable) }}</span></strong></p>
            @else
                <p>Pago inicial: <strong>Bs <span id="initial-preview">0</span></strong></p>
                <p>Saldo pendiente: <strong>Bs <span id="remaining-preview">0</span></strong></p>
            @endif
        </section>

        <div class="flex flex-wrap gap-3">
            <button class="button-primary" type="submit">{{ ($editing ?? false) ? 'Guardar cambios del recibo' : 'Confirmar compra y dinero entregado' }}</button>
            <a class="button-secondary" href="{{ route('cash-sessions.show', $session) }}">Cancelar</a>
        </div>
    </form>
</section>
<dialog class="client-new-dialog" data-new-client-dialog aria-labelledby="new-client-title">
    <form class="client-dialog-form" data-new-client-form data-store-url="{{ route('clients.store') }}" data-session-id="{{ $session->id }}">
        <div class="client-dialog-header"><div><p class="eyebrow">Directorio comercial</p><h2 id="new-client-title" class="mt-1 text-xl font-bold text-brand-navy">Registrar cliente</h2></div><button class="rounded-lg px-2 text-2xl text-stone-500 hover:bg-stone-100" type="button" aria-label="Cerrar" data-close-client-modal>&times;</button></div>
        <p class="client-dialog-intro">La compra que ya estás llenando se conserva mientras registras al cliente.</p>
        <div class="client-dialog-fields grid gap-4 sm:grid-cols-2">
            <label class="field-label">Nombres<input class="field-input" name="given_names" maxlength="150" required></label>
            <label class="field-label">Apellido paterno<input class="field-input" name="paternal_surname" maxlength="100" required></label>
            <label class="field-label">Apellido materno<input class="field-input" name="maternal_surname" maxlength="100" required></label>
            <label class="field-label">Carnet de identidad (CI) <span class="font-normal text-stone-400">(opcional)</span><input class="field-input" name="ci" maxlength="60" data-new-client-ci autocomplete="off"></label>
            <label class="field-label">Número de celular<input class="field-input" name="phone" maxlength="40" inputmode="tel" required></label>
            <label class="field-label">Departamento<select class="field-input" name="department" required><option value="">Seleccionar</option>@foreach($departments as $department)<option value="{{ $department }}">{{ $department }}</option>@endforeach</select></label>
            <label class="field-label">Municipio o localidad<input class="field-input" name="municipality" maxlength="120" required></label>
            <label class="field-label">Cooperativa o asociación <span class="font-normal text-stone-400">(opcional)</span><input class="field-input" name="association" maxlength="160"></label>
            <label class="field-label">Actividad<select class="field-input" name="activity" required><option value="">Seleccionar</option>@foreach(\App\Models\Client::ACTIVITIES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
            <label class="field-label">Merma de referencia <span class="font-normal text-stone-400">(opcional)</span><input class="field-input" name="merma_reference" maxlength="40" placeholder="Ej.: 0,5 g o 2 %"><span class="field-help">Dato informativo del perfil; no se aplica automáticamente a la compra.</span></label>
            <label class="field-label">Tipo de material de referencia <span class="font-normal text-stone-400">(opcional)</span><select class="field-input" name="material_reference"><option value="">Sin referencia</option>@foreach(\App\Models\CashReceiptItem::MATERIALS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
            <label class="field-label sm:col-span-2">Observaciones <span class="font-normal text-stone-400">(opcional)</span><textarea class="field-input min-h-20" name="observations" maxlength="4000"></textarea></label>
        </div>
        <div class="client-dialog-footer">
            <p class="text-sm text-rose-700" data-new-client-error role="alert" hidden></p>
            <div class="flex flex-wrap justify-end gap-3"><button class="button-secondary" type="button" data-close-client-modal>Cancelar</button><button class="button-primary" type="submit">Guardar y seleccionar</button></div>
        </div>
    </form>
</dialog>
@endsection
