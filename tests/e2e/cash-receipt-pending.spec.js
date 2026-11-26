import { mkdirSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';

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

test('compra pendiente, reposición entre sucursales y abono único funcionan en navegador con MySQL', async ({ page, browser }) => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);

    const workerThree = 'trabajador03@demo.local';
    const workerTwo = 'trabajador02@demo.local';
    const customer = 'Cliente Browser Pending';
    const transferReference = `E2E-REPO-${Date.now()}`;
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
    await purchaseForm.locator('[name="customer_name"]').fill(customer);
    await purchaseForm.locator('[name="origin"]').fill('La Paz');
    await purchaseForm.locator('#weight').fill('1');
    await purchaseForm.locator('#price').fill('35733');
    await purchaseForm.locator('[name="gold_purity"]').fill('91,6');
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
    await expect(dashboard).toContainText('Si pagamos todo lo pendiente, quedarían: Bs -15.733,00');
    await expect(dashboard).toContainText('Falta dinero para terminar de pagar las compras');
    await expect(dashboard.locator('[data-cash-projection]')).toHaveClass(/bg-red-100/);
    mkdirSync('storage/app/testing', { recursive: true });
    await page.screenshot({ path: 'storage/app/testing/caja-pendiente-35733.png', fullPage: true });

    await login(managerPage, 'admin@demo.local');
    await managerPage.goto('/gerencia/pendientes');
    await expect(managerPage.locator('body')).toContainText(customer);
    await expect(managerPage.locator('body')).toContainText('15.733,00');
    const branchThree = mysql('branch', database, 'SUC-03');
    await managerPage.goto(`/gerencia/pendientes?branch_id=${branchThree.id}&customer=${encodeURIComponent(customer)}`);
    await expect(managerPage.locator('body')).toContainText(customer);
    
    const branchTwo = mysql('branch', database, 'SUC-02');
    await page.goto(`/jornadas/${sessionId}`);
    const receiveForm = page.locator('[data-cash-movement-form]');
    await receiveForm.locator('[name="movement_type"]').selectOption('branch_receive');
    await receiveForm.locator('[name="counterparty_branch_name"]').fill(branchTwo.name);
    await receiveForm.locator('[name="amount"]').fill('15733');
    await receiveForm.locator('[name="reference"]').fill(transferReference);
    await receiveForm.locator('[name="concept"]').fill('Reposición para compra pendiente');
    await expect(receiveForm).toContainText('La otra sucursal debe declarar el mismo importe');
    await receiveForm.getByRole('button', { name: 'Guardar declaración de traslado' }).click();
    await expect(page.getByRole('status')).toContainText('El dinero solo cambiará');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    const sourceSession = mysql('session-user', database, workerTwo);
    await login(sourcePage, workerTwo);
    await sourcePage.goto(`/jornadas/${sourceSession.id}`);
    const sendForm = sourcePage.locator('[data-cash-movement-form]');
    await sendForm.locator('[name="movement_type"]').selectOption('branch_send');
    await sendForm.locator('[name="counterparty_branch_name"]').fill(branchThree.name);
    await sendForm.locator('[name="amount"]').fill('15733');
    await sendForm.locator('[name="reference"]').fill(transferReference);
    await sendForm.locator('[name="concept"]').fill('Reposición para compra pendiente');
    await sendForm.getByRole('button', { name: 'Guardar declaración de traslado' }).click();
    await expect(sourcePage.getByRole('status')).toContainText('El dinero solo cambiará');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');
    expect(mysql('transfer-reference', database, transferReference).transfer_movements).toBe(0);

    await managerPage.goto('/gerencia/traslados');
    const matchedTransfer = managerPage.locator('tr').filter({ hasText: transferReference }).first();
    await expect(matchedTransfer).toContainText('espera gerencia');
    await matchedTransfer.getByRole('button', { name: 'Confirmar ambas puntas' }).click();
    await expect(managerPage.getByRole('status')).toContainText('Traslado conciliado y confirmado');
    expect(mysql('transfer-reference', database, transferReference)).toEqual({
        confirmed_requests: 2,
        transfer_movements: 2,
    });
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

    const managementCustomer = 'Cliente Pago Directo Gerencia';
    await page.goto('/jornadas/' + sessionId + '/recibos/nuevo');
    const noPaymentForm = page.locator('[data-cash-receipt-form]');
    await noPaymentForm.locator('[name="customer_name"]').fill(managementCustomer);
    await noPaymentForm.locator('[name="origin"]').fill('La Paz');
    await noPaymentForm.locator('#weight').fill('1');
    await noPaymentForm.locator('#price').fill('1000');
    await noPaymentForm.locator('[name="gold_purity"]').fill('91,6');
    await noPaymentForm.locator('[name="payment_option"][value="none"]').check();
    await expect(noPaymentForm.locator('#subtotal-preview')).toHaveText('1.000,00');
    await expect(noPaymentForm.locator('#initial-preview')).toHaveText('0,00');
    await expect(noPaymentForm.locator('#remaining-preview')).toHaveText('1.000,00');
    const noPaymentKey = await noPaymentForm.locator('[name="idempotency_key"]').inputValue();
    await noPaymentForm.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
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
    await expect(page.locator('body')).toContainText('PAGADO HASTA AHORA:');
    await expect(page.locator('body')).toContainText('FALTA PAGAR:');
    await expect(page.locator('body')).toContainText('Pendiente');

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
});
