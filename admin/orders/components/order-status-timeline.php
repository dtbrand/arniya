<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

$order = is_array($order ?? null) ? $order : [];

/** Saved order fulfillment timeline. Times come from order creation and saved status history. */
$current_order_status = strtolower(trim((string)($order['status'] ?? 'pending')));
$isCancelled = $current_order_status === 'cancelled';
$history = is_array($order['history'] ?? null) ? $order['history'] : [];
$steps = [
    ['key' => 'pending', 'label' => 'Order placed', 'aliases' => ['pending', 'new', 'unfulfilled']],
    ['key' => 'confirmed', 'label' => 'Confirmed', 'aliases' => ['confirmed']],
    ['key' => 'processing', 'label' => 'Processing', 'aliases' => ['processing']],
    ['key' => 'packed', 'label' => 'Packed', 'aliases' => ['packed']],
    ['key' => 'shipped', 'label' => 'Dispatched / shipped', 'aliases' => ['dispatched', 'shipped']],
    ['key' => 'out_for_delivery', 'label' => 'Out for delivery', 'aliases' => ['out_for_delivery']],
    ['key' => 'delivered', 'label' => 'Delivered', 'aliases' => ['delivered']],
    ['key' => 'return_initiated', 'label' => 'Return initiated', 'aliases' => ['return_initiated']],
    ['key' => 'returned', 'label' => 'Returned', 'aliases' => ['returned']],
];
$statusRank = [];
foreach ($steps as $index => $step) {
    foreach ($step['aliases'] as $alias) $statusRank[$alias] = $index + 1;
}
$rankStatus = $current_order_status;
if ($rankStatus === 'cancelled') {
    $lastHistory = $history ? $history[count($history) - 1] : [];
    $rankStatus = strtolower(trim((string)($lastHistory['previous_status'] ?? '')));
}
if ($rankStatus === 'new' || $rankStatus === 'unfulfilled' || ($rankStatus === '' && !$isCancelled)) $rankStatus = 'pending';
$currentRank = $statusRank[$rankStatus] ?? 0;

$formatTimelineTime = static function ($rawTime): string {
    $rawTime = trim((string)$rawTime);
    $timestamp = $rawTime !== '' ? strtotime($rawTime) : false;
    return $timestamp !== false ? date('d M Y, h:i A', $timestamp) : 'Time not recorded';
};
$stepTime = static function (array $step) use ($history, $order, $formatTimelineTime): string {
    if ($step['key'] === 'pending') return $formatTimelineTime($order['created_at'] ?? ($order['date'] ?? ''));
    for ($i = count($history) - 1; $i >= 0; $i--) {
        $historyStatus = strtolower(trim((string)($history[$i]['new_status'] ?? '')));
        if (in_array($historyStatus, $step['aliases'], true)) {
            return $formatTimelineTime($history[$i]['created_at'] ?? '');
        }
    }
    return 'Time not recorded';
};
?>
<div class="dt-detail-card" id="admOrderTimeline">
    <div class="dt-detail-card-head">
        <h3 class="dt-detail-card-title">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span>Fulfillment Status History</span>
        </h3>
        <button type="button" class="dt-btn dt-btn-pale" style="height:26px; padding:0 10px; font-size:10.5px;" onclick="window.DT_ORDER_STATUS.openStatusModal(<?php echo htmlspecialchars(json_encode((string)($order['id'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)$current_order_status, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
            <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
            <span>Change Stage</span>
        </button>
    </div>
    <?php if ($isCancelled): ?>
    <div role="status" style="margin:12px 16px 0; padding:9px 11px; border:1px solid #FECACA; border-radius:7px; color:#991B1B; background:#FEF2F2; font-size:11px; font-weight:700;">
        <?php echo $currentRank > 0 ? 'Order is cancelled. The timeline shows the last recorded prior stage.' : 'Order is cancelled; its previous fulfillment stage is not recorded.'; ?>
    </div>
    <?php endif; ?>
    <?php if (!empty($order['history_unavailable'])): ?>
    <div style="padding:8px 16px 0; color:#64748B; font-size:11px;">Saved transition history is unavailable; missing times are not inferred.</div>
    <?php endif; ?>
    <div class="dt-detail-card-body" style="padding:10px 16px 16px 16px;">
        <div class="dt-status-stepper">
            <?php foreach ($steps as $index => $step): ?>
            <?php
                $stepRank = $index + 1;
                $isCompleted = $currentRank > $stepRank;
                $isCurrent = $currentRank === $stepRank;
                $className = $isCompleted ? 'completed' : ($isCurrent ? 'current' : '');
            ?>
            <div class="dt-step-node <?php echo $className; ?>">
                <div class="dt-step-icon">
                    <?php if ($isCompleted): ?>
                    <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="#FFFFFF" stroke-width="3" style="margin:auto;"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    <?php else: echo $stepRank; endif; ?>
                </div>
                <span class="dt-step-label"><?php echo htmlspecialchars($step['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="dt-step-time"><?php echo htmlspecialchars($stepTime($step), ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
