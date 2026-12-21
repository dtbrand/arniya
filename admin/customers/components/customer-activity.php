<?php
/* Require the admin guard before handling customer data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * customer-activity.php — Chronological Audit Trail & Activity Timeline
 * DT Brand's & Jai Hanuman Tex — Luxury Master Design System
 *
 * This pane used to be six hardcoded events, identical on every dossier, and
 * they were not vague placeholders: they asserted a login IP (103.24.12.98), a
 * device ("Mobile Chrome / Android 14"), a courier AWB (8849201948) and a
 * quoted product review. None of that is recorded anywhere in the schema.
 *
 * The timeline combines recorded audit events with database timestamps for
 * account creation, last sign-in, and orders with their current fulfillment
 * state. Reviews are deliberately excluded
 * -- the reviews table stores only customer_name with no customer_id, so
 * attributing one to this account would be a guess.
 */
require_once __DIR__ . '/../../../src/CustomerManager.php';
require_once __DIR__ . '/../../../src/AuditManager.php';
require_once __DIR__ . '/../../../src/AdminInput.php';

use DTBrand\AdminInput;
use DTBrand\CustomerManager;
use DTBrand\AuditManager;

$actCustId = AdminInput::customerIdFromQuery($_GET, 'id') ?? 0;
$actCust = isset($dossierCustomer) ? $dossierCustomer : ($actCustId > 0 ? CustomerManager::getById($actCustId) : null);
$actOrders = (isset($dossierOrders) && is_array($dossierOrders)) ? $dossierOrders : [];
$events = [];
$kycAuditHistory = [];
$activityAuditStatus = 'unavailable';
$activityOrdersStatus = isset($dossierOrdersStatus) ? (string)$dossierOrdersStatus : 'unknown';
if ($actCust !== null && !empty($actCust['id'])) {
    try {
        $auditManager = AuditManager::getInstance();
        if ($auditManager->isAvailable()) {
            $kycAuditHistory = $auditManager->getEntityHistory('customer', (string)(int)$actCust['id'], 50, $activityAuditStatus);
        }
    } catch (\Throwable $e) {
        error_log('Customer dossier KYC history unavailable: ' . $e->getMessage());
        $activityAuditStatus = 'query_error';
    }
}

foreach ($kycAuditHistory as $auditEvent) {
    $auditAction = (string)($auditEvent['action'] ?? '');
    $isKycDecision = $auditAction === 'customer_kyc_status_updated';
    $isAccountDecision = $auditAction === 'customer_status_updated';
    $isProfileDecision = $auditAction === 'customer_profile_updated';
    $isNoteDecision = in_array($auditAction, ['customer_note_created', 'customer_note_deleted'], true);
    if (!$isKycDecision && !$isAccountDecision && !$isProfileDecision && !$isNoteDecision) continue;
    $ts = !empty($auditEvent['created_at']) ? strtotime((string)$auditEvent['created_at']) : 0;
    if ($ts <= 0) continue;
    $old = is_array($auditEvent['old_values'] ?? null) ? $auditEvent['old_values'] : [];
    $new = is_array($auditEvent['new_values'] ?? null) ? $auditEvent['new_values'] : [];
    $newKyc = strtolower((string)($new['kyc_status'] ?? 'updated'));
    $newAccountStatus = strtolower((string)($new['account_status'] ?? 'updated'));
    if ($isKycDecision) {
        $title = match ($newKyc) {
            'verified' => 'Business KYC verified',
            'rejected' => 'Business KYC rejected',
            'pending' => 'Business KYC review reopened',
            'unverified' => 'Business KYC marked unverified',
            default => 'Business KYC status updated',
        };
    } elseif ($isAccountDecision) {
        $title = match ($newAccountStatus) {
            'active' => 'Customer account activated',
            'suspended' => 'Customer account suspended',
            'pending' => 'Customer account returned to pending',
            default => 'Customer account status updated',
        };
    } elseif ($isProfileDecision) {
        $title = 'Customer profile updated';
    } else {
        $title = $auditAction === 'customer_note_created' ? 'Internal staff note added' : 'Internal staff note removed';
    }
    $meta = [];
    if (!empty($auditEvent['user_name'])) $meta[] = 'Reviewed by ' . (string)$auditEvent['user_name'];
    if (!empty($auditEvent['actor_role'])) $meta[] = 'Role: ' . (string)$auditEvent['actor_role'];
    if ($isKycDecision && (isset($old['kyc_status']) || isset($new['kyc_status']))) {
        $meta[] = 'KYC: ' . (string)($old['kyc_status'] ?? 'unknown') . ' → ' . (string)($new['kyc_status'] ?? 'unknown');
    }
    if ($isProfileDecision && is_array($new['changed_categories'] ?? null) && $new['changed_categories'] !== []) {
        $meta[] = 'Changed: ' . implode(', ', array_map('strval', $new['changed_categories']));
    }
    if ($isNoteDecision) {
        $noteMetadata = $auditAction === 'customer_note_created' ? $new : $old;
        if (!empty($noteMetadata['note_id'])) $meta[] = 'Note #' . (int)$noteMetadata['note_id'];
        if (array_key_exists('is_important', $noteMetadata)) $meta[] = !empty($noteMetadata['is_important']) ? 'Marked important' : 'General note';
    }
    if (isset($old['account_status']) || isset($new['account_status'])) {
        $meta[] = 'Account: ' . (string)($old['account_status'] ?? 'unknown') . ' → ' . (string)($new['account_status'] ?? 'unknown');
    }
    if (!empty($auditEvent['details'])) {
        $details = (string)$auditEvent['details'];
        $noteMarker = ' Review note: ';
        $notePosition = strpos($details, $noteMarker);
        if ($notePosition !== false) $meta[] = 'Note: ' . substr($details, $notePosition + strlen($noteMarker));
    }
    $events[] = ['ts' => $ts, 'dot' => ($isKycDecision && $newKyc === 'verified') || ($isAccountDecision && $newAccountStatus === 'active') ? 'green' : '', 'title' => $title, 'meta' => $meta];
}

