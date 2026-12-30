@if($manager_sheet_pdf ?? false)
    <table class="manager-kpis" aria-label="Resumen diario de todas las sucursales">
        <tbody>
            <tr>
                <td><span class="stat-label">Compras de hoy</span><strong class="stat-value">{{ \App\Services\MoneyAmount::localizedInteger($purchase_count) }}</strong><span class="stat-note">{{ count($daily_reports) }} jornada(s): {{ $open_session_count }} abiertas · {{ $closed_session_count }} cerradas</span></td>
                <td><span class="stat-label">Oro comprado hoy</span><strong class="stat-value">{{ \App\Services\MoneyAmount::localizedDecimal($weight) }} g</strong><span class="stat-note">Peso acumulado de barras en recibos de hoy</span></td>
                <td><span class="stat-label">Valor de compras de hoy</span><strong class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($purchase_value) }}</strong><span class="stat-note">Barras Bs {{ \App\Services\MoneyAmount::localized($bar_subtotal) }} · ajustes Bs {{ \App\Services\MoneyAmount::localized($adjustments) }}</span></td>
            </tr>
            <tr>
                <td><span class="stat-label">Pendiente en toda la empresa</span><strong class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($pending_amount) }}</strong><span class="stat-note">{{ $pending_count }} compra(s) pendiente(s), incluidas jornadas anteriores</span></td>
                <td><span class="stat-label">Saldo esperado en las cajas</span><strong class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($cash_expected) }}</strong><span class="stat-note">Suma de los saldos reportados por cada jornada de hoy</span></td>
                <td><span class="stat-label">Efectivo contado en cierres</span><strong class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($cash_counted) }}</strong><span class="stat-note">Diferencia acumulada: Bs {{ \App\Services\MoneyAmount::localizedDecimal($cash_difference, 2, 2) }}</span></td>
            </tr>
        </tbody>
    </table>
@else
    <section class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Resumen diario de todas las sucursales">
        <article class="stat-card"><p class="stat-label">Compras de hoy</p><p class="stat-value">{{ \App\Services\MoneyAmount::localizedInteger($purchase_count) }}</p><p class="stat-note">{{ count($daily_reports) }} jornada(s): {{ $open_session_count }} abiertas · {{ $closed_session_count }} cerradas</p></article>
        <article class="stat-card"><p class="stat-label">Oro comprado hoy</p><p class="stat-value">{{ \App\Services\MoneyAmount::localizedDecimal($weight) }} g</p><p class="stat-note">Peso acumulado de barras en recibos de hoy</p></article>
        <article class="stat-card"><p class="stat-label">Valor de compras de hoy</p><p class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($purchase_value) }}</p><p class="stat-note">Barras Bs {{ \App\Services\MoneyAmount::localized($bar_subtotal) }} · ajustes Bs {{ \App\Services\MoneyAmount::localized($adjustments) }}</p></article>
        <article class="stat-card"><p class="stat-label">Pendiente en toda la empresa</p><p class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($pending_amount) }}</p><p class="stat-note">{{ $pending_count }} compra(s) pendiente(s), incluidas jornadas anteriores</p></article>
        <article class="stat-card"><p class="stat-label">Saldo esperado en las cajas</p><p class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($cash_expected) }}</p><p class="stat-note">Suma de los saldos reportados por cada jornada de hoy</p></article>
        <article class="stat-card"><p class="stat-label">Efectivo contado en cierres</p><p class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($cash_counted) }}</p><p class="stat-note">Diferencia acumulada: Bs {{ \App\Services\MoneyAmount::localizedDecimal($cash_difference, 2, 2) }}</p></article>
    </section>
@endif

