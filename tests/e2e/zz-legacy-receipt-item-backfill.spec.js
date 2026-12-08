import { spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { createAndSelectClient } from './client-helpers.js';
import { setQuoteForUnitPrice } from './gold-pricing-helpers.js';

const mysql = (...args) => {
    const result = spawnSync('php', ['tests/e2e/mysql-support.php', ...args], {
        env: process.env,
        encoding: 'utf8',
    });
    if (result.error) throw result.error;
    if (result.status !== 0) throw new Error(`Consulta MySQL fallida: ${result.stderr || result.stdout}`);

    return JSON.parse(result.stdout);
};

test('la migracion MySQL recupera de forma idempotente el item de un recibo historico', async ({ page }) => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill('trabajador05@demo.local');
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);

    const ageClosed = spawnSync('php', ['tests/e2e/mysql-support.php', 'age-closed-sessions', database, 'trabajador05@demo.local'], {
        env: process.env,
        encoding: 'utf8',
    });
    if (ageClosed.status !== 0) throw new Error(ageClosed.stderr || ageClosed.stdout);

    await page.goto('/jornadas');
    const opening = page.locator('form[action$="/jornadas"]').first();
    await opening.locator('[name="opening_amount"]').fill('5000');
    await opening.locator('[name="opening_observations"]').fill('Saldo de prueba para validar el recibo histórico.');
    await opening.getByRole('button', { name: 'Confirmar saldo y abrir' }).click();
    const sessionId = Number(page.url().match(/\/jornadas\/(\d+)$/)[1]);
    await page.goto(`/jornadas/${sessionId}/recibos/nuevo`);
    const form = page.locator('[data-cash-receipt-form]');
    await createAndSelectClient(page, form, 'Cliente historico aislado');
    await setQuoteForUnitPrice(form, 100, 91.6);
    await form.locator('#material').selectOption('pepa');
    await form.locator('#weight').fill('1');
    await form.locator('#purity').fill('91,6');
    await form.locator('[name="payment_option"][value="full"]').check();
    const receiptKey = await form.locator('[name="idempotency_key"]').inputValue();
    await form.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo RE-/ })).toBeVisible();

    const before = mysql('receipt-items', database, receiptKey);
    expect(before).toEqual([
        { position: 1, material: 'pepa', weight_grams: '1.000000', gold_purity: '91.600000', price_per_gram: '100.000000', subtotal: '100.00' },
    ]);
    const backfilled = mysql('rebackfill-receipt-items', database, receiptKey);
    expect(backfilled).toEqual([{ ...before[0], material: null }]);
    expect(mysql('receipt-count', database, receiptKey).receipt_count).toBe(1);
    expect(mysql('balance', database, String(sessionId)).balance).toBe('4900.00');

    await page.reload();
    const details = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Detalle de ítems de oro' }) });
    await expect(details.locator('tbody tr')).toHaveCount(2);
    await expect(details).toContainText('91,6');
    await expect(details).toContainText('100,00');
});
