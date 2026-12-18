<?php
/* Require the admin guard before handling customer data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * inactive.php — Suspended Customer Accounts Hub
 * DT Brand's & Jai Hanuman Tex — Luxury Master Design System
 */
require_once __DIR__ . '/../../src/CustomerManager.php';

use DTBrand\CustomerManager;

// The legacy route name remains `inactive.php`, but its saved status filter is
// suspended. Purchase dormancy is a separate cohort based on orders.created_at.
$customersList = CustomerManager::getAll();
$customerReadStatus = CustomerManager::getReadStatus();
$customersAvailable = $customerReadStatus === 'database';
$suspendedCount = 0;
foreach ($customersList as $c) {
    if (($c['status'] ?? '') === 'suspended') $suspendedCount++;
}

$page_title = "Inactive & Dormant Customers";
$active_nav = "customers";
$active_subnav = "inactive";
$active_filter = "inactive";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/customers/assets/css/customers.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/customers/assets/css/customer-list.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">
            
            <div class="dt-customers-container">
                <div class="dt-cust-head">
                    <div class="dt-cust-title-group">
                        <h1 class="dt-cust-title">
                            <span>Suspended Customer Accounts</span>
                            <span class="dt-cust-badge" style="background:#FEF3C7; color:#B45309; border:1px solid #FCD34D;"><?php echo $customersAvailable ? number_format($suspendedCount) . ' Suspended' : 'Unavailable'; ?></span>
                        </h1>
                        <p class="dt-cust-subtitle">Accounts whose saved status is suspended. Purchase inactivity is tracked separately in Labels &amp; Cohorts and Export Studio.</p>
                    </div>
                    <div class="dt-cust-actions">
                        <a href="/admin/customers/index.php" class="dt-btn dt-btn-pale"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:4px;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>All Customers</a>
                        <?php if ($customersAvailable): ?>
                            <a href="/admin/customers/export.php?scope=suspended" class="dt-btn dt-btn-gold">Export Suspended List</a>
                        <?php else: ?>
                            <span class="dt-btn dt-btn-gold" aria-disabled="true" title="Customer records are unavailable">Export Unavailable</span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php include __DIR__ . '/components/customer-stats.php'; ?>
                <?php if ($customersAvailable): ?>
                    <?php include __DIR__ . '/components/customer-search.php'; ?>
                    <?php include __DIR__ . '/components/customer-table.php'; ?>
                <?php else: ?>
                    <div class="dt-card" role="alert" style="padding:16px 20px; border-left:3px solid #B91C1C; color:#7F1D1D;">Customer records could not be confirmed (<?php echo htmlspecialchars($customerReadStatus); ?>). The suspended list is unavailable; reload after the customer database is healthy.</div>
                <?php endif; ?>
            </div>

            <?php include __DIR__ . '/components/customer-filters.php'; ?>
            <?php include __DIR__ . '/components/customer-status.php'; ?>
            <?php include __DIR__ . '/components/bulk-actions.php'; ?>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script>
    window.dbCustomersData = <?= json_encode($customersList, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
</script>
<script src="/admin/customers/assets/js/customers.js?v=<?php echo time(); ?>"></script>
<script src="/admin/customers/assets/js/customer-list.js?v=<?php echo time(); ?>"></script>
<script src="/admin/customers/assets/js/customer-filters.js?v=<?php echo time(); ?>"></script>
<script src="/admin/customers/assets/js/customer-status.js?v=<?php echo time(); ?>"></script>
<script src="/admin/customers/assets/js/bulk-actions.js?v=<?php echo time(); ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof filterCustomersByStatus === 'function') {
        filterCustomersByStatus('inactive');
    }
});
</script>
</body>
</html>
