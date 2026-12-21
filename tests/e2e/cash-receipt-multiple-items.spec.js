import { mkdirSync } from 'node:fs';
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

const login = async (page) => {
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill('trabajador05@demo.local');
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);
};

const ageClosedSessions = () => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);
    const result = spawnSync('php', ['tests/e2e/mysql-support.php', 'age-closed-sessions', database, 'trabajador05@demo.local'], {
        env: process.env,
        encoding: 'utf8',
    });
    if (result.status !== 0) throw new Error(result.stderr || result.stdout);
};

const enterItem = async (form, { weight, purity, price }) => {
    await form.locator('#material').selectOption('pepa');
    await form.locator('#weight').fill(weight);
    await form.locator('#purity').fill(purity);
    await form.locator('#price').fill(price);
    await form.getByRole('button', { name: 'Guardar barra y agregar otra' }).click();
};

test('agrega, edita y elimina barras antes de confirmar un unico recibo y pago en MySQL', async ({ page }) => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);
    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page);
    ageClosedSessions();

    await page.goto('/jornadas');
    const openingForm = page.locator('form[action$="/jornadas"]').first();
    await openingForm.locator('[name="opening_amount"]').fill('20000');
    await openingForm.getByRole('button', { name: 'Confirmar saldo y abrir' }).click();
    await expect(page).toHaveURL(/\/jornadas\/\d+$/);
    const sessionId = Number(page.url().match(/\/jornadas\/(\d+)$/)[1]);

    await page.goto(`/jornadas/${sessionId}/recibos/nuevo`);
    const form = page.locator('[data-cash-receipt-form]');
    const customer = `Cliente varios ${Date.now()}`;
    const selectedClient = await createAndSelectClient(page, form, customer);
    await expect(form.locator('[data-cash-available]').first()).toHaveText('20.000,00');
    const receiptKey = await form.locator('[name="idempotency_key"]').inputValue();
    const movementCountBefore = Number(mysql('movement-count', database, String(sessionId)).movement_count);

    await enterItem(form, { weight: '6,10', purity: '96', price: '1330' });
    await enterItem(form, { weight: '4,50', purity: '90', price: '1150' });
    await enterItem(form, { weight: '2', purity: '80', price: '1400' });
    await expect(form.locator('[data-cash-receipt-items] tr')).toHaveCount(3);
    await expect(form.locator('[data-total-item-count]')).toHaveText('3');
    await expect(form.locator('[data-total-weight]')).toHaveText('12,60');
    await expect(form.locator('#subtotal-preview')).toHaveText('16.088,00');
    await expect(form.locator('[name="customer_name"]')).toHaveValue(selectedClient.fullName);
    await form.locator('[name="material_origin"]').fill('Murillo, La Paz');
    await expect(form.locator('[name="material_origin"]')).toHaveValue('Murillo, La Paz');

    const secondItem = form.locator('[data-cash-receipt-items] tr').nth(1);
    await secondItem.getByRole('button', { name: 'Editar' }).click();
    await form.locator('#price').fill('1200');
    await form.getByRole('button', { name: 'Guardar cambios de la barra' }).click();
    await expect(form.locator('#subtotal-preview')).toHaveText('16.313,00');

    await enterItem(form, { weight: '0,5', purity: '75', price: '2000' });
    await expect(form.locator('#subtotal-preview')).toHaveText('17.313,00');
    await form.locator('[data-cash-receipt-items] tr').last().getByRole('button', { name: 'Eliminar' }).click();
    await expect(form.locator('[data-cash-receipt-items] tr')).toHaveCount(3);
    await expect(form.locator('#subtotal-preview')).toHaveText('16.313,00');

    await form.locator('[name="payment_option"][value="partial"]').check();
    await form.locator('#initial-payment').fill('10000');
    await expect(form.locator('#initial-preview')).toHaveText('10.000,00');
    await expect(form.locator('#remaining-preview')).toHaveText('6.313,00');
    expect(mysql('receipt-count', database, receiptKey).receipt_count).toBe(0);
    expect(Number(mysql('movement-count', database, String(sessionId)).movement_count)).toBe(movementCountBefore);
    expect(mysql('balance', database, String(sessionId)).balance).toBe('20000.00');

    mkdirSync('storage/app/testing/visual', { recursive: true });
    await page.setViewportSize({ width: 1800, height: 1200 });
    await page.addStyleTag({ content: '.app-sidebar, .app-topbar { display: none !important; } .app-content { max-width: none !important; padding: 20px !important; } .app-content > .form-card { max-width: none !important; width: 100% !important; }' });
    await page.locator('.form-card').screenshot({ path: 'storage/app/testing/visual/compra-varios-items.png' });

    const balanceCheck = page.waitForRequest((request) => request.url().endsWith(`/jornadas/${sessionId}/estado`));
    await form.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await balanceCheck;
    await expect(page.getByRole('heading', { name: /^Recibo RE-/ })).toBeVisible();
    const receiptUrl = page.url();
    const receipt = mysql('receipt', database, receiptKey);
    const items = mysql('receipt-items', database, receiptKey);
    expect(receipt.subtotal).toBe('16313.00');
    expect(receipt.cancelled_total).toBe('10000.00');
    expect(receipt.remaining_amount).toBe('6313.00');
    expect(receipt.payment_count).toBe(1);
    expect(receipt.receipt_movement_count).toBe(1);
    expect(receipt.receipt_count).toBe(1);
    expect(receipt.weight_total).toBe('12.600000');
    expect(items).toEqual([
        { position: 1, material: 'pepa', weight_grams: '6.100000', gold_purity: '96.000000', price_per_gram: '1330.000000', subtotal: '8113.00' },
        { position: 2, material: 'pepa', weight_grams: '4.500000', gold_purity: '90.000000', price_per_gram: '1200.000000', subtotal: '5400.00' },
        { position: 3, material: 'pepa', weight_grams: '2.000000', gold_purity: '80.000000', price_per_gram: '1400.000000', subtotal: '2800.00' },
    ]);
    expect(Number(mysql('movement-count', database, String(sessionId)).movement_count)).toBe(movementCountBefore + 1);
    expect(mysql('balance', database, String(sessionId)).balance).toBe('10000.00');
    await expect(page.locator('body')).toContainText(customer);
    await expect(page.locator('body')).toContainText('La Paz');
    await expect(page.locator('body')).toContainText('16.313,00');

    const detailSection = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Detalle de barras de oro' }) });
    await expect(detailSection.locator('tbody tr')).toHaveCount(4);
    await page.goto(`${receiptUrl}/imprimir`);
    await expect(page.locator('.slip')).toHaveCount(2);
    await expect(page.locator('.slip').nth(0).locator('.items tbody tr')).toHaveCount(3);
    await expect(page.locator('.slip').nth(1).locator('.items tbody tr')).toHaveCount(3);
    await expect(page.locator('.slip').nth(0)).toContainText('5.400,00');
    await expect(page.locator('.slip').nth(0).locator('.summary')).toContainText('10.000,00');
    await expect(page.locator('.slip').nth(0).locator('.summary')).toContainText('6.313,00');
    await expect(page.locator('.slip').nth(0)).not.toContainText('SALDO PENDIENTE:');
    await page.setViewportSize({ width: 500, height: 1200 });
    await page.screenshot({ path: 'storage/app/testing/visual/recibo-termico-tres-items.png', fullPage: true });
    await page.setViewportSize({ width: 1440, height: 1000 });

    await page.goto(`/jornadas/${sessionId}`);
    const operations = page.locator('.report-section').filter({ has: page.getByRole('heading', { name: 'Operaciones y recibos' }) });
    await expect(operations.locator('tbody tr')).toHaveCount(1);
    await expect(operations).toContainText('12,6');
    await expect(operations).toContainText('16.313,00');

    await page.goto(receiptUrl);
    const finalPayment = page.locator('form[action$="/abonos"]');
    await finalPayment.locator('[name="amount"]').fill('6313');
    await finalPayment.getByRole('button', { name: 'Registrar pago' }).click();
    await expect(page.locator('body')).toContainText('Pagado');
    expect(mysql('balance', database, String(sessionId)).balance).toBe('3687.00');

    await page.goto(`/jornadas/${sessionId}`);
    const closeForm = page.locator('form[action$="/cierre"]');
    const denominations = {'10': 0, '20': 0, '50': 0, '100': 0, '200': 18, '0_5': 0, '1': 0, '2': 1, '5': 17};
    for (const [key, count] of Object.entries(denominations)) {
        await closeForm.locator(`[name="denominations[${key}]"]`).fill(String(count));
    }
    for (const key of ['10', '20', '50', '100', '200']) {
        await closeForm.locator(`[name="bundles[${key}][fajos]"]`).fill('0');
        await closeForm.locator(`[name="bundles[${key}][paquetes]"]`).fill('0');
    }
    await closeForm.locator('[name="handed_by_document"]').fill('123404');
    await closeForm.locator('[name="received_by_name"]').fill('Revisora de prueba');
    await closeForm.locator('[name="received_by_document"]').fill('456404');
    await closeForm.getByRole('button', { name: 'Confirmar conteo y cerrar jornada' }).click();
    await expect(page.locator('body')).toContainText('Jornada cerrada');
});
