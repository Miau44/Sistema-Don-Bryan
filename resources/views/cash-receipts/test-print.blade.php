@extends('layouts.app')
@push('styles')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #1e293b; font: 15px Arial, sans-serif; }
        .page { width: min(100% - 28px, 900px); margin: 24px auto; }
        .editor { padding: 20px; border: 1px solid #dce3eb; border-radius: 14px; background: #fff; box-shadow: 0 3px 12px rgb(30 41 59 / 5%); }
        h1 { margin: 0 0 6px; font-size: 24px; }
        .intro { margin: 0 0 18px; color: #64748b; }
        .field { display: grid; gap: 6px; margin-top: 12px; font-weight: 600; }
        input { width: 100%; min-height: 42px; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
        .item-editor { display: grid; grid-template-columns: .6fr 1.2fr 1.2fr auto; gap: 8px; align-items: end; margin-top: 10px; }
        .item-editor .field { margin: 0; }
        button { min-height: 40px; padding: 9px 14px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1e293b; font: inherit; font-weight: 600; cursor: pointer; }
        button.primary { border-color: #ff5a1f; background: #ff5a1f; color: #fff; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 18px; }
        .hint { margin: 12px 0 0; color: #64748b; font-size: 13px; }
        .error { min-height: 20px; margin-top: 10px; color: #b91c1c; font-weight: 600; }
        .slip { width: 72mm; margin: 24px auto; padding: 0 .5mm 2mm; background: #fff; color: #000; font: 13px/1.2 Consolas, "Cascadia Mono", "Roboto Mono", ui-monospace, monospace; font-weight: 600; }
        .slip h2 { margin: 0 0 2mm; text-align: center; font-size: 16px; }
        .metadata { display: grid; grid-template-columns: 22mm 1fr; gap: 1mm; margin: 0 0 2mm; }
        .metadata dt, .metadata dd { margin: 0; }
        .metadata dd { overflow-wrap: anywhere; }
        .rule { margin: 1.5mm 0; border-top: .25mm solid #000; }
        .items { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .items th, .items td { padding: 1mm .3mm; border: .25mm solid #000; }
        .items th { font-size: 11px; }
        .items td { text-align: right; overflow-wrap: anywhere; }
        .items th:first-child, .items td:first-child { width: 8%; text-align: center; }
        .items th:nth-child(2) { width: 24%; }
        .items th:nth-child(3) { width: 26%; }
        .items th:nth-child(4) { width: 42%; }
        .summary { width: 78%; margin: 2mm 0 0 auto; border-collapse: collapse; }
        .summary td { padding: .8mm 0; }
        .summary td:last-child { text-align: right; }
        .summary .total td { padding-top: 1.2mm; border-top: .25mm solid #000; font-weight: 800; }
        @page { size: 80mm auto; margin: 0; }
        @media print {
            body, .app-body { background: #fff !important; }
            .app-sidebar, .app-topbar, .sidebar-backdrop, .editor, .app-content > [role="status"], .app-content > [role="alert"] { display: none !important; }
            .app-main { margin-left: 0 !important; }
            .app-content { width: auto !important; max-width: none !important; margin: 0 !important; padding: 0 !important; }
            .page { width: 72mm; margin: 0; }
            .slip { width: 72mm; margin: 0; padding: 0 .5mm 2mm; }
        }
        @media (max-width: 600px) {
            .item-editor { grid-template-columns: 1fr 1fr; }
            .item-editor .field:first-child { grid-column: 1 / -1; }
        }
    </style>
@endpush
@section('content')
    <main class="page">
        <section class="editor">
            <h1>Prueba de impresión de recibo</h1>
            <p class="intro">Completa los datos y usa imprimir. Esta prueba no guarda ni registra información.</p>
            <label class="field">Cliente
                <input id="test-client" maxlength="160" autocomplete="off" placeholder="Nombre del cliente">
            </label>
            <div id="test-items"></div>
            <button id="add-test-item" type="button" style="margin-top:12px">+ Agregar compra</button>
            <label class="field">Anticipo (Bs)
                <input id="test-advance" type="text" inputmode="decimal" value="0,00">
            </label>
            <div id="test-error" class="error" role="alert"></div>
            <div class="actions"><button class="primary" id="print-test-receipt" type="button">Imprimir prueba</button></div>
            <p class="hint">El recibo se imprime sin margen superior. La fecha y hora se actualizan automáticamente.</p>
        </section>

        <article class="slip" aria-label="Vista previa del recibo de prueba">
            <h2>RECIBO</h2>
            <dl class="metadata"><dt>Fecha-Hora:</dt><dd id="preview-date"></dd><dt>Cliente:</dt><dd id="preview-client">—</dd></dl>
            <div class="rule"></div>
            <table class="items">
                <thead><tr><th>NRO</th><th>PESO BRUTO</th><th>PRECIO/GR</th><th>SUB-TOTAL</th></tr></thead>
                <tbody id="preview-items"></tbody>
            </table>
            <table class="summary"><tbody>
                <tr><td>SUBTOTAL:</td><td id="preview-subtotal">0,00</td></tr>
                <tr><td>ANTICIPO:</td><td id="preview-advance">0,00</td></tr>
                <tr class="total"><td>TOTAL:</td><td id="preview-total">0,00</td></tr>
            </tbody></table>
        </article>
    </main>
    <script>
        (() => {
            const editor = document.querySelector('#test-items');
            const rows = document.querySelector('#preview-items');
            const client = document.querySelector('#test-client');
            const advance = document.querySelector('#test-advance');
            const error = document.querySelector('#test-error');
            const number = (value) => {
                const raw = String(value || '').replace(/\s/g, '');
                const normalized = raw.includes(',') ? raw.replace(/\./g, '').replace(',', '.') : raw;
                return normalized === '' ? 0 : Number(normalized);
            };
            const money = (value) => new Intl.NumberFormat('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(value);
            const dateTime = () => new Intl.DateTimeFormat('es-BO', {timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'}).format(new Date());
            let rowNumber = 0;

            const addRow = () => {
                rowNumber += 1;
                const row = document.createElement('div');
                row.className = 'item-editor';
                row.dataset.testRow = '';
                row.innerHTML = `<label class="field">Nro<input data-number type="text" readonly value="${rowNumber}"></label><label class="field">Peso bruto (g)<input data-weight type="text" inputmode="decimal" autocomplete="off" required></label><label class="field">Precio/gr (Bs)<input data-price type="text" inputmode="decimal" autocomplete="off" required></label><button type="button" data-remove-row aria-label="Quitar compra">Quitar</button>`;
                row.querySelector('[data-remove-row]').addEventListener('click', () => {
                    if (editor.querySelectorAll('[data-test-row]').length > 1) row.remove();
                    render();
                });
                row.addEventListener('input', render);
                editor.append(row);
                render();
            };

            const render = () => {
                document.querySelector('#preview-date').textContent = dateTime();
                document.querySelector('#preview-client').textContent = client.value.trim() || '—';
                rows.replaceChildren();
                let subtotal = 0;
                [...editor.querySelectorAll('[data-test-row]')].forEach((row, index) => {
                    const weight = number(row.querySelector('[data-weight]').value);
                    const price = number(row.querySelector('[data-price]').value);
                    row.querySelector('[data-number]').value = String(index + 1);
                    const itemTotal = Math.round(weight * price * 100) / 100;
                    subtotal += itemTotal;
                    const cells = [String(index + 1), weight ? `${money(weight)} g` : '—', price ? money(price) : '—', weight && price ? money(itemTotal) : '—'];
                    const tr = document.createElement('tr');
                    cells.forEach((value) => { const td = document.createElement('td'); td.textContent = value; tr.append(td); });
                    rows.append(tr);
                });
                const paid = Math.min(subtotal, Math.max(0, number(advance.value)));
                document.querySelector('#preview-subtotal').textContent = money(subtotal);
                document.querySelector('#preview-advance').textContent = money(paid);
                document.querySelector('#preview-total').textContent = money(Math.max(0, subtotal - paid));
            };

            addRow();
            client.addEventListener('input', render);
            advance.addEventListener('input', render);
            document.querySelector('#add-test-item').addEventListener('click', addRow);
            document.querySelector('#print-test-receipt').addEventListener('click', () => {
                const itemRows = [...editor.querySelectorAll('[data-test-row]')];
                const allFilled = itemRows.every((row) => row.querySelector('[data-weight]').value.trim() && row.querySelector('[data-price]').value.trim());
                if (!client.value.trim() || !allFilled) {
                    error.textContent = 'Completa el nombre del cliente, el peso bruto y el precio por gramo.';
                    return;
                }
                error.textContent = '';
                render();
                window.print();
            });
        })();
    </script>
@endsection
