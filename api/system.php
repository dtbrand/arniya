<?php
declare(strict_types=1);

/**
 * api/system.php — DT Brand's System Admin REST Endpoint
 * Section 36 — Enterprise System Governance
 *
 * Bridges the SystemManager service to the Admin UI via JSON API.
 * All state-mutating calls require super_admin role + CSRF + audit trail.
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/_guard.php';
dt_api_require_admin('access system governance');

require_once __DIR__ . '/../src/SystemManager.php';

use DTBrand\SystemManager;

/* ── Parse request ───────────────────────────────────────── */
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = '';

if ($method === 'GET') {
    $rawAction = $_GET['action'] ?? '';
} else {
    // Accept application/json or form-encoded POST
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($contentType, 'application/json')) {
        $body   = (string)file_get_contents('php://input');
        $parsed = json_decode($body, true);
        if (!is_array($parsed)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid JSON body.']);
            exit;
        }
        $_POST = array_merge($_POST, $parsed);
    }
    $rawAction = $_POST['action'] ?? $_POST['section'] ?? '';
}
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Action must be plain text.']);
    exit;
}
$action = trim($rawAction);

$sm = SystemManager::getInstance();
$readTextPostField = static function (string $field): ?string {
    if (!array_key_exists($field, $_POST) || !is_string($_POST[$field])) {
        return null;
    }

    return trim($_POST[$field]);
};
$rejectInvalidTextPostField = static function (string $field): void {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'invalid_text_field',
        'field' => $field,
        'message' => 'The "' . $field . '" field must be provided as text.',
    ]);
};
$readTextGetField = static function (string $field): ?string {
    if (!array_key_exists($field, $_GET)) {
        return '';
    }
    if (!is_string($_GET[$field])) {
        return null;
    }

    return trim($_GET[$field]);
};
$readBoundedIntegerGetField = static function (string $field, int $default, int $minimum, int $maximum): ?int {
    if (!array_key_exists($field, $_GET)) {
        return min($maximum, max($minimum, $default));
    }
    if (!is_string($_GET[$field]) || !preg_match('/^\d+$/D', $_GET[$field])) {
        return null;
    }

    return min($maximum, max($minimum, (int)$_GET[$field]));
};
$rejectInvalidGetField = static function (string $field): void {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'invalid_query_field',
        'field' => $field,
        'message' => 'The "' . $field . '" query parameter has an invalid value.',
    ]);
};
$readBooleanPostField = static function (string $field): ?bool {
    if (!array_key_exists($field, $_POST)) {
        return null;
    }

    $value = $_POST[$field];
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) && ($value === 0 || $value === 1)) {
        return $value === 1;
    }
    if (is_string($value)) {
        return match (strtolower(trim($value))) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };
    }

    return null;
};
$rejectInvalidBooleanPostField = static function (string $field): void {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'invalid_boolean_field',
        'field' => $field,
        'message' => 'The "' . $field . '" field must be true, false, 1, or 0.',
    ]);
};

