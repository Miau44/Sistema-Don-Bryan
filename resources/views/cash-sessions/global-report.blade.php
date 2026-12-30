@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Gerencia · actualización automática cada 30 segundos</p>
        <h1 class="page-title mt-2">Reporte diario de todos los trabajadores</h1>
        <p class="mt-2 text-sm text-stone-600">{{ $work_date->format('d/m/Y') }} · Todas las sucursales y cajas.</p>
    </div>
    <div class="flex items-center gap-3">
        <span class="text-sm text-stone-500">Actualizado <time data-report-updated>{{ now()->format('H:i:s') }}</time></span>
        <a class="button-secondary" href="{{ route('cash-sessions.global-report.pdf') }}" target="_blank" rel="noopener">Imprimir reportes de trabajadores</a>
        <a class="button-primary" href="{{ route('cash-sessions.global-report.manager-sheet') }}" target="_blank" rel="noopener">Imprimir planilla gerencial</a>
        <button class="button-secondary" type="button" data-refresh-global-report>Actualizar</button>
    </div>
</div>
<p class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800" data-report-refresh-error role="alert" hidden>No se pudo actualizar el reporte. Vuelve a intentarlo.</p>
<div id="global-daily-report-content" data-global-daily-report data-refresh-url="{{ route('cash-sessions.global-report', ['fragment' => 1]) }}">
    @include('cash-sessions.global-report-content')
</div>
<script>
    (() => {
        const report = document.querySelector('[data-global-daily-report]');
        const refreshButton = document.querySelector('[data-refresh-global-report]');
        const updatedAt = document.querySelector('[data-report-updated]');
        const error = document.querySelector('[data-report-refresh-error]');
        if (!report || !refreshButton) return;
        let refreshing = false;
        const refreshReport = async () => {
            if (refreshing || document.hidden) return;
            refreshing = true;
            refreshButton.disabled = true;
            try {
                const response = await fetch(report.dataset.refreshUrl, {headers: {'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store'});
                if (!response.ok) throw new Error('Refresh failed');
                report.innerHTML = await response.text();
                if (updatedAt) updatedAt.textContent = new Intl.DateTimeFormat('es-BO', {hour: '2-digit', minute: '2-digit', second: '2-digit'}).format(new Date());
                if (error) error.hidden = true;
            } catch (_) {
                if (error) error.hidden = false;
            } finally {
                refreshing = false;
                refreshButton.disabled = false;
            }
        };
        refreshButton.addEventListener('click', refreshReport);
        window.setInterval(refreshReport, 30000);
    })();
</script>
@endsection
