import { spawnSync } from 'node:child_process';

const run = (command, args, env = process.env) => {
    const result = spawnSync(command, args, { env, encoding: 'utf8', stdio: 'inherit' });
    if (result.error) throw result.error;
    if (result.status !== 0) throw new Error(`${command} ${args.join(' ')} terminó con código ${result.status}`);
};

export default async function globalSetup() {
    const database = process.env.CASH_RECEIPT_E2E_DB;
    if (!/^sistema_oro_e2e_[a-z0-9_]+$/i.test(database ?? '')) {
        throw new Error('Nombre inesperado para la base temporal de Playwright.');
    }

    run('php', ['tests/e2e/mysql-support.php', 'create', database]);
    const env = { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'mysql', DB_DATABASE: database };

    try {
        run('php', ['artisan', 'migrate', '--force', '--seed'], env);
        run('php', ['artisan', 'db:seed', '--class=Database\\Seeders\\OwnerDemonstrationSeeder', '--force'], env);
        const check = spawnSync('php', ['tests/e2e/mysql-support.php', 'exists', database], {
            env,
            encoding: 'utf8',
        });
        if (check.status !== 0) throw new Error(check.stderr || 'No se pudo confirmar la base temporal.');
        console.log(`MySQL de preparación: ${check.stdout.trim()}`);
    } catch (error) {
        run('php', ['tests/e2e/mysql-support.php', 'drop', database]);
        throw error;
    }
}
