<div class="report-heading">
    <div><p class="report-kicker">Reporte diario · bolivianos</p><h1>{{ $session->branch_name_snapshot }}</h1><p>{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }} · {{ $session->user->name }}</p></div>
    <div class="report-date"><strong>{{ $session->work_date->format('d/m/Y') }}</strong><span>{{ $session->opened_at->format('H:i') }} · America/La_Paz</span><span>{{ $session->status === 'open' ? 'Jornada abierta' : 'Jornada cerrada' }}</span></div>
</div>
@php($bob = $balances['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'])
@php($bobCount = $session->counts->firstWhere('currency_code', 'BOB'))
<section class="report-section">
    <h2>Caja en vivo</h2>
    <div class="currency-grid">
        <div class="currency-card"><span>Saldo inicial declarado · Bs</span><strong>{{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong>
            @php($openingRow = $session->balances->firstWhere('currency_code', 'BOB'))
            @if($openingRow?->inherited_amount !== null)<small>Saldo heredado {{ \App\Services\MoneyAmount::localized($openingRow->inherited_amount) }} · diferencia declarada {{ \App\Services\MoneyAmount::localized($openingRow->opening_difference) }}</small>@else<small>Declarado por el trabajador · sin saldo demo aplicado</small>@endif
        </div>
        <div class="currency-card"><span>Efectivo disponible ahora · Bs</span><strong data-cash-available>{{ \App\Services\MoneyAmount::localized($bob['theoretical']) }}</strong>
            @if($session->status === 'open')<small data-cash-status class="font-semibold">{{ $cash_status === 'critical' ? '🔴 Crítico · solicitar reposición a gerencia' : ($cash_status === 'low' ? '🟡 Bajo · solicitar reposición a gerencia' : '🟢 Suficiente') }}</small>@endif
        </div>
        <div class="currency-card"><span>Total pagado en compras hoy · Bs</span><strong>{{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong><small>{{ count($receipts) }} recibo(s) · {{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</small></div>
    </div>
</section>

<section class="report-section">
    <h2>Operaciones y recibos</h2>
    <div class="overflow-x-auto"><table class="report-table">
        <thead><tr><th>Código</th><th>Cliente</th><th>Procedencia</th><th>Peso total (g)</th><th>Precio / g (Bs)</th><th>Subtotal (Bs)</th><th>Fecha</th><th>Hora</th><th>Pago acumulado (g)</th><th>Pago acumulado (Bs)</th><th>Ley (%)</th></tr></thead>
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
                    <td>{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid']) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-cell">Sin recibos registrados en esta jornada.</td></tr>
            @endforelse
        </tbody>
        @if(count($bob_receipts))<tfoot><tr><th colspan="3">Totales del día</th><th>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</th><th></th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</th><th colspan="5"></th></tr></tfoot>@endif
    </table></div>
</section>

@if($legacy_receipts->isNotEmpty())
<section class="report-section"><h2>Operaciones históricas fuera de la política actual · solo auditoría</h2><p class="mb-2 text-sm">Se conservan compras en otras monedas y ventas registradas anteriormente; no se mezclan con los acumulados operativos actuales.</p><div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Código</th><th>Tipo</th><th>Fecha/hora</th><th>Peso (g)</th><th>Importe</th><th>Moneda</th></tr></thead><tbody>@foreach($legacy_receipts as $receipt)<tr><td><a href="{{ route('cash-receipts.show', [$session, $receipt]) }}">{{ $receipt->identifier->code }}</a></td><td>{{ $receipt->operation_type === 'sale' ? 'Venta histórica' : 'Compra histórica' }}</td><td>{{ $receipt->created_at->format('d/m/Y H:i') }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }}</td><td>{{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }}</td><td>{{ $receipt->currency_code }}</td></tr>@endforeach</tbody></table></div></section>
@endif
@if($legacy_movements->isNotEmpty())
<section class="report-section"><h2>Movimientos históricos en otras monedas · solo auditoría</h2><div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Fecha/hora</th><th>Concepto</th><th>Dirección</th><th>Importe</th><th>Moneda</th><th>Responsable</th><th>Referencia</th></tr></thead><tbody>@foreach($legacy_movements as $movement)<tr><td>{{ $movement->occurred_at->format('d/m/Y H:i') }}</td><td>{{ $movement->concept }}</td><td>{{ $movement->direction === 'income' ? 'Ingreso' : 'Egreso' }}</td><td>{{ \App\Services\MoneyAmount::localized($movement->amount) }}</td><td>{{ $movement->currency_code }}</td><td>{{ $movement->createdBy->name }}</td><td>{{ $movement->reference ?? '—' }}</td></tr>@endforeach</tbody></table></div></section>
@endif

<section class="report-section">
    <h2>Gastos y movimientos de caja</h2>
    <div class="overflow-x-auto"><table class="report-table">
        <thead><tr><th>Código interno</th><th>Fecha y hora</th><th>Detalle</th><th>Ingreso (Bs)</th><th>Egreso (Bs)</th><th>Saldo disponible (Bs)</th><th>Responsable</th><th>Referencia</th></tr></thead>
        <tbody>
            @forelse($cash_movements as $movement)
                <tr><td>MOV-{{ str_pad((string) $movement->id, 8, '0', STR_PAD_LEFT) }}</td><td>{{ $movement->occurred_at->format('d/m/Y H:i') }}</td><td>{{ $movement->concept }}</td><td>{{ $movement->direction === 'income' ? \App\Services\MoneyAmount::localized($movement->amount) : '—' }}</td><td>{{ $movement->direction === 'expense' ? \App\Services\MoneyAmount::localized($movement->amount) : '—' }}</td><td>{{ \App\Services\MoneyAmount::localized($movement_balances[$movement->id]) }}</td><td>{{ $movement->createdBy->name }}</td><td>{{ $movement->reference ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="8" class="empty-cell">Sin movimientos manuales. Los recibos ya se cuentan en operaciones.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

@if(!($isPdf ?? false) && $session->status === 'open')
    @can('operate', $session)
        <section class="report-section rounded-xl border border-stone-200 bg-white p-5">
            <h2>Registrar movimiento de caja</h2><p class="mt-1 text-sm text-stone-600">Los ingresos y egresos autorizados actualizan esta caja al guardarse. Los traslados quedan pendientes de conciliación y autorización de gerencia.</p>
            <form class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-5" method="post" action="{{ route('cash-sessions.movements.store', $session) }}">
                @csrf<input type="hidden" name="idempotency_key" value="{{ $movementIdempotencyKey }}">
                <label class="field-label">Tipo<select class="field-input" name="movement_type" id="movement_type" required>
                    <option value="income" @selected(old('movement_type', old('direction')) === 'income')>Otro ingreso</option>
                    <option value="expense" @selected(old('movement_type', old('direction')) === 'expense')>Gasto / otro egreso</option>
                    <option value="transfer_receive" @selected(old('movement_type') === 'transfer_receive')>Dinero recibido de otra sucursal</option>
                    <option value="transfer_send" @selected(old('movement_type') === 'transfer_send')>Dinero enviado a otra sucursal</option>
                </select></label>
                <label class="field-label">Importe en bolivianos<input class="field-input" type="number" name="amount" min="0.01" step="0.01" value="{{ old('amount') }}" required></label>
                <input type="hidden" name="currency_code" value="BOB">
                @php($isTransferType = in_array(old('movement_type'), ['transfer_receive', 'transfer_send'], true))
                <div class="field-label md:col-span-2" id="counterparty-field" @if(!$isTransferType) hidden @endif>
                    <label for="counterparty_branch_name" id="counterparty-label">{{ old('movement_type') === 'transfer_receive' ? '¿De qué sucursal vino el dinero?' : '¿A qué sucursal se envía el dinero?' }}</label>
                    <input class="field-input mt-1" type="text" id="counterparty_branch_name" name="counterparty_branch_name" maxlength="120" value="{{ old('counterparty_branch_name') }}" placeholder="Ej. Sucursal 03" autocomplete="off" @if($isTransferType) required @endif>
                    <small class="field-help">Escribe el nombre o código. Se usa para identificar la sucursal y no autoriza el traslado.</small>
                </div>
                <label class="field-label">Concepto<input class="field-input" name="concept" maxlength="255" value="{{ old('concept') }}" required></label>
                <label class="field-label">Referencia (opcional)<input class="field-input" name="reference" maxlength="100" value="{{ old('reference') }}"></label>
                <div class="md:col-span-2 xl:col-span-5"><button class="button-primary" type="submit">Guardar movimiento</button></div>
            </form>
            <script>
                (() => {
                    const type = document.getElementById('movement_type');
                    const field = document.getElementById('counterparty-field');
                    const name = document.getElementById('counterparty_branch_name');
                    const label = document.getElementById('counterparty-label');
                    const updateCounterpartyField = () => {
                        const receive = type.value === 'transfer_receive';
                        const transfer = receive || type.value === 'transfer_send';
                        field.hidden = !transfer;
                        name.required = transfer;
                        label.textContent = receive ? '¿De qué sucursal vino el dinero?' : '¿A qué sucursal se envía el dinero?';
                    };
                    type.addEventListener('change', updateCounterpartyField);
                    updateCounterpartyField();
                })();
            </script>
        </section>
    @endcan
@endif

<section class="report-section"><h2>Declaraciones de traslados entre sucursales</h2><p class="mb-3 text-sm text-stone-600">Las declaraciones no cambian la caja. Ambas sucursales deben declarar el mismo importe y referencia para conciliarse; gerencia confirma las dos puntas.</p>
    @if($transfer_requests->isNotEmpty())<div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Fecha</th><th>Movimiento</th><th>Origen</th><th>Destino</th><th>Concepto</th><th>Importe (Bs)</th><th>Referencia</th><th>Estado</th></tr></thead><tbody>@foreach($transfer_requests as $transfer)@php($counterpartyName = $transfer->counterparty_branch_name ?: $transfer->counterpartyBranch->name)@php($originName = $transfer->direction === 'send' ? $session->branch_name_snapshot : $counterpartyName)@php($destinationName = $transfer->direction === 'send' ? $counterpartyName : $session->branch_name_snapshot)<tr><td>{{ $transfer->created_at->format('d/m/Y H:i') }}</td><td>{{ $transfer->direction === 'send' ? 'Dinero enviado' : 'Dinero recibido' }}</td><td>{{ $originName }}</td><td>{{ $destinationName }}</td><td>{{ $transfer->concept ?? '—' }}</td><td>{{ \App\Services\MoneyAmount::localized($transfer->amount) }}</td><td>{{ $transfer->reference ?: '—' }}</td><td>{{ ['pending'=>'Pendiente de contraparte','matched'=>'Conciliado · espera gerencia','confirmed'=>'Confirmado','rejected'=>'Rechazado'][$transfer->status] ?? $transfer->status }}</td></tr>@endforeach</tbody></table></div>@else<p class="empty-cell">Sin declaraciones de traslado.</p>@endif
</section>

<section class="report-section">
    <h2>Resumen específico del día · Bs</h2>
    <div class="currency-grid"><div class="currency-card"><span>Saldo inicial</span><strong>{{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong></div><div class="currency-card"><span>Total compras pagadas</span><strong>{{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong></div><div class="currency-card"><span>Otros ingresos</span><strong>{{ \App\Services\MoneyAmount::localized($manual_totals['income']) }}</strong></div><div class="currency-card"><span>Otros egresos / gastos</span><strong>{{ \App\Services\MoneyAmount::localized($manual_totals['expense']) }}</strong></div><div class="currency-card"><span>Recibido de sucursales</span><strong>{{ \App\Services\MoneyAmount::localized($transfer_totals['received']) }}</strong></div><div class="currency-card"><span>Enviado a sucursales</span><strong>{{ \App\Services\MoneyAmount::localized($transfer_totals['sent']) }}</strong></div><div class="currency-card"><span>Gramos comprados</span><strong>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</strong></div><div class="currency-card"><span>Saldo teórico actual</span><strong>{{ \App\Services\MoneyAmount::localized($bob['theoretical']) }}</strong></div>@if($bobCount)<div class="currency-card"><span>Efectivo contado</span><strong>{{ \App\Services\MoneyAmount::localized($bobCount->counted_amount) }}</strong><small>Diferencia de arqueo: {{ \App\Services\MoneyAmount::localized($bobCount->difference_amount) }}</small></div>@endif</div>
</section>

<section class="report-section">
    <h2>Conteo de efectivo en bolivianos</h2>
    @if($session->status === 'closed')
        <div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Denominación</th><th>Cantidad</th><th>Importe (Bs)</th></tr></thead><tbody>
            @foreach(['Billetes de Bs 10' => '10', 'Billetes de Bs 20' => '20', 'Billetes de Bs 50' => '50', 'Billetes de Bs 100' => '100', 'Billetes de Bs 200' => '200', 'Monedas de Bs 0,50' => '0_5', 'Monedas de Bs 1' => '1', 'Monedas de Bs 2' => '2', 'Monedas de Bs 5' => '5'] as $label => $key)
                <tr><td>{{ $label }}</td><td>{{ $bobCount?->denomination_counts[$key] ?? '—' }}</td><td>{{ $bobCount?->denomination_counts ? \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents((['10'=>1000,'20'=>2000,'50'=>5000,'100'=>10000,'200'=>20000,'0_5'=>50,'1'=>100,'2'=>200,'5'=>500][$key]) * $bobCount->denomination_counts[$key])) : '—' }}</td></tr>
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
                        <label class="field-label">{{ $label }}<input class="field-input denomination" type="number" name="denominations[{{ $key }}]" data-denomination="{{ $key }}" min="0" max="1000000" step="1" value="{{ old('denominations.'.$key, 0) }}" required></label>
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
        @if($session->counts->where('currency_code', '!=', 'BOB')->isNotEmpty())<div class="mt-4"><h3 class="font-semibold">Cierres históricos en otras monedas · auditoría</h3><table class="report-table"><thead><tr><th>Moneda</th><th>Teórico</th><th>Contado</th><th>Diferencia</th></tr></thead><tbody>@foreach($session->counts->where('currency_code', '!=', 'BOB') as $historicCount)<tr><td>{{ $historicCount->currency_code }}</td><td>{{ \App\Services\MoneyAmount::localized($historicCount->theoretical_amount) }}</td><td>{{ \App\Services\MoneyAmount::localized($historicCount->counted_amount) }}</td><td>{{ \App\Services\MoneyAmount::localized($historicCount->difference_amount) }}</td></tr>@endforeach</tbody></table></div>@endif
    </section>
@endif

<section class="report-section signature-section"><h2>Firmas</h2><div class="signature-grid"><div class="signature-block"><div class="signature-line"></div><strong>{{ $session->user->name }}</strong><span>Entrega · responsable de caja</span></div><div class="signature-block"><div class="signature-line"></div><strong>{{ $bobCount?->received_by_name ?? 'Pendiente de cierre' }}</strong><span>Recepción y revisión</span></div><div class="signature-block"><div class="signature-line"></div><strong>Sello</strong><span>Comercializadora</span></div></div></section>
