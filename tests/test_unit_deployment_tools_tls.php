<?php
declare(strict_types=1);

$scripts = ['smoke-test.php', 'uptime-check.php', 'benchmark.php'];
$failures = [];
foreach ($scripts as $script) {
    $source = (string)file_get_contents(__DIR__ . '/../scripts/' . $script);
    $secure = str_contains($source, 'CURLOPT_SSL_VERIFYPEER, true')
        && str_contains($source, 'CURLOPT_SSL_VERIFYHOST, 2')
        && !str_contains($source, 'CURLOPT_SSL_VERIFYPEER, false')
        && !str_contains($source, 'CURLOPT_SSL_VERIFYHOST, 0');
    echo ($secure ? '[PASS] ' : '[FAIL] ') . $script . " verifies TLS certificate and hostname.\n";
    if (!$secure) $failures[] = $script;
}

echo 'Deployment-tool TLS checks: ' . (count($scripts) - count($failures)) . ' passed, ' . count($failures) . " failed.\n";
exit($failures === [] ? 0 : 1);