<section class="report-section">
    <h2>Operaciones y recibos</h2>
    <div class="overflow-x-auto"><table class="report-table" style="min-width: 1800px;">
        <thead><tr><th>Sucursal</th><th>Trabajador</th><th>Caja</th><th>Código</th><th>Cliente</th><th>Barra</th><th>Peso (g)</th><th>Precio por gramo (Bs)</th><th>Subtotal de barra (Bs)</th><th>Ajuste acumulado (Bs)</th><th>Total recibo (Bs)</th><th>Fecha</th><th>Hora</th><th>Pago acumulado (g)</th><th>Pago acumulado (Bs)</th><th>Pagado (Bs)</th><th>Pendiente (Bs)</th><th>Ley (%)</th><th>Estado</th></tr></thead>
        <tbody>
            @php($hasOperations = false)
            @foreach($daily_reports as $daily)
                @php($session = $daily['session'])
                @php($report = $daily['report'])
                @foreach($report['bob_receipts'] as $receipt)
                    @php($hasOperations = true)
                    @php($receiptItems = $receipt->items->isNotEmpty() ? $receipt->items : collect([null]))
                    @php($receiptItemCount = $receiptItems->count())
                    @foreach($receiptItems as $itemIndex => $item)
                        <tr>
                            @if($itemIndex === 0)
                                <td rowspan="{{ $receiptItemCount }}">{{ $session->branch_name_snapshot }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ $session->user->name }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ $session->cash_drawer_name_snapshot }}</td>
                                <td rowspan="{{ $receiptItemCount }}"><a class="font-semibold text-orange-700 underline" href="{{ route('cash-receipts.show', [$session, $receipt]) }}">{{ $receipt->identifier->code }}</a></td>
                                <td rowspan="{{ $receiptItemCount }}">{{ $receipt->customer_name ?? 'Cliente ocasional' }}</td>
                            @endif
                            <td>{{ $item?->position ?? 1 }}</td>
                            <td>{{ \App\Services\MoneyAmount::localizedDecimal($item?->weight_grams ?? $receipt->weight_total) }}</td>
                            <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($item?->price_per_gram ?? $receipt->price_per_gram, 0) }}</td>
                            <td>{{ \App\Services\MoneyAmount::localized($item?->subtotal ?? $report['receipt_running'][$receipt->id]['bar_subtotal']) }}</td>
                            @if($itemIndex === 0)
                                <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['adjustment']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['subtotal']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ $receipt->created_at->format('d/m/Y') }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ $receipt->created_at->format('H:i') }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localizedDecimal($report['receipt_running'][$receipt->id]['weight']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['paid_cumulative']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['paid']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['pending']) }}</td>
                            @endif
                            <td>{{ \App\Services\MoneyAmount::localizedDecimal($item?->gold_purity ?? $receipt->gold_purity) }}</td>
                            @if($itemIndex === 0)<td rowspan="{{ $receiptItemCount }}">{{ $report['receipt_running'][$receipt->id]['payment_status'] }}</td>@endif
                        </tr>
                    @endforeach
                @endforeach
            @endforeach
            @if(!$hasOperations)<tr><td colspan="19" class="empty-cell">No hay compras registradas hoy.</td></tr>@endif
        </tbody>
        @if($purchase_count > 0)
            <tfoot><tr><th colspan="6">Totales de las jornadas de hoy</th><th>{{ \App\Services\MoneyAmount::localizedDecimal($weight) }} g</th><th></th><th>Bs {{ \App\Services\MoneyAmount::localized($bar_subtotal) }}</th><th>Bs {{ \App\Services\MoneyAmount::localized($adjustments) }}</th><th>Bs {{ \App\Services\MoneyAmount::localized($purchase_value) }}</th><th colspan="5"></th><th>Bs {{ \App\Services\MoneyAmount::localized($daily_pending) }}</th><th colspan="2"></th></tr></tfoot>
        @endif
    </table></div>
</section>

