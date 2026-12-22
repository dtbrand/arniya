<?php
/**
 * api/shipping.php — Multi-Carrier Logistics & Serviceability Engine (Delhivery, BlueDart, TCI, DTDC)
 * Section 27: Shipping Admin Architecture & Logistics Suite
 * DT Brand's & Jai Hanuman Tex — Surat Logistics Depot
 */

require_once __DIR__ . '/cors.php';
cors_json();
require_once __DIR__ . '/../src/ShippingTracking.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Shipping API method is not supported.']);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/DispatchOriginSettings.php';

use DTBrand\Database;
use DTBrand\DispatchOriginSettings;

$isValidShippingMoney = static function (mixed $value, float $maximum): bool {
    if (is_int($value) || is_float($value)) {
        $number = (float)$value;
        return is_finite($number) && $number >= 0 && $number <= $maximum
            && round($number, 2) === $number;
    }
    if (!is_string($value) || !preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D', $value)) {
        return false;
    }
    return (float)$value <= $maximum;
};

/**
 * Log administrative and carrier operations to shipping_audit_logs table
 */
function shippingTableExists(\PDO $pdo, string $table): bool {
    try {
        $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
            $stmt->execute([$table]);
            return (bool)$stmt->fetchColumn();
        }
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
            $stmt->execute([$table]);
            return (bool)$stmt->fetchColumn();
        }
    } catch (\Throwable $e) {
        error_log('Shipping table availability check failed: ' . $e->getMessage());
    }
    return false;
}

function logShippingAudit(?\PDO $pdo, string $eventType, ?string $carrier, ?string $awb, ?string $orderNo, string $details, int $code = 200): bool {
    if ($pdo === null || Database::isMockMode()) return false;
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $admin = $_SESSION['admin_user']['name'] ?? ($_SESSION['admin_user']['email'] ?? ($_SESSION['admin']['username'] ?? 'System Admin'));
        $stmt = $pdo->prepare("INSERT INTO `shipping_audit_logs` (event_type, carrier, awb_number, order_number, admin_user, ip_address, details, status_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$eventType, $carrier, $awb, $orderNo, $admin, $ip, $details, $code]);
        return true;
    } catch (\Throwable $e) {
        error_log('Shipping audit write failed: ' . $e->getMessage());
        return false;
    }
}

