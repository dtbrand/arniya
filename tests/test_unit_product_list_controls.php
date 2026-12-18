<?php
declare(strict_types=1);

$view = file_get_contents(__DIR__ . '/../admin/products/index.php');
$productDetail = file_get_contents(__DIR__ . '/../admin/products/view.php');
$script = file_get_contents(__DIR__ . '/../admin/products/products.js');
$salesViews = [
    $view,
    file_get_contents(__DIR__ . '/../admin/products/best-sellers/index.php'),
    file_get_contents(__DIR__ . '/../admin/products/featured/index.php'),
    file_get_contents(__DIR__ . '/../admin/products/new-arrivals/index.php'),
];
$checks = [];

$checks['featured filter membership comes from the saved product flag'] =
    str_contains($view, '$isFeatured = !empty($p[\'is_featured\']);')
    && str_contains($view, 'data-featured="<?= $isFeatured ? \'1\' : \'0\' ?>"')
    && !str_contains($view, 'data-status="Featured"');

$checks['featured control starts in the saved state'] =
    str_contains($view, 'class="wp-star-btn<?= $isFeatured ? \' active\' : \'\' ?>"')
    && str_contains($view, 'aria-pressed="<?= $isFeatured ? \'true\' : \'false\' ?>"');

$checks['best seller filter and card badge use recorded order quantities'] =
    str_contains($view, 'SUM(oi.quantity), 0) AS units_sold')
    && str_contains($view, '$bestSellerDataAvailable && ($soldUnitsByProduct[$productId] ?? 0) > 0')
    && str_contains($view, '<?php if ($cardIsBestSeller): ?>')
    && str_contains($view, 'data-best-seller="<?= $cardIsBestSeller ? \'1\' : \'0\' ?>"');

$checks['sales counts exclude unpaid, cancelled, and returned orders across product hubs'] =
    array_reduce($salesViews, static fn(bool $ok, string $source): bool => $ok
        && str_contains($source, 'INNER JOIN orders o ON o.id = oi.order_id')
        && str_contains($source, "IN ('paid', 'completed', 'credit')")
        && str_contains($source, "NOT IN ('cancelled', 'return_initiated', 'returned', 'refunded')"), true);

$checks['product detail sales use verified order totals and eligible order states'] =
    str_contains($productDetail, 'SUM(oi.total_price)')
    && str_contains($productDetail, 'INNER JOIN orders o ON o.id = oi.order_id')
    && str_contains($productDetail, "IN ('paid', 'completed', 'credit')")
    && str_contains($productDetail, "NOT IN ('cancelled', 'return_initiated', 'returned', 'refunded')");

$checks['new arrival filter uses saved curated membership and ordering'] =
    str_contains($view, "WHERE list_type = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC")
    && str_contains($view, "\$newArrivalStatement->execute(['new_arrival'])")
    && str_contains($view, '$newArrivalDataAvailable && isset($newArrivalOrderByProduct[$productId])')
    && str_contains($view, 'data-new-arrival="<?= $isNewArrival ? \'1\' : \'0\' ?>"')
    && str_contains($view, 'data-new-arrival="<?= $cardIsNewArrival ? \'1\' : \'0\' ?>"')
    && str_contains($view, "match = isNewArrival;")
    && str_contains($view, "c.dataset.newArrival === '1'")
    && !str_contains($view, "filterKey === 'new arrival') {\n                match = true;");

$checks['missing price data does not invent a resale margin'] =
    str_contains($view, '$margin = ($rp > 0 && $wp > 0)')
    && str_contains($view, 'Resale margin unavailable: both prices must be saved.')
    && !str_contains($view, ': 35;');

$checks['featured UI state changes only after a successful server response'] =
    str_contains($script, 'if (!res.ok || !data || data.success !== true)')
    && str_contains($script, 'window.syncFeaturedProductState(prodId, newFeaturedVal === 1)')
    && str_contains($script, 'Could not verify featured status. Reload the list before retrying.');

$failures = [];
foreach ($checks as $name => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$passed) $failures[] = $name;
}

echo "\nProduct list control checks: " . (count($checks) - count($failures)) . ' passed, ' . count($failures) . " failed.\n";
exit($failures === [] ? 0 : 1);
