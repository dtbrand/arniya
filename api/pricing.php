<?php
declare(strict_types=1);

/**
 * api/pricing.php — Pricing & Price History Audit REST API
 * Master Specification V2 — Section 40, 41, 42, 43
 * 
 * DT Brand's & Jai Hanuman Tex
 * 
 * STRICT SECURITY: Price History and internal cost data are strictly restricted
 * to authenticated administrators. Non-admin calls are immediately rejected (HTTP 401/403).
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/PriceHistoryManager.php';
require_once __DIR__ . '/../src/Money.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\PriceHistoryManager;
use DTBrand\Money;

header('Content-Type: application/json; charset=utf-8');

try {
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = $_POST;
    $contentType = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($method === 'POST' && $contentType === 'application/json') {
        $decodedBody = json_decode((string)file_get_contents('php://input'));
        if (!is_object($decodedBody)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_json', 'message' => 'Request body must be a JSON object.']);
            exit;
        }
        $input = array_merge($input, (array)$decodedBody);
    }

    $rawAction = $_GET['action'] ?? $input['action'] ?? 'history';
    if (!is_string($rawAction)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
        exit;
    }
    $action = trim($rawAction);

    if ($method === 'GET') {
        $invalidField = null;
        $numericFields = ['page' => 10, 'limit' => 10, 'product_id' => 10];
        foreach ($numericFields as $field => $maxDigits) {
            if (!array_key_exists($field, $_GET)) continue;
            $value = $_GET[$field];
            if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,' . $maxDigits . '}$/D', $value))) {
                $invalidField = $field;
                break;
            }
        }
        foreach (['role_tier' => 40, 'product_type' => 40, 'search' => 200] as $field => $maxLength) {
            if ($invalidField !== null || !array_key_exists($field, $_GET)) continue;
            if (!is_string($_GET[$field]) || strlen($_GET[$field]) > $maxLength) $invalidField = $field;
        }
        if ($invalidField === null) {
            $numericRanges = [
                'page' => [1, 1000000],
                'limit' => [1, 100],
                'product_id' => [0, 4294967295],
            ];
            foreach ($numericRanges as $field => [$minimum, $maximum]) {
                if (!array_key_exists($field, $_GET)) continue;
                $numericValue = (int)$_GET[$field];
                if ($numericValue < $minimum || $numericValue > $maximum) {
                    $invalidField = $field;
                    break;
                }
                $_GET[$field] = $numericValue;
            }
        }
        if ($invalidField === null) {
            $enumFilters = [
                'role_tier' => ['', 'all', 'wholesale', 'reseller', 'retailer', 'customer'],
                'product_type' => ['', 'all', 'single_piece', 'full_set'],
            ];
            foreach ($enumFilters as $field => $allowedValues) {
                if (!array_key_exists($field, $_GET)) continue;
                $normalizedValue = strtolower(trim($_GET[$field]));
                if (!in_array($normalizedValue, $allowedValues, true)) {
                    $invalidField = $field;
                    break;
                }
                $_GET[$field] = $normalizedValue;
            }
        }
        if ($invalidField !== null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $invalidField, 'message' => 'Pricing history filter is malformed or outside its supported values.']);
            exit;
        }
    }

    if (!in_array($method, ['GET', 'POST'], true) || ($method === 'GET' && $action === 'record') || ($method === 'POST' && $action !== 'record')) {
        http_response_code(405);
        header('Allow: GET, POST, OPTIONS');
        echo json_encode(['success' => false, 'error' => 'Method not allowed for this pricing action.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    dt_api_require_admin($method === 'POST' ? 'edit product price history' : 'view product price history');
    if ($method === 'POST') {
        $csrfToken = '';
        foreach ([
            $input['csrf_token'] ?? null,
            $input['_csrf'] ?? null,
            $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null,
            $_SERVER['HTTP_X_XSRF_TOKEN'] ?? null
        ] as $csrfCandidate) {
            if (is_string($csrfCandidate) && $csrfCandidate !== '') {
                $csrfToken = $csrfCandidate;
                break;
            }
        }
        dt_api_require_csrf($csrfToken, []);
    }

    $manager = PriceHistoryManager::getInstance();

    if ($action === 'history') {
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 25);
        $filters = [
            'product_id' => !empty($_GET['product_id']) ? (int)$_GET['product_id'] : null,
            'role_tier' => !empty($_GET['role_tier']) ? trim((string)$_GET['role_tier']) : null,
            'product_type' => !empty($_GET['product_type']) ? trim((string)$_GET['product_type']) : null,
            'search' => !empty($_GET['search']) ? trim((string)$_GET['search']) : null
        ];

        $data = $manager->getAllHistory($filters, $page, $limit);
        echo json_encode([
            'success' => true,
            'data' => $data
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'summary') {
        $stats = $manager->getSummaryStats();
        echo json_encode([
            'success' => true,
            'stats' => $stats
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'product_history') {
        $productId = (int)($_GET['product_id'] ?? 0);
        if ($productId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing or invalid product_id'], JSON_PRETTY_PRINT);
            exit;
        }

        $limit = (int)($_GET['limit'] ?? 50);
        $history = $manager->getHistoryForProduct($productId, $limit);
        echo json_encode([
            'success' => true,
            'product_id' => $productId,
            'history' => $history
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'record' && $method === 'POST') {
        $trackedFields = [
            'mrp' => 'all',
            'price' => 'customer',
            'sale_price' => 'customer',
            'customer_price' => 'customer',
            'customer_sale_price' => 'customer',
            'retail_price' => 'retailer',
            'retailer_price' => 'retailer',
            'retailer_sale_price' => 'retailer',
            'reseller_price' => 'reseller',
            'reseller_sale_price' => 'reseller',
            'wholesale_price' => 'wholesale',
            'wholesale_sale_price' => 'wholesale',
            'wholesale_moq4_price' => 'wholesale',
            'wholesale_moq8_price' => 'wholesale',
            'full_set_retailer_price' => 'retailer',
            'full_set_retailer_sale_price' => 'retailer',
            'full_set_wholesale_price' => 'wholesale',
            'full_set_wholesale_sale_price' => 'wholesale'
        ];

        $productIdRaw = $input['product_id'] ?? null;
        $productId = null;
        if (is_int($productIdRaw) && $productIdRaw > 0 && $productIdRaw <= 4294967295) {
            $productId = $productIdRaw;
        } elseif (is_string($productIdRaw) && preg_match('/^[1-9][0-9]{0,9}$/D', $productIdRaw)) {
            $candidateId = (int)$productIdRaw;
            if ($candidateId <= 4294967295) $productId = $candidateId;
        }

        $fieldName = $input['field_name'] ?? null;
        $fieldRole = is_string($fieldName) ? ($trackedFields[$fieldName] ?? null) : null;
        $productType = $input['product_type'] ?? 'single_piece';
        $roleTier = $input['role_tier'] ?? $fieldRole;
        $validPayload = $productId !== null
            && $fieldRole !== null
            && is_string($productType)
            && in_array($productType, ['single_piece', 'full_set'], true)
            && (!str_starts_with((string)$fieldName, 'full_set_') || $productType === 'full_set')
            && is_string($roleTier)
            && $roleTier === $fieldRole;

        $parsePrice = static function ($value, bool &$valid): ?float {
            if (is_int($value) || is_float($value)) {
                $number = (float)$value;
                if (is_finite($number) && $number >= 0 && $number <= 9999999999.99 && round($number, 2) === $number) {
                    return $number;
                }
                $valid = false;
                return null;
            }
            if (is_string($value) && preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $value)) {
                $number = (float)$value;
                if ($number <= 9999999999.99) return $number;
            }
            $valid = false;
            return null;
        };

        $validPrices = array_key_exists('new_price', $input);
        $newPrice = $validPrices ? $parsePrice($input['new_price'], $validPrices) : null;
        $oldPrice = null;
        if (array_key_exists('old_price', $input) && $input['old_price'] !== null && $input['old_price'] !== '') {
            $oldPrice = $parsePrice($input['old_price'], $validPrices);
        }

        $reasonRaw = $input['change_reason'] ?? $input['reason'] ?? '';
        $validReason = is_string($reasonRaw) && strlen($reasonRaw) <= 255;
        if (!$validPayload || !$validPrices || !$validReason) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_payload', 'message' => 'Price history fields must match the supported product, tier, and price formats.'], JSON_PRETTY_PRINT);
            exit;
        }
        $reason = trim($reasonRaw);

        $adminData = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
        $adminName = $adminData['name'] ?? $adminData['username'] ?? 'admin';
        $adminUser = is_string($adminName) && trim($adminName) !== '' ? substr(trim($adminName), 0, 100) : 'admin';
        $adminIdRaw = $adminData['id'] ?? null;
        $adminId = null;
        if (is_int($adminIdRaw) && $adminIdRaw > 0 && $adminIdRaw <= 4294967295) {
            $adminId = $adminIdRaw;
        } elseif (is_string($adminIdRaw) && preg_match('/^[1-9][0-9]{0,9}$/D', $adminIdRaw) && (int)$adminIdRaw <= 4294967295) {
            $adminId = (int)$adminIdRaw;
        }

        $ok = $manager->recordChange(
            $productId,
            $productType,
            $roleTier,
            $fieldName,
            $oldPrice,
            $newPrice,
            $adminUser,
            $adminId,
            $reason
        );

        echo json_encode([
            'success' => $ok,
            'message' => $ok ? 'Price change successfully logged in audit ledger.' : 'No price change detected.'
        ], JSON_PRETTY_PRINT);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => "Unknown action '{$action}'"], JSON_PRETTY_PRINT);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error processing pricing API request.'
    ], JSON_PRETTY_PRINT);
}
