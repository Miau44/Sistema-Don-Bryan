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
        body { margin: 0; color: #000; background: #fff; font: 10.5px/1.2 Consolas, "Cascadia Mono", "Roboto Mono", ui-monospace, monospace; }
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
        .slip { width: 72mm; margin: 0 auto; padding: 2mm .5mm 3mm; }
        .slip, .slip * { box-sizing: border-box; color: #000 !important; font-family: Consolas, "Cascadia Mono", "Roboto Mono", ui-monospace, monospace !important; font-size: 10.5px !important; font-weight: 600; letter-spacing: 0 !important; opacity: 1 !important; text-shadow: none !important; }
        h1, .copy-label, .code, .items th, .summary .total { font-weight: 700 !important; }
        h1 { margin: 0 0 1.5mm; text-align: center; }
        .copy-label { margin: 0 0 1.5mm; text-align: center; }
        .metadata { display: grid; grid-template-columns: 24mm 1fr; gap: .5mm 1mm; margin: 0 0 1.5mm; }
        .metadata dt { margin: 0; white-space: nowrap; }
        .metadata dd { margin: 0; overflow-wrap: anywhere; }
        .code { margin: 0 0 1mm; text-align: center; }
        .rule { border-top: .2mm solid #000; margin: 1mm 0; }
        .items { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .items th, .items td { border: .2mm solid #000; padding: 0; }
        .items tr, .summary { break-inside: avoid; page-break-inside: avoid; }
        .items th { text-align: center; white-space: nowrap; }
        .items td { text-align: right; white-space: normal; overflow-wrap: anywhere; }
        .items td:first-child { text-align: center; }
        .summary { width: 72%; margin: 1.5mm 0 0 auto; border-collapse: collapse; }
        .summary td { padding: .25mm 0; white-space: nowrap; }
        .summary td:last-child { text-align: right; padding-left: 1mm; }
        .summary .total td { border-top: .2mm solid #000; padding-top: .6mm; }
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
        @php($receiptTotalCents = \App\Services\MoneyAmount::toCents((string) ($receipt->subtotal ?? $receipt->cancelled_total)))
        @php($advanceCents = min($receiptTotalCents, \App\Services\MoneyAmount::toCents((string) ($receipt->advance_amount ?? '0.00'))))
        @php($settlementTotal = \App\Services\MoneyAmount::fromCents(max(0, $receiptTotalCents - $advanceCents)))
        <h1>RECIBO</h1>
        @if($index === 1)<p class="copy-label">COPIA {{ $copy }}</p>@endif
        <dl class="metadata">
            <dt>Fecha-Hora:</dt><dd>{{ $receipt->created_at->format('d/m/Y H:i') }}</dd>
            <dt>Cliente:</dt><dd>{{ $receipt->customer_name }}</dd>
            <dt>Procedencia:</dt><dd>{{ $receipt->material_origin ?: 'No registrada' }}</dd>
        </dl>
        @if($index === 1)<p class="code">N.º {{ $receipt->identifier->code }}</p>@endif
        <div class="rule"></div>
        <table class="items">
            <colgroup><col style="width:8%"><col style="width:24%"><col style="width:12%"><col style="width:19%"><col style="width:27%"><col style="width:10%"></colgroup>
            <thead><tr><th>NRO</th><th>PESO</th><th>LEY %</th><th>PRECIO/G</th><th>SUB-TOTAL</th><th>ONZA</th></tr></thead>
            <tbody>
                @forelse($receipt->items as $item)
                    @php($localizedWeight = \App\Services\MoneyAmount::localizedDecimal($item->weight_grams, 2, 6))
                    @php($weightParts = explode(',', $localizedWeight, 2))
                    <tr>
                        <td>{{ $item->position }}</td>
                        <td>{{ $weightParts[0] }}@if(isset($weightParts[1]))@if(strlen($localizedWeight) > 9),<wbr>{{ $weightParts[1] }}@else,{{ $weightParts[1] }}@endif @endif</td>
                        <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->gold_purity) }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->price_per_gram, 2, 2) }}</td>
                        <td>{{ \App\Services\MoneyAmount::localizedDecimal($item->subtotal, 2, 2) }}</td>
                        <td>0,00</td>
                    </tr>
                @empty
                    <tr><td>1</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total, 2, 6) }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->price_per_gram, 2, 2) }}</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->subtotal ?? $receipt->cancelled_total, 2, 2) }}</td><td>0,00</td></tr>
                @endforelse
            </tbody>
        </table>
        <table class="summary">
            <tbody>
                <tr><td>SUBTOTAL:</td><td>{{ \App\Services\MoneyAmount::localizedDecimal((string) ($receipt->subtotal ?? $receipt->cancelled_total), 2, 2) }}</td></tr>
                <tr><td>ANTICIPO:</td><td>{{ \App\Services\MoneyAmount::localizedDecimal(\App\Services\MoneyAmount::fromCents($advanceCents), 2, 2) }}</td></tr>
                <tr class="total"><td>TOTAL:</td><td>{{ \App\Services\MoneyAmount::localizedDecimal($settlementTotal, 2, 2) }}</td></tr>
            </tbody>
        </table>
    </article>
@endforeach
</body>
</html>
