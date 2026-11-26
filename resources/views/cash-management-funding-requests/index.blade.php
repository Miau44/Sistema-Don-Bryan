@extends('layouts.app')
@section('content')
<div class="mb-6">
    <p class="eyebrow">Gerencia · control de fondos</p>
    <h1 class="page-title">Solicitudes de dinero para las cajas</h1>
    <p class="mt-2 max-w-3xl text-sm text-stone-600">Autorizar una solicitud no aumenta el saldo de caja. El dinero se registra únicamente cuando la responsable confirma que lo recibió físicamente.</p>
</div>

<form class="form-card mb-6 grid gap-4 md:grid-cols-3" method="get" action="{{ route('cash-management-funding-requests.index') }}">
    <label class="field-label">Sucursal
        <select class="field-input" name="branch_id">
            <option value="">Todas las sucursales</option>
            @foreach($branches as $branch)
                <option value="{{ $branch->id }}" @selected((string)($filters['branch_id'] ?? '') === (string)$branch->id)>{{ $branch->code }} · {{ $branch->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field-label">Estado
        <select class="field-input" name="status">
            <option value="">Todos</option>
            @foreach(['pending' => 'Pendiente de autorización', 'authorized' => 'Autorizada · falta recibir', 'partially_received' => 'Recibida parcialmente', 'received' => 'Recibida completa', 'rejected' => 'No autorizada'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <div class="flex items-end gap-3"><button class="button-primary" type="submit">Filtrar</button><a class="button-secondary" href="{{ route('cash-management-funding-requests.index') }}">Limpiar</a></div>
</form>

<section class="report-section">
    <div class="overflow-x-auto">
        <table class="report-table" style="min-width: 1400px">
            <thead><tr><th>Solicitud</th><th>Fecha</th><th>Sucursal / jornada</th><th>Solicitó</th><th>Importe solicitado (Bs)</th><th>Recibido físicamente (Bs)</th><th>Falta recibir (Bs)</th><th>Motivo / decisión</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
                @forelse($requests as $fundingRequest)
                    <tr>
                        <td><a class="font-semibold text-amber-800 underline" href="{{ route('cash-sessions.show', $fundingRequest->cashSession) }}">{{ $fundingRequest->request_code }}</a></td>
                        <td>{{ $fundingRequest->requested_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $fundingRequest->cashSession->branch_name_snapshot }} · {{ $fundingRequest->cashSession->work_date->format('d/m/Y') }}</td>
                        <td>{{ $fundingRequest->requestedBy->name }}</td>
                        <td>Bs {{ \App\Services\MoneyAmount::localized($fundingRequest->amount_requested) }}</td>
                        <td>Bs {{ \App\Services\MoneyAmount::localized($fundingRequest->amount_received) }}</td>
                        <td>Bs {{ \App\Services\MoneyAmount::localized($fundingRequest->remaining_amount) }}</td>
                        <td>{{ $fundingRequest->reason }}@if($fundingRequest->decision_note)<small class="mt-1 block text-stone-500">Gerencia: {{ $fundingRequest->decision_note }}</small>@endif</td>
                        <td>{{ $fundingRequest->status_label }}@if($fundingRequest->authorizedBy)<small class="mt-1 block text-stone-500">Decidió: {{ $fundingRequest->authorizedBy->name }}</small>@endif</td>
                        <td>
                            @if($fundingRequest->status === 'pending')
                                <div class="grid gap-2">
                                    <form method="post" action="{{ route('cash-management-funding-requests.authorize', $fundingRequest) }}">
                                        @csrf
                                        <input class="field-input mb-1" name="decision_note" maxlength="255" placeholder="Nota opcional">
                                        <button class="button-primary" type="submit">Autorizar</button>
                                    </form>
                                    <form method="post" action="{{ route('cash-management-funding-requests.reject', $fundingRequest) }}">
                                        @csrf
                                        <input class="field-input mb-1" name="decision_note" maxlength="255" placeholder="Motivo para no autorizar" required>
                                        <button class="button-secondary" type="submit">No autorizar</button>
                                    </form>
                                </div>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="empty-cell">No hay solicitudes de fondos con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $requests->links() }}</div>
</section>
@endsection
