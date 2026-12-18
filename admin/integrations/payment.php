<?php
/**
 * admin/integrations/payment.php — Payment Gateways Integration Console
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

$page_title = "Payment Gateways Integration";
$active_nav = "integrations";
$active_subnav = "payment";

$paymentGateways = $manager->getAll('payment');
$integrationStorageStatus = $manager->getIntegrationsReadStatus();
$canEditIntegrationRecords = $integrationStorageStatus === 'database';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Gateways — DT Brand's Admin</title>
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
            <?php if ($integrationStorageStatus === 'demo'): ?><div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">Demo mode: integration records are sample data. Saved changes are disabled; provider status and live probes are not verified.</div><?php elseif ($integrationStorageStatus === 'query_error'): ?><div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #B91C1C;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Integration records could not be read. Check the integrations migration and database permissions. Editing is disabled.</div><?php elseif ($integrationStorageStatus === 'unavailable'): ?><div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #B91C1C;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">The integration database is unavailable. Saved payment gateways cannot be confirmed.</div><?php elseif ($integrationStorageStatus === 'database' && $paymentGateways === []): ?><div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">No payment integration records are saved in the connected database.</div><?php endif; ?>
            
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:24px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:10px; margin:0;">
                        <span>Payment Gateways &amp; UPI Rails</span>
                        <span class="adm-badge gold" style="font-size:0.72rem; font-weight:800;">CONFIGURATION</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">
                        Saved payment integration settings and checkout UPI details. Provider connectivity and webhook delivery require separate connector checks.
                    </p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <a href="/admin/integrations/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:36px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>All Integrations</span>
                    </a>
                </div>
            </div>

            <!-- UPI Static Protocol Info Card -->
            <div style="background:#FAF5E8; border:1px solid #D4AF37; border-radius:12px; padding:18px 20px; margin-bottom:24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
                <div>
                    <div style="font-size:0.95rem; font-weight:800; color:#705114; display:flex; align-items:center; gap:8px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                        <span>UPI Payment Details Used at Checkout</span>
                    </div>
                    <div style="font-size:0.8rem; color:#5A4210; margin-top:4px;">
                        Primary VPA: <strong>917046363528@okaxis</strong> | Secondary VPA: <strong>dtbrands@icici</strong> | MCC: <strong>5691</strong>
                    </div>
                </div>
                <div style="display:flex; align-items:center; gap:10px;">
                    <span class="itg-status-badge inactive">Gateway fees depend on provider terms</span>
                </div>
            </div>

            <!-- Gateways List -->
            <div class="itg-cards-grid">
                <?php foreach ($paymentGateways as $item): ?>
                    <?php
                        $slug = htmlspecialchars($item['slug']);
                        $name = htmlspecialchars($item['name']);
                        $desc = 'Saved integration record. Provider connectivity and payment completion have not been checked here.';
                        $isEnabled = !empty($item['is_enabled']);
                        $latency = null;
                        $lastReq = 'Unavailable';
                        $reqStatus = 'Unavailable';
                        $hasWebhook = !empty($item['webhook_url']);
                    ?>
                    <div class="itg-card" id="card-<?php echo $slug; ?>">
                        <div>
                            <div class="itg-card-header">
                                <div class="itg-card-brand">
                                    <div class="itg-avatar">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                                    </div>
                                    <div>
                                        <div class="itg-card-cat">PAYMENT GATEWAY</div>
                                        <div class="itg-card-title"><?php echo $name; ?></div>
                                    </div>
                                </div>
                                <div id="badge-<?php echo $slug; ?>" class="itg-status-badge <?php echo $isEnabled ? 'active' : 'inactive'; ?>">
                                    <?php if ($isEnabled): ?>
                                        <span class="itg-pulse-dot"></span> Enabled in configuration
                                    <?php else: ?>
                                        Inactive
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="itg-card-desc"><?php echo $desc; ?></div>

                            <div class="itg-metrics-row">
                                <div class="itg-metric-item">
                                    <span class="itg-metric-label">Connector latency</span>
                                    <span class="itg-metric-val latency" id="latency-<?php echo $slug; ?>">Unavailable</span>
                                </div>
                                <div class="itg-metric-item">
                                    <span class="itg-metric-label">Last probe</span>
                                    <span class="itg-metric-val"><?php echo $lastReq; ?></span>
                                </div>
                                <div class="itg-metric-item">
                                    <span class="itg-metric-label">Webhook URL</span>
                                    <span class="itg-metric-val"><?php echo $hasWebhook ? 'Configured' : 'Not configured'; ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="itg-card-actions">
                            <div style="display:flex; align-items:center; gap:8px;">
                                <label class="itg-switch">
                                    <input type="checkbox" <?php echo $isEnabled ? 'checked' : ''; ?> <?php echo $canEditIntegrationRecords ? '' : 'disabled'; ?> onchange="toggleIntegration(<?php echo htmlspecialchars(json_encode((string)$slug, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, this.checked, this)">
                                    <span class="itg-slider"></span>
                                </label>
                                <button type="button" class="dt-btn dt-btn-pale" style="height:32px; font-size:11px; padding:0 12px;" disabled title="No provider connector is implemented; no network probe can run.">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v4M12 16h.01"></path></svg>
                                    <span>Probe unavailable</span>
                                </button>
                            </div>

                            <div style="display:flex; align-items:center; gap:6px;">
                                <button type="button" class="dt-btn dt-btn-pale" style="height:32px; font-size:11px; padding:0 10px; display:inline-flex; align-items:center; gap:5px;" onclick="openDiagnosticsModal(<?php echo htmlspecialchars(json_encode((string)$slug, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)$name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
                                    <span>Diagnostics</span>
                                </button>
                                <button type="button" class="dt-btn dt-btn-dark" style="height:32px; font-size:11px; padding:0 10px; display:inline-flex; align-items:center; gap:5px;" <?php echo $canEditIntegrationRecords ? '' : 'disabled title="Read-only until integration storage is available."'; ?> onclick="openConfigModal(<?php echo htmlspecialchars(json_encode((string)$slug, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)$name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                    <span>Masked Keys</span>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Diagnostics Modal -->
            <div id="itgDiagnosticsModal" class="itg-modal-backdrop">
                <div class="itg-modal-box">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid #E2E8F0; padding-bottom:12px;">
                        <h3 id="itgDiagTitle" style="margin:0; font-size:1.1rem; font-weight:800;">Safe Diagnostics</h3>
                        <button type="button" onclick="closeDiagnosticsModal()" style="background:none; border:none; cursor:pointer; font-size:1.3rem;">&times;</button>
                    </div>
                    <div id="itgDiagResults"></div>
                    <div style="margin-top:20px; text-align:right;">
                        <button type="button" class="dt-btn dt-btn-dark" style="height:34px;" onclick="closeDiagnosticsModal()">Close</button>
                    </div>
                </div>
            </div>

            <!-- Config Modal -->
            <div id="itgConfigModal" class="itg-modal-backdrop">
                <div class="itg-modal-box">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid #E2E8F0; padding-bottom:12px;">
                        <h3 id="itgConfigTitle" style="margin:0; font-size:1.1rem; font-weight:800;">Configure Credentials</h3>
                        <button type="button" onclick="closeConfigModal()" style="background:none; border:none; cursor:pointer; font-size:1.3rem;">&times;</button>
                    </div>
                    <form id="itgConfigForm" onsubmit="saveIntegrationConfig(event)">
                        <input type="hidden" name="slug" id="itgConfigSlug" value="">
                        <div id="itgConfigFields"></div>
                        <div style="margin-top:20px; display:flex; justify-content:space-between; align-items:center;">
                            <span style="font-size:0.75rem; color:#64748B;">Masked secrets are protected.</span>
                            <div style="display:flex; gap:8px;">
                                <button type="button" class="dt-btn dt-btn-pale" style="height:34px;" onclick="closeConfigModal()">Cancel</button>
                                <button type="submit" class="dt-btn dt-btn-gold" style="height:34px;" <?php echo $canEditIntegrationRecords ? '' : 'disabled'; ?>>Save Credentials</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

        </main>
    </div>
</div>

<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
<script src="/admin/integrations/integrations.js?v=<?php echo time(); ?>"></script>
</body>
</html>
