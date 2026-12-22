<?php
/* Require the admin guard before reading or saving settings. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * index.php - DT Brand's Admin Settings Module
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';

use DTBrand\Database;

$page_title = "Store Settings & Business Profile";
$active_nav = "settings";

$pdo = Database::getConnection();
$settingsStorageAvailable = $pdo !== null && !Database::isMockMode();
$dbSettings = [];
if ($settingsStorageAvailable) {
    try {
        // Keep this overview scoped to non-secret values it actually displays.
        $stmt = $pdo->query("SELECT `key_name`, `value` FROM settings WHERE `key_name` IN ('store_title', 'site_name', 'company_gstin', 'whatsapp_number', 'support_phone')");
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (isset($row['key_name'])) {
                $dbSettings[(string)$row['key_name']] = (string)($row['value'] ?? '');
            }
        }
    } catch (\Throwable $e) {
        error_log('Store settings could not be loaded: ' . $e->getMessage());
        $settingsStorageAvailable = false;
    }
}
$storeTitle = trim((string)($dbSettings['store_title'] ?? ''));
if ($storeTitle === '') {
    $storeTitle = trim((string)($dbSettings['site_name'] ?? ''));
}
$supportNumber = trim((string)($dbSettings['whatsapp_number'] ?? ''));
if ($supportNumber === '') {
    $supportNumber = trim((string)($dbSettings['support_phone'] ?? ''));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Store Settings &amp; Business Profile — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/settings/settings.css?v=<?= @filemtime(__DIR__ . '/settings.css') ?: '3.2.1' ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Store Settings &amp; Business Profile</span>
                        <span class="adm-badge gold">DT Brand's System</span>
                    </h1>
                    <p class="adm-page-subtitle">Review saved profile details and choose a settings module. Payment gateway and Meta connectivity are not verified on this screen.</p>
                </div>
                <div class="adm-page-actions">
                    <a href="/admin" class="dt-btn dt-btn-pale" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:700; height:32px; padding:0 12px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Back to Main Console</span>
                    </a>
                </div>
            </div>

            <!-- Store Settings Quick Navigation Suite -->
            <div class="dt-settings-nav-grid">
                <a href="/admin/settings/general.php" class="dt-settings-nav-card">
                    <div class="dt-settings-nav-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>
                    </div>
                    <div class="dt-settings-nav-content">
                        <div class="dt-settings-nav-title">
                            <span>Store Profile &amp; General</span>
                            <span class="adm-badge gold" style="font-size:10px; padding:2px 6px;">Identity</span>
                        </div>
                        <div class="dt-settings-nav-desc">Brand name, tagline, order prefix, and support contacts. Currency and timezone are fixed for this store.</div>
                    </div>
                </a>

                <a href="/admin/settings/company.php" class="dt-settings-nav-card">
                    <div class="dt-settings-nav-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="9" y1="21" x2="9" y2="9"></line></svg>
                    </div>
                    <div class="dt-settings-nav-content">
                        <div class="dt-settings-nav-title">
                            <span>Company &amp; Legal Profile</span>
                            <span class="adm-badge emerald" style="font-size:10px; padding:2px 6px;">GST / Tax</span>
                        </div>
                        <div class="dt-settings-nav-desc">Registered entity, official GSTIN, PAN, state, and registered invoice address.</div>
                    </div>
                </a>

                <a href="/admin/settings/payment.php" class="dt-settings-nav-card">
                    <div class="dt-settings-nav-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                    </div>
                    <div class="dt-settings-nav-content">
                        <div class="dt-settings-nav-title">
                            <span>Payment Gateways Studio</span>
                            <span class="adm-badge amber" style="font-size:10px; padding:2px 6px;">Multi-PG</span>
                        </div>
                        <div class="dt-settings-nav-desc">Direct UPI Deep Linking, Dynamic Laser QR, Razorpay, Cashfree, COD &amp; WhatsApp Pay.</div>
                    </div>
                </a>

                <a href="/admin/settings/shipping.php" class="dt-settings-nav-card">
                    <div class="dt-settings-nav-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                    </div>
                    <div class="dt-settings-nav-content">
                        <div class="dt-settings-nav-title">
                            <span>Shipping Logistics Setup</span>
                            <span class="adm-badge blue" style="font-size:10px; padding:2px 6px;">Freight</span>
                        </div>
                        <div class="dt-settings-nav-desc">Depot origin, free shipping threshold, courier partner, and flat rate charges.</div>
                    </div>
                </a>
            </div>

            <!-- KPI Metric Cards -->
            <div class="adm-kpi-grid">
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Store Status</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $settingsStorageAvailable ? 'Settings available' : 'Storage unavailable' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta">Business profile configuration</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">GSTIN on file</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= htmlspecialchars(trim((string)($dbSettings['company_gstin'] ?? '')) ?: 'Not recorded', ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta">Registration not independently verified</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Payment Gateway</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val">Configuration unverified</div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta">Review Payment Gateways Studio</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">WhatsApp API</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val">API connection unverified</div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta">Number on file: <?= htmlspecialchars($supportNumber !== '' ? $supportNumber : 'Not recorded', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>

            <!-- Settings hub is read-only; dedicated modules own profile writes. -->
            <div class="adm-card">
                <div class="adm-card-head">
                    <h3 class="adm-card-title"><span>Profile Overview</span></h3>
                </div>
                <?php if (!$settingsStorageAvailable): ?>
                    <p role="alert" style="margin:0 18px 14px;color:#92400E;font-size:0.82rem;">Saved settings could not be read. Profile values are unavailable until the database connection is restored.</p>
                <?php else: ?>
                    <p style="margin:0 18px 14px;color:#64748B;font-size:0.82rem;">Store name: <?= htmlspecialchars($storeTitle !== '' ? $storeTitle : 'Not recorded', ENT_QUOTES, 'UTF-8') ?>. Edit profile information in its dedicated module below.</p>
                <?php endif; ?>
                <div class="adm-page-actions" style="padding:0 18px 18px;flex-wrap:wrap;">
                    <a href="/admin/settings/general.php" class="dt-btn dt-btn-pale" style="text-decoration:none;">Edit general settings</a>
                    <a href="/admin/settings/company.php" class="dt-btn dt-btn-pale" style="text-decoration:none;">Edit company profile</a>
                    <a href="/admin/settings/shipping.php" class="dt-btn dt-btn-pale" style="text-decoration:none;">Edit shipping settings</a>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/settings/settings.js?v=<?= @filemtime(__DIR__ . '/settings.js') ?: '3.2.1' ?>"></script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
