<?php
declare(strict_types=1);
/* Require the admin guard before handling system requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * admin/system/settings.php — Settings module directory
 * Links to the active configuration owners instead of saving legacy, unwired settings.
 */
$active_nav    = 'system';
$active_subnav = 'settings';
$page_title    = 'System Settings — DT Brand\'s';

$modules = [
    [
        'title' => 'Store identity',
        'description' => 'Manage store profile, brand details, contact information, and storefront settings.',
        'links' => [
            ['label' => 'General Settings', 'url' => '/admin/settings/general.php'],
            ['label' => 'Company Profile', 'url' => '/admin/settings/company.php'],
        ],
        'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-1.7 2.94-.09-.02a1.7 1.7 0 0 0-1.72.5l-.06.07h-3.4l-.04-.08a1.7 1.7 0 0 0-1.45-1.04l-.09-.01-1.7-2.94.06-.06A1.7 1.7 0 0 0 9.94 15l-.03-.09 1.7-2.94.09.02a1.7 1.7 0 0 0 1.72-.5l.06-.07h3.4l.04.08a1.7 1.7 0 0 0 1.45 1.04l.09.01 1.7 2.94z"/>',
    ],
    [
        'title' => 'Email notifications',
        'description' => 'Configure and test the active email and SMTP provider used by notification delivery.',
        'links' => [['label' => 'Open Email Integrations', 'url' => '/admin/notifications/email.php']],
        'icon' => '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22 6 12 13 2 6"/>',
    ],
    [
        'title' => 'SEO and metadata',
        'description' => 'Manage live SEO defaults and page metadata through the marketing and catalogue SEO tools.',
        'links' => [
            ['label' => 'Marketing SEO', 'url' => '/admin/marketing/seo.php'],
            ['label' => 'Catalogue SEO', 'url' => '/admin/catalogue/seo/index.php'],
        ],
        'icon' => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
    ],
    [
        'title' => 'Wholesale and reseller pricing',
        'description' => 'Manage reseller pricing rules and review reseller accounts in their active modules.',
        'links' => [
            ['label' => 'Reseller Pricing', 'url' => '/admin/pricing/reseller.php'],
            ['label' => 'Reseller Accounts', 'url' => '/admin/customers/resellers.php'],
        ],
        'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    ],
    [
        'title' => 'Payment gateways',
        'description' => 'Configure the live UPI, Razorpay, Cashfree, and COD gateway records.',
        'links' => [['label' => 'Open Payment Gateways', 'url' => '/admin/settings/payment.php']],
        'icon' => '<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
    ],
    [
        'title' => 'Admin security and access',
        'description' => 'Manage role permissions and review security events. Settings that are not enforced by runtime code are not presented here as active controls.',
        'links' => [
            ['label' => 'Role Permissions', 'url' => '/admin/users/permissions.php'],
            ['label' => 'Security Audit', 'url' => '/admin/audit/security.php'],
        ],
        'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/admin/system/system.css?v=<?= time() ?>">
</head>
<body class="sys-root">
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <?php include __DIR__ . '/_availability_notice.php'; ?>
            <div class="adm-page-head" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
                <div>
                    <h1 class="adm-page-title" style="display:flex;align-items:center;gap:8px;margin:0;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-1.7 2.94-.09-.02a1.7 1.7 0 0 0-1.72.5l-.06.07h-3.4l-.04-.08a1.7 1.7 0 0 0-1.45-1.04l-.09-.01-1.7-2.94.06-.06A1.7 1.7 0 0 0 9.94 15l-.03-.09 1.7-2.94.09.02a1.7 1.7 0 0 0 1.72-.5l.06-.07h3.4l.04.08a1.7 1.7 0 0 0 1.45 1.04l.09.01 1.7 2.94z"/></svg>
                        System Configuration
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0;color:#64748B;font-size:.82rem;">Open each setting in the module that applies and verifies it.</p>
                </div>
                <a href="/admin/system/" class="sys-btn-pale">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                    Back to System Suite
                </a>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:14px;">
                <?php foreach ($modules as $module): ?>
                <section class="sys-card" style="margin:0;">
                    <div class="sys-card-head">
                        <h2 class="sys-card-title" style="display:flex;align-items:center;gap:9px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><?= $module['icon'] ?></svg>
                            <?= htmlspecialchars($module['title'], ENT_QUOTES, 'UTF-8') ?>
                        </h2>
                    </div>
                    <div class="sys-card-body">
                        <p style="margin:0 0 14px;color:#475569;font-size:13px;line-height:1.55;"><?= htmlspecialchars($module['description'], ENT_QUOTES, 'UTF-8') ?></p>
                        <div style="display:flex;flex-wrap:wrap;gap:8px;">
                            <?php foreach ($module['links'] as $link): ?>
                            <a href="<?= htmlspecialchars($link['url'], ENT_QUOTES, 'UTF-8') ?>" class="sys-btn-gold"><?= htmlspecialchars($link['label'], ENT_QUOTES, 'UTF-8') ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
                <?php endforeach; ?>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= time() ?>"></script>
</body>
</html>
