<?php
/** Validate statically resolvable PHP include/require targets. */
declare(strict_types=1);

$rootDir = dirname(__DIR__);
$exclude = ['vendor', 'node_modules', '.git', '.system_generated', 'scratch', 'backups', '.phpunit.cache', '.uix'];
$errors = [];
$totalFiles = 0;
$totalIncludes = 0;
$optionalIncludes = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

$includeTokens = [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE];
$significant = static function (array $tokens, int $index): ?int {
    $count = count($tokens);
    while ($index < $count) {
        $token = $tokens[$index];
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $index++;
            continue;
        }
        return $index;
    }
    return null;
};

foreach ($iterator as $item) {
    if (!$item->isFile() || $item->getExtension() !== 'php') continue;
    $filePath = $item->getPathname();
    $skip = false;
    foreach ($exclude as $excludedDir) {
        if (str_contains($filePath, DIRECTORY_SEPARATOR . $excludedDir . DIRECTORY_SEPARATOR)) {
            $skip = true;
            break;
        }
    }
    if ($skip) continue;

    $content = file_get_contents($filePath);
    if ($content === false) continue;
    $totalFiles++;
    $tokens = token_get_all($content);
    $tokenCount = count($tokens);

    for ($i = 0; $i < $tokenCount; $i++) {
        if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], $includeTokens, true)) continue;
        $totalIncludes++;
        $line = $tokens[$i][2];
        $offset = 0;
        for ($j = 0; $j < $i; $j++) $offset += strlen(is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j]);

        $first = $significant($tokens, $i + 1);
        if ($first === null) continue;
        if ($tokens[$first] === '(') $first = $significant($tokens, $first + 1);
        if ($first === null) continue;

        $includePath = null;
        $hasDir = false;
        if (is_array($tokens[$first]) && $tokens[$first][0] === T_DIR) {
            $dot = $significant($tokens, $first + 1);
            $literal = $dot !== null && $tokens[$dot] === '.' ? $significant($tokens, $dot + 1) : null;
            if ($literal !== null && is_array($tokens[$literal]) && $tokens[$literal][0] === T_CONSTANT_ENCAPSED_STRING) {
                $includePath = stripcslashes(substr($tokens[$literal][1], 1, -1));
                $hasDir = true;
            }
        } elseif (is_array($tokens[$first]) && $tokens[$first][0] === T_CONSTANT_ENCAPSED_STRING) {
            $includePath = stripcslashes(substr($tokens[$first][1], 1, -1));
        }

        // Expressions involving variables/functions are intentionally left to runtime tests.
        if ($includePath === null || $includePath === '') continue;
        $normalizedPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $includePath);
        if ($hasDir) {
            $targetPaths = [dirname($filePath) . DIRECTORY_SEPARATOR . $normalizedPath];
        } elseif (str_starts_with($normalizedPath, DIRECTORY_SEPARATOR)) {
            $targetPaths = [$normalizedPath];
        } else {
            // PHP can resolve relative include paths from the working directory or source directory.
            $targetPaths = [$rootDir . DIRECTORY_SEPARATOR . $normalizedPath, dirname($filePath) . DIRECTORY_SEPARATOR . $normalizedPath];
        }
        $exists = false;
        foreach ($targetPaths as $targetPath) {
            if (file_exists($targetPath)) { $exists = true; break; }
        }
        if ($exists) continue;

        $prefix = substr($content, max(0, $offset - 320), min(320, $offset));
        if (preg_match('/(?:if|elseif)\s*\(\s*file_exists\s*\([^)]*\)\s*\)\s*\{\s*$/s', $prefix)) {
            $optionalIncludes++;
            continue;
        }

        $relPath = ltrim(substr($filePath, strlen($rootDir)), DIRECTORY_SEPARATOR);
        $errors[] = ['file' => $relPath, 'line' => $line, 'target' => $includePath];
    }
}

echo "=================================================================\n";
echo "DT Brand's Include Target Verification Report\n";
echo "=================================================================\n";
echo "Scanned PHP files:          {$totalFiles}\n";
echo "Include/require statements: {$totalIncludes}\n";
echo "Optional fallback includes: {$optionalIncludes}\n";
echo "Broken targets:             " . count($errors) . "\n";
echo "=================================================================\n\n";

if ($errors !== []) {
    echo "FAILED: The following unguarded include statements have missing targets:\n\n";
    foreach ($errors as $i => $error) {
        echo '[' . ($i + 1) . '] ' . $error['file'] . ':' . $error['line'] . "\n";
        echo '    Target: ' . $error['target'] . "\n\n";
    }
    exit(1);
}

echo "PASSED: No missing statically resolvable include targets.\n";
