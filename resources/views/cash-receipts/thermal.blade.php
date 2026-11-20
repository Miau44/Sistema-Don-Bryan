<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibo {{ $receipt->identifier->code }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font: 12px/1.35 Arial, sans-serif; }
        .toolbar { padding: 12px; font: 14px Arial, sans-serif; }
        .toolbar button { padding: 10px 16px; cursor: pointer; }
        .slip { width: 72mm; margin: 0 auto; padding: 4mm 2mm 7mm; }
        h1 { margin: 0 0 2mm; text-align: center; font-size: 17px; }
        h2 { margin: 0 0 3mm; text-align: center; font-size: 14px; }
        p { margin: 1.5mm 0; }
        .code { margin: 3mm 0; border: 1px solid #111; padding: 2mm; text-align: center; font-size: 16px; font-weight: bold; overflow-wrap: anywhere; }
        .rule { border-top: 1px dashed #222; margin: 3mm 0; }
        .line { display: flex; justify-content: space-between; gap: 2mm; }
        .line span:last-child { text-align: right; }
        .total { font-size: 15px; font-weight: bold; }
        .copy { border: 1px solid #111; padding: 1mm 2mm; text-align: center; font-weight: bold; }
        .signature { height: 20mm; margin-top: 7mm; border-bottom: 1px solid #111; text-align: center; display: flex; align-items: end; justify-content: center; padding-bottom: 1mm; }
        .notice { margin-top: 3mm; text-align: center; font-size: 10px; }
        .second { page-break-before: always; }
        @media print { .toolbar { display: none; } .slip { margin: 0; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Imprimir 2 copias</button> <span>Rollo 80 mm · ancho útil 72 mm · diálogo/controlador del navegador</span></div>
@foreach(['COPIA CLIENTE', 'COPIA REGISTRO / ARCHIVO'] as $index => $copy)
    <article class="slip {{ $index === 1 ? 'second' : '' }}">
        <h1>RECIBO</h1>
        <div class="copy">{{ $copy }}</div>
        <p>{{ $receipt->cashSession->branch_name_snapshot }} · {{ $receipt->cashSession->cash_drawer_name_snapshot }}</p>
        <p>Fecha y hora: {{ $receipt->created_at->format('d/m/Y H:i') }}</p>
        <div class="code">N.º {{ $receipt->identifier->code }}</div>
        @if($index === 1)<p><strong>ARCHIVO · MISMO RECIBO {{ $receipt->identifier->code }}</strong></p>@endif
        <p>Cliente: {{ $receipt->customer_name }}</p>
        <p>Procedencia: {{ $receipt->origin }}</p>
        <div class="rule"></div>
        <div class="line"><span>Peso</span><span>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->weight_total, 0, 6) }} g</span></div>
        <div class="line"><span>Ley</span><span>{{ \App\Services\MoneyAmount::localizedDecimal($receipt->gold_purity, 0, 6) }} %</span></div>
        <div class="line"><span>Precio / g</span><span>Bs {{ \App\Services\MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 2) }}</span></div>
        <div class="line"><span>Subtotal</span><span>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</span></div>
        <div class="line"><span>Anticipo</span><span>Bs {{ \App\Services\MoneyAmount::localized($receipt->advance_amount ?? '0.00') }}</span></div>
        <div class="rule"></div>
        <div class="line total"><span>TOTAL</span><span>Bs {{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }}</span></div>
        <div class="signature">Firma del cliente</div>
        <p class="notice">Responsable: {{ $receipt->recordedBy->name }}<br>Documento interno de control. No es factura fiscal.</p>
    </article>
@endforeach
</body>
</html>
