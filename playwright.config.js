import { defineConfig } from '@playwright/test';

const testDatabase = process.env.CASH_RECEIPT_E2E_DB;
if (!/^sistema_oro_e2e_[a-z0-9_]+$/i.test(testDatabase ?? '')) {
    throw new Error('Ejecuta las pruebas con npm run test:e2e para crear una base temporal aislada.');
}
process.env.CASH_RECEIPT_E2E_DB = testDatabase;
process.env.APP_ENV = 'local';
process.env.DB_CONNECTION = 'mysql';
process.env.DB_DATABASE = testDatabase;

export default defineConfig({
    testDir: './tests/e2e',
    globalSetup: './tests/e2e/global-setup.js',
    globalTeardown: './tests/e2e/global-teardown.js',
    workers: 1,
    timeout: 60_000,
    expect: { timeout: 10_000 },
    reporter: 'list',
    use: {
        baseURL: 'http://127.0.0.1:8093',
        browserName: 'chromium',
        headless: true,
    },
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8093',
        url: 'http://127.0.0.1:8093/ingresar',
        reuseExistingServer: false,
        timeout: 120_000,
        env: {
            ...process.env,
            APP_ENV: 'local',
            DB_CONNECTION: 'mysql',
            DB_DATABASE: testDatabase,
        },
    },
});
