<?php
/**
 * Database connection configuration. Credentials must come from the host's
 * secret environment or a private, untracked .env file.
 */

return [
    'default' => 'mysql',
    'connections' => [
        'mysql' => [
            'driver' => 'mysql',
            'host'     => getenv('DB_HOST')     ?: 'localhost',
            'port'     => getenv('DB_PORT')     ?: '3306',
            'database' => getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: ''),
            'username' => getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: ''),
            'password' => getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'options' => [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
            ]
        ]
    ]
];
