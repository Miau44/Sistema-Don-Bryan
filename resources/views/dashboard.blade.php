@extends('layouts.app')
@section('content')
@if($isAdminDashboard)
    @include('dashboard._admin-content')
    <p id="dashboard-refresh-status" class="mt-2 min-h-5 text-sm text-slate-500" role="status" aria-live="polite"></p>
    <script>
        (() => {
            let refreshing = false;
            const status = document.getElementById('dashboard-refresh-status');
            const syncCustomDateRequirements = () => {
                const filterForm = document.querySelector('[data-dashboard-filter]');
                if (!filterForm) return;
                const customRange = filterForm.elements.period.value === 'custom';
                filterForm.elements.from.required = customRange;
                filterForm.elements.to.required = customRange;
            };
            syncCustomDateRequirements();

            const refreshDashboard = async () => {
                if (refreshing) return;
                refreshing = true;
                if (status) status.textContent = 'Actualizando indicadores…';

                try {
                    const url = new URL(window.location.href);
                    url.searchParams.set('dashboard_fragment', '1');
                    const response = await fetch(url, {
                        headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'},
                        cache: 'no-store'
                    });
                    if (!response.ok) throw new Error('dashboard_refresh_failed');

                    const documentFragment = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const updated = documentFragment.querySelector('#management-dashboard-data');
                    const current = document.querySelector('#management-dashboard-data');
                    if (!updated || !current) throw new Error('dashboard_fragment_missing');
                    current.replaceWith(updated);
                    if (status) status.textContent = `Actualizado correctamente: ${updated.dataset.updatedAt}`;
                } catch (_) {
                    if (status) status.textContent = 'No se pudo actualizar. Se conservan los datos de la última carga correcta.';
                } finally {
                    refreshing = false;
                }
            };

            document.addEventListener('click', event => {
                if (event.target.closest('[data-dashboard-refresh]')) refreshDashboard();
            });
            document.addEventListener('change', event => {
                if (event.target.matches('[data-dashboard-filter] select[name="period"]')) syncCustomDateRequirements();
            });
            document.addEventListener('submit', event => {
                const form = event.target.closest('[data-dashboard-filter]');
                if (!form) return;
                event.preventDefault();
                const url = new URL(window.location.href);
                url.searchParams.delete('dashboard_fragment');
                for (const [key, value] of new FormData(form).entries()) {
                    const normalized = String(value).trim();
                    if (normalized === '') url.searchParams.delete(key);
                    else url.searchParams.set(key, normalized);
                }
                window.history.replaceState({}, '', url);
                refreshDashboard();
            });
            window.setInterval(() => {
                if (document.visibilityState === 'visible') refreshDashboard();
            }, 60000);
        })();
    </script>
@else
<div class="mb-7 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
    <div>
        <p class="eyebrow">{{ now()->format('d/m/Y') }} · America/La_Paz</p>
        <h1 class="page-title">Panel principal</h1>
        <p class="mt-2 text-slate-600">Hola, {{ auth()->user()->name }}. Aquí tienes el estado de la operación de hoy.</p>
    </div>
    @canany(['cajas.ver_asignada', 'cajas.ver_todas'])
        <div class="flex flex-wrap gap-2">
            @can('cajas.ver_todas')<a class="button-secondary" href="{{ route('cash-sessions.global-report') }}">Reporte diario de todos</a>@endcan
            <a class="button-primary" href="{{ route('cash-sessions.index') }}">Abrir Reporte Diario</a>
        </div>
    @endcanany
</div>

@canany(['cajas.ver_asignada', 'cajas.ver_todas'])
    <section class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6" aria-label="Indicadores de caja">
        <article class="stat-card dashboard-stat dashboard-stat-cash"><p class="stat-label">Dinero disponible según caja</p><p class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($cashAvailable) }}</p><p class="stat-note">Según movimientos y cierres registrados</p></article>
        <article class="stat-card dashboard-stat dashboard-stat-purchases"><p class="stat-label">Compras de hoy</p><p class="stat-value">{{ \App\Services\MoneyAmount::localizedInteger($purchaseCountToday) }}</p><p class="stat-note">Recibos de compra registrados hoy</p></article>
        <article class="stat-card dashboard-stat"><p class="stat-label">Oro comprado hoy</p><p class="stat-value">{{ \App\Services\MoneyAmount::localizedDecimal($goldWeightToday) }} g</p><p class="stat-note">Peso acumulado de las barras</p></article>
        <article class="stat-card dashboard-stat"><p class="stat-label">Valor comprado hoy</p><p class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($purchaseValueToday) }}</p><p class="stat-note">Incluye ajustes auditados de recibos</p></article>
        <article class="stat-card dashboard-stat dashboard-stat-pending"><p class="stat-label">Dinero pendiente de pago</p><p class="stat-value">Bs {{ \App\Services\MoneyAmount::localized($pendingAmount) }}</p><p class="stat-note">Saldos pendientes en las cajas visibles</p></article>
        <article class="stat-card dashboard-stat dashboard-stat-sessions"><p class="stat-label">Jornadas de hoy</p><p class="stat-value">{{ $todaySessions->count() }}</p><p class="stat-note"><span class="text-emerald-700">{{ $openSessionCount }} abiertas</span> · <span class="text-slate-600">{{ $closedSessionCount }} cerradas</span></p></article>
    </section>
