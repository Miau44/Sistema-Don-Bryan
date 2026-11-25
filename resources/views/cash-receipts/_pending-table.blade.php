<div class="overflow-x-auto">
    <table class="report-table">
        <thead>
            <tr><th>Código del recibo</th><th>Fecha de compra</th><th>Cliente</th><th>Sucursal</th><th>Valor total (Bs)</th><th>Total pagado (Bs)</th><th>Saldo pendiente (Bs)</th><th>Estado</th><th>Último abono</th><th>Acción</th></tr>
        </thead>
        <tbody>
            @forelse($pending_receipts as $receipt)
                <tr>
                    <td><a class="font-semibold text-amber-800 underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">{{ $receipt->identifier->code }}</a></td>
                    <td>{{ $receipt->cashSession->work_date->format('d/m/Y') }}</td>
                    <td>{{ $receipt->customer_name }}</td>
                    <td>{{ $receipt->cashSession->branch_name_snapshot }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total) }}</td>
                    <td>Bs {{ \App\Services\MoneyAmount::localized($receipt->paid_amount) }}</td>
                    <td class="font-semibold text-rose-700">Bs {{ \App\Services\MoneyAmount::localized($receipt->remaining_amount) }}</td>
                    <td><span class="status-pill bg-amber-100 text-amber-900">{{ $receipt->payment_status }}</span></td>
                    <td>{{ $receipt->last_paid_at?->format('d/m/Y H:i') ?? 'Sin abonos' }}</td>
                    <td><a class="text-amber-800 underline" href="{{ route('cash-receipts.show', [$receipt->cashSession, $receipt]) }}">Abrir recibo / registrar abono</a></td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-cell">No hay compras pendientes con estos filtros.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
