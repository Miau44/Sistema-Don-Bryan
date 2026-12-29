<div class="report-heading">
    <div><p class="report-kicker">Reporte diario · bolivianos</p><h1>{{ $session->branch_name_snapshot }}</h1><p>{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }} · {{ $session->user->name }}</p></div>
    <div class="report-date"><strong>{{ $session->work_date->format('d/m/Y') }}</strong><span>{{ $session->opened_at->format('H:i') }} · America/La_Paz</span><span>{{ $session->status === 'open' ? 'Jornada abierta' : 'Jornada cerrada' }}</span></div>
</div>
@php($bob = $balances['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'])
@php($cashStatusColor = $cash_status === 'critical' ? 'critical' : ($cash_status === 'low' ? 'low' : 'sufficient'))
@php($bobCount = $session->counts->firstWhere('currency_code', 'BOB'))
<section class="report-section" data-cash-dashboard>
    @if($session->status === 'open')
        <h2>Caja en vivo</h2>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="currency-card"><span>Dinero disponible según caja · Bs</span><strong class="cash-available-value"><span data-cash-available class="cash-status-value cash-status-{{ $cashStatusColor }}">{{ \App\Services\MoneyAmount::localized($cash_real) }}</span><span data-cash-status-dot class="cash-status-dot cash-status-dot-{{ $cashStatusColor }}" aria-hidden="true"></span></strong><small data-cash-status class="cash-status-label cash-status-{{ $cashStatusColor }}">{{ $cash_status === 'critical' ? 'Requiere reposición' : ($cash_status === 'low' ? 'Saldo bajo' : 'Disponible') }}</small></article>
            <article class="currency-card"><span>Dinero que debemos a clientes · Bs</span><strong class="text-red-800" data-cash-pending>{{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }}</strong><small>{{ $pending_totals['count'] }} compra(s) pendiente(s)</small></article>
            <article class="currency-card"><span>Dinero que falta conseguir · Bs</span><strong class="{{ \App\Services\MoneyAmount::toCents($cash_to_get) > 0 ? 'text-red-800' : 'text-stone-900' }}" data-cash-to-get>{{ \App\Services\MoneyAmount::localized($cash_to_get) }}</strong></article>
            <article class="currency-card"><span>Total comprado hoy · Bs</span><strong data-purchased-today>{{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong><small>{{ count($bob_receipts) }} compra(s)</small></article>
        </div>
        <div class="mt-3 flex flex-wrap gap-x-8 gap-y-2 rounded-lg bg-stone-50 px-4 py-3 text-sm text-stone-700">
            <span>Saldo inicial: <strong data-opening-cash>Bs {{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong></span>
            <span>Pagos realizados hoy desde caja: <strong data-paid-today>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong></span>
        </div>
    @else
        <h2>Resumen del cierre</h2>
        <div class="grid gap-3 sm:grid-cols-3">
            <article class="currency-card"><span>Dinero que debería haber en caja</span><strong>Bs {{ \App\Services\MoneyAmount::localized($cash_theoretical) }}</strong><small>Saldo inicial + ingresos − egresos</small></article>
            <article class="currency-card"><span>Dinero contado al cerrar</span><strong>{{ $cash_counted !== null ? 'Bs '.\App\Services\MoneyAmount::localized($cash_counted) : 'Sin conteo registrado' }}</strong>@if($cash_count_rectification)<small>Conteo corregido con rectificación administrativa auditada.</small>@endif</article>
            @php($closeDifferenceCents = $cash_close_difference === null ? null : \App\Services\MoneyAmount::signedCents($cash_close_difference))
            <article class="currency-card"><span>Diferencia del cierre</span><strong class="{{ $closeDifferenceCents !== null && $closeDifferenceCents !== 0 ? 'text-red-800' : 'text-green-800' }}">{{ $cash_close_difference !== null ? 'Bs '.\App\Services\MoneyAmount::localized($cash_close_difference) : 'No calculable' }}</strong></article>
        </div>
        @if($session->close_observations)<p class="mt-3 rounded-lg bg-slate-50 p-3 text-sm"><strong>Observaciones del cierre:</strong> {{ $session->close_observations }}</p>@endif
    @endif
</section>

<section class="report-section">
    <h2>Operaciones y recibos</h2>
    <div class="overflow-x-auto"><table class="report-table">
        <thead><tr><th>Código</th><th>Cliente</th><th>Barra</th><th>Peso de barra (g)</th><th>Precio por gramo (Bs)</th><th>Subtotal de barra (Bs)</th><th>Ajuste acumulado (Bs)</th><th>Total recibo (Bs)</th><th>Fecha</th><th>Hora</th><th>Pago acumulado (g)</th><th>Pago acumulado (Bs)</th><th>Pagado (Bs)</th><th>Pendiente (Bs)</th><th>Ley de barra (%)</th><th>Estado</th></tr></thead>
        <tbody>
            @forelse($bob_receipts as $receipt)
                @php($receiptItems = $receipt->items->isNotEmpty() ? $receipt->items : collect([null]))
                @php($receiptItemCount = $receiptItems->count())
                @foreach($receiptItems as $itemIndex => $item)
                    @php($itemWeight = $item?->weight_grams ?? $receipt->weight_total)
                    @php($itemPurity = $item?->gold_purity ?? $receipt->gold_purity)
                    @php($itemPrice = $item?->price_per_gram ?? $receipt->price_per_gram)
                    @php($itemSubtotal = $item?->subtotal ?? $receipt_running[$receipt->id]['bar_subtotal'])
                    <tr>
                        @if($itemIndex === 0)
                            <td rowspan="{{ $receiptItemCount }}"><a class="font-semibold text-orange-700 underline" href="{{ route('cash-receipts.show', [$session, $receipt]) }}">{{ $receipt->identifier->code }}</a></td>
                            <td rowspan="{{ $receiptItemCount }}">{{ $receipt->customer_name ?? 'Histórico' }}</td>
                        @endif
                        <td>{{ $item ? $item->position : '1' }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedDecimal($itemWeight) }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($itemPrice, 0) }}</td>
                        <td>{{ \App\Services\MoneyAmount::localized($itemSubtotal) }}</td>
                        @if($itemIndex === 0)
                            <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['adjustment']) }}</td>
                            <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['subtotal']) }}</td>
                            <td rowspan="{{ $receiptItemCount }}">{{ $receipt->created_at->format('d/m/Y') }}</td>
                            <td rowspan="{{ $receiptItemCount }}">{{ $receipt->created_at->format('H:i') }}</td>
                            <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localizedDecimal($receipt_running[$receipt->id]['weight']) }}</td>
                            <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid_cumulative']) }}</td>
                            <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid']) }}</td>
                            <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['pending']) }}</td>
                        @endif
                        <td>{{ \App\Services\MoneyAmount::localizedDecimal($itemPurity) }}</td>
                        @if($itemIndex === 0)<td rowspan="{{ $receiptItemCount }}">{{ $receipt_running[$receipt->id]['payment_status'] }}</td>@endif
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="16" class="empty-cell">Sin recibos registrados en esta jornada.</td></tr>
            @endforelse
        </tbody>
        @if(count($bob_receipts))<tfoot><tr><th colspan="3">Totales del día</th><th>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</th><th></th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['bar_subtotal']) }}</th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['adjustments']) }}</th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</th><th colspan="5"></th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['pending']) }}</th><th>{{ $receipt_totals['average_purity'] !== null ? \App\Services\MoneyAmount::localizedDecimal($receipt_totals['average_purity']).' %' : '—' }}</th><th></th></tr></tfoot>@endif
    </table></div>
