<?php
declare(strict_types=1);
/* Require the admin guard before exposing developer diagnostics. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * admin/developer/diagnostics.php — Safe Developer System Diagnostics & Performance Profiler
 * DT Brand's & Jai Hanuman Tex — Section 37
 */

require_once __DIR__ . '/../../src/DeveloperManager.php';

use DTBrand\DeveloperManager;

$dev = DeveloperManager::getInstance();
$diag = $dev->getDiagnostics();
$apiKeyRead = $dev->getApiKeyRegistryRead();
$apiKeys = $apiKeyRead['keys'];

$active_nav = 'developer';
$active_subnav = 'diagnostics';
$page_title = 'System Diagnostics & API Key Registry — DT Brand\'s Developer Studio';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
    <title><?= htmlspecialchars($page_title) ?></title>
    <meta name="description" content="DT Brand's Developer Diagnostics — runtime profiling, memory utilization, extension health, and an API key registry. API key authentication and mutations are unavailable.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/admin/developer/developer.css?v=<?= time() ?>">
</head>
<body class="sys-root">
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">
                <?php if ($apiKeyRead['status'] === 'demo'): ?>Demo mode: displayed API key rows are sample records. <?php elseif ($apiKeyRead['status'] === 'unavailable'): ?>API key registry records are unavailable because the database is not connected. <?php elseif ($apiKeyRead['status'] === 'query_error'): ?>API key registry records could not be read from the database.<?php endif; ?> Developer API key authentication, creation, and revocation are unavailable. Listed records do not authorize API requests.
            </div>

            <div class="dev-container">
                <!-- Page Header -->
                <div class="dev-header">
                    <div class="dev-header-titles">
                        <h1>
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="16" x2="12" y2="12"></line>
                                <line x1="12" y1="8" x2="12.01" y2="8"></line>
                            </svg>
                            <span>Developer Diagnostics &amp; API Key Registry</span>
                            <span class="dev-badge-gold">Zero Secret Leakage</span>
                        </h1>
                        <p>Runtime details and configuration presence, plus read-only API key registry records. Database latency is shown only after a successful probe.</p>
                    </div>
                </div>

                <!-- Subnav Tabs -->
                <div class="dev-subnav">
                    <a href="/admin/developer/index.php" class="dev-tab">Overview</a>
                    <a href="/admin/developer/api-registry.php" class="dev-tab">API Registry</a>
                    <a href="/admin/developer/api-health.php" class="dev-tab">API Probe Availability</a>
                    <a href="/admin/developer/webhooks.php" class="dev-tab">Webhook Events</a>
                    <a href="/admin/developer/queue.php" class="dev-tab">Queue / Jobs</a>
                    <a href="/admin/developer/routes.php" class="dev-tab">Route Map</a>
                    <a href="/admin/developer/migrations.php" class="dev-tab">Migrations</a>
                    <a href="/admin/developer/diagnostics.php" class="dev-tab active">Diagnostics</a>
                </div>

                <!-- KPI Ribbon -->
                <div class="dev-kpi-grid">
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>PHP Runtime</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2563EB" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        </div>
                        <div class="dev-kpi-value" style="font-size:1.4rem;"><?= htmlspecialchars($diag['php_version']) ?></div>
                        <div class="dev-kpi-sub"><?= htmlspecialchars($diag['server_os']) ?></div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Memory Profiler</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect><rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect><line x1="6" y1="6" x2="6.01" y2="6"></line><line x1="6" y1="18" x2="6.01" y2="18"></line></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:#15803D;"><?= htmlspecialchars($diag['memory_current']) ?></div>
                        <div class="dev-kpi-sub">Peak: <?= htmlspecialchars($diag['memory_peak']) ?> / Limit: <?= htmlspecialchars($diag['memory_limit']) ?></div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>DB Ping Latency</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:<?= $diag['database_latency_ms'] === null ? '#D97706' : '#15803D' ?>;"><?= $diag['database_latency_ms'] === null ? 'Unavailable' : (int)$diag['database_latency_ms'] . 'ms' ?></div>
                        <div class="dev-kpi-sub"><?= htmlspecialchars($diag['database_status']) ?></div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>OPcache Accelerator</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#D97706" stroke-width="2.2"><path d="M12 2v4"></path><path d="M12 18v4"></path></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:<?= $diag['opcache_enabled'] ? '#15803D' : '#D97706' ?>; font-size:1.35rem;">
                            <?= $diag['opcache_enabled'] ? 'ACTIVE' : 'OFFLINE' ?>
                        </div>
                        <div class="dev-kpi-sub">Bytecode Caching</div>
                    </div>
                </div>

                <!-- Two-Column Grid: Extensions & Sanitized Environment -->
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(360px, 1fr)); gap:24px; margin-bottom:24px;">
                    <!-- Extensions Checklist -->
                    <div class="dev-card" style="margin-bottom:0;">
                        <div class="dev-card-header">
                            <h2>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><polyline points="9 11 12 14 22 4"></polyline><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                                <span>Core PHP Extensions</span>
                            </h2>
                        </div>
                        <div class="dev-table-wrapper">
                            <table class="dev-table">
                                <thead>
                                    <tr>
                                        <th>Extension</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $roles = [
                                        'pdo_mysql' => 'Relational MySQL Database Driver',
                                        'curl' => 'HTTP Client & Payment Gateways',
                                        'mbstring' => 'Multibyte UTF-8 & Hinglish String Processor',
                                        'openssl' => 'TLS/SSL & Cryptographic HMAC Verification',
                                        'json' => 'JSON Parser & REST API Serialization',
                                        'gd' => 'Dynamic Image Watermarking & Resizing',
                                        'opcache' => 'Precompiled Bytecode Memory Execution',
                                        'zip' => 'Database Backup Zip Compression'
                                    ];
                                    foreach ($diag['extensions'] as $ext => $loaded):
                                    ?>
                                    <tr>
                                        <td><span class="dev-endpoint-code"><?= htmlspecialchars($ext) ?></span></td>
                                        <td style="font-size:0.78rem; color:#64748B;"><?= htmlspecialchars($roles[$ext] ?? 'Core Component') ?></td>
                                        <td>
                                            <?php if ($loaded): ?>
                                                <span class="dev-status dev-status-success">LOADED</span>
                                            <?php else: ?>
                                                <span class="dev-status dev-status-danger">MISSING</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Sanitized Environment Variables -->
                    <div class="dev-card" style="margin-bottom:0;">
                        <div class="dev-card-header">
                            <h2>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                                <span>Sanitized Configuration Variables</span>
                            </h2>
                            <span class="dev-status dev-status-info">Presence only; values hidden</span>
                        </div>
                        <div class="dev-terminal">
                            <div class="dev-terminal-header">
                                <div class="dev-terminal-dots">
                                    <div class="dev-terminal-dot dot-red"></div>
                                    <div class="dev-terminal-dot dot-yellow"></div>
                                    <div class="dev-terminal-dot dot-green"></div>
                                </div>
                                <span style="font-size:0.72rem; color:#94A3B8;">Environment Safe Dump</span>
                            </div>
                            <pre><?php
                            foreach ($diag['sanitized_env'] as $key => $val) {
                                echo htmlspecialchars("{$key} = {$val}\n");
                            }
                            ?></pre>
                        </div>
                    </div>
                </div>

                <!-- Developer API Keys Studio -->
                <div class="dev-card">
                    <div class="dev-card-header">
                        <h2>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                            <span>Developer API Key Registry</span>
                        </h2>
                        <button type="button" class="dt-btn-pale" disabled aria-disabled="true" title="API key creation is not implemented.">Creation unavailable</button>
                    </div>
                    <div class="dev-table-wrapper">
                        <table class="dev-table">
                            <thead>
                                <tr>
                                    <th>Key Prefix</th>
                                    <th>Name</th>
                                    <th>Stored Role &amp; Scopes</th>
                                    <th>Stored Rate Limit</th>
                                    <th>Recorded Last Use</th>
                                    <th>Registry State</th>
                                    <th style="text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (in_array($apiKeyRead['status'], ['unavailable', 'query_error'], true)): ?>
                                <tr>
                                    <td colspan="7" style="text-align:center; padding:30px; color:#64748B;">API key registry records are unavailable; no empty result is being assumed.</td>
                                </tr>
                                <?php elseif (empty($apiKeys)): ?>
                                <tr>
                                    <td colspan="7" style="text-align:center; padding:30px; color:#64748B;">No API key registry records were found.</td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($apiKeys as $k):
                                        $active = (int)($k['is_active'] ?? 1) === 1;
                                    ?>
                                    <tr id="key-row-<?= (int)$k['id'] ?>">
                                        <td>
                                            <span class="dev-endpoint-code" style="font-weight:700;"><?= htmlspecialchars($k['key_prefix']) ?>••••</span>
                                        </td>
                                        <td>
                                            <div style="font-weight:700; color:#111827;"><?= htmlspecialchars($k['name']) ?></div>
                                            <div style="font-size:0.75rem; color:#64748B;">Created <?= htmlspecialchars($k['created_at']) ?></div>
                                        </td>
                                        <td>
                                            <span class="dev-badge-gold" style="font-size:0.72rem;"><?= htmlspecialchars($k['role']) ?></span>
                                            <div style="font-size:0.72rem; color:#64748B; margin-top:2px;">
                                                <?= htmlspecialchars((string)($k['scopes_json'] ?? '[]')) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span style="font-family:monospace; font-size:0.8rem;"><?= $k['rate_limit_rpm'] ?> req/min</span>
                                        </td>
                                        <td>
                                            <span style="font-size:0.78rem; color:#64748B;"><?= htmlspecialchars($k['last_used_at'] ?? 'Not recorded') ?></span>
                                        </td>
                                        <td>
                                            <span class="dev-status <?= $active ? 'dev-status-info' : 'dev-status-danger' ?>">
                                                <?= $active ? 'Registered only' : 'Marked revoked' ?>
                                            </span>
                                        </td>
                                        <td style="text-align:right;">
                                            <?php if ($active): ?>
                                                <button type="button" class="dt-btn-pale" style="border-color:#DC2626; color:#DC2626; padding:4px 10px; font-size:0.75rem;" disabled aria-disabled="true" title="API key revocation is not implemented.">
                                                    Revocation unavailable
                                                </button>
                                            <?php else: ?>
                                                <span style="font-size:0.75rem; color:#64748B;">Revoked</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>



</body>
</html>
