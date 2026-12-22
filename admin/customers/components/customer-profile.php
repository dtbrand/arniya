<?php
/* Require the admin guard before handling customer data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * customer-profile.php — Customer 360° Identity Card & Contact Tools
 * DT Brand's & Jai Hanuman Tex — Luxury Master Design System
 */
require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/CustomerManager.php';
require_once __DIR__ . '/../../../src/AdminSecurityManager.php';
require_once __DIR__ . '/../../../src/AdminInput.php';

use DTBrand\Database;
use DTBrand\CustomerManager;
use DTBrand\AdminSecurityManager;
use DTBrand\AdminInput;

// Accept "42" or "CUST-42" and resolve to the numeric primary key.
$customer_id = AdminInput::customerIdFromQuery($_GET, 'id') ?? 0;
// view.php already loaded this row; reuse it rather than querying again.
$custData = isset($dossierCustomer)
    ? $dossierCustomer
    : ($customer_id > 0 ? CustomerManager::getById($customer_id) : null);

// When there is no such customer this used to fall back to a sample identity
// ("Pooja Sharma", with a real-format mobile) complete with tel:, mailto: and
// wa.me links — so a mistyped id produced a real-looking person an admin could
// phone. There is no placeholder now; the card says the record is missing.
$found  = ($custData !== null);
$cName  = $found ? (string)$custData['name'] : '';
$cPhone = $found ? (string)$custData['phone'] : '';
$cEmail = $found ? (string)$custData['email'] : '';
$cStatus = $found ? strtolower((string)$custData['status']) : '';
$cType  = $found ? ucfirst((string)$custData['type']) : '';
$cTier  = $found ? trim((string)$custData['tier']) : '';
$canAdjustCustomerBalance = AdminSecurityManager::checkCurrentPermission('customers', 'adjust_balance');
$cDate  = ($found && !empty($custData['created_at'])) ? date('M d, Y', strtotime($custData['created_at'])) : '';
$cleanPhone = preg_replace('/[^0-9]/', '', $cPhone);
if (strlen($cleanPhone) === 10) $cleanPhone = '91' . $cleanPhone;

