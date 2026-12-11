<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Comprobante de abono</title>
    @vite('resources/js/thermal-print.js')
    <style data-receipt-style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: #111; font: 10px/1.35 "Courier New", monospace; }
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
        .slip { width: 72mm; margin: 0 auto; padding: 4mm 1mm 7mm; }
        h1 { margin: 0 0 3mm; text-align: center; font-size: 13px; letter-spacing: .5px; }
        .copy { margin: -2mm 0 3mm; text-align: center; font-size: 9px; }
        .code { margin: 0 0 2mm; text-align: center; font-weight: bold; }
        .row { display: flex; justify-content: space-between; gap: 2mm; margin: 1mm 0; }
        .row span:last-child { text-align: right; }
        .wrap { overflow-wrap: anywhere; }
        .rule { border-top: 1px solid #111; margin: 2mm 0; }
        .amount { font-size: 12px; font-weight: bold; }
        .signature { margin-top: 9mm; border-top: 1px solid #111; padding-top: 1mm; text-align: center; }
        .second { page-break-before: always; break-before: page; }
        @media print { .toolbar { display: none; } .slip { margin: 0; break-inside: avoid; page-break-inside: avoid; } }
    </style>
</head>
<body>
@include('cash-receipts.thermal-toolbar', ['receiptCode' => $voucherCode])
@foreach(['CLIENTE', 'REGISTRO / ARCHIVO'] as $index => $copy)
    <article class="slip {{ $index === 1 ? 'second' : '' }}">
        <h1>COMPROBANTE DE ABONO</h1>
        <p class="copy">COPIA {{ $copy }}</p>
        @if($index === 1)
            <p class="code">Compra {{ $receipt->identifier->code }}<br>Pago {{ $voucherCode }}</p>
        @endif
        <div class="row"><span>Fecha y hora:</span><span>{{ $payment->paid_at->format('d/m/Y H:i') }}</span></div>
        <div class="row wrap"><span>Cliente:</span><span>{{ $receipt->customer_name }}</span></div>
        <div class="rule"></div>
        <div class="row amount"><span>Pagado ahora:</span><span>Bs {{ \App\Services\MoneyAmount::localized($payment->amount) }}</span></div>
        <div class="row"><span>Compra original:</span><span>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</span></div>
        <div class="row"><span>Pagado acumulado:</span><span>Bs {{ \App\Services\MoneyAmount::localized($paidAtPayment) }}</span></div>
        <div class="row"><span>Falta pagar:</span><span>Bs {{ \App\Services\MoneyAmount::localized($remainingAtPayment) }}</span></div>
        <div class="row"><span>Estado:</span><strong>{{ \App\Services\MoneyAmount::toCents($remainingAtPayment) === 0 ? 'PAGADO' : 'PENDIENTE' }}</strong></div>
        <div class="rule"></div>
        <div class="row wrap"><span>Responsable:</span><span>{{ $payment->recordedBy?->name ?? '—' }}</span></div>
        <div class="signature">Firma de quien recibe el dinero</div>
    </article>
@endforeach
</body>
</html>
