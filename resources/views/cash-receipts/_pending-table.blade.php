<div class="overflow-x-auto">
    <table class="report-table">
        <thead>
            <tr><th>Código del recibo</th><th>Fecha de compra</th><th>Cliente</th>@if($showBranch ?? true)<th>Sucursal</th>@endif<th>Valor de compra (Bs)</th><th>Dinero pagado (Bs)</th><th>Falta pagar (Bs)</th><th>Estado</th><th>Último pago</th><th>Acción</th></tr>
        </thead>
        <tbody>
            @forelse($pending_receipts as $receipt)
                <tr>
                    <td><a class="font-semibold text-orange-700 underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">{{ $receipt->identifier->code }}</a></td>
                    <td>{{ $receipt->cashSession->work_date->format('d/m/Y') }}</td>
                    <td>{{ $receipt->customer_name }}</td>
                    @if($showBranch ?? true)<td>{{ $receipt->cashSession->branch_name_snapshot }}</td>@endif
                    <td>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</td>
                    <td class="font-semibold text-rose-700">Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</td>
                    <td><span class="status-pill bg-amber-100 text-amber-900">{{ $receipt->payment_status }}</span></td>
                    <td>{{ $receipt->last_paid_at?->format('d/m/Y H:i') ?? 'Sin pagos' }}</td>
                    <td><a class="text-orange-700 underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">{{ $receipt->payment_status === 'Pagado' || ($historical ?? false) ? 'Ver recibo' : 'Registrar abono' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="{{ ($showBranch ?? true) ? 10 : 9 }}" class="empty-cell">No hay compras con este estado.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
