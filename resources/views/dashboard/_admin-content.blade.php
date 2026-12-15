@php
    $money = static fn (?string $amount): string => $amount === null ? '—' : 'Bs '.\App\Services\MoneyAmount::localized($amount);
    $unitMoney = static fn (?string $amount): string => $amount === null ? '—' : 'Bs '.\App\Services\MoneyAmount::localizedRoundedDecimal($amount, 0);
    $weight = static fn (?string $amount): string => $amount === null ? '—' : \App\Services\MoneyAmount::localizedDecimal($amount, 2, 6);
    $percent = static fn (?string $amount): string => $amount === null ? '—' : \App\Services\MoneyAmount::localizedDecimal($amount, 2, 6).'%';
    $data = $managementDashboardData;
    $cashDisplay = $data['cash_complete'] ? $data['cash_available'] : $data['cash_available_known_subtotal'];
    $cashStatus = $data['cash_complete']
        ? $data['cash_known_drawer_count'].' de '.$data['cash_drawer_count'].' cajas con saldo identificable'
        : ($data['cash_known_drawer_count'] > 0
            ? 'Subtotal parcial de '.$data['cash_known_drawer_count'].' de '.$data['cash_drawer_count'].' cajas; falta verificar el resto'
            : 'Sin saldos identificables; revisa las cajas pendientes');
    $emptyAcquisitionRange = $data['period_totals']['acquisition_count'] === 0;
@endphp

@vite('resources/css/receipt-detail.css')

