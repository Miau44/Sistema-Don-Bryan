import { expect, test } from '@playwright/test';
import { spawnSync } from 'node:child_process';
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

test('calcula en tiempo real con la cotización manual y conserva el desglose, el pago y la cotización histórica', async ({ page, baseURL }) => {
    expect(process.env.DB_DATABASE).toBe(process.env.CASH_RECEIPT_E2E_DB);
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill('trabajador01@demo.local');
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);

    await page.goto('/jornadas/1/recibos/nuevo');
    const form = page.locator('[data-cash-receipt-form]');
    const client = await createAndSelectClient(page, form, 'Cliente cotizacion manual');
    const quote = {
        ounce: form.locator('[data-gold-quote-input="ounce"]'),
        rate: form.locator('[data-gold-quote-input="rate"]'),
        discount: form.locator('[data-gold-quote-input="discount"]'),
    };
    await quote.ounce.fill('3.782,04');
    await quote.rate.fill('6,96');
    await quote.discount.fill('0');

    const weight = form.locator('#weight');
    const purity = form.locator('#purity');
    const price = form.locator('#price');
    await expect(price).toHaveAttribute('readonly', '');
    await form.locator('#material').selectOption('pepa');
    await weight.fill('10');
    await purity.fill('97');
    await expect(price).toHaveValue('820,91');
    await expect(form.locator('#item-subtotal-preview')).toHaveText('8.209,14');

    await purity.fill('90');
    await expect(price).toHaveValue('761,67');
    await expect(form.locator('#item-subtotal-preview')).toHaveText('7.616,73');
    await purity.fill('97');
    await form.getByRole('button', { name: 'Guardar ítem y agregar otro' }).click();
    await expect(form.locator('[data-cash-receipt-items] tr').first()).toContainText('8.209,14');

    await quote.discount.fill('2');
    await expect(form.locator('[data-cash-receipt-items] tr').first()).toContainText('8.044,96');
    await quote.discount.fill('0');
    await expect(form.locator('[data-cash-receipt-items] tr').first()).toContainText('8.209,14');

    await form.locator('#material').selectOption('fundido');
    await weight.fill('5');
    await purity.fill('90');
    await expect(price).toHaveValue('761,67');
    await expect(form.locator('#item-subtotal-preview')).toHaveText('3.808,37');
    await form.getByRole('button', { name: 'Guardar ítem y agregar otro' }).click();
    await expect(form.locator('#subtotal-preview')).toHaveText('12.017,51');

    await form.locator('[name="payment_option"][value="partial"]').check();
    await form.locator('#initial-payment').fill('3.000,50');
    await expect(form.locator('#remaining-preview')).toHaveText('9.017,01');
    const key = await form.locator('[name="idempotency_key"]').inputValue();
    await form.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    await expect(page.locator('body')).toContainText('Cotización manual aplicada');
    await expect(page.locator('body')).toContainText('Bs 12.017,51');
    await expect(page.locator('body')).toContainText('Bs 3.000,50');
    await expect(page.locator('body')).toContainText('Bs 9.017,01');

    const saved = mysql('receipt', process.env.CASH_RECEIPT_E2E_DB, key);
    expect(saved.ounce_usd).toBe('3782.040000');
    expect(saved.exchange_rate).toBe('6.960000');
    expect(saved.discount_percent).toBe('0.000000');
    expect(saved.subtotal).toBe('12017.51');
    expect(saved.initial_payment_amount).toBe('3000.50');
    expect(saved.remaining_amount).toBe('9017.01');
    expect(saved.movement_amount).toBe('3000.50');

    const items = mysql('receipt-items', process.env.CASH_RECEIPT_E2E_DB, key);
    expect(items.map((item) => item.price_per_gram)).toEqual(['820.914317', '761.673078']);
    expect(items.map((item) => item.subtotal)).toEqual(['8209.14', '3808.37']);
    expect(mysql('balance', process.env.CASH_RECEIPT_E2E_DB, '1').balance).toBe('16999.50');

    await page.goto(`/clientes/${client.id}`);
    await expect(page.locator('body')).toContainText('Cotización MANUAL aplicada');
    await expect(page.locator('body')).toContainText('3.782,04');
    await expect(page.locator('body')).toContainText('12.017,51');
}, { timeout: 60_000 });
