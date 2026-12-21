@page { size: 330mm 216mm; margin: 6mm 7mm; }
        * { box-sizing: border-box; }
        body { position: relative; margin: 0; padding: 0; color: #243447; background: transparent; font-family: DejaVu Sans, sans-serif; font-size: 7.6pt; line-height: 1.18; }
        h1, h2, h3, p { margin: 0; }
        .masthead { width: 100%; border-collapse: collapse; border-top: 1.4mm solid #FF5A1F; color: #fff; background: #1E293B; }
        .masthead td { padding: 2.5mm 3.5mm; vertical-align: middle; }
        .mast-left { width: 70%; border-left: 1.2mm solid #FF5A1F; padding-left: 5mm !important; }
        .mast-right { width: 30%; text-align: right; }
        .kicker { font-size: 6.3pt; letter-spacing: .5pt; text-transform: uppercase; opacity: .92; }
        .title { margin-top: 1mm; font-size: 20pt; font-weight: bold; }
        .branch { margin-top: .7mm; font-size: 7.8pt; color: #DCE3EB; }
        .head-meta { font-size: 7pt; line-height: 1.3; }
        .head-date { font-size: 9.5pt; font-weight: bold; }
        .meta-bar { width: 100%; margin-top: 2mm; border-collapse: collapse; background: rgba(255,255,255,.76); }
        .meta-bar td { padding: .9mm 2mm; border: .2mm solid #DCE3EB; color: #243447; font-size: 6.4pt; }
        .meta-bar td + td { border-left-color: #e4e9ee; }
        .kpis { width: 100%; margin-top: 2.2mm; border-spacing: 1.3mm 0; table-layout: fixed; }
        .kpis td { width: 20%; border: .3mm solid #DCE3EB; border-radius: 2mm; padding: 1.8mm 1.7mm; vertical-align: top; background: rgba(255,255,255,.76); }
        .kpis td:nth-child(1) { border-left: 1.2mm solid #1E293B; }
        .kpis td:nth-child(2) { border-left: 1.2mm solid #FF5A1F; }
        .kpis td:nth-child(3), .kpis td:nth-child(4) { border-left: 1.2mm solid #15803D; }
        .label { color: #5f6964; font-size: 6.2pt; text-transform: uppercase; letter-spacing: .2pt; }
        .value { display: block; margin: .8mm 0 .4mm; font-size: 11.5pt; font-weight: bold; }
        .subvalue { color: #68716c; font-size: 5.9pt; }
        .section { margin-top: 1.8mm; }
        .section-title { padding: 0 0 .8mm 1.6mm; border-bottom: .25mm solid #DCE3EB; border-left: 1mm solid #FF5A1F; background: rgba(255,255,255,.76); color: #1E293B; font-size: 8.2pt; font-weight: bold; text-transform: uppercase; letter-spacing: .2pt; }
        .section-title .number { display: inline-block; min-width: 6mm; color: #FF5A1F; }
        .section-note { margin-top: .5mm; color: #68716c; font-size: 5.9pt; }
        table.data { width: 100%; margin-top: 1.1mm; border-collapse: collapse; table-layout: fixed; }
        .data th, .data td { border: .2mm solid #DCE3EB; padding: .55mm .75mm; vertical-align: top; overflow-wrap: break-word; }
        .data th { background: #1E293B; color: #fff; font-size: 6.4pt; font-weight: bold; text-transform: uppercase; }
        .data td { background: rgba(255,255,255,.72); font-size: 6.7pt; }
        .data tfoot th { background: #EAF0F5; color: #243447; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .muted { color: #737d77; }
        .empty { padding: 2mm !important; text-align: center; color: #737d77; }
        .columns { display: table; width: 100%; table-layout: fixed; border-spacing: 2mm 0; margin: 1.2mm -2mm 0; }
        .column { display: table-cell; vertical-align: top; }
        .summary-col { width: 49%; padding-right: 1.5mm; }
        .count-col { width: 51%; padding-left: 1.5mm; }
        .summary-grid { width: 100%; margin-top: 1mm; border-collapse: collapse; table-layout: fixed; }
        .summary-grid td { width: 33.33%; padding: .75mm .7mm; border-bottom: .2mm solid #e0e6eb; vertical-align: top; background: rgba(255,255,255,.72); }
        .summary-grid .slabel { display: block; color: #68716c; font-size: 5.7pt; }
        .summary-grid strong { display: block; margin-top: .25mm; font-size: 6.5pt; }
        .summary-difference { background: #e8f6f3 !important; color: #007b73; font-weight: bold; }
        .compact th, .compact td { padding: .35mm .8mm; }
        .closure { display: table; width: 100%; margin-top: 1.2mm; border-top: .35mm solid #DCE3EB; padding-top: .8mm; table-layout: fixed; page-break-inside: avoid; }
        .closure-left, .closure-right { display: table-cell; vertical-align: top; }
        .closure-left { width: 63%; padding-right: 4mm; }
        .closure-right { width: 37%; text-align: right; }
        .closure-title { font-size: 7pt; font-weight: bold; text-transform: uppercase; }
        .closure p { margin-top: .5mm; font-size: 6.5pt; }
        .signatures { display: table; width: 100%; table-layout: fixed; margin-top: 1mm; page-break-inside: avoid; }
        .signature { display: table-cell; width: 33.33%; padding: 0 10mm; text-align: center; vertical-align: bottom; }
        .signature-line { height: 5mm; border-bottom: .25mm solid #64748B; margin-bottom: .5mm; }
        .signature strong, .signature span { display: block; }
        .signature span { color: #68716c; font-size: 5.8pt; margin-top: .3mm; }
        .closure { background: rgba(255,255,255,.72); padding: .8mm 1.5mm .7mm; border: .2mm solid #DCE3EB; border-left: 1mm solid #FF5A1F; }
        .closure-title { color: #1E293B; }
        .summary-col, .count-col { background: transparent; }
        .data tr:nth-child(even) td, .report-table tr:nth-child(even) td { background: rgba(247,249,251,.74); }
        .report-table { width: 100%; margin-top: 1.1mm; border-collapse: collapse; table-layout: fixed; }
        .report-table th, .report-table td { border: .2mm solid #DCE3EB; padding: .4mm .6mm; vertical-align: top; overflow-wrap: break-word; }
        .report-table th { background: #1E293B; color: #fff; font-size: 6.1pt; font-weight: bold; text-transform: uppercase; }
        .report-table td { background: rgba(255,255,255,.72); font-size: 6.4pt; }
        .warning { color: #B91C1C; }
        .watermark { position: fixed; z-index: 0; display: block; }
        .watermark-symbol { top: 58mm; left: 90mm; width: 145mm; height: auto; }
        .watermark-pot { top: 116mm; right: 16mm; width: 78mm; height: auto; }
        .report-content { position: relative; z-index: 1; }
        .page-break-before { page-break-before: always; }
        .data thead, .report-table thead { display: table-header-group; }
        .data tr, .report-table tr { page-break-inside: avoid; }
        .section-title, .closure-title { page-break-after: avoid; }