/* ══════════════════════════════════════════════════════════
   READ-ONLY ACTIONS (GET)
══════════════════════════════════════════════════════════ */
if ($method === 'GET') {
    switch ($action) {

        // ── 8-Pillar health check ────────────────────────
        case 'health':
            $result = $sm->runHealthChecks();
            echo json_encode(['success' => true, 'available' => $sm->isDatabaseAvailable(), 'pillars' => $result['pillars'], 'overall' => $result['overall']]);
            break;

        // ── Environment info ─────────────────────────────
        case 'environment':
            echo json_encode(['success' => true, 'environment' => $sm->getEnvironmentInfo()]);
            break;

        // ── System settings ──────────────────────────────
        case 'settings':
            $readRole = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? $_SESSION['user']['role'] ?? ''));
            if ($readRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'forbidden', 'message' => 'System settings and credentials require a Super Admin account.']);
                break;
            }
            $section = $readTextGetField('section');
            if ($section === null) {
                $rejectInvalidGetField('section');
                break;
            }
            if ($section !== '' && $sm->getAllowedSettingsKeys($section) === null) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'invalid_settings_section',
                    'message' => 'The requested settings section is managed by its dedicated module or is unavailable.',
                ]);
                break;
            }
            $settingsReadResult = $sm->getSettingsReadResult($section ?: null);
            echo json_encode([
                'success' => true,
                'available' => $sm->isDatabaseAvailable(),
                'read_status' => $settingsReadResult['status'],
                'settings' => $settingsReadResult['settings'],
            ]);
            break;

        // ── System logs tail ─────────────────────────────
        case 'logs_tail':
            $level = $readTextGetField('level');
            if ($level === null) {
                $rejectInvalidGetField('level');
                break;
            }
            $limit = $readBoundedIntegerGetField('limit', 100, 10, 200);
            if ($limit === null) {
                $rejectInvalidGetField('limit');
                break;
            }
            $search = $readTextGetField('q');
            if ($search === null) {
                $rejectInvalidGetField('q');
                break;
            }
            $search = substr($search, 0, 200);
            echo json_encode(['success' => true, 'logs' => $sm->getSystemLogs($level ?: null, $limit, $search ?: null)]);
            break;

        // ── Cron jobs list ───────────────────────────────
        case 'cron_list':
            $cronReadResult = $sm->getCronJobsReadResult();
            echo json_encode([
                'success' => true,
                'available' => $sm->isDatabaseAvailable(),
                'read_status' => $cronReadResult['status'],
                'jobs' => $cronReadResult['jobs'],
            ]);
            break;

        // ── Feature flags list ───────────────────────────
        case 'feature_flags':
            $flagReadResult = $sm->getFeatureFlagsReadResult();
            echo json_encode([
                'success' => true,
                'available' => $sm->isDatabaseAvailable(),
                'read_status' => $flagReadResult['status'],
                'flags' => $flagReadResult['flags'],
            ]);
            break;

        // ── Storage usage ────────────────────────────────
        case 'storage':
            echo json_encode(['success' => true, 'storage' => $sm->getStorageInfo()]);
            break;

        // ── Migration list ───────────────────────────────
        case 'migrations':
            $migrationReadResult = $sm->getMigrationHistoryReadResult();
            echo json_encode([
                'success' => true,
                'available' => $sm->isDatabaseAvailable(),
                'read_status' => $migrationReadResult['status'],
                'migrations' => $migrationReadResult['migrations'],
            ]);
            break;

        // ── Cache stats ──────────────────────────────────
        case 'cache_stats':
            echo json_encode(['success' => true, 'cache' => $sm->getCacheStats()]);
            break;

        // ── Maintenance mode status ───────────────────────
        case 'maintenance_status':
            echo json_encode(['success' => true, 'maintenance' => $sm->getMaintenanceStatus()]);
            break;

        // ── Backup list ───────────────────────────────────
        case 'backup_list':
            $backupReadResult = $sm->getBackupHistoryReadResult();
            echo json_encode([
                'success' => true,
                'available' => $backupReadResult['status'] === 'ok',
                'read_status' => $backupReadResult['status'],
                'database_available' => $sm->isDatabaseAvailable(),
                'backups' => $backupReadResult['backups'],
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown GET action: ' . htmlspecialchars($action)]);
            break;
    }
    exit;
}