foreach ($actOrders as $o) {
    $ts = !empty($o['created_at']) ? strtotime($o['created_at']) : 0;
    if ($ts <= 0) continue;
    $meta = ['₹' . number_format((float)($o['total_amount'] ?? 0))];
    if (!empty($o['payment_method'])) {
        $meta[] = strtoupper((string)$o['payment_method']) . ' · ' . ucfirst((string)($o['payment_status'] ?? ''));
    }
    if (!empty($o['channel'])) $meta[] = ucfirst((string)$o['channel']) . ' channel';
    $fs = strtolower((string)($o['fulfillment_status'] ?? ''));
    $events[] = [
        'ts'    => $ts,
        'dot'   => $fs === 'cancelled' ? 'amber' : ($fs === 'delivered' ? 'green' : ''),
        'title' => 'Placed order #' . (string)($o['order_number'] ?? '') . ' — currently ' . ($fs !== '' ? $fs : 'unknown'),
        'meta'  => $meta,
    ];

    // The schema keeps only the current fulfillment_status with no history, so
    // a dispatch or delivery cannot be given its own date. The tracking number
    // is attached to the order event instead of inventing a courier scan time.
    if (!empty($o['tracking_number'])) {
        $events[count($events) - 1]['meta'][] =
            trim((string)($o['courier_name'] ?? 'Courier')) . ' AWB: ' . (string)$o['tracking_number'];
    }
}

if ($actCust !== null && !empty($actCust['last_login'])) {
    $ts = strtotime((string)$actCust['last_login']);
    if ($ts > 0) {
        $events[] = ['ts' => $ts, 'dot' => '', 'title' => 'Last signed in', 'meta' => []];
    }
}

if ($actCust !== null && !empty($actCust['created_at'])) {
    $ts = strtotime((string)$actCust['created_at']);
    if ($ts > 0) {
        $meta = [];
        if (!empty($actCust['type'])) $meta[] = ucfirst((string)$actCust['type']) . ' account';
        if (!empty($actCust['city']))  $meta[] = (string)$actCust['city'];
        $events[] = ['ts' => $ts, 'dot' => 'green', 'title' => 'Account created', 'meta' => $meta];
    }
}

usort($events, function ($a, $b) { return $b['ts'] <=> $a['ts']; });
?>

<!-- ══ CUSTOMER ACTIVITY TIMELINE ══ -->
<div>
    <h4 style="font-size:0.9rem; font-weight:800; color:#181512; margin:0 0 6px 0;">Account Activity</h4>
    <p style="font-size:0.7rem; color:#8C8478; margin:0 0 16px 0;">
        Includes recorded KYC review decisions and order/account timestamps. Page views, earlier logins, and cart activity are not logged.
    </p>

    <?php if ($activityAuditStatus !== 'database' || $activityOrdersStatus !== 'database'): ?>
        <div role="status" style="margin-bottom:12px;padding:10px 12px;border:1px solid #FCD34D;border-radius:8px;background:#FEF3C7;color:#78350F;font-size:0.72rem;">
            <?php if ($activityAuditStatus !== 'database'): ?>Audit history is unavailable.<?php endif; ?>
            <?php if ($activityOrdersStatus !== 'database'): ?>Order activity could not be confirmed.<?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (count($events) === 0 && $activityAuditStatus === 'database' && $activityOrdersStatus === 'database'): ?>
        <div class="dt-cust-empty-state" style="padding:32px 20px;">
            <div class="dt-cust-empty-icon">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 14 14"></polyline></svg>
            </div>
            <h4 class="dt-cust-empty-title">No Recorded Activity</h4>
            <p class="dt-cust-empty-sub">Nothing has been timestamped against this account yet.</p>
        </div>
    <?php elseif (count($events) === 0): ?>
        <div class="dt-cust-empty-state" style="padding:24px 18px;">
            <h4 class="dt-cust-empty-title">Activity Could Not Be Confirmed</h4>
            <p class="dt-cust-empty-sub">Retry when audit and order data are available.</p>
        </div>
    <?php else: ?>
    <div class="dt-cust-timeline">
        <?php foreach ($events as $ev): ?>
        <div class="dt-cust-timeline-item">
            <div class="dt-cust-timeline-dot <?php echo $ev['dot']; ?>"></div>
            <div class="dt-cust-timeline-title"><?php echo htmlspecialchars($ev['title']); ?></div>
            <div class="dt-cust-timeline-meta">
                <span><?php echo date('d M Y \a\t h:i A', $ev['ts']); ?></span>
                <?php foreach ($ev['meta'] as $m): ?>
                    <span>• <?= htmlspecialchars((string)$m, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
