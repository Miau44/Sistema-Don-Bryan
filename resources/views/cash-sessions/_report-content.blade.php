<div class="report-heading">
    <div><p class="report-kicker">Reporte diario · bolivianos</p><h1>{{ $session->branch_name_snapshot }}</h1><p>{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }} · {{ $session->user->name }}</p></div>
    <div class="report-date"><strong>{{ $session->work_date->format('d/m/Y') }}</strong><span>{{ $session->opened_at->format('H:i') }} · America/La_Paz</span><span>{{ $session->status === 'open' ? 'Jornada abierta' : 'Jornada cerrada' }}</span></div>
</div>
@php($bob = $balances['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'])
@php($bobCount = $session->counts->firstWhere('currency_code', 'BOB'))
<section class="report-section" data-cash-dashboard>
    <h2>Caja en vivo</h2>
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <article class="currency-card"><span>Dinero disponible según caja · Bs</span><strong data-cash-available>{{ \App\Services\MoneyAmount::localized($cash_real) }}</strong>
            @if($session->status === 'open')<small data-cash-status class="font-semibold">{{ $cash_status === 'critical' ? 'Requiere reposición' : ($cash_status === 'low' ? 'Saldo bajo' : 'Disponible') }}</small>@endif
        </article>
        <article class="currency-card"><span>Dinero que debemos a clientes · Bs</span><strong class="text-red-800" data-cash-pending>{{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }}</strong><small>{{ $pending_totals['count'] }} compra(s) pendiente(s)</small></article>
        <article class="currency-card"><span>Dinero que falta conseguir · Bs</span><strong class="{{ \App\Services\MoneyAmount::toCents($cash_to_get) > 0 ? 'text-red-800' : 'text-stone-900' }}" data-cash-to-get>{{ \App\Services\MoneyAmount::localized($cash_to_get) }}</strong></article>
        <article class="currency-card"><span>Total comprado hoy · Bs</span><strong data-purchased-today>{{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong><small>{{ count($bob_receipts) }} compra(s)</small></article>
    </div>
    <div class="mt-3 flex flex-wrap gap-x-8 gap-y-2 rounded-lg bg-stone-50 px-4 py-3 text-sm text-stone-700">
        <span>Saldo inicial: <strong data-opening-cash>Bs {{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong></span>
        <span>Pagos realizados hoy desde caja: <strong data-paid-today>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong></span>
    </div>
    <div data-cash-projection class="mt-3 rounded-xl border px-4 py-3 {{ str_starts_with($cash_projected, '-') ? 'border-red-700 bg-red-100 text-red-950' : 'border-stone-200 bg-white text-stone-900' }}" aria-live="polite">
        <p class="font-bold">Si pagamos todo lo pendiente, quedarían: Bs <span data-cash-projected>{{ \App\Services\MoneyAmount::localized($cash_projected) }}</span></p>
        <p data-cash-shortfall-message class="mt-1 font-bold {{ str_starts_with($cash_projected, '-') ? '' : 'hidden' }}">Falta dinero para terminar de pagar las compras</p>
    </div>
</section>

<section class="report-section">
    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
        <div><h2>Dinero solicitado a Gerencia</h2><p class="mt-1 text-sm text-stone-600">Una autorización no cambia la caja. El dinero cuenta cuando la responsable registra que lo recibió físicamente.</p></div>
        @if($session->status === 'open')@can('operate', $session)<a class="nav-link" href="{{ route('cash-management-funding-requests.index') }}">Seguimiento de solicitudes</a>@endcan @endif
    </div>
    @if($session->status === 'open')
        @can('operate', $session)
            <form class="form-card mb-4 grid gap-4 md:grid-cols-3" method="post" action="{{ route('cash-management-funding-requests.store', $session) }}">
                @csrf<input type="hidden" name="idempotency_key" value="{{ $fundingRequestIdempotencyKey }}">
                <label class="field-label">Importe adicional solicitado (Bs)
                    <input class="field-input" type="text" inputmode="decimal" data-format-number="2" name="amount_requested" value="{{ old('amount_requested', \App\Services\MoneyAmount::toCents($cash_to_get) > 0 ? \App\Services\MoneyAmount::localized($cash_to_get) : '') }}" required>
                </label>
                <label class="field-label md:col-span-2">¿Para qué se necesita?<input class="field-input" name="reason" maxlength="255" value="{{ old('reason') }}" required></label>
                <div class="md:col-span-3"><button class="button-secondary" type="submit">Solicitar dinero a Gerencia</button></div>
            </form>
        @endcan
    @endif
    <div class="overflow-x-auto">
        <table class="report-table">
            <thead><tr><th>Solicitud</th><th>Fecha</th><th>Importe solicitado (Bs)</th><th>Recibido físicamente (Bs)</th><th>Falta recibir (Bs)</th><th>Estado</th><th>Decidió</th></tr></thead>
            <tbody>
                @forelse($fundingRequests as $fundingRequest)
                    <tr>
                        <td>{{ $fundingRequest->request_code }}</td>
                        <td>{{ $fundingRequest->requested_at->format('d/m/Y H:i') }}</td>
                        <td>Bs {{ \App\Services\MoneyAmount::localized($fundingRequest->amount_requested) }}</td>
                        <td>Bs {{ \App\Services\MoneyAmount::localized($fundingRequest->amount_received) }}</td>
                        <td>Bs {{ \App\Services\MoneyAmount::localized($fundingRequest->remaining_amount) }}</td>
                        <td>{{ $fundingRequest->status_label }}</td>
                        <td>{{ $fundingRequest->authorizedBy?->name ?? 'Pendiente' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty-cell">Aún no has solicitado fondos a Gerencia en esta jornada.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($session->status === 'open' && config('cash.management_contributions_enabled') && $receivableFundingRequests->isNotEmpty())
        @can('operate', $session)
            <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-4">
                <h3 class="font-semibold">Registrar dinero de Gerencia recibido</h3>
                <p class="mt-1 text-sm text-stone-600">Usa este formulario solo después de recibir físicamente el dinero autorizado. No crea una salida automática en otra caja.</p>
                <div class="mt-3 grid gap-3">
                    @foreach($receivableFundingRequests as $fundingRequest)
                        <form class="grid gap-3 rounded-md bg-white p-3 md:grid-cols-4" method="post" action="{{ route('cash-management-funding-requests.receive', $session) }}">
                            @csrf
                            <input type="hidden" name="funding_request_id" value="{{ $fundingRequest->id }}">
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <label class="field-label">Solicitud {{ $fundingRequest->request_code }} · Falta recibir Bs {{ \App\Services\MoneyAmount::localized($fundingRequest->remaining_amount) }}
                                <input class="field-input" type="text" inputmode="decimal" data-format-number="2" name="amount" required>
                            </label>
                            <label class="field-label">Quién entregó el dinero
                                <input class="field-input" name="external_income_name" maxlength="160" value="Gerencia" required>
                            </label>
                            <div class="flex items-end"><button class="button-secondary" type="submit">Confirmar recepción</button></div>
                        </form>
                    @endforeach
                </div>
            </div>
        @endcan
    @endif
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
        @if(count($bob_receipts))<tfoot><tr><th colspan="3">Totales del día</th><th>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</th><th></th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</th><th colspan="5"></th><th>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['pending']) }}</th><th>{{ $receipt_totals['average_purity'] !== null ? \App\Services\MoneyAmount::localizedDecimal($receipt_totals['average_purity']).' %' : '—' }}</th><th></th></tr></tfoot>@endif
    </table></div>
</section>

<section class="report-section">
    <h2>Control de pendientes</h2>
    @include('cash-receipts._pending-table', ['pending_receipts' => $pending_receipts])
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
                    <td>@if($entry['movement'])<a class="font-semibold text-amber-800 underline" href="{{ route('cash-sessions.movements.show', [$session, $entry['movement']]) }}">{{ $entry['code'] }}</a>@else{{ $entry['code'] }}@endif</td>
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
                    <input class="field-input" type="text" inputmode="decimal" data-format-number="2" name="amount" value="{{ old('amount') }}" required>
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
                    <input class="field-input" type="text" name="counterparty_branch_name" maxlength="120" value="{{ old('counterparty_branch_name') }}" placeholder="Escribe el nombre de la sucursal" autocomplete="off" disabled>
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
                @error('counterparty_selection')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('other_person_name')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                @error('counterparty_branch_name')<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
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
                    const branchName = form?.querySelector('[name="counterparty_branch_name"]');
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
                        branchName.disabled = !isBranch;
                        branchName.required = isBranch;
                        branchLabel.textContent = reason.value === 'branch_receive'
                            ? 'Sucursal de donde llegó el dinero'
                            : 'Sucursal a donde se envía el dinero';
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
