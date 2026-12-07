@extends('layouts.app')
@section('content')
<div class="mb-6"><a class="text-sm text-orange-700 hover:underline" href="{{ route('branches.index') }}">← Volver a sucursales</a><h1 class="page-title mt-3">{{ $branch->exists ? 'Editar sucursal' : 'Nueva sucursal' }}</h1></div>
<form class="form-card max-w-2xl" method="post" action="{{ $branch->exists ? route('branches.update', $branch) : route('branches.store') }}">@csrf @if($branch->exists)@method('PUT')@endif
    <label class="field-label">Código único<input class="field-input" name="code" value="{{ old('code', $branch->code) }}" placeholder="SUC-07" required maxlength="20" pattern="[A-Za-z0-9-]+"><span class="field-help">Letras, números y guiones. No se puede repetir.</span></label>
    <label class="field-label">Nombre<input class="field-input" name="name" value="{{ old('name', $branch->name) }}" required maxlength="150"></label>
    <label class="field-label">Dirección <span class="font-normal text-stone-400">(opcional)</span><input class="field-input" name="address" value="{{ old('address', $branch->address) }}" maxlength="255"></label>
    <div class="rounded-xl bg-stone-50 p-4"><h2 class="font-semibold">Semáforo de efectivo · Bs</h2><p class="field-help">Umbrales iniciales de demostración: crítico bajo Bs 100 y bajo Bs 500.</p>
        <label class="field-label mt-3">Umbral crítico<input class="field-input" type="text" inputmode="numeric" data-format-number="0" name="cash_critical_threshold" value="{{ old('cash_critical_threshold', $branch->cash_critical_threshold !== null ? \App\Services\MoneyAmount::localized($branch->cash_critical_threshold) : '100') }}" required></label>
        <label class="field-label mt-3">Umbral bajo<input class="field-input" type="text" inputmode="numeric" data-format-number="0" name="cash_warning_threshold" value="{{ old('cash_warning_threshold', $branch->cash_warning_threshold !== null ? \App\Services\MoneyAmount::localized($branch->cash_warning_threshold) : '500') }}" required></label>
    </div>
    <div class="flex gap-3"><button class="button-primary" type="submit">Guardar sucursal</button><a class="button-secondary" href="{{ route('branches.index') }}">Cancelar</a></div>
</form>
@endsection
