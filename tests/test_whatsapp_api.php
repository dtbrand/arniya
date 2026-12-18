<?php
declare(strict_types=1);

/** Exercise WhatsApp API actions in separate isolated requests. */
$runner = __DIR__ . '/run_wa_action.php';
$passed = 0;
$failed = 0;

$call = static function (array $params, string $method = 'GET') use ($runner): array {
    $process = proc_open(
        [PHP_BINARY, $runner],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) return ['__harness_error' => 'Could not start the WhatsApp API harness.'];

    fwrite($pipes[0], (string)json_encode(['method' => $method, 'params' => $params]));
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
$assert('get_templates returns available template records', ($templates['success'] ?? false) === true && count($templates['templates'] ?? []) >= 3, (string)($templates['__harness_error'] ?? ''));

$leads = $call(['action' => 'leads_list']);
$assert('leads_list queries the isolated synthetic customer fixture', ($leads['success'] ?? false) === true && count($leads['leads'] ?? []) === 1 && ($leads['leads'][0]['name'] ?? '') === 'Synthetic WhatsApp Test Contact', (string)($leads['__harness_error'] ?? ''));

echo "\nWhatsApp API tests: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
