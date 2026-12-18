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
 * admin/developer/routes.php — Curated Route File Inventory
 * DT Brand's & Jai Hanuman Tex — Section 37
 */

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/DeveloperManager.php';

use DTBrand\Database;
use DTBrand\DeveloperManager;

$dev = DeveloperManager::getInstance();
$routes = $dev->getRouteMap();

$totalRoutes = count($routes);
$verifiedCount = count(array_filter($routes, fn($r) => ($r['file_exists'] ?? false) === true));
$missingCount = $totalRoutes - $verifiedCount;

$active_nav = 'developer';
$active_subnav = 'routes';
$page_title = 'Curated Route File Inventory — DT Brand\'s Developer Studio';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
    <title><?= htmlspecialchars($page_title) ?></title>
    <meta name="description" content="Curated route file list with filesystem existence checks. HTTP resolution, authorization, and orphan discovery are not probed.">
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

            <div class="dev-container">
                <!-- Page Header -->
                <div class="dev-header">
                    <div class="dev-header-titles">
                        <h1>
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>
                            </svg>
                            <span>Curated Route File Inventory</span>
                            <span class="dev-badge-gold">Filesystem check only</span>
                        </h1>
                        <p>This curated list checks whether the listed target files exist. It does not test HTTP routing, authentication, links, or discover unlisted/orphaned routes.</p>
                    </div>
                </div>

                <!-- Subnav Tabs -->
                <div class="dev-subnav">
                    <a href="/admin/developer/index.php" class="dev-tab">Overview</a>
                    <a href="/admin/developer/api-registry.php" class="dev-tab">API Registry</a>
                    <a href="/admin/developer/api-health.php" class="dev-tab">API Health &amp; Latency</a>
                    <a href="/admin/developer/webhooks.php" class="dev-tab">Webhook Events</a>
                    <a href="/admin/developer/queue.php" class="dev-tab">Queue / Jobs</a>
                    <a href="/admin/developer/routes.php" class="dev-tab active">Route Map (<?= $totalRoutes ?>)</a>
                    <a href="/admin/developer/migrations.php" class="dev-tab">Migrations</a>
                    <a href="/admin/developer/diagnostics.php" class="dev-tab">Diagnostics</a>
                </div>

                <!-- KPI Ribbon -->
                <div class="dev-kpi-grid">
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Catalogued Route Entries</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        </div>
                        <div class="dev-kpi-value"><?= $totalRoutes ?></div>
                        <div class="dev-kpi-sub">Admin, API, &amp; Storefront modules</div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Target Files Found</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:#15803D;"><?= $verifiedCount ?></div>
                        <div class="dev-kpi-sub">Physical file exists on disk</div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Target Files Missing</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#DC2626" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:<?= $missingCount > 0 ? '#DC2626' : '#15803D' ?>;"><?= $missingCount ?></div>
                        <div class="dev-kpi-sub">Listed files only; orphan discovery is not performed</div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Authorization Audit</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2563EB" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:#D97706; font-size:1.4rem;">Not checked</div>
                        <div class="dev-kpi-sub">File presence does not verify access control</div>
                    </div>
                </div>

                <!-- Search -->
                <div class="dev-card" style="padding:16px 20px; margin-bottom:20px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                        <div style="flex:1; min-width:280px; max-width:480px; position:relative;">
                            <input type="text" id="routeSearchInput" class="dev-input" placeholder="Search routes by URI, module, handler, or description..." style="padding-left:36px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2.2" style="position:absolute; left:12px; top:50%; transform:translateY(-50%);">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </div>
                        <div style="font-size:0.8rem; color:#64748B;">
                            Showing <?= $totalRoutes ?> routes
                        </div>
                    </div>
                </div>

                <!-- Route Map Table -->
                <div class="dev-card">
                    <div class="dev-table-wrapper">
                        <table class="dev-table" id="routeMapTable">
                            <thead>
                                <tr>
                                    <th>Route Path</th>
                                    <th>Method</th>
                                    <th>Module</th>
                                    <th>Permission Guard</th>
                                    <th>View / Controller</th>
                                    <th>Integrity Status</th>
                                    <th style="text-align:right;">Quick View</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($routes as $r):
                                    $exists = $r['file_exists'] ?? false;
                                    $routeToOpen = is_string($r['route'] ?? null) ? trim($r['route']) : '';
                                    $routeParts = $routeToOpen !== '' ? parse_url($routeToOpen) : false;
                                    $routeCanOpen = str_starts_with($routeToOpen, '/') && !str_starts_with($routeToOpen, '//')
                                        && !preg_match('/[\x00-\x20\x7F\\\\]/', $routeToOpen)
                                        && is_array($routeParts) && !isset($routeParts['scheme']) && !isset($routeParts['host'])
                                        && !isset($routeParts['user']) && !isset($routeParts['pass'])
                                        && !preg_match('#(?:^|/)\.\.(?:/|$)#', (string)($routeParts['path'] ?? ''));
                                ?>
                                <tr>
                                    <td>
                                        <div class="dev-endpoint-code" style="font-weight:700;"><?= htmlspecialchars($r['route']) ?></div>
                                        <div style="font-size:0.75rem; color:#64748B; margin-top:4px;"><?= htmlspecialchars($r['desc']) ?></div>
                                    </td>
                                    <td>
                                        <span class="dev-method dev-method-get"><?= htmlspecialchars($r['method']) ?></span>
                                    </td>
                                    <td>
                                        <span class="dev-badge-gold" style="font-size:0.72rem;"><?= htmlspecialchars($r['module']) ?></span>
                                    </td>
                                    <td>
                                        <span style="font-weight:600; font-size:0.8rem; color:#1F2937;">
                                            <?= htmlspecialchars($r['auth']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span style="font-family:monospace; font-size:0.78rem; color:#4B5563;">
                                            <?= htmlspecialchars($r['view']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($exists): ?>
                                            <span class="dev-status dev-status-success">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                File exists
                                            </span>
                                        <?php else: ?>
                                            <span class="dev-status dev-status-danger">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                                                Missing File
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <?php if ($routeCanOpen): ?><a href="<?= htmlspecialchars($routeToOpen, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="dt-btn-pale" style="font-size:0.75rem;">
                                            Visit Route
                                        </a><?php else: ?><span class="adm-badge warning">Unsafe route target</span><?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/developer/developer.js?v=<?= time() ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    DevStudio.setupFilter('routeSearchInput', 'routeMapTable');
});
</script>
</body>
</html>
