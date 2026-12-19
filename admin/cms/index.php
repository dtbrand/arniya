<?php
/* Require the admin guard before editing site content. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * index.php - DT Brand's Admin Cms Module
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';

use DTBrand\Database;

$page_title = "CMS Content & Policy Pages Manager";
$active_nav = "cms";
$cmsCanCreate = \DTBrand\AdminSecurityManager::checkCurrentPermission('marketing', 'create');
$cmsCanEdit = \DTBrand\AdminSecurityManager::checkCurrentPermission('marketing', 'edit');
$cmsCanPublish = \DTBrand\AdminSecurityManager::checkCurrentPermission('marketing', 'publish');

$cmsPages = [];
$cmsDataStatus = Database::isMockMode() ? 'demo' : 'unavailable';
$cmsPageTypes = [
    '/about-us' => 'Brand Story (managed in About editor)',
    'about-us' => 'Brand Story (managed in About editor)',
    '/wholesale-policy' => 'B2B Policy',
    '/return-policy' => 'Customer Policy',
    '/privacy-policy' => 'Compliance',
    '/shipping-policy' => 'Logistics',
];
$pdo = Database::getConnection();
if ($pdo !== null && !Database::isMockMode()) {
    try {
        $stmt = $pdo->query("SELECT id, slug, title, content, status, updated_at FROM cms_pages ORDER BY id ASC");
        $dbRows = $stmt ? ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
        $cmsDataStatus = 'database';
        foreach ($dbRows as $row) {
            $updatedAt = !empty($row['updated_at']) ? strtotime((string)$row['updated_at']) : false;
            $pageSlug = (string)($row['slug'] ?? '');
            $pageStatus = strtolower(trim((string)($row['status'] ?? '')));
            $publicPageUrl = $pageStatus === 'published'
                && preg_match('~^/?[A-Za-z0-9][A-Za-z0-9/_-]*$~D', $pageSlug)
                && !str_contains($pageSlug, '..') && !str_contains($pageSlug, '//')
                ? (strtolower(trim($pageSlug, '/')) === 'about-us'
                    ? '/about-us'
                    : '/cms-page.php?' . http_build_query(['slug' => $pageSlug], '', '&', PHP_QUERY_RFC3986))
                : null;
            $cmsPages[] = [
                'id' => (int)($row['id'] ?? 0),
                'title' => (string)($row['title'] ?? ''),
                'slug' => (string)($row['slug'] ?? ''),
                'content' => (string)($row['content'] ?? ''),
                'type' => $cmsPageTypes[(string)($row['slug'] ?? '')] ?? 'CMS Page',
                'view_url' => $publicPageUrl,
                'last_modified' => $updatedAt !== false ? date('d M Y', $updatedAt) : 'Not recorded',
                'status' => trim((string)($row['status'] ?? '')) !== '' ? ucfirst((string)$row['status']) : 'Unknown',
            ];
        }
    } catch (\Throwable $e) {
        $cmsDataStatus = 'query_error';
        error_log('Admin CMS page list could not be read: ' . $e->getMessage());
    }
}
$cmsPublishedCount = count(array_filter($cmsPages, static fn(array $page): bool => strtolower($page['status']) === 'published'));
$cmsOtherStatusCount = count($cmsPages) - $cmsPublishedCount;
$cmsLatestUpdate = 'Not recorded';
if ($cmsDataStatus === 'database') {
    $timestamps = [];
    foreach ($cmsPages as $page) {
        if ($page['last_modified'] === 'Not recorded') continue;
        $stamp = strtotime((string)$page['last_modified']);
        if ($stamp !== false) $timestamps[] = $stamp;
    }
    if ($timestamps) $cmsLatestUpdate = date('d M Y', max($timestamps));
}
$cmsCountLabel = $cmsDataStatus === 'database' ? number_format(count($cmsPages)) : 'N/A';
$cmsPublishedLabel = $cmsDataStatus === 'database' ? number_format($cmsPublishedCount) : 'N/A';
$cmsOtherLabel = $cmsDataStatus === 'database' ? number_format($cmsOtherStatusCount) : 'N/A';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CMS Content &amp; Policy Pages Manager - DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>CMS Content &amp; Policy Pages Manager</span>
                        <span class="adm-badge <?= $cmsDataStatus === 'database' ? 'gold' : 'warning' ?>"><?= $cmsDataStatus === 'database' ? $cmsCountLabel . ' Saved Pages' : 'CMS data ' . strtoupper($cmsDataStatus) ?></span>
                    </h1>
                    <p class="adm-page-subtitle">Rows and counts reflect saved CMS records only. Opening this page does not create or publish content.</p>
                </div>
                <div class="adm-page-actions">
                    <?php if ($cmsCanCreate): ?>
                        <button type="button" class="dt-btn dt-btn-gold" data-id="0" data-slug="" data-title="" data-content="" data-status="draft" onclick="window.openCmsPageModal(this)">Create CMS Page</button>
                    <?php endif; ?>
                    <a href="/admin" class="adm-btn-secondary dt-btn dt-btn-pale"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:4px;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>Back to Main Console</a>
                </div>
            </div>

            <!-- Saved CMS record metrics -->
            <div class="adm-kpi-grid">
                <div class="adm-kpi-card"><div class="adm-kpi-top"><span class="adm-kpi-label">Saved CMS Pages</span><div class="adm-kpi-icon-box"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg></div></div><div class="adm-kpi-val"><?= htmlspecialchars($cmsCountLabel, ENT_QUOTES, 'UTF-8') ?></div><div class="adm-kpi-bottom"><span class="adm-kpi-delta"><?= $cmsDataStatus === 'database' ? 'Saved database rows' : 'Database records unavailable' ?></span></div></div>
                <div class="adm-kpi-card"><div class="adm-kpi-top"><span class="adm-kpi-label">Published Status</span><div class="adm-kpi-icon-box"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><polyline points="20 6 9 17 4 12"></polyline></svg></div></div><div class="adm-kpi-val"><?= htmlspecialchars($cmsPublishedLabel, ENT_QUOTES, 'UTF-8') ?></div><div class="adm-kpi-bottom"><span class="adm-kpi-delta">Rows marked published in storage</span></div></div>
                <div class="adm-kpi-card"><div class="adm-kpi-top"><span class="adm-kpi-label">Other Statuses</span><div class="adm-kpi-icon-box"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#B45309" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg></div></div><div class="adm-kpi-val"><?= htmlspecialchars($cmsOtherLabel, ENT_QUOTES, 'UTF-8') ?></div><div class="adm-kpi-bottom"><span class="adm-kpi-delta">Not marked published</span></div></div>
                <div class="adm-kpi-card"><div class="adm-kpi-top"><span class="adm-kpi-label">Latest Saved Update</span><div class="adm-kpi-icon-box"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg></div></div><div class="adm-kpi-val" style="font-size:14px;"><?= htmlspecialchars($cmsDataStatus === 'database' ? $cmsLatestUpdate : 'N/A', ENT_QUOTES, 'UTF-8') ?></div><div class="adm-kpi-bottom"><span class="adm-kpi-delta">Based on saved update timestamps</span></div></div>
            </div>

            <!-- Module Specific Interactive Content -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span>Saved CMS Pages</span></h3>
                    <a href="/admin/cms/homepage.php" class="dt-btn dt-btn-pale" style="text-decoration:none;">Open homepage editor</a>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Page Title</th>
                                <th>URL Slug</th>
                                <th>Policy Category</th>
                                <th>Last Modified</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($cmsDataStatus !== 'database'): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:#64748B;">CMS records are <?= htmlspecialchars(str_replace('_', ' ', $cmsDataStatus), ENT_QUOTES, 'UTF-8') ?>. No sample pages are shown or written.</td></tr>
                            <?php elseif (empty($cmsPages)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:#64748B;">No CMS page records are saved yet. This page will not seed content automatically.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($cmsPages as $p): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($p['title']) ?></strong></td>
                                    <td><code style="font-size:11.5px; background:#FAF5E8; padding:2px 6px; border-radius:4px; color:#8A681F; font-weight:700; border:1px solid #D4AF37;"><?= htmlspecialchars($p['slug']) ?></code></td>
                                    <td><span class="adm-badge gold"><?= htmlspecialchars($p['type']) ?></span></td>
                                    <td><small style="color:#7A7266;"><?= htmlspecialchars($p['last_modified']) ?></small></td>
                                    <td><span class="adm-badge <?= strtolower($p['status']) === 'published' ? 'success' : 'warning' ?>"><?= htmlspecialchars($p['status']) ?></span></td>
                                    <td>
                                        <div style="display:flex; gap:6px;">
                                            <?php if ($p['view_url'] !== null): ?>
                                                <a href="<?= htmlspecialchars($p['view_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="dt-btn dt-btn-pale" style="height:26px; padding:0 8px; font-size:11px; text-decoration:none;">View</a>
                                            <?php else: ?><span title="Only safely validated published CMS pages can be viewed publicly" style="font-size:11px;color:#64748B;">Not publicly available</span><?php endif; ?>
                                            <?php if (in_array(strtolower($p['status']), ['published', 'draft', 'archived'], true)): ?>
                                            <?php if ($cmsCanEdit && (strtolower($p['status']) !== 'published' || $cmsCanPublish)): ?>
                                            <button type="button" class="dt-btn dt-btn-pale" style="height:26px; padding:0 8px; font-size:11px;"
                                                data-id="<?= (int)$p['id'] ?>"
                                                data-slug="<?= htmlspecialchars($p['slug'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-title="<?= htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-content="<?= htmlspecialchars((string)($p['content'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= htmlspecialchars(strtolower((string)($p['status'] ?? 'unknown')), ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="window.openCmsPageModal(this)">Edit</button>
                                            <?php else: ?><span title="Editing this page requires marketing edit permission and publish permission for published content" style="font-size:11px;color:#64748B;">Edit unavailable</span><?php endif; ?>
                                            <?php else: ?><span title="This status is not editable in the CMS form" style="font-size:11px;color:#64748B;">Edit unavailable</span><?php endif; ?>
                                        </div>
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
<div id="cmsPageEditorModal" role="dialog" aria-modal="true" aria-labelledby="cmsPageEditorTitle" style="display:none; position:fixed; inset:0; background:rgba(17,24,39,0.55); z-index:99999; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border-radius:12px; max-width:560px; width:100%; max-height:90vh; overflow:auto; border:1.5px solid #D4AF37; box-shadow:0 24px 50px rgba(0,0,0,0.3);">
        <div style="padding:14px 18px; background:#181512; color:#D4AF37; display:flex; justify-content:space-between; align-items:center;">
            <strong id="cmsPageEditorTitle" style="font-size:14px;">Edit CMS Page</strong>
            <button type="button" aria-label="Close CMS editor" onclick="window.closeCmsPageModal()" style="background:none;border:none;color:#FAF5E8;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <form id="cmsPageEditorForm" onsubmit="return window.saveCmsPageModal(event)" style="padding:18px; display:flex; flex-direction:column; gap:12px;">
            <input type="hidden" id="cmsEditId" value="0">
            <div>
                <label for="cmsEditSlug" style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">URL Slug</label>
                <input type="text" id="cmsEditSlug" class="adm-form-input" maxlength="100" pattern="/?[A-Za-z0-9][A-Za-z0-9/_-]*" placeholder="/shipping-policy" required>
                <small id="cmsEditSlugHint" style="display:block;margin-top:4px;color:#64748B;">Use letters, numbers, hyphens, underscores, and path slashes.</small>
            </div>
            <div>
                <label for="cmsEditTitle" style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Page Title</label>
                <input type="text" id="cmsEditTitle" class="adm-form-input" maxlength="255" required>
            </div>
            <div>
                <label for="cmsEditContent" style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Content Body</label>
                <textarea id="cmsEditContent" class="adm-form-textarea" rows="8" maxlength="1048576"></textarea>
                <small style="display:block;margin-top:4px;color:#64748B;">Plain text only. Line breaks are preserved; HTML is shown as text.</small>
            </div>
            <div>
                <label for="cmsEditStatus" style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Status</label>
                <select id="cmsEditStatus" class="adm-form-select">
                    <option value="published" <?= $cmsCanPublish ? '' : 'disabled' ?>>Published</option>
                    <option value="draft">Draft</option>
                    <option value="archived">Archived</option>
                </select>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:6px;">
                <button type="button" class="dt-btn dt-btn-pale" onclick="window.closeCmsPageModal()">Cancel</button>
                <button type="submit" id="cmsPageSaveButton" class="dt-btn dt-btn-gold">Save CMS Page</button>
            </div>
        </form>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
<script>
window.openCmsPageModal = function(btn) {
    var id = Number(btn.dataset.id || 0);
    document.getElementById('cmsEditId').value = String(id);
    document.getElementById('cmsEditSlug').value = btn.dataset.slug || '';
    document.getElementById('cmsEditSlug').readOnly = id > 0;
    document.getElementById('cmsEditSlugHint').textContent = id > 0 ? 'Saved page slugs are fixed after creation.' : 'Use letters, numbers, hyphens, underscores, and path slashes.';
    document.getElementById('cmsEditTitle').value = btn.dataset.title || '';
    document.getElementById('cmsEditContent').value = btn.dataset.content || '';
    var st = (btn.dataset.status || 'draft').toLowerCase();
    document.getElementById('cmsEditStatus').value = (st === 'draft' || st === 'archived' || st === 'published') ? st : 'draft';
    document.getElementById('cmsPageEditorTitle').textContent = id > 0 ? 'Edit CMS Page' : 'Create CMS Page';
    document.getElementById('cmsPageEditorModal').style.display = 'flex';
    document.getElementById('cmsEditSlug').focus();
};
window.closeCmsPageModal = function() {
    document.getElementById('cmsPageEditorModal').style.display = 'none';
};
window.saveCmsPageModal = function(e) {
    if (e) e.preventDefault();
    var form = document.getElementById('cmsPageEditorForm');
    var saveButton = document.getElementById('cmsPageSaveButton');
    if (!form || !form.reportValidity() || !saveButton || saveButton.disabled) return false;
    saveButton.disabled = true;
    window.dtAdminFetch('/api/content.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'save_cms_page',
            id: Number(document.getElementById('cmsEditId').value || 0),
            slug: document.getElementById('cmsEditSlug').value,
            title: document.getElementById('cmsEditTitle').value.trim(),
            content: document.getElementById('cmsEditContent').value,
            status: document.getElementById('cmsEditStatus').value
        })
    })
    .then(function(response) {
        return response.json().catch(function() { return null; }).then(function(data) {
            if (!response.ok || !data || data.success !== true) {
                throw new Error((data && data.message) || ('CMS page save failed (HTTP ' + response.status + ').'));
            }
            return data;
        });
    })
    .then(function(res) {
        window.closeCmsPageModal();
        if (typeof window.showToast === 'function') window.showToast(res.message || 'CMS page saved.', 'success');
        setTimeout(function() { window.location.reload(); }, 1600);
    })
    .catch(function(error) {
        saveButton.disabled = false;
        if (typeof window.showToast === 'function') window.showToast(error.message || 'Network error saving CMS page.', 'error');
    });
    return false;
};

</script>
</body>
</html>
