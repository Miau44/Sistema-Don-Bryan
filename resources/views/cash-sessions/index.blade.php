@extends('layouts.app')
@section('content')
<div class="mx-auto w-full max-w-2xl">
    <header class="mb-5">
        <p class="eyebrow">Caja y trabajadores</p>
        <h1 class="page-title">Reporte diario</h1>
        <p class="mt-2 text-sm text-stone-600">Las jornadas y movimientos operan en BOB.</p>
    </header>

    @if($hasOpenSession)
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950" role="status">
            @if($openSessionStartedAt?->isYesterday())
                La jornada iniciada ayer a las {{ $openSessionStartedAt->format('H:i') }} sigue abierta y no se registró su cierre. Ciérrala antes de iniciar otra jornada.
            @elseif($openSessionStartedAt && $openSessionStartedAt->toDateString() < today('America/La_Paz')->toDateString())
                La jornada iniciada el {{ $openSessionStartedAt->format('d/m/Y H:i') }} sigue abierta y no se registró su cierre. Ciérrala antes de iniciar otra jornada.
            @else
                Tienes una jornada abierta, iniciada hoy a las {{ $openSessionStartedAt?->format('H:i') }}. Ciérrala antes de iniciar otra jornada.
            @endif
            @if($openSession)
                <a class="ml-2 font-semibold text-orange-800 underline underline-offset-2" href="{{ route('cash-sessions.show', $openSession) }}">Continuar en el reporte</a>
            @endif
        </div>
    @endif

    @if($availableDrawers->isNotEmpty())
        <div class="space-y-5">
            @foreach($availableDrawers as $drawer)
                @php($openingContext = $openingContexts[$drawer->id])
                <form class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" method="post" action="{{ route('cash-sessions.open') }}">
                    @csrf
                    <input type="hidden" name="cash_drawer_id" value="{{ $drawer->id }}">
                    <input type="hidden" name="opening_idempotency_key" value="{{ $openingKeys[$drawer->id] }}">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-amber-100 bg-amber-50 px-5 py-4 sm:px-6">
                        <div>
                            <h2 class="text-base font-semibold text-slate-800">Abrir jornada de hoy</h2>
                            <p class="mt-0.5 text-sm text-stone-600">Registra el dinero que recibiste físicamente.</p>
                        </div>
                        <span class="rounded-lg border border-amber-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700">{{ $drawer->branch->code }} · {{ $drawer->name }}</span>
                    </header>

                    @if($openingContext['previous_session'])
                        @if($openingContext['previous_count'])
                            @php($previousCount = $openingContext['previous_count'])
                            @php($effectiveCount = $openingContext['rectification']?->corrected_counted_amount ?? $previousCount->counted_amount)
                            <section class="border-b border-slate-100 bg-slate-50 px-5 py-4 sm:px-6" aria-label="Cierre anterior">
                                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                    <p class="text-sm font-semibold text-slate-800">Cierre anterior · Jornada {{ $openingContext['previous_session']->id }} ({{ $openingContext['previous_session']->work_date->format('d/m/Y') }})</p>
                                    <p class="text-xs text-slate-500">{{ $drawer->branch->name }} · BOB</p>
                                </div>
                                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div>
                                        <p class="text-xs text-slate-500">Teórico</p>
                                        <p class="mt-1 font-semibold tabular-nums text-slate-800">Bs {{ \App\Services\MoneyAmount::localized($previousCount->theoretical_amount) }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs text-slate-500">Contado</p>
                                        <p class="mt-1 font-semibold tabular-nums text-slate-800">Bs {{ \App\Services\MoneyAmount::localized($effectiveCount) }}</p>
                                    </div>
                                    <div class="sm:text-right">
                                        <p class="text-xs text-slate-500">Diferencia</p>
                                        <p class="mt-1 font-semibold tabular-nums {{ \App\Services\MoneyAmount::signedCents($openingContext['rectification']?->corrected_difference_amount ?? $previousCount->difference_amount) !== 0 ? 'text-red-700' : 'text-emerald-600' }}">Bs {{ \App\Services\MoneyAmount::localized($openingContext['rectification']?->corrected_difference_amount ?? $previousCount->difference_amount) }}</p>
                                    </div>
                                </div>
                                @if($openingContext['rectification'])
                                    <p class="mt-3 text-xs text-blue-800">Conteo rectificado por administración; el registro original permanece en el historial.</p>
                                @endif
                            </section>
                        @else
                            <section class="border-b border-red-200 bg-red-50 px-5 py-4 text-sm text-red-900 sm:px-6" role="alert">
                                <p class="font-semibold">El cierre anterior de esta caja ({{ $openingContext['previous_session']->work_date->format('d/m/Y') }}) no tiene un conteo BOB válido.</p>
                                @if($openingContext['same_day_reopen'])
                                    <p class="mt-1">Registra el efectivo que recibes e indica en observaciones qué ocurrió con el saldo anterior.</p>
                                @else
                                    <p class="mt-1">Registra el importe recibido físicamente y explica la diferencia en observaciones.</p>
                                @endif
                            </section>
                        @endif
                    @endif

                    <div class="space-y-5 px-5 py-5 sm:px-6 sm:py-6">
                        @if(! $openingContext['previous_session'] && $openingContext['different_drawer_previous'])
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950" role="status">
                                El cierre anterior fue de {{ $openingContext['different_drawer_previous']->cash_drawer_name_snapshot }}. Esta caja es distinta; no se traslada saldo automáticamente.
                            </div>
                        @elseif(! $openingContext['previous_session'])
                            <p class="text-sm text-slate-500">No hay un cierre anterior para esta caja. El saldo de otra caja no se traslada automáticamente.</p>
                        @endif

                        <div>
                            <label class="field-label" for="opening-amount-{{ $drawer->id }}">Saldo inicial declarado (Bs)</label>
                            <div class="relative mt-2">
                                <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-sm font-semibold text-slate-400">Bs</span>
                                <input id="opening-amount-{{ $drawer->id }}" class="field-input !mt-0 !min-h-12 !pl-11 !text-lg !font-semibold tabular-nums" type="text" inputmode="numeric" data-format-number="0" data-cash-opening-amount data-inherited-cents="{{ $openingContext['inherited_amount_cents'] ?? '' }}" data-observation-required-without-count="{{ $openingContext['observations_required'] ? 'true' : 'false' }}" name="opening_amount" value="{{ old('opening_amount', isset($openingContext['suggested_amount']) ? \App\Services\MoneyAmount::localized($openingContext['suggested_amount']) : '') }}" required>
                            </div>
                        </div>

                        <div>
                            <label class="field-label flex items-center justify-between gap-3" for="opening-observations-{{ $drawer->id }}">
                                <span>Observación sobre la entrega o diferencia</span>
                                <span class="text-xs font-medium text-slate-400" data-opening-observation-optional {{ $openingContext['observations_required'] ? 'hidden' : '' }}>Opcional</span>
                                <span class="text-xs font-semibold text-orange-700" data-opening-observation-required {{ $openingContext['observations_required'] ? '' : 'hidden' }}>Obligatoria</span>
                            </label>
                            <input id="opening-observations-{{ $drawer->id }}" class="field-input" name="opening_observations" maxlength="500" value="{{ old('opening_observations') }}" placeholder="Si cambias el saldo sugerido, explica el motivo..." {{ $openingContext['observations_required'] ? 'required' : '' }}>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                            <button class="button-primary min-h-11 px-6" type="submit">Confirmar saldo y abrir</button>
                            <p class="text-xs text-slate-400">El saldo de otra caja nunca se traslada automáticamente.</p>
                        </div>
                    </div>
                </form>
            @endforeach
        </div>
    @endif

    @if($canViewAllSessions)
        <details class="mt-5 overflow-hidden rounded-xl border border-slate-200 bg-white">
            <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-slate-700">Consultar otras jornadas</summary>
            <div class="divide-y divide-slate-100 border-t border-slate-100">
                @forelse($sessions as $session)
                    <a class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-slate-50" href="{{ route('cash-sessions.show', $session) }}">
                        <span>
                            <span class="block font-semibold text-slate-800">{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }} · {{ $session->opened_at->copy()->timezone('America/La_Paz')->format('d/m/Y H:i') }}</span>
                            <span class="mt-0.5 block text-xs text-slate-500">{{ $session->user->name }}</span>
                        </span>
                        <span class="flex items-center gap-3">
                            <span class="status-pill {{ $session->status === 'open' ? 'status-active' : 'status-inactive' }}">{{ $session->status === 'open' ? 'Abierta' : 'Cerrada' }}</span>
                            <span class="font-medium text-orange-700">Ver reporte</span>
                        </span>
                    </a>
                @empty
                    <p class="px-4 py-4 text-sm text-slate-500">Todavía no hay jornadas registradas.</p>
                @endforelse
                @if($sessions->hasPages())
                    <div class="px-4 py-3">{{ $sessions->links() }}</div>
                @endif
            </div>
        </details>
    @endif
</div>
@endsection