</section>

<section class="report-section">
    <h2>Ediciones de recibos</h2>
    <div class="overflow-x-auto"><table class="report-table receipt-edits-report-table" style="min-width: 1450px;">
        <thead><tr><th>Fecha y hora</th><th>Recibo / cliente</th><th>Responsable</th><th>Motivo</th><th>Total anterior (Bs)</th><th>Nuevo total (Bs)</th><th>Cambio total (Bs)</th><th>Monto agregado (Bs)</th><th>Pago adicional / movimiento</th></tr></thead>
        <tbody>
            @forelse($receipt_edits as $edit)
                @php($deltaCents = \App\Services\MoneyAmount::signedCents($edit->amount_delta))
                <tr>
                    <td>{{ $edit->edited_at->format('d/m/Y H:i:s') }}</td>
                    <td><a class="font-semibold text-orange-700 underline" href="{{ route('cash-receipts.show', [$session, $edit->receipt]) }}">{{ $edit->receipt->identifier->code }}</a><br>{{ $edit->receipt->customer_name ?? 'Sin nombre registrado' }}</td>
                    <td>{{ $edit->editedBy->name }}</td>
                    <td>{{ $edit->reason }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($edit->previous_subtotal) }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($edit->new_subtotal) }}</td>
                    <td>{{ $deltaCents > 0 ? '+' : '' }}Bs {{ \App\Services\MoneyAmount::localizedDecimal($edit->amount_delta, 2, 2) }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($edit->after_data['amount_added'] ?? '0.00') }}</td>
                    <td>
                        @if(isset($edit->after_data['financial_correction']))
                            @php($correction = $edit->after_data['financial_correction'])
                            @if(isset($correction['rectified_payments']))
                                @php($correctionDeltaCents = \App\Services\MoneyAmount::signedCents($correction['difference']))
                                @foreach($correction['rectified_payments'] as $paymentCorrection)
                                    {{ match ($paymentCorrection['payment_type'] ?? 'initial') { 'edit_adjustment' => 'Pago adicional', default => 'Pago inicial' } }}: Bs {{ \App\Services\MoneyAmount::localized($paymentCorrection['payment_amount_before']) }} → Bs {{ \App\Services\MoneyAmount::localized($paymentCorrection['payment_amount_after']) }}<br>
                                    Egreso original rectificado: Bs {{ \App\Services\MoneyAmount::localized($paymentCorrection['movement_amount_before']) }} → Bs {{ \App\Services\MoneyAmount::localized($paymentCorrection['movement_amount_after']) }} · MOV-{{ str_pad((string) $paymentCorrection['cash_movement_id'], 8, '0', STR_PAD_LEFT) }}<br>
                                @endforeach
                                {{ $correctionDeltaCents > 0 ? 'Disminuye caja' : 'Recupera saldo de caja' }} · Bs {{ \App\Services\MoneyAmount::localized($correction['difference']) }}
                            @else
                            @php($correctionDeltaCents = \App\Services\MoneyAmount::signedCents($correction['difference']))
                            Pago inicial: Bs {{ \App\Services\MoneyAmount::localized($correction['payment_amount_before']) }} → Bs {{ \App\Services\MoneyAmount::localized($correction['payment_amount_after']) }}<br>
                            Egreso original rectificado: Bs {{ \App\Services\MoneyAmount::localized($correction['movement_amount_before']) }} → Bs {{ \App\Services\MoneyAmount::localized($correction['movement_amount_after']) }}<br>
                            {{ $correctionDeltaCents > 0 ? 'Disminuye caja' : 'Recupera saldo de caja' }} · Bs {{ \App\Services\MoneyAmount::localized($correction['difference']) }}
                            <br><a class="font-semibold text-orange-700 underline" href="{{ route('cash-sessions.movements.show', [$session, $correction['cash_movement_id']]) }}">{{ 'MOV-'.str_pad((string) $correction['cash_movement_id'], 8, '0', STR_PAD_LEFT) }}</a>
                            @endif
                        @elseif(\App\Services\MoneyAmount::toCents($edit->additional_payment_amount) > 0)
                            Bs {{ \App\Services\MoneyAmount::localized($edit->additional_payment_amount) }} · Egreso
                            @if($edit->cashMovement)<br><a class="font-semibold text-orange-700 underline" href="{{ route('cash-sessions.movements.show', [$session, $edit->cashMovement]) }}">{{ 'MOV-'.str_pad((string) $edit->cashMovement->id, 8, '0', STR_PAD_LEFT) }}</a>@endif
                        @else
                            Sin pago en caja
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-cell">No se editaron recibos durante esta jornada.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

