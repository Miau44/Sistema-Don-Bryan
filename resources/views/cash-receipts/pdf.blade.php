<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A5 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font-family: "DejaVu Sans Mono", monospace; font-size: 10px; line-height: 1.35; }
        .receipt { width: 100%; }
        .store { margin: 0 0 4mm; text-align: center; font-size: 9px; }
        h1 { margin: 0 0 1mm; text-align: center; font-size: 19px; letter-spacing: 2px; }
        .subtitle { margin: 0 0 4mm; text-align: center; font-size: 9px; }
        .meta { display: table; width: 100%; border-collapse: collapse; }
        .meta-row { display: table-row; }
        .meta-label, .meta-value { display: table-cell; padding: 1mm 0; vertical-align: top; }
        .meta-label { width: 34%; padding-right: 3mm; white-space: nowrap; }
        .folio { margin: 2mm 0; text-align: right; font-weight: bold; }
        .rule { border-top: 1px solid #111; margin: 3mm 0; }
        .items { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .items th, .items td { border: .5px solid #111; padding: 2mm 1mm; }
        .items th { text-align: center; font-size: 8px; }
        .items td { text-align: right; white-space: nowrap; }
        .items td:first-child { text-align: center; }
        .summary { width: 78%; margin: 4mm 0 0 auto; border-collapse: collapse; }
        .summary td { padding: 1mm 0; vertical-align: top; }
        .summary td:first-child { padding-right: 3mm; }
        .amount { text-align: right; white-space: nowrap; }
        .total td { border-top: 1px solid #111; padding-top: 2mm; font-size: 13px; font-weight: bold; }
        .paid td { font-weight: bold; }
        .session-date { margin-top: 4mm; text-align: right; }
        .signature { display: table; width: 100%; margin-top: 12mm; table-layout: fixed; }
        .signature > div { display: table-cell; width: 50%; text-align: center; vertical-align: bottom; }
        .line { border-top: 1px solid #111; margin: 0 5mm 2mm; padding-top: 2mm; }
        .notice { margin-top: 6mm; border-top: 1px solid #111; padding-top: 3mm; text-align: center; font-size: 9px; }
    </style>
</head>
<body>
<article class="receipt">
    @php($latestEditData = $receipt->edits->first()?->after_data ?? [])
    @php($manualAdjustmentTotal = $latestEditData['manual_adjustment_total'] ?? '0.00')
    @php($receiptTotalCents = \App\Services\MoneyAmount::toCents((string) ($receipt->subtotal ?? $receipt->cancelled_total)))
    @php($barSubtotal = \App\Services\MoneyAmount::fromCents(max(0, $receiptTotalCents - \App\Services\MoneyAmount::toCents($manualAdjustmentTotal))))
    <p class="store">{{ $receipt->cashSession->branch_name_snapshot }} · {{ $receipt->cashSession->cash_drawer_name_snapshot }}</p>
    <h1>RECIBO</h1>
    <p class="subtitle">{{ $receipt->operation_type === 'sale' ? 'VENTA HISTÓRICA' : 'COMPRA DE ORO' }} · COMPROBANTE INTERNO</p>
    <div class="meta">
        <div class="meta-row"><span class="meta-label">Fecha - Hora:</span><span class="meta-value">{{ $receipt->created_at->format('d/m/Y H:i') }}</span></div>
        <div class="meta-row"><span class="meta-label">Responsable:</span><span class="meta-value">{{ $receipt->recordedBy->name }}</span></div>
        <div class="meta-row"><span class="meta-label">Cliente:</span><span class="meta-value">{{ $receipt->customer_name ?? 'Registro histórico' }}</span></div>
        <div class="meta-row"><span class="meta-label">Procedencia del material:</span><span class="meta-value">{{ $receipt->material_origin ?: 'No registrada' }}</span></div>
    </div>
    <p class="folio">N.º {{ $receipt->identifier->code }}</p>
    <div class="rule"></div>
    <table class="items">
        <colgroup><col style="width:6%"><col style="width:17%"><col style="width:15%"><col style="width:12%"><col style="width:22%"><col style="width:28%"></colgroup>
        <thead><tr><th>BARRA</th><th>MATERIAL</th><th>PESO<br>(g)</th><th>LEY<br>%</th><th>PRECIO/g<br>({{ $receipt->currency_code }})</th><th>SUB-TOTAL<br>({{ $receipt->currency_code }})</th></tr></thead>
        <tbody>
            @forelse($receipt->items as $item)
                <tr>
                    <td>{{ $item->position }}</td>
                    <td>{{ \App\Models\CashReceiptItem::MATERIALS[$item->material] ?? $item->material ?? '—' }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->weight_grams, 2, 6) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->gold_purity) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($item->price_per_gram, 0) }}</td>
                    <td>{{ \App\Services\MoneyAmount::localized($item->subtotal) }}</td>
                </tr>
            @empty
                <tr><td>1</td><td>—</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total, 2, 6) }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }}</td><td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 0) }}</td><td>{{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td></tr>
            @endforelse
        </tbody>
    </table>
    <table class="summary">
        <tbody>
            <tr><td>SUBTOTAL DE BARRAS:</td><td class="amount">{{ \App\Services\MoneyAmount::localized($barSubtotal) }} {{ $receipt->currency_code }}</td></tr>
            @if(\App\Services\MoneyAmount::toCents($manualAdjustmentTotal) > 0)<tr><td>AJUSTES ADICIONALES:</td><td class="amount">{{ \App\Services\MoneyAmount::localized($manualAdjustmentTotal) }} {{ $receipt->currency_code }}</td></tr>@endif
            <tr><td>ENTREGADO AL COMPRAR:</td><td class="amount">{{ \App\Services\MoneyAmount::localized($receipt->payments->firstWhere('payment_type', 'initial')?->amount ?? '0.00') }} {{ $receipt->currency_code }}</td></tr>
            <tr class="total"><td>TOTAL:</td><td class="amount">{{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }} {{ $receipt->currency_code }}</td></tr>
            <tr class="paid"><td>PAGADO HASTA AHORA:</td><td class="amount">{{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }} {{ $receipt->currency_code }}</td></tr>
            <tr><td>FALTA PAGAR:</td><td class="amount">{{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }} {{ $receipt->currency_code }}</td></tr>
            <tr><td>ESTADO DEL PAGO:</td><td class="amount">{{ $receipt->payment_status }}</td></tr>
        </tbody>
    </table>
    <p class="session-date">Jornada: {{ $receipt->cashSession->work_date->format('d/m/Y') }}</p>
    <div class="signature">
        <div><div class="line">{{ $receipt->recordedBy->name }}<br>Responsable</div></div>
        <div><div class="line">Firma del cliente</div></div>
    </div>
    <p class="notice">Documento interno de control. No es factura fiscal.</p>
</article>
</body>
</html>