<section class="report-section">
    <h2>Control de pendientes</h2>
    <p class="mb-3 text-sm text-stone-600">Incluye todas las compras pendientes de las sucursales, incluso si se registraron antes de hoy.</p>
    <div class="overflow-x-auto"><table class="report-table" style="min-width: 1250px;">
        <thead><tr><th>Código</th><th>Fecha de compra</th><th>Trabajador</th><th>Sucursal</th><th>Caja</th><th>Cliente</th><th>Valor de compra (Bs)</th><th>Pagado (Bs)</th><th>Falta pagar (Bs)</th><th>Estado</th><th>Último pago</th><th>Acción</th></tr></thead>
        <tbody>
            @forelse($pending_receipts as $receipt)
                <tr>
                    <td><a class="font-semibold text-orange-700 underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">{{ $receipt->identifier->code }}</a></td>
                    <td>{{ $receipt->cashSession->work_date->format('d/m/Y') }}</td>
                    <td>{{ $receipt->cashSession->user->name }}</td>
                    <td>{{ $receipt->cashSession->branch_name_snapshot }}</td>
                    <td>{{ $receipt->cashSession->cash_drawer_name_snapshot }}</td>
                    <td>{{ $receipt->customer_name ?? 'Cliente ocasional' }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</td>
                    <td class="font-semibold text-rose-700">Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</td>
                    <td>{{ $receipt->payment_status }}</td>
                    <td>{{ $receipt->last_paid_at?->format('d/m/Y H:i') ?? 'Sin pagos' }}</td>
                    <td><a class="text-orange-700 underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">Ver recibo</a></td>
                </tr>
            @empty
                <tr><td colspan="12" class="empty-cell">No hay compras pendientes de pago.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

<section class="report-section">
    <h2>Gastos y movimientos de caja</h2>
    <div class="overflow-x-auto"><table class="report-table" style="min-width: 1550px;">
        <thead><tr><th>Sucursal</th><th>Trabajador</th><th>Caja</th><th>Código</th><th>Fecha y hora</th><th>Detalle</th><th>Ingreso (Bs)</th><th>Egreso (Bs)</th><th>Abonos a pendientes (Bs)</th><th>Saldo en esa caja (Bs)</th><th>Recibido de sucursal</th><th>Enviado a sucursal</th><th>Observaciones</th></tr></thead>
        <tbody>
            @forelse($movement_rows as $row)
                @php($session = $row['session'])
                @php($entry = $row['entry'])
                <tr>
                    <td>{{ $session->branch_name_snapshot }}</td>
                    <td>{{ $session->user->name }}</td>
                    <td>{{ $session->cash_drawer_name_snapshot }}</td>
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
                <tr><td colspan="13" class="empty-cell">No hay movimientos ni aperturas de caja hoy.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

<section class="report-section">
    <h2>Conteo de efectivo en bolivianos</h2>
    <div class="overflow-x-auto"><table class="report-table">
        <thead><tr><th>Sucursal</th><th>Trabajador</th><th>Caja</th><th>Jornada</th><th>Saldo esperado (Bs)</th><th>Efectivo contado (Bs)</th><th>Diferencia (Bs)</th><th>Fecha de cierre</th></tr></thead>
        <tbody>
            @forelse($cash_count_rows as $daily)
                @php($session = $daily['session'])
                @php($report = $daily['report'])
                <tr>
                    <td>{{ $session->branch_name_snapshot }}</td>
                    <td>{{ $session->user->name }}</td>
                    <td>{{ $session->cash_drawer_name_snapshot }}</td>
                    <td>{{ $session->status === 'open' ? 'Abierta' : 'Cerrada' }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($report['cash_theoretical']) }}</td>
                    <td>{{ $report['cash_counted'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($report['cash_counted']) : 'Pendiente al cierre' }}</td>
                    <td>{{ $report['cash_close_difference'] !== null ? 'Bs '.\App\Services\MoneyAmount::localizedDecimal($report['cash_close_difference'], 2, 2) : '—' }}</td>
                    <td>{{ $session->closed_at?->format('d/m/Y H:i') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-cell">No hay jornadas registradas hoy.</td></tr>
            @endforelse
        </tbody>
    </table></div>

    @if(count($denomination_rows))
        <p class="mt-3 text-sm text-stone-600">El detalle por denominaciÃ³n muestra el conteo original registrado al cierre. Si hubo una rectificaciÃ³n, el resumen superior muestra el importe corregido.</p>
        <h3 class="mt-6 text-base font-semibold">Detalle de billetes y monedas</h3>
        <div class="mt-3 overflow-x-auto"><table class="report-table">
            <thead><tr><th>Sucursal</th><th>Trabajador</th><th>Caja</th><th>Denominación</th><th>Sueltos</th><th>Fajos</th><th>Paquetes</th><th>Total de piezas</th><th>Importe (Bs)</th></tr></thead>
            <tbody>
                @foreach($denomination_rows as $row)
                    <tr>
                        <td>{{ $row['session']->branch_name_snapshot }}</td>
                        <td>{{ $row['session']->user->name }}</td>
                        <td>{{ $row['session']->cash_drawer_name_snapshot }}</td>
                        <td>{{ $row['label'] }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedInteger($row['loose']) }}</td>
                        <td>{{ $row['bundles'] !== null ? \App\Services\MoneyAmount::localizedInteger($row['bundles']) : '—' }}</td>
                        <td>{{ $row['packages'] !== null ? \App\Services\MoneyAmount::localizedInteger($row['packages']) : '—' }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedInteger($row['pieces']) }}</td>
                        <td>Bs {{ \App\Services\MoneyAmount::localized($row['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
