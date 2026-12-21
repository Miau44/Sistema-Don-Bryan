import { expect } from '@playwright/test';

export async function createAndSelectClient(page, form, name, ci = `TEST-${Date.now()}-${Math.floor(Math.random() * 10000)}`) {
    await form.locator('[data-open-client-modal]').click();
    const dialog = page.locator('[data-new-client-dialog]');
    const clientName = String(name).replace(/[^a-zA-Z0-9 ]/g, ' ').trim().slice(0, 70) || 'Cliente E2E';
    await dialog.locator('[name="given_names"]').fill(clientName);
    await dialog.locator('[name="paternal_surname"]').fill('Prueba');
    await dialog.locator('[name="maternal_surname"]').fill('E2E');
    await dialog.locator('[name="ci"]').fill(String(ci));
    await dialog.locator('[name="phone"]').fill('70000000');
    await dialog.locator('[name="department"]').selectOption('La Paz');
    await dialog.locator('[name="municipality"]').fill('La Paz');
    await dialog.locator('[name="activity"]').selectOption('productor_minero');
    await dialog.getByRole('button', {name: 'Guardar y seleccionar'}).click();
    await expect(dialog).not.toBeVisible();
    await expect(form.locator('[name="client_id"]')).not.toHaveValue('');
    const selectedCard = form.locator('[data-selected-client-card]');
    await expect(selectedCard).toBeVisible();
    await expect(selectedCard).toContainText(clientName);
    await form.locator('[name="material_origin"]').fill('Murillo, La Paz');
    await expect(selectedCard).toContainText(`CI: ${ci}`);
    await expect(selectedCard).toContainText('Celular: 70000000');
    await expect(selectedCard).toContainText('Ubicación del cliente: La Paz, La Paz');

    return {
        id: Number(await form.locator('[name="client_id"]').inputValue()),
        fullName: await form.locator('[name="customer_name"]').inputValue(),
        ci: String(ci),
    };
}

export async function searchAndSelectClient(page, form, query) {
    await form.locator('[data-client-search]').fill(query);
    const checkbox = form.locator('[data-client-results] input[type="checkbox"]').first();
    await expect(checkbox).toBeVisible();
    await checkbox.check();
    await expect(form.locator('[data-client-id]')).not.toHaveValue('');
}
