<?php
declare(strict_types=1);

if (!function_exists('dt_test_sqlite_pdo')) {
    function dt_test_sqlite_pdo(): PDO
    {
        $driverClass = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : PDO::class;
        return new $driverClass('sqlite::memory:');
    }
}

if (!function_exists('dt_test_sqlite_create_function')) {
    function dt_test_sqlite_create_function(PDO $pdo, string $name, callable $callback): void
    {
        if (method_exists($pdo, 'createFunction')) {
            $pdo->createFunction($name, $callback);
            return;
        }
        $pdo->sqliteCreateFunction($name, $callback);
    }
}
