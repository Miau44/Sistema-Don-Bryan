@php
    $money = static fn (?string $amount): string => $amount === null
        ? '—'
        : 'Bs '.\App\Services\MoneyAmount::localized($amount);
    $weight = static fn (string $amount): string => \App\Services\MoneyAmount::localizedDecimal($amount, 2, 6);
    $cashAvailableDisplay = $managementDashboardData['cash_complete']
        ? $managementDashboardData['cash_available']
        : $managementDashboardData['cash_available_known_subtotal'];
    $cashRecordedDisplay = $managementDashboardData['cash_complete']
        ? $managementDashboardData['cash_recorded']
        : $managementDashboardData['cash_recorded_known_subtotal'];
@endphp

@vite('resources/css/receipt-detail.css')

<div id="management-dashboard-data" class="management-dashboard" data-updated-at="{{ $managementDashboardData['updated_at']->format('d/m/Y H:i:s') }}">
    <header class="management-dashboard-heading">
        <div class="management-dashboard-title-wrap">
            <span class="management-dashboard-mark"><x-cash-receipt-icon name="bars"/></span>
            <div>
                <p class="eyebrow">{{ $managementDashboardData['current_date']->format('d/m/Y') }} · America/La_Paz</p>
                <h1 class="page-title">Control de inversiones en oro</h1>
                <p class="management-dashboard-subtitle">Resumen consolidado de las sucursales.</p>
            </div>
        </div>
        <div class="management-dashboard-actions">
            <div class="management-dashboard-meta" aria-live="polite">
                <span><strong>{{ $managementDashboardData['active_branch_count'] }}</strong> sucursales activas</span>
                <span>Actualizado {{ $managementDashboardData['updated_at']->format('H:i:s') }}</span>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="button-secondary" href="{{ route('cash-sessions.global-report') }}">Reporte diario</a>
                <a class="button-secondary" href="{{ route('cash-sessions.index') }}">Jornadas y cajas</a>
                <button class="button-secondary" type="button" data-dashboard-refresh>Actualizar datos</button>
            </div>
        </div>
    </header>

    <p class="management-rounding-note"><x-cash-receipt-icon name="info"/> Los importes se redondean solo para mostrar. Los totales se calculan con valores exactos; por eso, la suma de cifras visibles puede diferir.</p>

    <section class="management-capital-card" aria-labelledby="management-capital-title">
        <div class="management-capital-banner">
            <div class="management-capital-banner-main">
                <x-cash-receipt-icon name="coins"/>
                <div>
                    <p class="management-capital-kicker">Consolidado de recursos</p>
                    <h2 id="management-capital-title">Capital operativo total</h2>
                    <p class="management-capital-total">—</p>
                    <p class="management-data-status"><x-cash-receipt-icon name="info"/>Sin datos verificados</p>
                    <p class="management-capital-explanation">No hay un registro de existencias de oro y su costo actual. La inversión histórica se presenta por separado.</p>
                </div>
            </div>
            <x-cash-receipt-icon name="verified" class="management-capital-verified"/>
        </div>
        <div class="management-capital-breakdown" aria-label="Componentes conocidos del capital operativo">
            <div class="management-capital-component">
                <span class="management-component-icon management-dot-cash"><x-cash-receipt-icon name="wallet"/></span>
                <span>Dinero disponible</span>
                <strong>{{ $money($cashAvailableDisplay) }}</strong>
                @if($managementDashboardData['cash_complete'])
                    <small>Consolidado verificado</small>
                @elseif($managementDashboardData['cash_verified_branch_count'] > 0)
                    <small>Subtotal conocido · total pendiente de determinar</small>
                @else
                    <small>Sin datos verificados</small>
                @endif
            </div>
            <div class="management-capital-component">
                <span class="management-component-icon management-dot-gold"><x-cash-receipt-icon name="bars"/></span>
                <span>Oro en inventario</span>
                <strong>—</strong>
                <small>Sin datos verificados · falta control de existencias</small>
            </div>
            <div class="management-capital-component">
                <span class="management-component-icon management-dot-transit"><x-cash-receipt-icon name="movement"/></span>
                <span>Dinero declarado en tránsito</span>
                <strong>{{ $money($managementDashboardData['transit_amount']) }}</strong>
                <small>Traslados de salida aún no confirmados</small>
            </div>
        </div>
        <div class="management-capital-bar-unavailable" role="status">
            <x-cash-receipt-icon name="info"/>
            <span>La distribución del capital queda pendiente hasta registrar existencias y costo actual del oro.</span>
        </div>
    </section>

    <section class="management-primary-indicators" aria-label="Indicadores principales">
        <article class="management-indicator-card management-indicator-cash">
            <div class="management-indicator-heading"><span class="management-indicator-icon"><x-cash-receipt-icon name="wallet"/></span><p class="management-indicator-label">Capital disponible</p></div>
            <strong class="management-indicator-value">{{ $money($cashAvailableDisplay) }}</strong>
            @if($managementDashboardData['cash_complete'])
                <p>Para nuevas compras, después de compromisos y traslados declarados.</p>
                <small>Efectivo registrado: {{ $money($cashRecordedDisplay) }}</small>
                <small>Pendiente de pago a clientes: {{ $money($managementDashboardData['pending_amount']) }}</small>
            @else
                @if($managementDashboardData['cash_verified_branch_count'] > 0)
                    <p class="management-data-status"><x-cash-receipt-icon name="info"/>Subtotal conocido de {{ $managementDashboardData['cash_verified_branch_count'] }} de {{ $managementDashboardData['cash_total_branch_count'] }} sucursales.</p>
                    <small>Total consolidado pendiente de verificar.</small>
                @else
                    <p class="management-data-status"><x-cash-receipt-icon name="info"/>Sin datos verificados</p>
                    <small>No hay saldo inicial o cierre utilizable en las sucursales.</small>
                @endif
                @if($managementDashboardData['missing_cash_details'] !== [])
                    <details class="management-missing-cash">
                        <summary>Ver cajas pendientes de verificación ({{ count($managementDashboardData['missing_cash_details']) }})</summary>
                        <ul>
                            @foreach($managementDashboardData['missing_cash_details'] as $issue)
                                <li><strong>{{ $issue['branch'] }}@if($issue['drawer']) · {{ $issue['drawer'] }}@endif</strong><span>{{ $issue['reason'] }}</span></li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            @endif
        </article>
        <article class="management-indicator-card management-indicator-gold">
            <div class="management-indicator-heading"><span class="management-indicator-icon"><x-cash-receipt-icon name="coins"/></span><p class="management-indicator-label">Capital invertido en inventario actual</p></div>
            <strong class="management-indicator-value">—</strong>
            <p class="management-data-status"><x-cash-receipt-icon name="info"/>Sin datos verificados</p>
            <small>No existe registro de existencias ni del costo de oro en custodia.</small>
        </article>
        <article class="management-indicator-card management-indicator-stock">
            <div class="management-indicator-heading"><span class="management-indicator-icon"><x-cash-receipt-icon name="scale"/></span><p class="management-indicator-label">Inventario de oro fino</p></div>
            <strong class="management-indicator-value">—</strong>
            <p class="management-data-status"><x-cash-receipt-icon name="info"/>Sin datos verificados</p>
            <small>Las compras se registran; no hay control de entradas, salidas o custodia actual.</small>
        </article>
        <article class="management-indicator-card management-indicator-transit">
            <div class="management-indicator-heading"><span class="management-indicator-icon"><x-cash-receipt-icon name="movement"/></span><p class="management-indicator-label">Dinero en tránsito</p></div>
            <strong class="management-indicator-value">{{ $money($managementDashboardData['transit_amount']) }}</strong>
            <p>Importes declarados como enviados y aún no confirmados en caja.</p>
            <small>{{ $managementDashboardData['transit_count'] }} {{ $managementDashboardData['transit_count'] === 1 ? 'traslado de salida' : 'traslados de salida' }} pendientes de confirmar</small>
        </article>
    </section>

    <section class="management-purchases-section" aria-labelledby="management-purchases-title">
        <div class="management-section-heading">
            <div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="bars"/></span><div><p class="management-section-kicker">Actividad confirmada</p><h2 id="management-purchases-title">Compras de oro</h2></div></div>
            <span class="management-section-note">Importes según el total vigente de recibos confirmados.</span>
        </div>
        <div class="management-purchase-grid">
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="coins"/>Inversión de hoy</span>
                <strong>{{ $money($managementDashboardData['today']['amount']) }}</strong>
                <small>{{ $managementDashboardData['today']['count'] }} operaciones confirmadas</small>
            </article>
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="scale"/>Oro fino adquirido hoy</span>
                <strong>{{ $weight($managementDashboardData['today']['fine_weight']) }} g</strong>
                <small>{{ \App\Services\MoneyAmount::localizedDecimal($managementDashboardData['today']['fine_weight_kg'], 3, 3) }} kg · Peso bruto {{ $weight($managementDashboardData['today']['gross_weight']) }} g</small>
            </article>
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="history"/>Inversión de ayer</span>
                <strong>{{ $money($managementDashboardData['yesterday']['amount']) }}</strong>
                <small>{{ $managementDashboardData['yesterday']['count'] }} operaciones confirmadas</small>
            </article>
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="weight"/>Oro fino adquirido ayer</span>
                <strong>{{ $weight($managementDashboardData['yesterday']['fine_weight']) }} g</strong>
                <small>Peso bruto {{ $weight($managementDashboardData['yesterday']['gross_weight']) }} g</small>
            </article>
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="calendar"/>Compras acumuladas del mes</span>
                <strong>{{ $money($managementDashboardData['month']['amount']) }}</strong>
                <small>Desde {{ $managementDashboardData['current_date']->startOfMonth()->format('d/m/Y') }}</small>
            </article>
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="receipt"/>Operaciones realizadas hoy</span>
                <strong>{{ \App\Services\MoneyAmount::localizedInteger($managementDashboardData['today']['count']) }}</strong>
                <small>Recibos confirmados en las sucursales</small>
            </article>
        </div>
        <div class="management-lifetime-heading"><x-cash-receipt-icon name="history"/><h3>Adquisiciones históricas · no equivalen al inventario actual</h3></div>
        <div class="management-purchase-grid management-lifetime-grid">
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="coins"/>Inversión acumulada en adquisiciones</span>
                <strong>{{ $money($managementDashboardData['lifetime']['amount']) }}</strong>
                <small>{{ $managementDashboardData['lifetime']['count'] }} compras confirmadas registradas</small>
            </article>
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="weight"/>Peso bruto adquirido</span>
                <strong>{{ $weight($managementDashboardData['lifetime']['gross_weight']) }} g</strong>
                <small>Total histórico de barras en recibos confirmados</small>
            </article>
            <article class="management-purchase-card">
                <span class="management-purchase-label"><x-cash-receipt-icon name="scale"/>Oro fino adquirido históricamente</span>
                <strong>{{ $weight($managementDashboardData['lifetime']['fine_weight']) }} g</strong>
                <small>{{ \App\Services\MoneyAmount::localizedDecimal($managementDashboardData['lifetime']['fine_weight_kg'], 3, 3) }} kg · no representa existencias actuales</small>
            </article>
        </div>
    </section>

    <section class="management-branch-section" aria-labelledby="management-branch-title">
        <div class="management-section-heading">
            <div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="branch"/></span><div><p class="management-section-kicker">Consolidado por ubicación</p><h2 id="management-branch-title">Distribución del capital por sucursal</h2></div></div>
            <span class="management-section-note">El disponible descuenta pagos pendientes y traslados que todavía no figuran como egreso. El oro histórico no se presenta como inventario.</span>
        </div>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead><tr><th>Sucursal</th><th>Capital disponible (Bs)</th><th>Capital invertido (Bs)</th><th>Inventario de oro fino</th></tr></thead>
                <tbody>
                    @foreach($managementDashboardData['branches'] as $row)
                        <tr>
                            <td><strong>{{ $row['branch']->name }}</strong><small>{{ $row['branch']->code }} · {{ $row['branch']->is_active ? 'Activa' : 'Inactiva' }}</small></td>
                            <td class="management-number">
                                {{ $money($row['available']) }}
                                @if($row['cash_complete'])
                                    <small>Efectivo registrado: {{ $money($row['cash_recorded']) }} · Pendiente: {{ $money($row['pending']) }}</small>
                                @else
                                    <small class="management-data-status"><x-cash-receipt-icon name="info"/>Sin datos verificados</small>
                                    @foreach($row['cash_issues'] as $issue)
                                        <small>{{ $issue['drawer'] ? $issue['drawer'].': ' : '' }}{{ $issue['reason'] }}</small>
                                    @endforeach
                                @endif
                            </td>
                            <td title="El costo del inventario actual no está registrado">—</td>
                            <td title="Las existencias actuales de oro no están registradas">—</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>{{ $managementDashboardData['cash_complete'] ? 'TOTAL CONSOLIDADO' : ($managementDashboardData['cash_verified_branch_count'] > 0 ? 'SUBTOTAL VERIFICADO' : 'SALDO SIN DATOS VERIFICADOS') }}</th>
                        <th class="management-number">
                            {{ $money($cashAvailableDisplay) }}
                            @if(! $managementDashboardData['cash_complete'])
                                <small>{{ $managementDashboardData['cash_verified_branch_count'] }} de {{ $managementDashboardData['cash_total_branch_count'] }} sucursales · total pendiente</small>
                            @endif
                        </th>
                        <th>—</th><th>—</th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="management-data-note"><x-cash-receipt-icon name="info"/> El sistema no tiene módulos ni registros de inventario de oro. Por eso el costo y las existencias actuales aparecen como —.</p>
        <div class="management-transit-summary">
            <strong>Dinero declarado en tránsito: {{ $money($managementDashboardData['transit_amount']) }}</strong>
            <span>Incluye los traslados de salida pendientes de confirmar. Si el egreso ya está registrado en caja, no se vuelve a descontar del disponible.</span>
        </div>
    </section>

    <div class="management-chart-grid">
        <section class="management-chart-card" aria-labelledby="management-capital-chart-title">
            <div class="management-section-heading">
                <div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="coins"/></span><div><p class="management-section-kicker">Recursos identificados</p><h2 id="management-capital-chart-title">Distribución del capital operativo</h2></div></div>
            </div>
            <div class="management-chart-unavailable" role="status">
                <strong><x-cash-receipt-icon name="info"/>Capital operativo total: —</strong>
                <p>Sin datos verificados del costo y las existencias actuales de oro; no se calcula un porcentaje parcial como si fuera el total.</p>
                <ul>
                    <li><span class="management-capital-dot management-dot-cash" aria-hidden="true"></span> Disponible: {{ $money($cashAvailableDisplay) }}</li>
                    <li><span class="management-capital-dot management-dot-gold" aria-hidden="true"></span> Inventario actual: —</li>
                    <li><span class="management-capital-dot management-dot-transit" aria-hidden="true"></span> Declarado en tránsito: {{ $money($managementDashboardData['transit_amount']) }}</li>
                </ul>
            </div>
        </section>

        <section class="management-chart-card" aria-labelledby="management-branch-chart-title">
            <div class="management-section-heading">
                <div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="branch"/></span><div><p class="management-section-kicker">Comparación por sucursal</p><h2 id="management-branch-chart-title">Capital disponible e invertido</h2></div></div>
            </div>
            <div class="management-chart-legend"><span><i class="management-legend-cash"></i>Disponible verificado</span><span><i class="management-legend-invested"></i>Inventario actual: —</span></div>
            <div class="management-branch-bars" role="list" aria-label="Comparación de capital por sucursal">
                @foreach($managementDashboardData['branches'] as $row)
                    <div class="management-branch-bar-group" role="listitem">
                        <div class="management-branch-bar-pair">
                            <div class="management-vertical-series">
                                <span class="management-vertical-value" title="{{ $row['available'] !== null ? $row['branch']->name.' · '.$money($row['available']) : $row['branch']->name.' · Sin datos verificados' }}">{{ $money($row['available']) }}</span>
                                <div class="management-vertical-plot">
                                    @if($row['available'] !== null)
                                        <div class="management-vertical-fill {{ \App\Services\MoneyAmount::signedCents($row['available']) < 0 ? 'is-negative' : '' }}" style="height: {{ $row['available_bar_percentage'] }}%" title="{{ $row['branch']->name }} · {{ $money($row['available']) }}"></div>
                                    @else
                                        <div class="management-vertical-unknown" title="Sin datos verificados para esta sucursal">—</div>
                                    @endif
                                </div>
                                <small>Disponible</small>
                            </div>
                            <div class="management-vertical-series management-vertical-invested">
                                <span class="management-vertical-value" title="Sin datos verificados de inventario">—</span>
                                <div class="management-vertical-plot"><div class="management-vertical-unknown" title="El inventario actual no está registrado">—</div></div>
                                <small>Invertido</small>
                            </div>
                        </div>
                        <strong class="management-branch-bar-name">{{ $row['branch']->name }}</strong>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="management-chart-card management-history-card" aria-labelledby="management-history-title">
        <div class="management-section-heading management-history-heading">
            <div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="history"/></span><div><p class="management-section-kicker">Evolución de adquisiciones</p><h2 id="management-history-title">Oro fino comprado por día</h2></div></div>
            <form method="get" action="{{ route('dashboard') }}" class="management-history-filter" data-dashboard-history-filter>
                <label for="purchase-days">Mostrar</label>
                <select id="purchase-days" name="purchase_days">
                    @foreach([7 => 'Últimos 7 días', 15 => 'Últimos 15 días', 30 => 'Últimos 30 días'] as $days => $label)
                        <option value="{{ $days }}" @selected($managementDashboardData['history_days'] === $days)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="button-secondary" type="submit">Aplicar</button>
            </form>
        </div>
        <p class="management-history-caption">El peso fino se calcula por barra: peso bruto × ley (%) ÷ 100. Las compras se agrupan por fecha de jornada en America/La_Paz.</p>
        <div class="management-history-chart" role="list" aria-label="Gramos de oro fino adquiridos diariamente">
            @foreach($managementDashboardData['history'] as $day)
                @php
                    $tooltip = $day['date']->format('d/m/Y').' · Oro fino: '.$weight($day['fine_weight']).' g · Inversión: '.$money($day['amount']).' · Operaciones: '.$day['count'];
                @endphp
                <div class="management-history-day" role="listitem" title="{{ $tooltip }}" aria-label="{{ $tooltip }}">
                    <div class="management-history-value">{{ $weight($day['fine_weight']) }} g</div>
                    <div class="management-history-bar-space"><div class="management-history-bar {{ $day['count'] === 0 ? 'is-empty' : '' }}" style="height: {{ $day['bar_height'] }}%"></div></div>
                    <time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->format('d/m') }}</time>
                    <span class="sr-only">{{ $tooltip }}</span>
                </div>
            @endforeach
        </div>
        <div class="management-history-axis"><span>0 g</span><span>Los detalles de importe y operaciones aparecen al señalar cada barra.</span><span>Oro fino (g)</span></div>
    </section>

    <section class="management-operations-section" aria-labelledby="management-operations-title">
        <div class="management-section-heading"><div class="management-section-title"><span class="management-section-icon"><x-cash-receipt-icon name="document"/></span><div><p class="management-section-kicker">Seguimiento diario</p><h2 id="management-operations-title">Control operativo de hoy</h2></div></div></div>
        <div class="management-operations-grid">
            <article class="is-info"><span class="management-operation-label"><x-cash-receipt-icon name="pending"/>Jornadas abiertas</span><strong>{{ $managementDashboardData['open_session_count'] }}</strong></article>
            <article class="is-success"><span class="management-operation-label"><x-cash-receipt-icon name="check"/>Jornadas cerradas</span><strong>{{ $managementDashboardData['closed_session_count'] }}</strong></article>
            <article class="{{ $managementDashboardData['overdue_open_session_count'] > 0 ? 'has-alert' : 'is-info' }}"><span class="management-operation-label"><x-cash-receipt-icon name="calendar"/>Abiertas de días anteriores</span><strong>{{ $managementDashboardData['overdue_open_session_count'] }}</strong></article>
            <article class="{{ $managementDashboardData['pending_count'] > 0 ? 'has-warning' : 'is-info' }}"><span class="management-operation-label"><x-cash-receipt-icon name="wallet"/>Recibos con saldo pendiente</span><strong>{{ $managementDashboardData['pending_count'] }}</strong><small>{{ $money($managementDashboardData['pending_amount']) }}</small></article>
        </div>
    </section>
</div>
