<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibo de compra de oro</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font: 10px/1.3 "Courier New", monospace; }
        .toolbar { padding: 12px; font: 14px Arial, sans-serif; }
        .toolbar button { padding: 10px 16px; cursor: pointer; }
        .slip { width: 72mm; margin: 0 auto; padding: 3mm 1.5mm 5mm; }
        .store { margin: 0 0 2mm; text-align: center; font-size: 8px; }
        h1 { margin: 0 0 1.5mm; text-align: center; font-size: 16px; letter-spacing: 1.8px; }
        .copy { margin: 0 0 2.5mm; text-align: center; font-weight: bold; font-size: 8px; letter-spacing: .7px; }
        .receipt-meta { display: grid; grid-template-columns: 25mm 1fr; gap: .7mm 1mm; margin-bottom: 2.5mm; }
        .meta-label { white-space: nowrap; }
        .code { margin: 0 0 2mm; text-align: right; font-size: 9px; font-weight: bold; }
        .rule { border-top: 1px solid #111; margin: 2mm 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .items th, .items td { border: .35px solid #111; padding: 1mm .5mm; }
        .items th { text-align: center; font-size: 7.5px; line-height: 1.1; }
        .items td { text-align: right; font-size: 8px; white-space: nowrap; }
        .items td:first-child { text-align: center; }
        .summary { width: 90%; margin: 2.5mm 0 0 auto; }
        .summary td { padding: .55mm 0; vertical-align: top; }
        .summary td:first-child { width: 58%; padding-right: 1.5mm; white-space: nowrap; }
        .summary .amount { text-align: right; white-space: nowrap; }
        .summary .total td { border-top: 1px solid #111; padding-top: 1mm; font-size: 12px; font-weight: bold; }
        .summary .paid td { font-weight: bold; }
        .signature { height: 14mm; margin-top: 5mm; border-bottom: 1px solid #111; text-align: center; display: flex; align-items: end; justify-content: center; padding-bottom: 1mm; }
        .notice { margin: 2mm 0 0; text-align: center; font-size: 8px; }
        .second { page-break-before: always; }
        @media print { .toolbar { display: none; } .slip { margin: 0; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Imprimir 2 copias</button> <span>Rollo 80 mm · ancho útil 72 mm · diálogo/controlador del navegador</span></div>
@foreach(['COPIA CLIENTE', 'COPIA REGISTRO / ARCHIVO'] as $index => $copy)
    <article class="slip {{ $index === 1 ? 'second' : '' }}">
        <p class="store">{{ $receipt->cashSession->branch_name_snapshot }} · {{ $receipt->cashSession->cash_drawer_name_snapshot }}</p>
        <h1>RECIBO</h1>
        <p class="copy">{{ $copy }}</p>
        <div class="receipt-meta">
            <span class="meta-label">Fecha - Hora:</span><span>{{ $receipt->created_at->format('d/m/Y H:i') }}</span>
            <span class="meta-label">Cliente:</span><span>{{ $receipt->customer_name }}</span>
            <span class="meta-label">Procedencia:</span><span>{{ $receipt->origin }}</span>
        </div>
        @if($index === 1)<p class="code">N.º {{ $receipt->identifier->code }}</p>@endif
        <div class="rule"></div>
        <table class="items">
            <colgroup><col style="width:8%"><col style="width:18%"><col style="width:13%"><col style="width:27%"><col style="width:34%"></colgroup>
            <thead><tr><th>NR</th><th>PESO<br>(g)</th><th>LEY<br>%</th><th>PRECIO/g<br>(Bs)</th><th>SUB-TOTAL<br>(Bs)</th></tr></thead>
            <tbody><tr>
                <td>1</td>
                <td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total, 2, 6) }}</td>
                <td>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity) }}</td>
                <td>{{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 2) }}</td>
                <td>{{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td>
            </tr></tbody>
        </table>
        <table class="summary">
            <tbody>
                <tr><td>SUBTOTAL:</td><td class="amount">Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td></tr>
                <tr><td>ENTREGADO AL COMPRAR:</td><td class="amount">Bs {{ \App\Services\MoneyAmount::localized($receipt->payments->firstWhere('payment_type', 'initial')?->amount ?? '0.00') }}</td></tr>
                <tr class="total"><td>TOTAL:</td><td class="amount">Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td></tr>
                <tr class="paid"><td>PAGADO HASTA AHORA:</td><td class="amount">Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</td></tr>
                <tr><td>FALTA PAGAR:</td><td class="amount">Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</td></tr>
                <tr><td>ESTADO DEL PAGO:</td><td class="amount">{{ $receipt->payment_status }}</td></tr>
            </tbody>
        </table>
        <div class="signature">Firma del cliente</div>
        <p class="notice">Responsable: {{ $receipt->recordedBy->name }}<br>Documento interno de control. No es factura fiscal.</p>
    </article>
@endforeach
</body>
</html>
