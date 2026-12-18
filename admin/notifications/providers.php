<?php
/**
 * admin/notifications/providers.php — Gateway Providers Health Monitor & Security Vault
 * Section 31 (Notification Admin)
 * DT Brand's & Jai Hanuman Tex
 */

/* Require the admin guard before handling notification settings or records. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/NotificationManager.php';

use DTBrand\Database;
use DTBrand\NotificationManager;

$page_title = "Notification Provider Configuration";
$active_nav = "notifications";
$active_subnav = "providers";

// Section 31 Mandate: Secrets are NEVER displayed (masked at model layer)
$providers = NotificationManager::getProviders();
$providersDataStatus = NotificationManager::getLastProvidersDataStatus();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gateway Providers Health Monitor — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/notifications/notifications.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <?php if (\DTBrand\Database::isMockMode()): ?>
            <div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">Demo mode: sample notification records are shown. Provider checks and delivery actions do not contact providers, and template changes are unavailable until the database is connected.</div>
            <?php endif; ?>
            <?php if (in_array($providersDataStatus, ['unavailable', 'query_error'], true)): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Provider configuration data could not be read. This does not confirm that no provider records exist.</div>
            <?php endif; ?>

            <!-- Page Header -->
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:10px; margin:0;">
                        <span>Notification Provider Configuration</span>
                        <span class="adm-badge gold" style="font-size:0.7rem; font-weight:800;"><?= in_array($providersDataStatus, ['unavailable', 'query_error'], true) ? 'N/A' : count($providers) ?> PROVIDER RECORDS</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">
                        Saved provider records and masked settings. Provider delivery and live health checks are not implemented.
                    </p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <a href="/admin/notifications/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:34px; font-size:12px; font-weight:700;">&larr; Hub</a>
                    <a href="/admin/notifications/logs.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:34px; font-size:12px; font-weight:700;">Delivery Ledger</a>
                </div>
            </div>

            <!-- Zero Plaintext Secrets Security Guarantee Banner -->
            <div class="adm-card" style="margin-bottom:20px; padding:16px 20px; border-left:4px solid #15803D; background:#F7FEE7;">
                <div style="display:flex; align-items:flex-start; gap:12px;">
                    <div style="width:36px; height:36px; border-radius:8px; background:#DCFCE7; color:#15803D; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    </div>
                    <div>
                        <strong style="font-size:0.95rem; color:#713F12; display:block;">Secret Display Protection</strong>
                        <p style="margin:2px 0 0 0; font-size:0.8rem; color:#166534; line-height:1.45;">
                            Secret values are masked in this view (<span class="dt-secret-pill">••••••••••••••••</span>). Encryption at rest and production secret sourcing have not been verified.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Provider Cards Grid -->
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(340px, 1fr)); gap:18px;">
                <?php if (empty($providers)): ?>
                    <div class="adm-card" style="grid-column:1/-1;text-align:center;padding:24px;color:#64748B;">
                        <?= in_array($providersDataStatus, ['unavailable', 'query_error'], true) ? 'Provider records are unavailable.' : 'No provider configuration records are available.' ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($providers as $p): ?>
                    <?php
                        $cfg = json_decode($p['config_json'] ?? '{}', true) ?: [];
                        $borderCol = match($p['channel']) {
                            'whatsapp' => '#15803D',
                            'email' => '#1D4ED8',
                            'sms' => '#8A681F',
                            default => '#9333EA'
                        };
                    ?>
                    <div class="adm-card" style="margin-bottom:0; border:1.5px solid #EAE5D9; border-top:4px solid <?= $borderCol ?>; display:flex; flex-direction:column; justify-content:space-between;">
                        <div>
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                                <div>
                                    <h3 style="margin:0 0 2px 0; font-size:1rem; font-weight:800; color:#111827;">
                                        <?= htmlspecialchars($p['display_name']) ?>
                                    </h3>
                                    <code style="font-size:0.75rem; color:#64748B;">key: <?= htmlspecialchars($p['provider_key']) ?></code>
                                </div>
                                <span class="dt-status-badge <?= Database::isMockMode() ? 'demo' : 'pending' ?>">
                                    <?= Database::isMockMode() ? 'Demo only' : 'Stored status: ' . htmlspecialchars((string)($p['status'] ?? 'unknown')) . ' · unverified' ?>
                                </span>
                            </div>

                            <!-- Provider Parameters & Masked Secrets Table -->
                            <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:12px; margin-bottom:14px;">
                                <span style="font-size:0.7rem; font-weight:800; color:#64748B; text-transform:uppercase; display:block; margin-bottom:6px;">Parameters &amp; Security Vault:</span>
                                <table style="width:100%; font-size:0.78rem; border-collapse:collapse;">
                                    <?php foreach ($cfg as $k => $v): ?>
                                        <?php $providerConfigValue = is_scalar($v) || $v === null ? (string)$v : (json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[unavailable]'); ?>
                                        <tr style="border-bottom:1px solid #EDF2F7;">
                                            <td style="padding:4px 0; color:#64748B; font-weight:600;"><?= htmlspecialchars($k) ?></td>
                                            <td style="padding:4px 0; text-align:right;">
                                                <?php if (str_contains($providerConfigValue, '••••')): ?>
                                                    <span class="dt-secret-pill"><?= htmlspecialchars($providerConfigValue) ?></span>
                                                <?php else: ?>
                                                    <code style="background:#FFFFFF; padding:2px 6px; border-radius:4px; border:1px solid #CBD5E1; color:#1E293B; font-weight:700;"><?= htmlspecialchars($providerConfigValue) ?></code>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </table>
                            </div>

                            <!-- Health Metrics -->
                            <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.78rem; color:#64748B; margin-bottom:14px;">
                                <div>
                                    Last recorded latency: <strong id="latency-<?= htmlspecialchars($p['provider_key']) ?>" style="color:<?= $borderCol ?>;"><?= isset($p['latency_ms']) && $p['latency_ms'] !== '' ? (int)$p['latency_ms'] . 'ms' : 'Not recorded' ?></strong>
                                </div>
                                <div>
                                    Last recorded health check: <span style="color:#111827; font-weight:600;"><?php $providerHealthTimestamp = !empty($p['last_health_check']) ? strtotime((string)$p['last_health_check']) : false; ?><?= $providerHealthTimestamp === false ? 'Not recorded' : htmlspecialchars(date('d M Y H:i:s', $providerHealthTimestamp)) ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Action Button -->
                        <div style="border-top:1px solid #EAE5D9; padding-top:12px; display:flex; justify-content:flex-end;">
                            <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" style="display:inline-flex; align-items:center; gap:6px;" disabled title="Provider health checks are not implemented">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                                <span>Health check unavailable</span>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
<script src="/admin/notifications/notifications.js?v=<?php echo time(); ?>"></script>
</body>
</html>
