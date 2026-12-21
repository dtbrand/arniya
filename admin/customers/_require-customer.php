<?php
/* Require the admin guard before handling customer data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * _require-customer.php — Shared guard for the standalone per-customer panes.
 * DT Brand's & Jai Hanuman Tex
 *
 * admin/customers/{orders,addresses,activity,notes}.php each include one pane
 * from the 360 dossier on its own. None of them passed a customer id, so before
 * the panes were made real they simply printed the same sample data ("6 orders"
 * for Pooja Sharma) whatever the URL said, and afterwards they would have shown
 * a permanently empty table.
 *
 * Including this file resolves ?id= and, when it names no real customer, prints
 * a prompt and returns false so the caller can skip the pane.
 *
 * Usage:  $dtPaneCustomer = null; $dtPaneOk = include __DIR__ . '/_require-customer.php';
 */
require_once __DIR__ . '/../../src/CustomerManager.php';
require_once __DIR__ . '/../../src/AdminInput.php';

$dtPaneIdSupplied = array_key_exists('id', $_GET);
$dtPaneIdRaw = $_GET['id'] ?? null;
$dtPaneIdDisplay = is_string($dtPaneIdRaw) ? $dtPaneIdRaw : ($dtPaneIdSupplied ? 'the supplied ID' : '');
$dtPaneId    = \DTBrand\AdminInput::customerId($dtPaneIdRaw) ?? 0;
$dtPaneCustomer = $dtPaneId > 0 ? \DTBrand\CustomerManager::getById($dtPaneId) : null;
$dtPaneLookupStatus = $dtPaneId > 0 ? \DTBrand\CustomerManager::getLookupStatus() : 'not_found';

if ($dtPaneCustomer !== null) {
    return true;
}
?>
<div class="dt-cust-empty-state" style="padding:44px 24px;">
    <div class="dt-cust-empty-icon">
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle>
        </svg>
    </div>
    <h4 class="dt-cust-empty-title">
        <?php echo !$dtPaneIdSupplied ? 'Choose a Customer' : (in_array($dtPaneLookupStatus, ['unavailable', 'query_error'], true) ? 'Customer Data Unavailable' : 'Customer Not Found'); ?>
    </h4>
    <p class="dt-cust-empty-sub">
        <?php if (!$dtPaneIdSupplied): ?>
            This view shows one customer at a time. Open it from a customer's record, or add
            <code>?id=&lt;customer id&gt;</code> to the address.
        <?php elseif (in_array($dtPaneLookupStatus, ['unavailable', 'query_error'], true)): ?>
            Customer data could not be confirmed because the database is unavailable or returned an error. Try again later.
        <?php else: ?>
            No account matches <strong><?php echo htmlspecialchars($dtPaneIdDisplay, ENT_QUOTES, 'UTF-8'); ?></strong>.
        <?php endif; ?>
    </p>
    <a href="/admin/customers/index.php" class="dt-btn dt-btn-pale">Browse Customers</a>
</div>
<?php
return false;
