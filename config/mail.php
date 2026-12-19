<?php
/**
 * config/mail.php — Mailer & SMTP Configuration
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/../src/Environment.php';
\DTBrand\Environment::load();

return [
    'driver' => strtolower(trim((string)(getenv('MAIL_DRIVER') ?: 'disabled'))),
    'host' => trim((string)(getenv('MAIL_HOST') ?: '')),
    'port' => (int)(getenv('MAIL_PORT') ?: 587),
    'username' => trim((string)(getenv('MAIL_USERNAME') ?: '')),
    'password' => (string)(getenv('MAIL_PASSWORD') ?: ''),
    'encryption' => strtolower(trim((string)(getenv('MAIL_ENCRYPTION') ?: 'tls'))),
    'from' => [
        'address' => trim((string)(getenv('MAIL_FROM_ADDRESS') ?: '')),
        'name' => trim((string)(getenv('MAIL_FROM_NAME') ?: "DT Brand's & Jai Hanuman Tex"))
    ]
];
