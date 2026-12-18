<?php
/** Standalone-load check: each src class must load as the only include. */
declare(strict_types=1);

$root = dirname(__DIR__);
chdir($root);
$classes = ['Database', 'ProductCatalog', 'OrderManager', 'CustomerManager', 'Auth', 'DiscountEngine', 'PricingCalculator'];
$failures = [];

foreach ($classes as $class) {
    $fqcn = 'DTBrand\\' . $class;
    $sourceFile = $root . '/src/' . $class . '.php';
    $probe = 'require_once ' . var_export($sourceFile, true) . '; echo class_exists(' . var_export($fqcn, true) . ') ? "OK" : "CLASS-MISSING";';
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=1', '-r', $probe],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );

    if (!is_resource($process)) {
        $output = 'Could not start PHP probe process.';
        $exitCode = 1;
    } else {
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $output = trim((string)$stdout . (string)$stderr);
    }

    $ok = $exitCode === 0 && $output === 'OK';
    echo $class . ': ' . ($ok ? 'OK' : ($output !== '' ? $output : 'FAILED')) . "\n";
    if (!$ok) $failures[] = $class;
}

if ($failures !== []) {
    fwrite(STDERR, 'Standalone load failed for: ' . implode(', ', $failures) . "\n");
    exit(1);
}
exit(0);
