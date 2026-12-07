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

    if (maxFractionDigits === 0 && hasDecimal) return null;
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
    const whole = ((absolute + 50n) / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `${negative ? '-' : ''}${whole}`;
};

const formatScaled = (amount, scale, minimumFractionDigits = 0) => {
    const negative = amount < 0n;
    const absolute = negative ? -amount : amount;
    const divisor = 10n ** BigInt(scale);
    const whole = (absolute / divisor).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    let fraction = (absolute % divisor).toString().padStart(scale, '0').replace(/0+$/, '');
    if (fraction.length < minimumFractionDigits) fraction = fraction.padEnd(minimumFractionDigits, '0');
    return `${negative ? '-' : ''}${whole}${fraction ? `,${fraction}` : ''}`;
};

const cashReceiptLineCents = (weight, price) => {
    const weightValue = normalizeLocalizedNumber(weight, 6);
    const priceValue = normalizeLocalizedNumber(price, 6);
    if (weightValue === null || priceValue === null || weightValue === '' || priceValue === '') return null;
    const priceWhole = (scaledInteger(priceValue, 6) + 500_000n) / 1_000_000n;
    const wholeBolivianos = (scaledInteger(weightValue, 6) * priceWhole + 500_000n) / 1_000_000n;
    return wholeBolivianos * 100n;
};

const updateCashReceiptPreview = (form) => {
    const state = form.__cashReceiptItems;
    if (!state) return;
    const items = state.items;
    const initialPayment = form.querySelector('#initial-payment');
    const paymentOption = form.querySelector('[name="payment_option"]:checked')?.value ?? '';
    const subtotalPreview = form.querySelector('#subtotal-preview');
    const initialPreview = form.querySelector('#initial-preview');
    const remainingPreview = form.querySelector('#remaining-preview');
    const paymentError = form.querySelector('#initial-payment-error');
    const paymentOptionHint = form.querySelector('#payment-option-hint');
    const totalItemCount = form.querySelector('[data-total-item-count]');
    const totalWeight = form.querySelector('[data-total-weight]');

    let subtotalCents = 0n;
    let weightScaled = 0n;
    items.forEach((item) => {
        subtotalCents += item.subtotalCents;
        weightScaled += scaledInteger(item.weight_grams, 6);
    });

    const draftWeight = form.querySelector('#weight');
    const draftPrice = form.querySelector('#price');
    const itemSubtotal = form.querySelector('#item-subtotal-preview');
    const draftWeightValue = normalizeLocalizedNumber(draftWeight?.value ?? '', 6);
    const draftPurityValue = normalizeLocalizedNumber(form.querySelector('#purity')?.value ?? '', 6);
    const draftCents = cashReceiptLineCents(draftWeight?.value ?? '', draftPrice?.value ?? '');
    if (itemSubtotal) itemSubtotal.textContent = draftCents === null ? '0,00' : formatCents(draftCents);
    let itemCount = items.length;
    if (draftCents !== null && draftCents > 0n && draftWeightValue !== null && draftWeightValue !== '' && draftPurityValue !== null && draftPurityValue !== '' && scaledInteger(draftWeightValue, 6) > 0n && scaledInteger(draftPurityValue, 6) <= 100n * 1_000_000n) {
        if (state.editingIndex !== null) {
            const original = items[state.editingIndex];
            if (original) {
                subtotalCents -= original.subtotalCents;
                weightScaled -= scaledInteger(original.weight_grams, 6);
            }
        } else {
            itemCount++;
        }
        subtotalCents += draftCents;
        weightScaled += scaledInteger(draftWeightValue, 6);
    }
    if (subtotalPreview) subtotalPreview.textContent = formatCents(subtotalCents);
    if (totalItemCount) totalItemCount.textContent = String(itemCount);
    if (totalWeight) totalWeight.textContent = formatScaled(weightScaled, 6, 2);

    const paymentValue = initialPayment ? normalizeLocalizedNumber(initialPayment.value, 0) : '';
    const paymentCents = paymentOption === 'full'
        ? subtotalCents
        : paymentOption === 'partial' && paymentValue !== null && paymentValue !== ''
            ? BigInt(paymentValue) * 100n
            : 0n;
    const exceedsSubtotal = paymentOption === 'partial' && paymentValue !== null && paymentCents > subtotalCents;
    const invalidPayment = paymentOption === 'partial' && (paymentValue === null || paymentValue === '' || paymentCents === 0n);
    if (initialPreview) initialPreview.textContent = formatCents(paymentCents);
    if (remainingPreview) remainingPreview.textContent = formatCents(subtotalCents > paymentCents ? subtotalCents - paymentCents : 0n);

    const message = invalidPayment
        ? 'Escribe cuánto dinero entregarás al cliente para registrar el pago parcial.'
        : exceedsSubtotal
            ? 'El dinero entregado no puede superar el valor de la compra.'
            : '';
    if (initialPayment) initialPayment.setCustomValidity(message);
    if (paymentOptionHint) paymentOptionHint.hidden = paymentOption !== '';
    if (paymentError) {
        paymentError.textContent = message;
        paymentError.hidden = message === '';
    }

};

