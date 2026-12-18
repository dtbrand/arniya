<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/Database.php';

/**
 * collection-table.php — Persisted curated collection records.
 */
$collectionRows = [];
$collectionLoadError = false;
$collectionDb = \DTBrand\Database::getConnection();
if ($collectionDb !== null && !\DTBrand\Database::isMockMode()) {
    try {
        $collectionRows = $collectionDb->query(
            'SELECT id, title, slug, tagline, image_url, badge, display_order, is_active, product_ids_json FROM curated_collections ORDER BY display_order ASC, id ASC'
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Throwable $e) {
        $collectionLoadError = true;
    }
}
$collectionEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$collectionCount = count($collectionRows);
$activeCollectionCount = count(array_filter($collectionRows, static fn(array $row): bool => (int)($row['is_active'] ?? 0) === 1));
?>
<div class="dt-cat-card">
    <div class="dt-cat-card-header">
        <h3 class="dt-cat-card-title">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
            <span>Curated Collections (<?= $activeCollectionCount ?> active of <?= $collectionCount ?>)</span>
        </h3>
        <div style="display:flex; gap:6px; align-items:center;">
            <a href="/admin/catalogue/collections/add.php" class="dt-btn-action-sm gold" style="height:28px; padding:0 12px; font-size:11px;">
                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.8"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                <span>Add Collection</span>
            </a>
        </div>
    </div>

    <div class="dt-cat-table-wrap">
        <table class="dt-cat-table" id="collListTable">
            <thead>
                <tr>
                    <th style="width:30px; text-align:center;"><input type="checkbox" onchange="window.DT_CATALOGUE.toggleSelectAll(this, 'coll-row-chk')" aria-label="Select all collections"></th>
                    <th style="width:50px;">Image</th>
                    <th>Collection Name</th>
                    <th>Slug</th>
                    <th>Assigned Products</th>
                    <th>Badge</th>
                    <th>Order</th>
                    <th>Status</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($collectionLoadError): ?>
                    <tr><td colspan="9" style="padding:18px; color:#B45309;">Collection data could not be loaded. Check the database connection and curated_collections table.</td></tr>
                <?php elseif (!$collectionRows): ?>
                    <tr><td colspan="9" style="padding:18px; color:#64748b;">No collections have been saved yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($collectionRows as $collection):
                        $collectionId = (int)($collection['id'] ?? 0);
                        $collectionTitle = (string)($collection['title'] ?? 'Untitled collection');
                        $collectionSlug = (string)($collection['slug'] ?? '');
                        $collectionImage = (string)($collection['image_url'] ?? '');
                        $collectionBadge = trim((string)($collection['badge'] ?? ''));
                        $productIds = json_decode((string)($collection['product_ids_json'] ?? '[]'), true);
                        $assignedCount = is_array($productIds) ? count(array_unique(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0))) : 0;
                        $isActive = (int)($collection['is_active'] ?? 0) === 1;
                    ?>
                    <tr id="coll-row-<?= $collectionId ?>" data-status="<?= $isActive ? 'active' : 'inactive' ?>">
                        <td style="text-align:center;"><input type="checkbox" class="coll-row-chk" value="<?= $collectionId ?>" aria-label="Select <?= $collectionEscape($collectionTitle) ?>"></td>
                        <td><?php if ($collectionImage !== ''): ?><img src="<?= $collectionEscape($collectionImage) ?>" alt="" onerror="this.src='/assets/images/no-image.svg';" style="width:40px; height:28px; border-radius:3px; object-fit:cover;"><?php else: ?><span style="color:#64748b;">—</span><?php endif; ?></td>
                        <td>
                            <a href="/admin/catalogue/collections/view.php?id=<?= $collectionId ?>" style="font-weight:700; color:#181512; text-decoration:none; font-size:12.5px;"><?= $collectionEscape($collectionTitle) ?></a>
                            <?php if (!empty($collection['tagline'])): ?><div style="font-size:11px; color:#64748b;"><?= $collectionEscape($collection['tagline']) ?></div><?php endif; ?>
                        </td>
                        <td><code style="font-size:11px; background:#f1f5f9; padding:2px 5px; border-radius:3px;"><?= $collectionEscape($collectionSlug) ?></code></td>
                        <td><strong><?= $assignedCount ?> products</strong></td>
                        <td><?= $collectionBadge !== '' ? $collectionEscape($collectionBadge) : '—' ?></td>
                        <td><?= (int)($collection['display_order'] ?? 0) ?></td>
                        <td><span class="dt-badge <?= $isActive ? 'green' : 'red' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span></td>
                        <td style="text-align:right;"><a href="/admin/catalogue/collections/view.php?id=<?= $collectionId ?>" class="dt-btn-action-sm pale-gold" style="height:24px; padding:0 8px; font-size:11px;">View</a> <a href="/admin/catalogue/collections/edit.php?id=<?= $collectionId ?>" class="dt-btn-action-sm pale-gold" style="height:24px; padding:0 8px; font-size:11px;">Edit</a></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
