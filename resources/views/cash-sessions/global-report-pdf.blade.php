<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: 330mm 216mm; margin: 7mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #0F172A; font-family: DejaVu Sans, sans-serif; font-size: 7.4pt; line-height: 1.28; }
        h1, h2, h3, p { margin: 0; }
        .pdf-header { width: 100%; margin-bottom: 3mm; border-collapse: collapse; background: #14283D; color: #fff; }
        .pdf-header td { padding: 3mm 4mm; vertical-align: middle; }
        .pdf-brand { width: 72%; border-left: 1.4mm solid #FF5A1F; }
        .pdf-kicker { color: #CBD5E1; font-size: 7pt; font-weight: bold; letter-spacing: .7pt; text-transform: uppercase; }
        .pdf-title { margin-top: .7mm; font-size: 17pt; font-weight: bold; }
        .pdf-subtitle { margin-top: .7mm; color: #E2E8F0; font-size: 8pt; }
        .pdf-date { text-align: right; font-size: 8pt; line-height: 1.6; }
        .pdf-date strong { display: block; font-size: 12pt; }
        .global-summary { margin-bottom: 2mm; }
        .global-summary article { display: inline-block; width: 32.3%; min-height: 19mm; margin: 0 1% 1.7mm 0; padding: 2.2mm 2.5mm; border: .25mm solid #CBD5E1; border-left: 1mm solid #294765; border-radius: 1.5mm; background: #FFFFFF; vertical-align: top; }
        .global-summary article:nth-child(3n) { margin-right: 0; }
        .stat-label { color: #475569; font-size: 6.5pt; font-weight: bold; text-transform: uppercase; }
        .stat-value { display: block; margin-top: .8mm; color: #14283D; font-size: 12pt; font-weight: bold; }
        .stat-note { display: block; margin-top: .6mm; color: #64748B; font-size: 6.2pt; }
        .report-section { margin-top: 3mm; page-break-inside: auto; }
        .report-section h2 { margin: 0 0 1.2mm; padding: 1.2mm 0 1.2mm 2.2mm; border-bottom: .25mm solid #CBD5E1; border-left: 1mm solid #FF5A1F; color: #14283D; font-size: 9pt; font-weight: bold; page-break-after: avoid; }
        .report-section > p { margin: 0 0 1mm; color: #475569; font-size: 7pt; }
        .report-section > h3 { margin: 2mm 0 1mm; color: #14283D; font-size: 8pt; }
        .report-section .overflow-x-auto { display: block; width: 100%; overflow: visible; }
        table.report-table { width: 100% !important; min-width: 0 !important; margin-top: 1mm; border-collapse: collapse; table-layout: fixed; }
        .report-table thead { display: table-header-group; }
        .report-table tr { page-break-inside: avoid; }
        .report-table th, .report-table td { padding: .8mm .9mm; border: .2mm solid #CBD5E1; vertical-align: top; font-size: 6.7pt; line-height: 1.2; overflow-wrap: anywhere; }
        .report-table th { background: #1B344E; color: #FFFFFF; font-size: 6.4pt; font-weight: bold; }
        .report-table tbody tr:nth-child(even) td { background: #F5F7FA; }
        .report-table td a { color: #C2410C; text-decoration: none; }
        .report-table .empty-cell { padding: 2mm; color: #64748B; text-align: center; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th,
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td { padding: .55mm .45mm; font-size: 5.1pt; line-height: 1.12; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(1) { width: 7%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(2) { width: 7%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(3) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(4) { width: 6%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(5) { width: 8%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(6) { width: 3%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(7) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(8) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(9) { width: 6%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(10) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(11) { width: 6%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(12) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(13) { width: 4%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(14) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(15) { width: 6%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(16) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(17) { width: 5%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(18) { width: 4%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table th:nth-child(19) { width: 3%; }
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(7),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(8),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(9),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(10),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(11),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(14),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(15),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(16),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(17),
        #global-daily-report-pdf > .report-section:nth-of-type(2) .report-table td:nth-child(18) { white-space: nowrap; }
        .report-section:nth-of-type(3) .report-table td:nth-child(n+7):nth-child(-n+9),
        .report-section:nth-of-type(4) .report-table td:nth-child(n+7):nth-child(-n+10),
        .report-section:nth-of-type(5) .report-table td:nth-child(n+5):nth-child(-n+7) { text-align: right; }
    </style>
</head>
<body>
    <table class="pdf-header">
        <tr>
            <td class="pdf-brand">
                <p class="pdf-kicker">Sistema Don Bryan · Control de caja</p>
                <h1 class="pdf-title">Reporte diario consolidado</h1>
                <p class="pdf-subtitle">Todas las sucursales, cajas y trabajadores</p>
            </td>
            <td class="pdf-date">
                <strong>{{ $work_date->format('d/m/Y') }}</strong>
                Emitido {{ now()->format('d/m/Y H:i') }} · America/La_Paz
            </td>
        </tr>
    </table>

    <main id="global-daily-report-pdf">
        @include('cash-sessions.global-report-content')
    </main>
</body>
</html>
