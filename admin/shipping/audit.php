<?php
/* Require the admin guard before handling shipping requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * audit.php — Shipping Security & Logistics API Health Audit
 * Section 27: Shipping Admin Architecture & Logistics Suite
 * DT Brand's & Jai Hanuman Tex — Surat Logistics Depot
 */
require_once __DIR__ . '/../../src/Database.php';

use DTBrand\Database;

$page_title = "Shipping Security & Logistics API Health Audit";
$active_nav = "shipping";
$active_subnav = "audit";

$pdo = Database::getConnection();
$auditLogs = [];
$auditReadAvailable = false;

if ($pdo !== null && !Database::isMockMode()) {
    try {
        $hasTable = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_audit_logs'")->fetchColumn();
        if ($hasTable > 0) {
            $auditLogs = $pdo->query("SELECT * FROM `shipping_audit_logs` ORDER BY id DESC LIMIT 50")->fetchAll(\PDO::FETCH_ASSOC);
            $auditReadAvailable = true;
        }
    } catch (\Throwable $e) {
        error_log('Shipping audit page read failed: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shipping Security &amp; Logistics Audit — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        .dt-check-card {
            background: #FFFFFF;
            border: 1.5px solid #EAE5D9;
            border-radius: 10px;
            padding: 14px 16px;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            transition: all 0.2s ease;
        }
        .dt-check-card:hover {
            border-color: #D4AF37;
            box-shadow: 0 4px 12px rgba(184,134,11,0.08);
        }
        .dt-check-icon {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background: #DCFCE7;
            color: #15803D;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 2px;
        }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0;">
                        <span>Shipping Security &amp; Logistics Health Audit</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">Status</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Saved shipping audit events and the current carrier integration state.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/shipping/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>All Shipments</span>
                    </a>
                    <a href="/admin/shipping/methods.php" class="dt-btn dt-btn-gold" style="text-decoration:none; height:32px; font-size:12px; font-weight:800; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                        <span>Courier Partners</span>
                    </a>
                </div>
            </div>

            <!-- Current integration status based on implemented workflows -->
            <div class="adm-card" style="margin-bottom:18px;">
                <div class="adm-card-head"><h3 class="adm-card-title">Shipping Integration Status</h3></div>
                <div style="padding:16px 18px; display:grid; gap:10px; color:#334155; font-size:12px;">
                    <div><strong>Outbound carrier API:</strong> Not implemented. Carrier booking and carrier label creation are unavailable here.</div>
                    <div><strong>Tracking:</strong> Shows saved order status history. It does not query carrier scan feeds; configured inbound webhooks may update saved status.</div>
                    <div><strong>Shipping documents:</strong> The app prepares an internal address sheet. Carrier labels and barcodes must come from the carrier.</div>
                    <div><strong>Audit storage:</strong> <?= $auditReadAvailable ? 'Database table is available.' : 'Database table is unavailable; audit events cannot be read.' ?></div>
                </div>
            </div>

            <!-- Shipping Audit Log Table -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span>Logistics Audit Ledger Events</span></h3>
                    <span class="adm-badge gold"><?= $auditReadAvailable ? count($auditLogs) . ' saved events' : 'Audit data unavailable' ?></span>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Timestamp</th>
                                <th>Event Type</th>
                                <th>Carrier / AWB</th>
                                <th>Admin User &amp; IP</th>
                                <th>Event Details</th>
                                <th style="text-align:right;">HTTP Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$auditReadAvailable || $auditLogs === []): ?>
                                <tr><td colspan="6" style="padding:18px; text-align:center; color:#64748B;">
                                    <?= $auditReadAvailable ? 'No shipping audit events have been recorded.' : 'Shipping audit storage is unavailable; event data could not be loaded.' ?>
                                </td></tr>
                            <?php endif; ?>
                            <?php foreach ($auditLogs as $log): ?>
                                <?php
                                $evt = $log['event_type'] ?? 'GENERAL';
                                $badgeClass = ($evt === 'CARRIER_TEST' || $evt === 'RATE_UPDATE') ? 'success' : ($evt === 'EXCEPTION_RESOLVE' ? 'warning' : 'gold');
                                ?>
                                <tr>
                                    <td style="font-size:11.5px; color:#64748B; font-weight:600; white-space:nowrap;">
                                        <?= htmlspecialchars((string)($log['created_at'] ?? 'Not recorded'), ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                        <span class="adm-badge <?= $badgeClass ?>" style="font-size:10.5px; font-weight:800;">
                                            <?= htmlspecialchars($evt) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($log['carrier'])): ?>
                                            <div style="font-weight:700; color:#181512; font-size:12px;"><?= htmlspecialchars($log['carrier']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($log['awb_number'])): ?>
                                            <code style="font-size:10.5px; background:#FAF5E8; color:#8A681F; padding:1px 4px; border-radius:3px; border:1px solid #D4AF37;"><?= htmlspecialchars($log['awb_number']) ?></code>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-weight:700; color:#111827; font-size:12px;"><?= htmlspecialchars((string)($log['admin_user'] ?? 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></div>
                                        <div style="font-size:10.5px; color:#64748B;"><?= htmlspecialchars((string)($log['ip_address'] ?? 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td style="font-size:12px; color:#374151; max-width:320px;">
                                        <?= htmlspecialchars($log['details'] ?? '') ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <span class="adm-badge success" style="font-weight:800; font-size:11px;">
                                            HTTP <?= isset($log['status_code']) && is_numeric($log['status_code']) ? (int)$log['status_code'] : 'Not recorded' ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
