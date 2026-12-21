import { mkdirSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { createAndSelectClient, searchAndSelectClient } from './client-helpers.js';

const mysql = (...args) => {
    const result = spawnSync('php', ['tests/e2e/mysql-support.php', ...args], {
        env: process.env,
        encoding: 'utf8',
    });
    if (result.error) throw result.error;
    if (result.status !== 0) {
        throw new Error(`Consulta MySQL fallida: ${result.stderr || result.stdout}`);
    }

    return JSON.parse(result.stdout);
};

const cents = (amount) => {
    const [whole, fraction = '00'] = String(amount).split('.');
    return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0').slice(0, 2));
};

test('mantiene Bs 5.000,00 al editar, valida en navegador y guarda un solo pago en MySQL', async ({ page, baseURL }) => {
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
    await form.locator('#material').selectOption('pepa');
    const weight = form.locator('#weight');
    const price = form.locator('#price');
    const purity = form.locator('#purity');
    const initialPayment = form.locator('#initial-payment');

    await expect(form.locator('[name="payment_option"][value="full"]')).toBeVisible();
    await expect(form.locator('[name="payment_option"][value="partial"]')).toBeVisible();
    await expect(form.locator('[name="payment_option"][value="none"]')).toBeVisible();
    await expect(form.locator('#payment-option-hint')).toBeVisible();

    await weight.fill('13');
    await price.fill('786,68');
    await purity.fill('91,60');
    await form.locator('[name="payment_option"][value="partial"]').check();
    await initialPayment.fill('5000');
    await expect(initialPayment).toHaveValue('5.000');
    await expect(form.locator('#subtotal-preview')).toHaveText('10.226,84');
    await expect(form.locator('#initial-preview')).toHaveText('5.000,00');
    await expect(form.locator('#remaining-preview')).toHaveText('5.226,84');
    mkdirSync('storage/app/testing', { recursive: true });
    await page.screenshot({ path: 'storage/app/testing/compra-opcion-pago-parcial.png', fullPage: true });

    for (const nextPrice of ['800', '700', '786,68']) {
        await price.fill(nextPrice);
        await expect(form.locator('#initial-preview')).toHaveText('5.000,00');
        await expect(initialPayment).toHaveValue('5.000');
    }

    await page.evaluate(() => navigator.clipboard.writeText('5.000,50'));
    await initialPayment.click();
    await initialPayment.press('Control+A');
    await initialPayment.press('Control+V');
    await expect(initialPayment).toHaveValue('5.000,50');
    await weight.fill('13,1');
    await purity.fill('96,5');
    await expect(form.locator('#initial-preview')).toHaveText('5.000,50');
    await expect(form.locator('#subtotal-preview')).toHaveText('10.305,51');
    await expect(form.locator('#remaining-preview')).toHaveText('5.305,01');

    await initialPayment.fill('');
    await expect(form.locator('#initial-preview')).toHaveText('0,00');
    await expect(form.locator('#remaining-preview')).toHaveText('10.305,51');
    await expect(form.locator('#initial-payment-error')).toContainText('entregarás al cliente');
    await initialPayment.fill('15000');
    await expect(initialPayment).toHaveValue('15.000');
    await initialPayment.evaluate((input) => input.setSelectionRange(4, 4));
    await initialPayment.press('Backspace');
    await expect(initialPayment).toHaveValue('1.500');

    await initialPayment.fill('15000,50');
    await expect(initialPayment).toHaveValue('15.000,50');
    await initialPayment.evaluate((input) => input.setSelectionRange(4, 4));
    await initialPayment.press('Backspace');
    await expect(initialPayment).toHaveValue('1.500,50');

    await form.locator('[name="payment_option"][value="full"]').check();
    await expect(form.locator('#initial-preview')).toHaveText('10.305,51');
    await expect(initialPayment).toBeDisabled();
    await form.locator('[name="payment_option"][value="partial"]').check();
    await initialPayment.fill('5000');
    await expect(initialPayment).toHaveValue('5.000');
    await initialPayment.fill('');
    await initialPayment.pressSequentially('15000');
    await expect(initialPayment).toHaveValue('15.000');
    await expect(form.locator('#initial-payment-error')).toHaveText('El dinero entregado no puede superar el valor de la compra.');
    await initialPayment.fill('5000');

    await weight.fill('13');
    await price.fill('786,69');
    await purity.fill('96');
    await expect(form.locator('#subtotal-preview')).toHaveText('10.226,97');
    await expect(form.locator('#initial-preview')).toHaveText('5.000,00');
    await expect(form.locator('#remaining-preview')).toHaveText('5.226,97');

    await price.fill('100');
    await expect(form.locator('#initial-payment-error')).toHaveText('El dinero entregado no puede superar el valor de la compra.');
    await expect(initialPayment).toHaveValue('5.000');
    await price.fill('786,69');
    await expect(form.locator('#initial-payment-error')).toBeHidden();

    await form.locator('[data-selected-client-card]').getByRole('button', {name: 'Quitar selección'}).click();
    await form.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(form.locator('[data-client-selection-error]')).toBeVisible();
    await expect(initialPayment).toHaveValue('5.000');
    await expect(form.locator('#initial-preview')).toHaveText('5.000,00');
    await expect(form.locator('#subtotal-preview')).toHaveText('10.226,97');
    await expect(form.locator('#remaining-preview')).toHaveText('5.226,97');

    await searchAndSelectClient(page, form, client.fullName);
    const idempotencyKey = await form.locator('[name="idempotency_key"]').inputValue();
    const action = await form.getAttribute('action');
    const csrfToken = await form.locator('[name="_token"]').inputValue();
    const databaseStatus = mysql('exists', process.env.CASH_RECEIPT_E2E_DB);
    console.log(`MySQL en navegador: ${JSON.stringify(databaseStatus)}`);
    expect(databaseStatus.exists).toBe(true);
    const beforeBalance = mysql('balance', process.env.CASH_RECEIPT_E2E_DB, '1').balance;

    await form.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();
    await expect(page.locator('body')).toContainText('Bs 10.226,97');
    await expect(page.locator('body')).toContainText('Bs 5.000,00');
    await expect(page.locator('body')).toContainText('Bs 5.226,97');

    const saved = mysql('receipt', process.env.CASH_RECEIPT_E2E_DB, idempotencyKey);
    expect(saved.weight_total).toBe('13.000000');
    expect(saved.price_per_gram).toBe('786.690000');
    expect(saved.gold_purity).toBe('96.000000');
    expect(saved.subtotal).toBe('10226.97');
    expect(saved.cancelled_total).toBe('5000.00');
    expect(saved.initial_payment_amount).toBe('5000.00');
    expect(saved.remaining_amount).toBe('5226.97');
    expect(saved.movement_amount).toBe('5000.00');
    expect(saved.movement_direction).toBe('expense');
    expect(Number(saved.payment_count)).toBe(1);
    expect(Number(saved.receipt_movement_count)).toBe(1);
    expect(Number(saved.receipt_count)).toBe(1);

    const duplicateResponse = await page.evaluate(async ({ actionUrl, csrf, paymentKey }) => {
        const body = new URLSearchParams({
            _token: csrf,
            idempotency_key: paymentKey,
            customer_mode: 'registered',
            client_id: String(client.id),
            material_origin: 'Murillo, La Paz',
            'items[0][material]': 'pepa',
            'items[0][weight_grams]': '13',
            'items[0][price_per_gram]': '786.69',
            'items[0][gold_purity]': '96',
            payment_option: 'partial',
            initial_payment_amount: '5000',
        });
        const response = await fetch(actionUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf },
            body,
        });

        return { status: response.status, url: response.url };
    }, { actionUrl: action, csrf: csrfToken, paymentKey: idempotencyKey });
    expect(duplicateResponse.status).toBe(200);
    expect(duplicateResponse.url).toContain('/recibos/');

    const afterBalance = mysql('balance', process.env.CASH_RECEIPT_E2E_DB, '1').balance;
    const savedAfterRetry = mysql('receipt', process.env.CASH_RECEIPT_E2E_DB, idempotencyKey);
    expect(savedAfterRetry.id).toBe(saved.id);
    expect(Number(savedAfterRetry.payment_count)).toBe(1);
    expect(Number(savedAfterRetry.receipt_movement_count)).toBe(1);
    expect(cents(beforeBalance) - cents(afterBalance)).toBe(500_000n);
});