@endcanany
@endif

@if($isAdminDashboard)
    <div class="management-dashboard-extras">
@endif

@if(! $isAdminDashboard && $managementBalances)
    <section class="mb-8">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <div><p class="eyebrow">Gerencia</p><h2 class="text-lg font-bold text-brand-navy">Saldos por sucursal</h2></div>
            <a class="text-sm font-semibold text-orange-700 hover:underline" href="{{ route('cash-overview.index') }}">Ver panel gerencial</a>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach($managementBalances['branches'] as $branchBalance)
                <article class="branch-balance-card">
                    <div class="flex items-start justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $branchBalance['branch']->code }}</p><h3 class="mt-1 font-semibold text-brand-navy">{{ $branchBalance['branch']->name }}</h3></div><span class="status-pill {{ $branchBalance['has_open_session'] ? 'status-active' : 'status-inactive' }}">{{ $branchBalance['has_open_session'] ? 'Jornada abierta' : ($branchBalance['has_any_session'] ? 'Sin jornada abierta' : 'Sin jornadas') }}</span></div>
                    <div class="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3">
                        <div><p class="text-xs text-slate-500">Disponible según caja</p><strong class="mt-1 block tabular-nums text-brand-dark">Bs {{ \App\Services\MoneyAmount::localized($branchBalance['current']['BOB'] ?? '0.00') }}</strong></div>
                        <div><p class="text-xs text-slate-500">Pendiente</p><strong class="mt-1 block tabular-nums text-brand-dark">Bs {{ \App\Services\MoneyAmount::localized($branchBalance['pending']) }}</strong></div>
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endif

@canany(['sucursales.ver_todas', 'sucursales.ver_asignada', 'sucursales.administrar'])
    <section class="mb-8">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3"><div><p class="eyebrow">Estructura</p><h2 class="text-lg font-bold text-brand-navy">@if($isAdminDashboard)<x-cash-receipt-icon name="branch"/>@endif Sucursales y cajas</h2></div><div class="flex items-center gap-3">@can('sucursales.administrar')<a class="button-secondary !py-2" href="{{ route('branches.create') }}">Nueva sucursal</a>@endcan</div></div>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <article class="stat-card"><p class="stat-label">Sucursales visibles</p><p class="stat-value">{{ $branches->count() }}</p><p class="stat-note">{{ auth()->user()->hasPermission('sucursales.ver_todas') ? 'Configuradas en el sistema' : 'Asignadas a tu usuario' }}</p></article>
            <article class="stat-card"><p class="stat-label">Cajas visibles</p><p class="stat-value">{{ $drawerCount }}</p><p class="stat-note">Cajas y monedas configuradas</p></article>
            @if($userCount !== null)<article class="stat-card"><p class="stat-label">Usuarios activos</p><p class="stat-value">{{ $userCount }}</p><p class="stat-note">Administradores y trabajadores</p></article>@endif
        </div>
        <div class="mt-5"><livewire:branch-directory /></div>
    </section>
@endcanany

@canany(['cajas.ver_asignada', 'cajas.ver_todas', 'cajas.administrar', 'usuarios.administrar', 'roles.administrar'])
    <section class="mb-8">
        <div class="mb-3"><p class="eyebrow">Acceso directo</p><h2 class="text-lg font-bold text-brand-navy">@if($isAdminDashboard)<x-cash-receipt-icon name="movement"/>@endif Operaciones frecuentes</h2></div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @canany(['cajas.ver_asignada', 'cajas.ver_todas'])<a class="quick-link-card" href="{{ route('cash-sessions.index') }}"><span class="quick-link-icon">@if($isAdminDashboard)<x-cash-receipt-icon name="document"/>@else 01 @endif</span><span><strong>Reporte Diario</strong><small>Compras, recibos y movimientos</small></span></a>@endcanany
            @can('cajas.ver_todas')<a class="quick-link-card" href="{{ route('cash-receipts.pending') }}"><span class="quick-link-icon">@if($isAdminDashboard)<x-cash-receipt-icon name="pending"/>@else 02 @endif</span><span><strong>Control de pendientes</strong><small>Consulta y registra abonos</small></span></a><a class="quick-link-card" href="{{ route('cash-overview.index') }}"><span class="quick-link-icon">@if($isAdminDashboard)<x-cash-receipt-icon name="wallet"/>@else 03 @endif</span><span><strong>Saldos gerenciales</strong><small>Revisión de todas las sucursales</small></span></a>@endcan
            @can('traslados.administrar')<a class="quick-link-card" href="{{ route('cash-transfers.index') }}"><span class="quick-link-icon">@if($isAdminDashboard)<x-cash-receipt-icon name="movement"/>@else 04 @endif</span><span><strong>Traslados</strong><small>Seguimiento de fondos entre cajas</small></span></a>@endcan
            @can('usuarios.administrar')<a class="quick-link-card" href="{{ route('staff.index') }}"><span class="quick-link-icon">@if($isAdminDashboard)<x-cash-receipt-icon name="user"/>@else 05 @endif</span><span><strong>Usuarios</strong><small>Administración de accesos</small></span></a>@endcan
        </div>
    </section>
