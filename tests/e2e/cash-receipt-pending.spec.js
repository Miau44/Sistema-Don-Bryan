import { mkdirSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { createAndSelectClient } from './client-helpers.js';

const mysql = (...args) => {
    const result = spawnSync('php', ['tests/e2e/mysql-support.php', ...args], {
        env: process.env,
        encoding: 'utf8',
    });
    if (result.error) throw result.error;
    if (result.status !== 0) throw new Error(`Consulta MySQL fallida: ${result.stderr || result.stdout}`);

    return JSON.parse(result.stdout);
};

const login = async (page, email) => {
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill(email);
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);
};

const captureTenColumnReport = async (page, path) => {
    await page.evaluate(() => {
        const main = document.querySelector('main');
        const table = document.querySelector('.cash-movement-table');
        const wrapper = table?.parentElement;
        if (main) {
            main.style.maxWidth = 'none';
            main.style.width = 'max-content';
            main.style.marginLeft = '0';
            main.style.marginRight = '0';
        }
        if (wrapper && table) {
            wrapper.style.width = 'max-content';
            wrapper.style.overflow = 'visible';
            table.style.width = '1450px';
            table.style.minWidth = '1450px';
        }
    });
    await page.locator('.cash-movement-table').screenshot({ path });
};

test('compra pendiente, movimientos manuales y abono único funcionan en navegador con MySQL', async ({ page, browser }) => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);

    const workerThree = 'trabajador03@demo.local';
    const workerTwo = 'trabajador02@demo.local';
    const customer = 'Cliente Browser Pending';
    await page.setViewportSize({ width: 1800, height: 1100 });
    const managerPage = await browser.newPage();
    const sourcePage = await browser.newPage();

    await login(page, workerThree);
    await page.goto('/jornadas');
    const openingForm = page.locator('form[action$="/jornadas"]').first();
    await openingForm.locator('[name="opening_amount"]').fill('20000');
    await openingForm.getByRole('button', { name: 'Confirmar saldo y abrir' }).click();
    await expect(page).toHaveURL(/\/jornadas\/\d+$/);
    const sessionId = Number(page.url().match(/\/jornadas\/(\d+)$/)[1]);

    await page.goto(`/jornadas/${sessionId}/recibos/nuevo`);
    const purchaseForm = page.locator('[data-cash-receipt-form]');
    await createAndSelectClient(page, purchaseForm, customer);
    await purchaseForm.locator('#material').selectOption('pepa');
    await purchaseForm.locator('#weight').fill('1');
    await purchaseForm.locator('#price').fill('35733');
    await purchaseForm.locator('#purity').fill('91,6');
    await purchaseForm.locator('[name="payment_option"][value="partial"]').check();
    await purchaseForm.locator('#initial-payment').fill('20000');
    await expect(purchaseForm.locator('#subtotal-preview')).toHaveText('35.733,00');
    await expect(purchaseForm.locator('#initial-preview')).toHaveText('20.000,00');
    await expect(purchaseForm.locator('#remaining-preview')).toHaveText('15.733,00');
    const receiptKey = await purchaseForm.locator('[name="idempotency_key"]').inputValue();
    await purchaseForm.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    await expect(page.locator('body')).toContainText('Subtotal');
    await expect(page.locator('body')).toContainText('Bs 35.733,00');
    await expect(page.locator('body')).toContainText('Bs 20.000,00');
    await expect(page.locator('body')).toContainText('Bs 15.733,00');
    await expect(page.locator('body')).toContainText('Pendiente');
    const receiptUrl = page.url();
    const receiptHeading = await page.getByRole('heading', { name: /^Recibo / }).innerText();
    const receiptCode = receiptHeading.replace(/^Recibo\s+/, '').trim();
    expect(receiptCode).toMatch(/^RE-\d{4}-\d{5}$/);
    await page.goto(receiptUrl + '/imprimir');
    await expect(page.locator('.slip')).toHaveCount(2);
    await expect(page.locator('.slip').nth(0)).toContainText('RECIBO');
    await expect(page.locator('.slip').nth(0)).not.toContainText(receiptCode);
    await expect(page.locator('.slip').nth(1)).toContainText(receiptCode);
    await expect(page.locator('.items thead').first()).toContainText('ONZA');
    await expect(page.locator('.summary').first()).toContainText('ANTICIPO:');
    await expect(page.locator('.summary').first()).toContainText('20.000,00');
    await expect(page.locator('.summary').first()).toContainText('15.733,00');
    await expect(page.locator('.summary').first()).not.toContainText('SALDO PENDIENTE:');
    mkdirSync('storage/app/testing', { recursive: true });
    await page.setViewportSize({ width: 480, height: 900 });
    await page.screenshot({ path: 'storage/app/testing/recibo-termico-dos-copias.png', fullPage: true });
    await page.locator('.slip').nth(0).screenshot({ path: 'storage/app/testing/recibo-termico-copia-cliente.png' });
    await page.locator('.slip').nth(1).screenshot({ path: 'storage/app/testing/recibo-termico-copia-registro.png' });
    await page.setViewportSize({ width: 1800, height: 1100 });
    await page.goto(receiptUrl);

    const savedBeforeTransfer = mysql('receipt', database, receiptKey);
    expect(savedBeforeTransfer.subtotal).toBe('35733.00');
    expect(savedBeforeTransfer.cancelled_total).toBe('20000.00');
    expect(savedBeforeTransfer.initial_payment_amount).toBe('20000.00');
    expect(savedBeforeTransfer.remaining_amount).toBe('15733.00');
    expect(savedBeforeTransfer.payment_count).toBe(1);
    expect(mysql('payment-total', database, receiptKey)).toEqual({ paid_total: '20000.00', payment_count: 1 });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    await page.goto(`/jornadas/${sessionId}`);
    const dashboard = page.locator('[data-cash-dashboard]');
    await expect(dashboard).toContainText('Dinero disponible según caja');
    await expect(dashboard).toContainText('0,00');
    await expect(dashboard).toContainText('Dinero que debemos a clientes');
    await expect(dashboard).toContainText('15.733,00');
    await expect(dashboard).toContainText('Dinero que falta conseguir');
    await expect(dashboard).toContainText('Total comprado hoy');
    await expect(dashboard).not.toContainText('Si pagamos todo lo pendiente');
    await expect(dashboard).not.toContainText('Falta dinero para terminar de pagar las compras');
    await expect(page.locator('body')).not.toContainText('Dinero solicitado a Gerencia');
    await expect(page.locator('body')).not.toContainText('Solicitar dinero a Gerencia');
    mkdirSync('storage/app/testing', { recursive: true });
    await page.screenshot({ path: 'storage/app/testing/caja-pendiente-35733.png', fullPage: true });
    await page.screenshot({ path: 'storage/app/testing/reporte-diario-sin-solicitudes-gerencia.png', fullPage: true });

    await login(managerPage, 'admin@demo.local');
    await managerPage.goto('/gerencia/pendientes');
    await expect(managerPage.locator('body')).toContainText(customer);
    await expect(managerPage.locator('body')).not.toContainText('Solicitudes a Gerencia');
    await expect(managerPage.locator('body')).toContainText('15.733,00');
    const workerBranch = mysql('session-user', database, workerThree);
    await managerPage.goto(`/gerencia/pendientes?branch_id=${workerBranch.branch_id}&customer=${encodeURIComponent(customer)}`);
    await expect(managerPage.locator('body')).toContainText(customer);
    
    const branchTwo = mysql('branch', database, 'SUC-02');
    const sourceSession = mysql('session-user', database, workerTwo);
    const sourceBalanceBefore = mysql('balance', database, String(sourceSession.id)).balance;
    const sourceMovementCountBefore = mysql('movement-count', database, String(sourceSession.id)).movement_count;
    await page.goto(`/jornadas/${sessionId}`);
    const receiveForm = page.locator('[data-cash-movement-form]');
    await expect(receiveForm.locator('[name="movement_type"] option[value="income"]')).toHaveText('Ingreso');
    await expect(receiveForm.locator('[name="movement_type"] option[value="expense"]')).toHaveText('Egreso');
    await expect(receiveForm.locator('[name="movement_type"] option')).toHaveCount(3);
    await receiveForm.locator('[name="movement_type"]').selectOption('income');
    await expect(receiveForm.locator('[name="movement_reason"] option')).toHaveCount(3);
    await receiveForm.locator('[name="movement_reason"]').selectOption('branch_receive');
    await receiveForm.locator('[name="counterparty_selection"]').selectOption({ label: 'Sonia' });
    const branchSelect = receiveForm.locator('[name="counterparty_branch_id"]');
    await expect(branchSelect).toBeVisible();
    await expect(branchSelect).toBeEnabled();
    await expect(branchSelect).toHaveAttribute('required', '');
    await expect(receiveForm.locator('[data-branch-label]')).toHaveText('Sucursal de donde recibiste dinero');
    await expect(branchSelect.locator('option')).toHaveCount(6);
    await expect(branchSelect).not.toContainText(workerBranch.branch_name);
    await expect(branchSelect).toContainText(branchTwo.name);
    await branchSelect.selectOption({ label: branchTwo.name });
    await receiveForm.locator('[name="amount"]').fill('15733');
    await receiveForm.locator('[name="concept"]').fill('Reposicion recibida para compra pendiente');
    const manualMovementKey = await receiveForm.locator('[name="idempotency_key"]').inputValue();
    const manualMovementAction = await receiveForm.getAttribute('action');
    const manualMovementCsrf = await receiveForm.locator('[name="_token"]').inputValue();
    const soniaId = await receiveForm.locator('[name="counterparty_selection"]').inputValue();
    mkdirSync('storage/app/testing', { recursive: true });
    await receiveForm.screenshot({ path: 'storage/app/testing/formulario-movimiento-simplificado.png' });
    await receiveForm.getByRole('button', { name: 'Guardar movimiento' }).click();
    await expect(page.locator('.cash-movement-table')).toContainText('Dinero recibido de otra sucursal');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('15733.00');
    expect(mysql('balance', database, String(sourceSession.id)).balance).toBe(sourceBalanceBefore);
    expect(mysql('movement-count', database, String(sourceSession.id)).movement_count).toBe(sourceMovementCountBefore);
    expect(mysql('cash-movement', database, manualMovementKey)).toMatchObject({
        direction: 'income',
        amount: '15733.00',
        movement_reason: 'branch_receive',
        counterparty_name: 'Sonia',
        received_branch_name: branchTwo.name,
        source_type: 'manual',
    });
    const repeatedManualMovement = await page.evaluate(async ({ action, csrf, key, workerId, branchId }) => {
        const body = new URLSearchParams({
            _token: csrf,
            movement_type: 'income',
            movement_reason: 'branch_receive',
            amount: '15733.00',
            counterparty_selection: workerId,
            counterparty_branch_id: branchId,
            concept: 'Reposicion recibida para compra pendiente',
            idempotency_key: key,
        });
        const response = await fetch(action, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf },
            body,
        });
        return response.status;
    }, {
        action: manualMovementAction,
        csrf: manualMovementCsrf,
        key: manualMovementKey,
        workerId: soniaId,
        branchId: String(branchTwo.id),
    });
    expect(repeatedManualMovement).toBe(200);
    expect(mysql('balance', database, String(sessionId)).balance).toBe('15733.00');
    expect(mysql('movement-count', database, String(sessionId)).manual_count).toBe('1');
    await captureTenColumnReport(page, 'storage/app/testing/reporte-diario-diez-columnas.png');
    await managerPage.goto('/gerencia/traslados');
    await expect(managerPage.locator('body')).toContainText('Traslados manuales sin contraparte coincidente');
    await expect(managerPage.locator('body')).toContainText('Oficina Garita 1');
    await expect(managerPage.locator('body')).toContainText('Oficina Garita 2');
    await expect(managerPage.locator('body')).not.toContainText('Confirmar ambas puntas');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('15733.00');
    const stillPendingAfterTransfer = mysql('receipt', database, receiptKey);
    expect(stillPendingAfterTransfer.cancelled_total).toBe('20000.00');
    expect(stillPendingAfterTransfer.remaining_amount).toBe('15733.00');
    expect(stillPendingAfterTransfer.payment_count).toBe(1);
    expect(mysql('payment-total', database, receiptKey)).toEqual({ paid_total: '20000.00', payment_count: 1 });

    const receiptId = Number(savedBeforeTransfer.id);
    await page.goto(`/jornadas/${sessionId}/recibos/${receiptId}`);
    const installmentForm = page.locator('form[action$="/abonos"]');
    await installmentForm.locator('[name="amount"]').fill('15733');
    const installmentKey = await installmentForm.locator('[name="idempotency_key"]').inputValue();
    const installmentAction = await installmentForm.getAttribute('action');
    const csrfToken = await installmentForm.locator('[name="_token"]').inputValue();
    await installmentForm.getByRole('button', { name: 'Registrar pago' }).click();
    await expect(page.locator('body')).toContainText('Pagado');
    await expect(page.locator('body')).toContainText('Falta pagar');
    await expect(page.locator('body')).toContainText('Bs 0,00');

    const repeatedPayment = await page.evaluate(async ({ action, csrf, key }) => {
        const body = new URLSearchParams({ _token: csrf, amount: '15733.00', idempotency_key: key });
        const response = await fetch(action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf },
            body,
        });

        return { status: response.status, url: response.url };
    }, { action: installmentAction, csrf: csrfToken, key: installmentKey });
    expect(repeatedPayment.status).toBe(200);
    expect(repeatedPayment.url).toContain(`/jornadas/${sessionId}/recibos/${receiptId}`);

    const savedAfterPayment = mysql('receipt', database, receiptKey);
    expect(savedAfterPayment.cancelled_total).toBe('35733.00');
    expect(savedAfterPayment.remaining_amount).toBe('0.00');
    expect(savedAfterPayment.payment_count).toBe(2);
    expect(savedAfterPayment.receipt_movement_count).toBe(1);
    expect(savedAfterPayment.receipt_payment_movement_count).toBe(1);
    expect(mysql('payment-total', database, receiptKey)).toEqual({ paid_total: '35733.00', payment_count: 2 });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    const secondPendingCustomer = 'Cliente con abono posterior';
    await page.goto('/jornadas/' + sessionId + '/recibos/nuevo');
    const secondPurchaseForm = page.locator('[data-cash-receipt-form]');
    await createAndSelectClient(page, secondPurchaseForm, secondPendingCustomer);
    await secondPurchaseForm.locator('#material').selectOption('pepa');
    await secondPurchaseForm.locator('#weight').fill('1');
    await secondPurchaseForm.locator('#price').fill('2000');
    await secondPurchaseForm.locator('#purity').fill('91,6');
    await secondPurchaseForm.locator('[name="payment_option"][value="none"]').check();
    const secondReceiptKey = await secondPurchaseForm.locator('[name="idempotency_key"]').inputValue();
    await secondPurchaseForm.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    const secondPendingReceipt = mysql('receipt', database, secondReceiptKey);
    const secondReceiptId = Number(secondPendingReceipt.id);
    expect(secondPendingReceipt.subtotal).toBe('2000.00');
    expect(secondPendingReceipt.remaining_amount).toBe('2000.00');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    await page.goto('/jornadas/' + sessionId);
    await expect(page.locator('body')).not.toContainText('Dinero solicitado a Gerencia');
    await expect(page.locator('body')).not.toContainText('Solicitar dinero a Gerencia');
    const ordinaryIncomeForm = page.locator('[data-cash-movement-form]');
    await ordinaryIncomeForm.locator('[name="movement_type"]').selectOption('income');
    await ordinaryIncomeForm.locator('[name="movement_reason"]').selectOption('external_person');
    await expect(ordinaryIncomeForm.locator('[name="counterparty_branch_id"]')).toBeDisabled();
    await ordinaryIncomeForm.locator('[name="counterparty_selection"]').selectOption('other');
    await ordinaryIncomeForm.locator('[name="other_person_name"]').fill('Don Bryan');
    await ordinaryIncomeForm.locator('[name="amount"]').fill('2000');
    await ordinaryIncomeForm.locator('[name="concept"]').fill('Dinero recibido físicamente');
    const ordinaryIncomeKey = await ordinaryIncomeForm.locator('[name="idempotency_key"]').inputValue();
    await ordinaryIncomeForm.getByRole('button', { name: 'Guardar movimiento' }).click();
    await expect(page.getByRole('status')).toContainText('saldo de esta caja se actualizó');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('2000.00');
    expect(mysql('cash-movement', database, ordinaryIncomeKey)).toMatchObject({
        direction: 'income',
        amount: '2000.00',
        movement_reason: 'external_person',
        counterparty_name: 'Don Bryan',
        source_type: 'manual',
    });

    await page.goto('/jornadas/' + sessionId + '/recibos/' + secondReceiptId);
    const pendingInstallmentForm = page.locator('form[action$="/abonos"]');
    await pendingInstallmentForm.locator('[name="amount"]').fill('2000');
    const pendingInstallmentKey = await pendingInstallmentForm.locator('[name="idempotency_key"]').inputValue();
    const pendingInstallmentAction = await pendingInstallmentForm.getAttribute('action');
    const pendingInstallmentCsrf = await pendingInstallmentForm.locator('[name="_token"]').inputValue();
    await pendingInstallmentForm.getByRole('button', { name: 'Registrar pago' }).click();
    await expect(page.locator('body')).toContainText('Pagado');
    expect(mysql('receipt', database, secondReceiptKey).remaining_amount).toBe('0.00');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');
    await page.evaluate(async ({ action, csrf, key }) => {
        const body = new URLSearchParams({ _token: csrf, amount: '2000.00', idempotency_key: key });
        await fetch(action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf },
            body,
        });
    }, { action: pendingInstallmentAction, csrf: pendingInstallmentCsrf, key: pendingInstallmentKey });
    expect(mysql('receipt', database, secondReceiptKey).payment_count).toBe(1);
    const managementCustomer = 'Cliente Pago Directo Gerencia';
    await page.goto('/jornadas/' + sessionId + '/recibos/nuevo');
    const noPaymentForm = page.locator('[data-cash-receipt-form]');
    await createAndSelectClient(page, noPaymentForm, managementCustomer);
    await noPaymentForm.locator('#material').selectOption('pepa');
    await noPaymentForm.locator('#weight').fill('1');
    await noPaymentForm.locator('#price').fill('1000');
    await noPaymentForm.locator('#purity').fill('91,6');
    await noPaymentForm.locator('[name="payment_option"][value="none"]').check();
    await expect(noPaymentForm.locator('#subtotal-preview')).toHaveText('1.000,00');
    await expect(noPaymentForm.locator('#initial-preview')).toHaveText('0,00');
    await expect(noPaymentForm.locator('#remaining-preview')).toHaveText('1.000,00');
    const noPaymentKey = await noPaymentForm.locator('[name="idempotency_key"]').inputValue();
    await noPaymentForm.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    const noPaymentReceiptId = Number(page.url().match(/\/recibos\/(\d+)$/)[1]);
    await expect(page.locator('body')).toContainText('Bs 1.000,00');
    await expect(page.locator('body')).toContainText('Falta pagar');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');
    const noPaymentSaved = mysql('receipt', database, noPaymentKey);
    expect(noPaymentSaved.subtotal).toBe('1000.00');
    expect(noPaymentSaved.cancelled_total).toBe('0.00');
    expect(noPaymentSaved.remaining_amount).toBe('1000.00');
    expect(noPaymentSaved.payment_count).toBe(0);
    expect(noPaymentSaved.receipt_movement_count).toBe(0);

    await page.goto('/jornadas/' + sessionId + '/recibos/' + noPaymentReceiptId + '/imprimir');
    await expect(page.locator('.slip')).toHaveCount(2);
    await expect(page.locator('body')).toContainText('TOTAL:');
    await expect(page.locator('body')).toContainText('ANTICIPO:');
    await expect(page.locator('body')).toContainText('Bs 0,00');

    await managerPage.goto('/jornadas/' + sessionId + '/recibos/' + noPaymentReceiptId);
    const directPaymentForm = managerPage.locator('form').filter({
        has: managerPage.getByRole('button', { name: 'Confirmar pago directo de Gerencia' }),
    });
    await expect(directPaymentForm).toBeVisible();
    await directPaymentForm.locator('[name="amount"]').fill('1000');
    const directReference = 'GERENCIA-E2E-' + Date.now();
    await directPaymentForm.locator('[name="external_reference"]').fill(directReference);
    const directPaymentKey = await directPaymentForm.locator('[name="idempotency_key"]').inputValue();
    const directPaymentAction = await directPaymentForm.getAttribute('action');
    const directPaymentCsrf = await directPaymentForm.locator('[name="_token"]').inputValue();
    mkdirSync('storage/app/testing', { recursive: true });
    await managerPage.screenshot({ path: 'storage/app/testing/pago-directo-gerencia.png', fullPage: true });
    await directPaymentForm.getByRole('button', { name: 'Confirmar pago directo de Gerencia' }).click();
    await expect(managerPage.locator('body')).toContainText('Pagado');
    await expect(managerPage.locator('body')).toContainText(directReference);
    await expect(managerPage.locator('body')).toContainText('Fuera de caja de sucursal');

    const repeatedDirectPayment = await managerPage.evaluate(async ({ action, csrf, key, reference }) => {
        const body = new URLSearchParams({ _token: csrf, amount: '1000.00', external_reference: reference, idempotency_key: key });
        const response = await fetch(action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf },
            body,
        });

        return { status: response.status, url: response.url };
    }, { action: directPaymentAction, csrf: directPaymentCsrf, key: directPaymentKey, reference: directReference });
    expect(repeatedDirectPayment.status).toBe(200);
    expect(mysql('management-payment', database, noPaymentKey)).toEqual({
        paid_total: '1000.00',
        payment_count: 1,
        without_cash_movement: '1',
        distinct_keys: 1,
    });
    expect(mysql('receipt', database, noPaymentKey).remaining_amount).toBe('0.00');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    await managerPage.goto('/gerencia/pendientes');
    await expect(managerPage.locator('body')).not.toContainText(customer);
    await expect(managerPage.locator('body')).not.toContainText(managementCustomer);
    const pendingCount = managerPage.locator('.stat-card').filter({ hasText: 'Compras pendientes' });
    await expect(pendingCount).toContainText('1');

    await page.goto(`/jornadas/${sessionId}`);
    const finalMovementForm = page.locator('[data-cash-movement-form]');
    await finalMovementForm.locator('[name="movement_type"]').selectOption('income');
    await finalMovementForm.locator('[name="movement_reason"]').selectOption('branch_receive');
    await finalMovementForm.locator('[name="counterparty_selection"]').selectOption({ label: 'Sonia' });
    await finalMovementForm.locator('[name="counterparty_branch_id"]').selectOption({ label: 'Oficina Garita 1' });
    await finalMovementForm.locator('[name="amount"]').fill('5000');
    await finalMovementForm.locator('[name="concept"]').fill('Ingreso manual de prueba');
    const finalIncomeKey = await finalMovementForm.locator('[name="idempotency_key"]').inputValue();
    await finalMovementForm.getByRole('button', { name: 'Guardar movimiento' }).click();
    expect(mysql('cash-movement', database, finalIncomeKey)).toMatchObject({
        direction: 'income', amount: '5000.00', movement_reason: 'branch_receive',
        counterparty_name: 'Sonia', counterparty_branch_id: branchTwo.id, received_branch_name: 'Oficina Garita 1', source_type: 'manual',
    });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('5000.00');

    await page.goto(`/jornadas/${sessionId}`);
    const sendForm = page.locator('[data-cash-movement-form]');
    await sendForm.locator('[name="movement_type"]').selectOption('expense');
    await sendForm.locator('[name="movement_reason"]').selectOption('branch_send');
    await expect(sendForm.locator('[data-branch-label]')).toHaveText('Sucursal a donde enviaste dinero');
    await sendForm.locator('[name="counterparty_selection"]').selectOption({ label: 'Dana' });
    const branchFour = mysql('branch', database, 'SUC-04');
    await sendForm.locator('[name="counterparty_branch_id"]').selectOption({ label: branchFour.name });
    await sendForm.locator('[name="amount"]').fill('1000');
    await sendForm.locator('[name="concept"]').fill('Envio manual confirmado');
    const finalSendKey = await sendForm.locator('[name="idempotency_key"]').inputValue();
    expect(await sendForm.evaluate((form) => form.checkValidity())).toBe(true);
    await sendForm.getByRole('button', { name: 'Guardar movimiento' }).click();
    await expect(page.locator('body')).toContainText('Movimiento guardado; el saldo de esta caja se actualizó.');
    expect(mysql('cash-movement', database, finalSendKey)).toMatchObject({
        direction: 'expense', amount: '1000.00', movement_reason: 'branch_send',
        counterparty_name: 'Dana', counterparty_branch_id: branchFour.id, sent_branch_name: 'Oficina Cementerio', source_type: 'manual',
    });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('4000.00');

    await page.goto(`/jornadas/${sessionId}`);
    const expenseForm = page.locator('[data-cash-movement-form]');
    await expenseForm.locator('[name="movement_type"]').selectOption('expense');
    await expenseForm.locator('[name="movement_reason"]').selectOption('expense');
    await expenseForm.locator('[name="counterparty_selection"]').selectOption({ label: 'Sonia' });
    await expenseForm.locator('[name="amount"]').fill('150');
    await expenseForm.locator('[name="concept"]').fill('Compra de bolsas');
    const finalExpenseKey = await expenseForm.locator('[name="idempotency_key"]').inputValue();
    await expenseForm.getByRole('button', { name: 'Guardar movimiento' }).click();
    expect(mysql('cash-movement', database, finalExpenseKey)).toMatchObject({
        direction: 'expense', amount: '150.00', movement_reason: 'expense', source_type: 'manual',
    });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('3850.00');

    await page.goto(`/jornadas/${sessionId}`);
    const otherPersonForm = page.locator('[data-cash-movement-form]');
    await otherPersonForm.locator('[name="movement_type"]').selectOption('income');
    await otherPersonForm.locator('[name="movement_reason"]').selectOption('external_person');
    await otherPersonForm.locator('[name="counterparty_selection"]').selectOption('other');
    await otherPersonForm.locator('[name="other_person_name"]').fill('Don Bryan');
    await otherPersonForm.locator('[name="amount"]').fill('50');
    await otherPersonForm.locator('[name="concept"]').fill('Aporte recibido en efectivo');
    const otherIncomeKey = await otherPersonForm.locator('[name="idempotency_key"]').inputValue();
    await otherPersonForm.getByRole('button', { name: 'Guardar movimiento' }).click();
    expect(mysql('cash-movement', database, otherIncomeKey)).toMatchObject({
        direction: 'income', amount: '50.00', movement_reason: 'external_person',
        counterparty_name: 'Don Bryan', counterparty_user_id: null, source_type: 'manual',
    });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('3900.00');
    expect(mysql('transfer-request-count', database, String(sessionId)).request_count).toBe(0);
    await page.goto(`/jornadas/${sessionId}`);
    await captureTenColumnReport(page, 'storage/app/testing/reporte-diario-diez-columnas.png');
    await expect(page.locator('.cash-movement-table thead th')).toHaveCount(10);
    await expect(page.locator('.cash-movement-table')).toContainText('Abono a compra pendiente');
    await expect(page.locator('.cash-movement-table')).toContainText('Bs 2.000,00');
    await expect(page.locator('.cash-movement-table tbody tr').first().locator('td').nth(6)).toHaveText('Bs 20.000,00');
    await expect(page.locator('.cash-movement-table tbody tr').last().locator('td').nth(6)).toHaveText('Bs 3.900,00');
    const countForm = page.locator('form[action$="/cierre"]');
    await countForm.locator('[name="denominations[100]"]').fill('5');
    await countForm.locator('[name="bundles[100][fajos]"]').fill('2');
    await countForm.locator('[name="bundles[100][paquetes]"]').fill('1');
    await expect(page.locator('#notes-total')).toHaveText('120.500,00');
    await expect(page.locator('#cash-total')).toHaveText('120.500,00');
    await expect(countForm.locator('[data-denomination-pieces="100"]')).toHaveText('1.205');
    await expect(countForm.locator('[data-denomination-total="100"]')).toHaveText('120.500,00');
    mkdirSync('storage/app/testing/visual', { recursive: true });
    const countSection = page.locator('.report-section').filter({ has: page.getByRole('heading', { name: 'Conteo de efectivo en bolivianos' }) });
    await countSection.locator('table.report-table').screenshot({ path: 'storage/app/testing/visual/conteo-denominacion-ejemplo.png' });

    await countForm.locator('[name="denominations[100]"]').fill('0');
    await countForm.locator('[name="bundles[100][fajos]"]').fill('0');
    await countForm.locator('[name="bundles[100][paquetes]"]').fill('0');
    await countForm.locator('[name="denominations[10]"]').fill('290');
    await countForm.locator('[name="bundles[10][fajos]"]').fill('1');
    await countForm.locator('[name="bundles[10][paquetes]"]').fill('0');
    await expect(page.locator('#notes-total')).toHaveText('3.900,00');
    await expect(page.locator('#cash-total')).toHaveText('3.900,00');
    await expect(countForm.locator('[data-denomination-pieces="10"]')).toHaveText('390');
    await expect(countForm.locator('[data-denomination-total="10"]')).toHaveText('3.900,00');
    await countSection.screenshot({ path: 'storage/app/testing/conteo-efectivo-fajos-paquetes.png' });
    await countForm.locator('[name="handed_by_document"]').fill('123');
    await countForm.locator('[name="received_by_name"]').fill('Revisora E2E');
    await countForm.locator('[name="received_by_document"]').fill('456');
    await countForm.getByRole('button', { name: 'Confirmar conteo y cerrar jornada' }).click();
    await expect(page.locator('body')).toContainText('390');
    await expect(page.locator('body')).toContainText('3.900,00');
    await expect(page.locator('[data-denomination-total="10"]')).toHaveText('3.900,00');
    const persistedCount = mysql('cash-count', database, String(sessionId));
    expect(persistedCount.counted_amount).toBe('3900.00');
    expect(JSON.parse(persistedCount.denomination_counts)['10']).toBe(390);
    expect(JSON.parse(persistedCount.denomination_bundles)['10']).toEqual({ fajos: 1, manual: 290, paquetes: 0 });
    const closedCountSection = page.locator('.report-section').filter({ has: page.getByRole('heading', { name: 'Conteo de efectivo en bolivianos' }) });
    await expect(closedCountSection.locator('tbody tr').first().locator('td').nth(4)).toHaveText('390');
    await expect(closedCountSection.locator('tbody tr').first().locator('td').nth(5)).toHaveText('Bs 3.900,00');
    await closedCountSection.screenshot({ path: 'storage/app/testing/conteo-efectivo-cerrado.png' });
});
