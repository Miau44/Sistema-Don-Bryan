        @page { size: 330mm 216mm; margin: 8mm 8mm 13mm; }
        * { box-sizing: border-box; }
        html, body { margin: 0; color: #0F172A; background: #FFFFFF; font-family: DejaVu Sans, sans-serif; font-size: 12pt; line-height: 1.3; }
        h1, h2, h3, p { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .masthead { border-top: 1.5mm solid #FF5A1F; background: #14283D; color: #FFFFFF; }
        .masthead td { padding: 3mm 4mm; vertical-align: middle; }
        .mast-left { width: 70%; border-left: 1.2mm solid #FF5A1F; padding-left: 5mm !important; }
        .mast-right { width: 30%; text-align: right; }
        .kicker { color: #E2E8F0; font-size: 12pt; font-weight: bold; letter-spacing: .35pt; text-transform: uppercase; }
        .title { margin-top: 1mm; font-size: 20pt; font-weight: bold; }
        .branch { margin-top: 1mm; color: #E2E8F0; font-size: 12pt; }
        .head-meta { font-size: 12pt; line-height: 1.35; }
        .head-date { font-size: 16pt; font-weight: bold; }
        .meta-bar { margin-top: 2mm; }
        .meta-bar td { padding: 2mm; border: .3mm solid #CBD5E1; background: #F5F7FA; font-size: 12pt; overflow-wrap: anywhere; }
        .kpis { margin-top: 3mm; }
        .kpis td { width: 20%; padding: 2.4mm; border: .3mm solid #CBD5E1; border-left: 1mm solid #294765; background: #FFFFFF; vertical-align: top; overflow-wrap: anywhere; }
        .label, .field-label, .slabel { display: block; color: #334155; font-size: 12pt; font-weight: bold; }
        .value { display: block; margin-top: 1mm; color: #14283D; font-size: 16pt; font-weight: bold; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
        .subvalue { display: block; margin-top: 1mm; color: #334155; font-size: 12pt; }
        .section { margin-top: 4mm; }
        .section-title { margin: 0 0 2mm; padding: 1.5mm 0 1.5mm 2.5mm; border-bottom: .3mm solid #CBD5E1; border-left: 1.3mm solid #FF5A1F; color: #14283D; font-size: 13pt; font-weight: bold; page-break-after: avoid; }
        .section-note { margin: 0 0 2mm; color: #334155; font-size: 12pt; }
        .receipt-record, .movement-record, .pending-record { margin: 0 0 3mm; border: .3mm solid #CBD5E1; page-break-inside: auto; }
        .record-heading { background: #1B344E; color: #FFFFFF; }
        .record-heading th { padding: 1.8mm 2mm; border: .2mm solid #1B344E; text-align: left; font-size: 12pt; font-weight: bold; overflow-wrap: anywhere; }
        .record-heading td { padding: 1.8mm 2mm; border: .2mm solid #CBD5E1; background: #FFFFFF; color: #0F172A; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .record-heading .record-code { background: #1B344E; color: #FFFFFF; font-size: 13pt; font-weight: bold; }
        .bars-table, .detail-table, .movement-table, .count-table { margin-top: 1.5mm; }
        .bars-table th, .bars-table td,
        .detail-table th, .detail-table td,
        .movement-table th, .movement-table td,
        .count-table th, .count-table td, .receipt-edits-table th, .receipt-edits-table td { padding: 1.5mm 1.7mm; border: .25mm solid #CBD5E1; vertical-align: top; text-align: left; font-size: 12pt; overflow-wrap: anywhere; }
        .bars-table th, .detail-table th, .movement-table th, .count-table th, .receipt-edits-table th { background: #1B344E; color: #FFFFFF; font-weight: bold; }
        .bars-table tbody tr:nth-child(even) td, .detail-table tbody tr:nth-child(even) td,
        .movement-table tbody tr:nth-child(even) td, .count-table tbody tr:nth-child(even) td, .receipt-edits-table tbody tr:nth-child(even) td { background: #F5F7FA; }
        .number { text-align: right !important; font-variant-numeric: tabular-nums; overflow-wrap: normal !important; }
        .center { text-align: center !important; }
        .totals-table { margin-top: 2mm; }
        .totals-table td { width: 16.66%; padding: 2mm; border: .3mm solid #CBD5E1; background: #F5F7FA; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .totals-table strong { display: block; margin-top: 1mm; color: #14283D; font-size: 16pt; font-weight: bold; font-variant-numeric: tabular-nums; }
        .money-row { background: #E8EFF7 !important; color: #14283D; font-weight: bold; }
        .empty { padding: 3mm !important; color: #334155; text-align: center; font-size: 12pt; }
        .link { color: #B94218; font-size: 12pt; font-weight: bold; text-decoration: underline; }
        .columns { display: table; width: 100%; margin-top: 4mm; table-layout: fixed; border-spacing: 3mm 0; }
        .column { display: table-cell; vertical-align: top; }
        .summary-col { width: 49%; padding-right: 1.5mm; }
        .count-col { width: 51%; padding-left: 1.5mm; }
        .summary-grid { margin-top: 1mm; }
        .summary-grid td { width: 33.33%; padding: 2mm; border: .25mm solid #CBD5E1; background: #FFFFFF; vertical-align: top; font-size: 12pt; overflow-wrap: anywhere; }
        .summary-grid .summary-difference { background: #E8F6F3; color: #0F5132; font-weight: bold; }
        .warning { color: #991B1B; }
        .closure { display: table; width: 100%; margin-top: 3mm; border: .3mm solid #CBD5E1; border-left: 1.3mm solid #FF5A1F; background: #F8FAFC; padding: 2.5mm; table-layout: fixed; page-break-inside: avoid; }
        .closure-left, .closure-right { display: table-cell; vertical-align: top; font-size: 12pt; }
        .closure-left { width: 63%; padding-right: 4mm; }
        .closure-right { width: 37%; }
        .closure-title { margin-bottom: 1mm; color: #14283D; font-size: 13pt; font-weight: bold; text-transform: uppercase; }
        .closure p { margin-top: 1.5mm; font-size: 12pt; overflow-wrap: anywhere; }
        .signatures { display: table; width: 100%; margin-top: 3mm; table-layout: fixed; page-break-inside: avoid; }
        .signature { display: table-cell; width: 33.33%; padding: 0 8mm; text-align: center; vertical-align: bottom; font-size: 12pt; }
        .signature-line { height: 10mm; margin-bottom: 1.5mm; border-bottom: .3mm solid #14283D; }
        .signature strong, .signature span { display: block; font-size: 12pt; }
        .watermark { position: fixed; z-index: 0; display: block; opacity: .04; }
        .watermark-symbol { top: 52mm; left: 88mm; width: 145mm; height: auto; }
        .watermark-pot { top: 112mm; right: 16mm; width: 78mm; height: auto; }
        .report-content { position: relative; z-index: 1; }
        .page-break-before { page-break-before: always; }
        .data-table thead, .bars-table thead, .detail-table thead, .movement-table thead, .count-table thead, .receipt-edits-table thead { display: table-header-group; }
        .data-table tr, .bars-table tr, .detail-table tr, .movement-table tr, .count-table tr, .receipt-edits-table tr { page-break-inside: avoid; }
        .receipt-edits-table { margin-top: 1.5mm; }
        .receipt-edits-table .edit-money { text-align: right; white-space: nowrap; }
        .receipt-edits-table .edit-empty { padding: 3mm !important; color: #334155; text-align: center; }
    
