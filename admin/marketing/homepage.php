<?php
/**
 * admin/marketing/homepage.php — DT Brand's Homepage Layout & Section Architecture Manager
 * Section 29 Master Content & Marketing Suite
 * DT Brand's & Jai Hanuman Tex
 */

/* Require the admin guard before handling any marketing request. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/ContentManager.php';
require_once __DIR__ . '/_require_live_content_storage.php';
require_once __DIR__ . '/../../src/AdminInput.php';

use DTBrand\Database;
use DTBrand\ContentManager;
use DTBrand\HomepageSectionLayout;
use DTBrand\AdminInput;

$page_title = "Homepage Layout & Sections Manager";
$active_nav = "marketing";
$active_subnav = "homepage";

$message = '';
$error = '';
$homepageCanCreate = \DTBrand\AdminSecurityManager::checkCurrentPermission('marketing', 'create');
$homepageCanEdit = \DTBrand\AdminSecurityManager::checkCurrentPermission('marketing', 'edit');
$homepageCanPublish = \DTBrand\AdminSecurityManager::checkCurrentPermission('marketing', 'publish');
$homepageActions = ['create_section', 'update_section', 'toggle_active', 'save_orders'];
$homepageActiveValues = ['0', '1'];
$parseHomepageOrder = static function (mixed $value): ?int {
    if ($value === null || $value === '') return 0;
    if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]*)$/D', $value)) return null;
    $order = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 99]]);
    return is_int($order) ? $order : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawAction = $_POST['action'] ?? null;
    $action = is_string($rawAction) ? trim($rawAction) : '';
    $hasMalformedHomepageField = false;
    foreach ($_POST as $field => $value) {
        if ($field === 'order' && $action === 'save_orders') continue;
        if (!is_string($value)) {
            $hasMalformedHomepageField = true;
            break;
        }
    }

    if ($hasMalformedHomepageField) {
        $error = 'Invalid form data. Submit each field as a single value and try again.';
    } elseif (!in_array($action, $homepageActions, true)) {
        $error = 'Unsupported homepage action. Reload the page and try again.';
    } else {
        $homepageActionAuthorized = match ($action) {
            'create_section' => $homepageCanCreate && $homepageCanPublish,
            'update_section' => $homepageCanEdit,
            'toggle_active' => $homepageCanPublish,
            'save_orders' => $homepageCanEdit,
        };

        if (!$homepageActionAuthorized) {
            http_response_code(403);
            $error = 'Your account does not have permission to make this homepage change.';
        } elseif ($action === 'create_section') {
            $rawActive = $_POST['is_active'] ?? '1';
            $displayOrder = $parseHomepageOrder($_POST['display_order'] ?? null);
            $data = [
                'section_key' => trim((string)($_POST['section_key'] ?? '')),
                'title' => trim((string)($_POST['title'] ?? '')),
                'subtitle' => trim((string)($_POST['subtitle'] ?? '')),
                'section_type' => trim((string)($_POST['section_type'] ?? 'product_carousel')),
                'display_order' => $displayOrder ?? 0,
                'is_active' => is_string($rawActive) && in_array($rawActive, $homepageActiveValues, true) ? (int)$rawActive : -1,
            ];

            if ($displayOrder === null) {
                $error = 'Display order must be a whole number from 0 to 99.';
            } elseif (!in_array($rawActive, $homepageActiveValues, true)) {
                $error = 'Choose a supported section status.';
            } elseif (!HomepageSectionLayout::supports($data['section_key'], $data['section_type'])) {
                $error = 'Choose a supported storefront section template.';
            } elseif ($data['section_key'] === '' || $data['title'] === '') {
                $error = 'Section key and title are required.';
            } else {
                $newId = ContentManager::createHomepageSection($data);
                if ($newId > 0) {
                    $message = "Homepage section '{$data['title']}' created successfully!";
                } else {
                    $error = 'Homepage section was not created. Choose an available storefront template and reload if another administrator changed the layout.';
                }
            }
        } elseif ($action === 'update_section') {
            if (array_key_exists('is_active', $_POST) && !$homepageCanPublish) {
                http_response_code(403);
                $error = 'Publishing permission is required to change homepage section visibility.';
            } else {
                $id = AdminInput::positiveId($_POST['id'] ?? null);
                $displayOrder = $parseHomepageOrder($_POST['display_order'] ?? null);
                $data = [
                    'title' => trim((string)($_POST['title'] ?? '')),
                    'subtitle' => trim((string)($_POST['subtitle'] ?? '')),
                    'display_order' => $displayOrder ?? 0,
                ];
                $rawActive = $_POST['is_active'] ?? null;
                if ($rawActive !== null && in_array($rawActive, $homepageActiveValues, true)) $data['is_active'] = (int)$rawActive;

                if ($id === null) {
                    $error = 'A valid homepage section ID is required before updating it.';
                } elseif ($displayOrder === null) {
                    $error = 'Display order must be a whole number from 0 to 99.';
                } elseif ($rawActive !== null && !in_array($rawActive, $homepageActiveValues, true)) {
                    $error = 'Choose a supported section status.';
                } elseif (array_key_exists('is_active', $_POST) && !array_key_exists('is_active', $data)) {
                    $error = 'Choose a supported section status.';
                } elseif (ContentManager::updateHomepageSection($id, $data)) {
                    $message = "Section #{$id} updated successfully.";
                } else {
                    $error = "Section #{$id} could not be updated.";
                }
            }
        } elseif ($action === 'toggle_active') {
            $id = AdminInput::positiveId($_POST['id'] ?? null);
            $current = $_POST['current_active'] ?? '1';
            if ($id === null) {
                $error = 'A valid homepage section ID is required before changing its status.';
            } elseif (!in_array($current, $homepageActiveValues, true)) {
                $error = 'Choose a supported section status before changing it.';
            } else {
                $newActive = ($current === '1') ? 0 : 1;
                if (ContentManager::updateHomepageSection($id, ['is_active' => $newActive])) $message = 'Section status toggled.';
                else $error = 'Section status could not be changed.';
            }
        } elseif ($action === 'save_orders') {
            $orders = $_POST['order'] ?? [];
            if (is_array($orders) && count($orders) <= 500) {
                $orderMap = [];
                $validOrderMap = true;
                foreach ($orders as $secId => $ordVal) {
                    $sectionId = (string)$secId;
                    if (!preg_match('/^[1-9][0-9]*$/D', $sectionId)
                        || (!is_string($ordVal) && !is_int($ordVal))
                        || !preg_match('/^(?:0|[1-9][0-9]?)$/D', (string)$ordVal)) {
                        $validOrderMap = false;
                        break;
                    }
                    $orderMap[(int)$sectionId] = (int)$ordVal;
                }
                if ($validOrderMap && ContentManager::reorderHomepageSections($orderMap)) $message = 'Homepage section layout order saved!';
                else $error = 'Homepage section layout order could not be saved. Check the order values and try again.';
            } else {
                $error = 'Homepage section layout order could not be saved. Reload the page and try again.';
            }
        }
    }
}

$sections = ContentManager::getHomepageSections(false);
$contentReadStatus = ContentManager::getReadStatus('homepage_sections');
$existingHomepageKeys = array_fill_keys(array_map(static fn(array $section): string => (string)($section['section_key'] ?? ''), $sections), true);
$availableHomepageSections = array_diff_key(HomepageSectionLayout::definitions(), $existingHomepageKeys);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Homepage Layout &amp; Sections — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <style>
        :root {
            --dt-gold: #D4AF37;
            --dt-gold-dark: #8A681F;
            --dt-obsidian: #111827;
            --dt-surface: #FFFFFF;
            --dt-border: #EAE5D9;
        }

        .dt-section-card {
            background: #FFFFFF;
            border: 1.5px solid var(--dt-border);
            border-radius: 12px;
            padding: 16px 18px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.02);
            transition: all 0.2s ease;
        }
        .dt-section-card:hover {
            border-color: var(--dt-gold);
            transform: translateX(2px);
            box-shadow: 0 4px 14px rgba(184,134,11,0.08);
        }
        .dt-section-card.inactive {
            opacity: 0.6;
            background: #F8FAFC;
        }
        .dt-order-handle {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            background: #FAF5E8;
            color: var(--dt-gold-dark);
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
            border: 1px solid rgba(212,175,55,0.4);
        }
        .dt-section-body {
            flex: 1;
        }
        .dt-section-title {
            font-size: 14px;
            font-weight: 800;
            color: #111827;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .dt-section-sub {
            font-size: 11.5px;
            color: #64748B;
            margin: 2px 0 0 0;
        }
        .dt-btn-gold {
            background: linear-gradient(135deg, #B8860B 0%, #D4AF37 50%, #E6CA65 100%);
            border: 1px solid #8A681F;
            color: #111827;
            font-weight: 800;
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 12px;
            cursor: pointer;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.4), 0 2px 8px rgba(184,134,11,0.35);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }
        .dt-btn-pale {
            background: #FAF5E8;
            border: 1px solid #D4AF37;
            color: #705114;
            font-weight: 700;
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 12px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
        }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <?php dt_content_read_status_notice('homepage sections', $contentReadStatus); ?>
            <?php if (!empty($message)): ?>
                <div style="background:#DCFCE7; border:1px solid #86EFAC; color:#15803D; padding:10px 14px; border-radius:8px; margin-bottom:14px; font-weight:700; font-size:13px; display:flex; align-items:center; gap:8px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                    <span><?php echo htmlspecialchars($message); ?></span>
                </div>
            <?php endif; ?>
            <?php if (!empty($error)): ?>
                <div role="alert" style="background:#FEF2F2;border:1px solid #FCA5A5;color:#B91C1C;padding:10px 14px;border-radius:8px;margin-bottom:14px;font-weight:700;font-size:13px;"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0; font-size:1.45rem; font-weight:800; color:#111827;">
                        <span>Homepage Layout Architecture</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;"><?php echo count($sections); ?> Sections</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Arrange, toggle, and reorder dynamic components displayed on the public storefront homepage.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/marketing/collections.php" class="dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                        <span>Curated Collections</span>
                    </a>
                    <a href="/admin/marketing/curation.php" class="dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                        <span>Product Curation</span>
                    </a>
                    <button type="button" class="dt-btn-gold" onclick="openAddSectionModal()" <?= !$homepageCanCreate || !$homepageCanPublish || $availableHomepageSections === [] || $contentReadStatus !== 'connected' ? 'disabled aria-disabled="true" title="Create and publish permission plus an available storefront template are required."' : '' ?>>
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#111827" stroke-width="2.8"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        <span>+ Add Section</span>
                    </button>
                </div>
            </div>

            <?php if (empty($sections)): ?>
                <div class="adm-card" role="status" style="padding:18px;margin-bottom:16px;color:#64748B;">
                    <?php echo $contentReadStatus === 'connected' ? 'No homepage sections are saved yet.' : 'Homepage sections could not be confirmed; check the database status above.'; ?>
                </div>
            <?php endif; ?>
            <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(dt_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="save_orders">

                <div style="margin-bottom: 16px; display:flex; justify-content:space-between; align-items:center;">
                    <div style="font-size:12px; color:#64748B;">Change the order numbers below and click <strong>Save Layout Order</strong> to update the live storefront hierarchy.</div>
                    <button type="submit" class="dt-btn-gold" <?= !$homepageCanEdit ? 'disabled aria-disabled="true" title="Marketing edit permission is required."' : '' ?>>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                        <span>Save Layout Order</span>
                    </button>
                </div>

                <?php foreach ($sections as $sec): ?>
                    <?php
                        $sId = (int)($sec['id'] ?? 0);
                        $sOrder = (int)($sec['display_order'] ?? 0);
                        $sKey = htmlspecialchars($sec['section_key'] ?? '');
                        $sTitle = htmlspecialchars($sec['title'] ?? '');
                        $sSub = htmlspecialchars($sec['subtitle'] ?? '');
                        $sType = htmlspecialchars($sec['section_type'] ?? 'product_carousel');
                        $sActive = (int)($sec['is_active'] ?? 1);
                        $sRendered = HomepageSectionLayout::supports((string)($sec['section_key'] ?? ''), (string)($sec['section_type'] ?? ''));
                    ?>
                    <div class="dt-section-card <?php echo $sActive === 1 ? '' : 'inactive'; ?>">
                        <div class="dt-order-handle">
                            #<?php echo $sOrder; ?>
                        </div>
                        <div style="width:70px;">
                            <input type="number" name="order[<?php echo $sId; ?>]" value="<?php echo $sOrder; ?>" min="0" max="99" style="width:100%; height:32px; text-align:center; border:1px solid #CBD5E1; border-radius:6px; font-weight:800; font-size:13px;">
                        </div>
                        <div class="dt-section-body">
                            <h4 class="dt-section-title">
                                <span><?php echo $sTitle; ?></span>
                                <span class="adm-badge gold" style="font-size:10px;"><?php echo $sKey; ?></span>
                                <span class="adm-badge" style="background:#EFF6FF; color:#1D4ED8; font-size:10px;"><?php echo $sType; ?></span>
                                <span class="adm-badge <?= $sRendered ? 'gold' : 'warning' ?>" style="font-size:10px;"><?= $sRendered ? 'Connected to storefront' : 'No storefront template' ?></span>
                            </h4>
                            <p class="dt-section-sub"><?php echo $sSub ?: 'No subtitle specified'; ?></p>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <button type="button" class="dt-btn-pale" <?= !$sRendered || !$homepageCanEdit ? 'disabled title="A connected storefront template and marketing edit permission are required."' : '' ?> style="font-size:11.5px;" onclick='openEditSectionModal(<?php echo htmlspecialchars(json_encode($sec, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, "UTF-8"); ?>)'>
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                <span>Edit</span>
                            </button>
                            <button type="submit" form="formToggle-<?php echo $sId; ?>" class="dt-btn-pale" <?= !$sRendered || !$homepageCanPublish ? 'disabled title="A connected storefront template and publish permission are required."' : '' ?> style="font-size:11.5px;">
                                <?php echo $sActive === 1 ? 'Disable' : 'Enable'; ?>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </form>

            <?php foreach ($sections as $sec): ?>
                <?php $sId = (int)($sec['id'] ?? 0); $sActive = (int)($sec['is_active'] ?? 1); ?>
                <form id="formToggle-<?php echo $sId; ?>" method="POST" style="display:none;">
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?php echo $sId; ?>">
                    <input type="hidden" name="current_active" value="<?php echo $sActive; ?>">
                </form>
            <?php endforeach; ?>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<!-- Add / Edit Section Modal -->
<div id="sectionModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.55); z-index:99999; align-items:center; justify-content:center; backdrop-filter:blur(4px);">
    <div style="background:#FFFFFF; border-radius:12px; width:95%; max-width:480px; padding:22px; border:1.5px solid var(--dt-gold);">
        <h3 id="secModalHeading" style="margin:0 0 14px 0; font-size:1.15rem; font-weight:800; color:#181512; display:flex; align-items:center; gap:8px;">
            <span>Add Homepage Section</span>
        </h3>
        <form method="POST" id="secForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(dt_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" id="secFormAction" value="create_section">
            <input type="hidden" name="id" id="secId" value="">
            <div style="display:flex; flex-direction:column; gap:12px;">
                <div id="divSecKey">
                    <label style="font-size:0.75rem; font-weight:700; color:#181512; display:block; margin-bottom:4px;">Section Key * (Unique Identifier)</label>
                    <select name="section_key" id="secKey" required style="width:100%; height:36px; border:1.5px solid #CBD5E1; border-radius:6px; padding:0 10px; font-weight:600; box-sizing:border-box;">
                        <option value="">Choose a storefront section</option>
                        <?php foreach ($availableHomepageSections as $key => $definition): ?>
                            <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" data-default-title="<?= htmlspecialchars($definition['title'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($definition['title'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.75rem; font-weight:700; color:#181512; display:block; margin-bottom:4px;">Display Title *</label>
                    <input type="text" name="title" id="secTitle" required placeholder="e.g. Royal Wedding Silks" style="width:100%; height:36px; border:1.5px solid #CBD5E1; border-radius:6px; padding:0 10px; font-weight:600; box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:0.75rem; font-weight:700; color:#181512; display:block; margin-bottom:4px;">Subtitle</label>
                    <input type="text" name="subtitle" id="secSubtitle" placeholder="e.g. Pure Zari & Traditional Weaves" style="width:100%; height:36px; border:1.5px solid #CBD5E1; border-radius:6px; padding:0 10px; font-weight:600; box-sizing:border-box;">
                </div>
                <div id="divSecType">
                    <label style="font-size:0.75rem; font-weight:700; color:#181512; display:block; margin-bottom:4px;">Section Type</label>
                    <input type="hidden" name="section_type" id="secType" value="">
                    <span id="secTypeLabel" style="display:block;padding:9px 10px;border:1px solid #CBD5E1;border-radius:6px;color:#64748B;font-size:0.8rem;">Choose a storefront section template.</span>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label style="font-size:0.75rem; font-weight:700; color:#181512; display:block; margin-bottom:4px;">Display Order</label>
                        <input type="number" name="display_order" id="secOrder" value="1" min="0" max="99" style="width:100%; height:36px; border:1.5px solid #CBD5E1; border-radius:6px; padding:0 10px; font-weight:600; box-sizing:border-box;">
                    </div>
                    <div id="divSecActive">
                        <label style="font-size:0.75rem; font-weight:700; color:#181512; display:block; margin-bottom:4px;">Status</label>
                        <select name="is_active" id="secActive" style="width:100%; height:36px; border:1.5px solid #CBD5E1; border-radius:6px; padding:0 8px; font-weight:600;">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div style="margin-top:16px; display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" class="dt-btn-pale" onclick="closeSectionModal()">Cancel</button>
                <button type="submit" class="dt-btn-gold" id="btnSecSubmit" <?= (!$homepageCanEdit && (!$homepageCanCreate || !$homepageCanPublish)) ? 'disabled aria-disabled="true" title="Section create or edit permission is required."' : '' ?>>Save Section</button>
            </div>
        </form>
    </div>
</div>

<script>
window.HOMEPAGE_SECTION_PERMISSIONS = <?= json_encode(['create' => $homepageCanCreate, 'edit' => $homepageCanEdit, 'publish' => $homepageCanPublish]) ?>;
window.HOMEPAGE_SECTION_DEFINITIONS = <?= json_encode($availableHomepageSections, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
document.getElementById('secKey')?.addEventListener('change', function() {
    var definition = window.HOMEPAGE_SECTION_DEFINITIONS[this.value] || null;
    var typeInput = document.getElementById('secType');
    var typeLabel = document.getElementById('secTypeLabel');
    if (typeInput) typeInput.value = definition ? definition.section_type : '';
    if (typeLabel) typeLabel.textContent = definition ? definition.section_type.replace(/_/g, ' ') : 'Choose a storefront section template.';
    var titleInput = document.getElementById('secTitle');
    var previousDefaultTitle = window.HOMEPAGE_SECTION_DEFAULT_TITLE || '';
    if (titleInput && definition && (!titleInput.value.trim() || titleInput.value === previousDefaultTitle)) titleInput.value = definition.title;
    window.HOMEPAGE_SECTION_DEFAULT_TITLE = definition ? definition.title : '';
});

function openAddSectionModal() {
    document.getElementById('secModalHeading').textContent = 'Add Homepage Section';
    document.getElementById('secFormAction').value = 'create_section';
    document.getElementById('secId').value = '';
    document.getElementById('divSecKey').style.display = 'block';
    document.getElementById('divSecType').style.display = 'block';
    document.getElementById('divSecActive').style.display = 'block';
    document.getElementById('secActive').disabled = false;
    document.getElementById('secKey').value = '';
    document.getElementById('secType').value = '';
    document.getElementById('secTypeLabel').textContent = 'Choose a storefront section template.';
    document.getElementById('secTitle').value = '';
    window.HOMEPAGE_SECTION_DEFAULT_TITLE = '';
    document.getElementById('secSubtitle').value = '';
    document.getElementById('secOrder').value = '10';
    document.getElementById('secActive').value = '1';
    document.getElementById('btnSecSubmit').textContent = 'Create Section';
    document.getElementById('sectionModal').style.display = 'flex';
}

function openEditSectionModal(sec) {
    document.getElementById('secModalHeading').textContent = 'Edit Section: ' + (sec.title || '');
    document.getElementById('secFormAction').value = 'update_section';
    document.getElementById('secId').value = sec.id || '';
    document.getElementById('divSecKey').style.display = 'none';
    document.getElementById('divSecType').style.display = 'none';
    document.getElementById('secTitle').value = sec.title || '';
    document.getElementById('secSubtitle').value = sec.subtitle || '';
    document.getElementById('secOrder').value = sec.display_order || '0';
    document.getElementById('divSecActive').style.display = 'none';
    document.getElementById('secActive').disabled = true;
    document.getElementById('btnSecSubmit').textContent = 'Update Section';
    document.getElementById('sectionModal').style.display = 'flex';
}

function closeSectionModal() {
    document.getElementById('sectionModal').style.display = 'none';
}
</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
