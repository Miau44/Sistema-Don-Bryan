<div class="report-heading">
    <div><p class="report-kicker">Reporte diario · bolivianos</p><h1>{{ $session->branch_name_snapshot }}</h1><p>{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }} · {{ $session->user->name }}</p></div>
    <div class="report-date"><strong>{{ $session->work_date->format('d/m/Y') }}</strong><span>{{ $session->opened_at->format('H:i') }} · America/La_Paz</span><span>{{ $session->status === 'open' ? 'Jornada abierta' : 'Jornada cerrada' }}</span></div>
</div>
@php($bob = $balances['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'])
@php($bobCount = $session->counts->firstWhere('currency_code', 'BOB'))
<section class="report-section">
    <h2>Caja en vivo</h2>
    <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
        <div class="currency-card"><span>Saldo inicial declarado · Bs</span><strong>{{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong>
            @php($openingRow = $session->balances->firstWhere('currency_code', 'BOB'))
            @if($openingRow?->inherited_amount !== null)<small>Saldo heredado {{ \App\Services\MoneyAmount::localized($openingRow->inherited_amount) }} · diferencia declarada {{ \App\Services\MoneyAmount::localized($openingRow->opening_difference) }}</small>@else<small>Declarado por el trabajador · sin saldo demo aplicado</small>@endif
        </div>
        <div class="currency-card"><span>Efectivo disponible real · Bs</span><strong data-cash-available>{{ \App\Services\MoneyAmount::localized($cash_real) }}</strong>
            @if($session->status === 'open')<small data-cash-status class="font-semibold">{{ $cash_status === 'critical' ? '🔴 Crítico · solicitar reposición a gerencia' : ($cash_status === 'low' ? '🟡 Bajo · solicitar reposición a gerencia' : '🟢 Suficiente') }}</small>@endif
        </div>
        <div class="currency-card"><span>Saldo operativo proyectado · Bs</span><strong class="{{ str_starts_with($cash_projected, '-') ? 'text-rose-700' : 'text-stone-900' }}">{{ \App\Services\MoneyAmount::localized($cash_projected) }}</strong><small>Después de compromisos pendientes</small></div>
        <div class="currency-card"><span>Valor de compras del día · Bs</span><strong>{{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong><small>{{ count($bob_receipts) }} compra(s) · {{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</small></div>
        <div class="currency-card"><span>Pagos efectuados hoy · Bs</span><strong>{{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong><small>Desembolsos registrados en esta jornada</small></div>
        <div class="currency-card"><span>Faltante para compras pendientes · Bs</span><strong class="text-rose-700">{{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }}</strong><small>{{ $pending_totals['count'] }} compra(s) pendiente(s) de esta caja</small></div>
    </div>
</section>

<section class="report-section">
    <h2>Operaciones y recibos</h2>
    <div class="overflow-x-auto"><table class="report-table">
        <thead><tr><th>Código</th><th>Cliente</th><th>Procedencia</th><th>Peso total (g)</th><th>Precio / g (Bs)</th><th>Subtotal (Bs)</th><th>Fecha</th><th>Hora</th><th>Pago acumulado (g)</th><th>Pago acumulado (Bs)</th><th>Pagado (Bs)</th><th>Pendiente (Bs)</th><th>Ley (%)</th><th>Estado</th></tr></thead>
        <tbody>
            @forelse($bob_receipts as $receipt)
                <tr>
                    <td><a class="font-semibold text-amber-800 underline" href="{{ route('cash-receipts.show', [$session, $receipt]) }}">{{ $receipt->identifier->code }}</a></td>
                    <td>{{ $receipt->customer_name ?? 'Histórico' }}</td><td>{{ $receipt->origin ?? '—' }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 2) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td>
                    <td>{{ $receipt->created_at->format('d/m/Y') }}</td><td>{{ $receipt->created_at->format('H:i') }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_running[$receipt->id]['weight']) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid_cumulative']) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid']) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['pending']) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }}</td>
                    <td>{{ $receipt_running[$receipt->id]['payment_status'] }}</td>
                </tr>
            @empty
                <tr><td colspan="14" class="empty-cell">Sin recibos registrados en esta jornada.</td></tr>
            @endforelse
        </tbody>
        @if(count($bob_receipts))<tfoot><tr><th colspan="3">Totales del día</th><th>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</th><th></th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</th><th colspan="4"></th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['pending']) }}</th><th>{{ $receipt_totals['average_purity'] !== null ? \App\Services\MoneyAmount::localizedDecimal($receipt_totals['average_purity']).' %' : '—' }}</th><th></th></tr></tfoot>@endif
    </table></div>
