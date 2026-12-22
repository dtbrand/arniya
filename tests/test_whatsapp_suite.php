<?php
/**
 * test_whatsapp_suite.php — WhatsApp CRM Suite Verification Test
 * DT Brand's & Jai Hanuman Tex
 */

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/NotificationManager.php';
require_once __DIR__ . '/../src/CustomerManager.php';
require_once __DIR__ . '/../src/AuditManager.php';

use DTBrand\Database;
use DTBrand\NotificationManager;
use DTBrand\CustomerManager;
use DTBrand\AuditManager;

Database::setPdo(null, true);

$passed = 0;
$failed = 0;
$errors = [];

function assertWaTest($name, $condition, $failMsg = '') {
    global $passed, $failed, $errors;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$name}\n";
    } else {
        $failed++;
        $errors[] = "{$name}: {$failMsg}";
        echo "  [FAIL] {$name} - {$failMsg}\n";
    }
}

echo "================================================================================\n";
echo "TESTING WHATSAPP CRM SUITE\n";
echo "================================================================================\n";

// 1. Check all essential WhatsApp suite files exist
$waFiles = [
    'admin/whatsapp/index.php',
    'admin/whatsapp/broadcast.php',
    'admin/whatsapp/leads.php',
    'admin/whatsapp/templates.php',
    'admin/whatsapp/inbox.php',
    'admin/whatsapp/inbox.js',
    'admin/whatsapp/whatsapp.css',
    'admin/whatsapp/whatsapp.js',
    'api/whatsapp.php',
    'api/whatsapp/audience.php',
    'api/whatsapp/inbox.php',
    'api/whatsapp/index.php'
];

foreach ($waFiles as $f) {
    assertWaTest("File exists: {$f}", file_exists(__DIR__ . '/../' . $f));
}

