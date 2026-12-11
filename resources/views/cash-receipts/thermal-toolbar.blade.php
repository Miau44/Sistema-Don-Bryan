<div class="toolbar" data-thermal-print
     data-certificate-url="{{ route('cash-receipts.print.certificate', ['cashSession' => $receipt->cash_session_id, 'cashReceipt' => $receipt]) }}"
     data-signature-url="{{ route('cash-receipts.print.signature', ['cashSession' => $receipt->cash_session_id, 'cashReceipt' => $receipt]) }}"
     data-receipt-code="{{ $receiptCode }}">
    <div class="toolbar-actions">
        <button type="button" class="primary" data-direct-print>Imprimir 2 copias</button>
        <button type="button" data-browser-print>Imprimir con navegador</button>
        <button type="button" data-allow-reprint hidden>Autorizar reimpresión</button>
    </div>
    <div class="toolbar-settings">
        <label>Impresora térmica
            <select data-printer-select><option value="">Seleccionar impresora térmica</option></select>
        </label>
        <button type="button" data-discover-printers>Buscar impresoras</button>
        <label>Ancho imprimible (mm)
            <input type="number" min="60" max="78" step="1" value="72" data-printable-width>
        </label>
        <label class="cut-setting"><input type="checkbox" data-auto-cut> Corte ESC/POS</label>
    </div>
    <p class="toolbar-hint">Rollo de 80 mm. Configura la impresora y el ancho que admite su controlador una vez en esta computadora.</p>
    <p class="toolbar-status" role="status" aria-live="polite" data-print-status></p>
</div>
