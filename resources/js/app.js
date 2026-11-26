const normalizeLocalizedNumber = (value, maxFractionDigits = null, dotsAreGrouping = false) => {
    const trimmed = String(value ?? '').trim().replace(/[\s\u00a0\u202f]/g, '');
    if (trimmed === '') return '';
    if (!/^\d*[.,]?\d*(?:[.,]\d*)*$/.test(trimmed)) return null;

    let whole = '';
    let fraction = '';
    let hasDecimal = false;

    if (trimmed.includes(',')) {
        if ((trimmed.match(/,/g) ?? []).length !== 1) return null;
        const [wholePart, fractionPart] = trimmed.split(',');
        const isGrouped = /^\d{1,3}(?:\.\d{3})+$/.test(wholePart);
        const incompleteGroupedWhole = dotsAreGrouping && /^\d+(?:\.\d+)*$/.test(wholePart);
        if (wholePart !== '' && !/^\d+$/.test(wholePart) && !isGrouped && !incompleteGroupedWhole) return null;
        if (!/^\d*$/.test(fractionPart)) return null;

        whole = wholePart.replace(/\./g, '') || '0';
        fraction = fractionPart;
        hasDecimal = true;
    } else if (trimmed.includes('.')) {
        const isGrouped = /^\d{1,3}(?:\.\d{3})+$/.test(trimmed);
        const isGrowingGroupedNumber = /^\d{1,3}(?:\.\d{3})*\.\d{4,}$/.test(trimmed);
        const incompleteGroupedNumber = dotsAreGrouping && /^\d+(?:\.\d+)+$/.test(trimmed);
        if (isGrouped || isGrowingGroupedNumber || incompleteGroupedNumber) {
            whole = trimmed.replace(/\./g, '');
        } else {
            if ((trimmed.match(/\./g) ?? []).length !== 1) return null;
            const [wholePart, fractionPart] = trimmed.split('.');
            if (!/^\d*$/.test(wholePart) || !/^\d*$/.test(fractionPart)) return null;
            whole = wholePart || '0';
            fraction = fractionPart;
            hasDecimal = true;
        }
    } else {
        if (!/^\d+$/.test(trimmed)) return null;
        whole = trimmed;
    }

    if (maxFractionDigits !== null && fraction.length > maxFractionDigits) return null;

    return whole + (hasDecimal ? `.${fraction}` : '');
};

const displayLocalizedNumber = (canonical, keepDecimal = false) => {
    if (canonical === '') return '';

    let [whole, fraction = ''] = canonical.split('.');
    whole = (whole || '0').replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return whole + (fraction !== '' || keepDecimal ? `,${fraction}` : '');
};

const cursorAfterDigits = (value, digitCount, decimalWasBeforeCursor) => {
    let seenDigits = 0;
    let position = 0;
    for (let index = 0; index < value.length; index++) {
        if (/\d/.test(value[index])) {
            seenDigits++;
            position = index + 1;
            if (seenDigits === digitCount) break;
        }
    }

    if (digitCount === 0) position = 0;
    if (decimalWasBeforeCursor) {
        const decimalPosition = value.indexOf(',');
        if (decimalPosition !== -1) position = Math.max(position, decimalPosition + 1);
    }

    return position;
};

const previousNumberDisplay = new WeakMap();
const isGroupedNumberDisplay = (value) => /^\d{1,3}(?:\.\d{3})+(?:,\d*)?$/.test(value);

const formatWhileTyping = (input, event) => {
    const scale = Number(input.dataset.formatNumber);
    const oldValue = input.value;
    const oldCursor = input.selectionStart ?? oldValue.length;
    const beforeCursor = oldValue.slice(0, oldCursor);
    const digitCount = (beforeCursor.match(/\d/g) ?? []).length;
    const decimalWasBeforeCursor = /[,.]/.test(beforeCursor);
    const hasTrailingDecimal = /[,.]$/.test(oldValue);
    const previousValue = previousNumberDisplay.get(input) ?? '';
    const canonical = normalizeLocalizedNumber(oldValue, scale, isGroupedNumberDisplay(previousValue));

    input.setCustomValidity('');
    if (canonical === null) return;

    const formatted = displayLocalizedNumber(canonical, hasTrailingDecimal);
    if (formatted !== oldValue) {
        input.value = formatted;
        const cursor = cursorAfterDigits(formatted, digitCount, decimalWasBeforeCursor);
        input.setSelectionRange(cursor, cursor);
    }
    previousNumberDisplay.set(input, formatted);
};

const canonicalServerNumber = (value, scale) => {
    const trimmed = value.trim();
    if (/^\d+(?:\.\d*)?$/.test(trimmed)) {
        const [whole, fraction = ''] = trimmed.split('.');
        if (fraction.length > scale) return null;
        return whole + (trimmed.includes('.') ? `.${fraction}` : '');
    }

    return normalizeLocalizedNumber(trimmed, scale);
};

const initializeNumberInput = (input) => {
    const scale = Number(input.dataset.formatNumber);
    const value = input.value.trim();
    const canonical = canonicalServerNumber(value, scale);
    if (canonical !== null && canonical !== '') {
        input.value = displayLocalizedNumber(canonical, /[.,]$/.test(value));
    }
    previousNumberDisplay.set(input, input.value);
};