<section class="report-section">
    <h2>{{ $session->status === 'closed' ? 'Pendientes al cierre de esa jornada' : 'Control de pendientes' }}</h2>
    @if(!($isPdf ?? false))
        <nav class="mb-3 flex flex-wrap gap-2" aria-label="Filtrar compras por estado de pago">
            @foreach(['pending' => 'Pendientes', 'paid' => 'Pagados', 'all' => 'Todos'] as $value => $label)
                <a class="{{ ($payment_filter ?? 'pending') === $value ? 'button-primary' : 'button-secondary' }}" href="{{ route('cash-sessions.show', ['cashSession' => $session, 'payment_filter' => $value]) }}">{{ $label }}</a>
            @endforeach
        </nav>
    @endif
    @include('cash-receipts._pending-table', ['pending_receipts' => ($isPdf ?? false) ? $pending_receipts : $control_receipts, 'showBranch' => false, 'historical' => $session->status === 'closed'])
</section>

@if($legacy_receipts->isNotEmpty())
<section class="report-section"><h2>Ventas históricas en bolivianos · solo auditoría</h2><p class="mb-2 text-sm">Se conservan separadas del acumulado de compras del día.</p><div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Código</th><th>Tipo</th><th>Fecha/hora</th><th>Peso (g)</th><th>Importe (Bs)</th></tr></thead><tbody>@foreach($legacy_receipts as $receipt)<tr><td><a href="{{ route('cash-receipts.show', [$session, $receipt]) }}">{{ $receipt->identifier->code }}</a></td><td>Venta histórica</td><td>{{ $receipt->created_at->format('d/m/Y H:i') }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }}</td><td>{{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }}</td></tr>@endforeach</tbody></table></div></section>
@endif

