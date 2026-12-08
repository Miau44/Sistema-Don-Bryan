import { mkdirSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { createAndSelectClient } from './client-helpers.js';
import { setQuoteForUnitPrice } from './gold-pricing-helpers.js';

const email = 'trabajador06@demo.local';
const customer = 'Cliente tres jornadas navegador';
const output = 'storage/app/testing/pagos-tres-jornadas';

const ageClosedSessions = () => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);
    const result = spawnSync('php', ['tests/e2e/mysql-support.php', 'age-closed-sessions', database, email], { env: process.env, encoding: 'utf8' });
    if (result.status !== 0) throw new Error(result.stderr || result.stdout);
};

const openSession = async (page, amount) => {
    await page.goto('/jornadas');
    const form = page.locator('form[action$="/jornadas"]').first();
    await form.locator('[name="opening_amount"]').fill(amount);
    await form.getByRole('button', { name: 'Confirmar saldo y abrir' }).click();
    await expect(page).toHaveURL(/\/jornadas\/\d+$/);
    return Number(page.url().match(/\/jornadas\/(\d+)$/)[1]);
};

const closeSession = async (page, countedBs) => {
    const form = page.locator('#cash-close-form');
    await form.locator('[name="denominations[200]"]').fill(String(countedBs / 200));
    await form.locator('[name="handed_by_document"]').fill('11111106');
    await form.locator('[name="received_by_name"]').fill('Revisora de prueba');
    await form.locator('[name="received_by_document"]').fill('22222206');
    await expect(form.locator('#difference-amount')).toHaveText('0,00');
    await form.getByRole('button', { name: 'Confirmar conteo y cerrar jornada' }).click();
    await expect(page.getByRole('heading', { name: 'Resumen del cierre' })).toBeVisible();
};

const addCash = async (page, amount) => {
    const form = page.locator('[data-cash-movement-form]');
    await form.locator('[name="movement_type"]').selectOption('income');
    await form.locator('[name="movement_reason"]').selectOption('external_person');
    await form.locator('[name="counterparty_selection"]').selectOption('other');
    await form.locator('[name="other_person_name"]').fill('Persona de prueba');
    await form.locator('[name="amount"]').fill(String(amount));
    await form.locator('[name="concept"]').fill('Dinero recibido físicamente para pagar compra');
    await form.getByRole('button', { name: 'Guardar movimiento' }).click();
    await expect(page.getByRole('status')).toContainText('saldo de esta caja se actualiz');
};

const captureVoucher = async (page, sessionId, receiptId, paymentId, letter, code) => {
    await page.goto(`/jornadas/${sessionId}/recibos/${receiptId}/pagos/${paymentId}/imprimir`);
    await expect(page.locator('.slip')).toHaveCount(2);
    await expect(page.locator('.slip').first()).not.toContainText(code);
    await expect(page.locator('.slip').last()).toContainText(`${code}-${letter}`);
    await page.locator('.slip').first().screenshot({ path: `${output}/comprobante-${letter}-cliente.png` });
    await page.locator('.slip').last().screenshot({ path: `${output}/comprobante-${letter}-registro.png` });
};

