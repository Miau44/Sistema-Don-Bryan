import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const database = `sistema_oro_e2e_${process.pid}_${Date.now()}`;
const env = {
    ...process.env,
    CASH_RECEIPT_E2E_DB: database,
    CASH_MANAGEMENT_CONTRIBUTIONS_ENABLED: 'true',
    CACHE_STORE: 'array',
};
const playwrightCli = fileURLToPath(new URL('../../node_modules/@playwright/test/cli.js', import.meta.url));
const child = spawn(process.execPath, [playwrightCli, 'test', '--config=playwright.config.js'], {
    env,
    stdio: 'inherit',
});

child.on('error', (error) => {
    console.error(error);
    process.exitCode = 1;
});
child.on('exit', (code, signal) => {
    process.exitCode = code ?? (signal ? 1 : 0);
});
