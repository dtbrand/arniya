<?php
/**
 * Webhook configuration directory.
 * This page reports stored callback URLs and integration log entries; it does
 * not claim that a remote provider is currently delivering signed webhooks.
 */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

require_once __DIR__ . '/../../src/Database.php';
$pdo = \DTBrand\Database::getConnection();

require_once __DIR__ . '/../../src/IntegrationManager.php';
use DT\Services\IntegrationManager;
use DTBrand\Database;

$manager = IntegrationManager::getInstance($pdo);
$integrations = $manager->getAll();
$integrationReadStatus = $manager->getIntegrationsReadStatus();
$webhookRows = array_values(array_filter($integrations, static function ($row) {
    return trim((string)($row['webhook_url'] ?? '')) !== '';
}));
$recentLogs = $manager->getLogs(null, null, 10);
$logsReadStatus = $manager->getLogsReadStatus();
$demoMode = $integrationReadStatus === 'demo';
$page_title = 'Webhook Configuration';
$active_nav = 'integrations';
$active_subnav = 'webhooks';
$e = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Webhook Configuration — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= (int)(@filemtime(__DIR__ . '/../assets/css/admin.css') ?: 1) ?>">
    <link rel="stylesheet" href="/admin/integrations/integrations.css?v=<?= (int)(@filemtime(__DIR__ . '/integrations.css') ?: 1) ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex;align-items:center;gap:9px;">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                        <span>Webhook Configuration</span>
                    </h1>
                    <p class="adm-page-subtitle">Callback URLs and integration records saved in the integrations table. Provider delivery and signature health are not verified on this page.</p>
                </div>
                <a href="/admin/integrations/" class="dt-btn dt-btn-pale" style="display:inline-flex;align-items:center;gap:6px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                    All Integrations
                </a>
            </div>

            <?php if ($demoMode): ?>
            <div role="status" class="adm-alert" style="margin:0 0 16px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">Demo integration records are shown. Callback values and log rows below are examples, not live configuration or provider receipts.</div>
            <?php elseif ($integrationReadStatus === 'query_error'): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 16px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Integration records could not be read. Check that the integrations migration is applied and the database user can read the table.</div>
            <?php elseif ($integrationReadStatus === 'unavailable'): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 16px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">The integration database is unavailable. Live callback configuration cannot be displayed.</div>
            <?php endif; ?>

            <div role="note" class="adm-alert" style="margin:0 0 20px;padding:12px 16px;border:1px solid #BFDBFE;border-radius:10px;background:#EFF6FF;color:#1E3A8A;">
                A saved URL does not confirm that its endpoint exists, has a valid signing secret, or has received an event. Connector-backed webhook probes are unavailable; no test ping is sent here.
            </div>

            <section class="adm-card" style="margin-bottom:20px;">
                <div class="adm-card-head"><h2 class="adm-card-title" style="display:flex;align-items:center;gap:8px;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                    Saved Callback URLs
                </h2></div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead><tr><th>Integration</th><th>Callback URL</th><th>Saved Integration Status</th><th>Verification</th></tr></thead>
                        <tbody>
                        <?php if (!$webhookRows): ?>
                            <tr><td colspan="4" style="text-align:center;padding:24px;color:#64748B;">
                                <?php if (in_array($integrationReadStatus, ['query_error', 'unavailable'], true)): ?>Callback records are unavailable because the integration table could not be read.
                                <?php elseif ($integrationReadStatus === 'demo'): ?>Example callback records are not configured in live storage.
                                <?php else: ?>No callback URLs are saved.
                                <?php endif; ?>
                            </td></tr>
                        <?php else: foreach ($webhookRows as $row): ?>
                            <tr>
                                <td><strong><?= $e($row['name'] ?? $row['slug'] ?? 'Integration') ?></strong><div style="font-size:.75rem;color:#64748B;"><?= $e($row['slug'] ?? '') ?></div></td>
                                <td><code style="overflow-wrap:anywhere;"><?= $e($row['webhook_url']) ?></code></td>
                                <td><?= $e($row['webhook_status'] ?? $row['status'] ?? 'unknown') ?></td>
                                <td><span class="dt-badge info">Not probed</span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="adm-card">
                <div class="adm-card-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
                    <h2 class="adm-card-title" style="display:flex;align-items:center;gap:8px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        Recent Integration Log Records
                    </h2>
                    <a href="/admin/integrations/logs.php" class="dt-btn dt-btn-pale" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        View Integration Logs
                    </a>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead><tr><th>Timestamp</th><th>Integration</th><th>Action</th><th>Recorded Status</th><th>HTTP Status</th></tr></thead>
                        <tbody>
                        <?php if (!$recentLogs): ?>
                            <tr><td colspan="5" style="text-align:center;padding:24px;color:#64748B;">
                                <?php if ($logsReadStatus === 'demo'): ?>Example log rows are shown because live log storage is not connected.
                                <?php elseif (in_array($logsReadStatus, ['query_error', 'unavailable'], true)): ?>Integration logs could not be read from the database.
                                <?php else: ?>No integration log records are saved.
                                <?php endif; ?>
                            </td></tr>
                        <?php else: foreach ($recentLogs as $log): ?>
                            <tr>
                <td><?= $e($log['created_at'] ?? '—') ?></td>
                                <td><?= $e($log['integration_slug'] ?? 'unknown') ?></td>
                                <td><?= $e($log['action'] ?? 'unknown') ?></td>
                                <td><?= $e($log['status'] ?? 'unknown') ?></td>
                                <td><?= isset($log['http_status']) && $log['http_status'] !== null ? (int)$log['http_status'] : '—' ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
</body>
</html>