$waHubAdminSource = file_get_contents(__DIR__ . '/../admin/whatsapp/index.php');
$waBroadcastAdminSource = file_get_contents(__DIR__ . '/../admin/whatsapp/broadcast.php');
$waLeadsAdminSource = file_get_contents(__DIR__ . '/../admin/whatsapp/leads.php');
$waTemplatesAdminSource = file_get_contents(__DIR__ . '/../admin/whatsapp/templates.php');
$waJavaScriptSource = file_get_contents(__DIR__ . '/../admin/whatsapp/whatsapp.js');
assertWaTest(
    'WhatsApp CRM derives counts from one confirmed customer read and labels unavailable storage',
    str_contains($waHubAdminSource, 'CustomerManager::getReadStatus()')
        && str_contains($waHubAdminSource, "'Live contact data unavailable'")
        && str_contains($waHubAdminSource, "'—'")
        && str_contains($waHubAdminSource, '$crmReadStatus !== \'database\'')
);
assertWaTest(
    'WhatsApp lead examples are allowed only in explicit demo mode',
    str_contains($waLeadsAdminSource, '$isDemoData = Database::isDemoMode()')
        && !str_contains($waLeadsAdminSource, 'Database::isMockMode()')
        && str_contains($waLeadsAdminSource, 'No sample leads are shown.')
);
assertWaTest(
    'WhatsApp lead filters separate all trade tiers from account status and disclose the loaded-row limit',
    str_contains($waLeadsAdminSource, 'value="retailer">Retail Boutique Owners')
        && str_contains($waLeadsAdminSource, 'id="leadStatusFilter"')
        && str_contains($waLeadsAdminSource, 'data-status="<?= htmlspecialchars(strtolower($accountStatus)) ?>"')
        && str_contains($waLeadsAdminSource, '$leadListHasMore')
        && str_contains($waLeadsAdminSource, 'Loaded Contacts')
        && str_contains($waLeadsAdminSource, "const matchStatus = status === 'all' || rStatus === status;")
);
assertWaTest(
    'WhatsApp lead approval updates the saved status badge, filters, and shown pending count',
    str_contains($waJavaScriptSource, "row.setAttribute('data-status', savedStatus)")
        && str_contains($waJavaScriptSource, "row.querySelector('.lead-status-badge')")
        && str_contains($waJavaScriptSource, "window.filterLeads()")
        && str_contains($waLeadsAdminSource, 'id="leadPendingApprovalBadge"')
);
assertWaTest(
    'Broadcast counts and link generation fail closed when saved audience data is unavailable',
    str_contains($waBroadcastAdminSource, '$isDemoData = Database::isDemoMode()')
        && !str_contains($waBroadcastAdminSource, 'Database::isMockMode()')
        && str_contains($waBroadcastAdminSource, '$canBuildLinks = $audienceReadStatus === \'database\' && $audiences !== []')
        && str_contains($waBroadcastAdminSource, 'No sample counts are shown.')
);
assertWaTest(
    'Broadcast link builder pages beyond 500 contacts and reports loaded versus total counts',
    str_contains($waBroadcastAdminSource, 'result.has_more !== true')
        && str_contains($waBroadcastAdminSource, 'Loaded ${Math.min(state.loaded, state.totalCount)} of ${state.totalCount} active contacts.')
        && str_contains($waBroadcastAdminSource, 'Load next 500 contacts')
        && str_contains((string)file_get_contents(__DIR__ . '/../api/whatsapp/audience.php'), "'total_count' => \$totalCount")
        && str_contains((string)file_get_contents(__DIR__ . '/../api/whatsapp.php'), "'has_more' => \$offset + count(\$contacts) < \$totalCount")
);
$waAudienceApiSource = (string)file_get_contents(__DIR__ . '/../api/whatsapp/audience.php');
$waLegacyApiSource = (string)file_get_contents(__DIR__ . '/../api/whatsapp.php');
assertWaTest(
    'Broadcast audience counts and pages require the latest explicit promotional WhatsApp opt-in',
    str_contains($waAudienceApiSource, 'customer_whatsapp_marketing_consent_events')
        && str_contains($waAudienceApiSource, "'consent_scope' => 'whatsapp_marketing_opted_in'")
        && str_contains($waLegacyApiSource, 'customer_whatsapp_marketing_consent_events')
        && str_contains($waBroadcastAdminSource, 'customer_whatsapp_marketing_consent_events')
);
assertWaTest(
    'WhatsApp templates report storage source and do not invent approval or provider receipts',
    str_contains($waTemplatesAdminSource, 'NotificationManager::getLastTemplatesDataStatus()')
        && str_contains($waTemplatesAdminSource, 'NotificationManager::getLastLogsDataStatus()')
        && !str_contains($waTemplatesAdminSource, 'Database::isMockMode()')
        && str_contains($waTemplatesAdminSource, 'Meta status unverified')
        && str_contains($waTemplatesAdminSource, 'No provider reference')
        && !str_contains($waTemplatesAdminSource, 'wamid-ref')
        && !str_contains($waTemplatesAdminSource, '>Approved</span>')
);
$waApiSource = file_get_contents(__DIR__ . '/../api/whatsapp.php');
assertWaTest(
    'WhatsApp template editor gates create/edit/delete controls and wires persistent actions',
    str_contains($waTemplatesAdminSource, "checkCurrentPermission('notifications', 'edit')")
        && str_contains($waTemplatesAdminSource, '$canManageTemplates && $templateReadStatus === \'database\'')
        && str_contains($waTemplatesAdminSource, "checkCurrentPermission('notifications', 'delete')")
        && str_contains($waTemplatesAdminSource, '$canDeleteTemplates && $templateReadStatus === \'database\'')
        && str_contains($waTemplatesAdminSource, 'id="waTemplateSaveForm"')
        && str_contains($waTemplatesAdminSource, 'data-wa-edit-template')
        && str_contains($waTemplatesAdminSource, 'data-wa-delete-template')
        && str_contains($waTemplatesAdminSource, "params.append('action', 'delete_template')")
        && str_contains($waTemplatesAdminSource, 'id="waSavedTemplateStatus"')
        && str_contains($waTemplatesAdminSource, "params.append('action', 'save_template')")
        && str_contains($waTemplatesAdminSource, "params.append('is_active'")
        && str_contains($waTemplatesAdminSource, "window.dtAdminFetch('/api/whatsapp.php'")
);
assertWaTest(
    'WhatsApp template deletion is channel-scoped and durably audited before success',
    str_contains($waApiSource, "'delete_template' => ['POST']")
        && str_contains($waApiSource, "dt_api_require_admin('delete WhatsApp template', 'notifications')")
        && str_contains($waApiSource, "DELETE FROM notification_templates WHERE id = ? AND channel = 'whatsapp'")
        && str_contains($waApiSource, "'action' => 'delete_template'")
        && str_contains($waApiSource, "'content_sha256' => hash('sha256'")
        && str_contains($waApiSource, 'The template was not deleted because its audit record could not be persisted.')
);
assertWaTest(
    'WhatsApp preview starts from saved local content and discloses local status and unverified Meta approval',
    str_contains($waTemplatesAdminSource, 'initialWhatsAppTemplate && initialWhatsAppTemplate.value')
        && str_contains($waTemplatesAdminSource, 'Active')
        && str_contains($waTemplatesAdminSource, 'Inactive')
        && str_contains($waTemplatesAdminSource, 'Meta unverified')
        && str_contains($waTemplatesAdminSource, 'No saved WhatsApp templates')
        && !str_contains($waTemplatesAdminSource, 'Priya Sharma')
        && !str_contains($waTemplatesAdminSource, '98201 12345')
        && !str_contains($waTemplatesAdminSource, 'DT-88921')
);
assertWaTest(
    'WhatsApp preview does not submit recipient details while dispatch is unavailable',
    !str_contains($waTemplatesAdminSource, 'handleSendTestMessage')
        && !str_contains($waTemplatesAdminSource, "params.append('action', 'send_message')")
        && str_contains($waTemplatesAdminSource, 'Preview only. Customer and order placeholders stay visible')
);
assertWaTest(
    'WhatsApp template saves require persistent audit and return only the stored Meta reference',
    str_contains($waApiSource, "'require_persistent' => true")
        && str_contains($waApiSource, '$auditFailed ?')
        && str_contains($waApiSource, 'template_audit_unavailable')
        && str_contains($waApiSource, "'meta_template_id' => (" . '$savedTemplate' . "['meta_template_id'] ?? null) ?: null")
        && !str_contains($waApiSource, "'meta_template_id' => " . '$metaId' . " ?: " . '$templateKey')
);

