@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div><p class="eyebrow">Caja y trabajadores</p><h1 class="page-title">Reporte diario</h1><p class="mt-2 text-sm text-stone-600">Jornadas y movimientos por caja. Cada moneda conserva su propio saldo.</p></div>
    <span class="status-pill status-active">{{ now()->format('d/m/Y') }} · America/La_Paz</span>
</div>

@if($availableDrawers->isNotEmpty())
    <section class="mb-8 rounded-2xl border border-amber-200 bg-amber-50 p-5">
        <div class="mb-4"><h2 class="font-semibold">Abrir jornada de hoy</h2><p class="mt-1 text-sm text-stone-600">El saldo inicial se recupera del cierre anterior. La primera jornada usa saldos ficticios de demostración.</p></div>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($availableDrawers as $drawer)
                <form class="rounded-xl border border-amber-100 bg-white p-4" method="post" action="{{ route('cash-sessions.open') }}">
                    @csrf
                    <input type="hidden" name="cash_drawer_id" value="{{ $drawer->id }}">
                    <input type="hidden" name="opening_idempotency_key" value="{{ $openingKeys[$drawer->id] }}">
                    <p class="font-medium">{{ $drawer->branch->code }} · {{ $drawer->branch->name }}</p>
                    <p class="mt-1 text-sm text-stone-500">{{ $drawer->name }} · {{ $drawer->currencies->pluck('code')->join(', ') }}</p>
                    <button class="button-primary mt-4" type="submit">Abrir jornada</button>
                </form>
            @endforeach
        </div>
    </section>
@endif

<section class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
    <div class="border-b border-stone-100 px-5 py-4"><h2 class="font-semibold">Jornadas</h2><p class="text-sm text-stone-500">Las jornadas cerradas permanecen disponibles para consulta e impresión.</p></div>
    <div class="overflow-x-auto"><table class="min-w-full text-left text-sm">
        <thead class="bg-stone-50 text-xs uppercase tracking-wide text-stone-500"><tr><th class="px-5 py-3">Fecha</th><th class="px-5 py-3">Sucursal y caja</th><th class="px-5 py-3">Trabajador</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3"></th></tr></thead>
        <tbody class="divide-y divide-stone-100">
            @forelse($sessions as $session)
                <tr><td class="whitespace-nowrap px-5 py-4">{{ $session->work_date->format('d/m/Y') }}</td><td class="px-5 py-4">{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }}</td><td class="px-5 py-4">{{ $session->user->name }}</td><td class="px-5 py-4"><span class="status-pill {{ $session->status === 'open' ? 'status-active' : 'status-inactive' }}">{{ $session->status === 'open' ? 'Abierta' : 'Cerrada' }}</span></td><td class="px-5 py-4 text-right"><a class="text-amber-800 hover:underline" href="{{ route('cash-sessions.show', $session) }}">Ver reporte</a></td></tr>
            @empty
                <tr><td class="px-5 py-8 text-center text-stone-500" colspan="5">Todavía no hay jornadas registradas para tu acceso.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <div class="border-t border-stone-100 px-5 py-3">{{ $sessions->links() }}</div>
</section>
@endsection
