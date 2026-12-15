<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Recibo de compra de oro</title>
    @vite('resources/js/thermal-print.js')
    <style data-receipt-style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; background: #fff; font: 9.67px/1.25 "Courier New", monospace; }
        .toolbar { padding: 12px; font: 14px Arial, sans-serif; max-width: 900px; margin: 0 auto; }
        .toolbar-actions, .toolbar-settings { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: end; margin-bottom: 8px; }
        .toolbar button, .toolbar select, .toolbar input[type="number"] { padding: 9px 12px; font: inherit; border: 1px solid #94a3b8; border-radius: 5px; background: #fff; }
        .toolbar button { cursor: pointer; }
        .toolbar button.primary { background: #1e293b; color: #fff; border-color: #1e293b; font-weight: bold; }
        .toolbar button:disabled { opacity: .6; cursor: not-allowed; }
        .toolbar label { display: grid; gap: 4px; }
        .toolbar .cut-setting { display: flex; align-items: center; min-height: 40px; }
        .toolbar input[type="number"] { width: 95px; }
        .toolbar-hint, .toolbar-status { margin: 5px 0; color: #334155; }
        .toolbar-status[data-error="true"] { color: #b91c1c; font-weight: bold; }
        .slip { width: 72mm; margin: 0 auto; padding: 4mm 1.5mm 5mm; }
        .slip, .slip * { color: #000000 !important; font-weight: 700 !important; opacity: 1 !important; text-shadow: none !important; }
        h1 { margin: 0 0 2.5mm; text-align: center; font-size: 17.67px; letter-spacing: 1.5px; }
        .copy-label { margin: -1mm 0 2.5mm; text-align: center; font-size: 8.67px; font-weight: bold; letter-spacing: .5px; }
        .metadata { display: grid; grid-template-columns: 24mm 1fr; gap: .8mm 1mm; margin-bottom: 2.5mm; }
        .metadata dt { margin: 0; white-space: nowrap; }
        .metadata dd { margin: 0; overflow-wrap: anywhere; }
        .code { margin: 0 0 1.5mm; text-align: center; font-weight: bold; }
        .rule { border-top: 1px solid #000000; margin: 2mm 0; }
        .items { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .items th, .items td { border: .35px solid #000000; padding: .8mm .3mm; }
        .items tr, .summary { break-inside: avoid; page-break-inside: avoid; }
        .items th { text-align: center; font-size: 7.67px; line-height: 1.1; font-weight: bold; }
        .items td { text-align: right; white-space: nowrap; font-size: 7.87px; }
        .items td:first-child { text-align: center; }
        .summary { width: 68%; margin: 2.5mm auto 0; border-collapse: collapse; }
        .summary td { padding: .65mm 0; white-space: nowrap; }
        .summary td:last-child { text-align: right; padding-left: 2mm; }
        .summary .total td { border-top: 1px solid #000000; padding-top: 1.2mm; font-size: 11.67px; font-weight: bold; }
        .second { page-break-before: always; break-before: page; }
        @media print {
            .toolbar { display: none; }
            .slip { margin: 0; page-break-inside: avoid; break-inside: avoid; }
        }
    </style>
</head>
<body>
@include('cash-receipts.thermal-toolbar', ['receiptCode' => $receipt->identifier->code])
@foreach(['CLIENTE', 'REGISTRO / ARCHIVO'] as $index => $copy)
    <article class="slip {{ $index === 1 ? 'second' : '' }}">
        @php($latestEditData = $receipt->edits->first()?->after_data ?? [])
        @php($manualAdjustmentTotal = $latestEditData['manual_adjustment_total'] ?? '0.00')
        @php($receiptTotalCents = \App\Services\MoneyAmount::toCents((string) ($receipt->subtotal ?? $receipt->cancelled_total)))
        @php($barSubtotal = \App\Services\MoneyAmount::fromCents(max(0, $receiptTotalCents - \App\Services\MoneyAmount::toCents($manualAdjustmentTotal))))
        <h1>RECIBO</h1>
        @if($index === 1)<p class="copy-label">COPIA {{ $copy }}</p>@endif
        <dl class="metadata">
            <dt>Fecha-Hora:</dt><dd>{{ $receipt->created_at->format('d/m/Y H:i') }}</dd>
            <dt>Cliente:</dt><dd>{{ $receipt->customer_name }}</dd>
            <dt>Procedencia:</dt><dd>{{ $receipt->origin }}</dd>
        </dl>
        @if($index === 1)<p class="code">N.º {{ $receipt->identifier->code }}</p>@endif
        <div class="rule"></div>
        <table class="items">
            <colgroup><col style="width:8%"><col style="width:15%"><col style="width:15%"><col style="width:10%"><col style="width:20%"><col style="width:22%"><col style="width:10%"></colgroup>
            <thead><tr><th>Nro.</th><th>MAT.</th><th>PESO</th><th>LEY %</th><th>PRECIO/G</th><th>SUBTOTAL</th><th>ONZA</th></tr></thead>
            <tbody>
                @forelse($receipt->items as $item)
                    <tr>
                        <td>{{ $item->position }}</td>
                        <td>{{ \App\Models\CashReceiptItem::MATERIALS[$item->material] ?? $item->material ?? '—' }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->weight_grams, 2, 6) }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->gold_purity) }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($item->price_per_gram, 0) }}</td>
                        <td>{{ \App\Services\MoneyAmount::localized($item->subtotal) }}</td>
                        <td>0</td>
                    </tr>
                @empty
                    <tr><td>1</td><td>—</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total, 2, 6) }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }}</td><td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 0) }}</td><td>{{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td><td>0</td></tr>
                @endforelse
            </tbody>
        </table>
        <table class="summary">
            <tbody>
                <tr><td>SUBTOTAL DE BARRAS:</td><td>Bs {{ \App\Services\MoneyAmount::localized($barSubtotal) }}</td></tr>
                @if(\App\Services\MoneyAmount::toCents($manualAdjustmentTotal) > 0)<tr><td>AJUSTES ADICIONALES:</td><td>Bs {{ \App\Services\MoneyAmount::localized($manualAdjustmentTotal) }}</td></tr>@endif
                <tr><td>ANTICIPO:</td><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->payments->firstWhere('payment_type', 'initial')?->amount ?? '0.00') }}</td></tr>
                <tr class="total"><td>TOTAL:</td><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td></tr>
                <tr><td>TOTAL PAGADO:</td><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</td></tr>
                @if($receipt->remaining_amount !== '0.00')<tr><td>SALDO PENDIENTE:</td><td>Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</td></tr>@endif
            </tbody>
        </table>
    </article>
@endforeach
</body>
</html>
