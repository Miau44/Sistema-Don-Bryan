@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div><p class="eyebrow">Caja y trabajadores</p><h1 class="page-title">Reporte diario</h1><p class="mt-2 text-sm text-stone-600">Las jornadas y movimientos operan en BOB.</p></div>
    <span class="status-pill status-active">{{ now()->format('d/m/Y') }} · America/La_Paz</span>
</div>
@if($hasOpenSession)
    <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950" role="status">
        Tienes una jornada abierta. Revísala y ciérrala antes de iniciar otra en tu sucursal asignada.
    </div>
@endif
@if($availableDrawers->isNotEmpty())
    <section class="mb-8 rounded-2xl border border-amber-200 bg-amber-50 p-5">
        <div class="mb-4"><h2 class="font-semibold">Abrir jornada de hoy</h2><p class="mt-1 text-sm text-stone-600">Declara el efectivo físico en Bs. El conteo del cierre anterior se propone para confirmación.</p></div>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($availableDrawers as $drawer)
                <form class="rounded-xl border border-amber-100 bg-white p-4" method="post" action="{{ route('cash-sessions.open') }}">
                    @csrf
                    <input type="hidden" name="cash_drawer_id" value="{{ $drawer->id }}">
                    <input type="hidden" name="opening_idempotency_key" value="{{ $openingKeys[$drawer->id] }}">
                    <p class="font-medium">{{ $drawer->branch->code }} · {{ $drawer->branch->name }}</p>
                    <p class="mt-1 text-sm text-stone-500">{{ $drawer->name }} · BOB</p>
                    <label class="field-label mt-3">Saldo inicial declarado (Bs)
                        <input class="field-input" type="text" inputmode="decimal" data-format-number="2" name="opening_amount" value="{{ old('opening_amount', $openingSuggestions[$drawer->id]) }}" required>
                    </label>
                    @if($openingSuggestions[$drawer->id] !== '0.00')<p class="mt-2 text-xs text-stone-500">Monto contado del cierre anterior.</p>@endif
                    <label class="field-label mt-3">Justificación de la diferencia (si corresponde)
                        <input class="field-input" name="opening_observations" maxlength="500" value="{{ old('opening_observations') }}">
                    </label>
                    <button class="button-primary mt-4" type="submit">Confirmar saldo y abrir</button>
                </form>
            @endforeach
        </div>
    </section>
@endif
<section class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
    <div class="border-b border-stone-100 px-5 py-4"><h2 class="font-semibold">Jornadas</h2><p class="text-sm text-stone-500">Las jornadas cerradas permanecen disponibles para consulta y auditoría.</p></div>
    <div class="overflow-x-auto"><table class="min-w-full text-left text-sm">
        <thead class="bg-stone-50 text-xs uppercase tracking-wide text-stone-500"><tr><th class="px-5 py-3">Fecha</th><th class="px-5 py-3">Sucursal y caja</th><th class="px-5 py-3">Trabajador</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3"></th></tr></thead>
        <tbody class="divide-y divide-stone-100">
            @forelse($sessions as $session)
                <tr><td class="whitespace-nowrap px-5 py-4">{{ $session->work_date->format('d/m/Y') }}</td><td class="px-5 py-4">{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }}</td><td class="px-5 py-4">{{ $session->user->name }}</td><td class="px-5 py-4"><span class="status-pill {{ $session->status === 'open' ? 'status-active' : 'status-inactive' }}">{{ $session->status === 'open' ? 'Abierta' : 'Cerrada' }}</span></td><td class="px-5 py-4 text-right"><a class="text-orange-700 hover:underline" href="{{ route('cash-sessions.show', $session) }}">Ver reporte</a></td></tr>
            @empty
                <tr><td class="px-5 py-8 text-center text-stone-500" colspan="5">Todavía no hay jornadas registradas para tu acceso.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <div class="border-t border-stone-100 px-5 py-3">{{ $sessions->links() }}</div>
</section>
@endsection
