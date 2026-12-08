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

test('recalcula desde la cotización manual, conserva formato y guarda el pago parcial exacto', async ({ page, baseURL }) => {
    expect(process.env.DB_DATABASE).toBe(process.env.CASH_RECEIPT_E2E_DB);
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: baseURL });
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill('trabajador01@demo.local');
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);

    await page.goto('/jornadas/1/recibos/nuevo');
    const form = page.locator('[data-cash-receipt-form]');
    const client = await createAndSelectClient(page, form, 'Cliente de prueba navegador');
    const ounce = form.locator('[data-gold-quote-input="ounce"]');
    const rate = form.locator('[data-gold-quote-input="rate"]');
    const discount = form.locator('[data-gold-quote-input="discount"]');
    await ounce.fill('3.782,04');
    await rate.fill('6,96');
    await discount.fill('0');

    const weight = form.locator('#weight');
    const purity = form.locator('#purity');
    const price = form.locator('#price');
    const initialPayment = form.locator('#initial-payment');
    await form.locator('#material').selectOption('pepa');
    await weight.fill('10');
    await purity.fill('97');
    await expect(price).toHaveAttribute('readonly', '');
    await expect(price).toHaveValue('820,91');
    await expect(form.locator('#item-subtotal-preview')).toHaveText('8.209,14');

    const beforeQuoteChange = await price.inputValue();
    await ounce.fill('4.000,00');
    await expect(price).not.toHaveValue(beforeQuoteChange);
    await ounce.fill('3.782,04');
    await expect(price).toHaveValue('820,91');

    await form.locator('[name="payment_option"][value="partial"]').check();
    await initialPayment.fill('3000,50');
    await expect(initialPayment).toHaveValue('3.000,50');
    await expect(form.locator('#initial-preview')).toHaveText('3.000,50');
    await expect(form.locator('#remaining-preview')).toHaveText('5.208,64');
    mkdirSync('storage/app/testing', { recursive: true });
    await page.screenshot({ path: 'storage/app/testing/compra-cotizacion-manual-y-pago-parcial.png', fullPage: true });

    await purity.fill('90');
    await expect(price).toHaveValue('761,67');
    await expect(form.locator('#subtotal-preview')).toHaveText('7.616,73');
    await expect(form.locator('#remaining-preview')).toHaveText('4.616,23');
    await purity.fill('97');
    await expect(form.locator('#subtotal-preview')).toHaveText('8.209,14');

    const idempotencyKey = await form.locator('[name="idempotency_key"]').inputValue();
    const action = await form.getAttribute('action');
    const csrfToken = await form.locator('[name="_token"]').inputValue();
    const beforeBalance = mysql('balance', process.env.CASH_RECEIPT_E2E_DB, '1').balance;
    await form.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    await expect(page.locator('body')).toContainText('Bs 8.209,14');
    await expect(page.locator('body')).toContainText('Bs 3.000,50');
    await expect(page.locator('body')).toContainText('Bs 5.208,64');

    const saved = mysql('receipt', process.env.CASH_RECEIPT_E2E_DB, idempotencyKey);
    expect(saved.weight_total).toBe('10.000000');
    expect(saved.price_per_gram).toBe('820.914317');
    expect(saved.gold_purity).toBe('97.000000');
    expect(saved.ounce_usd).toBe('3782.040000');
    expect(saved.exchange_rate).toBe('6.960000');
    expect(saved.discount_percent).toBe('0.000000');
    expect(saved.subtotal).toBe('8209.14');
    expect(saved.cancelled_total).toBe('3000.50');
    expect(saved.initial_payment_amount).toBe('3000.50');
    expect(saved.remaining_amount).toBe('5208.64');
    expect(saved.movement_amount).toBe('3000.50');
    expect(saved.movement_direction).toBe('expense');
    expect(Number(saved.payment_count)).toBe(1);
    expect(Number(saved.receipt_movement_count)).toBe(1);

    const duplicateResponse = await page.evaluate(async ({ actionUrl, csrf, paymentKey, clientId }) => {
        const body = new URLSearchParams({
            _token: csrf,
            idempotency_key: paymentKey,
            client_id: String(clientId),
            ounce_usd: '3782.04',
            exchange_rate: '6.96',
            discount_percent: '0',
            'items[0][material]': 'pepa',
            'items[0][weight_grams]': '10',
            'items[0][gold_purity]': '97',
            'items[0][price_per_gram]': '1',
            payment_option: 'partial',
            initial_payment_amount: '3000.50',
        });
        const response = await fetch(actionUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf },
            body,
        });

        return { status: response.status, url: response.url };
    }, { actionUrl: action, csrf: csrfToken, paymentKey: idempotencyKey, clientId: client.id });
    expect(duplicateResponse.status).toBe(200);
    expect(duplicateResponse.url).toContain('/recibos/');
    expect(mysql('receipt', process.env.CASH_RECEIPT_E2E_DB, idempotencyKey).id).toBe(saved.id);

    const afterBalance = mysql('balance', process.env.CASH_RECEIPT_E2E_DB, '1').balance;
    const cents = (amount) => {
        const [whole, fraction = '00'] = String(amount).split('.');
        return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0').slice(0, 2));
    };
    expect(cents(beforeBalance) - cents(afterBalance)).toBe(300_050n);
});