</section>

<section class="report-section">
    <h2>Control de pendientes</h2>
    <div class="mb-3 grid gap-3 sm:grid-cols-3">
        <div class="currency-card"><span>Compras pendientes al corte</span><strong>{{ $pending_totals['count'] }}</strong></div>
        <div class="currency-card"><span>Saldo pendiente al corte · Bs</span><strong class="text-rose-700">{{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }}</strong></div>
        <div class="currency-card"><span>Pagos acumulados reales al corte · Bs</span><strong>{{ \App\Services\MoneyAmount::localized($pending_totals['paid_accumulated']) }}</strong></div>
    </div>
    @include('cash-receipts._pending-table', ['pending_receipts' => $pending_receipts])
</section>

@if($legacy_receipts->isNotEmpty())
<section class="report-section"><h2>Ventas históricas en bolivianos · solo auditoría</h2><p class="mb-2 text-sm">Se conservan separadas del acumulado de compras del día.</p><div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Código</th><th>Tipo</th><th>Fecha/hora</th><th>Peso (g)</th><th>Importe (Bs)</th></tr></thead><tbody>@foreach($legacy_receipts as $receipt)<tr><td><a href="{{ route('cash-receipts.show', [$session, $receipt]) }}">{{ $receipt->identifier->code }}</a></td><td>Venta histórica</td><td>{{ $receipt->created_at->format('d/m/Y H:i') }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }}</td><td>{{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }}</td></tr>@endforeach</tbody></table></div></section>
@endif

