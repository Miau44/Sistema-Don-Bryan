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

const displayEditableDecimal = (canonical) => {
    const [whole, fraction = ''] = String(canonical ?? '').split('.');
    const significantFraction = fraction.replace(/0+$/, '');
    return displayLocalizedNumber(significantFraction ? `${whole}.${significantFraction}` : whole);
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

const updateCashOpeningObservationRequirement = (openingInput) => {
    const observationsInput = openingInput.form?.querySelector('[name="opening_observations"]');
    if (!observationsInput) return;

    const inheritedCents = openingInput.dataset.inheritedCents ?? '';
    const canonical = normalizeLocalizedNumber(openingInput.value, 0, true);
    let required = openingInput.dataset.observationRequiredWithoutCount === 'true';
    if (inheritedCents !== '') {
        required ||= canonical === null || canonical === '' || BigInt(canonical) * 100n !== BigInt(inheritedCents);
    }

    observationsInput.required = required;
    const observationLabel = observationsInput.labels?.[0];
    const requiredLabel = observationLabel?.querySelector('[data-opening-observation-required]');
    const optionalLabel = observationLabel?.querySelector('[data-opening-observation-optional]');
    if (requiredLabel) requiredLabel.hidden = !required;
    if (optionalLabel) optionalLabel.hidden = required;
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
    const isEditingReceipt = form.dataset.editing === 'true';
    const previouslyPaidCents = isEditingReceipt ? BigInt(form.dataset.paidCents || '0') : 0n;
    const currentAdjustmentCents = isEditingReceipt ? BigInt(form.dataset.adjustmentCents || '0') : 0n;
    const amountAddedInput = form.querySelector('[name="amount_added"]');
    const amountAddedValue = amountAddedInput ? normalizeLocalizedNumber(amountAddedInput.value, 0) : '0';
    const amountAddedCents = isEditingReceipt && amountAddedValue !== null && amountAddedValue !== ''
        ? BigInt(amountAddedValue) * 100n
        : 0n;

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
    const finalSubtotalCents = subtotalCents + currentAdjustmentCents + amountAddedCents;
    const currentAdjustmentPreview = form.querySelector('[data-current-adjustment]');
    const totalAdjustmentPreview = form.querySelector('[data-total-adjustment]');
    if (subtotalPreview) subtotalPreview.textContent = formatCents(finalSubtotalCents);
    if (currentAdjustmentPreview) currentAdjustmentPreview.textContent = formatCents(amountAddedCents);
    if (totalAdjustmentPreview) totalAdjustmentPreview.textContent = formatCents(currentAdjustmentCents + amountAddedCents);
    if (totalItemCount) totalItemCount.textContent = String(itemCount);
    if (totalWeight) totalWeight.textContent = formatScaled(weightScaled, 6, 2);

    if (isEditingReceipt) {
        const originalSubtotalCents = BigInt(form.dataset.originalSubtotalCents || '0');
        const correctionDeltaCents = finalSubtotalCents - originalSubtotalCents;
        const deltaPreview = form.querySelector('[data-receipt-correction-delta]');
        const effectPreview = form.querySelector('[data-cash-correction-effect]');
        const projectedBalancePreview = form.querySelector('[data-cash-correction-balance]');
        const confirmationSection = form.querySelector('[data-financial-confirmation]');
        const confirmationCheckbox = form.querySelector('[data-financial-confirmation-checkbox]');
        const distributionSection = form.querySelector('[data-payment-distribution]');
        const distributionRows = form.querySelector('[data-payment-distribution-rows]');
        const distributionLabel = form.querySelector('[data-distribution-confirmation-label]');
        const distributionCheckbox = form.querySelector('[data-distribution-confirmation-checkbox]');
        const distributionError = form.querySelector('[data-distribution-error]');
        const availableCents = BigInt(form.dataset.cashAvailableCents || '0');

        let savedPayments = [];
        try {
            savedPayments = JSON.parse(form.querySelector('[data-receipt-distribution]')?.textContent ?? '[]');
        } catch (_) {
            savedPayments = [];
        }
        const paymentRows = Array.isArray(savedPayments) ? savedPayments.map((payment) => ({
            id: String(payment.id ?? ''),
            type: String(payment.type ?? ''),
            label: String(payment.label ?? 'Pago'),
            rectifiable: payment.rectifiable === true,
            cents: BigInt(/^\d+$/.test(String(payment.amount_cents ?? '')) ? payment.amount_cents : '0'),
        })) : [];
        const cashCandidates = paymentRows.filter((payment) => payment.rectifiable);
        const historicalAdjustments = paymentRows.filter((payment) => payment.type === 'edit_adjustment');
        const protectedCents = paymentRows.filter((payment) => !payment.rectifiable && payment.type !== 'edit_adjustment')
            .reduce((sum, payment) => sum + payment.cents, 0n);
        const proposed = new Map(cashCandidates.map((payment) => [payment.id, payment.cents]));
        historicalAdjustments.forEach((payment) => proposed.set(payment.id, 0n));
        const targetCashCents = finalSubtotalCents - protectedCents;
        let distributionMessage = '';
        if (targetCashCents < 0n && correctionDeltaCents !== 0n) {
            distributionMessage = 'El total corregido queda por debajo de los pagos protegidos.';
        } else if (cashCandidates.length === 0 && targetCashCents > 0n && correctionDeltaCents !== 0n) {
            distributionMessage = 'No hay un pago de caja disponible para rectificar este importe.';
        } else {
            const currentCashCents = cashCandidates.reduce((sum, payment) => sum + payment.cents, 0n);
            let remainingDelta = targetCashCents - currentCashCents;
            if (remainingDelta > 0n && cashCandidates.length > 0) {
                const last = cashCandidates[cashCandidates.length - 1];
                proposed.set(last.id, proposed.get(last.id) + remainingDelta);
            } else if (remainingDelta < 0n) {
                remainingDelta = -remainingDelta;
                for (let index = cashCandidates.length - 1; index >= 0 && remainingDelta > 0n; index -= 1) {
                    const payment = cashCandidates[index];
                    const reducible = proposed.get(payment.id);
                    const reduction = remainingDelta < reducible ? remainingDelta : reducible;
                    proposed.set(payment.id, proposed.get(payment.id) - reduction);
                    remainingDelta -= reduction;
                }
                if (remainingDelta > 0n) distributionMessage = 'No se pudo distribuir la reducción entre los pagos de caja rectificables.';
            }
        }

        if (distributionRows) {
            distributionRows.replaceChildren();
            paymentRows.forEach((payment) => {
                const row = document.createElement('tr');
                const isHistoricalAdjustment = payment.type === 'edit_adjustment';
                const isRectifiable = payment.rectifiable;
                const amountAfter = proposed.get(payment.id) ?? payment.cents;
                const status = isHistoricalAdjustment ? 'Se conserva en historial a Bs 0' : isRectifiable ? 'Rectificable' : 'Protegido';
                [payment.label, formatCents(payment.cents), formatCents(amountAfter), status].forEach((value) => {
                    const cell = document.createElement('td');
                    cell.textContent = value;
                    row.append(cell);
                });
                distributionRows.append(row);
            });
        }
        const requiresDistributionConfirmation = correctionDeltaCents !== 0n && paymentRows.length > 1;
        const planSignature = `${finalSubtotalCents}:${paymentRows.map((payment) => `${payment.id}=${proposed.get(payment.id) ?? payment.cents}`).join(',')}`;
        if (form.dataset.lastDistributionPlan !== undefined && form.dataset.lastDistributionPlan !== planSignature) {
            if (confirmationCheckbox) confirmationCheckbox.checked = false;
            if (distributionCheckbox) distributionCheckbox.checked = false;
        }
        form.dataset.lastDistributionPlan = planSignature;

        if (deltaPreview) deltaPreview.textContent = `${correctionDeltaCents > 0n ? '+' : ''}${formatCents(correctionDeltaCents)}`;
        if (effectPreview) {
            effectPreview.textContent = correctionDeltaCents > 0n
                ? `Disminuye Bs ${formatCents(correctionDeltaCents)}`
                : correctionDeltaCents < 0n
                    ? `Aumenta Bs ${formatCents(-correctionDeltaCents)}`
                    : 'Sin cambio';
        }
        if (projectedBalancePreview) projectedBalancePreview.textContent = formatCents(availableCents - correctionDeltaCents);
        if (confirmationSection) confirmationSection.hidden = correctionDeltaCents === 0n;
        if (confirmationCheckbox) {
            confirmationCheckbox.required = correctionDeltaCents !== 0n;
            if (correctionDeltaCents === 0n) confirmationCheckbox.checked = false;
        }
        if (distributionSection) distributionSection.hidden = correctionDeltaCents === 0n || paymentRows.length <= 1;
        if (distributionLabel) distributionLabel.hidden = !requiresDistributionConfirmation;
        if (distributionCheckbox) {
            distributionCheckbox.required = requiresDistributionConfirmation;
            if (!requiresDistributionConfirmation) distributionCheckbox.checked = false;
        }
        if (distributionError) {
            distributionError.hidden = distributionMessage === '' || correctionDeltaCents === 0n;
            distributionError.textContent = distributionMessage;
        }

        return;
    }

    const paymentValue = initialPayment ? normalizeLocalizedNumber(initialPayment.value, 0) : '';
    const remainingBeforePayment = isEditingReceipt && finalSubtotalCents > previouslyPaidCents
        ? finalSubtotalCents - previouslyPaidCents
        : isEditingReceipt ? 0n : subtotalCents;
    const paymentCents = paymentOption === 'full'
        ? remainingBeforePayment
        : paymentOption === 'partial' && paymentValue !== null && paymentValue !== ''
            ? BigInt(paymentValue) * 100n
            : 0n;
    const exceedsSubtotal = paymentOption === 'partial' && paymentValue !== null && paymentCents > remainingBeforePayment;
    const invalidPayment = paymentOption === 'partial' && (paymentValue === null || paymentValue === '' || paymentCents === 0n);
    if (initialPreview) initialPreview.textContent = formatCents(paymentCents);
    if (remainingPreview) remainingPreview.textContent = formatCents(remainingBeforePayment > paymentCents ? remainingBeforePayment - paymentCents : 0n);

    const message = invalidPayment
        ? 'Escribe cuánto dinero entregarás al cliente para registrar el pago parcial.'
        : exceedsSubtotal
            ? 'El dinero entregado no puede superar el saldo pendiente.'
            : '';
    if (initialPayment) initialPayment.setCustomValidity(message);
    if (paymentOptionHint) paymentOptionHint.hidden = paymentOption !== '';
    if (paymentError) {
        paymentError.textContent = message;
        paymentError.hidden = message === '';
    }

};

document.querySelectorAll('[data-format-number]').forEach(initializeNumberInput);
document.querySelectorAll('[data-cash-opening-amount]').forEach(updateCashOpeningObservationRequirement);

const receiptForm = document.querySelector('[data-cash-receipt-form]');
if (receiptForm) {
    const itemWeight = receiptForm.querySelector('#weight');
    const itemPurity = receiptForm.querySelector('#purity');
    const itemPrice = receiptForm.querySelector('#price');
    const itemMaterial = receiptForm.querySelector('#material');
    const itemsBody = receiptForm.querySelector('[data-cash-receipt-items]');
    const itemInputs = receiptForm.querySelector('[data-cash-receipt-item-inputs]');
    const itemError = receiptForm.querySelector('[data-item-error]');
    const cashBalanceError = receiptForm.closest('.form-card')?.querySelector('[data-cash-balance-error]');
    const addItemButton = receiptForm.querySelector('[data-add-receipt-item]');
    const clientPickerSection = receiptForm.querySelector('[data-client-picker]');
    const clientSelectionError = receiptForm.querySelector('[data-client-selection-error]');
    const registeredClientFields = clientPickerSection?.querySelectorAll('[data-client-id], [data-client-name]') ?? [];
    const occasionalCustomerSection = receiptForm.querySelector('[data-occasional-customer]');
    const occasionalCustomerName = receiptForm.querySelector('[data-occasional-name]');
    const customerModeRadios = receiptForm.querySelectorAll('[name="customer_mode"]');
    const isOccasionalPurchase = () => receiptForm.dataset.anonymousCustomer === 'true'
        || receiptForm.querySelector('[name="customer_mode"]:checked')?.value === 'occasional'
        || receiptForm.querySelector('[name="customer_mode"]')?.value === 'occasional';
    const updateCustomerMode = () => {
        const occasional = isOccasionalPurchase();
        const showOccasionalCustomer = occasional && receiptForm.dataset.editing !== 'true';
        if (clientPickerSection) clientPickerSection.hidden = occasional;
        registeredClientFields.forEach((field) => { field.disabled = occasional; });
        if (occasionalCustomerSection) occasionalCustomerSection.hidden = !showOccasionalCustomer;
        if (occasionalCustomerName) {
            occasionalCustomerName.disabled = !showOccasionalCustomer;
            occasionalCustomerName.required = showOccasionalCustomer;
        }
        if (occasional && clientSelectionError) clientSelectionError.hidden = true;
    };
    customerModeRadios.forEach((radio) => radio.addEventListener('change', updateCustomerMode));
    updateCustomerMode();
    const state = {items: [], editingIndex: null};
    receiptForm.__cashReceiptItems = state;

    const showItemError = (message = '') => {
        if (!itemError) return;
        itemError.textContent = message;
        itemError.hidden = message === '';
    };
    const draftHasValue = () => [itemWeight, itemPurity, itemPrice].some((input) => input && input.value.trim() !== '') || (itemMaterial?.value ?? '') !== '';
    const clearItemDraft = () => {
        [itemWeight, itemPurity, itemPrice].forEach((input) => {
            input.value = '';
            input.setCustomValidity('');
            previousNumberDisplay.set(input, '');
        });
        itemMaterial.value = '';
        state.editingIndex = null;
        addItemButton.textContent = 'Guardar barra y agregar otra';
        showItemError();
        updateCashReceiptPreview(receiptForm);
        itemWeight.focus();
    };
    const updateHiddenItems = () => {
        itemInputs.replaceChildren();
        state.items.forEach((item, index) => {
            Object.entries({material: item.material, weight_grams: item.weight_grams, gold_purity: item.gold_purity, price_per_gram: item.price_per_gram}).forEach(([key, value]) => {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = `items[${index}][${key}]`;
                hidden.value = value;
                itemInputs.append(hidden);
            });
        });
    };
    const renderItems = () => {
        if (!itemsBody) {
            updateCashReceiptPreview(receiptForm);
            return;
        }
        itemsBody.replaceChildren();
        if (state.items.length === 0) {
            const row = document.createElement('tr');
            row.dataset.emptyItems = '';
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.className = 'empty-cell';
            cell.dataset.emptyCell = '';
            cell.textContent = 'Aún no hay barras agregadas.';
            row.append(cell);
            itemsBody.append(row);
        }
        state.items.forEach((item, index) => {
            const row = document.createElement('tr');
            const columns = [
                ['Barra', String(index + 1)],
                ['Material', item.material ? (itemMaterial.querySelector(`option[value="${item.material}"]`)?.textContent ?? item.material) : 'No registrado'],
                ['Peso (g)', formatScaled(scaledInteger(item.weight_grams, 6), 6, 2)],
                ['Ley (%)', formatScaled(scaledInteger(item.gold_purity, 6), 6)],
                ['Precio por gramo (Bs)', formatScaled(scaledInteger(item.price_per_gram, 6), 6)],
                ['Subtotal (Bs)', formatCents(item.subtotalCents)],
            ];
            columns.forEach(([label, value]) => {
                const cell = document.createElement('td');
                cell.dataset.label = label;
                cell.textContent = value;
                row.append(cell);
            });
            const actions = document.createElement('td');
            actions.className = 'item-actions';
            actions.dataset.label = 'Acciones';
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
        const material = itemMaterial.value;
        const existingUnknownMaterial = state.editingIndex !== null
            && !state.items[state.editingIndex]?.material
            && material === '';
        if (!material && !existingUnknownMaterial) {
            itemMaterial.setCustomValidity('Selecciona el tipo de material.');
            itemMaterial.reportValidity();
            return null;
        }
        itemMaterial.setCustomValidity('');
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
            itemWeight.setCustomValidity('El subtotal de la barra debe ser mayor que cero.');
            itemWeight.reportValidity();
            return null;
        }
        return {material, weight_grams: weight, gold_purity: purity, price_per_gram: price, subtotalCents};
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

    addItemButton?.addEventListener('click', saveItem);
    itemsBody?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-item-action]');
        if (!button) return;
        const index = Number(button.dataset.itemIndex);
        if (button.dataset.itemAction === 'edit') {
            const item = state.items[index];
            state.editingIndex = index;
            itemWeight.value = displayEditableDecimal(item.weight_grams);
            itemPurity.value = displayEditableDecimal(item.gold_purity);
            itemPrice.value = displayEditableDecimal(item.price_per_gram);
            itemMaterial.value = item.material;
            [itemWeight, itemPurity, itemPrice].forEach((input) => previousNumberDisplay.set(input, input.value));
            addItemButton.textContent = 'Guardar cambios de la barra';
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
        state.items = Array.isArray(initial) ? initial.filter((item) => item && item.weight_grams && item.gold_purity && item.price_per_gram).map((item) => {
            const weight = canonicalServerNumber(String(item.weight_grams), 6);
            const purity = canonicalServerNumber(String(item.gold_purity), 6);
            const price = canonicalServerNumber(String(item.price_per_gram), 6);
            const savedSubtotal = canonicalServerNumber(String(item.subtotal ?? ''), 2);
            const subtotalCents = savedSubtotal === null || savedSubtotal === ''
                ? (weight !== null && price !== null ? cashReceiptLineCents(weight, price) : null)
                : scaledInteger(savedSubtotal, 2);
            return {
                weight_grams: weight,
                gold_purity: purity,
                price_per_gram: price === null ? null : ((scaledInteger(price, 6) + 500_000n) / 1_000_000n).toString(),
                material: item.material ?? '',
                subtotalCents: subtotalCents ?? 0n,
            };
        }).filter((item) => item.weight_grams !== null && item.gold_purity !== null && item.price_per_gram !== null) : [];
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
        const clientId = receiptForm.querySelector('[name="client_id"]');
        const clientError = receiptForm.querySelector('[data-client-selection-error]');
        if (!clientId?.value && !isOccasionalPurchase()) {
            if (clientError) clientError.hidden = false;
            receiptForm.querySelector('[data-client-search]')?.focus();
            return false;
        }
        if (clientError) clientError.hidden = true;
        if (draftHasValue() && !saveItem()) return false;
        if (state.items.length === 0) {
            showItemError('Agrega al menos una barra antes de confirmar la compra.');
            itemWeight?.focus();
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
            if (typeof status.available_cents === 'string' && /^-?\d+$/.test(status.available_cents)) {
                receiptForm.dataset.cashAvailableCents = status.available_cents;
            }
            receiptForm.querySelectorAll('[data-cash-available]').forEach((target) => {
                target.textContent = status.available;
            });
            updateCashReceiptPreview(receiptForm);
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
    if (input.matches('[data-cash-opening-amount]')) {
        updateCashOpeningObservationRequirement(input);
    }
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

const clientPicker = document.querySelector('[data-client-picker]');
if (clientPicker) {
    const searchInput = clientPicker.querySelector('[data-client-search]');
    const resultList = clientPicker.querySelector('[data-client-results]');
    const selectedCard = clientPicker.querySelector('[data-selected-client-card]');
    const clientIdInput = clientPicker.querySelector('[data-client-id]');
    const clientNameInput = clientPicker.querySelector('[data-client-name]');
    const selectionError = clientPicker.querySelector('[data-client-selection-error]');
    const showClientDetails = clientPicker.dataset.showClientDetails === 'true';
    let searchTimer = null;
    let searchAbort = null;

    const clientDetail = (client) => showClientDetails ? [client.ci ? 'CI: ' + client.ci : 'Sin CI', client.phone ? 'Celular: ' + client.phone : '', client.origin, client.activity].filter(Boolean).join(' ' + String.fromCharCode(183) + ' ') : '';
    const clearResults = (message) => {
        resultList.replaceChildren();
        const item = document.createElement('li');
        item.className = 'text-sm text-stone-500';
        item.textContent = message;
        resultList.append(item);
    };
    const selectClient = (client) => {
        clientIdInput.value = String(client.id);
        clientNameInput.value = client.full_name;
        selectedCard.replaceChildren();
        const kicker = document.createElement('p');
        kicker.className = 'selected-client-kicker';
        kicker.textContent = 'CLIENTE SELECCIONADO';
        const title = document.createElement('h3');
        title.className = 'selected-client-name';
        title.textContent = client.full_name;
        const details = document.createElement('div');
        details.className = 'selected-client-details';
        const appendDetail = (label, value) => {
            const detail = document.createElement('span');
            const strong = document.createElement('strong');
            strong.textContent = `${label}: `;
            detail.append(strong, document.createTextNode(value));
            details.append(detail);
        };
        if (showClientDetails) {
            appendDetail('CI', client.ci || 'Sin CI');
            appendDetail('Celular', client.phone || 'No registrado');
            appendDetail('Ubicación del cliente', client.origin || 'No registrada');
        }
        const actions = document.createElement('div');
        actions.className = 'selected-client-actions';
        const change = document.createElement('button');
        change.type = 'button';
        change.className = 'text-sm font-semibold text-emerald-900 underline underline-offset-2';
        change.textContent = 'Cambiar cliente';
        change.addEventListener('click', () => {
            searchInput.focus();
            searchInput.select();
        });
        const clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'text-sm font-semibold text-emerald-900 underline underline-offset-2';
        clear.textContent = 'Quitar selección';
        clear.addEventListener('click', clearSelection);
        actions.append(change, clear);
        selectedCard.append(kicker, title);
        if (showClientDetails) selectedCard.append(details);
        selectedCard.append(actions);
        selectedCard.hidden = false;
        if (selectionError) selectionError.hidden = true;
        resultList.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
            checkbox.checked = Number(checkbox.value) === Number(client.id);
        });
    };
    const clearSelection = () => {
        clientIdInput.value = '';
        clientNameInput.value = '';
        selectedCard.hidden = true;
        selectedCard.replaceChildren();
        resultList.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
            checkbox.checked = false;
        });
    };
    clientPicker.__selectClient = selectClient;
    clientPicker.__clearClientSelection = clearSelection;
    const renderResults = (clients) => {
        resultList.replaceChildren();
        if (clients.length === 0) {
            clearResults('No hay clientes activos que coincidan. Puedes registrar uno nuevo.');
            return;
        }
        clients.forEach((client) => {
            const item = document.createElement('li');
            const label = document.createElement('label');
            label.className = 'flex cursor-pointer items-start gap-3 rounded-lg border border-stone-200 p-3 hover:border-orange-300';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.value = String(client.id);
            checkbox.checked = Number(clientIdInput.value) === Number(client.id);
            checkbox.className = 'mt-1 accent-orange-600';
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) selectClient(client);
                else if (Number(clientIdInput.value) === Number(client.id)) clearSelection();
                resultList.querySelectorAll('input[type="checkbox"]').forEach((other) => {
                    if (other !== checkbox) other.checked = false;
                });
            });
            const content = document.createElement('span');
            const name = document.createElement('strong');
            name.className = 'block text-sm text-stone-900';
            name.textContent = client.full_name;
            const detail = document.createElement('span');
            detail.className = 'mt-1 block text-xs text-stone-600';
            detail.textContent = clientDetail(client);
            content.append(name);
            if (showClientDetails) content.append(detail);
            label.append(checkbox, content);
            item.append(label);
            resultList.append(item);
        });
    };
    const searchClients = async () => {
        const query = searchInput.value.trim();
        if (query.length < 2) {
            clearResults('Escribe al menos dos caracteres para buscar.');
            return;
        }
        searchAbort?.abort();
        searchAbort = new AbortController();
        const url = new URL(clientPicker.dataset.searchUrl, window.location.origin);
        url.searchParams.set('q', query);
        url.searchParams.set('cash_session_id', clientPicker.dataset.sessionId);
        clearResults('Buscando clientes…');
        try {
            const response = await fetch(url, {headers: {'Accept': 'application/json'}, signal: searchAbort.signal});
            if (!response.ok) throw new Error('No se pudo consultar clientes. Intenta otra vez.');
            const data = await response.json();
            renderResults(data.results ?? []);
        } catch (error) {
            if (error.name !== 'AbortError') clearResults(error.message || 'No se pudo consultar clientes.');
        }
    };
    searchInput.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(searchClients, 250);
    });

    try {
        const selected = JSON.parse(clientPicker.querySelector('[data-selected-client]')?.textContent ?? 'null');
        if (selected) selectClient(selected);
    } catch (_) {}
}

