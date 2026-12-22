<?php
/**
 * api/settings.php — Store Settings Key-Value API
 * DT Brand's & Jai Hanuman Tex
 *
 * Backs admin/settings/. The four settings pages rendered hardcoded inputs
 * (two of them readonly, the rest with no inputs at all) and Save buttons
 * that only raised toasts. The `settings` key-value table ships with the
 * 2026_08_30 migration — this endpoint makes it usable.
 *
 * Reads require system log-view access. Business settings writes require the
 * system settings permission; public CMS writes require marketing edit and
 * publish permissions. Each write remains limited to its editor's fields.
 *
 * Actions (POST): save ({settings: {key: value}})   Action (GET): list
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET or POST for this endpoint.']);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/OrderNumberSettings.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;

if ($method === 'GET') {
    dt_api_require_admin('read store settings');
} elseif (!dt_api_is_admin()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'unauthorized',
        'message' => 'Admin sign-in required to change settings. Please sign in at /admin/login.php and try again.'
    ]);
    exit;
}

$pdo = Database::getConnection();

// In-memory fallback if database is in mock mode or CLI environment
$mockDefaults = [
    'site_name' => "DT Brand's (Jai Hanuman Tex)",
    'store_title' => "DT Brand's (Jai Hanuman Tex)",
    'store_tagline' => 'Premium Ethnic Wear, Reseller & Wholesale Hub',
    'support_phone' => '917046363528',
    'support_email' => '',
    'whatsapp_number' => '+91 70463 63528',
    'company_legal_name' => '',
    'company_gstin' => '',
    'company_address' => '',
    'company_state' => '',
    'company_pincode' => '',
    'order_prefix' => 'DT-ORD-',
    'free_shipping_threshold' => '',
    'flat_shipping_retail' => '',
    'flat_shipping_trade' => '',
    'default_courier' => ''
];

// Keep this endpoint scoped to fields with an actual settings/CMS editor.
// The settings table also contains system controls (for example maintenance
// mode and access policy); a generic admin form must never be able to mutate
// those by submitting an arbitrary key.
$cmsSettingsEditorKeys = [
    'contact_showroom_address', 'contact_whatsapp_hotline', 'contact_wholesale_line',
    'contact_support_email', 'contact_wholesale_email', 'contact_business_hours',
    'contact_gstin', 'about_headline', 'about_narrative', 'about_looms_stat',
    'about_wholesale_stat', 'about_meta_desc'
];
$settingsEditorKeys = [
    'site_name', 'store_title', 'store_tagline', 'support_phone', 'support_email',
    'whatsapp_number', 'company_legal_name', 'company_gstin', 'company_pan',
    'company_address', 'company_state', 'company_pincode', 'order_prefix',
    'warehouse_address', 'warehouse_city', 'warehouse_state', 'warehouse_pincode',
    'free_shipping_threshold', 'flat_shipping_retail', 'flat_shipping_trade',
    'default_courier', ...$cmsSettingsEditorKeys
];

if ($method === 'POST') {
    $decodedPayload = json_decode((string)file_get_contents('php://input'), true);
    $payload = is_array($decodedPayload) && $decodedPayload !== [] ? $decodedPayload : $_POST;
    $kv = $payload['settings'] ?? null;
    if (!is_array($kv) || $kv === []) {
        if (array_key_exists('key_name', $payload)) {
            $keyName = $payload['key_name'];
            $kv = is_string($keyName) ? [$keyName => ($payload['value'] ?? '')] : null;
        } elseif (is_array($payload)) {
            $candidate = [];
            foreach ($payload as $k => $v) {
                if (!in_array($k, ['action', 'csrf_token', 'save_settings'], true) && is_string($k) && strlen($k) <= 100) {
                    $candidate[$k] = $v;
                }
            }
            if ($candidate !== []) {
                $kv = $candidate;
            }
        }
    }

    if (!is_array($kv) || $kv === []) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No settings supplied. Send settings: { key: value, … }.']);
        exit;
    }

    $normalizedSettings = [];
    $containsCmsSettings = false;
    $containsBusinessSettings = false;
    foreach ($kv as $key => $value) {
        $key = is_string($key) ? trim($key) : '';
        if ($key === '' || !in_array($key, $settingsEditorKeys, true) || !is_scalar($value)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'One or more settings fields are unsupported.']);
            exit;
        }
        $value = (string)$value;
        if (strlen($value) > 65535) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'A settings value is too long.']);
            exit;
        }
        if (in_array($key, ['support_email', 'contact_support_email', 'contact_wholesale_email'], true)) {
            $value = trim($value);
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'invalid_email',
                    'message' => 'Enter a valid email address or leave the field blank.'
                ]);
                exit;
            }
        }
        if ($key === 'order_prefix') {
            $value = trim($value);
            if ($value !== '' && \DTBrand\OrderNumberSettings::isValidPrefix($value) === false) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Order prefix must use 1–30 letters, numbers, hyphens, or underscores and start with a letter or number.'
                ]);
                exit;
            }
        }
        if (in_array($key, $cmsSettingsEditorKeys, true)) {
            $containsCmsSettings = true;
        } else {
            $containsBusinessSettings = true;
        }
        $normalizedSettings[$key] = $value;
    }

    if (array_key_exists('site_name', $normalizedSettings) || array_key_exists('store_title', $normalizedSettings)) {
        if (array_key_exists('site_name', $normalizedSettings)
            && array_key_exists('store_title', $normalizedSettings)
            && trim((string)$normalizedSettings['site_name']) !== trim((string)$normalizedSettings['store_title'])) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'brand_name_mismatch',
                'message' => 'Store name and store title must match. Save one consistent brand name.'
            ]);
            exit;
        }
        $canonicalStoreTitle = trim((string)($normalizedSettings['store_title'] ?? $normalizedSettings['site_name']));
        $normalizedSettings['store_title'] = $canonicalStoreTitle;
        $normalizedSettings['site_name'] = $canonicalStoreTitle;
    }

    if ($containsCmsSettings && $containsBusinessSettings) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'mixed_settings_permissions', 'message' => 'Save business settings and public CMS content in separate requests.']);
        exit;
    }
    if ($containsCmsSettings) {
        dt_api_require_admin('edit public CMS contact and about content', 'marketing');
        dt_api_require_admin('publish public CMS contact and about content', 'marketing');
    } else {
        dt_api_require_admin('change store settings', 'system');
    }
    dt_api_require_csrf();
}

if ($pdo === null || Database::isMockMode()) {
    if ($method === 'POST') {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'status' => 'unavailable',
            'error' => 'storage_unavailable',
            'mock' => true,
            'message' => 'Settings were not saved because persistent database storage is unavailable.'
        ]);
        exit;
    }

    $singleKey = trim((string)($_GET['key'] ?? ''));
    if ($singleKey !== '') {
        if (!in_array($singleKey, $settingsEditorKeys, true)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Setting not found.']);
            exit;
        }
        echo json_encode(['success' => true, 'key' => $singleKey, 'value' => $mockDefaults[$singleKey] ?? null, 'mock' => true]);
        exit;
    }

    $visibleMockDefaults = array_intersect_key($mockDefaults, array_flip($settingsEditorKeys));
    echo json_encode(['success' => true, 'count' => count($visibleMockDefaults), 'settings' => $visibleMockDefaults, 'mock' => true]);
    exit;
}

// Self-heal for installs predating the 2026_08_30 migration.
try {
    if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
            `id` INTEGER PRIMARY KEY AUTOINCREMENT,
            `key_name` TEXT NOT NULL UNIQUE,
            `value` TEXT NULL,
            `updated_at` TEXT DEFAULT CURRENT_TIMESTAMP
        )");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `key_name` VARCHAR(100) NOT NULL UNIQUE,
            `value` TEXT NULL,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
} catch (\Throwable $e) {
}

if ($method === 'POST') {
    try {
        $pdo->beginTransaction();
        $settingsDriver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $upsertSql = $settingsDriver === 'sqlite'
            ? 'INSERT INTO settings (key_name, `value`) VALUES (?, ?) ON CONFLICT(key_name) DO UPDATE SET `value` = excluded.`value`'
            : 'INSERT INTO settings (key_name, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)';
        $stmt = $pdo->prepare(
            $upsertSql
        );
        $saved = 0;
        foreach ($normalizedSettings as $key => $value) {
            $stmt->execute([$key, $value]);
            $saved++;
        }
        $pdo->commit();

        // Trace audit log
        if (file_exists(__DIR__ . '/../src/AuditManager.php')) {
            require_once __DIR__ . '/../src/AuditManager.php';
            try {
                $adminId = $_SESSION['admin_user']['id'] ?? $_SESSION['admin_user_id'] ?? null;
                $settingsArea = $containsCmsSettings ? 'cms' : 'store';
                \DTBrand\AuditManager::getInstance()->log([
                    'action' => 'update',
                    'entity_type' => 'settings',
                    'entity_id' => $settingsArea,
                    'user_id' => is_numeric($adminId) ? (int)$adminId : null,
                    'user_name' => (string)($_SESSION['admin_user']['email'] ?? $_SESSION['admin_user_name'] ?? 'admin'),
                    'actor_role' => (string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? 'admin'),
                    'new_values' => ['keys' => array_keys($normalizedSettings), 'count' => $saved],
                    'details' => "Saved {$saved} {$settingsArea} setting(s)."
                ]);
            } catch (\Throwable $ae) {}
        }

        echo json_encode(['success' => true, 'saved' => $saved, 'message' => $saved . ' setting(s) saved successfully.']);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Settings request could not be completed. Please try again shortly.']);
    }
    exit;
}

// GET list or single key
$singleKey = trim((string)($_GET['key'] ?? ''));
if ($singleKey !== '') {
    if (!in_array($singleKey, $settingsEditorKeys, true)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Setting not found.']);
        exit;
    }
    try {
        $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE key_name = ? LIMIT 1');
        $stmt->execute([$singleKey]);
        $val = $stmt->fetchColumn();
        echo json_encode(['success' => true, 'key' => $singleKey, 'value' => $val !== false ? $val : null]);
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Settings request could not be completed. Please try again shortly.']);
    }
    exit;
}

try {
    $rows = Database::query('SELECT key_name, `value`, updated_at FROM settings ORDER BY key_name ASC');
    $map = [];
    foreach ($rows as $r) {
        if (in_array($r['key_name'], $settingsEditorKeys, true)) {
            $map[$r['key_name']] = $r['value'];
        }
    }
    $visibleRows = array_values(array_filter($rows, static fn(array $row): bool => in_array($row['key_name'], $settingsEditorKeys, true)));
    echo json_encode(['success' => true, 'count' => count($visibleRows), 'settings' => $map, 'rows' => $visibleRows]);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Settings request could not be completed. Please try again shortly.']);
}