<section class="report-section">
    <h2>Gastos y movimientos de caja</h2>
    <div class="overflow-x-auto"><table class="report-table cash-movement-table">
        <colgroup><col style="width: 12%"><col style="width: 11%"><col style="width: 16%"><col style="width: 7%"><col style="width: 7%"><col style="width: 8%"><col style="width: 12%"><col style="width: 12%"><col style="width: 15%"></colgroup>
        <thead><tr><th>CÓDIGO</th><th>FECHA Y HORA</th><th>DETALLE</th><th>INGRESO</th><th>EGRESO</th><th>SALDO EN CAJA</th><th>DINERO RECIBIDO DE OTRA SUCURSAL</th><th>DINERO ENVIADO A OTRA SUCURSAL</th><th>OBSERVACIONES</th></tr></thead>
        <tbody>
            @forelse($movement_history as $entry)
                <tr class="movement-status-{{ $entry['status'] }}">
                    <td>{{ $entry['code'] }}</td>
                    <td>{{ $entry['occurred_at']->format('d/m/Y H:i') }}</td>
                    <td>{{ $entry['detail'] }}</td>
                    <td>{{ $entry['income'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['income']) : '—' }}</td>
                    <td>{{ $entry['expense'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['expense']) : '—' }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($entry['balance']) }}</td>
                    <td>{{ $entry['received_branch'] ?? '—' }}</td>
                    <td>{{ $entry['sent_branch'] ?? '—' }}</td>
                    <td>{{ $entry['observations'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-cell">Sin gastos ni movimientos de caja.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

@if(!($isPdf ?? false) && $session->status === 'open')
    @can('operate', $session)
        <section class="report-section rounded-xl border border-stone-200 bg-white p-5">
    <h2>Registrar movimiento de caja</h2>
    <p class="mt-1 text-sm text-stone-600">Registra únicamente efectivo real. Las reposiciones entre sucursales deben declararse por ambas cajas y confirmarse en Gerencia · Traslados.</p>
    <form class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4" method="post" action="{{ route('cash-sessions.movements.store', $session) }}">
        @csrf<input type="hidden" name="idempotency_key" value="{{ $movementIdempotencyKey }}">
        <label class="field-label">Tipo de movimiento<select class="field-input" name="movement_type" id="movement_type" required>
            <option value="income" @selected(old('movement_type', old('direction')) === 'income')>Ingreso</option>
            <option value="expense" @selected(old('movement_type', old('direction')) === 'expense')>Egreso</option>
        </select></label>
        <label class="field-label">Importe (Bs)<input class="field-input" type="text" inputmode="decimal" data-format-number="2" name="amount" value="{{ old('amount') }}" required><span class="field-help">El punto de miles aparece mientras escribes; usa coma para los centavos.</span></label>
        <input type="hidden" name="currency_code" value="BOB">
        <label class="field-label">Detalle<input class="field-input" name="concept" maxlength="255" value="{{ old('concept') }}" required></label>
        <label class="field-label">Referencia (opcional)<input class="field-input" name="reference" maxlength="100" value="{{ old('reference') }}"></label>
        <label class="field-label" data-income-source-wrapper>Origen del ingreso
            <select class="field-input" name="income_source" id="income_source" required>
                <option value="other" @selected(old('income_source', 'other') === 'other')>Otro ingreso</option>
                <option value="external" @selected(old('income_source') === 'external')>Persona externa (familia o apoyo)</option>
            </select>
        </label>
        <label class="field-label" data-external-income-wrapper hidden>Nombre de quien entregó el ingreso
            <input class="field-input" type="text" name="external_income_name" maxlength="160" value="{{ old('external_income_name') }}" placeholder="Escribe el nombre de la persona" autocomplete="off">
        </label>
        <label class="field-label md:col-span-2">Observaciones<textarea class="field-input" name="observations" rows="2" maxlength="1000">{{ old('observations') }}</textarea></label>
        <div class="md:col-span-2 xl:col-span-4"><button class="button-primary" type="submit">Guardar movimiento</button></div>
    </form>
    <script>
        (() => {
            const type = document.getElementById('movement_type');
            const source = document.getElementById('income_source');
            const sourceWrapper = document.querySelector('[data-income-source-wrapper]');
            const externalWrapper = document.querySelector('[data-external-income-wrapper]');
            const externalName = document.querySelector('[name="external_income_name"]');

            const updateMovementFields = () => {
                const isIncome = type.value === 'income';
                sourceWrapper.hidden = !isIncome;
                source.disabled = !isIncome;

                const isExternalIncome = isIncome && source.value === 'external';
                externalWrapper.hidden = !isExternalIncome;
                externalName.disabled = !isExternalIncome;
                externalName.required = isExternalIncome;

            };

            type.addEventListener('change', updateMovementFields);
            source.addEventListener('change', updateMovementFields);
            updateMovementFields();
        })();
    </script>
</section>
        <section class="report-section rounded-xl border border-indigo-200 bg-indigo-50 p-5">
            <h2>Declarar traslado entre sucursales</h2>
            <p class="mt-1 text-sm text-stone-700">La declaración no crea un ingreso ni un egreso. La otra sucursal debe declarar el mismo importe y referencia; gerencia autoriza el movimiento en ambas cajas.</p>
            <form class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4" method="post" action="{{ route('cash-sessions.transfers.store', $session) }}">
                @csrf<input type="hidden" name="idempotency_key" value="{{ $transferIdempotencyKey }}">
                <label class="field-label">Esta sucursal<select class="field-input" name="direction" required><option value="send">Envía efectivo</option><option value="receive">Recibe efectivo</option></select></label>
                <label class="field-label">Sucursal contraparte<input class="field-input" name="counterparty_branch_name" maxlength="160" value="{{ old('counterparty_branch_name') }}" required></label>
                <label class="field-label">Importe (Bs)<input class="field-input" type="text" inputmode="decimal" data-format-number="2" name="amount" value="{{ old('amount') }}" required></label>
                <label class="field-label">Referencia compartida<input class="field-input" name="reference" maxlength="100" value="{{ old('reference') }}" placeholder="Ej. TR-2026-001"></label>
                <label class="field-label md:col-span-2">Detalle<input class="field-input" name="concept" maxlength="255" value="{{ old('concept', 'Reposición de efectivo') }}" required></label>
                <label class="field-label md:col-span-2">Observaciones<textarea class="field-input" name="observations" rows="2" maxlength="1000">{{ old('observations') }}</textarea></label>
                <div class="md:col-span-2 xl:col-span-4"><button class="button-primary" type="submit">Guardar declaración</button></div>
            </form>
        </section>
    @endcan
@endif



<section class="report-section">
    <h2>Resumen específico del día · Bs</h2>
    <div class="currency-grid"><div class="currency-card"><span>Saldo inicial</span><strong>{{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong></div><div class="currency-card"><span>Valor de compras del día</span><strong>{{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong></div><div class="currency-card"><span>Pagos efectuados hoy</span><strong>{{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong></div><div class="currency-card"><span>Pagos acumulados reales al corte</span><strong>{{ \App\Services\MoneyAmount::localized($pending_totals['paid_accumulated']) }}</strong></div><div class="currency-card"><span>Pendiente de compras del día</span><strong>{{ \App\Services\MoneyAmount::localized($receipt_totals['pending']) }}</strong></div><div class="currency-card"><span>Saldo pendiente al corte</span><strong class="text-rose-700">{{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }}</strong></div><div class="currency-card"><span>Saldo operativo proyectado</span><strong class="{{ str_starts_with($cash_projected, '-') ? 'text-rose-700' : '' }}">{{ \App\Services\MoneyAmount::localized($cash_projected) }}</strong></div><div class="currency-card"><span>Efectivo real</span><strong>{{ \App\Services\MoneyAmount::localized($cash_real) }}</strong></div><div class="currency-card"><span>Otros ingresos</span><strong>{{ \App\Services\MoneyAmount::localized($manual_totals['income']) }}</strong></div><div class="currency-card"><span>Otros egresos / gastos</span><strong>{{ \App\Services\MoneyAmount::localized($manual_totals['expense']) }}</strong></div><div class="currency-card"><span>Recibido de sucursales</span><strong>{{ \App\Services\MoneyAmount::localized($transfer_totals['received']) }}</strong></div><div class="currency-card"><span>Enviado a sucursales</span><strong>{{ \App\Services\MoneyAmount::localized($transfer_totals['sent']) }}</strong></div><div class="currency-card"><span>Gramos comprados</span><strong>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</strong></div><div class="currency-card"><span>Saldo teórico</span><strong>{{ \App\Services\MoneyAmount::localized($bob['theoretical']) }}</strong></div>@if($bobCount)<div class="currency-card"><span>Efectivo contado</span><strong>{{ \App\Services\MoneyAmount::localized($bobCount->counted_amount) }}</strong><small>Diferencia de arqueo: {{ \App\Services\MoneyAmount::localized($bobCount->difference_amount) }}</small></div>@endif</div>
</section>

<section class="report-section">
    <h2>Conteo de efectivo en bolivianos</h2>
    @if($session->status === 'closed')
        <div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Denominación</th><th>Cantidad</th><th>Importe (Bs)</th></tr></thead><tbody>
            @foreach(['Billetes de Bs 10' => '10', 'Billetes de Bs 20' => '20', 'Billetes de Bs 50' => '50', 'Billetes de Bs 100' => '100', 'Billetes de Bs 200' => '200', 'Monedas de Bs 0,50' => '0_5', 'Monedas de Bs 1' => '1', 'Monedas de Bs 2' => '2', 'Monedas de Bs 5' => '5'] as $label => $key)
                <tr><td>{{ $label }}</td><td>{{ $bobCount?->denomination_counts ? \App\Services\MoneyAmount::localizedInteger($bobCount->denomination_counts[$key] ?? 0) : '—' }}</td><td>{{ $bobCount?->denomination_counts ? \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents((['10'=>1000,'20'=>2000,'50'=>5000,'100'=>10000,'200'=>20000,'0_5'=>50,'1'=>100,'2'=>200,'5'=>500][$key]) * $bobCount->denomination_counts[$key])) : '—' }}</td></tr>
            @endforeach
        </tbody></table></div>
        <p class="mt-3 text-sm">Total contado: Bs {{ \App\Services\MoneyAmount::localized($bobCount?->counted_amount ?? '0.00') }} · Diferencia: Bs {{ \App\Services\MoneyAmount::localized($bobCount?->difference_amount ?? '0.00') }}</p>
    @elseif(!($isPdf ?? false))
        @can('operate', $session)
            <form class="form-card" method="post" action="{{ route('cash-sessions.close', $session) }}">
                @csrf<input type="hidden" name="closing_idempotency_key" value="{{ $closingIdempotencyKey }}">
                <p class="mb-3 text-sm text-stone-600">Teórico actual: Bs <strong>{{ \App\Services\MoneyAmount::localized($bob['theoretical']) }}</strong>. El total se obtiene del conteo y su diferencia se conserva para revisión.</p>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach(['10'=>'Billetes Bs 10','20'=>'Billetes Bs 20','50'=>'Billetes Bs 50','100'=>'Billetes Bs 100','200'=>'Billetes Bs 200','0_5'=>'Monedas Bs 0,50','1'=>'Monedas Bs 1','2'=>'Monedas Bs 2','5'=>'Monedas Bs 5'] as $key => $label)
                        <label class="field-label">{{ $label }}<input class="field-input denomination" type="text" inputmode="numeric" data-format-number="0" name="denominations[{{ $key }}]" data-denomination="{{ $key }}" value="{{ old('denominations.'.$key, 0) }}" required></label>
                    @endforeach
                </div>
                <p class="mt-3 rounded-lg bg-stone-50 p-3">Subtotal billetes: Bs <strong id="notes-total">0,00</strong> · Subtotal monedas: Bs <strong id="coins-total">0,00</strong> · Total contado: Bs <strong id="cash-total">0,00</strong></p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="field-label">Entrega · nombre<input class="field-input" name="handed_by_name" maxlength="160" value="{{ old('handed_by_name', $session->user->name) }}" required></label>
                    <label class="field-label">Entrega · CI<input class="field-input" name="handed_by_document" maxlength="40" required></label>
                    <label class="field-label">Recepción · nombre<input class="field-input" name="received_by_name" maxlength="160" required></label>
                    <label class="field-label">Recepción · CI<input class="field-input" name="received_by_document" maxlength="40" required></label>
                </div>
                <label class="field-label mt-4">Observaciones<textarea class="field-input" name="observations" rows="2" maxlength="1000">{{ old('observations') }}</textarea></label>
                <p class="mt-4 grid gap-4 sm:grid-cols-3 text-center text-sm"><span class="border-t pt-2">Firma de quien entrega</span><span class="border-t pt-2">Firma de quien recibe</span><span class="border-t pt-2">Sello de la comercializadora</span></p>
                <button class="button-primary mt-4" type="submit">Confirmar conteo y cerrar jornada</button>
            </form>
            <script>
                const denominations = {'10':1000,'20':2000,'50':5000,'100':10000,'200':20000,'0_5':50,'1':100,'2':200,'5':500};
                const bolivianos = cents => new Intl.NumberFormat('es-BO',{minimumFractionDigits:2,maximumFractionDigits:2}).format(cents/100);
                const refreshCashCount = () => {
                    let notes = 0, coins = 0;
                    document.querySelectorAll('.denomination').forEach(input => {
                        const cents = denominations[input.dataset.denomination] * (Number(input.value) || 0);
                        if (['10','20','50','100','200'].includes(input.dataset.denomination)) notes += cents; else coins += cents;
                    });
                    document.getElementById('notes-total').textContent = bolivianos(notes);
                    document.getElementById('coins-total').textContent = bolivianos(coins);
                    document.getElementById('cash-total').textContent = bolivianos(notes + coins);
                };
                document.querySelectorAll('.denomination').forEach(input => input.addEventListener('input', refreshCashCount));
            </script>
        @endcan
    @endif
</section>

@if($session->status === 'closed')
    <section class="report-section"><h2>Cierre y trazabilidad</h2><p><strong>Entrega:</strong> {{ $bobCount?->handed_by_name }} · CI {{ $bobCount?->handed_by_document }} · <strong>Recepción:</strong> {{ $bobCount?->received_by_name }} · CI {{ $bobCount?->received_by_document }}</p><p class="mt-2 text-sm">Jornada cerrada {{ $session->closed_at?->format('d/m/Y H:i') }} · Confirmada por {{ $session->closedBy?->name }}.</p>@if($session->close_observations)<p class="mt-2 text-sm"><strong>Observaciones:</strong> {{ $session->close_observations }}</p>@endif
    </section>
@endif

<section class="report-section signature-section"><h2>Firmas</h2><div class="signature-grid"><div class="signature-block"><div class="signature-line"></div><strong>{{ $session->user->name }}</strong><span>Entrega · responsable de caja</span></div><div class="signature-block"><div class="signature-line"></div><strong>{{ $bobCount?->received_by_name ?? 'Pendiente de cierre' }}</strong><span>Recepción y revisión</span></div><div class="signature-block"><div class="signature-line"></div><strong>Sello</strong><span>Comercializadora</span></div></div></section>
