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

const login = async (page) => {
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill('trabajador01@demo.local');
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);
};

const moneyCents = (amount) => {
    const [whole, fraction = '00'] = String(amount).split('.');
    return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0').slice(0, 2));
};

test('corrige el pago original hacia abajo y arriba en escritorio y móvil', async ({ page }) => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);
    await login(page);

    const before = mysql('balance', database, '1').balance;
    const movementsBefore = Number(mysql('movement-count', database, '1').movement_count);
    await page.goto('/jornadas/1/recibos/nuevo');
    const createForm = page.locator('[data-cash-receipt-form]');
    await createAndSelectClient(page, createForm, `Cliente corrección ${randomUUID().slice(0, 8)}`);
    await createForm.locator('#material').selectOption('pepa');
    await createForm.locator('#weight').fill('1');
    await createForm.locator('#purity').fill('91,6');
    await createForm.locator('#price').fill('1000');
    await createForm.locator('[name="payment_option"][value="full"]').check();
    const receiptKey = await createForm.locator('[name="idempotency_key"]').inputValue();
    await createForm.getByRole('button', { name: 'Confirmar compra y dinero entregado' }).click();
    await expect(page.getByRole('heading', { name: /^Recibo / })).toBeVisible();

    const receiptUrl = page.url();
    const created = mysql('receipt', database, receiptKey);
    expect(created.subtotal).toBe('1000.00');
    expect(created.initial_payment_amount).toBe('1000.00');
    expect(created.movement_amount).toBe('1000.00');
    expect(Number(created.payment_count)).toBe(1);

    await page.getByRole('link', { name: /Editar recibo/ }).click();
    await page.setViewportSize({ width: 390, height: 844 });
    const editForm = page.locator('[data-cash-receipt-form]');
    await expect(editForm.locator('[name="payment_option"]')).toHaveCount(0);
    await expect(editForm.locator('[data-financial-confirmation]')).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true);

    await editForm.locator('[data-item-action="edit"]').first().click();
    await editForm.locator('#price').fill('900');
    await editForm.getByRole('button', { name: 'Guardar cambios de la barra' }).click();
    await expect(editForm.locator('#subtotal-preview')).toHaveText('900,00');
    await expect(editForm.locator('[data-receipt-correction-delta]')).toHaveText('-100,00');
    await expect(editForm.locator('[data-cash-correction-effect]')).toHaveText('Aumenta Bs 100,00');
    await expect(editForm.locator('[data-financial-confirmation]')).toBeVisible();
    await editForm.locator('[data-financial-confirmation-checkbox]').check();
    await editForm.locator('[name="reason"]').fill('Corregir importe entregado por error');
    await editForm.getByRole('button', { name: 'Guardar cambios del recibo' }).click();
    await expect(page).toHaveURL(receiptUrl);
    const correctedDown = mysql('receipt', database, receiptKey);
    expect(correctedDown.subtotal).toBe('900.00');
    expect(correctedDown.cancelled_total).toBe('900.00');
    expect(correctedDown.initial_payment_amount).toBe('900.00');
    expect(correctedDown.movement_amount).toBe('900.00');
    expect(correctedDown.remaining_amount).toBe('0.00');
    expect(Number(correctedDown.payment_count)).toBe(1);
    expect(Number(mysql('movement-count', database, '1').movement_count)).toBe(movementsBefore + 1);
    expect(moneyCents(mysql('balance', database, '1').balance)).toBe(moneyCents(before) - 90_000n);

    await page.getByRole('link', { name: /Editar recibo/ }).click();
    await page.setViewportSize({ width: 1440, height: 900 });
    const secondEditForm = page.locator('[data-cash-receipt-form]');
    await secondEditForm.locator('[data-item-action="edit"]').first().click();
    await secondEditForm.locator('#price').fill('1100');
    await secondEditForm.getByRole('button', { name: 'Guardar cambios de la barra' }).click();
    await expect(secondEditForm.locator('#subtotal-preview')).toHaveText('1.100,00');
    await expect(secondEditForm.locator('[data-receipt-correction-delta]')).toHaveText('+200,00');
    await expect(secondEditForm.locator('[data-cash-correction-effect]')).toHaveText('Disminuye Bs 200,00');
    await secondEditForm.locator('[data-financial-confirmation-checkbox]').check();
    await secondEditForm.locator('[name="reason"]').fill('Corregir importe entregado por error');
    await secondEditForm.getByRole('button', { name: 'Guardar cambios del recibo' }).click();
    await expect(page).toHaveURL(receiptUrl);

    const correctedUp = mysql('receipt', database, receiptKey);
    expect(correctedUp.subtotal).toBe('1100.00');
    expect(correctedUp.cancelled_total).toBe('1100.00');
    expect(correctedUp.initial_payment_amount).toBe('1100.00');
    expect(correctedUp.movement_amount).toBe('1100.00');
    expect(correctedUp.remaining_amount).toBe('0.00');
    expect(Number(correctedUp.payment_count)).toBe(1);
    expect(Number(mysql('movement-count', database, '1').movement_count)).toBe(movementsBefore + 1);
});