test('una compra sigue pendiente tres jornadas y emite comprobantes A, B y C en Chromium y MySQL', async ({ page, browser }) => {
    mkdirSync(output, { recursive: true });
    await page.setViewportSize({ width: 1500, height: 1000 });
    await page.goto('/ingresar');
    await page.locator('[name="email"]').fill(email);
    await page.locator('[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);

    ageClosedSessions();
    const dayOne = await openSession(page, '20000');
    await page.goto(`/jornadas/${dayOne}/recibos/nuevo`);
    const form = page.locator('[data-cash-receipt-form]');
    await createAndSelectClient(page, form, customer);
    await setQuoteForUnitPrice(form, 700, 90);
    await form.locator('#material').selectOption('pepa');
    await form.locator('#weight').fill('50');
    await form.locator('#purity').fill('90');
    await form.locator('[name="payment_option"][value="partial"]').check();
    await form.locator('#initial-payment').fill('10000');
    await form.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    const receiptId = Number(page.url().match(/recibos\/(\d+)$/)[1]);
    const code = (await page.getByRole('heading', { name: /^Recibo / }).innerText()).replace(/^Recibo\s+/, '').trim();
    const paymentA = Number((await page.locator('a[href*="/pagos/"]').first().getAttribute('href')).match(/pagos\/(\d+)\/imprimir/)[1]);
    await captureVoucher(page, dayOne, receiptId, paymentA, 'A', code);
    await page.goto(`/jornadas/${dayOne}`);
    await expect(page.getByRole('heading', { name: 'Control de pendientes' })).toBeVisible();
    await expect(page.locator('body')).toContainText(customer);
    await page.getByRole('heading', { name: 'Control de pendientes' }).locator('..').screenshot({ path: `${output}/pendientes-jornada-1.png` });
    await closeSession(page, 10000);
    ageClosedSessions();

    const dayTwo = await openSession(page, '10000');
    await expect(page.locator('body')).toContainText(customer);
    await page.getByRole('heading', { name: 'Control de pendientes' }).locator('..').screenshot({ path: `${output}/pendientes-jornada-2.png` });
    await addCash(page, 5000);
    await page.goto(`/jornadas/${dayOne}/recibos/${receiptId}`);
    const paymentForm = page.locator('form[action$="/abonos"]');
    await paymentForm.locator('[name="amount"]').fill('15000');
    await paymentForm.getByRole('button', { name: 'Registrar pago' }).click();
    await expect(page.locator('body')).toContainText('Bs 10.000,00');
    const paymentB = Number((await page.locator(`a[href*="/pagos/"]`).last().getAttribute('href')).match(/pagos\/(\d+)\/imprimir/)[1]);
    await captureVoucher(page, dayOne, receiptId, paymentB, 'B', code);
    await page.goto(`/jornadas/${dayTwo}`);
    await closeSession(page, 0);
    ageClosedSessions();

    const dayThree = await openSession(page, '0');
    await expect(page.locator('body')).toContainText(customer);
    await page.getByRole('heading', { name: 'Control de pendientes' }).locator('..').screenshot({ path: `${output}/pendientes-jornada-3.png` });
    await addCash(page, 10000);
    await page.goto(`/jornadas/${dayOne}/recibos/${receiptId}`);
    const finalForm = page.locator('form[action$="/abonos"]');
    await finalForm.locator('[name="amount"]').fill('10000');
    await finalForm.getByRole('button', { name: 'Registrar pago' }).click();
    await expect(page.locator('body')).toContainText('Pagado');
    const paymentC = Number((await page.locator(`a[href*="/pagos/"]`).last().getAttribute('href')).match(/pagos\/(\d+)\/imprimir/)[1]);
    await captureVoucher(page, dayOne, receiptId, paymentC, 'C', code);
    await page.goto(`/jornadas/${dayThree}?payment_filter=paid`);
    await expect(page.locator('body')).toContainText(customer);
    await page.goto(`/jornadas/${dayThree}`);
    await expect(page.getByRole('heading', { name: 'Control de pendientes' }).locator('..')).not.toContainText(customer);
    await closeSession(page, 0);

    const managerPage = await browser.newPage();
    await managerPage.goto('/ingresar');
    await managerPage.locator('[name="email"]').fill('admin@demo.local');
    await managerPage.locator('[name="password"]').fill('Demo1234!');
    await managerPage.getByRole('button', { name: 'Ingresar' }).click();
    await expect(managerPage).toHaveURL(/\/panel$/);
    await managerPage.goto('/gerencia/pendientes');
    const managerFilter = managerPage.locator('form[action$="/gerencia/pendientes"]');
    await managerFilter.locator('[name="status"]').selectOption('paid');
    await managerFilter.getByRole('button', { name: 'Filtrar' }).click();
    await expect(managerPage.locator('body')).toContainText(customer);
    await managerFilter.locator('[name="status"]').selectOption('pending');
    await managerFilter.getByRole('button', { name: 'Filtrar' }).click();
    await expect(managerPage.locator('body')).not.toContainText(customer);
    await managerPage.close();
});
