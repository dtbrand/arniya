<?php
declare(strict_types=1);

function cashfreeTestAssert(bool $condition, string $message, int &$passed, int &$failed, string $diagnostic = ''): void
{
    if ($condition) {
        $passed++;
        echo "[PASS] {$message}\n";
        return;
    }
    $failed++;
    fwrite(STDERR, "[FAIL] {$message}" . ($diagnostic !== '' ? ': ' . $diagnostic : '') . "\n");
}

function cashfreeTestRequest(int $port, string $body, string $secret, string $timestamp): array
{
    $signature = base64_encode(hash_hmac('sha256', $timestamp . $body, $secret, true));
    $client = @stream_socket_client("tcp://127.0.0.1:{$port}", $errorCode, $errorMessage, 5);
    if (!is_resource($client)) {
        throw new RuntimeException("Could not connect to local webhook fixture: {$errorMessage} ({$errorCode})");
    }
    stream_set_timeout($client, 10);
    $request = "POST /api/webhooks/cashfree.php HTTP/1.1\r\n"
        . "Host: 127.0.0.1:{$port}\r\n"
        . "Connection: close\r\n"
        . "Content-Type: application/json\r\n"
        . 'Content-Length: ' . strlen($body) . "\r\n"
        . "X-Webhook-Timestamp: {$timestamp}\r\n"
        . "X-Webhook-Signature: {$signature}\r\n\r\n"
        . $body;
    fwrite($client, $request);
    $response = stream_get_contents($client);
    fclose($client);
    if (!is_string($response) || !preg_match('/^HTTP\/1\.[01] ([0-9]{3})/D', $response, $statusMatch)) {
        throw new RuntimeException('Local webhook fixture returned an invalid HTTP response.');
    }
    $parts = explode("\r\n\r\n", $response, 2);
    return [
        'status' => (int)$statusMatch[1],
        'json' => json_decode($parts[1] ?? '', true),
        'raw' => $response,
    ];
}

$passed = 0;
$failed = 0;
$tempRoot = rtrim((string)(getenv('TMPDIR') ?: sys_get_temp_dir()), DIRECTORY_SEPARATOR);
$testDirectory = $tempRoot . DIRECTORY_SEPARATOR . 'dt-cashfree-webhook-' . bin2hex(random_bytes(6));
if (!mkdir($testDirectory, 0700) && !is_dir($testDirectory)) {
    fwrite(STDERR, "[FAIL] Could not create isolated Cashfree test directory.\n");
    exit(1);
}

$databaseFile = $testDirectory . DIRECTORY_SEPARATOR . 'payments.sqlite';
$routerFile = $testDirectory . DIRECTORY_SEPARATOR . 'router.php';
$serverLog = $testDirectory . DIRECTORY_SEPARATOR . 'server.log';
$server = null;

