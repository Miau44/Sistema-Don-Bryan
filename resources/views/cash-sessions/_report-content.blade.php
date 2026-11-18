<div class="report-heading">
    <div>
        <p class="report-kicker">Reporte diario de trabajadores</p>
        <h1>{{ $session->branch_name_snapshot }}</h1>
        <p>{{ $session->branch_code_snapshot }} · {{ $session->cash_drawer_name_snapshot }} ({{ $session->cash_drawer_code_snapshot }}) · {{ $session->user->name }}</p>
    </div>
    <div class="report-date"><strong>{{ $session->work_date->format('d/m/Y') }}</strong><span>{{ $session->opened_at->format('H:i') }} · America/La_Paz</span><span>{{ $session->status === 'open' ? 'Jornada abierta' : 'Jornada cerrada' }}</span></div>
</div>

<section class="report-section">
    <h2>Encabezado y saldo inicial</h2>
    <div class="currency-grid">
        @foreach($balances as $code => $amounts)
            <div class="currency-card"><span>{{ $code }} · Saldo inicial</span><strong>{{ \App\Services\MoneyAmount::localized($amounts['opening']) }}</strong><small>{{ $session->balances->firstWhere('currency_code', $code)?->opening_source === 'previous_close' ? 'Declarado en el cierre anterior' : 'Saldo ficticio de demostración' }}</small></div>
        @endforeach
    </div>
</section>

<section class="report-section">
    <h2>Operaciones y recibos</h2>
    <div class="pending-note"><strong>Sin registros de compras.</strong> La relación con recibos comerciales se integrará en la etapa 2. Peso, precio por gramo, cancelado, pagos acumulados y ley permanecen pendientes de reglas y datos de compra confirmados.</div>
</section>

<section class="report-section">
    <h2>Gastos y movimientos externos</h2>
    <div class="overflow-x-auto"><table class="report-table">
        <thead><tr><th>Código interno</th><th>Fecha y hora</th><th>Detalle</th><th>Ingreso</th><th>Egreso</th><th>Moneda</th><th>Saldo calculado</th><th>Recibido de otra sucursal</th><th>Enviado a otra sucursal</th><th>Observaciones</th></tr></thead>
        <tbody>
            @forelse($session->movements as $movement)
                <tr>
                    <td>MOV-{{ str_pad((string) $movement->id, 8, '0', STR_PAD_LEFT) }}</td><td>{{ $movement->occurred_at->format('d/m/Y H:i') }}</td><td>{{ $movement->concept }}@if($movement->reference)<small class="block">Ref. {{ $movement->reference }}</small>@endif</td>
                    <td>{{ $movement->direction === 'income' ? \App\Services\MoneyAmount::localized($movement->amount) : '—' }}</td>
                    <td>{{ $movement->direction === 'expense' ? \App\Services\MoneyAmount::localized($movement->amount) : '—' }}</td><td>{{ $movement->currency_code }}</td>
                    <td>{{ \App\Services\MoneyAmount::localized($movement_balances[$movement->id]) }}</td><td>Disponible desde etapa 5</td><td>Disponible desde etapa 5</td><td>{{ $movement->createdBy->name }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-cell">Sin movimientos registrados.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

<section class="report-section">
    <h2>Totales por moneda</h2>
    <div class="currency-grid">
        @foreach($balances as $code => $amounts)
            <div class="currency-card"><span>{{ $code }}</span><div class="summary-line"><span>Ingresos</span><strong>{{ \App\Services\MoneyAmount::localized($totals[$code]['income']) }}</strong></div><div class="summary-line"><span>Egresos</span><strong>{{ \App\Services\MoneyAmount::localized($totals[$code]['expense']) }}</strong></div><div class="summary-line summary-total"><span>Saldo teórico</span><strong>{{ \App\Services\MoneyAmount::localized($amounts['theoretical']) }}</strong></div></div>
        @endforeach
    </div>
</section>

@if($session->status === 'closed')
    <section class="report-section">
        <h2>Arqueo y cierre</h2>
        <div class="overflow-x-auto"><table class="report-table"><thead><tr><th>Moneda</th><th>Saldo teórico</th><th>Efectivo contado</th><th>Diferencia (contado − teórico)</th></tr></thead><tbody>
            @foreach($session->counts as $count)
                <tr><td>{{ $count->currency_code }}</td><td>{{ \App\Services\MoneyAmount::localized($count->theoretical_amount) }}</td><td>{{ \App\Services\MoneyAmount::localized($count->counted_amount) }}</td><td class="{{ str_starts_with($count->difference_amount, '-') || $count->difference_amount !== '0.00' ? 'difference' : '' }}">{{ \App\Services\MoneyAmount::localized($count->difference_amount) }}</td></tr>
            @endforeach
        </tbody></table></div>
        <p class="mt-3 text-sm"><strong>Responsable:</strong> {{ $session->user->name }} · <strong>Cierre:</strong> {{ $session->closed_at->format('d/m/Y H:i') }} · <strong>Confirmado por:</strong> {{ $session->closedBy->name }}</p>
        @if($session->close_observations)<p class="mt-2 text-sm"><strong>Observaciones:</strong> {{ $session->close_observations }}</p>@endif
        @if($session->photo_path)<p class="mt-2 text-sm">Fotografía privada adjunta al arqueo.</p>@endif
        @foreach($previous_differences as $code => $difference)
            <p class="mt-2 text-sm"><strong>Diferencia del cierre anterior {{ $code }}:</strong> {{ \App\Services\MoneyAmount::localized($difference) }} · pendiente de revisión.</p>
        @endforeach
    </section>
@else
    <section class="report-section">
        <h2>Arqueo y cierre</h2>
        <p class="mb-4 text-sm text-stone-600">Cuenta el efectivo por moneda. La diferencia se conserva para revisión; no cambia el saldo teórico ni elimina movimientos.</p>
        @if(!($isPdf ?? false))
        @can('operate', $session)
            <form class="form-card" method="post" action="{{ route('cash-sessions.close', $session) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="closing_idempotency_key" value="{{ $closingIdempotencyKey }}">
                <div class="grid gap-4 md:grid-cols-3">
                    @foreach($balances as $code => $amounts)
                        <label class="field-label">Efectivo contado · {{ $code }}<input class="field-input" type="number" name="counted_amounts[{{ $code }}]" min="0" max="9999999999999999.99" step="0.01" value="{{ old('counted_amounts.'.$code, $amounts['theoretical']) }}" required><span class="field-help">Teórico: {{ \App\Services\MoneyAmount::localized($amounts['theoretical']) }}</span></label>
                    @endforeach
                </div>
                <label class="field-label">Observaciones<textarea class="field-input" name="observations" rows="2" maxlength="1000">{{ old('observations') }}</textarea></label>
                <label class="field-label">Fotografía del efectivo <span class="font-normal text-stone-400">opcional, JPG/PNG/WebP hasta 5 MB; se guarda en almacenamiento privado</span><input class="field-input" type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                <button class="button-primary" type="submit">Confirmar arqueo y cerrar jornada</button>
            </form>
        @endcan
        @endif
    </section>
@endif

<section class="report-section signature-section">
    <h2>Firmas</h2>
    <div class="signature-grid">
        <div class="signature-block">
            <div class="signature-line"></div>
            <strong>{{ $session->user->name }}</strong>
            <span>Responsable de caja</span>
        </div>
        <div class="signature-block">
            <div class="signature-line"></div>
            <strong>{{ $session->closedBy?->name ?? 'Pendiente de cierre' }}</strong>
            <span>Revisión y recepción del cierre</span>
        </div>
    </div>
</section>
