@extends('layouts.app')
@section('content')
<div class="mb-6"><p class="eyebrow">Administración financiera</p><h1 class="page-title">Traslados entre sucursales</h1><p class="mt-2 text-sm text-stone-600">Los movimientos manuales ya afectan la caja de cada sucursal. Las declaraciones antiguas conservan su conciliación y aprobación.</p></div>
@if(count($manualTransferWarnings))
<section class="mb-6 overflow-hidden rounded-2xl border border-amber-300 bg-amber-50">
    <div class="p-4"><h2 class="font-semibold text-amber-950">Traslados manuales sin contraparte coincidente</h2><p class="mt-1 text-sm text-amber-900">Aviso informativo. Estos movimientos ya fueron registrados en sus propias cajas; aquí no se aprueban ni se crean movimientos.</p></div>
    <div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-amber-100 text-xs uppercase tracking-wide text-amber-950"><tr><th class="px-4 py-3">Código</th><th class="px-4 py-3">Fecha y hora</th><th class="px-4 py-3">Origen</th><th class="px-4 py-3">Destino</th><th class="px-4 py-3">Importe</th></tr></thead><tbody class="divide-y divide-amber-200">
@foreach($manualTransferWarnings as $warning)
    <tr><td class="px-4 py-3"><a class="underline" href="{{ route('cash-sessions.movements.show', [$warning['movement']->cashSession, $warning['movement']]) }}">MOV-{{ str_pad((string)$warning['movement']->id, 8, '0', STR_PAD_LEFT) }}</a></td><td class="px-4 py-3">{{ $warning['movement']->occurred_at->format('d/m/Y H:i') }}</td><td class="px-4 py-3">{{ $warning['origin'] }}</td><td class="px-4 py-3">{{ $warning['destination'] }}</td><td class="px-4 py-3">Bs {{ \App\Services\MoneyAmount::localized($warning['movement']->amount) }}</td></tr>
@endforeach
</tbody></table></div>
</section>
@endif
<section class="overflow-hidden rounded-2xl border border-stone-200 bg-white"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-stone-50 text-xs uppercase tracking-wide text-stone-500"><tr><th class="px-4 py-3">Fecha</th><th class="px-4 py-3">Origen</th><th class="px-4 py-3">Destino</th><th class="px-4 py-3">Detalle / observaciones</th><th class="px-4 py-3">Importe</th><th class="px-4 py-3">Referencia</th><th class="px-4 py-3">Declarantes / estado</th><th class="px-4 py-3">Acción</th></tr></thead><tbody class="divide-y divide-stone-100">
@forelse($requests as $transfer)
    @php($peer = $transfer->pairedRequest)
    @php($send = $transfer->direction === 'send' ? $transfer : $peer)
    @php($receive = $transfer->direction === 'receive' ? $transfer : $peer)
    @php($origin = $receive?->counterparty_branch_name ?: ($send?->cashSession?->branch_name_snapshot ?? ($transfer->direction === 'send' ? $transfer->cashSession->branch_name_snapshot : 'Pendiente')))
    @php($destination = $send?->counterparty_branch_name ?: ($receive?->cashSession?->branch_name_snapshot ?? ($transfer->direction === 'receive' ? $transfer->cashSession->branch_name_snapshot : 'Pendiente')))
    <tr>
        <td class="px-4 py-4">{{ $transfer->created_at->format('d/m/Y H:i') }}</td>
        <td class="px-4 py-4">{{ $origin }}</td>
        <td class="px-4 py-4">{{ $destination }}</td>
        <td class="px-4 py-4">{{ $transfer->concept ?? '—' }}@if($transfer->observations)<br><span class="text-xs text-stone-500">{{ $transfer->observations }}</span>@endif</td>
        <td class="px-4 py-4">Bs {{ \App\Services\MoneyAmount::localized($transfer->amount) }}</td>
        <td class="px-4 py-4">{{ $transfer->reference ?: '—' }}</td>
        <td class="px-4 py-4">{{ $transfer->creator->name }}@if($peer) · {{ $peer->creator->name }}@endif<br><span class="text-xs text-stone-500">{{ ['pending_identification'=>'Pendiente de identificación','pending'=>'Pendiente de contraparte','matched'=>'Conciliado · espera gerencia','confirmed'=>'Confirmado','manual_recorded'=>'Registrado manualmente','rejected'=>'Rechazado'][$transfer->status] ?? $transfer->status }}</span></td>
        <td class="px-4 py-4">
            @if($transfer->status === 'pending_identification')
                <form method="post" action="{{ route('cash-transfers.identify', $transfer) }}" class="grid gap-2">@csrf
                    <select class="field-input" name="counterparty_branch_id" required><option value="">Identificar sucursal real</option>@foreach($branches->reject(fn ($branch) => (int) $branch->id === (int) $transfer->cashSession->cashDrawer->branch_id) as $branch)<option value="{{ $branch->id }}">{{ $branch->code }} · {{ $branch->name }}</option>@endforeach</select>
                    <button class="button-secondary" type="submit">Identificar</button>
                </form>
            @endif
            <div class="mt-2 flex gap-2">
                @if($transfer->status === 'matched')<form method="post" action="{{ route('cash-transfers.approve', $transfer) }}">@csrf<button class="button-primary" type="submit">Confirmar ambas puntas</button></form>@endif
                @if(in_array($transfer->status, ['pending_identification', 'pending', 'matched']))<form method="post" action="{{ route('cash-transfers.reject', $transfer) }}">@csrf<button class="button-secondary" type="submit">Rechazar</button></form>@endif
            </div>
        </td>
    </tr>
@empty<tr><td colspan="8" class="px-5 py-8 text-center text-stone-500">No hay declaraciones de traslado.</td></tr>@endforelse
</tbody></table></div><div class="border-t border-stone-100 px-5 py-3">{{ $requests->links() }}</div></section>
@endsection
