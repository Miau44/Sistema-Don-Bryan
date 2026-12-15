@php
    $money = static fn (?string $amount): string => $amount === null
        ? 'Información no disponible'
        : 'Bs '.\App\Services\MoneyAmount::localizedDecimal($amount, 2, 2);
    $weight = static fn (string $amount): string => \App\Services\MoneyAmount::localizedDecimal($amount, 2, 2);
@endphp

<div id="management-dashboard-data" class="management-dashboard" data-updated-at="{{ $managementDashboardData['updated_at']->format('d/m/Y H:i:s') }}">
    <header class="management-dashboard-heading">
        <div>
            <p class="eyebrow">{{ $managementDashboardData['current_date']->format('d/m/Y') }} · America/La_Paz</p>
            <h1 class="page-title">Control de inversiones en oro</h1>
            <p class="mt-2 text-slate-600">Resumen consolidado de las sucursales.</p>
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

    <section class="management-capital-card" aria-labelledby="management-capital-title">
        <div class="management-capital-heading">
            <div>
                <p class="management-section-kicker">Visión general</p>
                <h2 id="management-capital-title">Capital operativo total</h2>
                <p class="management-capital-total">Información no disponible</p>
                <p class="management-muted">No se registra el costo ni la cantidad de oro que permanece actualmente bajo control de la empresa. No se toma el acumulado histórico de compras como inventario.</p>
            </div>
            <div class="management-capital-breakdown" aria-label="Componentes conocidos del capital operativo">
                <div class="management-capital-component">
                    <span class="management-capital-dot management-dot-cash" aria-hidden="true"></span>
                    <span>Dinero disponible</span>
                    <strong>{{ $money($managementDashboardData['cash_available']) }}</strong>
                    <small>Porcentaje: información no disponible</small>
                </div>
                <div class="management-capital-component">
                    <span class="management-capital-dot management-dot-gold" aria-hidden="true"></span>
                    <span>Oro en inventario</span>
                    <strong>Información no disponible</strong>
                    <small>El inventario actual no está registrado</small>
                </div>
                <div class="management-capital-component">
                    <span class="management-capital-dot management-dot-transit" aria-hidden="true"></span>
                    <span>Dinero declarado en tránsito</span>
                    <strong>{{ $money($managementDashboardData['transit_amount']) }}</strong>
                    <small>Porcentaje: información no disponible</small>
                </div>
            </div>
        </div>
        <div class="management-capital-bar-unavailable" role="status">
            La distribución porcentual no se puede calcular hasta contar con el costo real del inventario de oro.
        </div>
    </section>

    <section class="management-primary-indicators" aria-label="Indicadores principales">
        <article class="management-indicator-card management-indicator-cash">
            <p class="management-indicator-label">Capital disponible</p>
            <strong>{{ $money($managementDashboardData['cash_available']) }}</strong>
            @if($managementDashboardData['cash_complete'])
                <p>Para nuevas compras, después de compromisos y traslados declarados.</p>
                <small>Efectivo registrado: {{ $money($managementDashboardData['cash_recorded']) }}</small>
                <small>Pendiente de pago a clientes: {{ $money($managementDashboardData['pending_amount']) }}</small>
            @else
                <p>No se consolida porque falta un saldo de apertura o cierre verificable en una o más cajas.</p>
                <small>Sucursales por revisar: {{ implode(', ', $managementDashboardData['missing_cash_branches']) ?: '—' }}</small>
            @endif
        </article>
        <article class="management-indicator-card management-indicator-gold">
            <p class="management-indicator-label">Capital invertido</p>
            <strong>Información no disponible</strong>
            <p>No hay control del costo de adquisición del oro que sigue en inventario.</p>
        </article>
        <article class="management-indicator-card management-indicator-stock">
            <p class="management-indicator-label">Inventario de oro fino</p>
            <strong>Información no disponible</strong>
            <p>Se registra el oro comprado, pero no las existencias ni sus salidas.</p>
        </article>
        <article class="management-indicator-card management-indicator-transit">
            <p class="management-indicator-label">Dinero en tránsito</p>
            <strong>{{ $money($managementDashboardData['transit_amount']) }}</strong>
            <p>Importes declarados como enviados y aún no confirmados en caja.</p>
            <small>{{ $managementDashboardData['transit_count'] }} {{ $managementDashboardData['transit_count'] === 1 ? 'declaración' : 'declaraciones' }} pendientes</small>
        </article>
    </section>

    <section class="management-purchases-section" aria-labelledby="management-purchases-title">
        <div class="management-section-heading">
            <div><p class="management-section-kicker">Actividad confirmada</p><h2 id="management-purchases-title">Compras de oro</h2></div>
            <span class="management-section-note">Importes según el total vigente de recibos confirmados.</span>
        </div>
        <div class="management-purchase-grid">
            <article class="management-purchase-card">
                <span>Inversión de hoy</span>
                <strong>{{ $money($managementDashboardData['today']['amount']) }}</strong>
                <small>{{ $managementDashboardData['today']['count'] }} operaciones confirmadas</small>
            </article>
            <article class="management-purchase-card">
                <span>Oro fino adquirido hoy</span>
                <strong>{{ $weight($managementDashboardData['today']['fine_weight']) }} g</strong>
                <small>{{ \App\Services\MoneyAmount::localizedDecimal($managementDashboardData['today']['fine_weight_kg'], 3, 3) }} kg · Peso bruto {{ $weight($managementDashboardData['today']['gross_weight']) }} g</small>
            </article>
            <article class="management-purchase-card">
                <span>Inversión de ayer</span>
                <strong>{{ $money($managementDashboardData['yesterday']['amount']) }}</strong>
                <small>{{ $managementDashboardData['yesterday']['count'] }} operaciones confirmadas</small>
            </article>
            <article class="management-purchase-card">
                <span>Oro fino adquirido ayer</span>
                <strong>{{ $weight($managementDashboardData['yesterday']['fine_weight']) }} g</strong>
                <small>Peso bruto {{ $weight($managementDashboardData['yesterday']['gross_weight']) }} g</small>
            </article>
            <article class="management-purchase-card">
                <span>Compras acumuladas del mes</span>
                <strong>{{ $money($managementDashboardData['month']['amount']) }}</strong>
                <small>Desde {{ $managementDashboardData['current_date']->startOfMonth()->format('d/m/Y') }}</small>
            </article>
            <article class="management-purchase-card">
                <span>Operaciones realizadas hoy</span>
                <strong>{{ \App\Services\MoneyAmount::localizedInteger($managementDashboardData['today']['count']) }}</strong>
                <small>Recibos confirmados en las sucursales</small>
            </article>
        </div>
    </section>

    <section class="management-branch-section" aria-labelledby="management-branch-title">
        <div class="management-section-heading">
            <div><p class="management-section-kicker">Consolidado por ubicación</p><h2 id="management-branch-title">Distribución del capital por sucursal</h2></div>
            <span class="management-section-note">El disponible descuenta los pagos pendientes y los traslados declarados desde la sucursal.</span>
        </div>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead><tr><th>Sucursal</th><th>Capital disponible (Bs)</th><th>Capital invertido (Bs)</th><th>Inventario de oro fino</th></tr></thead>
                <tbody>
                    @foreach($managementDashboardData['branches'] as $row)
                        <tr>
                            <td><strong>{{ $row['branch']->name }}</strong><small>{{ $row['branch']->code }} · {{ $row['branch']->is_active ? 'Activa' : 'Inactiva' }}</small></td>
                            <td class="management-number">{{ $money($row['available']) }}@if($row['cash_recorded'] !== null)<small>Efectivo en caja: {{ $money($row['cash_recorded']) }} · Pendiente: {{ $money($row['pending']) }}</small>@endif</td>
                            <td>Información no disponible</td>
                            <td>Información no disponible</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th>TOTAL CONSOLIDADO</th><th class="management-number">{{ $money($managementDashboardData['cash_available']) }}</th><th>Información no disponible</th><th>Información no disponible</th></tr>
                </tfoot>
            </table>
        </div>
        <div class="management-transit-summary">
            <strong>Dinero declarado en tránsito: {{ $money($managementDashboardData['transit_amount']) }}</strong>
            <span>Solo incluye egresos de traslado declarados que todavía no tienen confirmación final. No se suma como efectivo recibido en destino.</span>
        </div>
    </section>

    <div class="management-chart-grid">
        <section class="management-chart-card" aria-labelledby="management-capital-chart-title">
            <div class="management-section-heading">
                <div><p class="management-section-kicker">Recursos identificados</p><h2 id="management-capital-chart-title">Distribución del capital operativo</h2></div>
            </div>
            <div class="management-chart-unavailable" role="status">
                <strong>Gráfico no disponible</strong>
                <p>Falta el costo actual del inventario de oro. Mostrar porcentajes con solo el efectivo y los traslados distorsionaría el total.</p>
                <ul>
                    <li><span class="management-capital-dot management-dot-cash" aria-hidden="true"></span> Disponible: {{ $money($managementDashboardData['cash_available']) }}</li>
                    <li><span class="management-capital-dot management-dot-gold" aria-hidden="true"></span> Invertido en oro: información no disponible</li>
                    <li><span class="management-capital-dot management-dot-transit" aria-hidden="true"></span> Declarado en tránsito: {{ $money($managementDashboardData['transit_amount']) }}</li>
                </ul>
            </div>
        </section>

        <section class="management-chart-card" aria-labelledby="management-branch-chart-title">
            <div class="management-section-heading">
                <div><p class="management-section-kicker">Comparación por sucursal</p><h2 id="management-branch-chart-title">Capital disponible e invertido</h2></div>
            </div>
            <div class="management-chart-legend"><span><i class="management-legend-cash"></i>Disponible para nuevas compras</span><span><i class="management-legend-unknown"></i>Invertido: información no disponible</span></div>
            <div class="management-branch-bars" role="list" aria-label="Comparación de capital por sucursal">
                @foreach($managementDashboardData['branches'] as $row)
                    <div class="management-branch-bar-group" role="listitem">
                        <div class="management-branch-bar-pair">
                            <div class="management-vertical-series">
                                <span class="management-vertical-value" title="{{ $row['available'] !== null ? $row['branch']->name.' · '.$money($row['available']) : 'Información no disponible' }}">{{ $row['available'] !== null ? $money($row['available']) : 'N/D' }}</span>
                                <div class="management-vertical-plot">
                                    @if($row['available'] !== null)
                                        <div class="management-vertical-fill {{ \App\Services\MoneyAmount::signedCents($row['available']) < 0 ? 'is-negative' : '' }}" style="height: {{ $row['available_bar_percentage'] }}%" title="{{ $row['branch']->name }} · {{ $money($row['available']) }}"></div>
                                    @else
                                        <div class="management-vertical-unknown" title="Información no disponible">N/D</div>
                                    @endif
                                </div>
                                <small>Disponible</small>
                            </div>
                            <div class="management-vertical-series management-vertical-invested">
                                <span class="management-vertical-value" title="Información no disponible">N/D</span>
                                <div class="management-vertical-plot"><div class="management-vertical-unknown" title="El inventario actual no está registrado">N/D</div></div>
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
            <div><p class="management-section-kicker">Evolución de adquisiciones</p><h2 id="management-history-title">Oro fino comprado por día</h2></div>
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
        <div class="management-section-heading"><div><p class="management-section-kicker">Seguimiento diario</p><h2 id="management-operations-title">Control operativo de hoy</h2></div></div>
        <div class="management-operations-grid">
            <article><span>Jornadas abiertas</span><strong>{{ $managementDashboardData['open_session_count'] }}</strong></article>
            <article><span>Jornadas cerradas</span><strong>{{ $managementDashboardData['closed_session_count'] }}</strong></article>
            <article class="{{ $managementDashboardData['overdue_open_session_count'] > 0 ? 'has-warning' : '' }}"><span>Abiertas de días anteriores</span><strong>{{ $managementDashboardData['overdue_open_session_count'] }}</strong></article>
            <article class="{{ $managementDashboardData['pending_count'] > 0 ? 'has-warning' : '' }}"><span>Recibos con saldo pendiente</span><strong>{{ $managementDashboardData['pending_count'] }}</strong><small>{{ $money($managementDashboardData['pending_amount']) }}</small></article>
        </div>
    </section>
</div>
