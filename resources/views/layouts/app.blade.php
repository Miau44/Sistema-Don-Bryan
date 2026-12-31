<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Panel' }} · Sistema Don Bryan</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('styles')
</head>
<body class="app-body">
    @auth
        @php
            $appUser = auth()->user();
            $routeSession = request()->route('cashSession');
            $currentBranchName = $routeSession instanceof \App\Models\CashSession
                ? $routeSession->branch_name_snapshot
                : ($appUser->hasPermission('cajas.ver_todas')
                    ? 'Todas las sucursales'
                    : ($appUser->assignedBranches()->orderBy('code')->value('name') ?? 'Sin sucursal asignada'));
        @endphp

        <div class="sidebar-backdrop" id="sidebar-backdrop" aria-hidden="true"></div>
        <aside class="app-sidebar" id="app-sidebar" aria-label="Navegación principal">
            <div class="sidebar-brand">
                <a class="brand-mark" href="{{ route('dashboard') }}" aria-label="Sistema Don Bryan, panel principal">DB</a>
                <div class="brand-copy">
                    <span>SISTEMA</span>
                    <strong>DON BRYAN</strong>
                </div>
                <button class="sidebar-close" type="button" id="sidebar-close" aria-label="Cerrar menú">×</button>
            </div>

            <div class="sidebar-context">
                <span class="context-dot"></span>
                <div><small>Sucursal actual</small><strong title="{{ $currentBranchName }}">{{ $currentBranchName }}</strong></div>
            </div>

            <nav class="sidebar-nav">
                <p class="nav-section-label">GENERAL</p>
                @if ($appUser->role !== 'trabajador')
                    <a class="nav-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}">
                        <x-nav-icon name="home"/><span>Panel principal</span>
                    </a>
                @endif
                @can('clientes.ver')
                    <a class="nav-link {{ request()->routeIs('clients.*') ? 'is-active' : '' }}" href="{{ route('clients.index') }}"><x-nav-icon name="users"/><span>Clientes</span></a>
                @endcan

                @canany(['cajas.ver_asignada', 'cajas.ver_todas'])
                    <details class="nav-group" {{ request()->routeIs('cash-sessions.*', 'cash-receipts.*') ? 'open' : '' }}>
                        <summary><x-nav-icon name="cash"/><span>Operación de caja</span><x-nav-icon name="chevron"/></summary>
                        <div class="nav-group-items">
                            <a class="nav-link {{ request()->routeIs('cash-sessions.*') ? 'is-active' : '' }}" href="{{ route('cash-sessions.index') }}">
                                <x-nav-icon name="report"/><span><strong>Reporte Diario</strong><small>Jornadas, compras y recibos</small></span>
                            </a>
                            @if($appUser->role === 'trabajador')
                                <a class="nav-link {{ request()->routeIs('cash-receipts.test-print') ? 'is-active' : '' }}" href="{{ route('cash-receipts.test-print') }}">
                                    <x-nav-icon name="report"/><span>Pesos de materiales</span>
                                </a>
                            @endif
                            @can('cajas.ver_todas')
                                <a class="nav-link {{ request()->routeIs('cash-sessions.global-report') ? 'is-active' : '' }}" href="{{ route('cash-sessions.global-report') }}"><x-nav-icon name="report"/><span>Reporte diario de todos</span></a>
                                <a class="nav-link {{ request()->routeIs('cash-receipts.pending') ? 'is-active' : '' }}" href="{{ route('cash-receipts.pending') }}"><x-nav-icon name="clock"/><span>Control de pendientes</span></a>
                                <a class="nav-link {{ request()->routeIs('cash-overview.*') ? 'is-active' : '' }}" href="{{ route('cash-overview.index') }}"><x-nav-icon name="chart"/><span>Saldos gerenciales</span></a>
                            @endcan
                            @can('traslados.administrar')
                                <a class="nav-link {{ request()->routeIs('cash-transfers.*') ? 'is-active' : '' }}" href="{{ route('cash-transfers.index') }}"><x-nav-icon name="transfer"/><span>Traslados</span></a>
                            @endcan
                        </div>
                    </details>
                @endcanany

                @if ($appUser->role !== 'trabajador')
                <details class="nav-group" {{ request()->routeIs('branches.*', 'cash-drawers.*', 'staff.*', 'roles.*', 'operation-types.*', 'audit.*') ? 'open' : '' }}>
                    <summary><x-nav-icon name="settings"/><span>Administración</span><x-nav-icon name="chevron"/></summary>
                    <div class="nav-group-items">
                        @canany(['sucursales.ver_todas', 'sucursales.ver_asignada', 'sucursales.administrar'])
                            <a class="nav-link {{ request()->routeIs('branches.*') ? 'is-active' : '' }}" href="{{ route('branches.index') }}"><x-nav-icon name="branch"/><span>Sucursales</span></a>
                        @endcanany
                        @canany(['cajas.ver_todas', 'cajas.ver_asignada', 'cajas.administrar'])
                            <a class="nav-link {{ request()->routeIs('cash-drawers.*') ? 'is-active' : '' }}" href="{{ route('cash-drawers.index') }}"><x-nav-icon name="drawer"/><span>Cajas</span></a>
                        @endcanany
                        @can('usuarios.administrar')
                            <a class="nav-link {{ request()->routeIs('staff.*') ? 'is-active' : '' }}" href="{{ route('staff.index') }}"><x-nav-icon name="users"/><span>Usuarios</span></a>
                        @endcan
                        @if (! $appUser->isAdmin())
                        @can('roles.administrar')
                            <a class="nav-link {{ request()->routeIs('roles.*') ? 'is-active' : '' }}" href="{{ route('roles.index') }}"><x-nav-icon name="roles"/><span>Cargos y permisos</span></a>
                        @endcan
                        @can('operaciones.administrar')
                            <a class="nav-link {{ request()->routeIs('operation-types.*') ? 'is-active' : '' }}" href="{{ route('operation-types.index') }}"><x-nav-icon name="code"/><span>Tipos y códigos</span></a>
                        @endcan
                        @can('auditoria.ver')
                            <a class="nav-link {{ request()->routeIs('audit.*') ? 'is-active' : '' }}" href="{{ route('audit.index') }}"><x-nav-icon name="audit"/><span>Auditoría</span></a>
                        @endcan
                        @endif
                    </div>
                </details>
                @endif
            </nav>

            @can('operaciones.reiniciar_datos')
                <div class="mt-3 border-t border-white/10 px-4 pt-3">
                    <p class="nav-section-label">MANTENIMIENTO</p>
                    <button class="nav-link w-full cursor-pointer text-left text-rose-200 hover:text-white" type="button" data-open-operational-reset-modal>
                        <x-nav-icon name="trash"/><span>Reiniciar datos operativos</span>
                    </button>
                </div>
            @endcan

            <div class="sidebar-user">
                @if($appUser->has_profile_photo)<img class="user-avatar object-cover" src="{{ route('staff.photo', $appUser) }}" alt="Foto de {{ $appUser->name }}">@else<span class="user-avatar">{{ mb_substr($appUser->name, 0, 1) }}</span>@endif
                <div class="user-meta"><strong>{{ $appUser->name }}</strong><small>{{ $appUser->roleDefinition?->name ?? $appUser->role }}</small></div>
                <a class="user-profile-link" href="{{ route('profile') }}" aria-label="Abrir perfil"><x-nav-icon name="profile"/></a>
            </div>
        </aside>

        <div class="app-main">
            <header class="app-topbar">
                <button class="menu-toggle" type="button" id="sidebar-open" aria-label="Abrir menú" aria-expanded="false"><x-nav-icon name="menu"/></button>
                <div class="topbar-title"><strong>SISTEMA DON BRYAN</strong><span class="topbar-separator">/</span><span>{{ $currentBranchName }}</span></div>
                <div class="topbar-actions">
                    <time class="topbar-date" datetime="{{ now()->toDateString() }}">{{ now()->format('d/m/Y') }}</time>
                    <a class="topbar-profile" href="{{ route('profile') }}" aria-label="Perfil de {{ $appUser->name }}">@if($appUser->has_profile_photo)<img class="topbar-avatar object-cover" src="{{ route('staff.photo', $appUser) }}" alt="Foto de {{ $appUser->name }}">@else<span class="topbar-avatar">{{ mb_substr($appUser->name, 0, 1) }}</span>@endif<span>{{ $appUser->name }}</span></a>
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="topbar-logout" type="submit">Salir</button></form>
                </div>
            </header>

            <main class="app-content">
                @if(session('status'))
                    <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">
                        <p class="font-semibold">Revisa estos datos:</p>
                        <ul class="mt-2 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                {{ $slot ?? '' }}
                @yield('content')
            </main>
        </div>

        @can('operaciones.reiniciar_datos')
            <dialog class="client-new-dialog operational-reset-dialog" data-operational-reset-dialog aria-labelledby="operational-reset-title" data-open-on-load="{{ old('reset_form_context') === 'operational-data-reset' && $errors->any() ? 'true' : 'false' }}">
                <form method="post" action="{{ route('dashboard.operational-data.reset') }}" class="client-dialog-form" data-operational-reset-form data-open-on-load="{{ old('reset_form_context') === 'operational-data-reset' && $errors->any() ? 'true' : 'false' }}">
                    @csrf
                    <input type="hidden" name="reset_form_context" value="operational-data-reset">
                    <div class="client-dialog-header">
                        <div>
                            <p class="eyebrow text-red-700">Acción irreversible · solo administrador</p>
                            <h2 id="operational-reset-title" class="mt-1 text-xl font-bold text-brand-navy">Reinicio de datos operativos</h2>
                        </div>
                        <button class="rounded-lg px-2 text-2xl text-stone-500 hover:bg-stone-100" type="button" aria-label="Cerrar" data-close-operational-reset-modal>&times;</button>
                    </div>
                    <div class="client-dialog-intro grid gap-2">
                        <p>Elimina las compras y su historial, barras, recibos, pagos y abonos, jornadas, cierres, movimientos, traslados, solicitudes de fondos y auditoría anterior. También borra las fotos de conteo de caja. Los perfiles de clientes —incluidos sus datos de registro— se conservan, pero su historial de compras quedará vacío.</p>
                        <p>Se conservarán usuarios, sucursales, cajas, asignaciones, cargos y configuración. Guarda fuera del sistema los reportes que necesites; el reinicio no crea un respaldo. Se conservará una nueva entrada de auditoría indicando quién hizo el reinicio.</p>
                    </div>
                    <div class="client-dialog-fields grid gap-4">
                        @if($errors->has('operational_reset'))
                            <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">{{ $errors->first('operational_reset') }}</p>
                        @endif
                        <label class="field-label">Contraseña de administrador
                            <input class="field-input" type="password" name="password" autocomplete="current-password" required>
                            @if(old('reset_form_context') === 'operational-data-reset')
                                @error('password')<span class="mt-1 block text-sm font-normal text-red-700">{{ $message }}</span>@enderror
                            @endif
                        </label>
                        <label class="field-label">Para confirmar, escribe: <span class="font-mono text-red-800">BORRAR DATOS OPERATIVOS</span>
                            <input class="field-input uppercase" type="text" name="confirmation" value="{{ old('confirmation') }}" autocomplete="off" required>
                            @if(old('reset_form_context') === 'operational-data-reset')
                                @error('confirmation')<span class="mt-1 block text-sm font-normal text-red-700">{{ $message }}</span>@enderror
                            @endif
                        </label>
                        <label class="flex items-start gap-3 text-sm font-normal text-slate-700">
                            <input class="mt-1" type="checkbox" name="archive_confirmed" value="1" @checked(old('archive_confirmed')) required>
                            <span>Confirmo que ya guardé fuera del sistema los reportes que necesito conservar.</span>
                        </label>
                        @if(old('reset_form_context') === 'operational-data-reset')
                            @error('archive_confirmed')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
                        @endif
                    </div>
                    <div class="client-dialog-footer flex flex-wrap justify-end gap-3">
                        <button class="button-secondary" type="button" data-close-operational-reset-modal>Cancelar</button>
                        <button class="rounded-lg border border-red-700 bg-red-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2" type="submit">Borrar datos operativos y reiniciar</button>
                    </div>
                </form>
            </dialog>
        @endcan
    @else
        {{ $slot ?? '' }}
        @yield('content')
    @endauth

    @livewireScripts
    @auth
        <script>
            (() => {
                const sidebar = document.getElementById('app-sidebar');
                const backdrop = document.getElementById('sidebar-backdrop');
                const openButton = document.getElementById('sidebar-open');
                const closeButton = document.getElementById('sidebar-close');
                const setOpen = (open) => {
                    sidebar?.classList.toggle('is-open', open);
                    backdrop?.classList.toggle('is-visible', open);
                    document.body.classList.toggle('sidebar-open', open);
                    openButton?.setAttribute('aria-expanded', String(open));
                };
                openButton?.addEventListener('click', () => setOpen(true));
                closeButton?.addEventListener('click', () => setOpen(false));
                backdrop?.addEventListener('click', () => setOpen(false));
                document.addEventListener('keydown', (event) => { if (event.key === 'Escape') setOpen(false); });
            })();
        </script>
    @endauth
</body>
</html>
