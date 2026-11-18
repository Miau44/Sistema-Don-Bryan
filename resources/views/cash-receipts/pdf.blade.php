<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 12mm; }
        body { color: #292524; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        .receipt { border: 2px solid #44403c; padding: 18px; }
        h1 { margin: 0 0 4px; font-size: 20px; }
        h2 { margin: 18px 0 8px; font-size: 14px; }
        .muted { color: #78716c; }
        .folio { color: #92400e; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border-bottom: 1px solid #d6d3d1; padding: 8px; text-align: left; }
        th { width: 42%; }
        .paid { font-size: 17px; font-weight: bold; }
        .notice { margin-top: 24px; border-top: 1px solid #a8a29e; padding-top: 12px; text-align: center; font-weight: bold; }
        .signature { display: table; width: 100%; margin-top: 52px; }
        .signature > div { display: table-cell; width: 50%; text-align: center; }
        .line { border-top: 1px solid #78716c; margin: 0 18px 5px; padding-top: 5px; }
    </style>
</head>
<body>
<article class="receipt">
    <p class="muted">{{ $receipt->cashSession->branch_name_snapshot }} · {{ $receipt->cashSession->cash_drawer_name_snapshot }}</p>
    <h1>RECIBO INTERNO DE {{ $receipt->operation_type === 'sale' ? 'VENTA' : 'COMPRA' }}</h1>
    <p class="folio">{{ $receipt->identifier->code }}</p>
    <p>{{ $receipt->created_at->format('d/m/Y H:i') }} · {{ $receipt->recordedBy->name }}</p>
    <table>
        <tr><th>Peso total del material</th><td>{{ $receipt->weight_total }} g</td></tr>
        <tr><th>Precio por gramo</th><td>{{ $receipt->price_per_gram }} {{ $receipt->currency_code }}/g</td></tr>
        <tr><th>Ley reportada por máquina</th><td>{{ $receipt->gold_purity }} %</td></tr>
        <tr><th>Dinero efectivamente {{ $receipt->operation_type === 'sale' ? 'recibido' : 'pagado' }}</th><td class="paid">{{ \App\Services\MoneyAmount::localized($receipt->cancelled_total) }} {{ $receipt->currency_code }}</td></tr>
        <tr><th>Jornada</th><td>{{ $receipt->cashSession->work_date->format('d/m/Y') }}</td></tr>
    </table>
    <p class="muted">Los pagos acumulados y valores comerciales derivados no se calculan hasta contar con reglas confirmadas.</p>
    <div class="signature"><div><div class="line">{{ $receipt->recordedBy->name }}<br>Responsable</div></div><div><div class="line">Firma de recepción</div></div></div>
    <p class="notice">Documento interno de control. No es factura fiscal.</p>
</article>
</body>
</html>
