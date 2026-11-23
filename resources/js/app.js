const normalizeLocalizedNumber = (value, allowDecimalPoint = false) => {
    const trimmed = value.trim().replace(/\s/g, '');
    if (!trimmed) return '';

    const hasDecimalComma = trimmed.includes(',');
    const parts = trimmed.split('.');
    const pastedDecimalPoint = allowDecimalPoint
        && !hasDecimalComma
        && parts.length === 2
        && parts[1].length > 0
        && parts[1].length !== 3;
    const hasDecimal = hasDecimalComma || pastedDecimalPoint;
    const [wholePart, fractionPart = ''] = hasDecimalComma
        ? trimmed.split(',', 2)
        : pastedDecimalPoint
            ? parts
        : [trimmed, ''];
    const whole = wholePart.replace(/\D/g, '');
    const fraction = fractionPart.replace(/\D/g, '');
    if (!whole && !fraction) return null;

    return (whole || '0') + (hasDecimal ? `.${fraction}` : '');
};

const displayLocalizedNumber = (canonical, scale, keepDecimal = false) => {
    if (canonical === '') return '';

    let [whole, fraction = ''] = canonical.split('.');
    whole = (whole || '0').replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return whole + (fraction || keepDecimal ? `,${fraction}` : '');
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

const formatWhileTyping = (input, event) => {
    const scale = Number(input.dataset.formatNumber);
    if (event.inputType === 'insertText' && event.data === '.') {
        const cursor = input.selectionStart ?? input.value.length;
        if (input.value[cursor - 1] === '.') {
            input.value = input.value.slice(0, cursor - 1) + ',' + input.value.slice(cursor);
            input.setSelectionRange(cursor, cursor);
        }
    }
    const oldValue = input.value;
    const oldCursor = input.selectionStart ?? oldValue.length;
    const beforeCursor = oldValue.slice(0, oldCursor);
    const digitCount = (beforeCursor.match(/\d/g) ?? []).length;
    const decimalWasBeforeCursor = beforeCursor.includes(',');
    const hasDecimalComma = oldValue.includes(',');
    const hasTrailingDecimal = hasDecimalComma && /,$/.test(oldValue);
    const canonical = normalizeLocalizedNumber(oldValue, event.inputType === 'insertFromPaste');

    if (canonical === null) return;

    const formatted = displayLocalizedNumber(canonical, scale, hasTrailingDecimal);
    if (formatted !== oldValue) {
        input.value = formatted;
        const cursor = cursorAfterDigits(formatted, digitCount, decimalWasBeforeCursor);
        input.setSelectionRange(cursor, cursor);
    }
};

const initializeNumberInput = (input) => {
    const scale = Number(input.dataset.formatNumber);
    const value = input.value.trim();
    // Blade old() values and persisted values use a dot as the decimal separator.
    const canonical = /^\d+(?:\.\d+)?$/.test(value)
        ? value
        : normalizeLocalizedNumber(value);
    if (canonical !== null && canonical !== '') {
        input.value = displayLocalizedNumber(canonical, scale, value.endsWith('.') || value.endsWith(','));
    }
};

document.querySelectorAll('[data-format-number]').forEach(initializeNumberInput);

document.addEventListener('input', (event) => {
    const input = event.target.closest('[data-format-number]');
    if (input) formatWhileTyping(input, event);
});

document.addEventListener('submit', (event) => {
    event.target.querySelectorAll('[data-format-number]').forEach((input) => {
        const canonical = normalizeLocalizedNumber(input.value);
        if (canonical !== null) input.value = canonical;
    });
}, true);