try {
    $pdo = new PDO('sqlite:' . $databaseFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE payment_gateways (
        id INTEGER PRIMARY KEY, gateway_key TEXT NOT NULL, name TEXT NOT NULL, description TEXT NOT NULL DEFAULT '',
        is_active INTEGER NOT NULL, is_test_mode INTEGER NOT NULL, is_recommended INTEGER NOT NULL DEFAULT 0,
        config_json TEXT NOT NULL, sort_order INTEGER NOT NULL DEFAULT 0, updated_at TEXT DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT NOT NULL UNIQUE, customer_id INTEGER, total_amount NUMERIC NOT NULL,
        payment_status TEXT NOT NULL, payment_gateway TEXT, gateway_payment_id TEXT,
        stock_decremented INTEGER NOT NULL DEFAULT 1, fulfillment_status TEXT, order_status TEXT, status TEXT,
        notes TEXT, updated_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE payment_transactions (
        id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, order_number TEXT NOT NULL,
        customer_id INTEGER, customer_name TEXT, customer_phone TEXT, gateway TEXT NOT NULL,
        payment_method TEXT, amount NUMERIC NOT NULL, currency TEXT NOT NULL, status TEXT NOT NULL,
        gateway_order_id TEXT, gateway_payment_id TEXT, gateway_signature TEXT, utr_reference TEXT UNIQUE,
        webhook_payload TEXT, notes TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP, gateway_event_id TEXT, failure_reason TEXT
    )");
    $pdo->exec("CREATE TABLE payment_webhooks (
        id INTEGER PRIMARY KEY AUTOINCREMENT, gateway TEXT NOT NULL, event_id TEXT NOT NULL,
        event_type TEXT NOT NULL, signature_header TEXT, payload_json TEXT, status TEXT NOT NULL,
        ip_address TEXT, processed_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE (gateway, event_id)
    )");

    $secret = 'local-cashfree-webhook-test-secret';
    $gatewayInsert = $pdo->prepare('INSERT INTO payment_gateways (gateway_key, name, is_active, is_test_mode, config_json) VALUES (?, ?, 1, 1, ?)');
    $gatewayInsert->execute(['cashfree', 'Cashfree Test', json_encode(['webhook_secret' => $secret], JSON_THROW_ON_ERROR)]);

    $orderInsert = $pdo->prepare("INSERT INTO orders (order_number, total_amount, payment_status, stock_decremented) VALUES (?, 10.00, 'pending', ?)");
    $transactionInsert = $pdo->prepare("INSERT INTO payment_transactions (order_number, gateway, amount, currency, status, gateway_order_id) VALUES (?, 'cashfree', 10.00, 'INR', 'pending', ?)");
    $orderInsert->execute(['ORDER-CF-PARTIAL', 0]);
    $transactionInsert->execute(['ORDER-CF-PARTIAL', 'CF-ORDER-PARTIAL']);
    $orderInsert->execute(['ORDER-CF-FULL', 1]);
    $transactionInsert->execute(['ORDER-CF-FULL', 'CF-ORDER-FULL']);
    $orderInsert->execute(['ORDER-CF-CROSS', 0]);
    $transactionInsert->execute(['ORDER-CF-CROSS', 'CF-ORDER-CROSS']);
    $orderInsert->execute(['ORDER-CF-RETRY', 1]);
    $transactionInsert->execute(['ORDER-CF-RETRY', 'CF-ORDER-RETRY']);
    $pdo->prepare("INSERT INTO payment_transactions (order_number, gateway, amount, currency, status, gateway_order_id, gateway_payment_id) VALUES (?, 'razorpay', 10.00, 'INR', 'captured', ?, ?)")
        ->execute(['ORDER-CF-CROSS', 'RZP-ORDER-CROSS', 'RZP-PAY-CROSS']);

    require_once dirname(__DIR__) . '/src/Database.php';
    require_once dirname(__DIR__) . '/src/PaymentManager.php';
    \DTBrand\Database::setPdo($pdo, false);

    $repository = dirname(__DIR__);
    $router = "<?php\n"
        . 'require_once ' . var_export($repository . '/src/Database.php', true) . ";\n"
        . "\$pdoClass = class_exists('Pdo\\\\Sqlite') ? 'Pdo\\\\Sqlite' : PDO::class;\n"
        . '$testPdo = new $pdoClass(' . var_export('sqlite:' . $databaseFile, true) . ");\n"
        . '$testPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);' . "\n"
        . "if (method_exists(\$testPdo, 'createFunction')) { \$testPdo->createFunction('NOW', static fn() => gmdate('Y-m-d H:i:s')); } else { \$testPdo->sqliteCreateFunction('NOW', static fn() => gmdate('Y-m-d H:i:s')); }\n"
        . "\\DTBrand\\Database::setPdo(\$testPdo, false);\n"
        . "if (parse_url(\$_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === '/api/webhooks/cashfree.php') {\n"
        . '    require ' . var_export($repository . '/api/webhooks/cashfree.php', true) . ";\n"
        . "    return true;\n}\n"
        . "http_response_code(404);\necho 'Not found';\n";
    file_put_contents($routerFile, $router);

    $listener = stream_socket_server('tcp://127.0.0.1:0', $socketErrorCode, $socketErrorMessage);
    if (!is_resource($listener)) {
        throw new RuntimeException("Could not reserve local test port: {$socketErrorMessage} ({$socketErrorCode})");
    }
    $socketName = stream_socket_get_name($listener, false);
    fclose($listener);
    $port = (int)substr(strrchr((string)$socketName, ':'), 1);
    if ($port < 1) {
        throw new RuntimeException('Could not determine a local test port.');
    }

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $serverLog, 'a'],
        2 => ['file', $serverLog, 'a'],
    ];
    $server = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $repository, $routerFile],
        $descriptors,
        $pipes,
        $repository
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Could not start isolated local PHP webhook server.');
    }
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $probe = @stream_socket_client("tcp://127.0.0.1:{$port}", $probeCode, $probeMessage, 0.1);
        if (is_resource($probe)) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(50000);
    }
    if (!$ready) {
        throw new RuntimeException('The isolated local PHP webhook server did not become ready.');
    }

    $timestamp = '1797966000';
    $partialPayload = [
        'id' => 'evt-cf-partial',
        'type' => 'PAYMENT_SUCCESS_WEBHOOK',
        'data' => [
            'order' => ['order_id' => 'CF-ORDER-PARTIAL', 'order_amount' => 10.00, 'order_currency' => 'INR'],
            'payment' => ['cf_payment_id' => 'CF-PAY-PARTIAL', 'payment_status' => 'SUCCESS', 'payment_amount' => 5.00, 'payment_currency' => 'INR'],
        ],
    ];
    $partialResponse = cashfreeTestRequest($port, json_encode($partialPayload, JSON_THROW_ON_ERROR), $secret, $timestamp);
    $partialOrder = $pdo->query("SELECT payment_status FROM orders WHERE order_number = 'ORDER-CF-PARTIAL'")->fetchColumn();
    $partialStockDecremented = (int)$pdo->query("SELECT stock_decremented FROM orders WHERE order_number = 'ORDER-CF-PARTIAL'")->fetchColumn();
    $partialCapture = $pdo->query("SELECT amount, currency, status, notes FROM payment_transactions WHERE order_number = 'ORDER-CF-PARTIAL' AND status = 'captured' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $partialEventStatus = $pdo->query("SELECT status FROM payment_webhooks WHERE gateway = 'cashfree' AND event_id = 'evt-cf-partial'")->fetchColumn();
    cashfreeTestAssert(
        $partialResponse['status'] === 200
            && $partialOrder === 'pending'
            && $partialStockDecremented === 0
            && (float)($partialCapture['amount'] ?? 0) === 5.0
            && ($partialCapture['currency'] ?? '') === 'INR'
            && ($partialCapture['status'] ?? '') === 'captured'
            && str_contains((string)($partialCapture['notes'] ?? ''), 'reconciliation review required')
            && $partialEventStatus === 'PROCESSED',
        'Signed partial Cashfree capture is preserved for reconciliation without settling the order or decrementing stock.',
        $passed,
        $failed,
        json_encode([$partialResponse, $partialOrder, $partialStockDecremented, $partialCapture, $partialEventStatus])
    );
    $partialReconciliation = \DTBrand\PaymentManager::reconcileOrders(['order_numbers' => ['ORDER-CF-PARTIAL']]);
    $partialReconciliationRecord = $partialReconciliation['records'][0] ?? [];
    cashfreeTestAssert(
        !empty($partialReconciliation['available'])
            && (int)($partialReconciliation['summary']['unpaid_captured_count'] ?? 0) === 1
            && ($partialReconciliationRecord['status'] ?? '') === 'unpaid_order'
            && (float)($partialReconciliationRecord['gateway_amount'] ?? 0) === 5.0,
        'Recorded partial capture appears in payment reconciliation for operator review.',
        $passed,
        $failed,
        json_encode($partialReconciliation)
    );

    $secondCapturePayload = $partialPayload;
    $secondCapturePayload['id'] = 'evt-cf-partial-second';
    $secondCapturePayload['data']['payment']['cf_payment_id'] = 'CF-PAY-PARTIAL-SECOND';
    $secondCapturePayload['data']['payment']['payment_amount'] = 10.00;
    $secondCaptureResponse = cashfreeTestRequest($port, json_encode($secondCapturePayload, JSON_THROW_ON_ERROR), $secret, $timestamp);
    $partialAfterSecond = $pdo->query("SELECT payment_status, stock_decremented FROM orders WHERE order_number = 'ORDER-CF-PARTIAL'")->fetch(PDO::FETCH_ASSOC);
    $partialCaptureCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'ORDER-CF-PARTIAL' AND status = 'captured'")->fetchColumn();
    $secondCaptureNotes = (string)$pdo->query("SELECT notes FROM payment_transactions WHERE order_number = 'ORDER-CF-PARTIAL' AND gateway_payment_id = 'CF-PAY-PARTIAL-SECOND'")->fetchColumn();
    cashfreeTestAssert(
        $secondCaptureResponse['status'] === 200
            && ($partialAfterSecond['payment_status'] ?? '') === 'pending'
            && (int)($partialAfterSecond['stock_decremented'] ?? -1) === 0
            && $partialCaptureCount === 2
            && str_contains($secondCaptureNotes, 'Multiple provider captures'),
        'A later Cashfree capture is retained but cannot auto-settle an order with an earlier partial capture.',
        $passed,
        $failed,
        json_encode([$secondCaptureResponse, $partialAfterSecond, $partialCaptureCount, $secondCaptureNotes])
    );

    $crossGatewayPayload = [
        'id' => 'evt-cf-cross-gateway',
        'type' => 'PAYMENT_SUCCESS_WEBHOOK',
        'data' => [
            'order' => ['order_id' => 'CF-ORDER-CROSS', 'order_amount' => 10.00, 'order_currency' => 'INR'],
            'payment' => ['cf_payment_id' => 'CF-PAY-CROSS', 'payment_status' => 'SUCCESS', 'payment_amount' => 10.00, 'payment_currency' => 'INR'],
        ],
    ];
    $crossResponse = cashfreeTestRequest($port, json_encode($crossGatewayPayload, JSON_THROW_ON_ERROR), $secret, $timestamp);
    $crossOrder = $pdo->query("SELECT payment_status, stock_decremented FROM orders WHERE order_number = 'ORDER-CF-CROSS'")->fetch(PDO::FETCH_ASSOC);
    $crossCaptureNotes = (string)$pdo->query("SELECT notes FROM payment_transactions WHERE order_number = 'ORDER-CF-CROSS' AND gateway = 'cashfree' ORDER BY id DESC LIMIT 1")->fetchColumn();
    cashfreeTestAssert(
        $crossResponse['status'] === 200
            && ($crossOrder['payment_status'] ?? '') === 'pending'
            && (int)($crossOrder['stock_decremented'] ?? -1) === 0
            && str_contains($crossCaptureNotes, 'Multiple provider captures'),
        'Cashfree capture cannot auto-settle an order with an earlier capture from another gateway.',
        $passed,
        $failed,
        json_encode([$crossResponse, $crossOrder, $crossCaptureNotes])
    );

    $retryPayload = [
        'id' => 'evt-cf-transient-retry',
        'type' => 'PAYMENT_SUCCESS_WEBHOOK',
        'data' => [
            'order' => ['order_id' => 'CF-ORDER-RETRY', 'order_amount' => 10.00, 'order_currency' => 'INR'],
            'payment' => ['cf_payment_id' => 'CF-PAY-RETRY', 'payment_status' => 'SUCCESS', 'payment_amount' => 10.00, 'payment_currency' => 'INR'],
        ],
    ];
    $retryBody = json_encode($retryPayload, JSON_THROW_ON_ERROR);
    $pdo->exec("CREATE TRIGGER reject_cashfree_retry_settlement BEFORE UPDATE OF payment_status ON orders
        WHEN OLD.order_number = 'ORDER-CF-RETRY' AND NEW.payment_status = 'paid'
        BEGIN SELECT RAISE(ABORT, 'simulated transient order write failure'); END");
    $failedRetryResponse = cashfreeTestRequest($port, $retryBody, $secret, $timestamp);
    $failedRetryOrder = $pdo->query("SELECT payment_status, stock_decremented FROM orders WHERE order_number = 'ORDER-CF-RETRY'")->fetch(PDO::FETCH_ASSOC);
    $failedRetryCaptureCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'ORDER-CF-RETRY' AND status = 'captured'")->fetchColumn();
    $failedRetryEventStatus = $pdo->query("SELECT status FROM payment_webhooks WHERE gateway = 'cashfree' AND event_id = 'evt-cf-transient-retry'")->fetchColumn();
    cashfreeTestAssert(
        $failedRetryResponse['status'] === 503
            && ($failedRetryOrder['payment_status'] ?? '') === 'pending'
            && (int)($failedRetryOrder['stock_decremented'] ?? -1) === 1
            && $failedRetryCaptureCount === 1
            && $failedRetryEventStatus === 'FAILED',
        'Transient settlement failure rolls back order/inventory only, retains the capture, and leaves the event retryable.',
        $passed,
        $failed,
        json_encode([$failedRetryResponse, $failedRetryOrder, $failedRetryCaptureCount, $failedRetryEventStatus])
    );

    $pdo->exec('DROP TRIGGER reject_cashfree_retry_settlement');
    $retriedResponse = cashfreeTestRequest($port, $retryBody, $secret, $timestamp);
    $retriedOrder = $pdo->query("SELECT payment_status, stock_decremented FROM orders WHERE order_number = 'ORDER-CF-RETRY'")->fetch(PDO::FETCH_ASSOC);
    $retriedCaptureCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'ORDER-CF-RETRY' AND status = 'captured'")->fetchColumn();
    $retriedEventStatus = $pdo->query("SELECT status FROM payment_webhooks WHERE gateway = 'cashfree' AND event_id = 'evt-cf-transient-retry'")->fetchColumn();
    cashfreeTestAssert(
        $retriedResponse['status'] === 200
            && ($retriedOrder['payment_status'] ?? '') === 'paid'
            && $retriedCaptureCount === 1
            && $retriedEventStatus === 'PROCESSED',
        'The same signed Cashfree event can retry after a transient failure and settles once.',
        $passed,
        $failed,
        json_encode([$retriedResponse, $retriedOrder, $retriedCaptureCount, $retriedEventStatus, file_get_contents($serverLog)])
    );

    $fullPayload = [
        'id' => 'evt-cf-full',
        'type' => 'PAYMENT_SUCCESS_WEBHOOK',
        'data' => [
            'order' => ['order_id' => 'CF-ORDER-FULL', 'order_amount' => 10.00, 'order_currency' => 'INR'],
            'payment' => ['cf_payment_id' => 'CF-PAY-FULL', 'payment_status' => 'SUCCESS', 'payment_amount' => 10.00, 'payment_currency' => 'INR'],
        ],
    ];
    $fullBody = json_encode($fullPayload, JSON_THROW_ON_ERROR);
    $fullResponse = cashfreeTestRequest($port, $fullBody, $secret, $timestamp);
    $fullOrder = $pdo->query("SELECT payment_status FROM orders WHERE order_number = 'ORDER-CF-FULL'")->fetchColumn();
    $fullCaptured = (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'ORDER-CF-FULL' AND status = 'captured'")->fetchColumn();
    $fullEventStatus = $pdo->query("SELECT status FROM payment_webhooks WHERE gateway = 'cashfree' AND event_id = 'evt-cf-full'")->fetchColumn();
    cashfreeTestAssert($fullResponse['status'] === 200 && $fullOrder === 'paid' && $fullCaptured === 1 && $fullEventStatus === 'PROCESSED', 'Signed full Cashfree capture is recorded and settles the matching order.', $passed, $failed);

    $replayResponse = cashfreeTestRequest($port, $fullBody, $secret, $timestamp);
    $capturedAfterReplay = (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'ORDER-CF-FULL' AND status = 'captured'")->fetchColumn();
    cashfreeTestAssert($replayResponse['status'] === 200 && ($replayResponse['json']['note'] ?? '') === 'REPLAY_IGNORED' && $capturedAfterReplay === 1, 'Repeated signed Cashfree callback is acknowledged without a second captured transaction.', $passed, $failed, json_encode([$replayResponse, $capturedAfterReplay]));
} catch (Throwable $error) {
    $failed++;
    fwrite(STDERR, '[FAIL] Cashfree endpoint integration fixture: ' . $error->getMessage() . "\n");
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    foreach ([$serverLog, $routerFile, $databaseFile] as $temporaryFile) {
        if (is_file($temporaryFile)) @unlink($temporaryFile);
    }
    @rmdir($testDirectory);
}

echo "Cashfree webhook integration checks: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
