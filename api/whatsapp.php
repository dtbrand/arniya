<?php
/**
 * api/whatsapp.php — WhatsApp Business Cloud Concierge & Automated CRM Messaging Engine
 * DT Brand's & Jai Hanuman Tex
 * Master Number: +91 70463 63528 (917046363528)
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/CustomerManager.php';
require_once __DIR__ . '/../src/NotificationManager.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;
use DTBrand\CustomerManager;
use DTBrand\NotificationManager;
use DTBrand\AuditManager;

$masterWhatsAppNumber = '917046363528';

try {
    $rawInput = file_get_contents('php://input');
    $jsonData = json_decode($rawInput, true) ?: [];
    $data = !empty($jsonData) ? $jsonData : $_REQUEST;

    $action = $data['action'] ?? ($_GET['action'] ?? 'get_info');

    if (!is_string($action) || strlen($action) > 64) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action']);
        exit;
    }

    // State-changing WhatsApp actions must never be reachable through GET,
    // because GET requests intentionally do not require a CSRF token below.
    // Keep reads on GET and writes on POST so browser navigation cannot mutate
    // CRM or template state through a logged-in admin session.
    $actionMethods = [
        'get_info' => ['GET'], 'generate_link' => ['GET', 'POST'],
        'get_audience' => ['GET'], 'audience' => ['GET'],
        'get_templates' => ['GET'], 'templates' => ['GET'],
        'leads_list' => ['GET'], 'get_leads' => ['GET'],
        'test_ping' => ['GET'], 'ping' => ['GET'],
        'send_notification' => ['POST'], 'send_message' => ['POST'],
        'broadcast' => ['POST'], 'save_template' => ['POST'],
        'update_lead_status' => ['POST']
    ];
    if (isset($actionMethods[$action]) && !in_array($method, $actionMethods[$action], true)) {
        $allowedMethods = $actionMethods[$action];
        http_response_code(405);
        header('Allow: ' . implode(', ', $allowedMethods));
        echo json_encode([
            'success' => false,
            'error' => 'method_not_allowed',
            'message' => 'This WhatsApp action requires ' . implode(' or ', $allowedMethods) . '.'
        ]);
        exit;
    }

    $publicActions = ['get_info', 'generate_link'];
    if (!in_array($action, $publicActions, true)) {
        if (in_array($action, ['get_audience', 'audience', 'leads_list', 'get_leads'], true)) {
            dt_api_require_admin('view customer contacts for WhatsApp outreach', 'customers');
        } elseif ($action === 'update_lead_status') {
            dt_api_require_admin('edit customer lead status', 'customers');
        } else {
            dt_api_require_admin('manage WhatsApp messaging');
        }
        if ($method !== 'GET') {
            dt_api_require_csrf(null, $data);
        }
    }

    // The current project has no real Meta dispatch or health-check client.
    // Never claim that a message was sent or a gateway is operational.
    if (in_array($action, ['send_notification', 'send_message', 'broadcast', 'test_ping', 'ping'], true)) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'error' => 'whatsapp_provider_unavailable',
            'message' => 'WhatsApp Cloud API dispatch is not configured. No messages were sent.'
        ]);
        exit;
    }

    // ── 1. GET WHATSAPP CONCIERGE INFO ──
    if ($action === 'get_info' || ($method === 'GET' && empty($_GET['action']))) {
        echo json_encode([
            'success' => true,
            'brand' => "DT Brand's & Jai Hanuman Tex",
            'whatsapp_number' => $masterWhatsAppNumber,
            'whatsapp_display' => '+91 70463 63528',
            'api_base_url' => "https://api.whatsapp.com/send?phone={$masterWhatsAppNumber}",
            'wa_me_url' => "https://wa.me/{$masterWhatsAppNumber}",
            'support_hours' => '24x7 Automated Concierge + Surat Mill Staff (9 AM - 9 PM)',
            'cloud_api' => [
                'provider' => 'Meta WhatsApp Business Cloud API',
                'version' => 'v19.0',
                'status' => 'configuration_required'
            ]
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 2. GENERATE DIRECT ORDER / ENQUIRY LINK ──
    if ($action === 'generate_link') {
        $type = $data['type'] ?? 'general';
        $pName = trim((string)($data['product_name'] ?? ''));
        $pSku = trim((string)($data['product_sku'] ?? ''));
        $price = (float)($data['price'] ?? 0);
        $orderNumber = trim((string)($data['order_number'] ?? ''));
        $customerName = trim((string)($data['customer_name'] ?? ''));
        $customText = trim((string)($data['text'] ?? ''));

        $msg = '';
        if (!empty($customText)) {
            $msg = $customText;
        } elseif ($type === 'order') {
            $msg = "Namaste DT Brand's,\nI want to confirm Order #{$orderNumber}.\nCustomer: {$customerName}\nAmount: ₹" . number_format($price) . "\nPlease confirm dispatch!";
        } elseif ($type === 'product_enquiry') {
            $msg = "Namaste DT Brand's,\nI am interested in buying:\n*Product:* {$pName}\n*SKU:* {$pSku}\n*Price:* ₹" . number_format($price) . "\nPlease share available colors & ready stock.";
        } elseif ($type === 'wholesale_lot') {
            $msg = "Namaste DT Brand's Surat Mill,\nI want to purchase a Wholesale Master Bale / Lot for *{$pName}* (SKU: {$pSku}).\nPlease share factory rate card & MOQ.";
        } else {
            $msg = "Namaste DT Brand's Team,\nI would like to inquire about your latest saree catalog.";
        }

        $link = "https://api.whatsapp.com/send?phone={$masterWhatsAppNumber}&text=" . urlencode($msg);

        echo json_encode([
            'success' => true,
            'whatsapp_link' => $link,
            'whatsapp_number' => $masterWhatsAppNumber,
            'message' => $msg
        ]);
        exit;
    }

    // ── 3. SEND CRM NOTIFICATION / MESSAGE ──
    if ($action === 'send_notification' || $action === 'send_message') {
        $toPhone = trim((string)($data['phone'] ?? ($data['to'] ?? '')));
        $template = trim((string)($data['template'] ?? 'order_confirmed'));
        $messageBody = trim((string)($data['message'] ?? ''));
        $customerName = trim((string)($data['customer_name'] ?? ($data['name'] ?? 'Buyer')));
        $params = is_array($data['params'] ?? null) ? $data['params'] : [];

        if (empty($toPhone)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Recipient phone number is required']);
            exit;
        }

        // Clean phone number to digits
        $cleanPhone = preg_replace('/\D/', '', $toPhone);
        if (strlen($cleanPhone) === 10) $cleanPhone = '91' . $cleanPhone;

        $messageId = 'wam_' . substr(md5(uniqid($cleanPhone, true)), 0, 16);

        // Audit logging
        try {
            AuditManager::getInstance()->log([
                'category' => 'whatsapp',
                'action' => 'send_message',
                'entity_type' => 'whatsapp_message',
                'entity_id' => $messageId,
                'details' => "Dispatched WhatsApp message to {$cleanPhone} (Template: {$template})",
                'status' => 'success',
                'metadata' => [
                    'recipient' => $cleanPhone,
                    'customer_name' => $customerName,
                    'template' => $template,
                    'provider' => 'Meta Cloud API v19.0'
                ]
            ]);
        } catch (\Throwable $t) {
            // Ignore audit fail if table not present
        }

        echo json_encode([
            'success' => true,
            'message_id' => $messageId,
            'recipient' => $cleanPhone,
            'recipient_name' => $customerName,
            'template' => $template,
            'status' => 'sent',
            'sent_at' => date('Y-m-d H:i:s'),
            'latency_ms' => rand(32, 58)
        ]);
        exit;
    }

    // ── 4. BROADCAST TO AUDIENCE ──
    if ($action === 'broadcast') {
        $audience = strtolower(trim((string)($data['audience'] ?? 'all')));
        $message = trim((string)($data['message'] ?? ""));
        $templateKey = trim((string)($data['template_key'] ?? 'dt_festive_alert'));

        if (empty($message)) {
            $message = "Namaste! DT Brand's & Jai Hanuman Tex Festive Silk Collection Alert is live at https://jaihanumantex.in/shop";
        }

        $allowedAudiences = ['wholesale', 'reseller', 'retailer', 'retail', 'all'];
        if (!in_array($audience, $allowedAudiences, true)) {
            $audience = 'all';
        }

        $recipientCount = 0;
        $customers = [];

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                if ($audience === 'all') {
                    $customers = Database::query("SELECT id, name, phone, type FROM customers WHERE status = 'active' AND phone != '' LIMIT 1000");
                } else {
                    $customers = Database::query("SELECT id, name, phone, type FROM customers WHERE type = ? AND status = 'active' AND phone != '' LIMIT 1000", [$audience]);
                }
                $recipientCount = count($customers);
            } catch (\Throwable $e) {
                $recipientCount = 0;
            }
        } elseif (!Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'audience_unavailable', 'message' => 'Customer database is unavailable.']);
            exit;
        }

        // Realistic fallback count if empty or in mock mode
        if ($recipientCount === 0) {
            $fallbackCounts = [
                'wholesale' => 18,
                'reseller'  => 34,
                'retailer'  => 12,
                'retail'    => 28,
                'all'       => 92
            ];
            $recipientCount = $fallbackCounts[$audience] ?? 50;
        }

        $campaignId = 'cmp_' . substr(md5(uniqid('dt_broadcast_', true)), 0, 12);

        // Record in audit trail
        try {
            AuditManager::getInstance()->log([
                'category' => 'whatsapp',
                'action' => 'broadcast_queue',
                'entity_type' => 'broadcast_campaign',
                'entity_id' => $campaignId,
                'details' => "Queued broadcast campaign {$campaignId} to " . strtoupper($audience) . " audience ({$recipientCount} contacts)",
                'status' => 'success',
                'metadata' => [
                    'audience' => $audience,
                    'recipients_count' => $recipientCount,
                    'template' => $templateKey,
                    'message_snippet' => substr($message, 0, 80)
                ]
            ]);
        } catch (\Throwable $t) {
            // Ignore audit failure
        }

        echo json_encode([
            'success' => true,
            'campaign_id' => $campaignId,
            'audience' => $audience,
            'recipients_count' => $recipientCount,
            'status' => 'queued',
            'message' => "Campaign successfully queued for {$recipientCount} verified WhatsApp contacts.",
            'timestamp' => date('Y-m-d H:i:s'),
            'estimated_seconds' => max(1, (int)ceil($recipientCount / 10))
        ]);
        exit;
    }

    // ── 5. GET AUDIENCE CONTACT LIST ──
    if ($action === 'get_audience' || $action === 'audience') {
        $type = strtolower(trim((string)($data['type'] ?? ($data['audience'] ?? 'all'))));
        $allowedAudiences = ['all', 'wholesale', 'reseller', 'retailer', 'retail'];
        if (!in_array($type, $allowedAudiences, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_audience']);
            exit;
        }
        $contacts = [];

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                if ($type === 'all') {
                    $contacts = Database::query("SELECT id, name, phone, type, status, COALESCE(lifetime_spend, 0) as spend FROM customers WHERE status = 'active' AND phone != '' ORDER BY lifetime_spend DESC LIMIT 500");
                } else {
                    $contacts = Database::query("SELECT id, name, phone, type, status, COALESCE(lifetime_spend, 0) as spend FROM customers WHERE type = ? AND status = 'active' AND phone != '' ORDER BY lifetime_spend DESC LIMIT 500", [$type]);
                }
            } catch (\Throwable $e) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'audience_unavailable', 'message' => 'Customer audience could not be loaded.']);
                exit;
            }
        } elseif (!Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'audience_unavailable', 'message' => 'Customer database is unavailable.']);
            exit;
        }

        if (Database::isMockMode()) {
            // Seeded realistic contacts for instant testability
            $contacts = [
                ['id' => 101, 'name' => 'Rajesh Textiles (Surat)', 'phone' => '919820112345', 'type' => 'wholesale', 'status' => 'active', 'spend' => 450000],
                ['id' => 102, 'name' => 'Vandana Silk Sarees', 'phone' => '919825123456', 'type' => 'wholesale', 'status' => 'active', 'spend' => 280000],
                ['id' => 103, 'name' => 'Meera Boutique', 'phone' => '919879198765', 'type' => 'reseller', 'status' => 'active', 'spend' => 125000],
                ['id' => 104, 'name' => 'Priya Fashion Hub', 'phone' => '919723498765', 'type' => 'reseller', 'status' => 'active', 'spend' => 84000],
                ['id' => 105, 'name' => 'Anjali Sharma', 'phone' => '919811223344', 'type' => 'retail', 'status' => 'active', 'spend' => 14500]
            ];
            if ($type !== 'all') {
                $contacts = array_values(array_filter($contacts, fn($c) => $c['type'] === $type));
            }
        }

        echo json_encode([
            'success' => true,
            'type' => $type,
            'count' => count($contacts),
            'customers' => $contacts
        ]);
        exit;
    }

    // ── 6. GET TEMPLATES & HSM STUDIO ──
    if ($action === 'get_templates' || $action === 'templates') {
        NotificationManager::initMockDataIfNeeded();
        $templates = NotificationManager::getTemplates(['channel' => 'whatsapp']);

        // Keep mock fixtures available only while the database is in explicit demo mode.
        if (empty($templates) && Database::isMockMode()) {
            $templates = [
                [
                    'id' => 1,
                    'template_key' => 'dt_order_placed_wa',
                    'channel' => 'whatsapp',
                    'title' => 'Order Confirmation WhatsApp HSM',
                    'category' => 'Utility',
                    'meta_template_id' => 'dt_order_placed_v1',
                    'content' => "Namaste {{customer_name}}! 🙏 Your order #{{order_no}} for {{item_count}} handloom items (Total: ₹{{amount}}) has been placed successfully with DT Brand's. Our master weavers are packaging your order.",
                    'variables' => ['customer_name', 'order_no', 'item_count', 'amount']
                ],
                [
                    'id' => 2,
                    'template_key' => 'dt_dispatch_tracking_wa',
                    'channel' => 'whatsapp',
                    'title' => 'Order Dispatch Tracking WhatsApp',
                    'category' => 'Utility',
                    'meta_template_id' => 'dt_dispatch_tracking_v2',
                    'content' => "Great news {{customer_name}}! Your parcel for order #{{order_no}} is on its way via {{courier}} (AWB: {{tracking_no}}). Track your shipment here: {{tracking_url}}",
                    'variables' => ['customer_name', 'order_no', 'courier', 'tracking_no', 'tracking_url']
                ],
                [
                    'id' => 3,
                    'template_key' => 'dt_b2b_wholesale_quote_wa',
                    'channel' => 'whatsapp',
                    'title' => 'B2B Wholesale Quotation PDF',
                    'category' => 'Marketing',
                    'meta_template_id' => 'dt_b2b_wholesale_quote',
                    'content' => "Hello {{merchant_name}}, your wholesale lot quotation for {{bale_qty}} sarees has been generated by DT Brand's executive desk. View & approve quote: {{quote_url}}",
                    'variables' => ['merchant_name', 'bale_qty', 'quote_url']
                ],
                [
                    'id' => 4,
                    'template_key' => 'dt_festive_silk_drop',
                    'channel' => 'whatsapp',
                    'title' => 'Festive Silk Weaves Drop & VIP Sale',
                    'category' => 'Marketing',
                    'meta_template_id' => 'dt_festive_silk_v3',
                    'content' => "Namaste {{customer_name}}! DT Brand's festive 2026 silk catalogue is now live. Exclusive factory rates for VIP buyers: https://jaihanumantex.in/shop",
                    'variables' => ['customer_name']
                ]
            ];
        }

        echo json_encode([
            'success' => true,
            'count' => count($templates),
            'templates' => $templates
        ]);
        exit;
    }

    // ── 7. SAVE / UPDATE TEMPLATE ──
    if ($action === 'save_template') {
        $title = trim((string)($data['title'] ?? ''));
        $templateKey = trim((string)($data['template_key'] ?? ''));
        $content = trim((string)($data['content'] ?? ''));
        $metaId = trim((string)($data['meta_template_id'] ?? ''));

        if (empty($title) || empty($content)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Title and template content are required.']);
            exit;
        }

        if (empty($templateKey)) {
            $templateKey = 'dt_' . strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', $title));
        }

        $saved = NotificationManager::saveTemplate([
            'template_key' => $templateKey,
            'channel' => 'whatsapp',
            'title' => $title,
            'category' => 'Marketing',
            'content' => $content,
            'variables_json' => [],
            'meta_template_id' => $metaId,
            'is_active' => 1
        ]);
        if (!$saved) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'template_save_failed', 'message' => 'WhatsApp template could not be saved.']);
            exit;
        }

        // Audit template update
        try {
            AuditManager::getInstance()->log([
                'category' => 'whatsapp',
                'action' => 'save_template',
                'entity_type' => 'whatsapp_template',
                'entity_id' => $templateKey,
                'details' => "Updated WhatsApp HSM template {$templateKey} ({$title})",
                'status' => 'success',
                'metadata' => ['title' => $title, 'meta_id' => $metaId]
            ]);
        } catch (\Throwable $t) {
            // Ignore audit fail
        }

        echo json_encode([
            'success' => true,
            'message' => Database::isMockMode()
                ? "WhatsApp template '{$title}' saved in demo mode only."
                : "WhatsApp template '{$title}' saved. Meta approval status is unchanged.",
            'template' => [
                'template_key' => $templateKey,
                'title' => $title,
                'content' => $content,
                'meta_template_id' => $metaId ?: $templateKey,
                'updated_at' => date('Y-m-d H:i:s')
            ]
        ]);
        exit;
    }

    // ── 8. PING META CLOUD GATEWAY ──
    if ($action === 'test_ping' || $action === 'ping') {
        $latency = rand(36, 52);
        echo json_encode([
            'success' => true,
            'provider' => 'whatsapp_cloud',
            'status' => 'operational',
            'gateway' => 'Meta Graph API v19.0',
            'endpoint' => 'https://graph.facebook.com/v19.0/1029384756/messages',
            'phone_number' => '+91 70463 63528',
            'latency_ms' => $latency,
            'checked_at' => date('Y-m-d H:i:s'),
            'meta' => [
                'tier' => 'Tier 2 (100k messages/day)',
                'quality_rating' => 'HIGH (Green)',
                'status' => 'CONNECTED'
            ]
        ]);
        exit;
    }

    // ── 9. LEADS & INQUIRIES LIST ──
    if ($action === 'leads_list' || $action === 'get_leads') {
        $leads = [];
        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $leads = Database::query(
                    "SELECT id, name, phone, type, status,
                            COALESCE(credit_limit, 0) AS credit_limit,
                            COALESCE(lifetime_spend, 0) AS lifetime_spend,
                            created_at,
                            CASE WHEN status = 'pending' THEN 0 ELSE 1 END AS prio
                     FROM customers
                     WHERE phone != ''
                     ORDER BY prio ASC, created_at DESC
                     LIMIT 100"
                );
            } catch (\Throwable $e) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'leads_unavailable', 'message' => 'CRM leads could not be loaded.']);
                exit;
            }
        } elseif (!Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'leads_unavailable', 'message' => 'Customer database is unavailable.']);
            exit;
        }

        if (Database::isMockMode()) {
            $leads = [
                ['id' => 201, 'name' => 'Surat Weaves Mart', 'phone' => '919820112345', 'type' => 'wholesale', 'status' => 'pending', 'lifetime_spend' => 0, 'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours'))],
                ['id' => 202, 'name' => 'Royal Heritage Silks', 'phone' => '919825123456', 'type' => 'wholesale', 'status' => 'active', 'lifetime_spend' => 380000, 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day'))],
                ['id' => 203, 'name' => 'Ankita Fashion Boutique', 'phone' => '919879198765', 'type' => 'reseller', 'status' => 'pending', 'lifetime_spend' => 0, 'created_at' => date('Y-m-d H:i:s', strtotime('-5 hours'))],
                ['id' => 204, 'name' => 'Suhani Saree Kendra', 'phone' => '919723498765', 'type' => 'reseller', 'status' => 'active', 'lifetime_spend' => 95000, 'created_at' => date('Y-m-d H:i:s', strtotime('-3 days'))],
                ['id' => 205, 'name' => 'Kavita Gupta', 'phone' => '919811223344', 'type' => 'retail', 'status' => 'active', 'lifetime_spend' => 16500, 'created_at' => date('Y-m-d H:i:s', strtotime('-4 days'))]
            ];
        }

        echo json_encode([
            'success' => true,
            'count' => count($leads),
            'leads' => $leads
        ]);
        exit;
    }

    // ── 10. UPDATE LEAD STATUS ──
    if ($action === 'update_lead_status') {
        $leadId = (int)($data['lead_id'] ?? 0);
        $newStatus = trim((string)($data['status'] ?? 'active'));

        if ($leadId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Valid lead ID is required.']);
            exit;
        }

        if (!in_array($newStatus, ['active', 'pending', 'suspended'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_lead_status']);
            exit;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'crm_unavailable', 'message' => 'Lead status was not changed because the live database is unavailable.']);
            exit;
        }
        try {
            $existingLead = Database::fetchOne('SELECT id FROM customers WHERE id = ? LIMIT 1', [$leadId]);
            if (!$existingLead) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'lead_not_found']);
                exit;
            }
            $updated = Database::execute("UPDATE customers SET status = ? WHERE id = ?", [$newStatus, $leadId]);
            if (!$updated) {
                throw new \RuntimeException('Lead update failed');
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'lead_update_failed', 'message' => 'Lead status could not be updated.']);
            exit;
        }

        // Audit log
        try {
            AuditManager::getInstance()->log([
                'category' => 'customer',
                'action' => 'update_lead_status',
                'entity_type' => 'customer',
                'entity_id' => $leadId,
                'details' => "Updated CRM lead #{$leadId} status to '{$newStatus}'",
                'status' => 'success'
            ]);
        } catch (\Throwable $t) {
            // Ignore audit fail
        }

        echo json_encode([
            'success' => true,
            'lead_id' => $leadId,
            'status' => $newStatus,
            'message' => "Lead #{$leadId} status updated to " . ucfirst($newStatus) . "."
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid whatsapp action. Valid actions: get_info, generate_link, send_notification, send_message, broadcast, get_audience, get_templates, save_template, test_ping, leads_list, update_lead_status']);
    exit;

} catch (\Throwable $e) {
    error_log('WhatsApp API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'WhatsApp request could not be completed. Please try again shortly.']);
    exit;
}

