<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @include('cash-sessions._pdf-styles')
        .manager-sheet > section[aria-label] { display: block !important; margin-bottom: 1.4mm; }
        .manager-sheet .stat-card { display: inline-block; width: 32.5%; min-height: 14mm; margin: 0 .4% 1mm 0; padding: 1.3mm 1.6mm; border: .25mm solid #DCE3EB; border-left: 1mm solid #FF5A1F; background: rgba(255,255,255,.78); vertical-align: top; }
        .manager-sheet .stat-label { color: #68716c; font-size: 6pt; }
        .manager-sheet .stat-value { display: block; margin-top: .5mm; color: #1E293B; font-size: 10pt; font-weight: bold; }
        .manager-sheet .stat-note { margin-top: .4mm; color: #68716c; font-size: 5.4pt; }
        .report-section { margin-top: 2.2mm; page-break-inside: auto; }
        .report-section h2 { margin: 0 0 .8mm; padding: 0 0 .7mm 1.6mm; border-bottom: .25mm solid #DCE3EB; border-left: 1mm solid #FF5A1F; background: rgba(255,255,255,.78); color: #1E293B; font-size: 8pt; font-weight: bold; text-transform: uppercase; }
        .report-section p { margin: 0 0 .7mm; color: #68716c; font-size: 5.8pt; }
        table.report-table { width: 100%; min-width: 0 !important; margin-top: .7mm; border-collapse: collapse; table-layout: fixed; }
        .report-table th, .report-table td { padding: .35mm .45mm; font-size: 4.6pt; line-height: 1.12; }
        .report-table th { font-size: 4.4pt; }
        .report-table td a { color: #C84B1A; text-decoration: none; }
        .report-table .empty-cell { padding: 1.5mm !important; text-align: center; }
        .manager-sheet .mast-left { width: 72%; }
        .manager-sheet .mast-right { width: 28%; }
    </style>
</head>
<body>
    <img class="watermark watermark-symbol" src="{{ public_path('images/pdf-watermarks/simbolo_verde_marca_de_agua.png') }}" alt="">
    <img class="watermark watermark-pot" src="{{ public_path('images/pdf-watermarks/olla_de_monedas_marca_de_agua.png') }}" alt="">
    <main class="report-content manager-sheet">
        <table class="masthead"><tr>
            <td class="mast-left">
                <div class="kicker">Control gerencial / Bolivianos (BOB)</div>
                <div class="title">Planilla diaria de Gerencia</div>
                <div class="branch">Todas las sucursales · Todas las cajas · Jornadas abiertas y cerradas</div>
            </td>
            <td class="mast-right">
                <div class="head-date">{{ $work_date->format('d/m/Y') }}</div>
                <div class="head-meta">Emitido {{ now()->format('H:i') }} · America/La_Paz</div>
                <div class="head-meta"><strong>PLANILLA CONSOLIDADA</strong></div>
            </td>
        </tr></table>
        @include('cash-sessions.global-report-content')
    </main>
</body>
</html>
