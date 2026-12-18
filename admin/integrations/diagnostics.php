<?php
/**
 * admin/integrations/diagnostics.php — Safe Diagnostics & Connection Test Lab
 * Section 32 (Integrations Admin)
 * DT Brand's & Jai Hanuman Tex
 */

/* Require the admin guard before handling integration requests. */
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

$manager = IntegrationManager::getInstance($pdo);

$page_title = "Safe Diagnostics Lab";
$active_nav = "integrations";
$active_subnav = "diagnostics";

$allIntegrations = $manager->getAll();
$integrationStorageStatus = $manager->getIntegrationsReadStatus();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Safe Diagnostics Lab — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/integrations/integrations.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">Real connector diagnostics are not implemented. No DNS, TLS, credential, webhook, quota, or latency checks are being reported as successful.</div>
            <?php if ($integrationStorageStatus === 'demo'): ?>
            <div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">Demo integration records are sample data. No saved gateway configuration is being checked.</div>
            <?php elseif ($integrationStorageStatus === 'query_error'): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #B91C1C;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Integration records could not be read. Check that the integration migration is applied and the database user can read the table.</div>
            <?php elseif ($integrationStorageStatus === 'unavailable'): ?><div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #B91C1C;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">The integration database is unavailable. No saved gateway configurations can be confirmed.</div><?php elseif ($integrationStorageStatus === 'database' && $allIntegrations === []): ?>
            <div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">The integrations table is reachable but contains no provider records.</div>
            <?php endif; ?>
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:24px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:10px; margin:0;">
                        <span>Safe Diagnostics &amp; Health Lab</span>
                        <span class="adm-badge gold" style="font-size:0.72rem; font-weight:800;">PROBES UNAVAILABLE</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">
                        Connector-backed DNS, TLS, credential, webhook, quota, and latency checks are not implemented. The controls below report that limitation without running external requests.
                    </p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <a href="/admin/integrations/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:36px; font-size:12px; font-weight:700;">
                        &larr; All Integrations
                    </a>
                </div>
            </div>

            <!-- Diagnostics Accordion / Cards List -->
            <div style="display:flex; flex-direction:column; gap:16px;">
                <?php foreach ($allIntegrations as $itg): ?>
                    <?php
                        $slug = htmlspecialchars($itg['slug']);
                        $name = htmlspecialchars($itg['name']);
                        $cat = htmlspecialchars($itg['category']);
                        $latency = null;
                    ?>
                    <div style="background:#FFFFFF; border:1px solid #E2E8F0; border-radius:12px; padding:20px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
                            <div style="display:flex; align-items:center; gap:12px;">
                                <div class="itg-avatar" style="width:38px; height:38px;">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                                </div>
                                <div>
                                    <div style="font-size:1rem; font-weight:800; color:#111827;"><?php echo $name; ?></div>
                                    <div style="font-size:0.72rem; color:#8A681F; font-weight:700; text-transform:uppercase;"><?php echo $cat; ?> GATEWAY</div>
                                </div>
                            </div>
                            <div style="display:flex; align-items:center; gap:10px;">
                                <span style="font-size:0.78rem; font-weight:700; color:#64748B;">Live latency: unavailable</span>
                                <button type="button" class="dt-btn dt-btn-gold" style="height:32px; font-size:11px; padding:0 12px;" onclick="openDiagnosticsModal(<?php echo htmlspecialchars(json_encode((string)$slug, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)$name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
                                    <span>View probe availability</span>
                                </button>
                                <button type="button" class="dt-btn dt-btn-pale" style="height:32px; font-size:11px; padding:0 12px;" disabled title="No provider connector is implemented; no network probe can run.">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v4M12 16h.01"></path></svg>
                                    <span>Probe unavailable</span>
                                </button>
                            </div>
                        </div>

                        <div role="status" style="display:flex;align-items:center;gap:8px;background:#F8FAFC;padding:12px;border-radius:8px;border:1px solid #E2E8F0;color:#64748B;font-size:0.82rem;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v4M12 16h.01"></path></svg><span>Probe status: unavailable. Connector-backed checks have not run.</span></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Diagnostics Modal -->
            <div id="itgDiagnosticsModal" class="itg-modal-backdrop">
                <div class="itg-modal-box">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid #E2E8F0; padding-bottom:12px;">
                        <h3 id="itgDiagTitle" style="margin:0; font-size:1.1rem; font-weight:800; color:#111827;">Safe Diagnostics</h3>
                        <button type="button" aria-label="Close diagnostics" onclick="closeDiagnosticsModal()" style="background:none; border:none; cursor:pointer; color:#64748B; font-size:1.3rem;"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m18 6-12 12M6 6l12 12"></path></svg></button>
                    </div>
                    <div id="itgDiagResults"></div>
                    <div style="margin-top:20px; text-align:right;">
                        <button type="button" class="dt-btn dt-btn-dark" style="height:34px;" onclick="closeDiagnosticsModal()">Close</button>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
<script src="/admin/integrations/integrations.js?v=<?php echo time(); ?>"></script>
</body>
</html>
