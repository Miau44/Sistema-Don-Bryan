<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
Dotenv::createImmutable($root)->safeLoad();

$readConfig = static function (string $key, string $default = ''): string {
    $value = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);

    return $value === false || $value === null ? $default : (string) $value;
};

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=mysql;charset=utf8mb4',
    $readConfig('DB_HOST', '127.0.0.1'),
    $readConfig('DB_PORT', '3306'),
);
$pdo = new PDO($dsn, $readConfig('DB_USERNAME', 'root'), $readConfig('DB_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

$command = $argv[1] ?? '';
$database = $argv[2] ?? '';
if (! preg_match('/^sistema_oro_e2e_[a-z0-9_]+$/i', $database)) {
    fwrite(STDERR, "Nombre de base temporal no permitido.\n");
    exit(2);
}

if ($command === 'create') {
    $exists = $pdo->prepare('SELECT 1 FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
    $exists->execute([$database]);
    if ($exists->fetchColumn()) {
        fwrite(STDERR, "La base temporal ya existe; no se modificó.\n");
        exit(3);
    }
    $pdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    fwrite(STDOUT, "Base temporal MySQL creada: {$database}.\n");
    exit(0);
}

if ($command === 'drop') {
    $pdo->exec("DROP DATABASE IF EXISTS `{$database}`");
    fwrite(STDOUT, "Base temporal MySQL retirada: {$database}.\n");
    exit(0);
}

if ($command === 'exists') {
    $exists = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
    $exists->execute([$database]);
    $server = $pdo->query('SELECT @@hostname AS hostname, @@port AS port, @@server_id AS server_id')->fetch();
    fwrite(STDOUT, json_encode([
        'exists' => (int) $exists->fetchColumn() === 1,
        'database' => $database,
        'hostname' => $server['hostname'],
        'port' => $server['port'],
        'server_id' => $server['server_id'],
        'configured_host' => $readConfig('DB_HOST', '127.0.0.1'),
        'configured_port' => $readConfig('DB_PORT', '3306'),
    ], JSON_THROW_ON_ERROR)."\n");
    exit(0);
}

$applicationDatabase = $readConfig('DB_DATABASE');
if ($applicationDatabase !== $database) {
    fwrite(STDERR, "La conexión de consulta no apunta a la base temporal esperada.\n");
    exit(4);
}

$pdo->exec("USE `{$database}`");
$waitAtConcurrencyBarrier = static function (string $token) use ($root): void {
    if (! preg_match('/^[0-9a-f-]{36}$/i', $token)) {
        fwrite(STDERR, "Se requiere una clave de barrera valida.\n");
        exit(29);
    }
    $directory = $root.'/storage/app/testing';
    if (! is_dir($directory)) {
        mkdir($directory, 0777, true);
    }
    $prefix = $directory.'/e2e-concurrency-'.$token;
    file_put_contents($prefix.'-'.getmypid().'.ready', 'ready', LOCK_EX);
    $deadline = microtime(true) + 30;
    do {
        if (count(glob($prefix.'-*.ready') ?: []) >= 2) {
            return;
        }
        usleep(10_000);
    } while (microtime(true) < $deadline);

    fwrite(STDERR, "Las solicitudes concurrentes no llegaron a la barrera.\n");
    exit(30);
};

if ($command === 'parallel-create-receipt') {
    $sessionId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    $email = $argv[4] ?? '';
    $payload = json_decode($argv[5] ?? '', true, flags: JSON_THROW_ON_ERROR);
    if (! $sessionId || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! is_array($payload)) {
        fwrite(STDERR, "Los datos de compra concurrente no son validos.\n");
        exit(31);
    }

    $application = require $root.'/bootstrap/app.php';
    $application->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $session = App\Models\CashSession::query()->findOrFail($sessionId);
    $user = App\Models\User::query()->where('email', $email)->firstOrFail();
    $waitAtConcurrencyBarrier($argv[6] ?? '');
    $receipt = app(App\Services\CashReceiptService::class)->create($session, $user, $payload);
    fwrite(STDOUT, json_encode(['receipt_id' => $receipt->id], JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'parallel-record-installment') {
    $receiptId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    $sessionId = filter_var($argv[4] ?? null, FILTER_VALIDATE_INT);
    $email = $argv[5] ?? '';
    $amount = $argv[6] ?? '';
    $idempotencyKey = $argv[7] ?? '';
    if (! $receiptId || ! $sessionId || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Los datos de abono concurrente no son validos.\n");
        exit(32);
    }

    $application = require $root.'/bootstrap/app.php';
    $application->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $receipt = App\Models\CashReceipt::query()->findOrFail($receiptId);
    $session = App\Models\CashSession::query()->findOrFail($sessionId);
    $user = App\Models\User::query()->where('email', $email)->firstOrFail();
    $waitAtConcurrencyBarrier($argv[8] ?? '');
    $payment = app(App\Services\CashReceiptPaymentService::class)->recordInstallment($receipt, $session, $user, $amount, $idempotencyKey);
    fwrite(STDOUT, json_encode(['payment_id' => $payment->id], JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'rebackfill-receipt-items') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de recibo valida.\n");
        exit(27);
    }
    $receiptQuery = $pdo->prepare('SELECT id FROM cash_receipts WHERE idempotency_key = ?');
    $receiptQuery->execute([$idempotencyKey]);
    $receiptId = $receiptQuery->fetchColumn();
    if ($receiptId === false) {
        fwrite(STDERR, "No se encontro el recibo de prueba.\n");
        exit(28);
    }
    $delete = $pdo->prepare('DELETE FROM cash_receipt_items WHERE cash_receipt_id = ?');
    $delete->execute([$receiptId]);

    $application = require $root.'/bootstrap/app.php';
    $application->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $migration = require $root.'/database/migrations/2026_12_01_000001_create_cash_receipt_items_table.php';
    $migration->up();
    $migration->up();

    $itemsQuery = $pdo->prepare('SELECT position, material, weight_grams, gold_purity, price_per_gram, subtotal FROM cash_receipt_items WHERE cash_receipt_id = ? ORDER BY position, id');
    $itemsQuery->execute([$receiptId]);
    fwrite(STDOUT, json_encode($itemsQuery->fetchAll(), JSON_THROW_ON_ERROR));
    exit(0);
}
if ($command === 'age-closed-sessions') {
    $email = $argv[3] ?? '';
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Se requiere el correo del trabajador de prueba.\n");
        exit(24);
    }
    // Only the isolated E2E database can reach this fixture helper.
    $query = $pdo->prepare("UPDATE cash_sessions SET work_date = DATE_SUB(work_date, INTERVAL 1 DAY) WHERE status = 'closed' AND cash_drawer_id IN (SELECT cash_drawer_id FROM cash_drawer_assignments WHERE user_id = (SELECT id FROM users WHERE email = ?))");
    $query->execute([$email]);
    fwrite(STDOUT, json_encode(['aged_sessions' => $query->rowCount()], JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'balance') {
    $sessionId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    if (! $sessionId) {
        fwrite(STDERR, "Se requiere el identificador de la jornada.\n");
        exit(5);
    }
    $query = $pdo->prepare("SELECT CAST(b.opening_amount + COALESCE(SUM(CASE WHEN m.direction = 'income' THEN m.amount ELSE -m.amount END), 0.00) AS DECIMAL(18,2)) AS balance FROM cash_session_balances AS b LEFT JOIN cash_movements AS m ON m.cash_session_id = b.cash_session_id AND m.currency_code = b.currency_code WHERE b.cash_session_id = ? AND b.currency_code = 'BOB' GROUP BY b.cash_session_id, b.opening_amount");
    $query->execute([$sessionId]);
    $balance = $query->fetchColumn();
    if ($balance === false) {
        fwrite(STDERR, "No se encontró saldo para la jornada.\n");
        exit(6);
    }
    fwrite(STDOUT, json_encode(['balance' => $balance], JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'receipt-count') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de recibo valida.\n");
        exit(25);
    }
    $query = $pdo->prepare('SELECT COUNT(*) FROM cash_receipts WHERE idempotency_key = ?');
    $query->execute([$idempotencyKey]);
    fwrite(STDOUT, json_encode(['receipt_count' => (int) $query->fetchColumn()], JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'receipt-items') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de recibo valida.\n");
        exit(26);
    }
    $query = $pdo->prepare('SELECT items.position, items.material, items.weight_grams, items.gold_purity, items.price_per_gram, items.subtotal FROM cash_receipt_items AS items INNER JOIN cash_receipts AS receipts ON receipts.id = items.cash_receipt_id WHERE receipts.idempotency_key = ? ORDER BY items.position, items.id');
    $query->execute([$idempotencyKey]);
    fwrite(STDOUT, json_encode($query->fetchAll(), JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'receipt-payment-count') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de recibo valida.\n");
        exit(33);
    }
    $query = $pdo->prepare('SELECT COUNT(*) FROM cash_receipt_payments AS payments INNER JOIN cash_receipts AS receipts ON receipts.id = payments.cash_receipt_id WHERE receipts.idempotency_key = ?');
    $query->execute([$idempotencyKey]);
    fwrite(STDOUT, json_encode(['payment_count' => (int) $query->fetchColumn()], JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'cash-count') {
    $sessionId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    if (! $sessionId) {
        fwrite(STDERR, "Se requiere el identificador de la jornada.\n");
        exit(22);
    }
    $query = $pdo->prepare("SELECT counted_amount, denomination_counts, denomination_bundles FROM cash_session_counts WHERE cash_session_id = ? AND currency_code = 'BOB'");
    $query->execute([$sessionId]);
    $count = $query->fetch();
    if ($count === false) {
        fwrite(STDERR, "No se encontró el conteo de efectivo en MySQL.\n");
        exit(23);
    }
    fwrite(STDOUT, json_encode($count, JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'cash-movement') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de movimiento vÃ¡lida.\n");
        exit(18);
    }
    $query = $pdo->prepare('SELECT id, cash_session_id, direction, amount, movement_reason, counterparty_user_id, counterparty_name, counterparty_branch_id, received_branch_name, sent_branch_name, source_type FROM cash_movements WHERE idempotency_key = ?');
    $query->execute([$idempotencyKey]);
    $movement = $query->fetch();
    if ($movement === false) {
        fwrite(STDERR, "No se encontrÃ³ el movimiento en MySQL.\n");
        exit(19);
    }
    fwrite(STDOUT, json_encode($movement, JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'movement-count') {
    $sessionId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    if (! $sessionId) {
        fwrite(STDERR, "Se requiere el identificador de la jornada.\n");
        exit(20);
    }
    $query = $pdo->prepare("SELECT COUNT(*) AS movement_count, COALESCE(SUM(source_type = 'manual'), 0) AS manual_count FROM cash_movements WHERE cash_session_id = ?");
    $query->execute([$sessionId]);
    fwrite(STDOUT, json_encode($query->fetch(), JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'transfer-request-count') {
    $sessionId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    if (! $sessionId) {
        fwrite(STDERR, "Se requiere el identificador de la jornada.\n");
        exit(21);
    }
    $query = $pdo->prepare('SELECT COUNT(*) AS request_count FROM cash_transfer_requests WHERE cash_session_id = ?');
    $query->execute([$sessionId]);
    fwrite(STDOUT, json_encode($query->fetch(), JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'session-user') {
    $email = $argv[3] ?? '';
    $query = $pdo->prepare("SELECT s.id, s.status, d.branch_id, b.code AS branch_code, b.name AS branch_name FROM cash_sessions AS s INNER JOIN users AS u ON u.id = s.user_id INNER JOIN cash_drawers AS d ON d.id = s.cash_drawer_id INNER JOIN branches AS b ON b.id = d.branch_id WHERE u.email = ? AND s.status = 'open' ORDER BY s.id DESC LIMIT 1");
    $query->execute([$email]);
    $session = $query->fetch();
    if ($session === false) {
        fwrite(STDERR, "No se encontrÃ³ una jornada abierta para el usuario.\n");
        exit(10);
    }
    fwrite(STDOUT, json_encode($session, JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'branch') {
    $code = $argv[3] ?? '';
    $query = $pdo->prepare('SELECT id, code, name FROM branches WHERE code = ? AND is_active = 1');
    $query->execute([$code]);
    $branch = $query->fetch();
    if ($branch === false) {
        fwrite(STDERR, "No se encontrÃ³ la sucursal activa.\n");
        exit(11);
    }
    fwrite(STDOUT, json_encode($branch, JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'receipt') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de idempotencia válida.\n");
        exit(7);
    }
    $query = $pdo->prepare("SELECT r.id, r.cash_session_id, r.weight_total, r.price_per_gram, r.gold_purity, r.ounce_usd, r.exchange_rate, r.discount_percent, r.pricing_applied_at, r.subtotal, r.cancelled_total, r.advance_amount, CAST(r.subtotal - r.cancelled_total AS DECIMAL(18,2)) AS remaining_amount, p.amount AS initial_payment_amount, m.amount AS movement_amount, m.direction AS movement_direction, (SELECT COUNT(*) FROM cash_receipt_payments AS all_payments WHERE all_payments.cash_receipt_id = r.id) AS payment_count, (SELECT COUNT(*) FROM cash_movements AS all_movements WHERE all_movements.source_type = 'receipt' AND all_movements.source_id = CAST(r.id AS CHAR)) AS receipt_movement_count, (SELECT COUNT(*) FROM cash_movements AS payment_movements INNER JOIN cash_receipt_payments AS payments ON payments.cash_movement_id = payment_movements.id WHERE payments.cash_receipt_id = r.id AND payment_movements.source_type = 'receipt_payment') AS receipt_payment_movement_count, (SELECT COUNT(*) FROM cash_receipts AS all_receipts WHERE all_receipts.idempotency_key = r.idempotency_key) AS receipt_count FROM cash_receipts AS r LEFT JOIN cash_movements AS m ON m.id = r.cash_movement_id LEFT JOIN cash_receipt_payments AS p ON p.cash_receipt_id = r.id AND p.payment_type = 'initial' WHERE r.idempotency_key = ?");
    $query->execute([$idempotencyKey]);
    $receipt = $query->fetch();
    if ($receipt === false) {
        fwrite(STDERR, "No se encontró el recibo en MySQL.\n");
        exit(8);
    }
    fwrite(STDOUT, json_encode($receipt, JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'payment-total') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de recibo válida.\n");
        exit(12);
    }
    $query = $pdo->prepare('SELECT CAST(COALESCE(SUM(payments.amount), 0.00) AS DECIMAL(18,2)) AS paid_total, COUNT(payments.id) AS payment_count FROM cash_receipts AS receipts LEFT JOIN cash_receipt_payments AS payments ON payments.cash_receipt_id = receipts.id WHERE receipts.idempotency_key = ? GROUP BY receipts.id');
    $query->execute([$idempotencyKey]);
    $payments = $query->fetch();
    if ($payments === false) {
        fwrite(STDERR, "No se encontró el recibo en MySQL.\n");
        exit(13);
    }
    fwrite(STDOUT, json_encode($payments, JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'management-payment') {
    $idempotencyKey = $argv[3] ?? '';
    if (! preg_match('/^[0-9a-f-]{36}$/i', $idempotencyKey)) {
        fwrite(STDERR, "Se requiere una clave de recibo válida.\n");
        exit(14);
    }
    $query = $pdo->prepare("SELECT CAST(COALESCE(SUM(payments.amount), 0.00) AS DECIMAL(18,2)) AS paid_total, COUNT(payments.id) AS payment_count, SUM(CASE WHEN payments.cash_session_id IS NULL AND payments.cash_movement_id IS NULL THEN 1 ELSE 0 END) AS without_cash_movement, COUNT(DISTINCT payments.idempotency_key) AS distinct_keys FROM cash_receipts AS receipts LEFT JOIN cash_receipt_payments AS payments ON payments.cash_receipt_id = receipts.id AND payments.payment_type = 'management' WHERE receipts.idempotency_key = ? GROUP BY receipts.id");
    $query->execute([$idempotencyKey]);
    $payment = $query->fetch();
    if ($payment === false) {
        fwrite(STDERR, "No se encontró el recibo en MySQL.\n");
        exit(15);
    }
    fwrite(STDOUT, json_encode($payment, JSON_THROW_ON_ERROR));
    exit(0);
}

if ($command === 'transfer-reference') {
    $reference = $argv[3] ?? '';
    $query = $pdo->prepare("SELECT (SELECT COUNT(*) FROM cash_transfer_requests WHERE reference = ? AND status = 'confirmed') AS confirmed_requests, (SELECT COUNT(*) FROM cash_movements AS movements INNER JOIN cash_transfer_requests AS requests ON movements.source_type = 'internal_transfer' AND movements.source_id = CAST(requests.id AS CHAR) WHERE requests.reference = ? AND requests.status = 'confirmed') AS transfer_movements");
    $query->execute([$reference, $reference]);
    fwrite(STDOUT, json_encode($query->fetch(), JSON_THROW_ON_ERROR));
    exit(0);
}

fwrite(STDERR, "Acción no reconocida.\n");
exit(9);
