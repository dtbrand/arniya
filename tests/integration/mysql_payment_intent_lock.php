<?php
declare(strict_types=1);

if (getenv('CANDIDATE_MYSQL') !== '1') {
    fwrite(STDOUT, "SKIP: payment intent lock integration requires the disposable candidate MySQL service.\n");
    exit(0);
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: '');
$username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: '');
$password = getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: '');
if ($database === '' || $username === '') {
    throw new RuntimeException('Candidate MySQL payment lock integration requires DB_DATABASE and DB_USERNAME.');
}

$connect = static function () use ($host, $port, $database, $username, $password): PDO {
    return new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]
    );
};

if (($argv[1] ?? '') === '--worker') {
    $orderNumber = (string)($argv[2] ?? '');
    if ($orderNumber === '') throw new RuntimeException('Worker order number is required.');
    $pdo = $connect();
    $pdo->beginTransaction();
    fwrite(STDOUT, "READY\n");
    fflush(STDOUT);
    $startedAt = microtime(true);
    $lock = $pdo->prepare('SELECT id FROM orders WHERE order_number = ? LIMIT 1 FOR UPDATE');
    $lock->execute([$orderNumber]);
    $active = $pdo->prepare("SELECT COUNT(*) FROM payment_transactions WHERE order_number = ? AND status IN ('pending', 'authorized')");
    $active->execute([$orderNumber]);
    $activeCount = (int)$active->fetchColumn();
    $pdo->commit();
    fwrite(STDOUT, json_encode(['active_attempts' => $activeCount, 'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000)]) . "\n");
    exit(0);
}

if (!function_exists('proc_open')) {
    throw new RuntimeException('proc_open is required for the two-connection payment lock test.');
}

$pdo = $connect();
$orderNumber = 'DT-PAYLOCK-' . strtoupper(bin2hex(random_bytes(6)));
$customerId = 0;
$child = null;
try {
    $customerPhone = '98765' . str_pad((string)random_int(0, 99999), 5, '0', STR_PAD_LEFT);
    $insertCustomer = $pdo->prepare('INSERT INTO customers (name, phone) VALUES (?, ?)');
    $insertCustomer->execute(['Payment Lock Test', $customerPhone]);
    $customerId = (int)$pdo->lastInsertId();

    $insertOrder = $pdo->prepare(
        "INSERT INTO orders (order_number, customer_id, customer_name, customer_phone, subtotal, total_amount, shipping_address, payment_method, payment_status)
         VALUES (?, ?, 'Payment Lock Test', ?, 100.00, 100.00, 'Candidate-only test address', 'razorpay', 'pending')"
    );
    $insertOrder->execute([$orderNumber, $customerId, $customerPhone]);

    $pdo->beginTransaction();
    $parentLock = $pdo->prepare('SELECT id FROM orders WHERE order_number = ? LIMIT 1 FOR UPDATE');
    $parentLock->execute([$orderNumber]);
    if ($parentLock->fetchColumn() === false) throw new RuntimeException('Payment lock fixture order was not found.');

    $pipes = [];
    $child = proc_open([PHP_BINARY, __FILE__, '--worker', $orderNumber], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($child)) throw new RuntimeException('Could not start the second MySQL connection worker.');
    fclose($pipes[0]);
    $ready = fgets($pipes[1]);
    if (trim((string)$ready) !== 'READY') throw new RuntimeException('The second connection worker did not become ready.');

    // The second connection attempts the same FOR UPDATE read while this
    // transaction owns the order row. Its pending-attempt lookup must happen
    // only after this transaction commits the reservation.
    usleep(600000);
    $reserve = $pdo->prepare(
        "INSERT INTO payment_transactions (order_number, gateway, payment_method, amount, currency, status, gateway_order_id, notes)
         VALUES (?, 'razorpay', 'online', 100.00, 'INR', 'pending', NULL, 'candidate payment lock reservation')"
    );
    $reserve->execute([$orderNumber]);
    $pdo->commit();

    $workerOutput = stream_get_contents($pipes[1]);
    $workerError = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($child);
    $child = null;
    $result = json_decode(trim((string)$workerOutput), true);
    if ($exitCode !== 0 || !is_array($result) || (int)($result['active_attempts'] ?? 0) !== 1
        || (int)($result['elapsed_ms'] ?? 0) < 300) {
        throw new RuntimeException('The waiting connection did not observe exactly one committed active attempt. Worker: ' . trim((string)$workerError));
    }

    echo "PASS: concurrent MySQL checkout requests serialize on the order row and the waiting request sees one active reservation\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (is_resource($child)) {
        proc_terminate($child);
        proc_close($child);
    }
    $pdo->prepare('DELETE FROM payment_transactions WHERE order_number = ?')->execute([$orderNumber]);
    $pdo->prepare('DELETE FROM orders WHERE order_number = ?')->execute([$orderNumber]);
    if ($customerId > 0) $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$customerId]);
}
