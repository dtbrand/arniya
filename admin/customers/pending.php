<?php
/* Require the admin guard before handling customer data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * pending.php — Trade Account Approval Queue
 * DT Brand's & Jai Hanuman Tex — Luxury Master Design System
 *
 * Wholesale, retailer and reseller signups are recorded with status='pending' by
 * Auth::register and cannot sign in (Auth::login only accepts status='active')
 * until someone here approves them. Without this screen those applications
 * would sit in the customers table unseen, so a genuine trade buyer would
 * simply never get access.
 *
 * This page is rendered from the live customers table rather than the shared
 * JS-populated customer table, because an approval queue has to show exactly
 * what is really waiting — not a paginated sample.
 */
require_once __DIR__ . '/../../src/Database.php';

use DTBrand\Database;

$page_title = "Trade Account Approvals";
$active_nav = "customers";
$active_subnav = "pending";

$pendingRows = [];
$loadError = '';

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    $loadError = 'The customer database is unavailable, so pending applications cannot be listed right now.';
} else {
    try {
        $stmt = $pdo->query("
            SELECT `id`, `name`, `business_name`, `phone`, `email`, `type`, `requested_trade_type`, `city`, `state`,
                   `gstin`, `pan`, `kyc_status`, `created_at`
            FROM `customers`
            WHERE `type` IN ('retail', 'retailer', 'wholesale', 'reseller')
              AND (`status` = 'pending' OR `kyc_status` = 'pending')
            ORDER BY `created_at` DESC
        ");
        $pendingRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
        $loadError = 'Could not read pending applications: ' . $e->getMessage();
    }
}

$pendingCount = count($pendingRows);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> &lsaquo; DT Brand's Admin</title>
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
                            <span>Trade Account Approvals</span>
                            <span class="dt-cust-badge <?php echo $pendingCount > 0 ? 'gold' : 'green'; ?>">
                                <?php echo $pendingCount; ?> Awaiting Review
                            </span>
                        </h1>
                        <p class="dt-cust-subtitle">
                            Retail, wholesale, retailer and reseller accounts awaiting activation or KYC review. Verify KYC only after reviewing the submitted business identity.
                        </p>
                    </div>
                    <div class="dt-cust-actions">
                        <a href="/admin/customers/index.php" class="dt-btn dt-btn-pale" style="display:inline-flex; align-items:center; gap:6px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg><span>All Customers</span></a>
                    </div>
                </div>

                <?php if ($loadError !== ''): ?>
                    <div style="background:#FEF2F2; border:1px solid #FECACA; color:#B91C1C; padding:12px 14px; border-radius:8px; font-size:13px; font-weight:700; margin-bottom:14px;">
                        <?= htmlspecialchars($loadError) ?>
                    </div>
                <?php endif; ?>

                <div class="dt-cust-table-wrap">
                    <table class="dt-cust-table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Contact</th>
                                <th>Requested Tier</th>
                                <th>GSTIN / PAN</th>
                                <th>KYC Review</th>
                                <th>Location</th>
                                <th>Applied</th>
                                <th style="text-align:right;">Decision</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($pendingCount === 0 && $loadError === ''): ?>
                            <tr>
                                <td colspan="8" style="text-align:center; padding:40px; color:#8C8478; font-weight:700;">
                                    No trade applications are waiting for review.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($pendingRows as $row): ?>
                            <?php
                                $rid = (int)$row['id'];
                                $businessName = trim((string)($row['business_name'] ?? ''));
                                $tier = strtolower((string)($row['type'] ?? 'retail'));
                                $retailerApplication = $tier === 'retail' && strtolower((string)($row['requested_trade_type'] ?? '')) === 'retailer';
                                $tierLabel = $tier === 'wholesale' ? 'Wholesale' : ($tier === 'reseller' ? 'Reseller' : ($tier === 'retailer' ? 'Retailer' : 'Retail'));
                                $gstin = trim((string)($row['gstin'] ?? ''));
                                $pan = trim((string)($row['pan'] ?? ''));
                                $hasKycIdentifier = $gstin !== '' || $pan !== '';
                                $kycIdentifierBlock = !$hasKycIdentifier ? 'Add a GSTIN or PAN in the customer profile before verification.'
                                    : (($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', strtoupper(preg_replace('/\s+/', '', $gstin)))) ? 'Correct the invalid GSTIN before verification.'
                                    : (($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', strtoupper(preg_replace('/\s+/', '', $pan)))) ? 'Correct the invalid PAN before verification.' : ''));
                                $kycStatus = strtolower((string)($row['kyc_status'] ?? 'unverified'));
                                $place = trim(trim((string)($row['city'] ?? '')) . ', ' . trim((string)($row['state'] ?? '')), ', ');
                                $applied = !empty($row['created_at']) ? date('d M Y, g:i a', strtotime((string)$row['created_at'])) : '—';
                            ?>
                            <tr id="pendingRow_<?= $rid ?>">
                                <td>
                                    <strong style="font-size:13px;"><?= htmlspecialchars((string)$row['name']) ?></strong>
                                    <?php if ($businessName !== '' && strcasecmp($businessName, (string)$row['name']) !== 0): ?>
                                        <div style="font-size:11px;color:#334155;font-weight:700;">Business: <?= htmlspecialchars($businessName, ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                    <div style="font-size:11px; color:#8C8478;">Customer #<?= $rid ?></div>
                                </td>
                                <td style="font-size:12px;">
                                    <div><?= htmlspecialchars((string)$row['phone']) ?></div>
                                    <?php if (!empty($row['email'])): ?>
                                        <div style="color:#8C8478;"><?= htmlspecialchars((string)$row['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="adm-badge gold" style="font-size:0.68rem;"><?= htmlspecialchars($retailerApplication ? 'Retailer Application' : $tierLabel) ?></span>
                                </td>
                                <td style="font-size:12px;">
                                    <?php if ($gstin !== '' || $pan !== ''): ?>
                                        <?php if ($gstin !== ''): ?><div>GSTIN: <?= htmlspecialchars(strtoupper($gstin)) ?></div><?php endif; ?>
                                        <?php if ($pan !== ''): ?><div style="color:#8C8478;">PAN: <?= htmlspecialchars(strtoupper($pan)) ?></div><?php endif; ?>
                                    <?php else: ?>
                                        <span style="color:#B45309; font-weight:700;">Not supplied &mdash; add before verification</span>
                                    <?php endif; ?>
                                </td>
                                <td id="pendingKycCell_<?= $rid ?>" style="min-width:150px;">
                                    <span id="pendingKycBadge_<?= $rid ?>" class="dt-status-pill-clean <?= $kycStatus === 'verified' ? 'emerald' : ($kycStatus === 'rejected' ? 'crimson' : 'amber') ?>"><?= htmlspecialchars(strtoupper($kycStatus)) ?></span>
                                    <?php if ($kycStatus !== 'verified' || $retailerApplication): ?>
                                        <textarea id="kycReviewNote_<?= $rid ?>" maxlength="500" rows="2" aria-label="KYC review note for customer <?= $rid ?>" placeholder="Short reason only; do not enter personal data. Required for rejection." style="display:block;width:190px;max-width:100%;margin-top:6px;padding:6px;border:1px solid #D6D3D1;border-radius:6px;font:inherit;font-size:10px;resize:vertical;"></textarea>
                                        <div style="display:flex; gap:4px; margin-top:6px;">
                                            <?php if ($kycStatus !== 'verified'): ?>
                                                <button type="button" class="dt-btn dt-btn-pale" style="height:25px; font-size:10px; <?= $kycIdentifierBlock !== '' ? 'opacity:.5;cursor:not-allowed;' : '' ?>" <?= $kycIdentifierBlock !== '' ? 'disabled title="' . htmlspecialchars($kycIdentifierBlock, ENT_QUOTES, 'UTF-8') . '"' : '' ?> onclick="dtReviewTradeKyc(<?= $rid ?>, 'verified', <?php echo htmlspecialchars(json_encode((string)($row['name'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">Mark Verified</button>
                                            <?php endif; ?>
                                            <button type="button" class="dt-btn dt-btn-pale" style="height:25px; font-size:10px; color:#b32d2e; border-color:#fca5a5;" onclick="dtReviewTradeKyc(<?= $rid ?>, 'rejected', <?php echo htmlspecialchars(json_encode((string)($row['name'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)"><?= $kycStatus === 'verified' ? 'Reject Application' : 'Reject KYC' ?></button>
                                        </div>
                                        <?php if ($kycStatus !== 'verified' && $kycIdentifierBlock !== ''): ?>
                                            <a href="/admin/customers/edit.php?id=<?= $rid ?>" style="display:inline-block;margin-top:5px;font-size:10px;color:#8A681F;font-weight:700;">Edit business identity</a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:12px;"><?= htmlspecialchars($place !== '' ? $place : '—') ?></td>
                                <td style="font-size:12px; color:#8C8478;"><?= htmlspecialchars($applied) ?></td>
                                <td style="text-align:right; white-space:nowrap;">
                                    <button id="approveTrade_<?= $rid ?>" type="button" class="dt-btn dt-btn-gold" style="height:28px; font-size:11.5px; font-weight:800; <?= $kycStatus === 'verified' ? '' : 'opacity:.5;cursor:not-allowed;' ?>" <?= $kycStatus === 'verified' ? '' : 'disabled title="Verify KYC before approving this trade account"' ?>
                                            onclick="dtDecideTradeAccount(<?= $rid ?>, 'active', <?php echo htmlspecialchars(json_encode((string)($row['name'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($tierLabel), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
                                        Approve
                                    </button>
                                    <?php if (!$retailerApplication): ?>
                                        <button type="button" class="dt-btn dt-btn-pale" style="height:28px; font-size:11.5px; font-weight:700; color:#b32d2e; border-color:#fca5a5;"
                                                onclick="dtDecideTradeAccount(<?= $rid ?>, 'suspended', <?php echo htmlspecialchars(json_encode((string)($row['name'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($tierLabel), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
                                            Reject
                                        </button>
                                    <?php endif; ?>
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

<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
<script>
/* The server enforces that KYC is verified before activating a trade account.
   Remove the row only after a successful response. */
function dtReviewTradeKyc(id, status, name) {
    var noteField = document.getElementById('kycReviewNote_' + id);
    var reviewNote = noteField ? noteField.value.trim() : '';
    if (status === 'rejected' && !reviewNote) {
        dtApprovalToast('Add a short review reason before rejecting KYC.');
        if (noteField) noteField.focus();
        return;
    }
    var label = status === 'verified' ? 'mark ' + name + ' as KYC verified' : 'reject ' + name + '\'s KYC';
    window.dtRunConfirmedAdminAction('Please confirm you reviewed the submitted business identity and ' + label + '?', function () {
        var params = new URLSearchParams();
        params.append('action', 'update_kyc_status');
        params.append('id', id);
        params.append('kyc_status', status);
        params.append('review_note', reviewNote);
        window.dtAdminFetch('/api/customers.php', { method: 'POST', body: params })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (!result.ok || !result.data || !result.data.success) {
                    dtApprovalToast((result.data && result.data.message) || 'Could not save KYC review.');
                    return;
                }
                var badge = document.getElementById('pendingKycBadge_' + id);
                if (badge) {
                    badge.textContent = status.toUpperCase();
                    badge.className = 'dt-status-pill-clean ' + (status === 'verified' ? 'emerald' : 'crimson');
                }
                var cell = document.getElementById('pendingKycCell_' + id);
                if (cell) {
                    var actions = cell.querySelectorAll('button');
                    actions.forEach(function (button) { button.remove(); });
                    var noteField = document.getElementById('kycReviewNote_' + id);
                    if (noteField) noteField.remove();
                    if (status !== 'verified') {
                        var note = document.createElement('div');
                        note.style.cssText = 'font-size:10px;color:#b32d2e;margin-top:5px;font-weight:700';
                        note.textContent = 'KYC rejected — account cannot be approved.';
                        cell.appendChild(note);
                    }
                }
                var approve = document.getElementById('approveTrade_' + id);
                if (approve && status === 'verified') {
                    approve.disabled = false;
                    approve.removeAttribute('title');
                    approve.style.opacity = '1';
                    approve.style.cursor = 'pointer';
                }
                dtApprovalToast(status === 'verified' ? 'KYC marked verified. You may now approve this account.' : 'KYC rejected.');
            })
            .catch(function () { dtApprovalToast('Network error — KYC review was not saved.'); });
    });
}

function dtDecideTradeAccount(id, newStatus, name, tierLabel) {
    var approving = (newStatus === 'active');
    var question = approving
        ? 'Approve ' + name + ' for ' + tierLabel + ' pricing? They will be able to sign in and buy at ' + tierLabel.toLowerCase() + ' rates.'
        : 'Reject ' + name + '\'s ' + tierLabel + ' application? The account will be suspended and cannot sign in.';
    window.dtRunConfirmedAdminAction(question, function () {
        var params = new URLSearchParams();
        params.append('action', 'update_status');
        params.append('id', id);
        params.append('status', newStatus);

        window.dtAdminFetch('/api/customers.php', { method: 'POST', body: params })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data && data.success) {
                    var row = document.getElementById('pendingRow_' + id);
                    if (row) row.remove();
                    dtApprovalToast(approving
                        ? name + ' approved for ' + tierLabel + ' pricing.'
                        : name + '\'s application was rejected.');
                    dtRefreshPendingCount();
                } else {
                    dtApprovalToast((data && data.message) || 'Could not update this application.');
                }
            })
            .catch(function () {
                dtApprovalToast('Network error — nothing was changed. Please try again.');
            });
    });
}

function dtApprovalToast(message, type) {
    if (typeof window.showToast === 'function') {
        window.showToast(message, type);
    } else {
        console.warn(message);
    }
}

/* Keep the header badge honest after a decision. */
function dtRefreshPendingCount() {
    var remaining = document.querySelectorAll('tr[id^="pendingRow_"]').length;
    var badge = document.querySelector('.dt-cust-badge');
    if (badge) {
        badge.textContent = remaining + ' Awaiting Review';
        badge.className = 'dt-cust-badge ' + (remaining > 0 ? 'gold' : 'green');
    }
    if (remaining === 0) {
        var tbody = document.querySelector('.dt-cust-table tbody');
        if (tbody && !tbody.querySelector('td[colspan]')) {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; padding:40px; color:#8C8478; font-weight:700;">No trade applications are waiting for review.</td></tr>';
        }
    }
}
</script>
</body>
</html>
