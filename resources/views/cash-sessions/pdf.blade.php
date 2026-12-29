<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: 330mm 216mm; margin: 6mm 7mm; }
        * { box-sizing: border-box; }
        body { position: relative; margin: 0; padding: 0; color: #243447; background: transparent; font-family: DejaVu Sans, sans-serif; font-size: 7.6pt; line-height: 1.18; }
        h1, h2, h3, p { margin: 0; }
        .masthead { width: 100%; border-collapse: collapse; border-top: 1.4mm solid #FF5A1F; color: #fff; background: #1E293B; }
        .masthead td { padding: 2.5mm 3.5mm; vertical-align: middle; }
        .mast-left { width: 70%; border-left: 1.2mm solid #FF5A1F; padding-left: 5mm !important; }
        .mast-right { width: 30%; text-align: right; }
        .kicker { font-size: 6.3pt; letter-spacing: .5pt; text-transform: uppercase; opacity: .92; }
        .title { margin-top: 1mm; font-size: 20pt; font-weight: bold; }
        .branch { margin-top: .7mm; font-size: 7.8pt; color: #DCE3EB; }
        .head-meta { font-size: 7pt; line-height: 1.3; }
        .head-date { font-size: 9.5pt; font-weight: bold; }
        .meta-bar { width: 100%; margin-top: 2mm; border-collapse: collapse; background: rgba(255,255,255,.76); }
        .meta-bar td { padding: .9mm 2mm; border: .2mm solid #DCE3EB; color: #243447; font-size: 6.4pt; }
        .meta-bar td + td { border-left-color: #e4e9ee; }
        .kpis { width: 100%; margin-top: 2.2mm; border-spacing: 1.3mm 0; table-layout: fixed; }
        .kpis td { width: 20%; border: .3mm solid #DCE3EB; border-radius: 2mm; padding: 1.8mm 1.7mm; vertical-align: top; background: rgba(255,255,255,.76); }
        .kpis td:nth-child(1) { border-left: 1.2mm solid #1E293B; }
        .kpis td:nth-child(2) { border-left: 1.2mm solid #FF5A1F; }
        .kpis td:nth-child(3), .kpis td:nth-child(4) { border-left: 1.2mm solid #15803D; }
        .label { color: #5f6964; font-size: 6.2pt; text-transform: uppercase; letter-spacing: .2pt; }
        .value { display: block; margin: .8mm 0 .4mm; font-size: 11.5pt; font-weight: bold; }
        .subvalue { color: #68716c; font-size: 5.9pt; }
        .section { margin-top: 1.8mm; }
        .section-title { padding: 0 0 .8mm 1.6mm; border-bottom: .25mm solid #DCE3EB; border-left: 1mm solid #FF5A1F; background: rgba(255,255,255,.76); color: #1E293B; font-size: 8.2pt; font-weight: bold; text-transform: uppercase; letter-spacing: .2pt; }
        .section-title .number { display: inline-block; min-width: 6mm; color: #FF5A1F; }
        .section-note { margin-top: .5mm; color: #68716c; font-size: 5.9pt; }
        table.data { width: 100%; margin-top: 1.1mm; border-collapse: collapse; table-layout: fixed; }
        .data th, .data td { border: .2mm solid #DCE3EB; padding: .55mm .75mm; vertical-align: top; overflow-wrap: break-word; }
        .data th { background: #1E293B; color: #fff; font-size: 6.4pt; font-weight: bold; text-transform: uppercase; }
        .data td { background: rgba(255,255,255,.72); font-size: 6.7pt; }
        .data tfoot th { background: #EAF0F5; color: #243447; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .muted { color: #737d77; }
        .empty { padding: 2mm !important; text-align: center; color: #737d77; }
        .columns { display: table; width: 100%; table-layout: fixed; border-spacing: 2mm 0; margin: 1.2mm -2mm 0; }
        .column { display: table-cell; vertical-align: top; }
        .summary-col { width: 49%; padding-right: 1.5mm; }
        .count-col { width: 51%; padding-left: 1.5mm; }
        .summary-grid { width: 100%; margin-top: 1mm; border-collapse: collapse; table-layout: fixed; }
        .summary-grid td { width: 33.33%; padding: .75mm .7mm; border-bottom: .2mm solid #e0e6eb; vertical-align: top; background: rgba(255,255,255,.72); }
        .summary-grid .slabel { display: block; color: #68716c; font-size: 5.7pt; }
        .summary-grid strong { display: block; margin-top: .25mm; font-size: 6.5pt; }
        .summary-difference { background: #e8f6f3 !important; color: #007b73; font-weight: bold; }
        .compact th, .compact td { padding: .35mm .8mm; }
        .closure { display: table; width: 100%; margin-top: 1.2mm; border-top: .35mm solid #DCE3EB; padding-top: .8mm; table-layout: fixed; page-break-inside: avoid; }
        .closure-left, .closure-right { display: table-cell; vertical-align: top; }
        .closure-left { width: 63%; padding-right: 4mm; }
        .closure-right { width: 37%; text-align: right; }
        .closure-title { font-size: 7pt; font-weight: bold; text-transform: uppercase; }
        .closure p { margin-top: .5mm; font-size: 6.5pt; }
        .signatures { display: table; width: 100%; table-layout: fixed; margin-top: 1mm; page-break-inside: avoid; }
        .signature { display: table-cell; width: 33.33%; padding: 0 10mm; text-align: center; vertical-align: bottom; }
        .signature-line { height: 5mm; border-bottom: .25mm solid #64748B; margin-bottom: .5mm; }
        .signature strong, .signature span { display: block; }
        .signature span { color: #68716c; font-size: 5.8pt; margin-top: .3mm; }
        .closure { background: rgba(255,255,255,.72); padding: .8mm 1.5mm .7mm; border: .2mm solid #DCE3EB; border-left: 1mm solid #FF5A1F; }
        .closure-title { color: #1E293B; }
        .summary-col, .count-col { background: transparent; }
        .data tr:nth-child(even) td, .report-table tr:nth-child(even) td { background: rgba(247,249,251,.74); }
        .report-table { width: 100%; margin-top: 1.1mm; border-collapse: collapse; table-layout: fixed; }
        .report-table th, .report-table td { border: .2mm solid #DCE3EB; padding: .4mm .6mm; vertical-align: top; overflow-wrap: break-word; }
        .report-table th { background: #1E293B; color: #fff; font-size: 6.1pt; font-weight: bold; text-transform: uppercase; }
        .report-table td { background: rgba(255,255,255,.72); font-size: 6.4pt; }
        .warning { color: #B91C1C; }
        .watermark { position: fixed; z-index: 0; display: block; }
        .watermark-symbol { top: 58mm; left: 90mm; width: 145mm; height: auto; }
        .watermark-pot { top: 116mm; right: 16mm; width: 78mm; height: auto; }
        .report-content { position: relative; z-index: 1; }
        .data thead, .report-table thead { display: table-header-group; }
        .data tr, .report-table tr { page-break-inside: avoid; }
        .section-title, .closure-title { page-break-after: avoid; }
    </style>
</head>
<body>
    <img class="watermark watermark-symbol" src="{{ public_path('images/pdf-watermarks/simbolo_verde_marca_de_agua.png') }}" alt="">
    <img class="watermark watermark-pot" src="{{ public_path('images/pdf-watermarks/olla_de_monedas_marca_de_agua.png') }}" alt="">
    <div class="report-content">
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

    <table class="masthead"><tr>
        <td class="mast-left">
            <div class="kicker">Control operativo / Bolivianos (BOB)</div>
            <div class="title">Reporte diario de caja</div>
            <div class="branch">{{ $session->branch_name_snapshot }}</div>
        </td>
        <td class="mast-right">
            <div class="head-date">{{ $session->work_date->format('d/m/Y') }}</div>
            <div class="head-meta">Hora del registro: {{ $session->opened_at->format('H:i') }} · America/La_Paz</div>
            <div class="head-meta"><strong>{{ $session->status === 'open' ? 'JORNADA ABIERTA' : 'JORNADA CERRADA' }}</strong></div>
        </td>
    </tr></table>
    <table class="meta-bar"><tr><td><strong>{{ $session->branch_code_snapshot }}</strong></td><td>{{ $session->cash_drawer_name_snapshot }}</td><td>Responsable: {{ $session->user->name }}</td><td style="text-align:right">Cifras expresadas en bolivianos (Bs)</td></tr></table>

    <table class="kpis"><tr>
        @if($session->status === 'closed')
            <td><span class="label">Dinero que debería haber en caja</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($cash_theoretical) }}</strong></td>
        @else
            <td><span class="label">Saldo inicial declarado</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong><span class="subvalue">{{ $session->balances->firstWhere('currency_code', 'BOB')?->inherited_amount !== null ? 'Saldo heredado y diferencia declarada' : 'Declarado por trabajador · sin saldo demo' }}</span></td>
        @endif
        <td><span class="label">Valor de compras del día</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong><span class="subvalue">{{ $bob_receipts->count() }} compra(s) · {{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</span></td>
        <td><span class="label">Pagos realizados hoy desde caja</span><strong class="value">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong><span class="subvalue">Importes descontados de la caja en esta jornada</span></td>
        <td><span class="label">{{ $session->status === 'closed' ? 'Dinero contado al cerrar' : 'Dinero disponible según caja' }}</span><strong class="value">{{ $session->status === 'closed' && $cash_counted === null ? 'Sin conteo' : 'Bs '.\App\Services\MoneyAmount::localized($cash_real) }}</strong></td>
        <td><span class="label">{{ $session->status === 'closed' ? 'Diferencia del cierre' : 'Diferencia de arqueo' }}</span><strong class="value {{ $cash_close_difference !== null && \App\Services\MoneyAmount::signedCents($cash_close_difference) !== 0 ? 'warning' : '' }}">{{ $session->status === 'closed' ? ($cash_close_difference !== null ? 'Bs '.\App\Services\MoneyAmount::localized($cash_close_difference) : 'No calculable') : ($bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->difference_amount) : 'Pendiente') }}</strong><span class="subvalue">{{ $cash_count_rectification ? 'Conteo rectificado por administración' : ($bobCount ? 'Teórico y contado registrados' : 'Pendiente de cierre y conteo') }}</span></td>
    </tr></table>

    <section class="section">
        <div class="section-title"><span class="number">01</span>Operaciones y recibos <span style="float:right" class="muted">Compras Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }} · Pagos hoy Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</span></div>
        <table class="data">
            <colgroup><col style="width:9%"><col style="width:12%"><col style="width:4%"><col style="width:5%"><col style="width:7%"><col style="width:8%"><col style="width:6%"><col style="width:7%"><col style="width:5%"><col style="width:3%"><col style="width:6%"><col style="width:7%"><col style="width:6%"><col style="width:6%"><col style="width:6%"><col style="width:3%"></colgroup>
            <thead><tr><th>Código</th><th>Cliente</th><th>Barra</th><th>Peso de barra (g)</th><th>Precio por gramo (Bs)</th><th>Subtotal de barra (Bs)</th><th>Ajuste acum. (Bs)</th><th>Total recibo (Bs)</th><th>Fecha</th><th>Hora</th><th>Pago acum. (g)</th><th>Pago acum. (Bs)</th><th>Pagado (Bs)</th><th>Pendiente (Bs)</th><th>Ley de barra (%)</th><th>Estado</th></tr></thead>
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
                                <td rowspan="{{ $receiptItemCount }}">{{ $receipt->identifier->code }}</td>
                                <td rowspan="{{ $receiptItemCount }}">{{ $receipt->customer_name ?? 'Histórico' }}</td>
                            @endif
                            <td class="center">{{ $item ? $item->position : '1' }}</td>
                            <td class="num">{{ \App\Services\MoneyAmount::localizedDecimal($itemWeight) }}</td>
                            <td class="num">{{ \App\Services\MoneyAmount::localizedRoundedDecimal($itemPrice, 0) }}</td>
                            <td class="num">{{ \App\Services\MoneyAmount::localized($itemSubtotal) }}</td>
                            @if($itemIndex === 0)
                                <td rowspan="{{ $receiptItemCount }}" class="num">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['adjustment']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}" class="num">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['subtotal']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}" class="center">{{ $receipt->created_at->format('d/m/Y') }}</td>
                                <td rowspan="{{ $receiptItemCount }}" class="center">{{ $receipt->created_at->format('H:i') }}</td>
                                <td rowspan="{{ $receiptItemCount }}" class="num">{{ \App\Services\MoneyAmount::localizedDecimal($receipt_running[$receipt->id]['weight']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}" class="num">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid_cumulative']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}" class="num">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['paid']) }}</td>
                                <td rowspan="{{ $receiptItemCount }}" class="num">{{ \App\Services\MoneyAmount::localized($receipt_running[$receipt->id]['pending']) }}</td>
                            @endif
                            <td class="num">{{ \App\Services\MoneyAmount::localizedDecimal($itemPurity) }}</td>
                            @if($itemIndex === 0)<td rowspan="{{ $receiptItemCount }}">{{ $receipt_running[$receipt->id]['payment_status'] }}</td>@endif
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="16" class="empty">Sin recibos registrados en esta jornada.</td></tr>
                @endforelse
            </tbody>
            @if($bob_receipts->isNotEmpty())<tfoot><tr><th colspan="3">Totales del día</th><th class="num">{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</th><th></th><th class="num">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['bar_subtotal']) }}</th><th class="num">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['adjustments']) }}</th><th class="num">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</th><th colspan="5"></th><th class="num">Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['pending']) }}</th><th class="num">{{ $receipt_totals['average_purity'] !== null ? \App\Services\MoneyAmount::localizedDecimal($receipt_totals['average_purity']).' %' : '—' }}</th><th></th></tr></tfoot>@endif
        </table>
    </section>

    @if(($receipt_edits ?? collect())->isNotEmpty())
    <section class="section">
        <div class="section-title"><span class="number">01B</span>Ediciones de recibos</div>
        <table class="report-table receipt-edits-table">
            <colgroup><col style="width:9%"><col style="width:13%"><col style="width:10%"><col style="width:19%"><col style="width:10%"><col style="width:10%"><col style="width:9%"><col style="width:10%"><col style="width:10%"></colgroup>
            <thead><tr><th>Fecha y hora</th><th>Recibo / cliente</th><th>Responsable</th><th>Motivo</th><th>Total anterior (Bs)</th><th>Nuevo total (Bs)</th><th>Cambio (Bs)</th><th>Monto agregado (Bs)</th><th>Pago adicional / movimiento</th></tr></thead>
            <tbody>
                @forelse(($receipt_edits ?? collect()) as $edit)
                    @php($deltaCents = \App\Services\MoneyAmount::signedCents($edit->amount_delta))
                    <tr>
                        <td>{{ $edit->edited_at->format('d/m/Y H:i') }}</td>
                        <td><a href="{{ route('cash-receipts.show', [$session, $edit->receipt]) }}">{{ $edit->receipt->identifier->code }}</a><br>{{ $edit->receipt->customer_name ?? 'Sin nombre' }}</td>
                        <td>{{ $edit->editedBy->name }}</td>
                        <td>{{ $edit->reason }}</td>
                        <td class="num">Bs {{ \App\Services\MoneyAmount::localized($edit->previous_subtotal) }}</td>
                        <td class="num">Bs {{ \App\Services\MoneyAmount::localized($edit->new_subtotal) }}</td>
                        <td class="num">{{ $deltaCents > 0 ? '+' : '' }}Bs {{ \App\Services\MoneyAmount::localizedDecimal($edit->amount_delta, 2, 2) }}</td>
                        <td class="num">Bs {{ \App\Services\MoneyAmount::localized($edit->after_data['amount_added'] ?? '0.00') }}</td>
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
                                <br><a href="{{ route('cash-sessions.movements.show', [$session, $correction['cash_movement_id']]) }}">{{ 'MOV-'.str_pad((string) $correction['cash_movement_id'], 8, '0', STR_PAD_LEFT) }}</a>
                                @endif
                            @elseif(\App\Services\MoneyAmount::toCents($edit->additional_payment_amount) > 0)
                                Bs {{ \App\Services\MoneyAmount::localized($edit->additional_payment_amount) }} · Egreso
                                @if($edit->cashMovement)
                                    <br><a href="{{ route('cash-sessions.movements.show', [$session, $edit->cashMovement]) }}">{{ 'MOV-'.str_pad((string) $edit->cashMovement->id, 8, '0', STR_PAD_LEFT) }}</a>
                                @endif
                            @else
                                Sin pago en caja
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">No se editaron recibos durante esta jornada.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    @endif

    <section class="section">
        <div class="section-title"><span class="number">01A</span>Control de pendientes al corte</div>
        <p class="section-note">{{ $pending_totals['count'] }} compra(s) · falta pagar Bs {{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }} · pagos acumulados al corte Bs {{ \App\Services\MoneyAmount::localized($pending_totals['paid_accumulated']) }}</p>
        @include('cash-receipts._pending-table', ['pending_receipts' => $pending_receipts])
    </section>

    @if(($legacy_receipts ?? collect())->isNotEmpty())
        <section class="section">
            <div class="section-title"><span class="number">01C</span>Recibos históricos de auditoría</div>
            <table class="report-table">
                <thead><tr><th>Código</th><th>Tipo</th><th>Fecha y hora</th><th>Peso (g)</th><th>Importe (Bs)</th></tr></thead>
                <tbody>
                    @foreach($legacy_receipts as $receipt)
                        <tr><td>{{ $receipt->identifier->code }}</td><td>Registro histórico</td><td>{{ $receipt->created_at->format('d/m/Y H:i') }}</td><td class="num">{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total) }}</td><td class="num">Bs {{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section class="section">
        <div class="section-title"><span class="number">02</span>Gastos y movimientos de caja</div>
        <table class="report-table cash-movement-table">
            <colgroup><col style="width:9%"><col style="width:11%"><col style="width:15%"><col style="width:7%"><col style="width:7%"><col style="width:12%"><col style="width:9%"><col style="width:10%"><col style="width:10%"><col style="width:10%"></colgroup>
            <thead><tr><th>Código</th><th>Fecha y hora</th><th>Detalle</th><th>Ingreso</th><th>Egreso</th><th>Abonos a compras pendientes</th><th>Saldo en caja</th><th>Dinero recibido de otra sucursal</th><th>Dinero enviado a otra sucursal</th><th>Observaciones</th></tr></thead>
            <tbody>
                @forelse($movement_history as $entry)
                    <tr><td>{{ $entry['code'] }}</td><td class="center">{{ $entry['occurred_at']->format('d/m/Y H:i') }}</td><td>{{ $entry['detail'] }}</td><td class="num">{{ $entry['income'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['income']) : '—' }}</td><td class="num">{{ $entry['expense'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['expense']) : '—' }}</td><td class="num">{{ $entry['installment_payment'] !== null ? 'Bs '.\App\Services\MoneyAmount::localized($entry['installment_payment']) : '—' }}</td><td class="num">Bs {{ \App\Services\MoneyAmount::localized($entry['balance']) }}</td><td>{{ $entry['received_branch'] ?? '—' }}</td><td>{{ $entry['sent_branch'] ?? '—' }}</td><td>{{ $entry['observations'] ?? '—' }}</td></tr>
                @empty
                    <tr><td colspan="10" class="empty">Sin gastos ni movimientos de caja.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="columns">
        <section class="column summary-col">
            <div class="section-title"><span class="number">03</span>Resumen específico del día</div>
            <table class="summary-grid"><tbody>
                <tr><td><span class="slabel">Saldo inicial</span><strong>Bs {{ \App\Services\MoneyAmount::localized($bob['opening']) }}</strong></td><td><span class="slabel">Valor compras del día</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['purchase_value']) }}</strong></td><td><span class="slabel">Pagos realizados hoy desde caja</span><strong>Bs {{ \App\Services\MoneyAmount::localized($receipt_totals['paid']) }}</strong></td></tr>
                <tr><td><span class="slabel">Otros egresos / gastos</span><strong>Bs {{ \App\Services\MoneyAmount::localized($manual_totals['expense']) }}</strong></td><td><span class="slabel">Recibido de sucursales</span><strong>Bs {{ \App\Services\MoneyAmount::localized($transfer_totals['received']) }}</strong></td><td><span class="slabel">Otros ingresos</span><strong>Bs {{ \App\Services\MoneyAmount::localized($manual_totals['income']) }}</strong></td></tr>
                <tr><td><span class="slabel">Dinero que debemos a clientes</span><strong>Bs {{ \App\Services\MoneyAmount::localized($pending_totals['amount']) }}</strong></td><td><span class="slabel">{{ $session->status === 'closed' ? 'Dinero contado al cerrar' : 'Dinero disponible según caja' }}</span><strong>{{ $session->status === 'closed' && $cash_counted === null ? 'Sin conteo' : 'Bs '.\App\Services\MoneyAmount::localized($cash_real) }}</strong></td></tr>
                <tr><td colspan="2"><span class="slabel">Pagos acumulados al corte</span><strong>Bs {{ \App\Services\MoneyAmount::localized($pending_totals['paid_accumulated']) }}</strong></td><td><span class="slabel">Gramos comprados del día</span><strong>{{ \App\Services\MoneyAmount::localizedDecimal($receipt_totals['weight']) }} g</strong></td></tr>
                <tr><td colspan="3" class="summary-difference"><span class="slabel">{{ $session->status === 'closed' ? 'Diferencia del cierre' : 'Diferencia del arqueo' }}</span><strong class="{{ $cash_close_difference !== null && \App\Services\MoneyAmount::signedCents($cash_close_difference) !== 0 ? 'warning' : '' }}">{{ $session->status === 'closed' ? ($cash_close_difference !== null ? 'Bs '.\App\Services\MoneyAmount::localized($cash_close_difference) : 'No calculable') : ($bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->difference_amount) : 'Pendiente') }}</strong></td></tr>
            </tbody></table>
        </section>

        <section class="column count-col">
            <div class="section-title"><span class="number">04</span>Conteo de efectivo en Bs</div>
            <table class="data compact">
                <thead><tr><th>Denominación</th><th class="num">Sueltos</th><th class="num">Fajos</th><th class="num">Paquetes</th><th class="num">Total piezas</th><th class="num">TOTAL (BS)</th></tr></thead>
                <tbody>
                    @php($notesCents = 0)
                    @php($coinsCents = 0)
                    @foreach($denominations as $key => [$label, $cents])
                        @php($quantity = $bobCount?->denomination_counts[$key] ?? null)
                        @php($breakdown = $bundleCounts[$key] ?? null)
                        @php($manualCount = $breakdown['manual'] ?? $quantity)
                        @php($isBill = in_array((string) $key, ['10', '20', '50', '100', '200'], true))
                        @php($amountCents = $quantity !== null ? $cents * $quantity : 0)
                        @if($isBill)
                            @php($notesCents += $amountCents)
                        @else
                            @php($coinsCents += $amountCents)
                        @endif
                        <tr>
                            <td>{{ $label }}</td>
                            <td class="num">{{ $manualCount !== null ? \App\Services\MoneyAmount::localizedInteger($manualCount) : '—' }}</td>
                            <td class="num">{{ $isBill ? \App\Services\MoneyAmount::localizedInteger($breakdown['fajos'] ?? 0) : '—' }}</td>
                            <td class="num">{{ $isBill ? \App\Services\MoneyAmount::localizedInteger($breakdown['paquetes'] ?? 0) : '—' }}</td>
                            <td class="num">{{ $quantity !== null ? \App\Services\MoneyAmount::localizedInteger($quantity) : '—' }}</td>
                            <td class="num">{{ $quantity !== null ? \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($amountCents)) : '—' }}</td>
                        </tr>
                    @endforeach
                    <tr><th colspan="5">Subtotal billetes (Bs)</th><th class="num">{{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($notesCents)) }}</th></tr>
                    <tr><th colspan="5">Subtotal monedas (Bs)</th><th class="num">{{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($coinsCents)) }}</th></tr>
                    <tr><th colspan="5">Total por denominación (Bs)</th><th class="num">{{ \App\Services\MoneyAmount::localized(\App\Services\MoneyAmount::fromCents($notesCents + $coinsCents)) }}</th></tr>
                    <tr><th colspan="5">Total contado originalmente</th><th class="num">{{ $bobCount ? 'Bs '.\App\Services\MoneyAmount::localized($bobCount->counted_amount) : '—' }}</th></tr>
                    @if($cash_count_rectification)
                        <tr><th colspan="5">Conteo vigente rectificado</th><th class="num">Bs {{ \App\Services\MoneyAmount::localized($cash_counted) }}</th></tr>
                    @endif
                </tbody>
            </table>
        </section>

    </div>

    <section class="closure">
        <div class="closure-left">
            <div class="closure-title">Cierre y trazabilidad</div>
            @if($session->status === 'closed')
                <p>Jornada cerrada el {{ $session->closed_at?->format('d/m/Y H:i') }} · Confirmada por {{ $session->closedBy?->name ?? '—' }}.</p>
                @if($session->close_observations)<p class="section-note"><strong>Observaciones del cierre:</strong> {{ $session->close_observations }}</p>@endif
                @if($bobCount && \App\Services\MoneyAmount::signedCents($bobCount->difference_amount) !== 0)
                    <p class="section-note warning"><strong>Diferencia registrada:</strong> Bs {{ \App\Services\MoneyAmount::localized($cash_close_difference ?? $bobCount->difference_amount) }}.
                        @if($bobCount->difference_confirmed_at)
                            Confirmada por {{ $bobCount->differenceConfirmedBy?->name ?? 'usuario '.$bobCount->difference_confirmed_by }} el {{ $bobCount->difference_confirmed_at->format('d/m/Y H:i') }}.
                        @else
                            Sin confirmación expresa guardada en este registro histórico.
                        @endif
                    </p>
                @endif
                @if($cash_count_rectification)<p class="section-note warning"><strong>Rectificación auditada:</strong> Bs {{ \App\Services\MoneyAmount::localized($cash_count_rectification->previous_counted_amount) }} → Bs {{ \App\Services\MoneyAmount::localized($cash_count_rectification->corrected_counted_amount) }} · {{ $cash_count_rectification->reason }} · {{ $cash_count_rectification->rectifiedBy->name }} · {{ $cash_count_rectification->rectified_at->format('d/m/Y H:i') }}.</p>@endif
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
    </div>
</body>
</html>