/* ══════════════════════════════════════════════════════════
   WRITE ACTIONS (POST) — CSRF validated inside SystemManager
══════════════════════════════════════════════════════════ */
if ($method === 'POST') {
    $rawCsrfToken = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $csrfToken = is_string($rawCsrfToken) ? trim($rawCsrfToken) : '';
    dt_api_require_csrf($csrfToken, $_POST);

    $sessionRole = strtolower((string)(
        $_SESSION['admin_user']['role']
        ?? $_SESSION['admin_role']
        ?? $_SESSION['user']['role']
        ?? ''
    ));
    if ($sessionRole !== 'super_admin') {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'forbidden',
            'message' => 'System changes require a Super Admin account.'
        ]);
        exit;
    }
    $adminId = (int)($_SESSION['admin_user']['id'] ?? $_SESSION['user']['id'] ?? 0);
    $adminId = $adminId > 0 ? $adminId : null;

    switch ($action) {

        // ── Maintenance Settings Save (legacy action name) ─
        case 'general':
        case 'mail':
        case 'seo':
        case 'b2b':
        case 'payments':
        case 'security':
        case 'notifications_settings':
            $section = $action;
            if (array_key_exists('section', $_POST)) {
                if (!is_string($_POST['section'])) {
                    $rejectInvalidTextPostField('section');
                    break;
                }
                $section = trim($_POST['section']);
            }

            $sectionMatchesAction = $action === 'general'
                ? in_array($section, ['general', 'maintenance'], true)
                : $section === $action;
            $allowedSettings = $sm->getAllowedSettingsKeys($section);
            if (!$sectionMatchesAction || $allowedSettings === null) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'invalid_settings_section',
                    'message' => 'The requested settings section is not available for this action.',
                ]);
                break;
            }

            $settings = $_POST;
            unset($settings['action'], $settings['section'], $settings['_csrf']);
            foreach ($settings as $key => $value) {
                if (!is_string($key) || !in_array($key, $allowedSettings, true) || !is_scalar($value)) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'error' => 'unsupported_settings_field',
                        'message' => 'One or more settings fields are not allowed for this section.',
                    ]);
                    break 2;
                }
                if ($key === 'maintenance_eta' && !SystemManager::isValidMaintenanceEta($value)) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'error' => 'invalid_maintenance_eta',
                        'message' => 'Estimated return time must be a valid Asia/Kolkata date and time or blank.'
                    ]);
                    break 2;
                }
            }

            if ($settings === []) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'empty_settings',
                    'message' => 'At least one supported setting is required.',
                ]);
                break;
            }

            $ok = $sm->saveSettings($section, $settings, $csrfToken, $adminId);
            echo json_encode([
                'success' => $ok,
                'message' => $ok ? 'Settings saved successfully.' : 'Failed to save settings. Check CSRF or permissions.',
            ]);
            break;

        // ── Feature Flag Toggle ───────────────────────────
        case 'feature_flag_toggle':
            $key = $readTextPostField('key');
            if ($key === null || $key === '') {
                $rejectInvalidTextPostField('key');
                break;
            }
            $enabled = $readBooleanPostField('enabled');
            if ($enabled === null) {
                $rejectInvalidBooleanPostField('enabled');
                break;
            }
            $ok = $sm->setFeatureFlag($key, $enabled, $csrfToken, $adminId);
            echo json_encode([
                'success' => $ok,
                'message' => $ok ? 'Flag "' . htmlspecialchars($key) . '" ' . ($enabled ? 'enabled' : 'disabled') . '.' : 'Flag update failed.',
            ]);
            break;

        // ── Manual Cron Run ───────────────────────────────
        case 'cron_run':
            $job = $readTextPostField('job');
            if ($job === null || $job === '') {
                $rejectInvalidTextPostField('job');
                break;
            }
            $result = $sm->runCronJob($job, $adminId);
            echo json_encode([
                'success' => $result['success'],
                'message' => $result['message'] ?? 'Cron job dispatched.',
                'history_saved' => $result['history_saved'] ?? null,
            ]);
            break;

        // ── Cron Toggle Enable/Disable ────────────────────
        case 'cron_toggle':
            $job = $readTextPostField('job');
            if ($job === null || $job === '') {
                $rejectInvalidTextPostField('job');
                break;
            }
            $enabled = $readBooleanPostField('enabled');
            if ($enabled === null) {
                $rejectInvalidBooleanPostField('enabled');
                break;
            }
            $result = $sm->toggleCronJob($job, $enabled, $adminId);
            echo json_encode([
                'success' => !empty($result['success']),
                'message' => $result['message'] ?? 'Cron job could not be updated.',
            ]);
            break;

        // ── Cache Purge ───────────────────────────────────
        case 'cache_purge':
            $type = array_key_exists('type', $_POST) ? $readTextPostField('type') : 'all';
            if ($type === null || $type === '') {
                $rejectInvalidTextPostField('type');
                break;
            }
            $result = $sm->purgeCache($type, $csrfToken);
            echo json_encode([
                'success' => $result['success'],
                'message' => $result['message'] ?? 'Cache purged.',
            ]);
            break;

        // ── Maintenance Mode Toggle ───────────────────────
        case 'maintenance_toggle':
            $enable = $readBooleanPostField('enable');
            if ($enable === null) {
                $rejectInvalidBooleanPostField('enable');
                break;
            }
            // Dangerous operation — requires re-auth password
            $password = $readTextPostField('password');
            if ($password === null || $password === '') {
                $rejectInvalidTextPostField('password');
                break;
            }
            $verify = $sm->verifyDangerousOperation('maintenance_toggle', $password, $csrfToken);
            if (empty($verify['verified']) && empty($verify['allowed'])) {
                http_response_code((int)($verify['http_status'] ?? 403));
                echo json_encode(['success' => false, 'message' => $verify['message'] ?? $verify['reason'] ?? 'Permission denied.']);
                break;
            }
            $ok = $sm->setMaintenanceMode($enable, $adminId);
            echo json_encode([
                'success' => $ok,
                'message' => $ok ? 'Maintenance mode ' . ($enable ? 'ENABLED' : 'DISABLED') . ' successfully.' : 'Operation failed.',
            ]);
            break;

        // ── Run Backup ────────────────────────────────────
        case 'backup_run':
            $result = $sm->triggerBackup($csrfToken);
            echo json_encode([
                'success' => !empty($result['success']),
                'message' => $result['message'] ?? 'Backup did not complete.',
                'backup' => !empty($result['success']) ? [
                    'name' => $result['name'] ?? null,
                    'size' => $result['size'] ?? null,
                    'sha256' => $result['sha256'] ?? null,
                    'table_count' => $result['table_count'] ?? null,
                    'row_count' => $result['row_count'] ?? null,
                ] : null,
            ]);
            break;

        // ── Delete Backup ─────────────────────────────────
        case 'backup_delete':
            $file = $readTextPostField('file');
            if ($file === null || $file === '') {
                $rejectInvalidTextPostField('file');
                break;
            }
            $password = $readTextPostField('password');
            if ($password === null || $password === '') {
                $rejectInvalidTextPostField('password');
                break;
            }
            $verify = $sm->verifyDangerousOperation('backup_delete', $password, $csrfToken);
            if (empty($verify['verified']) && empty($verify['allowed'])) {
                http_response_code((int)($verify['http_status'] ?? 403));
                echo json_encode(['success' => false, 'message' => $verify['message'] ?? $verify['reason'] ?? 'Permission denied.']);
                break;
            }
            $ok = $sm->deleteBackup($file);
            echo json_encode([
                'success' => $ok,
                'message' => $ok ? 'Backup deleted.' : 'Delete failed — file not found.',
            ]);
            break;

        // ── Flush System Logs ─────────────────────────────
        case 'logs_flush':
            $password = $readTextPostField('password');
            if ($password === null || $password === '') {
                $rejectInvalidTextPostField('password');
                break;
            }
            $level = array_key_exists('level', $_POST) ? $readTextPostField('level') : '';
            if ($level === null) {
                $rejectInvalidTextPostField('level');
                break;
            }
            $verify = $sm->verifyDangerousOperation('logs_flush', $password, $csrfToken);
            if (empty($verify['verified']) && empty($verify['allowed'])) {
                http_response_code((int)($verify['http_status'] ?? 403));
                echo json_encode(['success' => false, 'message' => $verify['message'] ?? $verify['reason'] ?? 'Permission denied.']);
                break;
            }
            $result = $sm->flushSystemLogs($level ?: null, $adminId);
            echo json_encode([
                'success' => !empty($result['success']),
                'message' => $result['message'] ?? 'Log purge failed.',
                'deleted_count' => $result['deleted_count'] ?? 0,
                'error_log_cleared' => $result['error_log_cleared'] ?? null,
            ]);
            break;

        // ── DB Optimize ───────────────────────────────────
        case 'db_optimize':
            $password = $readTextPostField('password');
            if ($password === null || $password === '') {
                $rejectInvalidTextPostField('password');
                break;
            }
            $verify = $sm->verifyDangerousOperation('db_optimize', $password, $csrfToken);
            if (empty($verify['verified']) && empty($verify['allowed'])) {
                http_response_code((int)($verify['http_status'] ?? 403));
                echo json_encode(['success' => false, 'message' => $verify['message'] ?? 'Permission denied.']);
                break;
            }
            $result = $sm->optimizeDatabaseResult($csrfToken, $adminId);
            echo json_encode([
                'success' => !empty($result['success']),
                'message' => $result['message'] ?? 'Database optimization failed.',
                'optimized_count' => $result['count'] ?? 0,
                'optimized_tables' => $result['optimized_tables'] ?? [],
                'failed_tables' => $result['failed_tables'] ?? [],
                'driver' => $result['driver'] ?? null,
            ]);
            break;

        // ── Save Cron Schedule ────────────────────────────
        case 'cron_save':
            $job = $readTextPostField('job');
            if ($job === null || $job === '') {
                $rejectInvalidTextPostField('job');
                break;
            }
            $schedule = $readTextPostField('schedule');
            if ($schedule === null || $schedule === '') {
                $rejectInvalidTextPostField('schedule');
                break;
            }
            if (!\DTBrand\CronSchedule::isValid($schedule)) {
                echo json_encode([
                    'success' => false,
                    'error' => 'invalid_schedule',
                    'message' => 'Enter a valid five-field cron schedule: minute, hour, day of month, month, and day of week.',
                ]);
                break;
            }
            if (!SystemManager::cronJobHasHandler($job)) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'unsupported_cron_job',
                    'message' => 'This registered job has no executable handler, so its schedule cannot be changed.',
                ]);
                break;
            }
            $ok = $sm->saveCronSchedule($job, $schedule, $csrfToken, $adminId);
            echo json_encode([
                'success' => $ok,
                'message' => $ok ? 'Cron schedule saved.' : 'The cron job was not found or its schedule could not be saved.',
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown POST action: ' . htmlspecialchars($action)]);
            break;
    }
    exit;
}

/* ── Method Not Allowed ──────────────────────────────────── */
http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
