@extends('layouts.app')
@section('content')
    @php
        $reasonLabels = [
            'external_person' => 'Persona externa',
            'branch_receive' => 'Dinero recibido de otra sucursal',
            'branch_send' => 'Dinero enviado a otra sucursal',
            'expense' => 'Gastos',
        ];
        $counterpartyName = $cashMovement->counterparty_name ?? $cashMovement->external_income_name;
        $receipt = $cashMovement->receipt ?? $cashMovement->receiptPayment?->receipt;
    @endphp
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="eyebrow">Detalle de caja</p>
            <h1 class="page-title">Movimiento {{ $movementCode }}</h1>
            <p class="mt-2 text-sm text-stone-600">{{ $cashSession->branch_name_snapshot }} · {{ $cashSession->work_date->format('d/m/Y') }}</p>
        </div>
        <a class="button-secondary" href="{{ route('cash-sessions.show', $cashSession) }}">Volver al Reporte Diario</a>
    </div>

    <section class="rounded-2xl border border-stone-200 bg-white p-6">
        <dl class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            <div><dt class="text-sm text-stone-500">Tipo de movimiento</dt><dd class="mt-1 font-semibold">{{ $cashMovement->direction === 'income' ? 'Ingreso' : 'Egreso' }}</dd></div>
            <div><dt class="text-sm text-stone-500">Motivo</dt><dd class="mt-1 font-semibold">{{ match ($cashMovement->source_type) { 'receipt_payment' => 'Abono a compra pendiente', 'receipt_edit_payment' => 'Egreso histórico asociado a recibo', default => $reasonLabels[$cashMovement->movement_reason] ?? 'Movimiento de caja' } }}</dd></div>
            <div><dt class="text-sm text-stone-500">Importe</dt><dd class="mt-1 font-semibold">Bs {{ \App\Services\MoneyAmount::localized($cashMovement->amount) }}</dd></div>
            <div><dt class="text-sm text-stone-500">Fecha y hora</dt><dd class="mt-1">{{ $cashMovement->occurred_at->format('d/m/Y H:i:s') }}</dd></div>
            <div><dt class="text-sm text-stone-500">Registró</dt><dd class="mt-1">{{ $cashMovement->createdBy?->name ?? 'Usuario histórico' }}</dd></div>
            <div><dt class="text-sm text-stone-500">Detalle</dt><dd class="mt-1">{{ $cashMovement->source_type === 'receipt_edit_payment' ? 'Registro histórico de caja asociado a recibo' : $cashMovement->concept }}</dd></div>
            @if($counterpartyName)
                <div><dt class="text-sm text-stone-500">{{ $cashMovement->direction === 'income' ? 'Entregó' : 'Recibió' }}</dt><dd class="mt-1">{{ $counterpartyName }}@if($cashMovement->counterparty_user_id)<span class="mt-1 block text-xs text-stone-500">Trabajador registrado · referencia guardada al momento del movimiento</span>@else<span class="mt-1 block text-xs text-stone-500">Persona escrita manualmente</span>@endif</dd></div>
            @endif
            @if($cashMovement->received_branch_name)
                <div><dt class="text-sm text-stone-500">Sucursal de donde llegó el dinero</dt><dd class="mt-1">{{ $cashMovement->received_branch_name }}</dd></div>
            @endif
            @if($cashMovement->sent_branch_name)
                <div><dt class="text-sm text-stone-500">Sucursal a donde se envió el dinero</dt><dd class="mt-1">{{ $cashMovement->sent_branch_name }}</dd></div>
            @endif
            @if($receipt)
                <div><dt class="text-sm text-stone-500">Recibo relacionado</dt><dd class="mt-1"><a class="text-orange-700 underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">{{ $receipt->identifier?->code ?? 'Abrir recibo' }}</a></dd></div>
            @endif
            @if($cashMovement->observations)
                <div class="sm:col-span-2 xl:col-span-3"><dt class="text-sm text-stone-500">Observaciones</dt><dd class="mt-1 whitespace-pre-line">{{ $cashMovement->observations }}</dd></div>
            @endif
        </dl>
    </section>
@endsection
