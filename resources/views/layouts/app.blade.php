<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Panel' }} · Sistema de Sucursales</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-stone-100 text-stone-900 antialiased">
    <header class="border-b border-stone-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <a class="flex items-center gap-3 font-semibold tracking-tight" href="{{ route('dashboard') }}">
                <span class="grid size-10 place-items-center rounded-xl bg-amber-500 text-lg text-stone-950">D</span>
                <span>Sistema de Sucursales <small class="block text-xs font-normal text-stone-500">Caja y reporte diario</small></span>
            </a>
            @auth
                <nav class="flex flex-wrap items-center gap-2 text-sm">
                    <a class="nav-link" href="{{ route('dashboard') }}">Panel</a>
                    @canany(['sucursales.ver_todas', 'sucursales.ver_asignada', 'sucursales.administrar'])<a class="nav-link" href="{{ route('branches.index') }}">Sucursales</a>@endcanany
                    @canany(['cajas.ver_todas', 'cajas.ver_asignada', 'cajas.administrar'])<a class="nav-link" href="{{ route('cash-drawers.index') }}">Cajas</a>@endcanany
                    @canany(['cajas.ver_asignada', 'cajas.ver_todas'])<a class="nav-link" href="{{ route('cash-sessions.index') }}">Reporte diario</a>@endcanany
                    @can('cajas.ver_todas')<a class="nav-link" href="{{ route('cash-overview.index') }}">Saldos gerenciales</a>@endcan
                    @can('cajas.ver_todas')<a class="nav-link" href="{{ route('cash-receipts.pending') }}">Control de pendientes</a>@endcan
                    @can('cajas.administrar')<a class="nav-link" href="{{ route('cash-management-funding-requests.index') }}">Solicitudes a Gerencia</a>@endcan
                    @can('traslados.administrar')<a class="nav-link" href="{{ route('cash-transfers.index') }}">Traslados</a>@endcan
                    @can('usuarios.administrar')<a class="nav-link" href="{{ route('staff.index') }}">Usuarios</a>@endcan
                    @can('operaciones.administrar')<a class="nav-link" href="{{ route('operation-types.index') }}">Tipos y códigos</a>@endcan
                    @can('roles.administrar')<a class="nav-link" href="{{ route('roles.index') }}">Cargos</a>@endcan
                    @can('auditoria.ver')<a class="nav-link" href="{{ route('audit.index') }}">Auditoría</a>@endcan
                    <span class="mx-1 hidden h-6 border-l border-stone-200 sm:block"></span>
                    <span class="hidden text-stone-600 sm:inline">{{ auth()->user()->name }}</span>
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="nav-link" type="submit">Salir</button></form>
                </nav>
            @endauth
        </div>
    </header>
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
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
    @livewireScripts
</body>
</html>
