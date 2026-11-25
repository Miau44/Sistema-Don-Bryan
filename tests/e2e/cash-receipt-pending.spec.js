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
    await openingForm.locator('[name="opening_amount"]').fill('5000');
    await openingForm.getByRole('button', { name: 'Confirmar saldo y abrir' }).click();
    await expect(page).toHaveURL(/\/jornadas\/\d+$/);
    const sessionId = Number(page.url().match(/\/jornadas\/(\d+)$/)[1]);

    await page.goto(`/jornadas/${sessionId}/recibos/nuevo`);
    const purchaseForm = page.locator('[data-cash-receipt-form]');
    await purchaseForm.locator('[name="customer_name"]').fill(customer);
    await purchaseForm.locator('[name="origin"]').fill('La Paz');
    await purchaseForm.locator('#weight').fill('1');
    await purchaseForm.locator('#price').fill('10000');
    await purchaseForm.locator('[name="gold_purity"]').fill('91,6');
    await purchaseForm.locator('#initial-payment').fill('5000');
    await expect(purchaseForm.locator('#subtotal-preview')).toHaveText('10.000,00');
    await expect(purchaseForm.locator('#initial-preview')).toHaveText('5.000,00');
    await expect(purchaseForm.locator('#remaining-preview')).toHaveText('5.000,00');
    const receiptKey = await purchaseForm.locator('[name="idempotency_key"]').inputValue();
    await purchaseForm.getByRole('button', { name: 'Confirmar compra y registrar egreso' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    await expect(page.locator('body')).toContainText('Subtotal');
    await expect(page.locator('body')).toContainText('Bs 10.000,00');
    await expect(page.locator('body')).toContainText('Bs 5.000,00');
    await expect(page.locator('body')).toContainText('Pendiente');

    const savedBeforeTransfer = mysql('receipt', database, receiptKey);
    expect(savedBeforeTransfer.subtotal).toBe('10000.00');
    expect(savedBeforeTransfer.cancelled_total).toBe('5000.00');
    expect(savedBeforeTransfer.initial_payment_amount).toBe('5000.00');
    expect(savedBeforeTransfer.remaining_amount).toBe('5000.00');
    expect(savedBeforeTransfer.payment_count).toBe(1);
    expect(mysql('payment-total', database, receiptKey)).toEqual({ paid_total: '5000.00', payment_count: 1 });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    await page.goto(`/jornadas/${sessionId}`);
    const projected = page.locator('.report-section').first().locator('.currency-card').filter({ hasText: 'Saldo operativo proyectado' });
    await expect(projected).toContainText('-5.000,00');
    await expect(projected.locator('strong')).toHaveClass(/text-rose-700/);
    const realCash = page.locator('.report-section').first().locator('.currency-card').filter({ hasText: 'Efectivo disponible real' });
    await expect(realCash).toContainText('0,00');

    await login(managerPage, 'admin@demo.local');
    await managerPage.goto('/gerencia/pendientes');
    await expect(managerPage.locator('body')).toContainText(customer);
    await expect(managerPage.locator('body')).toContainText('5.000,00');
    const branchThree = mysql('branch', database, 'SUC-03');
    await managerPage.goto(`/gerencia/pendientes?branch_id=${branchThree.id}&customer=${encodeURIComponent(customer)}`);
    await expect(managerPage.locator('body')).toContainText(customer);
    
    const branchTwo = mysql('branch', database, 'SUC-02');
    await page.goto(`/jornadas/${sessionId}`);
    const receiveForm = page.locator('form[action$="/traslados"]');
    await receiveForm.locator('[name="direction"]').selectOption('receive');
    await receiveForm.locator('[name="counterparty_branch_name"]').fill(branchTwo.name);
    await receiveForm.locator('[name="amount"]').fill('5000');
    await receiveForm.locator('[name="reference"]').fill(transferReference);
    await receiveForm.locator('[name="concept"]').fill('Reposición para compra pendiente');
    await receiveForm.getByRole('button', { name: 'Guardar declaración' }).click();
    await expect(page.getByRole('status')).toContainText('El efectivo solo cambia');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    const sourceSession = mysql('session-user', database, workerTwo);
    await login(sourcePage, workerTwo);
    await sourcePage.goto(`/jornadas/${sourceSession.id}`);
    const sendForm = sourcePage.locator('form[action$="/traslados"]');
    await sendForm.locator('[name="direction"]').selectOption('send');
    await sendForm.locator('[name="counterparty_branch_name"]').fill(branchThree.name);
    await sendForm.locator('[name="amount"]').fill('5000');
    await sendForm.locator('[name="reference"]').fill(transferReference);
    await sendForm.locator('[name="concept"]').fill('Reposición para compra pendiente');
    await sendForm.getByRole('button', { name: 'Guardar declaración' }).click();
    await expect(sourcePage.getByRole('status')).toContainText('El efectivo solo cambia');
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
    expect(mysql('balance', database, String(sessionId)).balance).toBe('5000.00');
    const stillPendingAfterTransfer = mysql('receipt', database, receiptKey);
    expect(stillPendingAfterTransfer.cancelled_total).toBe('5000.00');
    expect(stillPendingAfterTransfer.remaining_amount).toBe('5000.00');
    expect(stillPendingAfterTransfer.payment_count).toBe(1);
    expect(mysql('payment-total', database, receiptKey)).toEqual({ paid_total: '5000.00', payment_count: 1 });

    const receiptId = Number(savedBeforeTransfer.id);
    await page.goto(`/jornadas/${sessionId}/recibos/${receiptId}`);
    const installmentForm = page.locator('form[action$="/abonos"]');
    await installmentForm.locator('[name="amount"]').fill('5000');
    const installmentKey = await installmentForm.locator('[name="idempotency_key"]').inputValue();
    const installmentAction = await installmentForm.getAttribute('action');
    const csrfToken = await installmentForm.locator('[name="_token"]').inputValue();
    await installmentForm.getByRole('button', { name: 'Guardar abono' }).click();
    await expect(page.locator('body')).toContainText('Pagado');
    await expect(page.locator('body')).toContainText('Saldo pendiente');
    await expect(page.locator('body')).toContainText('Bs 0,00');

    const repeatedPayment = await page.evaluate(async ({ action, csrf, key }) => {
        const body = new URLSearchParams({ _token: csrf, amount: '5000.00', idempotency_key: key });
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
    expect(savedAfterPayment.cancelled_total).toBe('10000.00');
    expect(savedAfterPayment.remaining_amount).toBe('0.00');
    expect(savedAfterPayment.payment_count).toBe(2);
    expect(savedAfterPayment.receipt_movement_count).toBe(1);
    expect(savedAfterPayment.receipt_payment_movement_count).toBe(1);
    expect(mysql('payment-total', database, receiptKey)).toEqual({ paid_total: '10000.00', payment_count: 2 });
    expect(mysql('balance', database, String(sessionId)).balance).toBe('0.00');

    await managerPage.goto('/gerencia/pendientes');
    await expect(managerPage.locator('body')).not.toContainText(customer);
    const pendingCount = managerPage.locator('.stat-card').filter({ hasText: 'Compras pendientes' });
    await expect(pendingCount).toContainText('1');
});
