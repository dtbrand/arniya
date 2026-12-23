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
        'broadcast' => ['POST'], 'save_template' => ['POST'], 'delete_template' => ['POST'],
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
        } elseif ($action === 'delete_template') {
            dt_api_require_admin('delete WhatsApp template', 'notifications');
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
        $rawType = $data['type'] ?? 'general';
        $linkTextFields = [
            'product_name' => 200,
            'product_sku' => 100,
            'order_number' => 128,
            'customer_name' => 150,
            'text' => 2000,
        ];
        if (!is_string($rawType) || strlen($rawType) > 32) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_link_type', 'message' => 'WhatsApp link type must be bounded plain text.']);
            exit;
        }
        $type = strtolower(trim($rawType));
        if (!in_array($type, ['general', 'order', 'product_enquiry', 'wholesale_lot'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_link_type', 'message' => 'Choose a supported WhatsApp link type.']);
            exit;
        }

        $linkFields = [];
        foreach ($linkTextFields as $field => $maxLength) {
            $value = $data[$field] ?? '';
            if (!is_string($value) || strlen($value) > $maxLength || preg_match('//u', $value) !== 1) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_link_field', 'field' => $field, 'message' => 'WhatsApp link text must be valid UTF-8 within the supported length.']);
                exit;
            }
            $linkFields[$field] = trim($value);
        }

        $rawPrice = $data['price'] ?? 0;
        $priceIsValid = (is_int($rawPrice) || is_float($rawPrice) || is_string($rawPrice))
            && is_numeric($rawPrice) && is_finite((float)$rawPrice)
            && (float)$rawPrice >= 0 && (float)$rawPrice <= 9999999999.99;
        if (is_string($rawPrice)) {
            $priceIsValid = preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', trim($rawPrice)) === 1;
        } elseif (is_float($rawPrice) && $priceIsValid) {
            $priceIsValid = abs(($rawPrice * 100) - round($rawPrice * 100)) < 0.000001;
        }
        if (!$priceIsValid) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_link_price', 'field' => 'price', 'message' => 'WhatsApp link price must be a finite non-negative INR amount.']);
            exit;
        }

        $pName = $linkFields['product_name'];
        $pSku = $linkFields['product_sku'];
        $price = (float)$rawPrice;
        $orderNumber = $linkFields['order_number'];
        $customerName = $linkFields['customer_name'];
        $customText = $linkFields['text'];
        if ($type === 'order' && ($orderNumber === '' || preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $orderNumber) !== 1)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_order_number', 'field' => 'order_number', 'message' => 'Order links require a valid order number.']);
            exit;
        }

        $msg = '';
        if (!empty($customText)) {
            $msg = $customText;
        } elseif ($type === 'order') {
            $msg = "Namaste DT Brand's,\nI want to confirm Order #{$orderNumber}.\nCustomer: {$customerName}\nAmount: ₹" . number_format($price, 2, '.', ',') . "\nPlease confirm dispatch!";
        } elseif ($type === 'product_enquiry') {
            $msg = "Namaste DT Brand's,\nI am interested in buying:\n*Product:* {$pName}\n*SKU:* {$pSku}\n*Price:* ₹" . number_format($price, 2, '.', ',') . "\nPlease share available colors & ready stock.";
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

    // ── 3. GET AUDIENCE CONTACT LIST ──
    if ($action === 'get_audience' || $action === 'audience') {
        $rawType = $data['type'] ?? ($data['audience'] ?? 'all');
        if (!is_string($rawType) || strlen($rawType) > 20) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_audience']);
            exit;
        }
        $type = strtolower(trim($rawType));
        $allowedAudiences = ['all', 'wholesale', 'reseller', 'retailer', 'retail'];
        if (!in_array($type, $allowedAudiences, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_audience']);
            exit;
        }
        $rawPage = $data['page'] ?? '1';
        if ((!is_string($rawPage) && !is_int($rawPage))
            || preg_match('/^[1-9][0-9]{0,4}$/D', (string)$rawPage) !== 1
            || (int)$rawPage > 10000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_page', 'message' => 'Page must be a positive integer within the supported range.']);
            exit;
        }
        $page = (int)$rawPage;
        $pageSize = 500;
        $offset = ($page - 1) * $pageSize;
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'audience_unavailable',
                'message' => 'Customer audience is unavailable while the database is offline.'
            ]);
            exit;
        }

        try {
            $typeClause = $type === 'all' ? '' : ' AND type = :type';
            $consentClause = " AND (SELECT consent_state
                                 FROM customer_whatsapp_marketing_consent_events
                                 WHERE customer_id = customers.id
                                 ORDER BY id DESC LIMIT 1) = 'opted_in'";
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE status = 'active' AND phone != ''{$typeClause}{$consentClause}");
            if ($type !== 'all') $countStmt->bindValue(':type', $type, \PDO::PARAM_STR);
            $countStmt->execute();
            $totalCount = (int)$countStmt->fetchColumn();

            $sql = "SELECT id, name, phone, type, status, COALESCE(lifetime_spend, 0) AS spend
                    FROM customers
                    WHERE status = 'active' AND phone != ''{$typeClause}{$consentClause}
                    ORDER BY lifetime_spend DESC, id ASC LIMIT 500 OFFSET :offset";
            $stmt = $pdo->prepare($sql);
            if ($type !== 'all') $stmt->bindValue(':type', $type, \PDO::PARAM_STR);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $stmt->execute();
            $contacts = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            error_log('WhatsApp audience query failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'audience_unavailable', 'message' => 'Customer audience could not be loaded.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'type' => $type,
            'count' => count($contacts),
            'returned_count' => count($contacts),
            'total_count' => $totalCount,
            'page' => $page,
            'limit' => $pageSize,
            'has_more' => $offset + count($contacts) < $totalCount,
            'consent_scope' => 'whatsapp_marketing_opted_in',
            'customers' => $contacts
        ]);
        exit;
    }

    // ── 4. GET TEMPLATES & HSM STUDIO ──
    if ($action === 'get_templates' || $action === 'templates') {
        $templateDatabaseState = Database::getConnectionStatus();
        if ($templateDatabaseState !== 'connected') {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'whatsapp_templates_unavailable',
                'message' => 'WhatsApp templates are unavailable while the database is offline.'
            ]);
            exit;
        }

        $templates = NotificationManager::getTemplates(['channel' => 'whatsapp']);
        if (NotificationManager::getLastTemplatesDataStatus() !== 'database') {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'whatsapp_templates_unavailable',
                'message' => 'WhatsApp templates could not be loaded from storage.'
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'count' => count($templates),
            'demo' => false,
            'templates' => $templates
        ]);
        exit;
    }

    // ── 5. DELETE TEMPLATE ──
    if ($action === 'delete_template') {
        $rawTemplateId = $data['id'] ?? null;
        if ((!is_int($rawTemplateId) && !is_string($rawTemplateId))
            || (is_string($rawTemplateId) && (strlen($rawTemplateId) > 10 || preg_match('/^[0-9]+$/D', $rawTemplateId) !== 1))
            || (int)$rawTemplateId <= 0 || (int)$rawTemplateId > 2147483647) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_template_id', 'message' => 'A valid WhatsApp template ID is required.']);
            exit;
        }
        $templateId = (int)$rawTemplateId;
        $pdo = Database::getConnection();
        $templateDatabaseState = Database::getConnectionStatus();
        if ($pdo === null || $templateDatabaseState !== 'connected' || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'whatsapp_templates_unavailable',
                'message' => 'The template was not deleted because persistent template storage is unavailable.'
            ]);
            exit;
        }

        $auditManager = AuditManager::getInstance();
        $auditFailed = false;
        try {
            $pdo->beginTransaction();
            $lockSuffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $templateStmt = $pdo->prepare("SELECT id, template_key, channel, title, category, content, is_active, meta_template_id FROM notification_templates WHERE id = ? AND channel = 'whatsapp' LIMIT 1" . $lockSuffix);
            if (!$templateStmt || !$templateStmt->execute([$templateId])) {
                throw new RuntimeException('WhatsApp template could not be read before deletion.');
            }
            $oldTemplate = $templateStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!is_array($oldTemplate)) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'template_not_found', 'message' => 'The WhatsApp template was not found.']);
                exit;
            }

            $deleteStmt = $pdo->prepare("DELETE FROM notification_templates WHERE id = ? AND channel = 'whatsapp'");
            if (!$deleteStmt || !$deleteStmt->execute([$templateId]) || $deleteStmt->rowCount() !== 1) {
                throw new RuntimeException('WhatsApp template could not be deleted.');
            }

            $templateAuditSummary = [
                'template_key' => (string)($oldTemplate['template_key'] ?? ''),
                'channel' => 'whatsapp',
                'title' => (string)($oldTemplate['title'] ?? ''),
                'category' => (string)($oldTemplate['category'] ?? ''),
                'is_active' => (int)($oldTemplate['is_active'] ?? 0),
                'meta_template_id' => ($oldTemplate['meta_template_id'] ?? null) ?: null,
                'content_sha256' => hash('sha256', (string)($oldTemplate['content'] ?? '')),
            ];
            try {
                $auditId = $auditManager->log([
                    'category' => 'whatsapp',
                    'action' => 'delete_template',
                    'entity_type' => 'whatsapp_template',
                    'entity_id' => (string)$oldTemplate['template_key'],
                    'old_values' => $templateAuditSummary,
                    'new_values' => null,
                    'details' => 'Deleted WhatsApp template ' . (string)$oldTemplate['template_key'],
                    'status' => 'success',
                    'require_persistent' => true,
                ]);
            } catch (Throwable $auditError) {
                $auditFailed = true;
                throw $auditError;
            }
            if ($auditId <= 0) {
                $auditFailed = true;
                throw new RuntimeException('The required WhatsApp template deletion audit record was not persisted.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('WhatsApp template deletion and audit failed: ' . $e->getMessage());
            http_response_code($auditFailed ? 503 : 500);
            echo json_encode([
                'success' => false,
                'error' => $auditFailed ? 'template_audit_unavailable' : 'template_delete_failed',
                'message' => $auditFailed
                    ? 'The template was not deleted because its audit record could not be persisted.'
                    : 'WhatsApp template could not be deleted or confirmed.'
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'demo' => false,
            'message' => 'WhatsApp template deleted.',
            'template_key' => (string)$oldTemplate['template_key']
        ]);
        exit;
    }

    // ── 6. SAVE / UPDATE TEMPLATE ──
    if ($action === 'save_template') {
        $pdo = Database::getConnection();
        $templateDatabaseState = Database::getConnectionStatus();
        if ($pdo === null || $templateDatabaseState !== 'connected' || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'whatsapp_templates_unavailable',
                'message' => 'The template was not saved because persistent template storage is unavailable.'
            ]);
            exit;
        }

        $rawTitle = $data['title'] ?? null;
        $rawContent = $data['content'] ?? null;
        $rawTemplateKey = $data['template_key'] ?? '';
        $rawMetaId = $data['meta_template_id'] ?? '';
        $rawCategory = $data['category'] ?? 'Marketing';
        $rawIsActive = $data['is_active'] ?? '1';
        if (!is_string($rawTitle) || !is_string($rawContent) || !is_string($rawTemplateKey)
            || !is_string($rawMetaId) || !is_string($rawCategory)
            || !in_array($rawIsActive, [0, 1, '0', '1'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_template_field', 'message' => 'Template fields must be plain text.']);
            exit;
        }

        $title = trim($rawTitle);
        $templateKey = trim($rawTemplateKey);
        $content = trim($rawContent);
        $metaId = trim($rawMetaId);
        $category = trim($rawCategory);

        if ($title === '' || $content === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Title and template content are required.']);
            exit;
        }

        if (empty($templateKey)) {
            $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9_]/', '_', $title), '_'));
            $templateKey = 'dt_' . substr($slug !== '' ? $slug : 'template', 0, 60) . '_' . bin2hex(random_bytes(8));
        }
        $validTemplateText = preg_match('//u', $title) === 1
            && preg_match('//u', $content) === 1
            && preg_match('//u', $metaId) === 1
            && preg_match('//u', $category) === 1;
        if (!$validTemplateText || strlen($title) > 150 || strlen($content) > 65535 || strlen($templateKey) > 80
            || strlen($metaId) > 100 || $category === '' || strlen($category) > 50
            || preg_match('/^[a-zA-Z0-9_-]+$/D', $templateKey) !== 1) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_template_field', 'message' => 'One or more template fields are outside the supported format or length.']);
            exit;
        }

        $auditManager = AuditManager::getInstance();
        $auditFailed = false;
        $oldTemplate = null;
        $savedTemplate = null;
        try {
            $pdo->beginTransaction();
            $lockSuffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $existingStmt = $pdo->prepare('SELECT template_key, channel, title, category, content, is_active, meta_template_id FROM notification_templates WHERE template_key = ? LIMIT 1' . $lockSuffix);
            if (!$existingStmt || !$existingStmt->execute([$templateKey])) {
                throw new RuntimeException('Saved WhatsApp template could not be read.');
            }
            $oldTemplate = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if (!NotificationManager::saveTemplate([
                'template_key' => $templateKey,
                'channel' => 'whatsapp',
                'title' => $title,
                'category' => $category,
                'content' => $content,
                'variables_json' => [],
                'meta_template_id' => $metaId,
                'is_active' => (int)$rawIsActive
            ])) {
                throw new RuntimeException('WhatsApp template storage rejected the save.');
            }

            $savedStmt = $pdo->prepare('SELECT template_key, channel, title, category, content, is_active, meta_template_id, updated_at FROM notification_templates WHERE template_key = ? LIMIT 1');
            if (!$savedStmt || !$savedStmt->execute([$templateKey])) {
                throw new RuntimeException('Saved WhatsApp template could not be confirmed.');
            }
            $savedTemplate = $savedStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!is_array($savedTemplate)) {
                throw new RuntimeException('Saved WhatsApp template could not be confirmed.');
            }

            $templateAuditSummary = static function (array $template): array {
                return [
                    'template_key' => (string)($template['template_key'] ?? ''),
                    'channel' => (string)($template['channel'] ?? ''),
                    'title' => (string)($template['title'] ?? ''),
                    'category' => (string)($template['category'] ?? ''),
                    'is_active' => (int)($template['is_active'] ?? 0),
                    'meta_template_id' => ($template['meta_template_id'] ?? null) ?: null,
                    'content_sha256' => hash('sha256', (string)($template['content'] ?? '')),
                ];
            };
            try {
                $auditId = $auditManager->log([
                    'category' => 'whatsapp',
                    'action' => 'save_template',
                    'entity_type' => 'whatsapp_template',
                    'entity_id' => $templateKey,
                    'old_values' => is_array($oldTemplate) ? $templateAuditSummary($oldTemplate) : null,
                    'new_values' => $templateAuditSummary($savedTemplate),
                    'details' => (is_array($oldTemplate) ? 'Updated' : 'Created') . " WhatsApp template {$templateKey}",
                    'status' => 'success',
                    'require_persistent' => true,
                ]);
            } catch (Throwable $auditError) {
                $auditFailed = true;
                throw $auditError;
            }
            if ($auditId <= 0) {
                $auditFailed = true;
                throw new RuntimeException('The required WhatsApp template audit record was not persisted.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('WhatsApp template save and audit failed: ' . $e->getMessage());
            http_response_code($auditFailed ? 503 : 500);
            echo json_encode([
                'success' => false,
                'error' => $auditFailed ? 'template_audit_unavailable' : 'template_save_failed',
                'message' => $auditFailed
                    ? 'The template was not saved because its audit record could not be persisted.'
                    : 'WhatsApp template could not be saved or confirmed.'
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'demo' => false,
            'message' => "WhatsApp template '{$title}' saved. Meta approval status is unchanged.",
            'template' => [
                'template_key' => (string)$savedTemplate['template_key'],
                'title' => (string)$savedTemplate['title'],
                'content' => (string)$savedTemplate['content'],
                'meta_template_id' => ($savedTemplate['meta_template_id'] ?? null) ?: null,
                'category' => (string)$savedTemplate['category'],
                'is_active' => (int)$savedTemplate['is_active'],
                'updated_at' => (string)$savedTemplate['updated_at']
            ]
        ]);
        exit;
    }

    // ── 7. LEADS & INQUIRIES LIST ──
    if ($action === 'leads_list' || $action === 'get_leads') {
        $leads = [];
        $leadListLimit = 100;
        $leadListHasMore = false;
        $pdo = Database::getConnection();
        $leadDatabaseState = Database::getConnectionStatus();
        if ($pdo === null || $leadDatabaseState !== 'connected' || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'error' => 'leads_unavailable',
                'message' => 'Customer records are unavailable while the database is offline.'
            ]);
            exit;
        }

        try {
            $leadStatement = $pdo->prepare(
                "SELECT id, name, phone, type, status,
                        COALESCE(credit_limit, 0) AS credit_limit,
                        COALESCE(lifetime_spend, 0) AS lifetime_spend,
                        created_at,
                        CASE WHEN status = 'pending' THEN 0 ELSE 1 END AS prio
                 FROM customers
                 WHERE phone != ''
                 ORDER BY prio ASC, created_at DESC
                 LIMIT " . ($leadListLimit + 1)
            );
            if (!$leadStatement) throw new \RuntimeException('The customer lead query did not return a statement.');
            $leadStatement->execute();
            $leadRows = $leadStatement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $leadListHasMore = count($leadRows) > $leadListLimit;
            $leads = array_slice($leadRows, 0, $leadListLimit);
        } catch (\Throwable $e) {
            error_log('WhatsApp leads query failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'leads_unavailable', 'message' => 'CRM leads could not be loaded.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'count' => count($leads),
            'returned_count' => count($leads),
            'limit' => $leadListLimit,
            'has_more' => $leadListHasMore,
            'demo' => false,
            'leads' => $leads
        ]);
        exit;
    }

    // ── 10. UPDATE LEAD STATUS ──
    if ($action === 'update_lead_status') {
        $rawLeadId = $data['lead_id'] ?? null;
        $leadId = null;
        if (is_int($rawLeadId) && $rawLeadId > 0 && $rawLeadId <= 2147483647) {
            $leadId = $rawLeadId;
        } elseif (is_string($rawLeadId) && preg_match('/^[0-9]{1,10}$/D', $rawLeadId) === 1) {
            $parsedLeadId = (int)$rawLeadId;
            if ($parsedLeadId > 0 && $parsedLeadId <= 2147483647) $leadId = $parsedLeadId;
        }

        if ($leadId === null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_lead_id', 'message' => 'A valid positive lead ID is required.']);
            exit;
        }

        $rawStatus = $data['status'] ?? null;
        if (!is_string($rawStatus)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_lead_status']);
            exit;
        }
        $newStatus = trim($rawStatus);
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
        $auditManager = AuditManager::getInstance();
        $auditFailed = false;
        $oldStatus = '';
        try {
            $pdo->beginTransaction();
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $lockSuffix = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $leadStatement = $pdo->prepare('SELECT id, status FROM customers WHERE id = ? LIMIT 1' . $lockSuffix);
            if (!$leadStatement || !$leadStatement->execute([$leadId])) {
                throw new RuntimeException('Lead lookup failed');
            }
            $existingLead = $leadStatement->fetch(PDO::FETCH_ASSOC);
            if (!$existingLead) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'lead_not_found']);
                exit;
            }

            $oldStatus = trim((string)($existingLead['status'] ?? ''));
            if ($oldStatus !== $newStatus) {
                $updateStatement = $pdo->prepare('UPDATE customers SET status = ? WHERE id = ?');
                if (!$updateStatement || !$updateStatement->execute([$newStatus, $leadId]) || $updateStatement->rowCount() !== 1) {
                    throw new RuntimeException('Lead update failed');
                }

                try {
                    $auditId = $auditManager->log([
                        'category' => 'customer',
                        'action' => 'update_lead_status',
                        'entity_type' => 'customer',
                        'entity_id' => $leadId,
                        'old_values' => ['status' => $oldStatus],
                        'new_values' => ['status' => $newStatus],
                        'details' => "Updated CRM lead #{$leadId} status from '{$oldStatus}' to '{$newStatus}'",
                        'status' => 'success',
                        'require_persistent' => true,
                    ]);
                    if ($auditId <= 0) throw new RuntimeException('Lead audit record was not persisted.');
                } catch (Throwable $auditError) {
                    $auditFailed = true;
                    throw $auditError;
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('WhatsApp lead status update failed: ' . $e->getMessage());
            http_response_code($auditFailed ? 503 : 500);
            echo json_encode([
                'success' => false,
                'error' => $auditFailed ? 'lead_audit_unavailable' : 'lead_update_failed',
                'message' => $auditFailed ? 'Lead status was not changed because its audit record could not be saved.' : 'Lead status could not be updated.'
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'lead_id' => $leadId,
            'status' => $newStatus,
            'message' => $oldStatus === $newStatus
                ? "Lead #{$leadId} was already " . ucfirst($newStatus) . "."
                : "Lead #{$leadId} status updated to " . ucfirst($newStatus) . "."
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid whatsapp action. Valid actions: get_info, generate_link, send_notification, send_message, broadcast, get_audience, get_templates, save_template, delete_template, test_ping, leads_list, update_lead_status']);
    exit;

} catch (\Throwable $e) {
    error_log('WhatsApp API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'WhatsApp request could not be completed. Please try again shortly.']);
    exit;
}

