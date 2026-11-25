import { spawnSync } from 'node:child_process';

export default async function globalTeardown() {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    if (!/^sistema_oro_e2e_[a-z0-9_]+$/i.test(database ?? '')) return;

    console.log(`Retirando base temporal: ${database}`);

    const result = spawnSync('php', ['tests/e2e/mysql-support.php', 'drop', database], {
        env: process.env,
        encoding: 'utf8',
        stdio: 'inherit',
    });
    if (result.error) throw result.error;
    if (result.status !== 0) throw new Error(`No se pudo retirar la base temporal ${database}.`);
}