@endcanany

@can('auditoria.ver')
    @if($isAdminDashboard)
        <section class="management-audit-section" aria-labelledby="management-audit-title">
            <div class="management-extras-heading"><div><p class="eyebrow">Trazabilidad y control</p><h2 id="management-audit-title">Actividad reciente</h2></div></div>
            <div class="management-audit-table-wrap">
                <table class="management-audit-table">
                    <thead><tr><th>Acción registrada</th><th>Registro</th><th>Fecha y hora</th></tr></thead>
                    <tbody>
                        @forelse($recentAudits as $entry)
                            <tr><td><strong>{{ str_replace('_', ' ', $entry->action) }}</strong></td><td>{{ class_basename($entry->entity_type) }} #{{ $entry->entity_id }}</td><td><time>{{ $entry->created_at?->format('d/m/Y H:i') }}</time></td></tr>
                        @empty
                            <tr><td class="management-audit-empty" colspan="3">Todavía no hay acciones registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4"><p class="eyebrow">Trazabilidad</p><h2 class="mt-1 font-bold text-brand-navy">Actividad reciente</h2></div>
            @forelse($recentAudits as $entry)<div class="flex flex-wrap justify-between gap-x-4 gap-y-1 border-b border-slate-100 px-5 py-3 text-sm last:border-b-0"><span>{{ str_replace('_', ' ', $entry->action) }} <span class="text-slate-500">· {{ class_basename($entry->entity_type) }} #{{ $entry->entity_id }}</span></span><time class="text-slate-500">{{ $entry->created_at?->format('d/m/Y H:i') }}</time></div>@empty<p class="px-5 py-4 text-sm text-slate-500">Todavía no hay acciones registradas.</p>@endforelse
        </section>
    @endif
@endcan

@if($isAdminDashboard)
    @can('operaciones.reiniciar_datos')
        <section class="mt-6 rounded-xl border border-red-200 bg-white p-5 shadow-sm" aria-labelledby="operational-reset-title">
            @if(session('status'))
                <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900" role="status">{{ session('status') }}</div>
            @endif
            <div class="mb-4">
                <p class="text-xs font-bold uppercase tracking-wider text-red-700">Acción irreversible · solo administrador</p>
                <h2 id="operational-reset-title" class="mt-1 text-lg font-bold text-brand-navy">Reinicio mensual de datos operativos</h2>
                <p class="mt-2 max-w-4xl text-sm text-slate-700">Elimina las compras y su historial, barras, recibos, pagos y abonos, jornadas, cierres, movimientos, traslados, solicitudes de fondos y auditoría anterior. También borra las fotos de conteo de caja. Los perfiles de clientes —incluidos sus datos de registro— se conservan, pero su historial de compras quedará vacío.</p>
                <p class="mt-2 max-w-4xl text-sm text-slate-600">Se conservarán usuarios, sucursales, cajas, asignaciones, cargos y configuración. Antes, imprime o descarga y guarda fuera del sistema los reportes que necesites; el reinicio no crea un archivo de respaldo. Se conservará únicamente una nueva entrada de auditoría indicando quién hizo el reinicio.</p>
            </div>

            @if($errors->has('operational_reset'))
                <p class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">{{ $errors->first('operational_reset') }}</p>
            @endif

            <form method="post" action="{{ route('dashboard.operational-data.reset') }}" class="grid max-w-3xl gap-4" onsubmit="return window.confirm('¿Confirmas que quieres borrar permanentemente los datos operativos? Esta acción no se puede deshacer.');">
                @csrf
                <label class="grid gap-1 text-sm font-semibold text-slate-800">
                    Contraseña de administrador
                    <input class="w-full rounded-lg border border-slate-300 px-3 py-2 font-normal" type="password" name="password" autocomplete="current-password" required>
                    @error('password')<span class="font-normal text-red-700">{{ $message }}</span>@enderror
                </label>
                <label class="grid gap-1 text-sm font-semibold text-slate-800">
                    Para confirmar, escribe: <span class="font-mono text-red-800">BORRAR DATOS OPERATIVOS</span>
                    <input class="w-full rounded-lg border border-slate-300 px-3 py-2 font-normal uppercase" type="text" name="confirmation" autocomplete="off" required>
                    @error('confirmation')<span class="font-normal text-red-700">{{ $message }}</span>@enderror
                </label>
                <label class="flex items-start gap-3 text-sm text-slate-700">
                    <input class="mt-1" type="checkbox" name="archive_confirmed" value="1" required>
                    <span>Confirmo que ya guardé fuera del sistema los reportes que necesito conservar.</span>
                </label>
                @error('archive_confirmed')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
                <div>
                    <button class="rounded-lg border border-red-700 bg-red-700 px-4 py-2 text-sm font-bold text-white hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2" type="submit">Borrar datos operativos y reiniciar</button>
                </div>
            </form>
        </section>
    @endcan
    </div>
@endif
@endsection
