<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/../src/RateLimiter.php';
require_once __DIR__ . '/../src/SystemManager.php';
require_once __DIR__ . '/_sqlite_compat.php';

use DTBrand\AuditManager;
use DTBrand\Database;
use DTBrand\SystemManager;

ob_start();

$tmpBase = trim((string)(getenv('TMPDIR') ?: sys_get_temp_dir()));
if ($tmpBase === '' || !is_dir($tmpBase) || !is_writable($tmpBase)) {
    fwrite(STDERR, "TMPDIR must point to a writable directory for this isolated test.\n");
    exit(1);
}
$rateDir = rtrim($tmpBase, '/\\') . DIRECTORY_SEPARATOR . 'dt_system_reauth_test_' . bin2hex(random_bytes(6));
if (!@mkdir($rateDir, 0700)) {
    fwrite(STDERR, "Could not create private test rate-limit directory.\n");
    exit(1);
}
$originalRateDir = getenv('DT_RATE_LIMIT_DIR');
$testUserId = random_int(100000, 900000);
$testIp = '198.51.100.42';
$rateKey = 'admin:' . $testUserId . '|ip:' . $testIp;
$token = bin2hex(random_bytes(24));
$password = 'Local-Reauth-Test-Only-2026!';
$checks = 0;
$failed = 0;
$pdo = null;

$assert = static function (bool $condition, string $message) use (&$checks, &$failed): void {
    $checks++;
    if ($condition) {
        echo "[PASS] {$message}\n";
    } else {
        $failed++;
        echo "[FAIL] {$message}\n";
    }
};

try {
    // Windows cannot validate POSIX 0700 on a custom directory. Use the
    // application store with the randomized admin key cleared in finally.
    putenv(PHP_OS_FAMILY === 'Windows' ? 'DT_RATE_LIMIT_DIR' : 'DT_RATE_LIMIT_DIR=' . $rateDir);
    $pdo = dt_test_sqlite_pdo();
    Database::setPdo($pdo, false);
    $pdo->exec('CREATE TABLE admin_users (id INTEGER PRIMARY KEY, password_hash TEXT NOT NULL)');
    $insert = $pdo->prepare('INSERT INTO admin_users (id, password_hash) VALUES (?, ?)');
    $insert->execute([$testUserId, password_hash($password, PASSWORD_DEFAULT)]);

    AuditManager::resetInstance();
    SystemManager::resetInstance();
    $_SESSION = [
        'admin_user' => ['id' => $testUserId, 'role' => 'super_admin'],
        'csrf_token' => $token,
    ];
    $_SERVER['REMOTE_ADDR'] = $testIp;
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.8';

    $manager = SystemManager::getInstance($pdo);
    $_POST = ['_csrf' => ['malformed-token']];
    $conversionWarning = false;
    set_error_handler(static function (int $severity, string $message) use (&$conversionWarning): bool {
        if (str_contains($message, 'Array to string conversion')) {
            $conversionWarning = true;
            return true;
        }
        return false;
    });
    try {
        $malformedCsrf = $manager->verifyDangerousOperation('maintenance_toggle', 'unused-test-password', '');
    } finally {
        restore_error_handler();
        $_POST = [];
    }
    $assert(($malformedCsrf['error'] ?? '') === 'invalid_csrf' && !$conversionWarning,
        'Direct dangerous-operation checks reject array-shaped CSRF values without conversion warnings');

    RateLimiter::clear('admin_dangerous_reauth', $rateKey);
    $fiveFailed = true;
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $result = $manager->verifyDangerousOperation('maintenance_toggle', 'incorrect-test-password', $token);
        if (($result['error'] ?? '') !== 'reauth_failed' || !empty($result['allowed'])) {
            $fiveFailed = false;
            break;
        }
    }
    $assert($fiveFailed, 'The first five incorrect dangerous-operation password checks are rejected as password failures');

    $blocked = $manager->verifyDangerousOperation('maintenance_toggle', 'incorrect-test-password', $token);
    $assert(($blocked['error'] ?? '') === 'rate_limited'
        && ($blocked['http_status'] ?? 0) === 429
        && empty($blocked['allowed']), 'The sixth dangerous-operation password check is rate-limited');

    RateLimiter::clear('admin_dangerous_reauth', $rateKey);
    http_response_code(200);
    $verified = $manager->verifyDangerousOperation('maintenance_toggle', $password, $token);
    $assert(!empty($verified['verified']) && !empty($verified['allowed']), 'A correct password verifies after the test limiter is cleared');
    $afterSuccess = RateLimiter::check('admin_dangerous_reauth', $rateKey, 5, 15);
    $assert(!empty($afterSuccess['allowed']) && ($afterSuccess['remaining'] ?? -1) === 4, 'A successful re-authentication clears the consecutive-failure budget');

    $systemApi = (string)file_get_contents(__DIR__ . '/../api/system.php');
    $assert(substr_count($systemApi, "http_response_code((int)(\$verify['http_status'] ?? 403));") === 4, 'All four dangerous system API actions preserve rate-limit response codes');
} catch (Throwable $e) {
    $failed++;
    $checks++;
    echo '[FAIL] Test execution: ' . $e->getMessage() . "\n";
} finally {
    RateLimiter::clear('admin_dangerous_reauth', $rateKey);
    if ($originalRateDir === false) putenv('DT_RATE_LIMIT_DIR');
    else putenv('DT_RATE_LIMIT_DIR=' . $originalRateDir);
    foreach (glob($rateDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (is_file($file) && !is_link($file)) @unlink($file);
    }
    @rmdir($rateDir);
    SystemManager::resetInstance();
    AuditManager::resetInstance();
    Database::setPdo(null, false);
    $_SESSION = [];
}

echo "{$checks} checks, {$failed} failures\n";
exit($failed === 0 ? 0 : 1);