// 2. Test api/whatsapp.php - Helper function to execute action in subprocess
function callWaApi(array $params, string $method = 'GET'): array {
    $descriptor = [
        0 => ["pipe", "r"],
        1 => ["pipe", "w"],
        2 => ["pipe", "w"]
    ];
    $cmd = 'php ' . escapeshellarg(__DIR__ . '/run_wa_action.php');
    $process = proc_open($cmd, $descriptor, $pipes);
    if (!is_resource($process)) return [];

    fwrite($pipes[0], json_encode(['method' => $method, 'params' => $params]));
    fclose($pipes[0]);

    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return json_decode($output, true) ?: [];
}


// Test Action: get_info
$info = callWaApi(['action' => 'get_info']);
assertWaTest("API get_info returns success", ($info['success'] ?? false) === true);
assertWaTest("API get_info returns master WhatsApp number 917046363528", ($info['whatsapp_number'] ?? '') === '917046363528');

// Test Action: generate_link
$linkRes = callWaApi([
    'action' => 'generate_link',
    'type' => 'wholesale_lot',
    'product_name' => 'Kanjivaram Silk',
    'product_sku' => 'SKU-KJ-101',
    'price' => 25000
], 'POST');
assertWaTest("API generate_link returns success", ($linkRes['success'] ?? false) === true);
assertWaTest("API generate_link returns valid WhatsApp deep link", strpos($linkRes['whatsapp_link'] ?? '', 'https://api.whatsapp.com/send?phone=917046363528') === 0);

// Test Action: broadcast
$bcastRes = callWaApi([
    'action' => 'broadcast',
    'audience' => 'wholesale',
    'message' => 'Festive silk drop'
], 'POST');
assertWaTest("API broadcast fails closed without a configured provider", ($bcastRes['success'] ?? true) === false);
assertWaTest("API broadcast reports provider unavailable", ($bcastRes['error'] ?? '') === 'whatsapp_provider_unavailable');
assertWaTest("API broadcast confirms that no messages were sent", strpos($bcastRes['message'] ?? '', 'No messages were sent') !== false);

