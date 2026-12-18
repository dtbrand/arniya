<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * order-activity.php — Audit Trail & Activity History Component
 * DT Brand's & Jai Hanuman Tex
 */
$activities = [];
foreach (($order['history'] ?? []) as $historyRow) {
    $newStatus = trim((string)($historyRow['new_status'] ?? ''));
    $previousStatus = trim((string)($historyRow['previous_status'] ?? ''));
    $title = $newStatus !== '' ? ($previousStatus !== ''
        ? 'Status changed from ' . ucfirst(str_replace('_', ' ', $previousStatus)) . ' to ' . ucfirst(str_replace('_', ' ', $newStatus))
        : 'Status updated to ' . ucfirst(str_replace('_', ' ', $newStatus))) : 'Order status updated';
    $metaParts = [];
    $createdAt = trim((string)($historyRow['created_at'] ?? ''));
    $createdAtTimestamp = $createdAt !== '' ? strtotime($createdAt) : false;
    $metaParts[] = $createdAtTimestamp !== false ? date('d M Y, h:i A', $createdAtTimestamp) : 'Time not recorded';
    $updatedBy = trim((string)($historyRow['updated_by'] ?? ''));
    if ($updatedBy !== '') $metaParts[] = 'By ' . $updatedBy;
    $comment = trim((string)($historyRow['comment'] ?? ''));
    if ($comment !== '') $metaParts[] = $comment;
    $activities[] = [
        'title' => $title,
        'meta' => implode(' • ', $metaParts),
        'dot' => in_array($newStatus, ['cancelled', 'returned'], true) ? '#B91C1C' : '#15803D'
    ];
}
?>
<div class="dt-detail-card">
    <div class="dt-detail-card-head">
        <h3 class="dt-detail-card-title">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#8A681F" stroke-width="2.2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
            <span>Activity History &amp; Audit Trail</span>
        </h3>
    </div>
    <div class="dt-detail-card-body">
        <div class="dt-activity-timeline">
            <?php if (!empty($order['history_unavailable'])): ?>
            <div class="dt-activity-item"><span class="dt-activity-title">Status history unavailable</span><span class="dt-activity-meta">The saved audit history could not be read.</span></div>
            <?php elseif (empty($activities)): ?>
            <div class="dt-activity-item"><span class="dt-activity-title">No status history recorded</span><span class="dt-activity-meta">No saved status transition events were found for this order.</span></div>
            <?php else: foreach ($activities as $a): ?>
            <div class="dt-activity-item">
                <div class="dt-activity-dot" style="background:<?php echo $a['dot']; ?>;"></div>
                <span class="dt-activity-title"><?php echo htmlspecialchars($a['title']); ?></span>
                <span class="dt-activity-meta"><?php echo htmlspecialchars($a['meta']); ?></span>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>
