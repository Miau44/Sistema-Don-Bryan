import { mkdirSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { createAndSelectClient } from './client-helpers.js';
import { setQuoteForUnitPrice } from './gold-pricing-helpers.js';

const checkNoHorizontalOverflow = async (page, tableSelector = null) => {
    const dimensions = await page.evaluate((selector) => {
        const table = selector ? document.querySelector(selector) : null;
        return {
            pageWidth: document.documentElement.scrollWidth,
            viewportWidth: document.documentElement.clientWidth,
            tableWidth: table?.scrollWidth ?? 0,
            tableViewportWidth: table?.clientWidth ?? 0,
        };
    }, tableSelector);

    expect(dimensions.pageWidth).toBeLessThanOrEqual(dimensions.viewportWidth);
    if (tableSelector) expect(dimensions.tableWidth).toBeLessThanOrEqual(dimensions.tableViewportWidth);
};

const expectDialogCentered = async (dialog, width, height) => {
    const position = await dialog.evaluate((element) => {
        const box = element.getBoundingClientRect();
        return {
            centerX: box.x + box.width / 2,
            centerY: box.y + box.height / 2,
            position: getComputedStyle(element).position,
            backdrop: getComputedStyle(element, '::backdrop').backgroundColor,
        };
    });

    expect(position.position).toBe('fixed');
    expect(Math.abs(position.centerX - width / 2)).toBeLessThanOrEqual(2);
    expect(Math.abs(position.centerY - height / 2)).toBeLessThanOrEqual(2);
    expect(position.backdrop).toContain('rgba');
};

test('mantiene visible el cliente y adapta compra, listado y perfil en escritorio, tablet y móvil', async ({ page }) => {
    await page.setViewportSize({ width: 1920, height: 1080 });
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill('trabajador01@demo.local');
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);

    await page.goto('/jornadas/1/recibos/nuevo');
    const form = page.locator('[data-cash-receipt-form]');
    await expect(form).toBeVisible();
    await setQuoteForUnitPrice(form, 1250, 91.6);
    await form.locator('#material').selectOption('pepa');
    await form.locator('#weight').fill('2,5');
    await form.locator('#purity').fill('91,6');

    const dialog = page.locator('[data-new-client-dialog]');
    await form.locator('[data-open-client-modal]').click();
    await expect(dialog).toBeVisible();
    await expectDialogCentered(dialog, 1920, 1080);
    mkdirSync('storage/app/testing/ux', { recursive: true });
    await page.screenshot({ path: 'storage/app/testing/ux/modal-1920.png', fullPage: true });
    await dialog.locator('[data-close-client-modal]').first().click();
    await expect(dialog).not.toBeVisible();

    const clientName = `Cliente interfaz ${Date.now()}`;
    const ci = `UX-${Date.now()}`;
    const client = await createAndSelectClient(page, form, clientName, ci);
    await expect(form.locator('#material')).toHaveValue('pepa');
    await expect(form.locator('#weight')).toHaveValue('2,5');
    await expect(form.locator('#purity')).toHaveValue('91,6');
    await expect(form.locator('#price')).toHaveValue('1.250,00');

    const card = form.locator('[data-selected-client-card]');
    await expect(card).toBeVisible();
    await expect(card.getByRole('heading', { name: client.fullName })).toBeVisible();
    await expect(card).toContainText(`CI: ${ci}`);
    await expect(card.getByRole('button', { name: 'Cambiar cliente' })).toBeVisible();
    await expect(card.getByRole('button', { name: 'Quitar selección' })).toBeVisible();
    await form.getByRole('button', { name: 'Guardar ítem y agregar otro' }).click();
    await expect(form.locator('[data-cash-receipt-items] tr')).toHaveCount(1);

    const viewports = [
        { width: 1920, height: 1080, name: '1920' },
        { width: 1366, height: 768, name: '1366' },
        { width: 1024, height: 768, name: 'tablet-1024' },
        { width: 768, height: 1024, name: 'tablet-768' },
        { width: 390, height: 844, name: 'movil-390' },
    ];

    for (const viewport of viewports) {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        await page.waitForTimeout(250);
        if (viewport.width <= 1023) await expect(page.locator('.app-sidebar')).not.toHaveClass(/is-open/);
        await checkNoHorizontalOverflow(page, '.cash-receipt-table');
        await expect(card).toBeVisible();
        await page.screenshot({ path: `storage/app/testing/ux/compra-${viewport.name}.png`, fullPage: true });

        if (viewport.width <= 1024) {
            await form.locator('[data-open-client-modal]').click();
            await expect(dialog).toBeVisible();
            await expectDialogCentered(dialog, viewport.width, viewport.height);
            if (viewport.width === 390) await page.screenshot({ path: 'storage/app/testing/ux/modal-movil-390.png', fullPage: true });
            await dialog.locator('[data-close-client-modal]').first().click();
            await expect(card).toBeVisible();
        }
    }

    await card.getByRole('button', { name: 'Cambiar cliente' }).click();
    await expect(form.locator('[data-client-search]')).toBeFocused();
    await card.getByRole('button', { name: 'Quitar selección' }).click();
    await expect(card).toBeHidden();
    await expect(form.locator('[data-client-id]')).toHaveValue('');

    for (const viewport of viewports) {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        await page.goto('/clientes');
        await expect(page.locator('.client-index-table')).toBeVisible();
        await checkNoHorizontalOverflow(page, '.client-index-table');
        await expect(page.getByText(client.fullName)).toBeVisible();
        if (viewport.width <= 768) await page.screenshot({ path: `storage/app/testing/ux/clientes-${viewport.name}.png`, fullPage: true });

        await page.goto(`/clientes/${client.id}`);
        await expect(page.locator('.client-history-table')).toBeVisible();
        await checkNoHorizontalOverflow(page, '.client-history-table');
        await page.screenshot({ path: `storage/app/testing/ux/perfil-${viewport.name}.png`, fullPage: true });
    }
});