<div id="management-dashboard-data" class="management-dashboard" data-updated-at="{{ $data['updated_at']->format('d/m/Y H:i:s') }}">
    <header class="management-dashboard-heading">
        <div class="management-dashboard-title-wrap">
            <span class="management-dashboard-mark"><x-cash-receipt-icon name="bars"/></span>
            <div>
                <p class="eyebrow">{{ $data['current_date']->format('d/m/Y') }} · America/La_Paz</p>
                <h1 class="page-title">Control de inversiones en oro</h1>
                <p class="management-dashboard-subtitle">Resumen de adquisiciones y control de efectivo de todas las sucursales.</p>
            </div>
        </div>
        <div class="management-dashboard-actions">
            <div class="management-dashboard-meta" aria-live="polite">
                <span><strong>{{ $data['active_branch_count'] }}</strong> sucursales activas</span>
                <span>Actualizado {{ $data['updated_at']->format('H:i:s') }}</span>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="button-secondary" href="{{ route('cash-sessions.global-report') }}">Reporte diario</a>
                <a class="button-secondary" href="{{ route('cash-sessions.index') }}">Jornadas y cajas</a>
                <button class="button-secondary" type="button" data-dashboard-refresh>Actualizar datos</button>
            </div>
        </div>
    </header>

    <section class="management-filter-card" aria-label="Filtros del desglose gerencial">
        <form method="get" action="{{ route('dashboard') }}" class="management-filter-form" data-dashboard-filter>
            <label>Período
                <select name="period">
                    @foreach(['today' => 'Hoy', 'yesterday' => 'Ayer', 'week' => 'Esta semana', 'month' => 'Este mes', 'last30' => 'Últimos 30 días', 'all' => 'Histórico', 'custom' => 'Rango personalizado'] as $key => $label)
                        <option value="{{ $key }}" @selected($data['filters']['period'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sucursal
                <select name="branch_id">
                    <option value="">Todas las sucursales</option>
                    @foreach($data['branch_options'] as $branch)
                        <option value="{{ $branch->id }}" @selected($data['filters']['branch_id'] === (int) $branch->id)>{{ $branch->code }} · {{ $branch->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Desde
                <input type="date" name="from" value="{{ $data['filters']['from'] }}" @required($data['filters']['period'] === 'custom')>
            </label>
            <label>Hasta
                <input type="date" name="to" value="{{ $data['filters']['to'] }}" @required($data['filters']['period'] === 'custom')>
            </label>
            <label>Evolución diaria
                <select name="purchase_days">
                    @foreach([7 => '7 días', 15 => '15 días', 30 => '30 días'] as $days => $label)
                        <option value="{{ $days }}" @selected($data['history_days'] === $days)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button-primary" type="submit">Aplicar filtros</button>
        </form>
        <p>Período activo: <strong>{{ $data['filters']['period_label'] }}</strong>. El efectivo es el saldo a la fecha de consulta; el período filtra movimientos, adquisiciones, tabla y gráficos. Los ocho indicadores superiores abarcan todas las sucursales.</p>
    </section>

    <section class="management-primary-section" aria-labelledby="management-primary-title">
        <div class="management-section-heading">
            <div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="wallet"/></span><div><p class="management-section-kicker">Resumen gerencial consolidado</p><h2 id="management-primary-title">Efectivo y adquisiciones de oro</h2></div></div>
            <span class="management-section-note">Los saldos parciales se identifican como tales y no se presentan como total consolidado.</span>
        </div>
        <div class="management-primary-grid">
            <article class="management-kpi-card is-cash">
                <span class="management-kpi-label"><x-cash-receipt-icon name="wallet"/>Efectivo disponible en cajas</span>
                <strong>{{ $money($cashDisplay) }}</strong>
                <small class="{{ $data['cash_complete'] ? 'is-verified' : 'is-partial' }}">{{ $cashStatus }}</small>
                @if($data['cash_missing_details'] !== [])
                    <details class="management-missing-cash"><summary>Ver cajas sin saldo verificable ({{ count($data['cash_missing_details']) }})</summary><ul>
                        @foreach($data['cash_missing_details'] as $issue)
                            <li><strong>{{ $issue['branch'] }}@if($issue['drawer']) · {{ $issue['drawer'] }}@endif</strong><span>{{ $issue['reason'] }}</span></li>
                        @endforeach
                    </ul></details>
                @endif
            </article>
            <article class="management-kpi-card"><span class="management-kpi-label"><x-cash-receipt-icon name="coins"/>Inversión acumulada en compras</span><strong>{{ $money($data['lifetime']['amount']) }}</strong><small>Valor vigente de recibos confirmados</small></article>
            <article class="management-kpi-card"><span class="management-kpi-label"><x-cash-receipt-icon name="weight"/>Peso bruto acumulado</span><strong>{{ $weight($data['lifetime']['gross_weight']) }} g</strong><small>Suma del peso actual de las barras confirmadas</small></article>
            <article class="management-kpi-card"><span class="management-kpi-label"><x-cash-receipt-icon name="scale"/>Oro fino acumulado adquirido</span><strong>{{ $weight($data['lifetime']['fine_weight']) }} g</strong><small>Calculado por barra con su ley registrada</small></article>
            <article class="management-kpi-card"><span class="management-kpi-label"><x-cash-receipt-icon name="calendar"/>Compras acumuladas del mes</span><strong>{{ $money($data['month']['amount']) }}</strong><small>{{ $data['month']['count'] }} operaciones confirmadas desde el {{ $data['current_date']->startOfMonth()->format('d/m/Y') }}</small></article>
            <article class="management-kpi-card"><span class="management-kpi-label"><x-cash-receipt-icon name="movement"/>Dinero en tránsito</span><strong>{{ $money($data['transit_amount']) }}</strong><small>{{ $data['transit_count'] }} traslados de salida pendientes de recepción</small></article>
            <article class="management-kpi-card is-pending"><span class="management-kpi-label"><x-cash-receipt-icon name="pending"/>Pendiente de pago por compras</span><strong>{{ $money($data['pending_amount']) }}</strong><small>{{ $data['pending_count'] }} recibos confirmados con saldo pendiente</small></article>
            <article class="management-kpi-card"><span class="management-kpi-label"><x-cash-receipt-icon name="receipt"/>Adquisiciones confirmadas</span><strong>{{ \App\Services\MoneyAmount::localizedInteger($data['lifetime']['count']) }}</strong><small>Total histórico de operaciones válidas</small></article>
        </div>
    </section>

    <section class="management-purchases-section" aria-labelledby="management-purchases-title">
        <div class="management-section-heading">
            <div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="bars"/></span><div><p class="management-section-kicker">Recibos vigentes confirmados</p><h2 id="management-purchases-title">Adquisiciones de oro</h2></div></div>
            <span class="management-section-note">Los importes incluyen el total vigente de cada recibo; las versiones anteriores del historial no se suman otra vez.</span>
        </div>
        <div class="management-purchase-grid management-acquisition-period-grid">
            @foreach([
                ['label' => 'Compras de hoy', 'summary' => $data['today']],
                ['label' => 'Compras de ayer', 'summary' => $data['yesterday']],
                ['label' => 'Compras de esta semana', 'summary' => $data['week']],
                ['label' => 'Compras de este mes', 'summary' => $data['month']],
                ['label' => 'Compras acumuladas', 'summary' => $data['lifetime']],
            ] as $card)
                <article class="management-purchase-card"><span class="management-purchase-label"><x-cash-receipt-icon name="coins"/>{{ $card['label'] }}</span><strong>{{ $money($card['summary']['amount']) }}</strong><small>{{ $card['summary']['count'] }} adquisiciones · Peso fino {{ $weight($card['summary']['fine_weight']) }} g</small></article>
            @endforeach
            <article class="management-purchase-card"><span class="management-purchase-label"><x-cash-receipt-icon name="movement"/>Efectivo pagado acumulado</span><strong>{{ $money($data['payments']['lifetime']) }}</strong><small>Pagos y abonos registrados; independiente del valor total adquirido</small></article>
        </div>
        <div class="management-quality-grid">
            <article><span>Peso bruto acumulado</span><strong>{{ $weight($data['lifetime']['gross_weight']) }} g</strong></article>
            <article><span>Oro fino acumulado</span><strong>{{ $weight($data['lifetime']['fine_weight']) }} g</strong></article>
            <article><span>Ley promedio ponderada</span><strong>{{ $percent($data['lifetime']['weighted_purity']) }}</strong><small>Oro fino ÷ peso bruto × 100</small></article>
            <article><span>Precio promedio por gramo bruto</span><strong>{{ $unitMoney($data['lifetime']['weighted_price']) }}</strong><small>Subtotal de barras ÷ peso bruto; excluye ajustes adicionales</small></article>
        </div>
        <p class="management-calculation-note">El oro fino se suma barra por barra: peso bruto × ley ÷ 100. El precio promedio está expresado por gramo bruto y usa los subtotales base de las barras, separado de los ajustes del recibo.</p>
    </section>

    <section class="management-cashflow-section" aria-labelledby="management-cashflow-title">
        <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="movement"/></span><div><p class="management-section-kicker">Flujo de efectivo registrado</p><h2 id="management-cashflow-title">Ingresos, egresos y traslados</h2></div></div><span class="management-section-note">Ingresos y egresos excluyen pagos de compras y traslados internos; se muestran por separado.</span></div>
        <div class="management-flow-grid">
            <article><span>Ingresos externos de hoy</span><strong>{{ $money(\App\Services\MoneyAmount::fromCents($data['cash_flow_today']['income_cents'])) }}</strong></article>
            <article><span>Otros egresos de hoy</span><strong>{{ $money(\App\Services\MoneyAmount::fromCents($data['cash_flow_today']['expense_cents'])) }}</strong></article>
            <article><span>Ingresos externos del mes</span><strong>{{ $money(\App\Services\MoneyAmount::fromCents($data['cash_flow_month']['income_cents'])) }}</strong></article>
            <article><span>Otros egresos del mes</span><strong>{{ $money(\App\Services\MoneyAmount::fromCents($data['cash_flow_month']['expense_cents'])) }}</strong></article>
            <article><span>Pagos de compras hoy</span><strong>{{ $money($data['payments']['today']) }}</strong></article>
            <article><span>Pagos de compras del mes</span><strong>{{ $money($data['payments']['month']) }}</strong></article>
            <article><span>Traslados enviados · período</span><strong>{{ $money($data['period_totals']['transfers_sent']) }}</strong></article>
            <article><span>Traslados recibidos · período</span><strong>{{ $money($data['period_totals']['transfers_received']) }}</strong></article>
            <article class="is-warning"><span>Traslados pendientes de confirmación</span><strong>{{ $money($data['transit_amount']) }}</strong></article>
        </div>
    </section>

    <section class="management-branch-section" aria-labelledby="management-branch-title">
        <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="branch"/></span><div><p class="management-section-kicker">{{ $data['filters']['period_label'] }} · {{ $data['filters']['branch_id'] ? 'Sucursal seleccionada' : 'Todas las sucursales' }}</p><h2 id="management-branch-title">Resumen financiero por sucursal</h2></div></div><span class="management-section-note">El efectivo disponible es el saldo a la fecha de consulta. Los saldos pendientes de pago corresponden al total vigente de compras confirmadas.</span></div>
        <div class="management-table-wrap">
            <table class="management-table management-financial-table">
                <thead><tr><th>Sucursal</th><th>Efectivo disponible</th><th>Ingresos del período</th><th>Egresos del período</th><th>Oro adquirido</th><th>Peso bruto (g)</th><th>Oro fino (g)</th><th>Ley prom. (%)</th><th>Precio prom. (Bs/g bruto)</th><th>Adquisiciones</th><th>Pendiente de pago</th></tr></thead>
                <tbody>
                    @forelse($data['period_rows'] as $row)
                        <tr>
                            <td><strong>{{ $row['branch']->name }}</strong><small>{{ $row['branch']->code }} · {{ $row['branch']->is_active ? 'Activa' : 'Inactiva' }}</small></td>
                            <td class="management-number">
                                {{ $money($row['cash_available']) }}
                                <small class="{{ $row['cash_complete'] ? 'is-verified' : 'is-partial' }}">{{ $row['cash_complete'] ? 'Saldo identificable' : ($row['cash_known_drawer_count'] > 0 ? 'Subtotal parcial' : 'Sin saldo verificable') }} · {{ $row['cash_known_drawer_count'] }}/{{ $row['cash_drawer_count'] }} cajas</small>
                                @if($row['cash_details'] !== [])
                                    <details class="management-drawer-details"><summary>Ver detalle de cajas</summary><ul>@foreach($row['cash_details'] as $drawerInfo)<li><strong>{{ $drawerInfo['drawer']->name }}:</strong> {{ $money($drawerInfo['amount']) }} <small>{{ $drawerInfo['source'] ?? $drawerInfo['reason'] }}</small><small>Movimientos del período: ingresos {{ $money($drawerInfo['period_income']) }} · egresos {{ $money($drawerInfo['period_expense']) }}</small></li>@endforeach</ul></details>
                                @endif
                            </td>
                            <td class="management-number">{{ $money($row['income']) }}</td>
                            <td class="management-number">{{ $money($row['expense']) }}</td>
                            <td class="management-number">{{ $money($row['purchase_amount']) }}<small>Base {{ $money($row['purchase_base_amount']) }} · ajustes {{ $money($row['purchase_adjustments']) }}</small></td>
                            <td class="management-number">{{ $weight($row['gross_weight']) }}</td>
                            <td class="management-number">{{ $weight($row['fine_weight']) }}</td>
                            <td class="management-number">{{ $percent($row['weighted_purity']) }}</td>
                            <td class="management-number">{{ $unitMoney($row['weighted_price']) }}</td>
                            <td class="management-number">{{ \App\Services\MoneyAmount::localizedInteger($row['acquisition_count']) }}</td>
                            <td class="management-number">{{ $money($row['pending_payment']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="management-table-empty">No hay sucursales que coincidan con el filtro.</td></tr>
                    @endforelse
                </tbody>
                @if($data['period_rows'] !== [])
                    <tfoot><tr>
                        <th>{{ $data['filters']['branch_id'] ? 'TOTAL SUCURSAL FILTRADA' : ($data['period_totals']['cash_complete'] ? 'TOTAL CONSOLIDADO' : 'SUBTOTAL CONOCIDO · TOTAL PARCIAL') }}</th>
                        <th class="management-number">{{ $money($data['period_totals']['cash_known_subtotal']) }}<small>{{ $data['period_totals']['cash_known_drawer_count'] }}/{{ $data['period_totals']['cash_drawer_count'] }} cajas con saldo identificable</small></th>
                        <th class="management-number">{{ $money($data['period_totals']['income']) }}</th>
                        <th class="management-number">{{ $money($data['period_totals']['expense']) }}</th>
                        <th class="management-number">{{ $money($data['period_totals']['acquisition_amount']) }}<small>Base {{ $money($data['period_totals']['acquisition_base_amount']) }} · ajustes {{ $money($data['period_totals']['acquisition_adjustments']) }}</small></th>
                        <th class="management-number">{{ $weight($data['period_totals']['gross_weight']) }}</th>
                        <th class="management-number">{{ $weight($data['period_totals']['fine_weight']) }}</th>
                        <th class="management-number">{{ $percent($data['period_totals']['weighted_purity']) }}</th>
                        <th class="management-number">{{ $unitMoney($data['period_totals']['weighted_price']) }}</th>
                        <th class="management-number">{{ \App\Services\MoneyAmount::localizedInteger($data['period_totals']['acquisition_count']) }}</th>
                        <th class="management-number">{{ $money($data['period_totals']['pending_payment']) }}</th>
                    </tr></tfoot>
                @endif
            </table>
        </div>
        <p class="management-calculation-note">Los ingresos y egresos del período excluyen pagos de adquisiciones y traslados internos. Los pagos por compras y traslados aparecen en sus indicadores separados. Las cifras se calculan con precisión almacenada y se redondean solo al mostrarse.</p>
    </section>

    <div class="management-chart-grid">
        <section class="management-chart-card" aria-labelledby="management-branch-investment-title">
            <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="coins"/></span><div><p class="management-section-kicker">{{ $data['filters']['period_label'] }}</p><h2 id="management-branch-investment-title">Inversión en oro por sucursal</h2></div></div></div>
            @if($emptyAcquisitionRange)<p class="management-chart-empty">No hay adquisiciones confirmadas en este período.</p>@else
                <div class="management-horizontal-bars">@foreach($data['period_rows'] as $row)<div class="management-horizontal-bar-row"><span>{{ $row['branch']->name }}</span><div><i style="width: {{ $row['purchase_bar_percentage'] }}%"></i></div><strong>{{ $money($row['purchase_amount']) }}</strong></div>@endforeach</div>
            @endif
        </section>
        <section class="management-chart-card" aria-labelledby="management-branch-fine-title">
            <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="scale"/></span><div><p class="management-section-kicker">{{ $data['filters']['period_label'] }}</p><h2 id="management-branch-fine-title">Oro fino adquirido por sucursal</h2></div></div></div>
            @if($emptyAcquisitionRange)<p class="management-chart-empty">No hay adquisiciones confirmadas en este período.</p>@else
                <div class="management-horizontal-bars is-gold">@foreach($data['period_rows'] as $row)<div class="management-horizontal-bar-row"><span>{{ $row['branch']->name }}</span><div><i style="width: {{ $row['fine_bar_percentage'] }}%"></i></div><strong>{{ $weight($row['fine_weight']) }} g</strong></div>@endforeach</div>
            @endif
        </section>
    </div>

    <div class="management-chart-grid">
        <section class="management-chart-card" aria-labelledby="management-income-expense-title">
            <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="movement"/></span><div><p class="management-section-kicker">{{ $data['filters']['period_label'] }}</p><h2 id="management-income-expense-title">Ingresos y egresos externos por sucursal</h2></div></div></div>
            <div class="management-chart-legend"><span><i class="management-legend-income"></i>Ingresos externos</span><span><i class="management-legend-expense"></i>Otros egresos</span></div>
            @if($data['period_rows'] === [])<p class="management-chart-empty">No hay sucursales para comparar.</p>@else
                <div class="management-flow-bars">@foreach($data['period_rows'] as $row)<div class="management-flow-bar-group"><strong>{{ $row['branch']->name }}</strong><div class="management-flow-bar-pair"><div><i class="is-income" style="height: {{ $row['flow_income_bar_percentage'] }}%"></i><small>{{ $money($row['income']) }}</small></div><div><i class="is-expense" style="height: {{ $row['flow_expense_bar_percentage'] }}%"></i><small>{{ $money($row['expense']) }}</small></div></div></div>@endforeach</div>
            @endif
        </section>
        <section class="management-chart-card" aria-labelledby="management-acquisition-share-title">
            <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="branch"/></span><div><p class="management-section-kicker">{{ $data['filters']['period_label'] }}</p><h2 id="management-acquisition-share-title">Distribución de adquisiciones</h2></div></div></div>
            @if($emptyAcquisitionRange)<p class="management-chart-empty">No hay adquisiciones confirmadas para calcular porcentajes.</p>@else
                <div class="management-horizontal-bars is-share">@foreach($data['period_rows'] as $row)<div class="management-horizontal-bar-row"><span>{{ $row['branch']->name }}</span><div><i style="width: {{ $row['purchase_share_percentage'] }}%"></i></div><strong>{{ $percent($row['purchase_share_percentage']) }} · {{ $money($row['purchase_amount']) }}</strong></div>@endforeach</div>
            @endif
        </section>
    </div>

    <section class="management-chart-card management-history-card" aria-labelledby="management-history-title">
        <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="history"/></span><div><p class="management-section-kicker">Últimos {{ $data['history_days'] }} días · {{ $data['filters']['branch_id'] ? 'sucursal seleccionada' : 'todas las sucursales' }}</p><h2 id="management-history-title">Evolución diaria de las compras</h2></div></div></div>
        <p class="management-history-caption">Cada barra muestra los recibos confirmados por fecha de jornada. El importe corresponde al valor vigente del recibo y el peso fino se calcula barra por barra.</p>
        <div class="management-daily-chart-pair">
            <div class="management-daily-chart"><h3>Importe adquirido</h3><div class="management-history-chart" role="list" aria-label="Importe diario de compras de oro">
                @foreach($data['history'] as $day)
                    @php($tooltip = $day['date']->format('d/m/Y').' · Inversión: '.$money($day['amount']).' · Oro fino: '.$weight($day['fine_weight']).' g · Operaciones: '.$day['count'])
                    <div class="management-history-day" role="listitem" title="{{ $tooltip }}" aria-label="{{ $tooltip }}"><div class="management-history-value">{{ $money($day['amount']) }}</div><div class="management-history-bar-space"><div class="management-history-bar is-amount {{ $day['count'] === 0 ? 'is-empty' : '' }}" style="height: {{ $day['amount_bar_percentage'] }}%"></div></div><time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->format('d/m') }}</time></div>
                @endforeach
            </div></div>
            <div class="management-daily-chart"><h3>Oro fino adquirido</h3><div class="management-history-chart is-fine" role="list" aria-label="Gramos de oro fino adquiridos diariamente">
                @foreach($data['history'] as $day)
                    @php($tooltip = $day['date']->format('d/m/Y').' · Oro fino: '.$weight($day['fine_weight']).' g · Inversión: '.$money($day['amount']).' · Operaciones: '.$day['count'])
                    <div class="management-history-day" role="listitem" title="{{ $tooltip }}" aria-label="{{ $tooltip }}"><div class="management-history-value">{{ $weight($day['fine_weight']) }} g</div><div class="management-history-bar-space"><div class="management-history-bar {{ $day['count'] === 0 ? 'is-empty' : '' }}" style="height: {{ $day['fine_bar_percentage'] }}%"></div></div><time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->format('d/m') }}</time></div>
                @endforeach
            </div></div>
        </div>
        <p class="management-history-axis">Pasa el cursor sobre una barra para ver fecha, importe, oro fino y cantidad de adquisiciones.</p>
    </section>

    <section class="management-operations-section" aria-labelledby="management-operations-title">
        <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="document"/></span><div><p class="management-section-kicker">Seguimiento diario</p><h2 id="management-operations-title">Control operativo de hoy</h2></div></div></div>
        <div class="management-operations-grid">
            <article class="is-info"><span class="management-operation-label"><x-cash-receipt-icon name="pending"/>Jornadas abiertas</span><strong>{{ $data['open_session_count'] }}</strong></article>
            <article class="is-success"><span class="management-operation-label"><x-cash-receipt-icon name="check"/>Jornadas cerradas</span><strong>{{ $data['closed_session_count'] }}</strong></article>
            <article class="{{ $data['overdue_open_session_count'] > 0 ? 'has-alert' : 'is-info' }}"><span class="management-operation-label"><x-cash-receipt-icon name="calendar"/>Abiertas de días anteriores</span><strong>{{ $data['overdue_open_session_count'] }}</strong></article>
            <article class="{{ $data['pending_count'] > 0 ? 'has-warning' : 'is-info' }}"><span class="management-operation-label"><x-cash-receipt-icon name="wallet"/>Recibos con saldo pendiente</span><strong>{{ $data['pending_count'] }}</strong><small>{{ $money($data['pending_amount']) }}</small></article>
        </div>
    </section>
</div>