try {
    $rawInput = file_get_contents('php://input');
    $decodedInput = json_decode($rawInput, true);
    $jsonData = is_array($decodedInput) ? $decodedInput : [];
    $data = !empty($jsonData) ? $jsonData : $_REQUEST;

    $rawAction = $data['action'] ?? ($_GET['action'] ?? 'check_pincode');
    if (!is_string($rawAction) || strlen($rawAction) > 30) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Shipping action must be bounded plain text.']);
        exit;
    }
    $action = trim($rawAction);
    $allowedActions = ['check_pincode', 'calculate_rates', 'get_rates', 'update_rates', 'track', 'get_zones', 'save_zone', 'get_carriers', 'test_carrier', 'get_shipments', 'get_exceptions', 'resolve_exception', 'generate_label', 'get_audit'];
    if (!in_array($action, $allowedActions, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Shipping action is not supported.']);
        exit;
    }
    if (in_array($action, ['update_rates', 'save_zone', 'test_carrier', 'resolve_exception'], true) && $method !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use POST for this shipping operation.']);
        exit;
    }
    $rawPincode = $data['pincode'] ?? ($_GET['pincode'] ?? '');
    if (!is_string($rawPincode) || strlen($rawPincode) > 12) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_pincode', 'message' => 'PIN code must be plain text.']);
        exit;
    }
    $pincode = trim($rawPincode);
    if ($action === 'save_zone') {
        foreach (['zone_code' => 50, 'zone_name' => 150, 'state_names' => 2000, 'city_names' => 2000, 'pincode_prefixes' => 255, 'sla' => 100] as $field => $maxLength) {
            if (!array_key_exists($field, $data)) continue;
            if (!is_string($data[$field]) || strlen($data[$field]) > $maxLength) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_zone', 'field' => $field, 'message' => 'Shipping zone fields must be bounded plain text.']);
                exit;
            }
        }
        foreach (['base_rate' => 10000000, 'per_unit_rate' => 10000000, 'free_threshold' => 1000000000] as $field => $maximum) {
            if (!array_key_exists($field, $data)) continue;
            $schemaMaximum = min((float)$maximum, 99999999.99);
            if (!$isValidShippingMoney($data[$field], $schemaMaximum)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_zone', 'field' => $field, 'message' => 'Shipping zone rates must be valid INR amounts with at most two decimal places.']);
                exit;
            }
        }
        if (array_key_exists('is_active', $data) && !in_array($data['is_active'], [0, 1, '0', '1', true, false], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_zone', 'field' => 'is_active', 'message' => 'Zone active state must be boolean.']);
            exit;
        }
    }
    if ($action === 'get_shipments') {
        $rawStatus = $data['status'] ?? ($_GET['status'] ?? 'all');
        $rawSearch = $data['search'] ?? ($_GET['search'] ?? '');
        $rawLimit = $data['limit'] ?? ($_GET['limit'] ?? 50);
        $rawPage = $data['page'] ?? ($_GET['page'] ?? 1);
        if (!is_string($rawStatus) || strlen($rawStatus) > 40 || !is_string($rawSearch) || strlen($rawSearch) > 200
            || (!(is_int($rawLimit) && $rawLimit >= 1 && $rawLimit <= 100) && !(is_string($rawLimit) && preg_match('/^[1-9][0-9]{0,2}$/D', $rawLimit) && (int)$rawLimit <= 100))
            || (!(is_int($rawPage) && $rawPage >= 1 && $rawPage <= 1000000) && !(is_string($rawPage) && preg_match('/^[1-9][0-9]{0,6}$/D', $rawPage) && (int)$rawPage <= 1000000))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_pagination_or_filter', 'message' => 'Shipment filters and pagination have invalid formats.']);
            exit;
        }
    }
    if ($action === 'resolve_exception') {
        $rawExceptionId = $data['exception_id'] ?? null;
        $rawExceptionStatus = $data['status'] ?? 'RE_ATTEMPT_SCHEDULED';
        $rawExceptionNotes = $data['notes'] ?? '';
        if ((!(is_int($rawExceptionId) && $rawExceptionId > 0 && $rawExceptionId <= 9999999999) && !(is_string($rawExceptionId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawExceptionId)))
            || !is_string($rawExceptionStatus) || strlen($rawExceptionStatus) > 40
            || !is_string($rawExceptionNotes) || strlen($rawExceptionNotes) > 2000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_exception', 'message' => 'Exception ID, status, and notes must use valid bounded values.']);
            exit;
        }
    }

    // ── 1. PINCODE SERVICEABILITY CHECK ──
    if ($action === 'check_pincode') {
        if (!preg_match('/^[1-9][0-9]{5}$/D', $pincode)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Please enter a valid 6-digit Indian PIN code.'
            ]);
            exit;
        }
        echo json_encode([
            'success' => true,
            'pincode' => $pincode,
            'serviceable' => null,
            'serviceability_status' => 'not_checked',
            'serviceability_source' => 'no_live_carrier_connector',
            'cod_available' => null,
            'prepaid_available' => null,
            'estimated_days' => null,
            'estimated_delivery_date' => null,
            'origin_hub' => null,
            'supported_couriers' => [],
            'message' => 'PIN format is valid. Carrier serviceability, rates, and delivery estimate are unavailable because no live carrier connector is configured.'
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 2. CALCULATE LOGISTICS RATES ──
    if ($action === 'calculate_rates') {
        http_response_code(501);
        echo json_encode([
            'success' => false,
            'error' => 'Carrier rate calculation is unavailable because no live carrier connector is configured.',
            'rates' => []
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 3. GET SHIPPING RATE MATRIX ──
    if ($action === 'get_rates') {
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Configured shipping rates are unavailable.', 'rates' => []]);
            exit;
        }

        try {
            $hasZones = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_zones'")->fetchColumn();
            if ($hasZones > 0) {
                $rows = $pdo->query("SELECT * FROM `shipping_zones` WHERE is_active=1 ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
                $slabs = array_map(function($r) {
                    return [
                        'id' => (int)$r['id'],
                        'zone_code' => (string)$r['zone_code'],
                        'zone_name' => (string)$r['zone_name'],
                        'coverage' => (string)($r['city_names'] ?? ($r['state_names'] ?? '')),
                        'base_rate' => (float)$r['base_rate'],
                        'per_unit_rate' => (float)$r['per_unit_rate'],
                        'free_threshold' => (float)$r['free_threshold'],
                        'sla' => (string)($r['sla'] ?? '')
                    ];
                }, $rows);
            } else {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Shipping zone configuration is unavailable.', 'rates' => []]);
                exit;
            }
        } catch (\Throwable $e) {
            error_log('Configured shipping rates unavailable: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Configured shipping rates could not be loaded.', 'rates' => []]);
            exit;
        }

        echo json_encode(['success' => true, 'rates' => $slabs], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 4. UPDATE SHIPPING RATE MATRIX (ADMIN ONLY) ──
    if ($action === 'update_rates') {
        if ($method !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use POST to update shipping rates.']);
            exit;
        }
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('update shipping rates');
        dt_api_require_csrf();

        $ratesInput = $data['rates'] ?? [];
        if (is_string($ratesInput)) {
            $ratesInput = json_decode($ratesInput, true) ?: [];
        }

        if (!is_array($ratesInput) || !array_is_list($ratesInput) || empty($ratesInput) || count($ratesInput) > 100) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Valid rates array required.']);
            exit;
        }

        $validatedRates = [];
        foreach ($ratesInput as $rateInput) {
            if (!is_array($rateInput)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Each rate entry must be an object.']);
                exit;
            }
            foreach (['zone_code' => 50, 'zone_name' => 150, 'coverage' => 2000, 'city_names' => 2000, 'sla' => 100] as $field => $maxLength) {
                if (array_key_exists($field, $rateInput) && (!is_string($rateInput[$field]) || strlen($rateInput[$field]) > $maxLength)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_rate', 'field' => $field, 'message' => 'Rate fields must be bounded plain text.']);
                    exit;
                }
            }
            $code = trim((string)($rateInput['zone_code'] ?? ''));
            $name = trim((string)($rateInput['zone_name'] ?? ''));
            $baseRaw = $rateInput['base_rate'] ?? null;
            $perUnitRaw = $rateInput['per_unit_rate'] ?? null;
            $freeRaw = $rateInput['free_threshold'] ?? null;
            $sla = trim((string)($rateInput['sla'] ?? ''));
            if ($code === '' || strlen($code) > 50 || !preg_match('/^[a-zA-Z0-9_-]+$/', $code)
                || $name === '' || strlen($name) > 150
                || !$isValidShippingMoney($baseRaw, 10000000)
                || !$isValidShippingMoney($perUnitRaw, 10000000)
                || !$isValidShippingMoney($freeRaw, 99999999.99)
                || strlen($sla) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Rate entries require valid names, zone codes, INR amounts with at most two decimal places, and a planning note of at most 100 characters.']);
                exit;
            }
            $validatedRates[] = [
                'zone_code' => $code,
                'zone_name' => $name,
                'coverage' => trim((string)($rateInput['coverage'] ?? ($rateInput['city_names'] ?? ''))),
                'base_rate' => (float)$baseRaw,
                'per_unit_rate' => (float)$perUnitRaw,
                'free_threshold' => (float)$freeRaw,
                'sla' => $sla
            ];
        }
        $ratesInput = $validatedRates;

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                if (!shippingTableExists($pdo, 'shipping_zones') || !shippingTableExists($pdo, 'shipping_audit_logs')) {
                    throw new \RuntimeException('Shipping configuration or audit storage is unavailable.');
                }
                $isSqlite = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
                $upsertSql = $isSqlite
                    ? "INSERT INTO `shipping_zones` (zone_code, zone_name, city_names, base_rate, per_unit_rate, free_threshold, sla)
                       VALUES (?, ?, ?, ?, ?, ?, ?)
                       ON CONFLICT(zone_code) DO UPDATE SET
                           zone_name = excluded.zone_name,
                           city_names = excluded.city_names,
                           base_rate = excluded.base_rate,
                           per_unit_rate = excluded.per_unit_rate,
                           free_threshold = excluded.free_threshold,
                           sla = excluded.sla,
                           updated_at = CURRENT_TIMESTAMP"
                    : "INSERT INTO `shipping_zones` (zone_code, zone_name, city_names, base_rate, per_unit_rate, free_threshold, sla)
                       VALUES (?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE
                           zone_name = VALUES(zone_name),
                           city_names = VALUES(city_names),
                           base_rate = VALUES(base_rate),
                           per_unit_rate = VALUES(per_unit_rate),
                           free_threshold = VALUES(free_threshold),
                           sla = VALUES(sla),
                           updated_at = CURRENT_TIMESTAMP";
                $upsert = $pdo->prepare($upsertSql);

                $pdo->beginTransaction();
                foreach ($ratesInput as $r) {
                    $code = $r['zone_code'];
                    $name = $r['zone_name'];
                    $coverage = $r['coverage'];
                    $base = $r['base_rate'];
                    $perUnit = $r['per_unit_rate'];
                    $free = $r['free_threshold'];
                    $sla = $r['sla'];

                    $upsert->execute([$code, $name, $coverage, $base, $perUnit, $free, $sla]);
                }

                if (!logShippingAudit($pdo, 'RATE_UPDATE', null, null, null, 'Updated ' . count($ratesInput) . ' shipping freight rate slabs.')) {
                    throw new \RuntimeException('Shipping rate audit could not be recorded.');
                }
                $pdo->commit();

                echo json_encode([
                    'success' => true,
                    'message' => 'Shipping freight rate slabs saved successfully.'
                ]);
                exit;
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Shipping rate update failed: ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Shipping rate changes and their audit record could not be saved. No rate changes were kept.']);
                exit;
            }
        }

        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Shipping rate storage is unavailable; no rates were saved.']);
        exit;
    }

    // ── 5. TRACK SAVED AWB STATUS (NO CARRIER LIVE FEED CONFIGURED) ──
    if ($action === 'track') {
        $rawAwb = $data['awb'] ?? ($_GET['awb'] ?? '');
        if (!is_string($rawAwb) || strlen($rawAwb) > 100 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9\/-]{0,99}$/D', trim($rawAwb))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_awb', 'message' => 'AWB / tracking number must be bounded plain text.']);
            exit;
        }
        $awb = trim($rawAwb);

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Saved shipment records are unavailable.']);
            exit;
        }

        try {
            $oStmt = $pdo->prepare('SELECT * FROM orders WHERE tracking_number = ? OR awb_number = ? LIMIT 1');
            $oStmt->execute([$awb, $awb]);
            $orderRecord = $oStmt->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('Shipping tracking lookup failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Shipment status could not be read.']);
            exit;
        }

        if (!$orderRecord) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'No saved shipment matches this tracking number.']);
            exit;
        }

        $fulfillmentStatus = strtolower(trim((string)($orderRecord['fulfillment_status'] ?? '')));
        $orderStatus = strtolower(trim((string)($orderRecord['order_status'] ?? '')));
        // Older rows may have a blank fulfillment field while order_status is
        // populated. Cancellation in either persisted field takes precedence
        // so readers do not present a cancelled order as delivered.
        $storedStatus = in_array('cancelled', [$fulfillmentStatus, $orderStatus], true)
            ? 'cancelled'
            : ($fulfillmentStatus !== '' ? $fulfillmentStatus : $orderStatus);
        $statusLabels = [
            'pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Processing',
            'packed' => 'Packed', 'shipped' => 'Shipped', 'dispatched' => 'Dispatched',
            'in_transit' => 'In Transit', 'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'return_initiated' => 'Return Initiated',
            'returned' => 'Returned'
        ];
        $history = \DTBrand\ShippingTracking::readStatusEvents($pdo, (int)($orderRecord['id'] ?? 0));
        $events = [];
        foreach ($history['events'] as $historyEvent) {
            $historyStatus = strtolower(trim($historyEvent['status']));
            $events[] = [
                'status' => $statusLabels[$historyStatus] ?? ucfirst(str_replace('_', ' ', $historyStatus)),
                'timestamp' => $historyEvent['timestamp']
            ];
        }

        $trackingSource = (string)($orderRecord['tracking_number'] ?? '');
        if ($trackingSource === '') $trackingSource = (string)($orderRecord['awb_number'] ?? $awb);
        $carrier = trim((string)($orderRecord['courier_name'] ?? $orderRecord['courier_partner'] ?? ''));
        echo json_encode([
            'success' => true,
            'tracking_source' => 'saved_order_status',
            'carrier_live_tracking' => false,
            'awb' => $trackingSource,
            'carrier' => $carrier !== '' ? $carrier : 'Not assigned',
            'current_status' => $statusLabels[$storedStatus] ?? ($storedStatus !== '' ? ucfirst(str_replace('_', ' ', $storedStatus)) : 'Unknown'),
            'events' => $events,
            'status_history_available' => $history['available'],
            'order_number' => $orderRecord['order_number'] ?? null
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 6. GET GEOGRAPHIC ZONES & COVERAGE (ADMIN) ──
    if ($action === 'get_zones') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('view shipping zones');
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Shipping zone storage is unavailable.', 'zones' => []]);
            exit;
        }
        try {
            $hasTable = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_zones'")->fetchColumn();
            if ($hasTable < 1) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Shipping zone table is unavailable.', 'zones' => []]);
                exit;
            }
            $zones = $pdo->query("SELECT * FROM `shipping_zones` ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('Shipping zones API lookup failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Shipping zone records could not be loaded.', 'zones' => []]);
            exit;
        }
        echo json_encode(['success' => true, 'zones' => $zones], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 7. SAVE GEOGRAPHIC ZONE (ADMIN ONLY) ──
    if ($action === 'save_zone') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('save shipping zone');
        dt_api_require_csrf();

        $zoneCode = trim((string)($data['zone_code'] ?? ''));
        $zoneName = trim((string)($data['zone_name'] ?? ''));
        $stateNames = trim((string)($data['state_names'] ?? ''));
        $cityNames = trim((string)($data['city_names'] ?? ''));
        $pincodePrefixes = trim((string)($data['pincode_prefixes'] ?? ''));
        $baseRateRaw = $data['base_rate'] ?? null;
        $perUnitRateRaw = $data['per_unit_rate'] ?? null;
        $freeThresholdRaw = $data['free_threshold'] ?? null;
        $baseRate = is_numeric($baseRateRaw) ? (float)$baseRateRaw : -1;
        $perUnitRate = is_numeric($perUnitRateRaw) ? (float)$perUnitRateRaw : -1;
        $freeThreshold = is_numeric($freeThresholdRaw) ? (float)$freeThresholdRaw : -1;
        $sla = trim((string)($data['sla'] ?? ''));
        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

        if ($zoneCode === '' || strlen($zoneCode) > 50 || !preg_match('/^[a-zA-Z0-9_-]+$/', $zoneCode)
            || $zoneName === '' || strlen($zoneName) > 150
            || !$isValidShippingMoney($baseRateRaw, 10000000)
            || !$isValidShippingMoney($perUnitRateRaw, 10000000)
            || !$isValidShippingMoney($freeThresholdRaw, 99999999.99)
            || strlen($sla) > 100 || !in_array($isActive, [0, 1], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Provide a valid zone code/name and non-negative configured rates.']);
            exit;
        }

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                if (!shippingTableExists($pdo, 'shipping_zones') || !shippingTableExists($pdo, 'shipping_audit_logs')) {
                    throw new \RuntimeException('Shipping configuration or audit storage is unavailable.');
                }
                $isSqlite = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
                $upsertSql = $isSqlite
                    ? "INSERT INTO `shipping_zones` (zone_code, zone_name, state_names, city_names, pincode_prefixes, base_rate, per_unit_rate, free_threshold, sla, is_active)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                       ON CONFLICT(zone_code) DO UPDATE SET
                           zone_name = excluded.zone_name,
                           state_names = excluded.state_names,
                           city_names = excluded.city_names,
                           pincode_prefixes = excluded.pincode_prefixes,
                           base_rate = excluded.base_rate,
                           per_unit_rate = excluded.per_unit_rate,
                           free_threshold = excluded.free_threshold,
                           sla = excluded.sla,
                           is_active = excluded.is_active,
                           updated_at = CURRENT_TIMESTAMP"
                    : "INSERT INTO `shipping_zones` (zone_code, zone_name, state_names, city_names, pincode_prefixes, base_rate, per_unit_rate, free_threshold, sla, is_active)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE
                           zone_name = VALUES(zone_name),
                           state_names = VALUES(state_names),
                           city_names = VALUES(city_names),
                           pincode_prefixes = VALUES(pincode_prefixes),
                           base_rate = VALUES(base_rate),
                           per_unit_rate = VALUES(per_unit_rate),
                           free_threshold = VALUES(free_threshold),
                           sla = VALUES(sla),
                           is_active = VALUES(is_active),
                           updated_at = CURRENT_TIMESTAMP";
                $stmt = $pdo->prepare($upsertSql);
                $pdo->beginTransaction();
                $stmt->execute([$zoneCode, $zoneName, $stateNames, $cityNames, $pincodePrefixes, $baseRate, $perUnitRate, $freeThreshold, $sla, $isActive]);

                if (!logShippingAudit($pdo, 'ZONE_UPDATE', null, null, null, "Upserted shipping zone: {$zoneName} ({$zoneCode})")) {
                    throw new \RuntimeException('Shipping zone audit could not be recorded.');
                }
                $pdo->commit();

                echo json_encode(['success' => true, 'message' => "Zone {$zoneName} saved successfully."]);
                exit;
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Shipping zone update failed: ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Shipping zone changes and their audit record could not be saved. No zone changes were kept.']);
                exit;
            }
        }

        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Shipping zone storage is unavailable; no zone was saved.']);
        exit;
    }

    // ── 8. GET CARRIER INTEGRATIONS (WITH STRICT SECRET MASKING, ADMIN ONLY) ──
    if ($action === 'get_carriers') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('view shipping carriers');
        $carriers = [
            ['carrier_code' => 'delhivery', 'carrier_name' => 'Delhivery', 'carrier_type' => 'express'],
            ['carrier_code' => 'bluedart', 'carrier_name' => 'Blue Dart', 'carrier_type' => 'air'],
            ['carrier_code' => 'tci', 'carrier_name' => 'TCI Freight', 'carrier_type' => 'b2b_cargo'],
            ['carrier_code' => 'dtdc', 'carrier_name' => 'DTDC', 'carrier_type' => 'surface']
        ];
        foreach ($carriers as &$carrierEntry) {
            $carrierEntry += [
                'api_endpoint' => null,
                'sla_description' => 'Carrier API integration is not implemented.',
                'is_active' => 0,
                'is_configured' => 0,
                'last_successful_call' => null,
                'last_error' => 'No live connector is implemented.',
                'credential_mask' => 'Not configured',
                'connection_status' => 'Not connected'
            ];
        }
        unset($carrierEntry);

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $hasTable = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_carriers'")->fetchColumn();
                if ($hasTable > 0) {
                    $dbRows = $pdo->query("SELECT * FROM `shipping_carriers` ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
                    if (!empty($dbRows)) {
                        $carrierMap = [];
                        foreach ($dbRows as $row) {
                            $carrierMap[$row['carrier_code']] = $row;
                        }
                        foreach ($carriers as &$c) {
                            $code = $c['carrier_code'];
                            if (isset($carrierMap[$code])) {
                                $c['is_active'] = (int)$carrierMap[$code]['is_active'];
                                $c['is_configured'] = (int)$carrierMap[$code]['is_configured'];
                                if (!empty($carrierMap[$code]['last_successful_call'])) {
                                    $c['last_successful_call'] = $carrierMap[$code]['last_successful_call'];
                                }
                                if (!empty($carrierMap[$code]['last_error'])) {
                                    $c['last_error'] = $carrierMap[$code]['last_error'];
                                    $c['connection_status'] = 'Degraded';
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {}
        }

        // Stored credentials alone do not prove a carrier API connection.
        // This project has no live carrier client, so never surface old timestamps
        // or configuration flags as an operational connection.
        foreach ($carriers as &$carrierEntry) {
            $carrierEntry['is_active'] = 0;
            $carrierEntry['is_configured'] = 0;
            $carrierEntry['last_successful_call'] = null;
            $carrierEntry['last_error'] = 'No live connector is implemented.';
            $carrierEntry['connection_status'] = 'Not connected';
        }
        unset($carrierEntry);

        echo json_encode([
            'success' => true,
            'carriers' => $carriers
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 9. SAFE TEST CARRIER INTEGRATION (NON-DESTRUCTIVE DIAGNOSTIC PING) ──
    if ($action === 'test_carrier') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('test logistics carrier');
        dt_api_require_csrf();
        http_response_code(501);
        echo json_encode([
            'success' => false,
            'status' => 'not_configured',
            'message' => 'A live carrier API connector is not implemented for this project. No connection test was performed.'
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 10. GET SHIPMENTS WITH PAGINATION & FILTER (ADMIN ONLY) ──
    if ($action === 'get_shipments') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('view shipment manifests');
        $filterStatus = strtolower(trim((string)($data['status'] ?? ($_GET['status'] ?? 'all'))));
        $search = trim((string)($data['search'] ?? ($_GET['search'] ?? '')));
        $limit = max(1, min(100, (int)($data['limit'] ?? ($_GET['limit'] ?? 50))));
        $page = max(1, (int)($data['page'] ?? ($_GET['page'] ?? 1)));
        $offset = ($page - 1) * $limit;

        $pdo = Database::getConnection();
        $shipments = [];
        $total = 0;

        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'Shipment storage is unavailable. No shipment data was loaded.',
                'page' => $page,
                'limit' => $limit,
                'total' => 0,
                'shipments' => []
            ], JSON_PRETTY_PRINT);
            exit;
        }

        try {
            $where = ["1=1"];
            $params = [];

            if ($filterStatus === 'in_transit') {
                $where[] = "(fulfillment_status IN ('shipped', 'in_transit', 'dispatched') OR order_status IN ('shipped', 'in_transit', 'dispatched'))";
            } elseif ($filterStatus === 'out_for_delivery') {
                $where[] = "(fulfillment_status = 'out_for_delivery' OR order_status = 'out_for_delivery')";
            } elseif ($filterStatus === 'delivered') {
                $where[] = "(fulfillment_status = 'delivered' OR order_status = 'delivered')";
            } elseif ($filterStatus === 'exceptions' || $filterStatus === 'rto') {
                $where[] = "(fulfillment_status IN ('returned', 'cancelled', 'failed') OR order_status IN ('returned', 'cancelled', 'failed'))";
            }

            if ($search !== '') {
                $where[] = "(order_number LIKE ? OR tracking_number LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?)";
                $term = '%' . $search . '%';
                array_push($params, $term, $term, $term, $term);
            }

            $whereSql = implode(' AND ', $where);
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM `orders` WHERE {$whereSql}");
            $cntStmt->execute($params);
            $total = (int)$cntStmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT id, order_number, customer_name, customer_phone, total_amount, shipping_address, order_status, fulfillment_status, payment_status, courier_name, tracking_number, created_at FROM `orders` WHERE {$whereSql} ORDER BY id DESC LIMIT ? OFFSET ?");
            $allParams = array_merge($params, [$limit, $offset]);
            $stmt->execute($allParams);
            $shipments = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('Shipping manifest query failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'Shipment data could not be loaded. Verify the shipping database schema and try again.',
                'page' => $page,
                'limit' => $limit,
                'total' => 0,
                'shipments' => []
            ], JSON_PRETTY_PRINT);
            exit;
        }

        echo json_encode([
            'success' => true,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'shipments' => $shipments
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 11. GET DELIVERY EXCEPTIONS & NDR (ADMIN ONLY) ──
    if ($action === 'get_exceptions') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('view delivery exceptions');
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Shipping exception storage is unavailable.']);
            exit;
        }
        try {
            $hasTable = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_exceptions'")->fetchColumn();
            if ($hasTable < 1) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Shipping exception table is unavailable; apply the shipping admin migration.']);
                exit;
            }
            $exceptions = $pdo->query("SELECT * FROM `shipping_exceptions` ORDER BY id DESC LIMIT 50")->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('Shipping exception API list failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Shipping exception records could not be loaded.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'exceptions' => $exceptions
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 12. RESOLVE DELIVERY EXCEPTION (ADMIN ONLY) ──
    if ($action === 'resolve_exception') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('update delivery exception');
        dt_api_require_csrf();

        $exceptionId = (int)($data['exception_id'] ?? 0);
        $newStatus = trim((string)($data['status'] ?? 'RE_ATTEMPT_SCHEDULED'));
        $notes = trim((string)($data['notes'] ?? ''));
        $allowedStatuses = ['RE_ATTEMPT_SCHEDULED', 'RTO_IN_TRANSIT', 'RESOLVED'];

        if ($exceptionId <= 0 || !in_array($newStatus, $allowedStatuses, true) || strlen($notes) > 2000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'A valid exception ID, status, and notes (maximum 2000 characters) are required.']);
            exit;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Shipping exception storage is unavailable; no update was saved.']);
            exit;
        }
        try {
            if (!shippingTableExists($pdo, 'shipping_exceptions') || !shippingTableExists($pdo, 'shipping_audit_logs')) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Shipping exception table is unavailable; no update was saved.']);
                exit;
            }
            $exists = $pdo->prepare('SELECT id FROM `shipping_exceptions` WHERE id = ? LIMIT 1');
            $exists->execute([$exceptionId]);
            if (!$exists->fetchColumn()) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Delivery exception was not found.']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE `shipping_exceptions` SET status = ?, resolution_notes = ?, resolved_at = CASE WHEN ?='RESOLVED' THEN CURRENT_TIMESTAMP WHEN ? IN ('RE_ATTEMPT_SCHEDULED', 'RTO_IN_TRANSIT') THEN NULL ELSE resolved_at END, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $pdo->beginTransaction();
            $stmt->execute([$newStatus, $notes, $newStatus, $newStatus, $exceptionId]);
            if (!logShippingAudit($pdo, 'EXCEPTION_RESOLVE', null, null, null, "Updated Exception #{$exceptionId} status to {$newStatus}.")) {
                throw new \RuntimeException('Shipping exception audit could not be recorded.');
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Shipping exception update failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Delivery exception could not be saved.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'message' => "Delivery exception #{$exceptionId} updated to {$newStatus}."
        ]);
        exit;
    }

    // ── 13. PREPARE INTERNAL ADDRESS SHEET DATA (ADMIN ONLY) ──
    if ($action === 'generate_label') {
        require_once __DIR__ . '/_guard.php';
        $rawOrderId = $data['order_id'] ?? ($_GET['order_id'] ?? '');
        if (!is_string($rawOrderId) && !is_int($rawOrderId)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_order_id', 'message' => 'Order selector must be a bounded identifier.']);
            exit;
        }
        $rawOrderId = trim((string)$rawOrderId);
        if ($rawOrderId !== '' && (strlen($rawOrderId) > 128 || !preg_match('/^[A-Za-z0-9_-]+$/D', $rawOrderId))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_order_id', 'message' => 'Order selector must be a bounded identifier.']);
            exit;
        }
        dt_api_require_admin('generate shipping labels');
        $orderId = $rawOrderId;
        if (empty($orderId)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Order ID or Order Number is required.']);
            exit;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Saved order records are unavailable.']);
            exit;
        }
        try {
            $stmt = $pdo->prepare('SELECT * FROM `orders` WHERE order_number = ? LIMIT 1');
            $stmt->execute([$orderId]);
            $orderData = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$orderData && ctype_digit($orderId)) {
                $numericId = ltrim($orderId, '0');
                $numericId = $numericId === '' ? '0' : $numericId;
                if (strlen($numericId) <= 18) {
                    $stmt = $pdo->prepare('SELECT * FROM `orders` WHERE id = ? LIMIT 1');
                    $stmt->execute([(int)$numericId]);
                    $orderData = $stmt->fetch(\PDO::FETCH_ASSOC);
                }
            }
        } catch (\Throwable $e) {
            error_log('Shipping address sheet order lookup failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Saved order could not be read.']);
            exit;
        }
        if (!$orderData) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Saved order not found.']);
            exit;
        }

        $tracking = trim((string)($orderData['tracking_number'] ?? ''));
        if ($tracking === '') $tracking = trim((string)($orderData['awb_number'] ?? ''));
        $carrier = trim((string)($orderData['courier_name'] ?? $orderData['courier_partner'] ?? ''));
        $shippingAddress = trim((string)($orderData['shipping_address'] ?? ''));
        $pincode = preg_match('/\b\d{6}\b/', $shippingAddress, $pinMatch) ? $pinMatch[0] : null;
        $paymentMethod = trim((string)($orderData['payment_method'] ?? ''));
        $isCod = $paymentMethod !== '' && stripos($paymentMethod, 'cod') !== false;
        $totalAmount = isset($orderData['total_amount']) && is_numeric($orderData['total_amount']) ? (float)$orderData['total_amount'] : null;
        $dispatchOrigin = DispatchOriginSettings::load($pdo, [
            'name' => getenv('BUSINESS_NAME') ?: '',
            'address' => getenv('BUSINESS_ADDRESS') ?: '',
            'gstin' => getenv('BUSINESS_GSTIN') ?: '',
            'phone' => getenv('BUSINESS_PHONE') ?: ''
        ]);

        if (!logShippingAudit($pdo, 'ADDRESS_SHEET_VIEW', $carrier !== '' ? $carrier : null, $tracking !== '' ? $tracking : null, $orderData['order_number'] ?? '', 'Prepared internal address sheet from saved order data. No carrier label or barcode was generated.')) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Access could not be recorded in the shipping audit ledger; the internal address sheet was not returned.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'label' => [
                'document_type' => 'internal_address_sheet',
                'carrier_label_generated' => false,
                'order_id' => $orderData['id'],
                'order_number' => $orderData['order_number'] ?? 'Not recorded',
                'tracking_reference' => $tracking !== '' ? $tracking : 'Not recorded',
                'carrier' => $carrier !== '' ? $carrier : 'Not assigned',
                'barcode_svg_text' => null,
                'origin' => [
                    'company' => $dispatchOrigin['name'],
                    'address' => $dispatchOrigin['address'],
                    'gstin' => $dispatchOrigin['gstin'],
                    'phone' => $dispatchOrigin['phone']
                ],
                'destination' => [
                    'consignee' => trim((string)($orderData['customer_name'] ?? '')) ?: 'Not recorded',
                    'phone' => trim((string)($orderData['customer_phone'] ?? '')) ?: 'Not recorded',
                    'shipping_address' => $shippingAddress !== '' ? $shippingAddress : 'Not recorded',
                    'pincode' => $pincode
                ],
                'consignment' => [
                    'package_type' => 'Not recorded',
                    'declared_value' => $totalAmount,
                    'payment_mode' => $paymentMethod !== '' ? $paymentMethod : 'Not recorded',
                    'cod_amount' => $isCod ? $totalAmount : null,
                    'dimensions' => null,
                    'dead_weight' => null,
                    'saved_order_date' => !empty($orderData['created_at']) ? (string)$orderData['created_at'] : null
                ]
            ]
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 14. GET SHIPPING AUDIT LOGS (ADMIN ONLY) ──
    if ($action === 'get_audit') {
        require_once __DIR__ . '/_guard.php';
        dt_api_require_admin('view shipping audit logs');

        $pdo = Database::getConnection();
        $auditLogs = [];
        $auditReadAvailable = false;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $hasTable = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_audit_logs'")->fetchColumn();
                if ($hasTable > 0) {
                    $auditLogs = $pdo->query("SELECT * FROM `shipping_audit_logs` ORDER BY id DESC LIMIT 50")->fetchAll(\PDO::FETCH_ASSOC);
                    $auditReadAvailable = true;
                }
            } catch (\Throwable $e) {
                error_log('Shipping audit log read failed: ' . $e->getMessage());
            }
        }
        if (!$auditReadAvailable) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Shipping audit log storage is unavailable.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'logs' => $auditLogs
        ], JSON_PRETTY_PRINT);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid shipping action']);
    exit;

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Logistics request could not be completed. Please try again shortly.']);
    exit;
}