$nameParts = preg_split('/\s+/', $cName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$initials = strtoupper(
    (isset($nameParts[0]) ? substr($nameParts[0], 0, 1) : '') .
    (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : '')
);
?>

<?php if (!$found): ?>
<!-- ══ CUSTOMER NOT FOUND ══ -->
<div class="dt-cust-sidebar-card">
    <div class="dt-cust-dossier-hero">
        <div class="dt-cust-dossier-avatar" style="background:#F3F1EC; color:#8C8478;">?</div>
        <div>
            <h2 class="dt-cust-dossier-name">Customer not found</h2>
            <span class="dt-cust-id-badge" style="display:block; margin-top:4px;">
                <?php if (($customer_id_display ?? '') === ''): ?>
                    No customer id was supplied.
                <?php else: ?>
                    No account matches <?= htmlspecialchars((string)$customer_id_display) ?>.
                <?php endif; ?>
            </span>
        </div>
    </div>
    <p style="font-size:0.76rem; color:#645D54; line-height:1.5; margin:0;">
        This account may have been deleted, or the link may be stale. Nothing on
        this page refers to a real shopper.
    </p>
    <a href="/admin/customers/index.php" class="dt-btn dt-btn-pale" style="width:100%;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:4px;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>Back to Customers</a>
</div>
<?php else: ?>

<!-- ══ CUSTOMER IDENTITY CARD (LEFT DOSSIER COLUMN) ══ -->
<div class="dt-cust-sidebar-card">
    <div class="dt-cust-dossier-hero">
        <div class="dt-cust-dossier-avatar"><?= htmlspecialchars($initials ?: '?') ?></div>
        <div>
            <h2 class="dt-cust-dossier-name"><?= htmlspecialchars($cName !== '' ? $cName : 'Unnamed customer') ?></h2>
            <div class="dt-cust-dossier-meta">
                <?php
                // "Active Verified" used to be printed for every standing, so a
                // suspended account and a trade application still awaiting
                // approval both read as verified.
                $pillClass = $cStatus === 'active' ? 'active' : ($cStatus === 'pending' ? 'vip' : 'inactive');
                $pillText  = $cStatus === 'active' ? 'Active' : ($cStatus === 'pending' ? 'Awaiting Approval' : 'Suspended');
                ?>
                <span class="dt-status-pill <?= $pillClass ?>" style="font-size:0.65rem; display:inline-flex; align-items:center; gap:4px;">
                    <svg width="6" height="6" viewBox="0 0 24 24" fill="currentColor" stroke="none"><circle cx="12" cy="12" r="10"></circle></svg>
                    <span><?= $pillText ?></span>
                </span>
                <span class="dt-status-pill vip" style="font-size:0.65rem; display:inline-flex; align-items:center; gap:4px;">
                    <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                    <span><?= htmlspecialchars($cType) ?></span>
                </span>
            </div>
            <span class="dt-cust-id-badge" style="display:block; margin-top:4px;">
                #<?= (int)$customer_id ?><?= $cDate !== '' ? ' • Registered ' . htmlspecialchars($cDate) : '' ?>
            </span>
        </div>
    </div>

    <!-- Contact & Direct Communication Tools -->
    <div class="dt-cust-contact-actions">
        <?php // email is nullable in the schema, so neither row is assumed present. ?>
        <div class="dt-cust-contact-item">
            <span class="dt-cust-contact-val"><?= $cPhone !== '' ? htmlspecialchars($cPhone) : 'No phone on file' ?></span>
            <?php if ($cPhone !== ''): ?>
            <div style="display:flex; gap:4px;">
                <button type="button" class="dt-cust-contact-btn" onclick="copyToClipboard(<?php echo htmlspecialchars(json_encode((string)($cPhone), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, 'Phone Number')">Copy</button>
                <a href="tel:<?= rawurlencode($cPhone) ?>" class="dt-cust-contact-btn">Call</a>
            </div>
            <?php endif; ?>
        </div>

        <div class="dt-cust-contact-item">
            <span class="dt-cust-contact-val"><?= $cEmail !== '' ? htmlspecialchars($cEmail) : 'No email on file' ?></span>
            <?php if ($cEmail !== ''): ?>
            <div style="display:flex; gap:4px;">
                <button type="button" class="dt-cust-contact-btn" onclick="copyToClipboard(<?php echo htmlspecialchars(json_encode((string)($cEmail), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, 'Email')">Copy</button>
                <a href="mailto:<?= rawurlencode($cEmail) ?>" class="dt-cust-contact-btn">Email</a>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($cleanPhone !== ''): ?>
        <a href="https://wa.me/<?= rawurlencode($cleanPhone) ?>?text=<?= rawurlencode('Hello ' . $cName . ', welcome to DT Brand\'s') ?>" target="_blank" rel="noopener" class="dt-btn dt-btn-emerald" style="width:100%;">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#FFFFFF" stroke-width="2.3">
                <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
            </svg>
            <span>1-Click WhatsApp Connect</span>
        </a>
        <?php endif; ?>
    </div>

    <!-- Quick Action Pills -->
    <div style="display:flex; flex-direction:column; gap:6px;">
        <a href="/admin/customers/edit.php?id=<?= (int)$customer_id ?>" class="dt-btn dt-btn-pale" style="width:100%;">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
            <span>Edit Profile Details</span>
        </a>
        <button type="button" class="dt-btn dt-btn-pale" style="width:100%;" onclick="openCustomerStatusModal('<?= (int)$customer_id ?>', <?php echo htmlspecialchars(json_encode((string)($cStatus), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span>Adjust Account Standing</span>
        </button>
        <?php
        // This button used to pass the sample address 'pooja.sharma92@gmail.com'
        // literally, for every customer on every profile -- the real $cEmail
        // above it was never read. It now hands off over WhatsApp, which is a
        // support channel for ownership guidance; customer email recovery is self-service.
        ?>
        <?php if ($cleanPhone !== ''): ?>
        <button type="button" class="dt-btn dt-btn-pale" style="width:100%;"
                onclick="sendCustomerResetLink('<?= (int)$customer_id ?>', <?php echo htmlspecialchars(json_encode((string)($cleanPhone), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($cName), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
            <span>WhatsApp reset support</span>
        </button>
        <?php else: ?>
        <button type="button" class="dt-btn dt-btn-pale" style="width:100%; opacity:0.45; cursor:not-allowed;" disabled
                title="No phone number is on file for a WhatsApp support handoff">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
            <span>No Number for Reset Link</span>
        </button>
        <?php endif; ?>
    </div>

    <!-- Account Tier -->
    <div>
        <div style="font-size:0.72rem; font-weight:800; color:#78716C; text-transform:uppercase; margin-bottom:8px;">Account Tier</div>
        <?php
        // "VIP High-Value / Saree Enthusiast / Frequent Buyer" was printed on
        // every profile regardless of who it was. There is no tags table in the
        // schema, so the only real classification on a customer row is `tier`.
        ?>
        <div class="dt-cust-tags-wrap" id="dtCustTagsContainer">
            <?php if ($cTier !== ''): ?>
                <span class="dt-cust-tag-chip gold"><span><?= htmlspecialchars($cTier) ?></span></span>
            <?php else: ?>
                <span style="font-size:0.72rem; color:#8C8478;">No tier assigned</span>
            <?php endif; ?>
        </div>
    </div>

    <?php
    // ── Trade Identity Panel ──
    // Wholesale / reseller / retailer accounts carry business fields a retail
    // shopper never has: GSTIN, PAN, commission rate, credit line and KYC
    // state. Showing them only for trade types keeps a retail dossier clean
    // while giving an admin everything needed to verify a B2B account.
    $cGstin = $found ? trim((string)($custData['gstin'] ?? '')) : '';
    $cPan   = $found ? trim((string)($custData['pan'] ?? '')) : '';
    $cComm  = $found ? (float)($custData['commission_rate'] ?? 0) : 0.0;
    $cCredit = $found ? (float)($custData['credit_limit'] ?? 0) : 0.0;
    $cOutstanding = $found ? (float)($custData['outstanding_balance'] ?? 0) : 0.0;
    $cKyc = $found ? strtolower((string)($custData['kyc_status'] ?? 'unverified')) : '';
    $isTradeAccount = in_array(strtolower((string)$custData['type'] ?? ''), ['wholesale', 'reseller', 'retailer'], true);
    ?>
    <?php if ($isTradeAccount): ?>
    <div style="border-top:1.5px solid #F1ECE1; padding-top:12px; margin-top:4px;">
        <div style="font-size:0.72rem; font-weight:800; color:#78716C; text-transform:uppercase; margin-bottom:8px;">Trade &amp; Compliance (<?= htmlspecialchars($cType) ?>)</div>
        <div style="display:flex; flex-direction:column; gap:8px;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <span style="font-size:0.72rem; color:#78716C; font-weight:600;">GSTIN</span>
                <?php if ($cGstin !== ''): ?>
                    <code style="font-size:0.7rem; color:#8A681F; font-weight:800; background:#FAF5E8; padding:2px 6px; border-radius:4px;"><?= htmlspecialchars($cGstin) ?></code>
                <?php else: ?>
                    <span style="font-size:0.7rem; color:#B45309; font-weight:700;">Not on file</span>
                <?php endif; ?>
            </div>
            <?php if ($cPan !== ''): ?>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <span style="font-size:0.72rem; color:#78716C; font-weight:600;">PAN</span>
                <code style="font-size:0.7rem; color:#8A681F; font-weight:800; background:#FAF5E8; padding:2px 6px; border-radius:4px;"><?= htmlspecialchars($cPan) ?></code>
            </div>
            <?php endif; ?>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <span style="font-size:0.72rem; color:#78716C; font-weight:600;">KYC Status</span>
                <?php
                $kycClass = $cKyc === 'verified' ? 'active' : ($cKyc === 'pending' ? 'vip' : ($cKyc === 'rejected' ? 'suspended' : 'inactive'));
                $kycText  = $cKyc === 'verified' ? 'Verified' : ($cKyc === 'pending' ? 'Pending' : ($cKyc === 'rejected' ? 'Rejected' : 'Unverified'));
                ?>
                <span class="dt-status-pill <?= $kycClass ?>" style="font-size:0.62rem;"><?= $kycText ?></span>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <span style="font-size:0.72rem; color:#78716C; font-weight:600;">Commission Rate</span>
                <strong style="font-size:0.72rem; color:#181512;"><?= number_format($cComm, 2) ?>%</strong>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <span style="font-size:0.72rem; color:#78716C; font-weight:600;">Credit Line</span>
                <?php $rupeeSvg = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; display:inline-block;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>'; ?>
                <strong style="font-size:0.72rem; color:<?= $cOutstanding >= $cCredit && $cCredit > 0 ? '#B45309' : '#181512'; ?>;">
                    <?php echo $rupeeSvg; ?><span id="dtCustOutstandingValue"><?php echo number_format($cOutstanding, 2, '.', ','); ?></span> / <?php echo $rupeeSvg; ?><span id="dtCustCreditLimitValue"><?php echo number_format($cCredit, 2, '.', ','); ?></span>
                </strong>
            </div>
        </div>
        <?php if ($cGstin === '' || $cKyc !== 'verified'): ?>
        <div style="background:#FEF3C7; border:1px solid #FCD34D; border-radius:6px; padding:8px 10px; margin-top:10px;">
            <span style="font-size:0.68rem; color:#92400E; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                <span><?= $cGstin === '' ? 'GSTIN missing — capture it before invoicing B2B orders.' : 'KYC not verified — trade pricing stays locked until verification.' ?></span>
            </span>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($isTradeAccount || $cOutstanding > 0): ?>
    <section id="dtCreditReceiptPanel" data-customer-id="<?= (int)$customer_id ?>" data-outstanding="<?= htmlspecialchars(number_format($cOutstanding, 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>" data-currency="INR" style="border-top:1.5px solid #F1ECE1; padding-top:12px; margin-top:4px;">
        <h3 style="font-size:0.76rem; font-weight:800; color:#181512; margin:0 0 5px;">Trade Credit Receipts</h3>
        <p style="font-size:0.67rem; color:#78716C; line-height:1.45; margin:0 0 10px;">Receipts reduce the customer's total outstanding balance. They are recorded on account and are not allocated to individual orders.</p>
        <?php if ($cOutstanding > 0): ?>
        <form id="dtCreditReceiptForm" data-customer-id="<?= (int)$customer_id ?>" style="display:grid; gap:8px;">
            <label style="font-size:0.68rem; color:#645D54; font-weight:700;" for="dtCreditReceiptAmount">Receipt amount (₹)</label>
            <input type="number" id="dtCreditReceiptAmount" name="amount" class="dt-input-field no-icon" min="0.01" max="<?= htmlspecialchars(number_format($cOutstanding, 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>" step="0.01" inputmode="decimal" required style="width:100%; box-sizing:border-box;">
            <label style="font-size:0.68rem; color:#645D54; font-weight:700;" for="dtCreditReceiptMethod">Payment method</label>
            <select id="dtCreditReceiptMethod" name="payment_method" class="dt-cust-select" required style="width:100%; box-sizing:border-box;">
                <option value="upi">UPI</option>
                <option value="bank_transfer">Bank transfer</option>
                <option value="cash">Cash</option>
                <option value="cheque">Cheque</option>
                <option value="other">Other</option>
            </select>
            <label style="font-size:0.68rem; color:#645D54; font-weight:700;" for="dtCreditReceiptReference">Reference (optional)</label>
            <input type="text" id="dtCreditReceiptReference" name="reference" class="dt-input-field no-icon" maxlength="100" autocomplete="off" style="width:100%; box-sizing:border-box;">
            <label style="font-size:0.68rem; color:#645D54; font-weight:700;" for="dtCreditReceiptNote">Internal note (optional)</label>
            <textarea id="dtCreditReceiptNote" name="receipt_note" class="dt-input-field no-icon" maxlength="500" rows="2" style="width:100%; box-sizing:border-box; resize:vertical;"></textarea>
            <button type="submit" class="dt-btn dt-btn-gold" style="width:100%; justify-content:center;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 7h-9"></path><path d="M14 3l-4 4 4 4"></path><path d="M4 17h9"></path><path d="M10 13l4 4-4 4"></path></svg>
                <span>Record receipt</span>
            </button>
        </form>
        <?php else: ?>
        <p style="font-size:0.7rem; color:#15803D; font-weight:700; margin:0;">No outstanding balance is available for a receipt.</p>
        <?php endif; ?>
        <?php if ($cOutstanding > 0): ?>
        <p id="dtCreditReceiptNoOutstanding" hidden style="font-size:0.7rem; color:#15803D; font-weight:700; margin:6px 0 0;">No outstanding balance is available for a receipt.</p>
        <?php endif; ?>
        <div id="dtCreditReceiptMessage" role="status" aria-live="polite" style="font-size:0.69rem; line-height:1.45; margin-top:8px;"></div>
        <button type="button" id="dtCreditReceiptCheckPending" class="dt-btn dt-btn-pale" hidden style="width:100%; justify-content:center; margin-top:6px;">Check saved attempt</button>
        <div id="dtCreditReceiptHistory" aria-live="polite" style="margin-top:10px; font-size:0.68rem; color:#645D54;">Loading saved receipt history…</div>
    </section>
    <?php endif; ?>

    <section id="dtBalanceAdjustmentPanel" data-customer-id="<?= (int)$customer_id ?>" style="border-top:1.5px solid #F1ECE1; padding-top:12px; margin-top:12px;">
        <h3 style="font-size:0.76rem; font-weight:800; color:#181512; margin:0 0 5px;">Historical Balance Adjustments</h3>
        <p style="font-size:0.67rem; color:#78716C; line-height:1.45; margin:0 0 10px;">Use only for documented historical corrections. Positive amounts increase the balance; negative amounts reduce it. Entries are permanent, require a reason, and cannot reduce the balance below ₹0.00.</p>
        <?php if ($canAdjustCustomerBalance): ?>
        <form id="dtBalanceAdjustmentForm" data-customer-id="<?= (int)$customer_id ?>" style="display:grid; gap:8px;">
            <label style="font-size:0.68rem; color:#645D54; font-weight:700;" for="dtBalanceAdjustmentAmount">Signed adjustment (₹)</label>
            <input type="number" id="dtBalanceAdjustmentAmount" name="adjustment_amount" class="dt-input-field no-icon" min="-9999999999.99" max="9999999999.99" step="0.01" inputmode="decimal" placeholder="Example: 125.00 or -125.00" required style="width:100%; box-sizing:border-box;">
            <label style="font-size:0.68rem; color:#645D54; font-weight:700;" for="dtBalanceAdjustmentReason">Reason (required)</label>
            <textarea id="dtBalanceAdjustmentReason" name="adjustment_reason" class="dt-input-field no-icon" minlength="10" maxlength="500" rows="2" required style="width:100%; box-sizing:border-box; resize:vertical;"></textarea>
            <label style="font-size:0.68rem; color:#645D54; font-weight:700;" for="dtBalanceAdjustmentReference">Supporting reference (optional)</label>
            <input type="text" id="dtBalanceAdjustmentReference" name="adjustment_reference" class="dt-input-field no-icon" maxlength="100" autocomplete="off" style="width:100%; box-sizing:border-box;">
            <button type="submit" class="dt-btn dt-btn-gold" style="width:100%; justify-content:center;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"></path><path d="M5 12h14"></path><path d="M4 4h16v16H4z"></path></svg>
                <span>Record Balance Adjustment</span>
            </button>
        </form>
        <?php else: ?>
        <p style="font-size:0.69rem; color:#645D54; margin:0;">This action requires the separate customer balance adjustment permission.</p>
        <?php endif; ?>
        <div id="dtBalanceAdjustmentMessage" role="status" aria-live="polite" style="font-size:0.69rem; line-height:1.45; margin-top:8px;"></div>
        <?php if ($canAdjustCustomerBalance): ?>
        <button type="button" id="dtBalanceAdjustmentCheckPending" class="dt-btn dt-btn-pale" hidden style="width:100%; justify-content:center; margin-top:6px;">Check saved attempt</button>
        <?php endif; ?>
        <div id="dtBalanceAdjustmentHistory" aria-live="polite" style="margin-top:10px; font-size:0.68rem; color:#645D54;">Loading saved adjustments…</div>
    </section>
</div>
<?php endif; ?>
