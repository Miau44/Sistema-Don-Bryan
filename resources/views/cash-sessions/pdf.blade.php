<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 10mm 9mm; }
        body { color: #292524; font-family: DejaVu Sans, sans-serif; font-size: 8px; }
        h1 { margin: 3px 0; font-size: 17px; }
        h2 { margin: 0 0 7px; font-size: 11px; }
        p { margin: 3px 0; }
        .report-heading { display: table; width: 100%; border-bottom: 2px solid #d6d3d1; padding-bottom: 8px; }
        .report-heading > div { display: table-cell; vertical-align: top; }
        .report-date { text-align: right; }
        .report-date span { display: block; margin-top: 3px; }
        .report-kicker { color: #92400e; font-size: 9px; text-transform: uppercase; }
        .report-section { margin-top: 12px; page-break-inside: avoid; }
        .currency-grid { display: table; width: 100%; table-layout: fixed; }
        .currency-card { display: table-cell; border: 1px solid #d6d3d1; padding: 6px; }
        .currency-card > span, .currency-card > strong, .currency-card > small { display: block; }
        .currency-card > strong { font-size: 13px; margin: 4px 0; }
        .summary-line { margin-top: 3px; }
        .summary-total { border-top: 1px solid #a8a29e; padding-top: 3px; font-weight: bold; }
        .summary-line span { display: inline-block; width: 56%; }
        .pending-note { border: 1px solid #fcd34d; background: #fffbeb; padding: 7px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 1px solid #d6d3d1; padding: 4px 3px; vertical-align: top; overflow-wrap: break-word; }
        th { background: #f5f5f4; font-weight: bold; }
        .cash-movement-table { font-size: 8px; table-layout: fixed; }
        .cash-movement-table th { font-size: 7px; padding: 3px 2px; overflow-wrap: anywhere; }
        .cash-movement-table td { padding: 3px 2px; overflow-wrap: anywhere; }
        .empty-cell { text-align: center; color: #78716c; padding: 9px; }
        .difference { font-weight: bold; }
        .signature-grid { display: table; width: 100%; table-layout: fixed; }
        .signature-block { display: table-cell; padding: 22px 28px 0; text-align: center; }
        .signature-block strong, .signature-block span { display: block; }
        .signature-line { height: 22px; border-bottom: 1px solid #78716c; margin-bottom: 4px; }
    </style>
</head>
<body>
    @php($isPdf = true)
    @include('cash-sessions._report-content')
</body>
</html>
