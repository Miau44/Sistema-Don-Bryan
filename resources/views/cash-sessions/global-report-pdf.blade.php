<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @include('cash-sessions._pdf-styles')
    </style>
</head>
<body>
    <img class="watermark watermark-symbol" src="{{ public_path('images/pdf-watermarks/simbolo_verde_marca_de_agua.png') }}" alt="">
    <img class="watermark watermark-pot" src="{{ public_path('images/pdf-watermarks/olla_de_monedas_marca_de_agua.png') }}" alt="">

    @forelse($daily_reports as $daily)
        @include('cash-sessions._pdf-content', array_merge($daily['report'], ['pageBreakBefore' => !$loop->first]))
    @empty
        <main class="report-content">
            <table class="masthead"><tr>
                <td class="mast-left">
                    <div class="kicker">Control operativo / Bolivianos (BOB)</div>
                    <h1 class="title">Reporte diario de caja</h1>
                    <div class="branch">Todas las sucursales · Todas las cajas</div>
                </td>
                <td class="mast-right">
                    <div class="head-date">{{ $work_date->format('d/m/Y') }}</div>
                    <div class="head-meta">Emitido {{ now()->format('H:i') }} · America/La_Paz</div>
                    <div class="head-meta"><strong>REPORTE CONSOLIDADO</strong></div>
                </td>
            </tr></table>
            <table class="detail-table"><tbody><tr><td class="empty">No hay jornadas registradas hoy para incluir en el reporte.</td></tr></tbody></table>
        </main>
    @endforelse
</body>
</html>
