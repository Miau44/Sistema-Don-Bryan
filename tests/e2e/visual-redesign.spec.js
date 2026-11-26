import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';

test('captura el rediseño del sistema y genera un Reporte Diario PDF de demostración', async ({ page }) => {
    const output = join(process.cwd(), 'storage', 'app', 'testing', 'visual');
    mkdirSync(output, { recursive: true });
    await page.setViewportSize({ width: 1440, height: 1000 });

    await page.goto('/ingresar');
    await page.screenshot({ path: join(output, '01-ingreso.png'), fullPage: true });
    await page.locator('input[name="email"]').fill('trabajador01@demo.local');
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);

    await page.screenshot({ path: join(output, '02-panel-principal.png'), fullPage: true });
    await page.locator('.nav-group summary').nth(0).click();
    await page.locator('.nav-group summary').nth(1).click();
    await page.locator('#app-sidebar').screenshot({ path: join(output, '03-menu-lateral-abierto.png') });
    await page.locator('.topbar-profile').click();
    await expect(page).toHaveURL(/\/perfil$/);
    await expect(page.getByRole('heading', { name: 'Mi perfil' })).toBeVisible();
    await page.screenshot({ path: join(output, '10-mi-perfil.png'), fullPage: true });

    await page.goto('/jornadas/1/recibos/nuevo');
    await expect(page.locator('[data-cash-receipt-form]')).toBeVisible();
    await page.screenshot({ path: join(output, '04-compra-de-oro.png'), fullPage: true });

    await page.goto('/jornadas/1');
    await expect(page.locator('[data-cash-movement-form]')).toBeVisible();
    await page.locator('[data-cash-movement-form]').screenshot({ path: join(output, '06-movimiento-de-dinero.png') });
    const countSection = page.locator('.report-section').filter({ has: page.getByRole('heading', { name: 'Conteo de efectivo en bolivianos' }) });
    await expect(countSection).toBeVisible();
    await countSection.screenshot({ path: join(output, '07-conteo-de-efectivo.png') });
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: join(output, '05-reporte-diario.png') });

    const pdf = await page.request.get('/jornadas/1/pdf');
    expect(pdf.ok()).toBeTruthy();
    expect(pdf.headers()['content-type']).toContain('application/pdf');
    writeFileSync(join(output, 'reporte-diario-demo.pdf'), await pdf.body());

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/panel');
    await page.screenshot({ path: join(output, '08-panel-movil.png'), fullPage: true });
    await page.getByRole('button', { name: 'Abrir menú' }).click();
    await expect(page.locator('#app-sidebar')).toHaveClass(/is-open/);
    await page.locator('.nav-group summary').nth(0).click();
    await page.locator('.nav-group summary').nth(1).click();
    await page.screenshot({ path: join(output, '09-menu-movil-abierto.png') });
});
