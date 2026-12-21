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
        .label, .field-label, .slabel { display: block; color: #334155; font-size: 12pt; font-weight: bold; }
        .value { display: block; margin-top: 1mm; color: #14283D; font-size: 16pt; font-weight: bold; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
        .subvalue { display: block; margin-top: 1mm; color: #334155; font-size: 12pt; }
        .section { margin-top: 4mm; }
        .section-title { margin: 0 0 2mm; padding: 1.5mm 0 1.5mm 2.5mm; border-bottom: .3mm solid #CBD5E1; border-left: 1.3mm solid #FF5A1F; color: #14283D; font-size: 13pt; font-weight: bold; page-break-after: avoid; }
        .section-note { margin: 0 0 2mm; color: #334155; font-size: 12pt; }
        .receipt-record, .movement-record, .pending-record { margin: 0 0 3mm; border: .3mm solid #CBD5E1; page-break-inside: auto; }
        .record-heading { background: #1B344E; color: #FFFFFF; }
        .record-heading th { padding: 1.8mm 2mm; border: .2mm solid #1B344E; text-align: left; font-size: 12pt; font-weight: bold; overflow-wrap: anywhere; }
        .record-heading td { padding: 1.8mm 2mm; border: .2mm solid #CBD5E1; background: #FFFFFF; color: #0F172A; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .record-heading .record-code { background: #1B344E; color: #FFFFFF; font-size: 13pt; font-weight: bold; }
        .bars-table, .detail-table, .movement-table, .count-table { margin-top: 1.5mm; }
        .bars-table th, .bars-table td,
        .detail-table th, .detail-table td,
        .movement-table th, .movement-table td,
        .count-table th, .count-table td, .receipt-edits-table th, .receipt-edits-table td { padding: 1.5mm 1.7mm; border: .25mm solid #CBD5E1; vertical-align: top; text-align: left; font-size: 12pt; overflow-wrap: anywhere; }
        .bars-table th, .detail-table th, .movement-table th, .count-table th, .receipt-edits-table th { background: #1B344E; color: #FFFFFF; font-weight: bold; }
        .bars-table tbody tr:nth-child(even) td, .detail-table tbody tr:nth-child(even) td,
        .movement-table tbody tr:nth-child(even) td, .count-table tbody tr:nth-child(even) td, .receipt-edits-table tbody tr:nth-child(even) td { background: #F5F7FA; }
        .number { text-align: right !important; font-variant-numeric: tabular-nums; overflow-wrap: normal !important; }
        .center { text-align: center !important; }
        .totals-table { margin-top: 2mm; }
        .totals-table td { width: 16.66%; padding: 2mm; border: .3mm solid #CBD5E1; background: #F5F7FA; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .totals-table strong { display: block; margin-top: 1mm; color: #14283D; font-size: 16pt; font-weight: bold; font-variant-numeric: tabular-nums; }
        .money-row { background: #E8EFF7 !important; color: #14283D; font-weight: bold; }
        .empty { padding: 3mm !important; color: #334155; text-align: center; font-size: 12pt; }
        .link { color: #B94218; font-size: 12pt; font-weight: bold; text-decoration: underline; }
        .columns { display: table; width: 100%; margin-top: 4mm; table-layout: fixed; border-spacing: 3mm 0; }
        .column { display: table-cell; vertical-align: top; }
        .summary-col { width: 49%; padding-right: 1.5mm; }
        .count-col { width: 51%; padding-left: 1.5mm; }
        .summary-grid { margin-top: 1mm; }
        .summary-grid td { width: 33.33%; padding: 2mm; border: .25mm solid #CBD5E1; background: #FFFFFF; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .summary-grid .summary-difference { background: #E8F6F3; color: #0F5132; font-weight: bold; }
        .warning { color: #991B1B; }
        .closure { display: table; width: 100%; margin-top: 3mm; border: .3mm solid #CBD5E1; border-left: 1.3mm solid #FF5A1F; background: #F8FAFC; padding: 2.5mm; table-layout: fixed; page-break-inside: avoid; }
        .closure-left, .closure-right { display: table-cell; vertical-align: top; font-size: 12pt; }
        .closure-left { width: 63%; padding-right: 4mm; }
        .closure-right { width: 37%; }
        .closure-title { margin-bottom: 1mm; color: #14283D; font-size: 13pt; font-weight: bold; text-transform: uppercase; }
        .closure p { margin-top: 1.5mm; font-size: 12pt; overflow-wrap: anywhere; }
        .signatures { display: table; width: 100%; margin-top: 3mm; table-layout: fixed; page-break-inside: avoid; }
        .signature { display: table-cell; width: 33.33%; padding: 0 8mm; text-align: center; vertical-align: bottom; font-size: 12pt; }
        .signature-line { height: 10mm; margin-bottom: 1.5mm; border-bottom: .3mm solid #14283D; }
        .signature strong, .signature span { display: block; font-size: 12pt; }
        .watermark { position: fixed; z-index: 0; display: block; opacity: .04; }
        .watermark-symbol { top: 52mm; left: 88mm; width: 145mm; height: auto; }
        .watermark-pot { top: 112mm; right: 16mm; width: 78mm; height: auto; }
        .report-content { position: relative; z-index: 1; }
        .data-table thead, .bars-table thead, .detail-table thead, .movement-table thead, .count-table thead, .receipt-edits-table thead { display: table-header-group; }
        .data-table tr, .bars-table tr, .detail-table tr, .movement-table tr, .count-table tr, .receipt-edits-table tr { page-break-inside: avoid; }
        .receipt-edits-table { margin-top: 1.5mm; }
        .receipt-edits-table .edit-money { text-align: right; white-space: nowrap; }
        .receipt-edits-table .edit-empty { padding: 3mm !important; color: #334155; text-align: center; }
    </style>
</head>
<body>
    @php
        $bob = $balances['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'];
        $bobCount = $session->counts->firstWhere('currency_code', 'BOB');
        $bundleCounts = $bobCount?->denomination_bundles ?? [];
        $denominations = [
            '10' => ['Billetes de Bs 10', 1000], '20' => ['Billetes de Bs 20', 2000],
            '50' => ['Billetes de Bs 50', 5000], '100' => ['Billetes de Bs 100', 10000],
            '200' => ['Billetes de Bs 200', 20000],
            '1' => ['Monedas de Bs 1', 100], '2' => ['Monedas de Bs 2', 200], '5' => ['Monedas de Bs 5', 500],
        ];
    @endphp

    <img class="watermark watermark-symbol" src="{{ public_path('images/pdf-watermarks/simbolo_verde_marca_de_agua.png') }}" alt="">
    <img class="watermark watermark-pot" src="{{ public_path('images/pdf-watermarks/olla_de_monedas_marca_de_agua.png') }}" alt="">
    <main class="report-content">
        <table class="masthead"><tr>
            <td class="mast-left">
                <div class="kicker">Control operativo / Bolivianos (BOB)</div>
                <h1 class="title">Reporte diario de caja</h1>
                <div class="branch">{{ $session->branch_name_snapshot }}</div>
            </td>
            <td class="mast-right">
                <div class="head-date">{{ $session->work_date->format('d/m/Y') }}</div>
                <div class="head-meta">Hora del registro: {{ $session->opened_at->format('H:i') }} · America/La_Paz</div>
                <div class="head-meta"><strong>{{ $session->status === 'open' ? 'JORNADA ABIERTA' : 'JORNADA CERRADA' }}</strong></div>
            </td>
        </tr></table>

        <table class="meta-bar"><tr>
            <td><strong>Sucursal</strong><br>{{ $session->branch_code_snapshot }}</td>
            <td><strong>Caja</strong><br>{{ $session->cash_drawer_name_snapshot }}</td>
            <td><strong>Responsable</strong><br>{{ $session->user->name }}</td>
            <td><strong>Moneda</strong><br>Bolivianos (Bs)</td>
        </tr></table>

        <table class="kpis"><tr>
            <td><span class="label">{{ $session->status === 'closed' ? 'Dinero que debería haber en caja' : 'Saldo inicial declarado' }}</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($session->status === 'closed' ? $cash_theoretical : $bob['opening']) }}</strong>@if($session->status === 'open')<span class="subvalue">{{ $session->balances->firstWhere('currency_code', 'BOB')?->inherited_amount !== null ? 'Saldo heredado y diferencia declarada' : 'Declarado al abrir la jornada' }}</span>@endif</td>
            <td><span class="label">Valor de compras del día</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong><span class="subvalue">{{ $bob_receipts->count() }} compra(s) · {{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</span></td>
            <td><span class="label">Pagos realizados hoy desde caja</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong><span class="subvalue">Importe descontado durante esta jornada</span></td>
            <td><span class="label">{{ $session->status === 'closed' ? 'Dinero contado al cerrar' : 'Dinero disponible según caja' }}</span><strong class="value">{{ $session->status === 'closed' && $cash_counted === null ? 'Sin conteo' : 'Bs '.\App\Services\MoneyAmount::localized($cash_real) }}</strong></td>
            <td><span class="label">{{ $session->status === 'closed' ? 'Diferencia del cierre' : 'Diferencia de arqueo' }}</span><strong class="value {{ $cash_close_difference !== null && \App\Services\MoneyAmount::signedCents($cash_close_difference) !== 0 ? 'warning' : '' }}">{{ $session->status === 'closed' ? ($cash_close_difference !== null ? 'Bs '.\App\Services\MoneyAmount::localized($cash_close_difference) : 'No calculable') : ($bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->difference_amount) : 'Pendiente') }}</strong><span class="subvalue">{{ $cash_count_rectification ? 'Conteo rectificado por administración' : ($bobCount ? 'Teórico y contado registrados' : 'Pendiente de cierre y conteo') }}</span></td>
        </tr></table>

        <section class="section">
            <h2 class="section-title">01 · Operaciones y recibos</h2>
            <p class="section-note">Compras Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }} · Pagos hoy Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</p>
            @forelse($bob_receipts as $receipt)
                @php($receiptItems = $receipt->items->isNotEmpty() ? $receipt->items : collect([null]))
                <article class="receipt-record">
                    <table class="record-heading"><tr>
                        <th class="record-code"><a class="link" href="{{ route('cash-receipts.show', [$session, $receipt]) }}">Recibo {{ $receipt->identifier->code }}</a></th>
                        <th>Cliente<br>{{ $receipt->customer_name ?? 'Histórico' }}</th>
                        <th>Fecha<br>{{ $receipt->created_at->format('d/m/Y') }}</th>
                        <th>Hora<br>{{ $receipt->created_at->format('H:i') }}</th>
                    </tr></table>
                    <table class="bars-table">
                        <thead><tr><th style="width:9%">Barra</th><th style="width:18%">Peso (g)</th><th style="width:19%">Precio por gramo (Bs)</th><th style="width:29%">Subtotal de barra (Bs)</th><th style="width:25%">Ley (%)</th></tr></thead>
                        <tbody>
                            @foreach($receiptItems as $item)
                                @php($itemWeight = $item?->weight_grams ?? $receipt->weight_total)
                                @php($itemPurity = $item?->gold_purity ?? $receipt->gold_purity)
                                @php($itemPrice = $item?->price_per_gram ?? $receipt->price_per_gram)
                                @php($itemSubtotal = $item?->subtotal ?? $receipt_running[$receipt->id]['bar_subtotal'])
                                <tr>
                                    <td class="center">{{ $item?->position ?? 1 }}</td>
                                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($itemWeight) }}</td>
                                    <td class="number">{{ \App\Services\MoneyAmount::localizedRoundedDecimal($itemPrice, 0) }}</td>
                                    <td class="number">Bs {{ \App\Services\MoneyAmount::localized($itemSubtotal) }}</td>
                                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($itemPurity) }} %</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <table class="detail-table">
                        <tbody>
                            <tr>
                                <th>Ajuste acumulado (Bs)</th><td class="number">Bs {{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['adjustment']) }}</td>
                                <th>Total del recibo (Bs)</th><td class="number money-row">Bs {{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['subtotal']) }}</td>
                            </tr>
                            <tr>
                                <th>Pago acumulado (g)</th><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_running[$receipt->id]['weight']) }}</td>
                                <th>Pago acumulado (Bs)</th><td class="number">Bs {{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid_cumulative']) }}</td>
                            </tr>
                            <tr>
                                <th>Pagado (Bs)</th><td class="number">Bs {{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid']) }}</td>
                                <th>Pendiente (Bs)</th><td class="number">Bs {{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['pending']) }}</td>
                            </tr>
                            <tr><th>Estado</th><td colspan="3">{{ $receipt_running[$receipt->id]['payment_status'] }}</td></tr>
                        </tbody>
                    </table>
                </article>
            @empty
                <table class="bars-table"><tbody><tr><td class="empty">Sin recibos registrados en esta jornada.</td></tr></tbody></table>
            @endforelse

            <table class="totals-table"><tr>
                <td><span class="slabel">Peso total</span><strong>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</strong></td>
                <td><span class="slabel">Subtotal de barras</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['bar_subtotal']) }}</strong></td>
                <td><span class="slabel">Ajustes</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['adjustments']) }}</strong></td>
                <td><span class="slabel">Compras del día</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong></td>
                <td><span class="slabel">Pendiente de esta jornada</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['pending']) }}</strong></td>
                <td><span class="slabel">Ley promedio</span><strong>{{ $receipt_totals['average_purity'] !== null ? \App\Services\MoneyAmount::localizedDecimal($receipt_totals['average_purity']).' %' : '—' }}</strong></td>
            </tr></table>
        </section>

        <section class="section">
            <h2 class="section-title">Ediciones de recibos</h2>
            <table class="receipt-edits-table">
                <thead><tr><th style="width:9%">Fecha y hora</th><th style="width:16%">Recibo / cliente</th><th style="width:10%">Responsable</th><th style="width:18%">Motivo</th><th style="width:9%">Total anterior (Bs)</th><th style="width:9%">Nuevo total (Bs)</th><th style="width:8%">Cambio total (Bs)</th><th style="width:9%">Monto agregado (Bs)</th><th style="width:12%">Pago adicional / movimiento</th></tr></thead>
                <tbody>
                    @forelse(($receipt_edits ?? collect()) as $edit)
                        @php($deltaCents = \App\Services\MoneyAmount::signedCents($edit->amount_delta))
                        <tr>
                            <td>{{ $edit->edited_at->format('d/m/Y H:i:s') }}</td>
                            <td><a class="link" href="{{ route('cash-receipts.show', [$session, $edit->receipt]) }}">{{ $edit->receipt->identifier->code }}</a><br>{{ $edit->receipt->customer_name ?? 'Sin nombre registrado' }}</td>
                            <td>{{ $edit->editedBy->name }}</td>
                            <td>{{ $edit->reason }}</td>
                            <td class="edit-money">Bs {{ \App\Services\MoneyAmount::localized($edit->previous_subtotal) }}</td>
                            <td class="edit-money">Bs {{ \App\Services\MoneyAmount::localized($edit->new_subtotal) }}</td>
                            <td class="edit-money">{{ $deltaCents > 0 ? '+' : '' }}Bs {{ \App\Services\MoneyAmount::localizedDecimal($edit->amount_delta, 2, 2) }}</td>
                            <td class="edit-money">Bs {{ \App\Services\MoneyAmount::localized($edit->after_data['amount_added'] ?? '0.00') }}</td>
                            <td>
                                @if(\App\Services\MoneyAmount::toCents($edit->additional_payment_amount) > 0)
                                    Bs {{ \App\Services\MoneyAmount::localized($edit->additional_payment_amount) }} · Egreso
                                    @if($edit->cashMovement)
                                        <br><a class="link" href="{{ route('cash-sessions.movements.show', [$session, $edit->cashMovement]) }}">{{ 'MOV-'.str_pad((string) $edit->cashMovement->id, 8, '0', STR_PAD_LEFT) }}</a>
                                    @endif
                                @else
                                    Sin pago en caja
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="edit-empty">No se editaron recibos durante esta jornada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="section">
            <h2 class="section-title">01A · Control de pendientes al corte</h2>
            <p class="section-note">{{ $pending_totals['count'] }} compra(s) · falta pagar Bs {{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }} · pagos acumulados al corte Bs {{ \App\Services\MoneyAmount::localized($pending_totals['paid_accumulated']) }}</p>
            @forelse($pending_receipts as $receipt)
                <article class="pending-record">
                    <table class="record-heading"><tr><th class="record-code">Recibo {{ $receipt->identifier->code }}</th><th>Fecha de compra<br>{{ $receipt->cashSession->work_date->format('d/m/Y') }}</th><th>Cliente<br>{{ $receipt->customer_name ?? '—' }}</th></tr></table>
                    <table class="detail-table"><tbody>
                        <tr><th>Valor de compra</th><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td><th>Dinero pagado</th><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</td><th>Falta pagar</th><td class="money-row">Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</td></tr>
                        <tr><th>Estado</th><td>{{ $receipt->payment_status }}</td><th>Último pago</th><td colspan="2">{{ $receipt->last_paid_at?->format('d/m/Y H:i') ?? 'Sin pagos' }}</td><td><a class="link" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">Ver recibo</a></td></tr>
                    </tbody></table>
                </article>
            @empty
                <table class="detail-table"><tbody><tr><td class="empty">No hay compras pendientes al corte.</td></tr></tbody></table>
            @endforelse
        </section>

        @if($legacy_receipts->isNotEmpty())
            <section class="section">
                <h2 class="section-title">01B · Recibos históricos de auditoría</h2>
                <table class="detail-table"><thead><tr><th>Código</th><th>Tipo</th><th>Fecha y hora</th><th>Peso (g)</th><th>Importe (Bs)</th></tr></thead><tbody>
                    @foreach($legacy_receipts as $receipt)
                        <tr><td>{{ $receipt->identifier->code }}</td><td>Registro histórico</td><td>{{ $receipt->created_at->format('d/m/Y H:i') }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }}</td><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }}</td></tr>
                    @endforeach
                </tbody></table>
            </section>
        @endif

        <section class="section">
            <h2 class="section-title">02 · Gastos y movimientos de caja</h2>
            @forelse($movement_history as $entry)
                <article class="movement-record">
                    <table class="record-heading"><tr>
                        <th class="record-code">@if($entry['movement'])<a class="link" href="{{ route('cash-sessions.movements.show', [$session, $entry['movement']]) }}">{{ $entry['code'] }}</a>@else{{ $entry['code'] }}@endif</th>
                        <th>Fecha y hora<br>{{ $entry['occurred_at']->format('d/m/Y H:i') }}</th>
                        <th>Saldo en caja<br>Bs {{ \App\Services\MoneyAmount::localized($entry['balance']) }}</th>
                    </tr></table>
                    <table class="movement-table"><tbody>
                        <tr><th style="width:20%">Detalle</th><td colspan="3">{{ $entry['detail'] }}</td></tr>
                        <tr>
                            <th>Ingreso</th><td>{{ $entry['income'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['income']) : '—' }}</td>
                            <th>Egreso</th><td>{{ $entry['expense'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['expense']) : '—' }}</td>
                        </tr>
                        <tr>
                            <th>Abonos a compras pendientes</th><td>{{ $entry['installment_payment'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['installment_payment']) : '—' }}</td>
                            <th>Recibido de sucursal</th><td>{{ $entry['received_branch'] ?? '—' }}</td>
                        </tr>
                        <tr><th>Enviado a sucursal</th><td>{{ $entry['sent_branch'] ?? '—' }}</td><th>Observaciones</th><td>{{ $entry['observations'] ?? '—' }}</td></tr>
                    </tbody></table>
                </article>
            @empty
                <table class="movement-table"><tbody><tr><td class="empty">Sin gastos ni movimientos de caja.</td></tr></tbody></table>
            @endforelse
        </section>

        <div class="columns">
            <section class="column summary-col">
                <h2 class="section-title">03 · Resumen específico del día</h2>
                <table class="summary-grid"><tbody>
                    <tr><td><span class="slabel">Saldo inicial</span><strong>Bs {{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong></td><td><span class="slabel">Valor compras del día</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong></td><td><span class="slabel">Pagos realizados hoy desde caja</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong></td></tr>
                    <tr><td><span class="slabel">Otros egresos / gastos</span><strong>Bs {{ \App\Services\MoneyAmount::localized($manual_totals['expense']) }}</strong></td><td><span class="slabel">Recibido de sucursales</span><strong>Bs {{ \App\Services\MoneyAmount::localized($transfer_totals['received']) }}</strong></td><td><span class="slabel">Otros ingresos</span><strong>Bs {{ \App\Services\MoneyAmount::localized($manual_totals['income']) }}</strong></td></tr>
                    <tr><td><span class="slabel">Dinero pendiente de pago a clientes</span><strong>Bs {{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }}</strong></td><td><span class="slabel">{{ $session->status === 'closed' ? 'Dinero contado al cerrar' : 'Dinero disponible según caja' }}</span><strong>{{ $session->status === 'closed' && $cash_counted === null ? 'Sin conteo' : 'Bs '.\App\Services\MoneyAmount::localized($cash_real) }}</strong></td><td><span class="slabel">Pagos acumulados al corte</span><strong>Bs {{ \App\Services\MoneyAmount::localized($pending_totals['paid_accumulated']) }}</strong></td></tr>
                    <tr><td colspan="2"><span class="slabel">Gramos comprados del día</span><strong>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</strong></td><td class="summary-difference"><span class="slabel">{{ $session->status === 'closed' ? 'Diferencia del cierre' : 'Diferencia del arqueo' }}</span><strong class="{{ $cash_close_difference !== null && \App\Services\MoneyAmount::signedCents($cash_close_difference) !== 0 ? 'warning' : '' }}">{{ $session->status === 'closed' ? ($cash_close_difference !== null ? 'Bs '.\App\Services\MoneyAmount::localized($cash_close_difference) : 'No calculable') : ($bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->difference_amount) : 'Pendiente') }}</strong></td></tr>
                </tbody></table>
            </section>

            <section class="column count-col">
                <h2 class="section-title">04 · Conteo de efectivo en Bs</h2>
                <table class="count-table">
                    <thead><tr><th>Denominación</th><th>Sueltos</th><th>Fajos</th><th>Paquetes</th><th>Total piezas</th><th>Total (Bs)</th></tr></thead>
                    <tbody>
                        @php($notesCents = 0)
                        @php($coinsCents = 0)
                        @foreach($denominations as $key => [$label, $cents])
                            @php($quantity = $bobCount?->denomination_counts[$key] ?? null)
                            @php($breakdown = $bundleCounts[$key] ?? null)
                            @php($manualCount = $breakdown['manual'] ?? $quantity)
                            @php($isBill = in_array((string) $key, ['10', '20', '50', '100', '200'], true))
                            @php($amountCents = $quantity !== null ? $cents * $quantity : 0)
                            @if($isBill) @php($notesCents += $amountCents) @else @php($coinsCents += $amountCents) @endif
                            <tr><td>{{ $label }}</td><td class="number">{{ $manualCount !== null ? \App\Services\MoneyAmount::localizedInteger($manualCount) : '—' }}</td><td class="number">{{ $isBill ? \App\Services\MoneyAmount::localizedInteger($breakdown['fajos'] ?? 0) : '—' }}</td><td class="number">{{ $isBill ? \App\Services\MoneyAmount::localizedInteger($breakdown['paquetes'] ?? 0) : '—' }}</td><td class="number">{{ $quantity !== null ? \App\Services\MoneyAmount::localizedInteger($quantity) : '—' }}</td><td class="number">{{ $quantity !== null ? \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($amountCents)) : '—' }}</td></tr>
                        @endforeach
                        <tr><th colspan="5">Subtotal billetes (Bs)</th><td class="number">{{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($notesCents)) }}</td></tr>
                        <tr><th colspan="5">Subtotal monedas (Bs)</th><td class="number">{{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($coinsCents)) }}</td></tr>
                        <tr><th colspan="5">Total por denominación (Bs)</th><td class="number">{{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($notesCents + $coinsCents)) }}</td></tr>
                        <tr><th colspan="5">Total contado originalmente</th><td class="number">{{ $bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->counted_amount) : '—' }}</td></tr>
                        @if($cash_count_rectification)<tr><th colspan="5">Conteo vigente rectificado</th><td class="number">Bs {{ \App\Services\MoneyAmount::localized($cash_counted) }}</td></tr>@endif
                    </tbody>
                </table>
            </section>
        </div>

        <section class="closure">
            <div class="closure-left">
                <h2 class="closure-title">Cierre y trazabilidad</h2>
                @if($session->status === 'closed')
                    <p>Jornada cerrada el {{ $session->closed_at?->format('d/m/Y H:i') }} · Confirmada por {{ $session->closedBy?->name ?? '—' }}.</p>
                    @if($session->close_observations)<p><strong>Observaciones del cierre:</strong> {{ $session->close_observations }}</p>@endif
                    @if($bobCount && \App\Services\MoneyAmount::signedCents($bobCount->difference_amount) !== 0)
                        <p class="warning"><strong>Diferencia registrada:</strong> Bs {{ \App\Services\MoneyAmount::localized($cash_close_difference ?? $bobCount->difference_amount) }}.
                            @if($bobCount->difference_confirmed_at)
                                Confirmada por {{ $bobCount->differenceConfirmedBy?->name ?? 'usuario '.$bobCount->difference_confirmed_by }} el {{ $bobCount->difference_confirmed_at->format('d/m/Y H:i') }}.
                            @else
                                Sin confirmación expresa guardada en este registro histórico.
                            @endif
                        </p>
                    @endif
                    @if($cash_count_rectification)<p class="warning"><strong>Rectificación auditada:</strong> Bs {{ \App\Services\MoneyAmount::localized($cash_count_rectification->previous_counted_amount) }} → Bs {{ \App\Services\MoneyAmount::localized($cash_count_rectification->corrected_counted_amount) }} · {{ $cash_count_rectification->reason }} · {{ $cash_count_rectification->rectifiedBy->name }} · {{ $cash_count_rectification->rectified_at->format('d/m/Y H:i') }}.</p>@endif
                @else
                    <p class="warning">Jornada abierta · El cierre, arqueo y observaciones están pendientes.</p>
                @endif
            </div>
            <div class="closure-right">
                <p><strong>ENTREGA:</strong> {{ $bobCount?->handed_by_name ?? 'Pendiente' }} · CI: {{ $bobCount?->handed_by_document ?? '—' }}</p>
                <p><strong>RECEPCIÓN:</strong> {{ $bobCount?->received_by_name ?? 'Pendiente' }} · CI: {{ $bobCount?->received_by_document ?? '—' }}</p>
            </div>
        </section>

        <section class="signatures">
            <div class="signature"><div class="signature-line"></div><strong>{{ $bobCount?->handed_by_name ?? $session->user->name }}</strong><span>Entrega · responsable de caja</span></div>
            <div class="signature"><div class="signature-line"></div><strong>{{ $bobCount?->received_by_name ?? 'Pendiente de recepción' }}</strong><span>Recepción y revisión</span></div>
            <div class="signature"><div class="signature-line"></div><strong>Sello</strong><span>Comercializadora</span></div>
        </section>
    </main>
</body>
</html>