<section class="report-section">
    <h2>Gastos y movimientos de caja</h2>
    <div class="overflow-x-auto"><table class="report-table cash-movement-table text-sm" style="min-width: 1450px;">
        <colgroup><col style="width: 9%"><col style="width: 11%"><col style="width: 15%"><col style="width: 7%"><col style="width: 7%"><col style="width: 12%"><col style="width: 9%"><col style="width: 10%"><col style="width: 10%"><col style="width: 10%"></colgroup>
        <thead><tr><th>CÓDIGO</th><th>FECHA Y HORA</th><th>DETALLE</th><th>INGRESO</th><th>EGRESO</th><th>ABONOS A COMPRAS PENDIENTES</th><th>SALDO EN CAJA</th><th>DINERO RECIBIDO DE OTRA SUCURSAL</th><th>DINERO ENVIADO A OTRA SUCURSAL</th><th>OBSERVACIONES</th></tr></thead>
        <tbody>
            @forelse($movement_history as $entry)
                <tr class="movement-status-{{ $entry['status'] }}">
                    <td>@if($entry['movement'])<a class="font-semibold text-orange-700 underline" href="{{ route('cash-sessions.movements.show', [$session, $entry['movement']]) }}">{{ $entry['code'] }}</a>@else{{ $entry['code'] }}@endif</td>
                    <td>{{ $entry['occurred_at']->format('d/m/Y H:i') }}</td>
                    <td>{{ $entry['detail'] }}</td>
                    <td>{{ $entry['income'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['income']) : '—' }}</td>
                    <td>{{ $entry['expense'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['expense']) : '—' }}</td>
                    <td>{{ $entry['installment_payment'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['installment_payment']) : '—' }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($entry['balance']) }}</td>
                    <td>{{ $entry['received_branch'] ?? '—' }}</td>
                    <td>{{ $entry['sent_branch'] ?? '—' }}</td>
                    <td>{{ $entry['observations'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-cell">Sin gastos ni movimientos de caja.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

@if(!($isPdf ?? false) && $session->status === 'open')
    @can('operate', $session)
        <section class="report-section rounded-xl border border-stone-200 bg-white p-5">
            <h2>Registrar movimiento de dinero</h2>
            <p class="mt-1 text-sm text-stone-600">Registra solo el dinero que ya recibiste o entregaste físicamente. Los movimientos entre sucursales se reflejan únicamente en esta caja.</p>
            <form class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4" method="post" action="{{ route('cash-sessions.movements.store', $session) }}" data-cash-movement-form>
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $movementIdempotencyKey }}">
                <input type="hidden" name="currency_code" value="BOB">
                <label class="field-label">Tipo de movimiento
                    <select class="field-input" name="movement_type" id="movement_type" required>
                        <option value="" disabled @selected(!old('movement_type'))>Elige una opción</option>
                        <option value="income" @selected(old('movement_type') === 'income')>Ingreso</option>
                        <option value="expense" @selected(old('movement_type') === 'expense')>Egreso</option>
                    </select>
                </label>
                <label class="field-label">Motivo del movimiento
                    <select class="field-input" name="movement_reason" id="movement_reason" data-old-value="{{ old('movement_reason') }}" required disabled>
                        <option value="">Elige un motivo</option>
                    </select>
                </label>
                <label class="field-label">Importe (Bs)
                    <input class="field-input" type="text" inputmode="numeric" data-format-number="0" name="amount" value="{{ old('amount') }}" required>
                    <span class="field-help">Punto para miles y coma para centavos.</span>
                </label>
                <label class="field-label">Referencia
                    <select class="field-input" name="counterparty_selection" id="counterparty_selection" required>
                        <option value="">Elige una persona</option>
                        @foreach($movementWorkers as $movementWorker)
                            <option value="{{ $movementWorker->id }}" @selected((string)old('counterparty_selection') === (string)$movementWorker->id)>{{ $movementWorker->name }}</option>
                        @endforeach
                        <option value="other" @selected(old('counterparty_selection') === 'other')>Otro</option>
                    </select>
                </label>
                <label class="field-label" data-other-person-wrapper hidden>Nombre de la otra persona
                    <input class="field-input" type="text" name="other_person_name" maxlength="160" value="{{ old('other_person_name') }}" autocomplete="off" disabled>
                </label>
                <label class="field-label" data-counterparty-wrapper hidden>
                    <span data-branch-label>Sucursal</span>
                    <select class="field-input" name="counterparty_branch_id" disabled>
                        <option value="">Elige una sucursal</option>
                        @foreach($movementBranches as $movementBranch)
                            <option value="{{ $movementBranch->id }}" @selected((string)old('counterparty_branch_id') === (string)$movementBranch->id)>{{ $movementBranch->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field-label md:col-span-2">Detalle
                    <input class="field-input" name="concept" maxlength="255" value="{{ old('concept') }}" required>
                </label>
                <label class="field-label md:col-span-2 xl:col-span-4">Observaciones
                    <textarea class="field-input" name="observations" rows="2" maxlength="1000">{{ old('observations') }}</textarea>
                </label>
                <div class="md:col-span-2 xl:col-span-4"><button class="button-primary" type="submit">Guardar movimiento</button></div>
                @error('movement_type')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('movement_reason')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('amount')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('currency_code')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('cash_session')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('counterparty_selection')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('other_person_name')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('counterparty_branch_id')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('concept')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('idempotency_key')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
            </form>
            <script>
                (() => {
                    const form = document.querySelector('[data-cash-movement-form]');
                    const type = form?.querySelector('#movement_type');
                    const reason = form?.querySelector('#movement_reason');
                    const person = form?.querySelector('#counterparty_selection');
                    const otherWrapper = form?.querySelector('[data-other-person-wrapper]');
                    const otherName = form?.querySelector('[name="other_person_name"]');
                    const branchWrapper = form?.querySelector('[data-counterparty-wrapper]');
                    const branchLabel = form?.querySelector('[data-branch-label]');
                    const branchSelect = form?.querySelector('[name="counterparty_branch_id"]');
                    const options = {
                        income: [
                            ['external_person', 'Persona externa'],
                            ['branch_receive', 'Dinero recibido de otra sucursal'],
                        ],
                        expense: [
                            ['branch_send', 'Dinero enviado a otra sucursal'],
                            ['external_person', 'Persona externa'],
                            ['expense', 'Gastos'],
                        ],
                    };

                    const updateFields = () => {
                        if (!reason || !person) return;
                        const isOther = person.value === 'other';
                        const isBranch = ['branch_receive', 'branch_send'].includes(reason.value);
                        otherWrapper.hidden = !isOther;
                        otherName.disabled = !isOther;
                        otherName.required = isOther;
                        branchWrapper.hidden = !isBranch;
                        branchSelect.disabled = !isBranch;
                        branchSelect.required = isBranch;
                        branchLabel.textContent = reason.value === 'branch_receive'
                            ? 'Sucursal de donde recibiste dinero'
                            : 'Sucursal a donde enviaste dinero';
                    };

                    const updateReasons = () => {
                        if (!type || !reason) return;
                        const allowed = options[type.value] ?? [];
                        const preferred = reason.value || reason.dataset.oldValue || '';
                        reason.replaceChildren(new Option('Elige un motivo', ''));
                        allowed.forEach(([value, label]) => reason.add(new Option(label, value)));
                        reason.disabled = allowed.length === 0;
                        reason.value = allowed.some(([value]) => value === preferred) ? preferred : '';
                        updateFields();
                    };

                    type?.addEventListener('change', updateReasons);
                    reason?.addEventListener('change', updateFields);
                    person?.addEventListener('change', updateFields);
                    updateReasons();
                })();
            </script>
        </section>
    @endcan
@endif
<section class="report-section">
    <h2>Conteo de efectivo en bolivianos</h2>
    @if($session->status === 'closed')
        @php($bundleCounts = $bobCount?->denomination_bundles ?? [])
        @php($unitCents = ['10' => 1000, '20' => 2000, '50' => 5000, '100' => 10000, '200' => 20000, '1' => 100, '2' => 200, '5' => 500])
        <div class="overflow-x-auto"><table class="report-table">
            <thead><tr><th>Denominación</th><th>Sueltos</th><th>Fajos</th><th>Paquetes</th><th>Total de billetes/monedas</th><th>TOTAL (BS)</th></tr></thead>
            <tbody>
                @foreach(['Billetes de Bs 10' => '10', 'Billetes de Bs 20' => '20', 'Billetes de Bs 50' => '50', 'Billetes de Bs 100' => '100', 'Billetes de Bs 200' => '200', 'Monedas de Bs 1' => '1', 'Monedas de Bs 2' => '2', 'Monedas de Bs 5' => '5'] as $label => $key)
                    @php($quantity = $bobCount?->denomination_counts[$key] ?? null)
                    @php($breakdown = $bundleCounts[$key] ?? null)
                    @php($manualCount = $breakdown['manual'] ?? $quantity)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $manualCount !== null ? \App\Services\MoneyAmount::localizedInteger($manualCount) : '—' }}</td>
                        <td>{{ in_array((string) $key, ['10', '20', '50', '100', '200'], true) ? \App\Services\MoneyAmount::localizedInteger($breakdown['fajos'] ?? 0) : '—' }}</td>
                        <td>{{ in_array((string) $key, ['10', '20', '50', '100', '200'], true) ? \App\Services\MoneyAmount::localizedInteger($breakdown['paquetes'] ?? 0) : '—' }}</td>
                        <td><span data-denomination-pieces="{{ $key }}">{{ $quantity !== null ? \App\Services\MoneyAmount::localizedInteger($quantity) : '—' }}</span></td>
                        <td>Bs <span data-denomination-total="{{ $key }}">{{ $quantity !== null ? \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($unitCents[$key] * $quantity)) : '—' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        @php($notesCents = 0)
        @php($coinsCents = 0)
        @foreach($unitCents as $key => $unit)
            @php($pieces = (int) ($bobCount?->denomination_counts[$key] ?? 0))
            @if(in_array((string) $key, ['10', '20', '50', '100', '200'], true))
                @php($notesCents += $unit * $pieces)
            @else
                @php($coinsCents += $unit * $pieces)
            @endif
        @endforeach
        <p class="mt-3 text-sm">Subtotal billetes: Bs {{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($notesCents)) }} · Subtotal monedas: Bs {{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($coinsCents)) }} · Total por denominación: <strong>Bs {{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($notesCents + $coinsCents)) }}</strong> · Total contado originalmente: {{ $bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->counted_amount) : 'Sin conteo' }} · Diferencia original: {{ $bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->difference_amount) : 'No calculable' }}</p>
        @if($cash_count_rectification)
            <p class="mt-2 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-950">Conteo efectivo rectificado: <strong>Bs {{ \App\Services\MoneyAmount::localized($cash_counted) }}</strong> · Diferencia rectificada: <strong>Bs {{ \App\Services\MoneyAmount::localized($cash_close_difference) }}</strong> · Rectificó {{ $cash_count_rectification->rectifiedBy->name }} el {{ $cash_count_rectification->rectified_at->format('d/m/Y H:i') }}. Conteo original: Bs {{ \App\Services\MoneyAmount::localized($cash_counted_original) }}.</p>
        @endif
    @elseif(!($isPdf ?? false))
        @can('close', $session)
            <form id="cash-close-form" class="form-card" method="post" action="{{ route('cash-sessions.close', $session) }}">
                @csrf<input type="hidden" name="closing_idempotency_key" value="{{ $closingIdempotencyKey }}">
                @if(auth()->user()->isAdmin() && auth()->user()->hasPermission('cajas.ver_todas') && (int) $session->user_id !== (int) auth()->id())
                    <p class="mb-3 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-950">Cierre administrativo de la jornada de <strong>{{ $session->user->name }}</strong>. Registra el conteo físico y los datos reales de entrega y recepción. El cierre quedará confirmado por tu cuenta de Gerencia.</p>
                @endif
                <p class="mb-3 text-sm text-stone-600">Saldo esperado: Bs <strong>{{ \App\Services\MoneyAmount::localized($bob['theoretical']) }}</strong>. Ingresa billetes sueltos, fajos y paquetes; el dinero contado y la diferencia se actualizan automáticamente.</p>
                <p class="mb-3 text-sm text-stone-600">1 fajo = {{ \App\Services\MoneyAmount::localizedInteger(config('cash_count.bundle_sizes.fajo')) }} billetes · 1 paquete = {{ \App\Services\MoneyAmount::localizedInteger(config('cash_count.bundle_sizes.paquete')) }} billetes.</p>
                <div class="overflow-x-auto">
                    <table class="report-table">
                        <thead><tr><th>Denominación</th><th>Cantidad suelta</th><th>Fajos</th><th>Paquetes</th><th>Total billetes</th><th>TOTAL (BS)</th></tr></thead>
                        <tbody>
                            @foreach(['10'=>'Billetes Bs 10','20'=>'Billetes Bs 20','50'=>'Billetes Bs 50','100'=>'Billetes Bs 100','200'=>'Billetes Bs 200'] as $key => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td><input class="field-input denomination" type="number" inputmode="numeric" min="0" max="1000000" step="1" name="denominations[{{ $key }}]" data-denomination="{{ $key }}" value="{{ old('denominations.'.$key, 0) }}" required></td>
                                    <td><input class="field-input denomination-bundle" type="number" inputmode="numeric" min="0" max="1000000" step="1" name="bundles[{{ $key }}][fajos]" data-bundle-denomination="{{ $key }}" data-bundle-type="fajos" value="{{ old('bundles.'.$key.'.fajos', 0) }}" required></td>
                                    <td><input class="field-input denomination-bundle" type="number" inputmode="numeric" min="0" max="1000000" step="1" name="bundles[{{ $key }}][paquetes]" data-bundle-denomination="{{ $key }}" data-bundle-type="paquetes" value="{{ old('bundles.'.$key.'.paquetes', 0) }}" required></td>
                                    <td class="text-right"><span data-denomination-pieces="{{ $key }}">0</span></td>
                                    <td class="text-right">Bs <span data-denomination-total="{{ $key }}">0</span></td>
                                </tr>
                            @endforeach
                            @foreach(['1'=>'Monedas Bs 1','2'=>'Monedas Bs 2','5'=>'Monedas Bs 5'] as $key => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td><input class="field-input denomination" type="number" inputmode="numeric" min="0" max="1000000" step="1" name="denominations[{{ $key }}]" data-denomination="{{ $key }}" value="{{ old('denominations.'.$key, 0) }}" required></td>
                                    <td>—</td><td>—</td>
                                    <td class="text-right"><span data-denomination-pieces="{{ $key }}">0</span></td>
                                    <td class="text-right">Bs <span data-denomination-total="{{ $key }}">0</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 rounded-lg bg-stone-50 p-3">Saldo esperado: Bs <strong>{{ \App\Services\MoneyAmount::localized($bob['theoretical']) }}</strong> · Subtotal billetes: Bs <strong id="notes-total">0</strong> · Subtotal monedas: Bs <strong id="coins-total">0</strong> · Dinero contado: Bs <strong id="cash-total">0</strong> · Diferencia: Bs <strong id="cash-difference">0</strong></p>
                <div id="difference-warning" class="mt-3 rounded-lg border border-red-400 bg-red-50 p-4 text-sm text-red-950" role="alert" hidden>
                    <p class="font-bold">El dinero contado no coincide con el saldo esperado.</p>
                    <p>Saldo esperado: Bs <strong id="difference-expected">0</strong> · Dinero contado: Bs <strong id="difference-counted">0</strong> · Diferencia: Bs <strong id="difference-amount">0</strong></p>
                    <p class="mt-1">Antes de cerrar, explica la diferencia y confirma expresamente que el conteo físico es correcto.</p>
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="field-label">Entrega · nombre<input class="field-input" name="handed_by_name" maxlength="160" value="{{ old('handed_by_name', $session->user->name) }}" required></label>
                    <label class="field-label">Entrega · CI<input class="field-input" name="handed_by_document" maxlength="40" required></label>
                    <label class="field-label">Recepción · nombre<input class="field-input" name="received_by_name" maxlength="160" required></label>
                    <label class="field-label">Recepción · CI<input class="field-input" name="received_by_document" maxlength="40" required></label>
                </div>
                <label class="field-label mt-4">Observaciones del cierre<textarea class="field-input" name="observations" rows="2" maxlength="1000">{{ old('observations') }}</textarea></label>
                <label id="difference-confirmation" class="mt-3 flex items-start gap-3 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-950" hidden>
                    <input class="mt-1" type="checkbox" name="confirm_difference" value="1" {{ old('confirm_difference') ? 'checked' : '' }}>
                    <span>Confirmo que revisé el saldo esperado y que el importe declarado corresponde al dinero contado físicamente. Entiendo que la diferencia quedará registrada con mi usuario.</span>
                </label>
                <p class="mt-4 grid gap-4 sm:grid-cols-3 text-center text-sm"><span class="border-t pt-2">Firma de quien entrega</span><span class="border-t pt-2">Firma de quien recibe</span><span class="border-t pt-2">Sello de la comercializadora</span></p>
                <button class="button-primary mt-4" type="submit">Confirmar conteo y cerrar jornada</button>
            </form>
            <script>
                const denominations = {'10':1000,'20':2000,'50':5000,'100':10000,'200':20000,'1':100,'2':200,'5':500};
                const bundleSizes = @json(config('cash_count.bundle_sizes'));
                const expectedCashCents = {{ \App\Services\MoneyAmount::signedCents($bob['theoretical']) }};
                const closeForm = document.getElementById('cash-close-form');
                const bolivianos = cents => {
                    const rounded = Math.sign(cents) * Math.floor((Math.abs(cents) + 50) / 100);
                    return new Intl.NumberFormat('es-BO', {maximumFractionDigits: 0}).format(rounded);
                };
                const refreshCashCount = () => {
                    let notes = 0, coins = 0;
                    closeForm.querySelectorAll('.denomination').forEach(input => {
                        const key = input.dataset.denomination;
                        let pieces = Number(input.value) || 0;
                        if (['10','20','50','100','200'].includes(key)) {
                            const fajoInput = closeForm.querySelector('[data-bundle-denomination="' + key + '"][data-bundle-type="fajos"]');
                            const packageInput = closeForm.querySelector('[data-bundle-denomination="' + key + '"][data-bundle-type="paquetes"]');
                            pieces += (Number(fajoInput?.value) || 0) * bundleSizes.fajo;
                            pieces += (Number(packageInput?.value) || 0) * bundleSizes.paquete;
                        }
                        const cents = denominations[key] * pieces;
                        const rowPieces = closeForm.querySelector('[data-denomination-pieces="' + key + '"]');
                        const rowTotal = closeForm.querySelector('[data-denomination-total="' + key + '"]');
                        if (rowPieces) rowPieces.textContent = new Intl.NumberFormat('es-BO').format(pieces);
                        if (rowTotal) rowTotal.textContent = bolivianos(cents);
                        if (['10','20','50','100','200'].includes(key)) notes += cents; else coins += cents;
                    });
                    document.getElementById('notes-total').textContent = bolivianos(notes);
                    document.getElementById('coins-total').textContent = bolivianos(coins);
                    document.getElementById('cash-total').textContent = bolivianos(notes + coins);
                    const counted = notes + coins;
                    const difference = counted - expectedCashCents;
                    const differs = difference !== 0;
                    const warning = document.getElementById('difference-warning');
                    const confirmation = document.getElementById('difference-confirmation');
                    const checkbox = confirmation.querySelector('input[type="checkbox"]');
                    const observations = closeForm.querySelector('[name="observations"]');
                    document.getElementById('cash-difference').textContent = bolivianos(difference);
                    document.getElementById('difference-expected').textContent = bolivianos(expectedCashCents);
                    document.getElementById('difference-counted').textContent = bolivianos(counted);
                    document.getElementById('difference-amount').textContent = bolivianos(difference);
                    warning.hidden = !differs;
                    confirmation.hidden = !differs;
                    observations.required = differs;
                    if (!differs) checkbox.checked = false;
                };
                closeForm.querySelectorAll('.denomination, .denomination-bundle').forEach(input => input.addEventListener('input', refreshCashCount));
                refreshCashCount();
            </script>
        @endcan
    @endif
</section>

@if($session->status === 'closed')
    <section class="report-section"><h2>Cierre y trazabilidad</h2><p><strong>Entrega:</strong> {{ $bobCount?->handed_by_name ?? '—' }} · CI {{ $bobCount?->handed_by_document ?? '—' }} · <strong>Recepción:</strong> {{ $bobCount?->received_by_name ?? '—' }} · CI {{ $bobCount?->received_by_document ?? '—' }}</p><p class="mt-2 text-sm">Jornada cerrada {{ $session->closed_at?->format('d/m/Y H:i') }} · Confirmada por {{ $session->closedBy?->name }}.</p>@if($session->close_observations)<p class="mt-2 text-sm"><strong>Observaciones del cierre:</strong> {{ $session->close_observations }}</p>@endif
        @if($bobCount?->difference_amount && \App\Services\MoneyAmount::signedCents($bobCount->difference_amount) !== 0)
            <p class="mt-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-950"><strong>Diferencia registrada al cierre:</strong> Bs {{ \App\Services\MoneyAmount::localized($bobCount->difference_amount) }}.
                @if($bobCount->difference_confirmed_at)
                    Revisada y confirmada por {{ $bobCount->differenceConfirmedBy?->name ?? 'usuario '.$bobCount->difference_confirmed_by }} el {{ $bobCount->difference_confirmed_at->format('d/m/Y H:i') }}.
                @else
                    Este registro histórico no contiene una confirmación expresa de la diferencia.
                @endif
            </p>
        @endif
        @if($cash_count_rectification)
            <p class="mt-2 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-950"><strong>Rectificación administrativa:</strong> Bs {{ \App\Services\MoneyAmount::localized($cash_count_rectification->previous_counted_amount) }} → Bs {{ \App\Services\MoneyAmount::localized($cash_count_rectification->corrected_counted_amount) }} · {{ $cash_count_rectification->reason }} · {{ $cash_count_rectification->rectifiedBy->name }} · {{ $cash_count_rectification->rectified_at->format('d/m/Y H:i') }}.</p>
        @endif
        @if(!($isPdf ?? false) && $bobCount)
            @can('cajas.administrar')
                <details class="mt-4 rounded-xl border border-slate-200 p-4">
                    <summary class="cursor-pointer font-semibold">Rectificar conteo con autorización administrativa</summary>
                    <p class="mt-2 text-sm text-slate-600">Registra el conteo físico corregido y el motivo. El cierre original no se sobrescribe ni se crea un movimiento de caja.</p>
                    <form class="mt-3 grid gap-3 md:grid-cols-2" method="post" action="{{ route('cash-sessions.counts.rectify', $session) }}">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ $rectificationIdempotencyKey }}">
                        <label class="field-label">Conteo físico corregido (Bs)<input class="field-input" type="text" inputmode="numeric" data-format-number="0" name="corrected_amount" placeholder="Ej.: 9.087" required></label>
                        <label class="field-label md:col-span-2">Motivo y evidencia de la rectificación<textarea class="field-input" name="reason" rows="3" maxlength="1000" required></textarea></label>
                        <button class="button-primary md:col-span-2" type="submit">Guardar rectificación auditada</button>
                    </form>
                </details>
            @endcan
        @endif
    </section>
@endif

<section class="report-section signature-section"><h2>Firmas</h2><div class="signature-grid"><div class="signature-block"><div class="signature-line"></div><strong>{{ $session->user->name }}</strong><span>Entrega · responsable de caja</span></div><div class="signature-block"><div class="signature-line"></div><strong>{{ $bobCount?->received_by_name ?? 'Pendiente de cierre' }}</strong><span>Recepción y revisión</span></div><div class="signature-block"><div class="signature-line"></div><strong>Sello</strong><span>Comercializadora</span></div></div></section>