const scaledInteger = (canonical, scale) => {
    if (canonical === '') return 0n;
    const [whole, fraction = ''] = canonical.split('.');
    const digits = fraction.padEnd(scale, '0');

    return BigInt(whole || '0') * (10n ** BigInt(scale)) + BigInt(digits || '0');
};

const formatCents = (cents) => {
    const negative = cents < 0n;
    const absolute = negative ? -cents : cents;
    const whole = (absolute / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const fraction = (absolute % 100n).toString().padStart(2, '0');

    return `${negative ? '-' : ''}${whole},${fraction}`;
};

const updateCashReceiptPreview = (form) => {
    const weight = form.querySelector('#weight');
    const price = form.querySelector('#price');
    const initialPayment = form.querySelector('#initial-payment');
    const paymentOption = form.querySelector('[name="payment_option"]:checked')?.value ?? '';
    const subtotalPreview = form.querySelector('#subtotal-preview');
    const initialPreview = form.querySelector('#initial-preview');
    const remainingPreview = form.querySelector('#remaining-preview');
    const paymentError = form.querySelector('#initial-payment-error');
    const paymentOptionHint = form.querySelector('#payment-option-hint');

    if (!weight || !price || !initialPayment || !subtotalPreview || !initialPreview || !remainingPreview) return;

    const weightValue = normalizeLocalizedNumber(weight.value, 6);
    const priceValue = normalizeLocalizedNumber(price.value, 6);
    const paymentValue = normalizeLocalizedNumber(initialPayment.value, 2);
    const weightScaled = weightValue === null ? 0n : scaledInteger(weightValue, 6);
    const priceScaled = priceValue === null ? 0n : scaledInteger(priceValue, 6);
    const roundingDivisor = 10_000_000_000n;
    const subtotalCents = (weightScaled * priceScaled + (roundingDivisor / 2n)) / roundingDivisor;
    const paymentCents = paymentOption === 'full'
        ? subtotalCents
        : paymentOption === 'partial' && paymentValue !== null && paymentValue !== ''
            ? scaledInteger(paymentValue, 2)
            : 0n;
    const exceedsSubtotal = paymentOption === 'partial' && paymentValue !== null && paymentCents > subtotalCents;
    const invalidPayment = paymentOption === 'partial' && (paymentValue === null || paymentValue === '' || paymentCents === 0n);

    subtotalPreview.textContent = formatCents(subtotalCents);
    initialPreview.textContent = formatCents(paymentCents);
    remainingPreview.textContent = formatCents(subtotalCents > paymentCents ? subtotalCents - paymentCents : 0n);

    const message = invalidPayment
        ? 'Escribe cuánto dinero entregarás al cliente para registrar el pago parcial.'
        : exceedsSubtotal
            ? 'El dinero entregado no puede superar el valor de la compra.'
            : '';

    initialPayment.setCustomValidity(message);
    if (paymentOptionHint) {
        paymentOptionHint.hidden = paymentOption !== '';
    }
    if (paymentError) {
        paymentError.textContent = message;
        paymentError.hidden = message === '';
    }
};

document.querySelectorAll('[data-format-number]').forEach(initializeNumberInput);

const receiptForm = document.querySelector('[data-cash-receipt-form]');
if (receiptForm) {
    const paymentRadios = receiptForm.querySelectorAll('[name="payment_option"]');
    const paymentField = receiptForm.querySelector('[data-partial-payment-field]');
    const initialPayment = receiptForm.querySelector('#initial-payment');
    const updatePaymentOption = () => {
        const selected = receiptForm.querySelector('[name="payment_option"]:checked')?.value ?? '';
        const isPartial = selected === 'partial';
        if (paymentField) paymentField.hidden = !isPartial;
        if (initialPayment) {
            initialPayment.disabled = !isPartial;
            initialPayment.required = isPartial;
        }
        updateCashReceiptPreview(receiptForm);
    };
    paymentRadios.forEach((radio) => radio.addEventListener('change', updatePaymentOption));
    updatePaymentOption();
}

document.addEventListener('input', (event) => {
    const input = event.target.closest('[data-format-number]');
    if (!input) return;

    formatWhileTyping(input, event);
    if (input.form?.matches('[data-cash-receipt-form]')) {
        updateCashReceiptPreview(input.form);
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    const numericInputs = [...form.querySelectorAll('[data-format-number]')];
    const normalizedValues = numericInputs.map((input) => ({
        input,
        value: normalizeLocalizedNumber(input.value, Number(input.dataset.formatNumber)),
    }));
    const invalidInput = normalizedValues.find(({ value }) => value === null);

    if (invalidInput) {
        invalidInput.input.setCustomValidity('Usa punto para miles y coma para decimales con la precisión indicada.');
        event.preventDefault();
        invalidInput.input.reportValidity();
        return;
    }

    if (form.matches('[data-cash-receipt-form]')) {
        updateCashReceiptPreview(form);
        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }
    }

    normalizedValues.forEach(({ input, value }) => {
        input.value = value;
    });
}, true);