const newClientDialog = document.querySelector('[data-new-client-dialog]');
const newClientForm = document.querySelector('[data-new-client-form]');
if (newClientDialog && newClientForm && clientPicker) {
    const errorTarget = newClientForm.querySelector('[data-new-client-error]');
    const showError = (message) => {
        errorTarget.textContent = message;
        errorTarget.hidden = !message;
    };
    const closeModal = () => newClientDialog.close();
    document.querySelector('[data-open-client-modal]')?.addEventListener('click', () => {
        showError('');
        newClientDialog.showModal();
        newClientForm.querySelector('[name="given_names"]')?.focus();
    });
    newClientDialog.querySelectorAll('[data-close-client-modal]').forEach((button) => button.addEventListener('click', closeModal));
    newClientForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        showError('');
        const submit = newClientForm.querySelector('[type="submit"]');
        submit.disabled = true;
        const payload = new FormData(newClientForm);
        payload.set('cash_session_id', newClientForm.dataset.sessionId);
        try {
            const response = await fetch(newClientForm.dataset.storeUrl, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? ''},
                body: payload,
            });
            const data = await response.json();
            if (response.status === 201 && data.client) {
                clientPicker.__selectClient(data.client);
                const pickerSearch = clientPicker.querySelector('[data-client-search]');
                pickerSearch.value = '';
                pickerSearch.dispatchEvent(new Event('input', {bubbles: true}));
                newClientForm.reset();
                closeModal();
                return;
            }
            showError(data.message || Object.values(data.errors ?? {}).flat().join(' ') || 'No se pudo guardar el cliente.');
            if (data.existing_client) {
                const existingButton = document.createElement('button');
                existingButton.type = 'button';
                existingButton.className = 'mt-2 block font-semibold underline';
                existingButton.textContent = 'Seleccionar cliente existente: ' + data.existing_client.full_name + (data.existing_client.ci ? ' ' + String.fromCharCode(183) + ' CI ' + data.existing_client.ci : '');
                existingButton.addEventListener('click', () => {
                    clientPicker.__selectClient(data.existing_client);
                    newClientForm.reset();
                    closeModal();
                });
                errorTarget.append(existingButton);
            }
        } catch (_) {
            showError('No se pudo guardar el cliente por un problema de conexión. Vuelve a intentarlo.');
        } finally {
            submit.disabled = false;
        }
    });
}

const operationalResetDialog = document.querySelector('[data-operational-reset-dialog]');
const operationalResetForm = operationalResetDialog?.querySelector('[data-operational-reset-form]');
if (operationalResetDialog && operationalResetForm) {
    const closeResetDialog = () => operationalResetDialog.close();
    document.querySelector('[data-open-operational-reset-modal]')?.addEventListener('click', () => {
        operationalResetDialog.showModal();
        operationalResetForm.querySelector('[name="password"]')?.focus();
    });
    operationalResetDialog.querySelectorAll('[data-close-operational-reset-modal]').forEach((button) => {
        button.addEventListener('click', closeResetDialog);
    });
    operationalResetDialog.addEventListener('click', (event) => {
        if (event.target === operationalResetDialog) closeResetDialog();
    });
    if (operationalResetForm.dataset.openOnLoad === 'true') {
        operationalResetDialog.showModal();
        operationalResetForm.querySelector('[name="confirmation"]')?.focus();
    }
}
