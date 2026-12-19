<?php

$phpDirectories = array_values(array_filter(
    array_map(static fn (string $directory): string => __DIR__ . '/' . $directory, [
        'Frontend',
        'Shared',
        'src',
        'tests',
        'database',
        'api',
        'admin',
    ]),
    'is_dir'
));

$finder = PhpCsFixer\Finder::create()
    ->in($phpDirectories)
    ->exclude(['vendor', 'node_modules', 'scratch', '.uix'])
    ->name('*.php')
    ->ignoreDotFiles(true)
    ->ignoreVCS(true);

$config = new PhpCsFixer\Config();
return $config
    ->setRules([
        '@PSR12' => true,
        'array_syntax' => ['syntax' => 'short'],
        'no_unused_imports' => true,
        'single_quote' => true,
        'no_trailing_whitespace' => true,
        'no_whitespace_in_blank_line' => true,
    ])
    ->setFinder($finder)
    ->setRiskyAllowed(false);
