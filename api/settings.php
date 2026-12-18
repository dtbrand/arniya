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
 * Reads and writes require the system settings permission. Writes are also
 * limited to keys exposed by the store, company, shipping, and CMS editors;
 * arbitrary system/security settings must use their dedicated controls.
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
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;

dt_api_require_admin('read or change store settings');
if ($method === 'POST') {
    dt_api_require_csrf();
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
$settingsEditorKeys = [
    'site_name', 'store_title', 'store_tagline', 'support_phone', 'support_email',
    'whatsapp_number', 'company_legal_name', 'company_gstin', 'company_pan',
    'company_address', 'company_state', 'company_pincode', 'order_prefix',
    'warehouse_address', 'warehouse_city', 'warehouse_state', 'warehouse_pincode',
    'free_shipping_threshold', 'flat_shipping_retail', 'flat_shipping_trade',
    'default_courier', 'contact_showroom_address', 'contact_whatsapp_hotline',
    'contact_wholesale_line', 'contact_support_email', 'contact_wholesale_email',
    'contact_business_hours', 'contact_gstin', 'about_headline', 'about_narrative',
    'about_looms_stat', 'about_wholesale_stat', 'about_meta_desc'
];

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
    $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `key_name` VARCHAR(100) NOT NULL UNIQUE,
        `value` TEXT NULL,
        `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (\Throwable $e) {
}

if ($method === 'POST') {
    $sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? ''));
    if ($sessionRole !== 'super_admin' && $sessionRole !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only an Admin may change store settings.']);
        exit;
    }

    $payload = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
    $kv = $payload['settings'] ?? null;
    if (!is_array($kv) || empty($kv)) {
        if (isset($payload['key_name'])) {
            $kv = [$payload['key_name'] => $payload['value'] ?? ''];
        } elseif (is_array($payload)) {
            $candidate = [];
            foreach ($payload as $k => $v) {
                if (!in_array($k, ['action', 'csrf_token', 'save_settings'], true) && is_string($k) && strlen($k) <= 100) {
                    $candidate[$k] = $v;
                }
            }
            if (!empty($candidate)) {
                $kv = $candidate;
            }
        }
    }

    if (!is_array($kv) || empty($kv)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No settings supplied. Send settings: { key: value, … }.']);
        exit;
    }

    $normalizedSettings = [];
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
        $normalizedSettings[$key] = $value;
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO settings (key_name, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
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
                \DTBrand\AuditManager::getInstance()->log('settings', 'update', "Saved {$saved} store setting(s)", [
                    'keys' => array_keys($normalizedSettings),
                    'admin' => $_SESSION['admin_user']['email'] ?? 'admin'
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
