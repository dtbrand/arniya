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
 * admin/developer/migrations.php — Schema Version Ledger & Migration Status
 * DT Brand's & Jai Hanuman Tex — Section 37
 */

require_once __DIR__ . '/../../src/DeveloperManager.php';

use DTBrand\DeveloperManager;

$dev = DeveloperManager::getInstance();
$migStatus = $dev->getMigrationStatus();
$migrations = $dev->getMigrations();

$ledgerReadStatus = (string)($migStatus['read_status'] ?? 'unknown');
$ledgerAvailable = ($migStatus['available'] ?? false) === true;
$totalMigrations = (int)($migStatus['total_canonical'] ?? count($migrations));
$appliedCount = $ledgerAvailable && is_numeric($migStatus['applied_count'] ?? null) ? (int)$migStatus['applied_count'] : null;
$pendingCount = $ledgerAvailable && is_numeric($migStatus['pending_count'] ?? null) ? (int)$migStatus['pending_count'] : null;
$orphanedCount = $ledgerAvailable && is_numeric($migStatus['orphaned_count'] ?? null) ? (int)$migStatus['orphaned_count'] : null;
$ledgerStatusLabel = match ($ledgerReadStatus) {
    'database' => 'Database ledger read',
    'demo' => 'Demo mode',
    'query_error' => 'Ledger read failed',
    'unavailable' => 'Ledger unavailable',
    default => 'Status unknown',
};

$active_nav = 'developer';
$active_subnav = 'migrations';
$page_title = 'Schema Migration Status — DT Brand\'s Developer Studio';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
    <title><?= htmlspecialchars($page_title) ?></title>
    <meta name="description" content="DT Brand's Database Migration Status — checked-in migration files, file checksums, and database ledger state.">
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
            <?php if (!$ledgerAvailable): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D97706;border-radius:10px;background:#FFFBEB;color:#92400E;font-weight:600;">
                <?php if ($ledgerReadStatus === 'demo'): ?>Demo mode: migration files are listed, but database application status is unknown.
                <?php elseif ($ledgerReadStatus === 'query_error'): ?>The database migration ledger could not be read. Applied and pending totals are unavailable.
                <?php else: ?>The database migration ledger is unavailable. Applied and pending totals are unavailable.<?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="dev-container">
                <!-- Page Header -->
                <div class="dev-header">
                    <div class="dev-header-titles">
                        <h1>
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <ellipse cx="12" cy="5" rx="9" ry="3"></ellipse>
                                <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path>
                                <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path>
                            </svg>
                            <span>Schema Version &amp; Migration Ledger</span>
                            <span class="dev-badge-gold"><?= htmlspecialchars($ledgerStatusLabel) ?></span>
                        </h1>
                        <p>Read-only comparison of checked-in SQL migration files with recorded database history. File SHA-256 values are shown; this page does not run migrations.</p>
                    </div>
                    <div style="display:flex; gap:10px;">
                        <a href="/admin/system/migrations.php" class="dt-btn-gold">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2v4"></path><path d="M12 18v4"></path><path d="M4.93 4.93l2.83 2.83"></path><path d="M16.24 16.24l2.83 2.83"></path></svg>
                            System Migration Governance
                        </a>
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
                    <a href="/admin/developer/migrations.php" class="dev-tab active">Migrations (<?= $totalMigrations ?>)</a>
                    <a href="/admin/developer/diagnostics.php" class="dev-tab">Diagnostics</a>
                </div>

                <!-- KPI Ribbon -->
                <div class="dev-kpi-grid">
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Total Migrations</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><ellipse cx="12" cy="5" rx="9" ry="3"></ellipse><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path></svg>
                        </div>
                        <div class="dev-kpi-value"><?= $totalMigrations ?></div>
                        <div class="dev-kpi-sub">database/migrations/*.sql files</div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Applied Migrations</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:#15803D;"><?= $appliedCount === null ? 'Unavailable' : $appliedCount ?></div>
                        <div class="dev-kpi-sub"><?= $ledgerAvailable ? 'Recorded in the database ledger' : 'Database ledger status is unavailable' ?></div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Pending Migrations</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#D97706" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><path d="M12 8v4"></path><path d="M12 16h.01"></path></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:#D97706;"><?= $pendingCount === null ? 'Unavailable' : $pendingCount ?></div>
                        <div class="dev-kpi-sub">Checked-in files absent from the ledger</div>
                    </div>
                    <div class="dev-kpi-card">
                        <div class="dev-kpi-label">
                            <span>Orphaned Ledger Rows</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#DC2626" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                        </div>
                        <div class="dev-kpi-value" style="color:#DC2626;"><?= $orphanedCount === null ? 'Unavailable' : $orphanedCount ?></div>
                        <div class="dev-kpi-sub">Database rows without a matching SQL file</div>
                    </div>
                </div>

                <!-- Migrations Table -->
                <div class="dev-card">
                    <div class="dev-card-header">
                        <h2>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><ellipse cx="12" cy="5" rx="9" ry="3"></ellipse><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path></svg>
                            <span>Migration File &amp; Ledger Comparison</span>
                        </h2>
                    </div>
                    <div class="dev-table-wrapper">
                        <table class="dev-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Migration File</th>
                                    <th>Description</th>
                                    <th>Status</th>
                                    <th>File SHA-256</th>
                                    <th>Execution Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($migrations === []): ?>
                                <tr><td colspan="6" style="text-align:center;padding:28px;color:#64748B;">No migration files are available in this workspace.</td></tr>
                                <?php else: foreach ($migrations as $idx => $m):
                                    $migrationState = (string)($m['status'] ?? 'unknown');
                                    $statusClass = match ($migrationState) {
                                        'applied' => 'dev-status-success',
                                        'pending' => 'dev-status-warning',
                                        'orphaned' => 'dev-status-danger',
                                        default => 'dev-status-info',
                                    };
                                    $checksum = trim((string)($m['checksum'] ?? ''));
                                    $executedAt = trim((string)($m['executed_at'] ?? ''));
                                ?>
                                <tr>
                                    <td><?= (int)$idx + 1 ?></td>
                                    <td>
                                        <div class="dev-endpoint-code" style="font-weight:700;"><?= htmlspecialchars((string)($m['file'] ?? '')) ?></div>
                                    </td>
                                    <td>
                                        <span style="font-size:0.84rem; font-weight:600; color:#1F2937;">
                                            <?= htmlspecialchars((string)($m['description'] ?? 'Schema migration')) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="dev-status <?= $statusClass ?>">
                                            <?= htmlspecialchars($migrationState) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($checksum === ''): ?>
                                            <span style="font-family:monospace; font-size:0.75rem; color:#64748B;">Unavailable</span>
                                        <?php else: ?>
                                            <code title="<?= htmlspecialchars($checksum) ?>" style="font-size:0.75rem; color:#64748B;">
                                                <?= htmlspecialchars(substr($checksum, 0, 12) . '…') ?>
                                            </code>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="font-size:0.78rem; color:#64748B;">
                                            <?= htmlspecialchars($executedAt !== '' ? $executedAt : '—') ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; endif; ?>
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
</body>
</html>
