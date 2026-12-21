<?php
/**
 * api/payments.php — Unified Payment Gateway REST API (Razorpay, COD, Bank Transfer, Wallet)
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';

require_once __DIR__ . '/../src/PaymentManager.php';

use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\PaymentManager;

try {
    $rawInput = file_get_contents('php://input');
    $decodedInput = json_decode($rawInput, true);
    $jsonData = is_array($decodedInput) ? $decodedInput : [];
    $data = !empty($jsonData) ? $jsonData : $_POST;
    $rawAction = $data['action'] ?? ($_GET['action'] ?? 'get_methods');
    if (!is_string($rawAction)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
        exit;
    }
    $action = trim($rawAction);

    $pdo = Database::getConnection();

    // ── 1. GET PAYMENT METHODS ──
    if ($action === 'get_methods' || ($method === 'GET' && empty($_GET['action']))) {
        $allowedChannels = ['retail', 'wholesale', 'reseller', 'retailer'];
        $rawChannel = $_GET['channel'] ?? 'retail';
        if (!is_string($rawChannel) || strlen($rawChannel) > 20) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_channel', 'message' => 'Payment channel must be bounded plain text.']);
            exit;
        }
        $channel = strtolower(trim($rawChannel));
        if (!in_array($channel, $allowedChannels, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_channel', 'message' => 'Choose a supported payment channel.']);
            exit;
        }

        // Keep the legacy list endpoint aligned with the active, safe checkout
        // configuration. Hardcoded bank credentials and unsupported wallet
        // entries previously advertised payment routes checkout cannot fulfill.
        $gatewayLabels = [
            'direct_upi' => ['name' => 'Direct UPI', 'type' => 'online', 'channels' => $allowedChannels],
            'razorpay' => ['name' => 'Razorpay Secure Payments', 'type' => 'online', 'channels' => $allowedChannels],
            'cashfree' => ['name' => 'Cashfree Payments', 'type' => 'online', 'channels' => $allowedChannels],
            'cod' => ['name' => 'Cash on Delivery', 'type' => 'offline', 'channels' => ['retail']],
            'whatsapp_pay' => ['name' => 'WhatsApp Order Enquiry', 'type' => 'manual', 'channels' => $allowedChannels],
        ];
        $methods = [];
        foreach (PaymentManager::getPublicConfig() as $key => $gateway) {
            if (!isset($gatewayLabels[$key]) || !in_array($channel, $gatewayLabels[$key]['channels'], true)) {
                continue;
            }
            $config = is_array($gateway['config'] ?? null) ? $gateway['config'] : [];
            $enabled = match ($key) {
                'razorpay' => trim((string)($config['key_id'] ?? '')) !== '',
                'cashfree' => trim((string)($config['app_id'] ?? '')) !== '',
                'direct_upi' => trim((string)($config['upi_vpa'] ?? '')) !== '',
                default => true,
            };
            $methods[] = [
                'id' => $key,
                'name' => (string)($gateway['name'] ?? $gatewayLabels[$key]['name']),
                'enabled' => $enabled,
                'type' => $gatewayLabels[$key]['type'],
                'channels' => $gatewayLabels[$key]['channels'],
                'config' => $config,
            ];
        }

        echo json_encode([
            'success' => true,
            'channel' => $channel,
            'methods' => $methods
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // Legacy write actions used caller-supplied amounts and could mark an
    // arbitrary order paid after signature-only validation. All checkout
    // writes now go through the owner-checked, server-priced endpoints.
    if (in_array($action, ['create_order', 'verify_signature', 'cod_init'], true)) {
        http_response_code(410);
        echo json_encode([
            'success' => false,
            'error' => 'This legacy payment action has been retired.',
            'create_order_endpoint' => '/api/payment/create_order.php',
            'verify_endpoint' => '/api/payment/verify.php',
            'message' => 'Use the current payment endpoints; they verify order ownership, saved amount, gateway capture, and stock updates.'
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid payment action']);
    exit;

} catch (\Throwable $e) {
    error_log('Legacy payments API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'The payment service could not complete this request. Please try again shortly.']);
    exit;
}
