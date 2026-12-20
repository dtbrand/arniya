<?php
declare(strict_types=1);

/** Exercise WhatsApp API actions in separate isolated requests. */
$runner = __DIR__ . '/run_wa_action.php';
$passed = 0;
$failed = 0;

$call = static function (array $params, string $method = 'GET', string $databaseMode = 'connected') use ($runner): array {
    $process = proc_open(
        [PHP_BINARY, $runner],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) return ['__harness_error' => 'Could not start the WhatsApp API harness.'];

    fwrite($pipes[0], (string)json_encode(['method' => $method, 'params' => $params, 'database_mode' => $databaseMode]));
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    $response = json_decode((string)$stdout, true);
    if ($exitCode !== 0 || !is_array($response)) {
        return ['__harness_error' => trim((string)$stderr . ' ' . (string)$stdout)];
    }
    return $response;
};

$assert = static function (string $name, bool $condition, string $details = '') use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($details !== '' ? ": {$details}" : '') . "\n";
    }
};

$info = $call(['action' => 'get_info']);
$assert('get_info returns the configured support number', ($info['success'] ?? false) === true && ($info['whatsapp_number'] ?? '') === '917046363528', (string)($info['__harness_error'] ?? ''));

$link = $call(['action' => 'generate_link', 'type' => 'wholesale_lot', 'product_name' => 'Test Silk', 'product_sku' => 'TEST-SKU'], 'POST');
$assert('generate_link returns a valid WhatsApp deep link', ($link['success'] ?? false) === true && str_starts_with((string)($link['whatsapp_link'] ?? ''), 'https://api.whatsapp.com/send?phone=917046363528'), (string)($link['__harness_error'] ?? ''));

$broadcast = $call(['action' => 'broadcast', 'audience' => 'wholesale', 'message' => 'Synthetic test campaign'], 'POST');
$assert('broadcast fails closed without a provider and confirms no sends', ($broadcast['success'] ?? true) === false && ($broadcast['error'] ?? '') === 'whatsapp_provider_unavailable' && str_contains((string)($broadcast['message'] ?? ''), 'No messages were sent'), (string)($broadcast['__harness_error'] ?? ''));

$ping = $call(['action' => 'test_ping']);
$assert('test_ping reports unavailable without claiming a provider request', ($ping['success'] ?? true) === false && ($ping['error'] ?? '') === 'whatsapp_provider_unavailable' && !isset($ping['latency_ms']), (string)($ping['__harness_error'] ?? ''));

$templates = $call(['action' => 'get_templates']);
$assert('get_templates returns saved template records', ($templates['success'] ?? false) === true && count($templates['templates'] ?? []) >= 3 && ($templates['demo'] ?? true) === false, (string)($templates['__harness_error'] ?? ''));

$leads = $call(['action' => 'leads_list']);
$assert('leads_list queries the isolated synthetic customer fixture and exposes its result scope', ($leads['success'] ?? false) === true && count($leads['leads'] ?? []) === 1 && ($leads['leads'][0]['name'] ?? '') === 'Synthetic WhatsApp Test Contact' && ($leads['returned_count'] ?? 0) === 1 && ($leads['limit'] ?? 0) === 100 && ($leads['has_more'] ?? true) === false && ($leads['demo'] ?? true) === false, (string)($leads['__harness_error'] ?? ''));

$manyLeads = $call(['action' => 'leads_list'], 'GET', 'many_leads');
$assert('leads_list signals truncation when more than the 100-row limit is available', ($manyLeads['success'] ?? false) === true && count($manyLeads['leads'] ?? []) === 100 && ($manyLeads['returned_count'] ?? 0) === 100 && ($manyLeads['limit'] ?? 0) === 100 && ($manyLeads['has_more'] ?? false) === true, (string)($manyLeads['__harness_error'] ?? ''));

$leadStatusUpdate = $call(['action' => 'update_lead_status', 'lead_id' => '1', 'status' => 'suspended'], 'POST');
$assert('update_lead_status persists a valid saved lead status', ($leadStatusUpdate['success'] ?? false) === true && ($leadStatusUpdate['lead_id'] ?? 0) === 1 && ($leadStatusUpdate['status'] ?? '') === 'suspended', (string)($leadStatusUpdate['__harness_error'] ?? ''));

$offlineLeads = $call(['action' => 'leads_list'], 'GET', 'offline');
$assert('leads_list fails closed without exposing contacts when the database is unavailable', ($offlineLeads['success'] ?? true) === false && in_array($offlineLeads['error'] ?? '', ['unauthorized', 'leads_unavailable'], true) && empty($offlineLeads['leads']), (string)($offlineLeads['__harness_error'] ?? ''));

$offlineTemplates = $call(['action' => 'get_templates'], 'GET', 'offline');
$assert('get_templates fails closed without exposing fallback templates when the database is unavailable', ($offlineTemplates['success'] ?? true) === false && in_array($offlineTemplates['error'] ?? '', ['unauthorized', 'whatsapp_templates_unavailable'], true) && empty($offlineTemplates['templates']), (string)($offlineTemplates['__harness_error'] ?? ''));

$brokenLeadStore = $call(['action' => 'leads_list'], 'GET', 'missing_customers');
$assert('leads_list distinguishes a SQL failure from an empty CRM list', ($brokenLeadStore['success'] ?? true) === false && ($brokenLeadStore['error'] ?? '') === 'leads_unavailable' && empty($brokenLeadStore['leads']), (string)($brokenLeadStore['__harness_error'] ?? ''));

$brokenTemplateStore = $call(['action' => 'get_templates'], 'GET', 'missing_templates');
$assert('get_templates distinguishes a SQL failure from an empty template list', ($brokenTemplateStore['success'] ?? true) === false && ($brokenTemplateStore['error'] ?? '') === 'whatsapp_templates_unavailable' && empty($brokenTemplateStore['templates']), (string)($brokenTemplateStore['__harness_error'] ?? ''));

echo "\nWhatsApp API tests: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
