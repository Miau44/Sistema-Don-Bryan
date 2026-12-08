@extends('layouts.app')
@section('content')
@php($profileUser = auth()->user())
<div class="mb-7">
    <p class="eyebrow">Cuenta de acceso</p>
    <h1 class="page-title">Mi perfil</h1>
    <p class="mt-2 text-sm text-slate-600">Información de tu usuario y las sucursales habilitadas.</p>
</div>

<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(260px,0.7fr)]">
    <section class="form-card">
        <div class="flex items-center gap-4 border-b border-slate-100 pb-5">
            @if($profileUser->has_profile_photo)<img class="login-brand-mark !h-14 !w-14 !rounded-full object-cover" src="{{ route('staff.photo', $profileUser) }}" alt="Foto de {{ $profileUser->name }}">@else<span class="login-brand-mark !h-14 !w-14 !rounded-full text-lg">{{ mb_substr($profileUser->name, 0, 1) }}</span>@endif
            <div><h2 class="text-lg font-bold text-brand-navy">{{ $profileUser->name }}</h2><p class="mt-1 text-sm text-slate-500">{{ $profileUser->roleDefinition?->name ?? $profileUser->role }}</p></div>
        </div>
        <dl class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
            <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Nombre</dt><dd class="mt-1.5 font-medium text-brand-dark">{{ $profileUser->name }}</dd></div>
            @if($profileUser->fullLegalName())<div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Nombres y apellidos</dt><dd class="mt-1.5 font-medium text-brand-dark">{{ $profileUser->fullLegalName() }}</dd></div>@endif
            <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Correo electrónico</dt><dd class="mt-1.5 break-all font-medium text-brand-dark">{{ $profileUser->email }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Cargo</dt><dd class="mt-1.5 font-medium text-brand-dark">{{ $profileUser->roleDefinition?->name ?? $profileUser->role }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Estado de cuenta</dt><dd class="mt-1.5"><span class="status-pill status-active">Activa</span></dd></div>
        </dl>
    </section>

    <section class="form-card h-fit">
        <div><p class="eyebrow">Acceso</p><h2 class="mt-1 text-lg font-bold text-brand-navy">Sucursales habilitadas</h2></div>
        @if($profileUser->hasPermission('sucursales.ver_todas'))
            <p class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-700">Puede consultar todas las sucursales activas.</p>
        @elseif($branches->isNotEmpty())
            <ul class="space-y-2">@foreach($branches as $branch)<li class="flex items-center justify-between rounded-lg bg-slate-50 px-4 py-3 text-sm"><span class="font-medium text-brand-dark">{{ $branch->name }}</span><span class="text-xs font-semibold text-slate-500">{{ $branch->code }}</span></li>@endforeach</ul>
        @else
            <p class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-600">No tienes sucursales asignadas actualmente.</p>
        @endif
        <p class="text-xs leading-5 text-slate-500">Para cambiar tus datos de acceso o asignaciones, comunícate con administración.</p>
    </section>
</div>
@endsection
