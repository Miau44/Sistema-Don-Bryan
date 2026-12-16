<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: 330mm 216mm; margin: 8mm 8mm 13mm; }
        * { box-sizing: border-box; }
        html, body { margin: 0; color: #0F172A; background: #FFFFFF; font-family: DejaVu Sans, sans-serif; font-size: 12pt; line-height: 1.3; }
        h1, h2, h3, p { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .masthead { border-top: 1.5mm solid #FF5A1F; background: #14283D; color: #FFFFFF; }
        .masthead td { padding: 3mm 4mm; vertical-align: middle; }
        .mast-left { width: 70%; border-left: 1.2mm solid #FF5A1F; padding-left: 5mm !important; }
        .mast-right { width: 30%; text-align: right; }
        .kicker { color: #E2E8F0; font-size: 12pt; font-weight: bold; letter-spacing: .35pt; text-transform: uppercase; }
        .title { margin-top: 1mm; font-size: 20pt; font-weight: bold; }
        .branch { margin-top: 1mm; color: #E2E8F0; font-size: 12pt; }
        .head-meta { font-size: 12pt; line-height: 1.35; }
        .head-date { font-size: 16pt; font-weight: bold; }
        .meta-bar { margin-top: 2mm; }
        .meta-bar td { padding: 2mm; border: .3mm solid #CBD5E1; background: #F5F7FA; font-size: 12pt; overflow-wrap: anywhere; }
        .kpis { margin-top: 3mm; }
        .kpis td { width: 20%; padding: 2.4mm; border: .3mm solid #CBD5E1; border-left: 1mm solid #294765; background: #FFFFFF; vertical-align: top; overflow-wrap: anywhere; }
        .global-kpis td { width: 33.33%; }
        .label, .field-label, .slabel { display: block; color: #334155; font-size: 12pt; font-weight: bold; }
        .value { display: block; margin-top: 1mm; color: #14283D; font-size: 16pt; font-weight: bold; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
        .subvalue { display: block; margin-top: 1mm; color: #334155; font-size: 12pt; }
        .section { margin-top: 4mm; }
        .section-title { margin: 0 0 2mm; padding: 1.5mm 0 1.5mm 2.5mm; border-bottom: .3mm solid #CBD5E1; border-left: 1.3mm solid #FF5A1F; color: #14283D; font-size: 13pt; font-weight: bold; page-break-after: avoid; }
        .section-note { margin: 0 0 2mm; color: #334155; font-size: 12pt; }
        .receipt-record, .pending-record, .movement-record { margin: 0 0 3mm; border: .3mm solid #CBD5E1; page-break-inside: auto; }
        .record-heading { background: #1B344E; color: #FFFFFF; }
        .record-heading th { padding: 1.8mm 2mm; border: .2mm solid #1B344E; text-align: left; font-size: 12pt; font-weight: bold; overflow-wrap: anywhere; }
        .record-heading td { padding: 1.8mm 2mm; border: .2mm solid #CBD5E1; background: #FFFFFF; color: #0F172A; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .record-heading .record-code { background: #1B344E; color: #FFFFFF; font-size: 13pt; font-weight: bold; }
        .bars-table, .detail-table, .movement-table, .count-table { margin-top: 1.5mm; }
        .bars-table th, .bars-table td,
        .detail-table th, .detail-table td,
        .movement-table th, .movement-table td,
        .count-table th, .count-table td { padding: 1.5mm 1.7mm; border: .25mm solid #CBD5E1; vertical-align: top; text-align: left; font-size: 12pt; overflow-wrap: anywhere; }
        .bars-table th, .detail-table th, .movement-table th, .count-table th { background: #1B344E; color: #FFFFFF; font-weight: bold; }
        .bars-table tbody tr:nth-child(even) td, .detail-table tbody tr:nth-child(even) td,
        .movement-table tbody tr:nth-child(even) td, .count-table tbody tr:nth-child(even) td { background: #F5F7FA; }
        .number { text-align: right !important; font-variant-numeric: tabular-nums; overflow-wrap: normal !important; }
        .center { text-align: center !important; }
        .totals-table { margin-top: 2mm; }
        .totals-table td { width: 20%; padding: 2mm; border: .3mm solid #CBD5E1; background: #F5F7FA; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .totals-table strong { display: block; margin-top: 1mm; color: #14283D; font-size: 16pt; font-weight: bold; font-variant-numeric: tabular-nums; }
        .money-row { background: #E8EFF7 !important; color: #14283D; font-weight: bold; }
        .empty { padding: 3mm !important; color: #334155; text-align: center; font-size: 12pt; }
        .link { color: #B94218; font-size: 12pt; font-weight: bold; text-decoration: underline; }
        .warning { color: #991B1B; }
        .watermark { position: fixed; z-index: 0; display: block; opacity: .04; }
        .watermark-symbol { top: 52mm; left: 88mm; width: 145mm; height: auto; }
        .watermark-pot { top: 112mm; right: 16mm; width: 78mm; height: auto; }
        .report-content { position: relative; z-index: 1; }
        .bars-table thead, .detail-table thead, .movement-table thead, .count-table thead { display: table-header-group; }
        .bars-table tr, .detail-table tr, .movement-table tr, .count-table tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <img class="watermark watermark-symbol" src="{{ public_path('images/pdf-watermarks/simbolo_verde_marca_de_agua.png') }}" alt="">
    <img class="watermark watermark-pot" src="{{ public_path('images/pdf-watermarks/olla_de_monedas_marca_de_agua.png') }}" alt="">
    <main class="report-content">
        <table class="masthead"><tr>
        <td class="mast-left">
            <div class="kicker">Control operativo / Bolivianos (BOB)</div>
            <h1 class="title">Reporte diario consolidado</h1>
            <div class="branch">Todas las sucursales · Todas las cajas</div>
        </td>
        <td class="mast-right">
            <div class="head-date">{{ $work_date->format('d/m/Y') }}</div>
            <div class="head-meta">Emitido {{ now()->format('H:i') }} · America/La_Paz</div>
            <div class="head-meta"><strong>REPORTE CONSOLIDADO</strong></div>
        </td>
    </tr></table>

    <table class="meta-bar"><tr>
        <td><strong>Sucursal</strong><br>Todas las sucursales</td>
        <td><strong>Caja</strong><br>Todas las cajas</td>
        <td><strong>Responsable</strong><br>Gerencia</td>
        <td><strong>Moneda</strong><br>Bolivianos (Bs)</td>
    </tr></table>

    <table class="kpis global-kpis"><tbody>
        <tr>
            <td><span class="label">Compras de hoy</span><strong class="value">{{ \App\Services\MoneyAmount::localizedInteger($purchase_count) }}</strong><span class="subvalue">{{ count($daily_reports) }} jornada(s): {{ $open_session_count }} abiertas · {{ $closed_session_count }} cerradas</span></td>
            <td><span class="label">Oro comprado hoy</span><strong class="value">{{ \App\Services\MoneyAmount::localizedDecimal($weight) }} g</strong><span class="subvalue">Peso acumulado de barras en recibos de hoy</span></td>
            <td><span class="label">Valor de compras de hoy</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($purchase_value) }}</strong><span class="subvalue">Barras Bs {{ \App\Services\MoneyAmount::localized($bar_subtotal) }} · ajustes Bs {{ \App\Services\MoneyAmount::localized($adjustments) }}</span></td>
        </tr>
        <tr>
            <td><span class="label">Pendiente en toda la empresa</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($pending_amount) }}</strong><span class="subvalue">{{ $pending_count }} compra(s) pendiente(s), incluidas jornadas anteriores</span></td>
            <td><span class="label">Saldo esperado en las cajas</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($cash_expected) }}</strong><span class="subvalue">Suma de los saldos reportados por cada jornada de hoy</span></td>
            <td><span class="label">Efectivo contado en cierres</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($cash_counted) }}</strong><span class="subvalue">Diferencia acumulada: Bs {{ \App\Services\MoneyAmount::localized($cash_difference) }}</span></td>
        </tr>
    </tbody></table>

    <section class="section">
        <h2 class="section-title">01 · Operaciones y recibos</h2>
        <p class="section-note">Total de las compras confirmadas de hoy en todas las sucursales.</p>
        @php($hasOperations = false)
        @foreach($daily_reports as $daily)
            @php($session = $daily['session'])
            @php($report = $daily['report'])
            @foreach($report['bob_receipts'] as $receipt)
                @php($hasOperations = true)
                @php($receiptItems = $receipt->items->isNotEmpty() ? $receipt->items : collect([null]))
                <article class="receipt-record">
                    <table class="record-heading"><tr>
                        <th class="record-code"><a class="link" href="{{ route('cash-receipts.show', [$session, $receipt]) }}">Recibo {{ $receipt->identifier->code }}</a></th>
                        <th>Sucursal<br>{{ $session->branch_name_snapshot }}</th>
                        <th>Trabajador<br>{{ $session->user->name }}</th>
                        <th>Caja<br>{{ $session->cash_drawer_name_snapshot }}</th>
                        <th>Fecha y hora<br>{{ $receipt->created_at->format('d/m/Y H:i') }}</th>
                    </tr><tr>
                        <td colspan="5"><strong>Cliente:</strong> {{ $receipt->customer_name ?? 'Cliente ocasional' }}</td>
                    </tr></table>
                    <table class="bars-table">
                        <thead><tr><th style="width:10%">Barra</th><th style="width:19%">Peso (g)</th><th style="width:21%">Precio por gramo (Bs)</th><th style="width:28%">Subtotal de barra (Bs)</th><th style="width:22%">Ley (%)</th></tr></thead>
                        <tbody>
                            @foreach($receiptItems as $item)
                                <tr>
                                    <td class="center">{{ $item?->position ?? 1 }}</td>
                                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($item?->weight_grams ?? $receipt->weight_total) }}</td>
                                    <td class="number">{{ \App\Services\MoneyAmount::localizedRoundedDecimal($item?->price_per_gram ?? $receipt->price_per_gram, 0) }}</td>
                                    <td class="number">Bs {{ \App\Services\MoneyAmount::localized($item?->subtotal ?? $report['receipt_running'][$receipt->id]['bar_subtotal']) }}</td>
                                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($item?->gold_purity ?? $receipt->gold_purity) }} %</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <table class="detail-table"><tbody>
                        <tr><th>Ajuste acumulado (Bs)</th><td>Bs {{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['adjustment']) }}</td><th>Total del recibo (Bs)</th><td class="money-row">Bs {{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['subtotal']) }}</td></tr>
                        <tr><th>Pago acumulado (g)</th><td>{{ \App\Services\MoneyAmount::localizedDecimal($report['receipt_running'][$receipt->id]['weight']) }}</td><th>Pago acumulado (Bs)</th><td>Bs {{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['paid_cumulative']) }}</td></tr>
                        <tr><th>Pagado (Bs)</th><td>Bs {{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['paid']) }}</td><th>Pendiente (Bs)</th><td>Bs {{ \App\Services\MoneyAmount::localized($report['receipt_running'][$receipt->id]['pending']) }}</td></tr>
                        <tr><th>Estado del pago</th><td colspan="3">{{ $report['receipt_running'][$receipt->id]['payment_status'] }}</td></tr>
                    </tbody></table>
                </article>
            @endforeach
        @endforeach
        @if(!$hasOperations)
            <table class="detail-table"><tbody><tr><td class="empty">No hay compras registradas hoy.</td></tr></tbody></table>
        @endif
        @if($purchase_count > 0)
            <table class="totals-table"><tr>
                <td><span class="stat-label">Peso comprado</span><strong>{{ \App\Services\MoneyAmount::localizedDecimal($weight) }} g</strong></td>
                <td><span class="stat-label">Subtotal de barras</span><strong>Bs {{ \App\Services\MoneyAmount::localized($bar_subtotal) }}</strong></td>
                <td><span class="stat-label">Ajustes</span><strong>Bs {{ \App\Services\MoneyAmount::localized($adjustments) }}</strong></td>
                <td><span class="stat-label">Compras de hoy</span><strong>Bs {{ \App\Services\MoneyAmount::localized($purchase_value) }}</strong></td>
                <td><span class="stat-label">Pendiente de hoy</span><strong>Bs {{ \App\Services\MoneyAmount::localized($daily_pending) }}</strong></td>
            </tr></table>
        @endif
    </section>

    <section class="section">
        <h2 class="section-title">02 · Control de pendientes</h2>
        <p class="section-note">Incluye compras pendientes de todas las sucursales, también las registradas en jornadas anteriores.</p>
        @forelse($pending_receipts as $receipt)
            <article class="pending-record">
                <table class="record-heading"><tr>
                    <th class="record-code">Recibo {{ $receipt->identifier->code }}</th>
                    <th>Fecha de compra<br>{{ $receipt->cashSession->work_date->format('d/m/Y') }}</th>
                    <th>Trabajador<br>{{ $receipt->cashSession->user->name }}</th>
                    <th>Sucursal y caja<br>{{ $receipt->cashSession->branch_name_snapshot }} · {{ $receipt->cashSession->cash_drawer_name_snapshot }}</th>
                </tr><tr><td colspan="4"><strong>Cliente:</strong> {{ $receipt->customer_name ?? 'Cliente ocasional' }}</td></tr></table>
                <table class="detail-table"><tbody>
                    <tr><th>Valor de compra</th><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td><th>Pagado</th><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</td><th>Falta pagar</th><td class="money-row">Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</td></tr>
                    <tr><th>Estado</th><td>{{ $receipt->payment_status }}</td><th>Último pago</th><td colspan="2">{{ $receipt->last_paid_at?->format('d/m/Y H:i') ?? 'Sin pagos' }}</td><td><a class="link" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">Ver recibo</a></td></tr>
                </tbody></table>
            </article>
        @empty
            <table class="detail-table"><tbody><tr><td class="empty">No hay compras pendientes de pago.</td></tr></tbody></table>
        @endforelse
    </section>

    <section class="section">
        <h2 class="section-title">03 · Gastos y movimientos de caja</h2>
        @forelse($movement_rows as $row)
            @php($session = $row['session'])
            @php($entry = $row['entry'])
            <article class="movement-record">
                <table class="record-heading"><tr>
                    <th class="record-code">@if($entry['movement'])<a class="link" href="{{ route('cash-sessions.movements.show', [$session, $entry['movement']]) }}">{{ $entry['code'] }}</a>@else{{ $entry['code'] }}@endif</th>
                    <th>Sucursal<br>{{ $session->branch_name_snapshot }}</th>
                    <th>Trabajador<br>{{ $session->user->name }}</th>
                    <th>Caja<br>{{ $session->cash_drawer_name_snapshot }}</th>
                    <th>Fecha y hora<br>{{ $entry['occurred_at']->format('d/m/Y H:i') }}</th>
                </tr></table>
                <table class="movement-table"><tbody>
                    <tr><th style="width:22%">Detalle</th><td colspan="4">{{ $entry['detail'] }}</td></tr>
                    <tr><th>Ingreso (Bs)</th><td>{{ $entry['income'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['income']) : '—' }}</td><th>Egreso (Bs)</th><td>{{ $entry['expense'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['expense']) : '—' }}</td><th>Abono (Bs)</th><td>{{ $entry['installment_payment'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['installment_payment']) : '—' }}</td></tr>
                    <tr><th>Saldo en caja (Bs)</th><td>Bs {{ \App\Services\MoneyAmount::localized($entry['balance']) }}</td><th>Recibido de sucursal</th><td>{{ $entry['received_branch'] ?? '—' }}</td><th>Enviado a sucursal</th><td>{{ $entry['sent_branch'] ?? '—' }}</td></tr>
                    <tr><th>Observaciones</th><td colspan="5">{{ $entry['observations'] ?? '—' }}</td></tr>
                </tbody></table>
            </article>
        @empty
            <table class="movement-table"><tbody><tr><td class="empty">No hay movimientos ni aperturas de caja hoy.</td></tr></tbody></table>
        @endforelse
    </section>

    <section class="section">
        <h2 class="section-title">04 · Conteo de efectivo en bolivianos</h2>
        <table class="count-table">
            <thead><tr><th>Sucursal</th><th>Trabajador</th><th>Caja</th><th>Jornada</th><th>Saldo esperado (Bs)</th><th>Efectivo contado (Bs)</th><th>Diferencia (Bs)</th><th>Fecha de cierre</th></tr></thead>
            <tbody>
                @forelse($cash_count_rows as $daily)
                    @php($session = $daily['session'])
                    @php($report = $daily['report'])
                    <tr>
                        <td>{{ $session->branch_name_snapshot }}</td><td>{{ $session->user->name }}</td><td>{{ $session->cash_drawer_name_snapshot }}</td><td>{{ $session->status === 'open' ? 'Abierta' : 'Cerrada' }}</td>
                        <td class="number">Bs {{ \App\Services\MoneyAmount::localized($report['cash_theoretical']) }}</td><td>{{ $report['cash_counted'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($report['cash_counted']) : 'Pendiente al cierre' }}</td><td class="number">{{ $report['cash_close_difference'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($report['cash_close_difference']) : '—' }}</td><td>{{ $session->closed_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">No hay jornadas registradas hoy.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if(count($denomination_rows))
            <p class="section-note" style="margin-top:3mm">El detalle por denominación conserva el conteo original registrado al cierre. Si hubo una rectificación, el resumen superior muestra el importe corregido.</p>
            <h3 class="section-title" style="margin-top:3mm">Detalle de billetes y monedas</h3>
            <table class="count-table">
                <thead><tr><th>Sucursal</th><th>Trabajador</th><th>Caja</th><th>Denominación</th><th>Sueltos</th><th>Fajos</th><th>Paquetes</th><th>Total de piezas</th><th>Importe (Bs)</th></tr></thead>
                <tbody>
                    @foreach($denomination_rows as $row)
                        <tr><td>{{ $row['session']->branch_name_snapshot }}</td><td>{{ $row['session']->user->name }}</td><td>{{ $row['session']->cash_drawer_name_snapshot }}</td><td>{{ $row['label'] }}</td><td class="number">{{ \App\Services\MoneyAmount::localizedInteger($row['loose']) }}</td><td class="number">{{ $row['bundles'] !== null ? \App\Services\MoneyAmount::localizedInteger($row['bundles']) : '—' }}</td><td class="number">{{ $row['packages'] !== null ? \App\Services\MoneyAmount::localizedInteger($row['packages']) : '—' }}</td><td class="number">{{ \App\Services\MoneyAmount::localizedInteger($row['pieces']) }}</td><td class="number">Bs {{ \App\Services\MoneyAmount::localized($row['amount']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    </main>
</body>
</html>
