import { spawn, spawnSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { existsSync, readdirSync, rmSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { createAndSelectClient } from './client-helpers.js';

const runMysql = (...args) => {
    const child = spawn('php', ['tests/e2e/mysql-support.php', ...args], {env: process.env, stdio: ['ignore', 'pipe', 'pipe']});
    let stdout = '';
    let stderr = '';
    child.stdout.setEncoding('utf8').on('data', (chunk) => { stdout += chunk; });
    child.stderr.setEncoding('utf8').on('data', (chunk) => { stderr += chunk; });

    return new Promise((resolve, reject) => {
        child.on('error', reject);
        child.on('close', (code) => {
            if (code !== 0) {
                reject(new Error(stderr || stdout || `El proceso PHP terminó con código ${code}.`));
                return;
            }
            try {
                resolve(JSON.parse(stdout));
            } catch (error) {
                reject(error);
            }
        });
    });
};

const concurrentCalls = async (calls, barrier) => {
    const results = await Promise.allSettled(calls.map((args) => runMysql(...args, barrier)));
    const failure = results.find((result) => result.status === 'rejected');
    if (failure) throw failure.reason;

    return results.map((result) => result.value);
};

const ageClosedSessions = (database, email) => runMysql('age-closed-sessions', database, email);

const cleanupBarrier = (barrier) => {
    if (!existsSync('storage/app/testing')) return;
    for (const name of readdirSync('storage/app/testing')) {
        if (name.startsWith(`e2e-concurrency-${barrier}-`)) {
            rmSync(`storage/app/testing/${name}`, {force: true});
        }
    }
};

test('serializa compras y abonos con la misma clave bajo concurrencia MySQL', async ({ page }) => {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    expect(process.env.DB_DATABASE).toBe(database);
    const email = 'trabajador04@demo.local';

    await ageClosedSessions(database, email);
    await page.goto('/ingresar');
    await page.locator('input[name="email"]').fill(email);
    await page.locator('input[name="password"]').fill('Demo1234!');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/panel$/);

    const sessionId = String(mysqlQuery('session-user', database, email).id);
    expect(mysqlQuery('balance', database, sessionId).balance).toBe('20000.00');
    await page.goto(`/jornadas/${sessionId}/recibos/nuevo`);
    const purchaseForm = page.locator('[data-cash-receipt-form]');
    const client = await createAndSelectClient(page, purchaseForm, 'Cliente concurrencia MySQL');

    const receiptKey = randomUUID();
    const receiptBarrier = randomUUID();
    const payload = JSON.stringify({
        client_id: client.id,
        ounce_usd: '31.1035',
        exchange_rate: '1041.666667',
        discount_percent: '0',
        items: [
            {material: 'pepa', weight_grams: '1.000000', gold_purity: '96.000000', price_per_gram: '1000.000000'},
            {material: 'asogue', weight_grams: '2.000000', gold_purity: '96.000000', price_per_gram: '2000.000000'},
        ],
        payment_option: 'partial',
        initial_payment_amount: '1000.00',
        idempotency_key: receiptKey,
    });

    let receiptResults;
    try {
        receiptResults = await concurrentCalls([
            ['parallel-create-receipt', database, sessionId, email, payload],
            ['parallel-create-receipt', database, sessionId, email, payload],
        ], receiptBarrier);
    } finally {
        cleanupBarrier(receiptBarrier);
    }

    expect(receiptResults[0].receipt_id).toBe(receiptResults[1].receipt_id);
    expect(mysqlQuery('receipt-count', database, receiptKey).receipt_count).toBe(1);
    expect(mysqlQuery('receipt-items', database, receiptKey)).toHaveLength(2);
    expect(mysqlQuery('receipt-payment-count', database, receiptKey).payment_count).toBe(1);
    expect(Number(mysqlQuery('movement-count', database, sessionId).movement_count)).toBe(1);
    expect(mysqlQuery('balance', database, sessionId).balance).toBe('19000.00');

    const installmentKey = randomUUID();
    const paymentBarrier = randomUUID();
    let paymentResults;
    try {
        paymentResults = await concurrentCalls([
            ['parallel-record-installment', database, String(receiptResults[0].receipt_id), sessionId, email, '500.00', installmentKey],
            ['parallel-record-installment', database, String(receiptResults[0].receipt_id), sessionId, email, '500.00', installmentKey],
        ], paymentBarrier);
    } finally {
        cleanupBarrier(paymentBarrier);
    }

    expect(paymentResults[0].payment_id).toBe(paymentResults[1].payment_id);
    expect(mysqlQuery('receipt-count', database, receiptKey).receipt_count).toBe(1);
    expect(mysqlQuery('receipt-payment-count', database, receiptKey).payment_count).toBe(2);
    expect(Number(mysqlQuery('movement-count', database, sessionId).movement_count)).toBe(2);
    expect(mysqlQuery('balance', database, sessionId).balance).toBe('18500.00');

    await page.goto(`/jornadas/${sessionId}/recibos/${receiptResults[0].receipt_id}`);
    const finalInstallment = page.locator('form[action$="/abonos"]');
    await finalInstallment.locator('[name="amount"]').fill('1500');
    await finalInstallment.getByRole('button', { name: 'Registrar pago' }).click();
    await expect(page.locator('body')).toContainText('Pagado');
    expect(mysqlQuery('receipt-payment-count', database, receiptKey).payment_count).toBe(3);
    expect(Number(mysqlQuery('movement-count', database, sessionId).movement_count)).toBe(3);
    expect(mysqlQuery('balance', database, sessionId).balance).toBe('17000.00');
});

const mysqlQuery = (...args) => {
    const result = spawnSync('php', ['tests/e2e/mysql-support.php', ...args], {
        env: process.env,
        encoding: 'utf8',
    });
    if (result.error) throw result.error;
    if (result.status !== 0) throw new Error(result.stderr || result.stdout);

    return JSON.parse(result.stdout);
};
