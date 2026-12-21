<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * subcategories/edit.php — Rename / Re-parent a Subcategory
 * DT Brand's & Jai Hanuman Tex
 *
 * Previously rendered a static form pre-filled with "Kanjivaram Silk"
 * regardless of the requested id, and its Save button only raised a toast.
 * It now loads the real row, offers the live parent-category list, and
 * POSTs the change to /api/categories.php.
 */
require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/AdminInput.php';

use DTBrand\AdminInput;
use DTBrand\Database;

$page_title = "Edit Subcategory";
$active_nav = "products";
$active_subnav = "subcategories";

$subcat_id = AdminInput::positiveIdFromQuery($_GET, 'id') ?? 0;
$subcat = null;
$parents = [];
$subcategoryLoadError = false;

$pdoEdit = Database::getConnection();
if ($pdoEdit !== null && !Database::isMockMode()) {
    try {
        if ($subcat_id > 0) {
            $rowStmt = $pdoEdit->prepare('SELECT id, name, slug, category_id, description, status FROM subcategories WHERE id = ? LIMIT 1');
            if (!$rowStmt->execute([$subcat_id])) throw new RuntimeException('Subcategory row could not be read.');
            $row = $rowStmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($row)) { $subcat = $row; }
        }
        $parentStmt = $pdoEdit->query("SELECT id, name, status FROM categories ORDER BY (status = 'active') DESC, display_order ASC, name ASC");
        if (!$parentStmt) throw new RuntimeException('Parent category list could not be read.');
        $parents = $parentStmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
        error_log('[SUBCATEGORY ADMIN] Edit form read failed: ' . $e->getMessage());
        $subcat = null;
        $parents = [];
        $subcategoryLoadError = true;
    }
} else {
    $subcategoryLoadError = true;
}

if ($subcat === null) {
    http_response_code($subcategoryLoadError ? 503 : 404);
    exit($subcategoryLoadError ? 'Subcategory data is temporarily unavailable. Reload after the database connection is restored.' : 'The requested subcategory was not found.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit <?= htmlspecialchars((string)$subcat['name']) ?> — DT Brand's Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <style>
    .dt-form-input:focus, .dt-form-select:focus {
        border-color: #D4AF37 !important;
        box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.18) !important;
        outline: none;
    }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding:16px 20px; max-width:760px;">
            <form id="editSubcatForm" onsubmit="return submitEditSubcat(event);">
                <div class="dt-prod-header" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                    <div class="dt-prod-title-group">
                        <h1 style="font-size:22px; font-weight:800; color:#181512; margin:0;">Edit Subcategory <span style="color:#8A681F;">#<?= (int)$subcat['id'] ?></span></h1>
                    </div>
                    <div class="dt-prod-actions" style="display:flex; gap:8px;">
                        <a href="/admin/products/subcategories/" class="adm-btn-secondary">Cancel</a>
                        <button type="submit" class="adm-btn-primary">Save Changes</button>
                    </div>
                </div>
                <div class="adm-card" style="background:#fff; border:1px solid #E2E8F0; border-radius:8px; padding:18px;">
                    <div class="dt-form-group" style="margin-bottom:14px;">
                        <label style="display:block; font-size:12px; font-weight:700; color:#181512; margin-bottom:5px;">Subcategory Name <span style="color:#b32d2e;">*</span></label>
                        <input type="text" id="subcatName" class="dt-form-input" value="<?= htmlspecialchars((string)$subcat['name']) ?>" required style="width:100%; height:36px; padding:0 12px; font-size:13px; border:1px solid #c3c4c7; border-radius:6px; box-sizing:border-box;">
                    </div>
                    <div class="dt-form-group" style="margin-bottom:14px;">
                        <label style="display:block; font-size:12px; font-weight:700; color:#181512; margin-bottom:5px;">Parent Category</label>
                        <select id="subcatParent" class="dt-form-select" style="width:100%; height:36px; padding:0 12px; font-size:13px; border:1px solid #c3c4c7; border-radius:6px; box-sizing:border-box;">
                            <?php foreach ($parents as $p): ?>
                                <?php $parentIsCurrent = (int)$p['id'] === (int)$subcat['category_id']; $parentIsActive = strtolower((string)($p['status'] ?? 'active')) === 'active'; ?>
                                <option value="<?= (int)$p['id'] ?>" <?= $parentIsCurrent ? 'selected' : '' ?> <?= (!$parentIsActive && !$parentIsCurrent) ? 'disabled' : '' ?>><?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?><?= $parentIsActive ? '' : ' (Inactive)' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="dt-form-group" style="margin-bottom:14px;">
                        <label style="display:block; font-size:12px; font-weight:700; color:#181512; margin-bottom:5px;" for="subcatDescription">Description</label>
                        <textarea id="subcatDescription" maxlength="2000" rows="3" class="dt-form-input" style="width:100%; min-height:84px; padding:10px 12px; font-size:13px; border:1px solid #c3c4c7; border-radius:6px; box-sizing:border-box; resize:vertical;"><?= htmlspecialchars((string)($subcat['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                    <div class="dt-form-group" style="margin-bottom:0;">
                        <label style="display:block; font-size:12px; font-weight:700; color:#181512; margin-bottom:5px;">Status</label>
                        <select id="subcatStatus" class="dt-form-select" style="width:100%; height:36px; padding:0 12px; font-size:13px; border:1px solid #c3c4c7; border-radius:6px; box-sizing:border-box;">
                            <option value="active" <?= (($subcat['status'] ?? '') === 'active') ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= (($subcat['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                </div>
            </form>
        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>
<script>
function submitEditSubcat(ev) {
    ev.preventDefault();
    const name = document.getElementById('subcatName').value.trim();
    if (!name) { return false; }

    const params = new URLSearchParams();
    params.append('action', 'update_subcategory');
    params.append('id', <?= (int)$subcat['id'] ?>);
    params.append('name', name);
    params.append('category_id', document.getElementById('subcatParent').value);
    params.append('status', document.getElementById('subcatStatus').value);
    params.append('description', document.getElementById('subcatDescription').value.trim());
    const submitButton = document.querySelector('#editSubcatForm button[type="submit"]');
    if (submitButton) submitButton.disabled = true;
    window.dtAdminFetch('/api/categories.php', { method: 'POST', body: params, credentials: 'same-origin' })
        .then(r => r.json().catch(() => { throw new Error('The server returned an unreadable response.'); }).then(data => ({ response: r, data })))
        .then(({ response, data }) => {
            if (!response.ok || !data || data.success !== true) throw new Error((data && data.message) || 'The subcategory was not saved.');
            if (typeof window.showToast === 'function') window.showToast(data.message || 'Subcategory updated.', 'success');
            setTimeout(() => { window.location.href = '/admin/products/subcategories/'; }, 400);
        })
        .catch(err => {
            if (submitButton) submitButton.disabled = false;
            if (typeof window.showToast === 'function') window.showToast(err && err.message ? err.message : 'The subcategory was not saved.', 'error');
        });
    return false;
}
</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
