@extends('layouts.app')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div><p class="eyebrow">Caja y trabajadores</p><h1 class="page-title">Reporte diario</h1><p class="mt-2 text-sm text-stone-600">Las jornadas y movimientos operan en BOB.</p></div>
    <span class="status-pill status-active">Hoy · {{ now()->format('d/m/Y') }} · America/La_Paz</span>
</div>
@if($hasOpenSession)
    <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950" role="status">
        @if($openSessionStartedAt?->isYesterday())
            La jornada iniciada ayer a las {{ $openSessionStartedAt->format('H:i') }} sigue abierta y no se registró su cierre. Ciérrala antes de iniciar otra jornada.
        @elseif($openSessionStartedAt && $openSessionStartedAt->toDateString() < today('America/La_Paz')->toDateString())
            La jornada iniciada el {{ $openSessionStartedAt->format('d/m/Y H:i') }} sigue abierta y no se registró su cierre. Ciérrala antes de iniciar otra jornada.
        @else
            Tienes una jornada abierta, iniciada hoy a las {{ $openSessionStartedAt?->format('H:i') }}. Ciérrala antes de iniciar otra jornada.
        @endif
    </div>
@endif
@if($availableDrawers->isNotEmpty())
    <section class="mb-8 rounded-2xl border border-amber-200 bg-amber-50 p-5">
        <div class="mb-4"><h2 class="font-semibold">Abrir jornada de hoy</h2><p class="mt-1 text-sm text-stone-600">Registra el dinero que recibiste físicamente en esta caja. El saldo de otra caja nunca se traslada automáticamente.</p></div>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($availableDrawers as $drawer)
                <form class="rounded-xl border border-amber-100 bg-white p-4" method="post" action="{{ route('cash-sessions.open') }}">
                    @csrf
                    <input type="hidden" name="cash_drawer_id" value="{{ $drawer->id }}">
                    <input type="hidden" name="opening_idempotency_key" value="{{ $openingKeys[$drawer->id] }}">
                    @php($openingContext = $openingContexts[$drawer->id])
                    <p class="font-medium">{{ $drawer->branch->code }} · {{ $drawer->branch->name }}</p>
                    <p class="mt-1 text-sm text-stone-500">{{ $drawer->name }} · BOB</p>
                    @if($openingContext['previous_session'])
                        @if($openingContext['previous_count'])
                            @php($previousCount = $openingContext['previous_count'])
                            @php($effectiveCount = $openingContext['rectification']?->corrected_counted_amount ?? $previousCount->counted_amount)
                            <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                                <p class="font-semibold">Cierre anterior de esta misma caja · jornada {{ $openingContext['previous_session']->id }} ({{ $openingContext['previous_session']->work_date->format('d/m/Y') }})</p>
                                <p class="mt-1">Debería haber: <strong>Bs {{ \App\Services\MoneyAmount::localized($previousCount->theoretical_amount) }}</strong> · Contado originalmente: <strong>Bs {{ \App\Services\MoneyAmount::localized($previousCount->counted_amount) }}</strong></p>
                                @if($openingContext['rectification'])
                                    <p class="mt-1 text-blue-800">Conteo rectificado por administración: <strong>Bs {{ \App\Services\MoneyAmount::localized($effectiveCount) }}</strong>. El registro original permanece en el historial.</p>
                                @endif
                                <p class="mt-1 {{ \App\Services\MoneyAmount::signedCents($openingContext['rectification']?->corrected_difference_amount ?? $previousCount->difference_amount) !== 0 ? 'font-semibold text-red-800' : 'text-green-800' }}">Diferencia al cierre: Bs {{ \App\Services\MoneyAmount::localized($openingContext['rectification']?->corrected_difference_amount ?? $previousCount->difference_amount) }}</p>
                                @if($openingContext['same_day_reopen'])
                                    <p class="mt-1 text-xs text-slate-600">El saldo inicial sugerido es el monto contado al cerrar el reporte anterior. Si lo cambias, explica el motivo en observaciones.</p>
                                @else
                                    <p class="mt-1 text-xs text-slate-600">El importe sugerido es solo una referencia del conteo anterior. Confirma el dinero que recibes físicamente.</p>
                                @endif
                            </div>
                        @else
                            <div class="mt-3 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900" role="alert">
                                <strong>La jornada anterior de esta caja ({{ $openingContext['previous_session']->work_date->format('d/m/Y') }}) no tiene un conteo BOB válido.</strong>
                                @if($openingContext['same_day_reopen'])
                                    Registra el efectivo que recibes e indica en observaciones qué ocurrió con el saldo anterior.
                                @else
                                    No se propone Bs 0 ni otro saldo como si estuviera confirmado. Registra el importe recibido físicamente y explica la diferencia en observaciones.
                                @endif
                            </div>
                        @endif
                    @elseif($openingContext['different_drawer_previous'])
                        <div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950" role="alert">
                            <strong>La jornada cerrada anterior en esta sucursal fue {{ $openingContext['different_drawer_previous']->cash_drawer_name_snapshot }} ({{ $openingContext['different_drawer_previous']->work_date->format('d/m/Y') }}).</strong>
                            Esta apertura es para {{ $drawer->name }}. Son cajas distintas y no se transfiere saldo automáticamente. Declara únicamente el dinero recibido físicamente.
                        </div>
                    @else
                        <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">No existe un cierre anterior para esta caja. Registra el dinero recibido físicamente; no se hereda saldo de otra caja.</div>
                    @endif
                    <label class="field-label mt-3">Saldo inicial declarado (Bs)
                        <input class="field-input" type="text" inputmode="numeric" data-format-number="0" data-cash-opening-amount data-inherited-cents="{{ $openingContext['inherited_amount_cents'] ?? '' }}" data-observation-required-without-count="{{ $openingContext['observations_required'] ? 'true' : 'false' }}" name="opening_amount" value="{{ old('opening_amount', isset($openingContext['suggested_amount']) ? \App\Services\MoneyAmount::localized($openingContext['suggested_amount']) : '') }}" required>
                    </label>
                    <label class="field-label mt-3">Observación sobre la entrega o diferencia <span data-opening-observation-required {{ $openingContext['observations_required'] ? '' : 'hidden' }}>(obligatoria)</span>
                        <input class="field-input" name="opening_observations" maxlength="500" value="{{ old('opening_observations') }}" {{ $openingContext['observations_required'] ? 'required' : '' }}>
                    </label>
                    @if($openingContext['previous_session'] && $openingContext['previous_count'])
                        <p class="mt-1 text-xs text-stone-500">Si declaras un saldo distinto del cierre anterior, debes explicar el motivo.</p>
                    @endif
                    <button class="button-primary mt-4" type="submit">Confirmar saldo y abrir</button>
                </form>
            @endforeach
        </div>
    </section>