// Test Action: test_ping
$pingRes = callWaApi(['action' => 'test_ping']);
assertWaTest("API test_ping reports unavailable without a live provider", ($pingRes['success'] ?? true) === false && ($pingRes['error'] ?? '') === 'whatsapp_provider_unavailable');
assertWaTest("API test_ping does not invent operational status or latency", !isset($pingRes['latency_ms']) && ($pingRes['status'] ?? '') !== 'operational');
assertWaTest("API test_ping explains that no provider request was performed", strpos($pingRes['message'] ?? '', 'No messages were sent') !== false);

// Test Action: get_templates
$tplRes = callWaApi(['action' => 'get_templates']);
assertWaTest("API get_templates returns success", ($tplRes['success'] ?? false) === true);
assertWaTest("API get_templates returns saved local template records", count($tplRes['templates'] ?? []) >= 3);

// Test Action: leads_list
$leadsRes = callWaApi(['action' => 'leads_list']);
assertWaTest("API leads_list returns success", ($leadsRes['success'] ?? false) === true);
assertWaTest("API leads_list returns contacts array", count($leadsRes['leads'] ?? []) > 0);

// Test Action: send_message
$sendRes = callWaApi([
    'action' => 'send_message',
    'phone' => '9820112345',
    'name' => 'Priya Sharma',
    'message' => 'Test message'
], 'POST');
assertWaTest("API send_message fails closed without a configured provider", ($sendRes['success'] ?? true) === false && ($sendRes['error'] ?? '') === 'whatsapp_provider_unavailable');
assertWaTest("API send_message does not claim delivery or expose a recipient result", !isset($sendRes['recipient']) && strpos($sendRes['message'] ?? '', 'No messages were sent') !== false);

// 3. Zero Raw Browser Dialog Guarantee
$rawConfirmFound = false;
$rawAlertFound = false;
foreach ($waFiles as $f) {
    if (!str_ends_with($f, '.php') && !str_ends_with($f, '.js')) continue;
    $content = file_get_contents(__DIR__ . '/../' . $f);
    if (preg_match('/(?<![a-zA-Z0-9_])confirm\s*\(/', $content)) {
        $rawConfirmFound = true;
    }
    if (preg_match('/(?<![a-zA-Z0-9_])alert\s*\(/', $content)) {
        $rawAlertFound = true;
    }
}
assertWaTest("WhatsApp suite has zero raw confirm() dialogs", !$rawConfirmFound);
assertWaTest("WhatsApp suite has zero raw alert() dialogs", !$rawAlertFound);

// 4. Sidebar Consolidation Check
$sidebar = file_get_contents(__DIR__ . '/../admin/includes/adminsidebar.php');
assertWaTest("Sidebar includes WhatsApp CRM master menu", strpos($sidebar, 'id="navItem-whatsapp"') !== false);
assertWaTest("Sidebar includes the inbound WhatsApp inbox", strpos($sidebar, '/admin/whatsapp/inbox.php') !== false && strpos($sidebar, 'Inbound Inbox') !== false);
assertWaTest("Sidebar includes Broadcast Studio subitem", strpos($sidebar, '/admin/whatsapp/broadcast.php') !== false);
assertWaTest("Sidebar includes Lead Pipeline subitem", strpos($sidebar, '/admin/whatsapp/leads.php') !== false);
assertWaTest("Sidebar includes Message Templates subitem", strpos($sidebar, '/admin/whatsapp/templates.php') !== false);
assertWaTest("Sidebar includes Meta Cloud API Gateway subitem", strpos($sidebar, '/admin/whatsapp/templates.php?tab=gateway') !== false);

echo "\n================================================================================\n";
echo "WHATSAPP SUITE SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "================================================================================\n";

if ($failed > 0) {
    echo "Failures:\n";
    foreach ($errors as $e) echo "  - {$e}\n";
    exit(1);
} else {
    echo "ALL WHATSAPP SUITE TESTS PASSED (100% SUCCESS)!\n";
    exit(0);
}
