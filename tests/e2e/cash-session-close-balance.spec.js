import { mkdirSync, writeFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { expect, test } from '@playwright/test';

const login = async (page, email) => {
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill(email);
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);
};

test('advierte la diferencia física antes de cerrar y conserva la rectificación administrativa', async ({ page, browser }) => {
    const output = 'storage/app/testing/visual/11-resumen-cierre-diferencia.png';
    mkdirSync('storage/app/testing/visual', { recursive: true });
    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page, 'trabajador05@demo.local');
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);
    const ageResult = spawnSync('php', ['tests/e2e/mysql-support.php', 'age-closed-sessions', database, 'trabajador05@demo.local'], {
        env: process.env,
        encoding: 'utf8',
    });
    if (ageResult.status !== 0) throw new Error(ageResult.stderr || ageResult.stdout);
    await page.goto('/jornadas');

    const opening = page.locator('form[action$="/jornadas"]').first();
    await opening.locator('[name="opening_amount"]').fill('20000');
    await opening.locator('[name="opening_observations"]').fill('Saldo físico confirmado para la prueba de cierre.');
    await opening.getByRole('button', { name: 'Confirmar saldo y abrir' }).click();
    await expect(page).toHaveURL(/\/jornadas\/\d+$/);
    const sessionId = Number(page.url().match(/\/jornadas\/(\d+)$/)[1]);

    const closeForm = page.locator('form[action$="/cierre"]');
    await expect(closeForm).toBeVisible();
    await expect(closeForm.locator('#difference-warning')).toBeVisible();
    await expect(closeForm.locator('#difference-expected')).toHaveText('20.000,00');
    await expect(closeForm.locator('#difference-counted')).toHaveText('0,00');
    await expect(closeForm.locator('#difference-amount')).toHaveText('-20.000,00');
    await expect(closeForm.locator('[name="confirm_difference"]')).toBeVisible();
    await page.screenshot({ path: output, fullPage: true });

    await closeForm.locator('[name="observations"]').fill('El conteo físico al cierre dio cero; se escala para revisión administrativa.');
    await closeForm.locator('[name="handed_by_document"]').fill('11111106');
    await closeForm.locator('[name="received_by_name"]').fill('Revisora de caja');
    await closeForm.locator('[name="received_by_document"]').fill('22222206');
    await closeForm.locator('[name="confirm_difference"]').check();
    await closeForm.getByRole('button', { name: 'Confirmar conteo y cerrar jornada' }).click();
    await expect(page.getByRole('heading', { name: 'Resumen del cierre' })).toBeVisible();
    await expect(page.locator('body')).toContainText('-20.000,00');
    await expect(page.locator('body')).toContainText('El conteo físico al cierre dio cero');
    await expect(page.locator('body')).not.toContainText('Caja en vivo');

    const managerPage = await browser.newPage();
    await login(managerPage, 'admin@demo.local');
    await managerPage.goto(`/jornadas/${sessionId}`);
    await managerPage.locator('details summary').filter({ hasText: 'Rectificar conteo con autorización administrativa' }).click();
    const rectifyForm = managerPage.locator(`form[action$="/jornadas/${sessionId}/rectificar-conteo"]`);
    await rectifyForm.locator('[name="corrected_amount"]').fill('20000');
    await rectifyForm.locator('[name="reason"]').fill('Se comprobó el efectivo físico con el acta de arqueo firmada.');
    await rectifyForm.getByRole('button', { name: 'Guardar rectificación auditada' }).click();
    await expect(managerPage.locator('body')).toContainText('El conteo original se conserva');
    await expect(managerPage.locator('body')).toContainText('Conteo efectivo rectificado: Bs 20.000,00');
    await expect(managerPage.locator('body')).toContainText('Conteo original: Bs 0,00');
    const pdf = await managerPage.request.get(`/jornadas/${sessionId}/pdf`);
    expect(pdf.ok()).toBeTruthy();
    writeFileSync('storage/app/testing/visual/reporte-cierre-diferencia-demo.pdf', await pdf.body());
    await managerPage.close();
});