@endif
<section class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
    <div class="border-b border-stone-100 px-5 py-4"><h2 class="font-semibold">Jornadas</h2><p class="text-sm text-stone-500">{{ $canViewAllSessions ? 'Las jornadas cerradas permanecen disponibles para consulta y auditoría.' : 'Solo se muestran tus jornadas abiertas. Al cerrarlas, el reporte queda disponible para Gerencia.' }}</p></div>
    <div class="overflow-x-auto"><table class="min-w-full text-left text-sm">
        <thead class="bg-stone-50 text-xs uppercase tracking-wide text-stone-500"><tr><th class="px-5 py-3">Fecha</th><th class="px-5 py-3">Sucursal y caja</th><th class="px-5 py-3">Trabajador</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3"></th></tr></thead>
        <tbody class="divide-y divide-stone-100">
            @forelse($sessions as $session)
                <tr><td class="whitespace-nowrap px-5 py-4">{{ $session->opened_at->copy()->timezone('America/La_Paz')->format('d/m/Y') }}</td><td class="px-5 py-4">{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }}</td><td class="px-5 py-4">{{ $session->user->name }}</td><td class="px-5 py-4"><span class="status-pill {{ $session->status === 'open' ? 'status-active' : 'status-inactive' }}">{{ $session->status === 'open' ? 'Abierta' : 'Cerrada' }}</span></td><td class="px-5 py-4 text-right"><div class="flex flex-wrap justify-end gap-3"><a class="text-orange-700 hover:underline" href="{{ route('cash-sessions.show', $session) }}">Ver reporte</a>@if($session->status === 'open' && auth()->user()->isAdmin() && auth()->user()->hasPermission('cajas.ver_todas'))<a class="text-orange-700 hover:underline" href="{{ route('cash-sessions.show', $session) }}#cash-close-form">Cerrar jornada</a>@endif</div></td></tr>
            @empty
                <tr><td class="px-5 py-8 text-center text-stone-500" colspan="5">Todavía no hay jornadas registradas para tu acceso.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <div class="border-t border-stone-100 px-5 py-3">{{ $sessions->links() }}</div>
</section>
@endsection