document.querySelectorAll('[data-format-number]').forEach(initializeNumberInput);

const receiptForm = document.querySelector('[data-cash-receipt-form]');
if (receiptForm) {
    const itemWeight = receiptForm.querySelector('#weight');
    const itemPurity = receiptForm.querySelector('#purity');
    const itemPrice = receiptForm.querySelector('#price');
    const itemsBody = receiptForm.querySelector('[data-cash-receipt-items]');
    const itemInputs = receiptForm.querySelector('[data-cash-receipt-item-inputs]');
    const itemError = receiptForm.querySelector('[data-item-error]');
    const cashBalanceError = receiptForm.closest('.form-card')?.querySelector('[data-cash-balance-error]');
    const addItemButton = receiptForm.querySelector('[data-add-receipt-item]');
    const state = {items: [], editingIndex: null};
    receiptForm.__cashReceiptItems = state;

    const showItemError = (message = '') => {
        itemError.textContent = message;
        itemError.hidden = message === '';
    };
    const draftHasValue = () => [itemWeight, itemPurity, itemPrice].some((input) => input.value.trim() !== '');
    const clearItemDraft = () => {
        [itemWeight, itemPurity, itemPrice].forEach((input) => {
            input.value = '';
            input.setCustomValidity('');
            previousNumberDisplay.set(input, '');
        });
        state.editingIndex = null;
        addItemButton.textContent = 'Guardar ítem y agregar otro';
        showItemError();
        updateCashReceiptPreview(receiptForm);
        itemWeight.focus();
    };
    const updateHiddenItems = () => {
        itemInputs.replaceChildren();
        state.items.forEach((item, index) => {
            Object.entries({weight_grams: item.weight_grams, gold_purity: item.gold_purity, price_per_gram: item.price_per_gram}).forEach(([key, value]) => {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = `items[${index}][${key}]`;
                hidden.value = value;
                itemInputs.append(hidden);
            });
        });
    };
    const renderItems = () => {
        itemsBody.replaceChildren();
        if (state.items.length === 0) {
            const row = document.createElement('tr');
            row.dataset.emptyItems = '';
            const cell = document.createElement('td');
            cell.colSpan = 6;
            cell.className = 'empty-cell';
            cell.textContent = 'Aún no hay ítems agregados.';
            row.append(cell);
            itemsBody.append(row);
        }
        state.items.forEach((item, index) => {
            const row = document.createElement('tr');
            [String(index + 1), formatScaled(scaledInteger(item.weight_grams, 6), 6, 2), formatScaled(scaledInteger(item.gold_purity, 6), 6), formatScaled(scaledInteger(item.price_per_gram, 6), 6), formatCents(item.subtotalCents)].forEach((value) => {
                const cell = document.createElement('td');
                cell.textContent = value;
                row.append(cell);
            });
            const actions = document.createElement('td');
            actions.className = 'whitespace-nowrap';
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'mr-3 text-orange-700 underline';
            edit.dataset.itemAction = 'edit';
            edit.dataset.itemIndex = String(index);
            edit.textContent = 'Editar';
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'text-rose-700 underline';
            remove.dataset.itemAction = 'delete';
            remove.dataset.itemIndex = String(index);
            remove.textContent = 'Eliminar';
            actions.append(edit, remove);
            row.append(actions);
            itemsBody.append(row);
        });
        updateHiddenItems();
        updateCashReceiptPreview(receiptForm);
    };
    const parseDraft = () => {
        const fields = [
            [itemWeight, 'el peso', 6],
            [itemPurity, 'la ley', 6],
            [itemPrice, 'el precio por gramo', 0],
        ];
        for (const [input, label, scale] of fields) {
            const value = normalizeLocalizedNumber(input.value, scale);
            input.setCustomValidity(value === null || value === '' ? `Ingresa ${label} con un numero valido.` : '');
            if (value === null || value === '') {
                input.reportValidity();
                return null;
            }
        }
        const weight = normalizeLocalizedNumber(itemWeight.value, 6);
        const purity = normalizeLocalizedNumber(itemPurity.value, 6);
        const price = normalizeLocalizedNumber(itemPrice.value, 0);
        if (scaledInteger(weight, 6) <= 0n) {
            itemWeight.setCustomValidity('El peso debe ser mayor que cero.');
            itemWeight.reportValidity();
            return null;
        }
        if (BigInt(price) <= 0n) {
            itemPrice.setCustomValidity('El precio por gramo debe ser mayor que cero.');
            itemPrice.reportValidity();
            return null;
        }
        if (scaledInteger(purity, 6) > 100n * 1_000_000n) {
            itemPurity.setCustomValidity('La ley debe estar entre 0 y 100 por ciento.');
            itemPurity.reportValidity();
            return null;
        }
        const subtotalCents = cashReceiptLineCents(weight, price);
        if (subtotalCents === null || subtotalCents <= 0n) {
            itemWeight.setCustomValidity('El subtotal del ítem debe ser mayor que cero.');
            itemWeight.reportValidity();
            return null;
        }
        return {weight_grams: weight, gold_purity: purity, price_per_gram: price, subtotalCents};
    };
    const saveItem = () => {
        const item = parseDraft();
        if (!item) return false;
        if (state.editingIndex === null) state.items.push(item);
        else state.items[state.editingIndex] = item;
        clearItemDraft();
        renderItems();
        return true;
    };

    addItemButton.addEventListener('click', saveItem);
    itemsBody.addEventListener('click', (event) => {
        const button = event.target.closest('[data-item-action]');
        if (!button) return;
        const index = Number(button.dataset.itemIndex);
        if (button.dataset.itemAction === 'edit') {
            const item = state.items[index];
            state.editingIndex = index;
            itemWeight.value = displayLocalizedNumber(item.weight_grams);
            itemPurity.value = displayLocalizedNumber(item.gold_purity);
            itemPrice.value = displayLocalizedNumber(item.price_per_gram);
            [itemWeight, itemPurity, itemPrice].forEach((input) => previousNumberDisplay.set(input, input.value));
            addItemButton.textContent = 'Guardar cambios del ítem';
            showItemError();
            updateCashReceiptPreview(receiptForm);
            itemWeight.focus();
            return;
        }
        state.items.splice(index, 1);
        if (state.editingIndex === index) clearItemDraft();
        else if (state.editingIndex !== null && state.editingIndex > index) state.editingIndex--;
        renderItems();
    });

    try {
        const initial = JSON.parse(receiptForm.querySelector('[data-initial-items]')?.textContent ?? '[]');
        state.items = Array.isArray(initial) ? initial.filter((item) => item && item.weight_grams && item.gold_purity && item.price_per_gram).map((item) => ({
            weight_grams: canonicalServerNumber(String(item.weight_grams), 6),
            gold_purity: canonicalServerNumber(String(item.gold_purity), 6),
            price_per_gram: (() => {
                const canonical = canonicalServerNumber(String(item.price_per_gram), 6);
                return canonical === null ? null : ((scaledInteger(canonical, 6) + 500_000n) / 1_000_000n).toString();
            })(),
            subtotalCents: cashReceiptLineCents(String(item.weight_grams), String(item.price_per_gram)) ?? 0n,
        })).filter((item) => item.weight_grams !== null && item.gold_purity !== null && item.price_per_gram !== null) : [];
    } catch (_) {
        state.items = [];
    }
    renderItems();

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

    receiptForm.__prepareCashReceiptSubmit = () => {
        if (draftHasValue() && !saveItem()) return false;
        if (state.items.length === 0) {
            showItemError('Agrega al menos un ítem antes de confirmar la compra.');
            itemWeight.focus();
            return false;
        }
        showItemError();
        updateCashReceiptPreview(receiptForm);
        return true;
    };

    const refreshBalance = async (force = false) => {
        if (document.hidden) return false;
        const now = Date.now();
        if (!force && now - (receiptForm.__lastCashBalanceRefresh ?? 0) < 3000) return true;
        receiptForm.__lastCashBalanceRefresh = now;
        try {
            const response = await fetch(receiptForm.dataset.statusUrl, {headers: {'Accept': 'application/json'}, cache: 'no-store'});
            if (!response.ok) return false;
            const status = await response.json();
            if (typeof status.available !== 'string') return false;
            receiptForm.querySelectorAll('[data-cash-available]').forEach((target) => {
                target.textContent = status.available;
            });
            if (cashBalanceError) {
                cashBalanceError.hidden = true;
                cashBalanceError.textContent = '';
            }
            return true;
        } catch (_) {
            return false;
        }
    };
    let balanceCheckPending = false;
    let allowSubmitAfterBalanceCheck = false;
    receiptForm.addEventListener('submit', async (event) => {
        if (allowSubmitAfterBalanceCheck) {
            allowSubmitAfterBalanceCheck = false;
            return;
        }
        event.preventDefault();
        if (balanceCheckPending || !receiptForm.__prepareCashReceiptSubmit()) return;

        balanceCheckPending = true;
        const submitButton = receiptForm.querySelector('[type="submit"]');
        if (submitButton) submitButton.disabled = true;
        const balanceIsCurrent = await refreshBalance(true);
        balanceCheckPending = false;
        if (submitButton) submitButton.disabled = false;
        if (!balanceIsCurrent) {
            if (cashBalanceError) {
                cashBalanceError.textContent = 'No se pudo consultar el saldo vigente. Vuelve a intentarlo antes de confirmar la compra.';
                cashBalanceError.hidden = false;
            }
            return;
        }

        allowSubmitAfterBalanceCheck = true;
        if (event.submitter) receiptForm.requestSubmit(event.submitter);
        else receiptForm.requestSubmit();
    });
    window.setInterval(refreshBalance, 30000);
    window.addEventListener('pageshow', refreshBalance);
    window.addEventListener('focus', refreshBalance);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refreshBalance();
    });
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

    if (form.matches('[data-cash-receipt-form]') && form.__prepareCashReceiptSubmit && !form.__prepareCashReceiptSubmit()) {
        event.preventDefault();
        return;
    }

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
