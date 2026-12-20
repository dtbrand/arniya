<?php
/* Require the admin guard before handling WhatsApp requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * templates.php — DT Brand's & Jai Hanuman Tex WhatsApp Message Templates & Meta Cloud API Studio
 * Unified Master HSM Studio & Gateway Diagnostics
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/NotificationManager.php';

use DTBrand\Database;
use DTBrand\NotificationManager;

$page_title = "WhatsApp Templates & Meta Cloud API Studio";
$active_nav = "whatsapp";

$activeTab = isset($_GET['tab']) && $_GET['tab'] === 'gateway' ? 'gateway' : 'templates';
$current_subnav = $activeTab === 'gateway' ? 'gateway' : 'templates';
$canManageTemplates = \DTBrand\AdminSecurityManager::checkCurrentPermission('notifications', 'edit');
$canDeleteTemplates = \DTBrand\AdminSecurityManager::checkCurrentPermission('notifications', 'delete');

NotificationManager::initMockDataIfNeeded();
$waTemplates = NotificationManager::getTemplates(['channel' => 'whatsapp']);
$templateReadStatus = NotificationManager::getLastTemplatesDataStatus();
$waLogs = NotificationManager::getLogs(['channel' => 'whatsapp', 'limit' => 20]);
$logReadStatus = NotificationManager::getLastLogsDataStatus();
$isDemoData = $templateReadStatus === 'demo' || $logReadStatus === 'demo';
$storageReadError = in_array('query_error', [$templateReadStatus, $logReadStatus], true);
$storageUnavailable = in_array('unavailable', [$templateReadStatus, $logReadStatus], true);
$canSaveTemplates = $canManageTemplates && $templateReadStatus === 'database';
$canDeleteTemplates = $canDeleteTemplates && $templateReadStatus === 'database';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WhatsApp Templates &amp; Cloud API Studio — DT Brand's &amp; Jai Hanuman Tex</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/whatsapp/whatsapp.css?v=<?= @filemtime(__DIR__ . '/whatsapp.css') ?: '3.2.1' ?>">
</head>
<body class="wa-suite">
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">

            <!-- Page Header -->
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0;">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                        <span>WhatsApp Templates &amp; Meta Cloud API Studio</span>
                        <span class="adm-badge" style="background:#FAF5E8; color:#705114; font-weight:800; font-size:0.7rem;">DISPATCH UNAVAILABLE</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Saved WhatsApp templates and delivery records. Meta approval and message dispatch require a configured provider.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <button type="button" class="wa-btn-pale" disabled aria-disabled="true" title="Provider health checks are unavailable until a real WhatsApp health client is configured">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                        <span>Health check unavailable</span>
                        <small id="tplLatencyBadge" style="color:#64748B; font-weight:700;">Not configured</small>
                    </button>
                    <a href="/admin/whatsapp/" class="wa-btn-pale" style="text-decoration:none;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Concierge Hub</span>
                    </a>
                </div>
            </div>

            <?php if ($isDemoData): ?>
                <div role="status" style="background:#FFFBEB;border:1px solid #FDE68A;color:#78350F;border-radius:8px;padding:10px 12px;margin-bottom:14px;">Demo template or log examples are shown. Meta approval status and message delivery have not been verified.</div>
            <?php elseif ($storageReadError): ?>
                <div role="alert" style="background:#FEF2F2;border:1px solid #FECACA;color:#991B1B;border-radius:8px;padding:10px 12px;margin-bottom:14px;">WhatsApp template or delivery-log storage returned a query error. Displayed data may be incomplete; check the database schema and permissions.</div>
            <?php elseif ($storageUnavailable): ?>
                <div role="alert" style="background:#FEF2F2;border:1px solid #FECACA;color:#991B1B;border-radius:8px;padding:10px 12px;margin-bottom:14px;">WhatsApp template or delivery-log storage is unavailable. No saved records can be confirmed.</div>
            <?php endif; ?>

            <!-- Unified WhatsApp Tabs -->
            <div style="display:flex; gap:6px; overflow-x:auto; margin-bottom:16px; padding-bottom:4px; border-bottom:1px solid #E2E8F0;">
                <a href="/admin/whatsapp/" class="wa-btn-pale" style="padding:6px 12px; font-size:12px;">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                    <span>Concierge Hub</span>
                </a>
                <a href="/admin/whatsapp/inbox.php" class="wa-btn-pale" style="padding:6px 12px; font-size:12px;"><span>Inbox</span></a>
                <a href="/admin/whatsapp/broadcast.php" class="wa-btn-pale" style="padding:6px 12px; font-size:12px;">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                    <span>Broadcast Studio</span>
                </a>
                <a href="/admin/whatsapp/leads.php" class="wa-btn-pale" style="padding:6px 12px; font-size:12px;">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
                    <span>Lead Pipeline</span>
                </a>
                <a href="/admin/whatsapp/templates.php" class="<?= $activeTab === 'templates' ? 'wa-btn-emerald' : 'wa-btn-pale' ?>" style="padding:6px 12px; font-size:12px;">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="9" y1="21" x2="9" y2="9"></line></svg>
                    <span>Message Templates &amp; HSM</span>
                </a>
                <a href="/admin/whatsapp/templates.php?tab=gateway" class="<?= $activeTab === 'gateway' ? 'wa-btn-emerald' : 'wa-btn-pale' ?>" style="padding:6px 12px; font-size:12px;">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                    <span>Cloud API Gateway</span>
                </a>
            </div>

            <?php if ($activeTab === 'templates'): ?>
            <!-- TAB 1: MESSAGE TEMPLATES & LIVE HSM COMPOSER -->
            <?php if ($canSaveTemplates): ?>
            <section class="adm-card" aria-labelledby="waTemplateEditorHeading" style="background:#fff; border:1px solid #E2E8F0; border-radius:10px; padding:18px; margin-bottom:16px;">
                <div class="adm-card-head" style="margin-bottom:14px; padding-bottom:8px; border-bottom:1px solid #F1F5F9;">
                    <h2 id="waTemplateEditorHeading" class="adm-card-title" style="font-size:15px; font-weight:800; color:#111827; margin:0;">Create or edit a saved WhatsApp template</h2>
                    <p style="margin:6px 0 0; color:#64748B; font-size:12px;">Saves the local template with an audit record. It does not submit to Meta or change approval status.</p>
                </div>
                <form id="waTemplateSaveForm" onsubmit="handleSaveWhatsAppTemplate(event)">
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap:12px;">
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="waSavedTemplateTitle">Template title</label>
                            <input id="waSavedTemplateTitle" name="title" class="wa-input" type="text" maxlength="150" required autocomplete="off" placeholder="Order dispatch update">
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="waSavedTemplateKey">Template key</label>
                            <input id="waSavedTemplateKey" name="template_key" class="wa-input" type="text" maxlength="80" pattern="[A-Za-z0-9_-]*" autocomplete="off" placeholder="Leave blank to generate from title">
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="waSavedTemplateCategory">Category</label>
                            <input id="waSavedTemplateCategory" name="category" class="wa-input" type="text" maxlength="50" value="Marketing" required>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="waSavedTemplateMetaId">Meta template reference (optional)</label>
                            <input id="waSavedTemplateMetaId" name="meta_template_id" class="wa-input" type="text" maxlength="100" autocomplete="off" placeholder="No reference until assigned by Meta">
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="waSavedTemplateStatus">Local availability</label>
                            <select id="waSavedTemplateStatus" name="is_active" class="wa-select">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                        <div class="adm-form-group" style="grid-column:1/-1;">
                            <label class="adm-form-label" for="waSavedTemplateContent">Message template content</label>
                            <textarea id="waSavedTemplateContent" name="content" class="wa-textarea" rows="5" maxlength="65535" required placeholder="Write the reusable message. Use named placeholders such as {{customer_name}}."></textarea>
                        </div>
                    </div>
                    <p id="waTemplateSaveStatus" role="status" aria-live="polite" style="min-height:18px; margin:8px 0; color:#64748B; font-size:12px;"></p>
                    <div style="display:flex; justify-content:flex-end; flex-wrap:wrap; gap:8px;">
                        <button type="button" class="wa-btn-pale" onclick="resetWhatsAppTemplateEditor()">New template</button>
                        <button type="submit" id="waTemplateSaveButton" class="wa-btn-gold">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"></path><path d="M17 21v-8H7v8M7 3v5h8"></path></svg>
                            <span>Save template</span>
                        </button>
                    </div>
                </form>
            </section>
            <?php endif; ?>
            <div class="wa-grid-split" style="display:grid; grid-template-columns:1.2fr 1fr; gap:16px; margin-bottom:20px;">
                
                <!-- Composer & Template Selector -->
                <div class="adm-card" style="background:#fff; border:1px solid #E2E8F0; border-radius:10px; padding:18px; margin-bottom:0;">
                    <div class="adm-card-head" style="margin-bottom:14px; padding-bottom:8px; border-bottom:1px solid #F1F5F9; display:flex; justify-content:space-between; align-items:center;">
                        <h3 class="adm-card-title" style="font-size:14px; font-weight:800; color:#111827; margin:0; display:flex; align-items:center; gap:6px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                            <span>WhatsApp Message Preview</span>
                        </h3>
                        <span class="adm-badge gold" style="font-size:11px;">Preview only</span>
                    </div>

                    <form onsubmit="handleSendTestMessage(event)">
                        <div class="adm-form-group" style="margin-bottom:12px;">
                            <label class="adm-form-label" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Select saved template</label>
                            <select id="waTplSelect" class="wa-select" style="width:100%; height:38px; border:1px solid #CBD5E1; border-radius:6px; font-size:13px; padding:0 10px; box-sizing:border-box;" onchange="DTWhatsApp.applyTemplate('waTplSelect', 'waContent', 'waName', 'mockWaBody')">
                                <?php foreach ($waTemplates as $t): ?>
                                    <option value="<?= htmlspecialchars($t['template_key']) ?>" data-meta="<?= htmlspecialchars($t['meta_template_id'] ?: '') ?>" data-content="<?= htmlspecialchars($t['content']) ?>">
                                        <?= htmlspecialchars($t['title']) ?> (<?= htmlspecialchars($t['meta_template_id'] ?: 'HSM') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:12px;">
                            <div>
                                <label class="adm-form-label" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Customer WhatsApp Number *</label>
                                <input type="text" id="waTo" class="wa-input" value="+91 98201 12345" required style="width:100%; height:38px; border:1px solid #CBD5E1; border-radius:6px; padding:0 10px; font-size:13px; box-sizing:border-box;">
                            </div>
                            <div>
                                <label class="adm-form-label" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Recipient Name</label>
                                <input type="text" id="waName" class="wa-input" value="Priya Sharma (Surat Boutique)" style="width:100%; height:38px; border:1px solid #CBD5E1; border-radius:6px; padding:0 10px; font-size:13px; box-sizing:border-box;" oninput="DTWhatsApp.applyTemplate('waTplSelect', 'waContent', 'waName', 'mockWaBody')">
                            </div>
                        </div>

                        <div class="adm-form-group" style="margin-bottom:14px;">
                            <label class="adm-form-label" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Rendered WhatsApp Content (Synchronized)</label>
                            <textarea id="waContent" class="wa-textarea" rows="4" required style="width:100%; border:1px solid #CBD5E1; border-radius:6px; padding:8px 10px; font-size:12.5px; box-sizing:border-box; resize:none;" oninput="DTWhatsApp.syncMockup('waContent', 'mockWaBody')">Namaste Priya Sharma! 🙏 Your order #DT-88921 for 2 handloom items (Total: ₹4,890) has been placed successfully with DT Brand's. Our master weavers are packaging your order.</textarea>
                        </div>

                        <div style="display:flex; justify-content:flex-end;">
                            <button type="submit" id="btnDispatchWa" class="wa-btn-emerald" style="height:38px;" disabled title="Meta Cloud API dispatch is not configured">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                                <span>Dispatch unavailable</span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Phone Chat Frame Mockup -->
                <div class="wa-phone-container">
                    <div class="wa-phone-notch"></div>
                    <div class="wa-phone-screen">
                        <div class="wa-phone-header">
                            <div class="wa-phone-avatar">DT</div>
                            <div class="wa-phone-meta">
                                <h4>DT Brand's &amp; Jai Hanuman Tex</h4>
                                <span>Illustrative preview &bull; Not a live conversation</span>
                            </div>
                        </div>
                        <div class="wa-phone-body">
                            <div class="wa-chat-bubble wa-bubble-sent">
                                <div id="mockWaBody">Namaste Priya Sharma! 🙏 Your order #DT-88921 for 2 handloom items (Total: ₹4,890) has been placed successfully with DT Brand's. Our master weavers are packaging your order.</div>
                                <div class="wa-bubble-time">
                                    <span>Just now</span>
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#2563EB" stroke-width="2.4"><path d="M18 6L7 17l-5-5"></path><path d="M22 10l-7.5 7.5L13 16"></path></svg>
                                </div>
                            </div>
                        </div>
                        <div class="wa-phone-footer">
                            <input type="text" class="wa-phone-input" placeholder="Type a reply..." readonly value="Customer 1-Tap Response">
                            <button type="button" class="wa-phone-send-btn">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                            </button>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Template Catalog Grid -->
            <div class="adm-card" style="background:#fff; border:1px solid #E2E8F0; border-radius:10px; padding:18px;">
                <div class="adm-card-head" style="margin-bottom:14px; padding-bottom:8px; border-bottom:1px solid #F1F5F9; display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title" style="font-size:14px; font-weight:800; color:#111827; margin:0;">
                        <span>Saved WhatsApp Templates (<?= count($waTemplates) ?>)</span>
                    </h3>
                    <span class="adm-badge gold" style="font-size:11px;">Meta approval not synchronized</span>
                </div>
                <div class="wa-template-grid">
                    <?php if ($waTemplates === []): ?>
                        <div role="status" style="grid-column:1/-1;padding:18px;text-align:center;color:#64748B;">
                            <?= $templateReadStatus === 'database' ? 'No saved WhatsApp templates were found.' : 'WhatsApp templates are unavailable from the current storage source.' ?>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($waTemplates as $tpl): 
                        $cat = strtolower((string)($tpl['category'] ?? 'utility'));
                    ?>
                    <div class="wa-template-card">
                        <div>
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:8px;">
                                <strong style="color:#111827; font-size:13px;"><?= htmlspecialchars($tpl['title']) ?></strong>
                                <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap; justify-content:flex-end;">
                                    <span class="wa-template-pill <?= $cat === 'marketing' ? 'marketing' : 'utility' ?>"><?= ucfirst($cat) ?></span>
                                    <span class="adm-badge <?= !empty($tpl['is_active']) ? 'success' : 'info' ?>" style="font-size:10px;"><?= !empty($tpl['is_active']) ? 'Locally active' : 'Locally inactive' ?></span>
                                </div>
                            </div>
                            <div style="font-size:11.5px; color:#64748B; margin-bottom:8px;">
                                Key: <code><?= htmlspecialchars($tpl['template_key']) ?></code> &bull; Ref: <code><?= htmlspecialchars($tpl['meta_template_id'] ?: 'No Meta reference') ?></code>
                            </div>
                            <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:10px; font-size:12px; line-height:1.45; color:#1E293B; margin-bottom:10px;">
                                <?= nl2br(htmlspecialchars($tpl['content'])) ?>
                            </div>
                        </div>
                        <div style="display:flex; justify-content:space-between; align-items:center; border-top:1px solid #F1F5F9; padding-top:8px;">
                            <span style="font-size:11px; color:#64748B; font-weight:700;">Meta status unverified</span>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <button type="button" class="wa-btn-pale" style="padding:3px 8px; font-size:11px;" onclick="selectTemplateForTest(<?php echo htmlspecialchars(json_encode((string)($tpl['template_key'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">Use Template</button>
                                <?php if ($canSaveTemplates): ?>
                                    <button type="button" class="wa-btn-pale" data-wa-edit-template data-template-key="<?= htmlspecialchars((string)($tpl['template_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-template-title="<?= htmlspecialchars((string)($tpl['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-template-category="<?= htmlspecialchars((string)($tpl['category'] ?? 'Marketing'), ENT_QUOTES, 'UTF-8') ?>" data-template-meta-id="<?= htmlspecialchars((string)($tpl['meta_template_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-template-content="<?= htmlspecialchars((string)($tpl['content'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-template-active="<?= (int)($tpl['is_active'] ?? 1) === 1 ? '1' : '0' ?>" style="padding:3px 8px; font-size:11px;">Edit</button>
                                <?php endif; ?>
                                <?php if ($canDeleteTemplates && (int)($tpl['id'] ?? 0) > 0): ?>
                                    <button type="button" class="wa-btn-pale" data-wa-delete-template="<?= (int)$tpl['id'] ?>" style="padding:3px 8px; font-size:11px;">Delete</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php else: ?>
            <!-- TAB 2: META CLOUD API GATEWAY & DIAGNOSTICS -->
            <div class="adm-card" style="background:#fff; border:1px solid #E2E8F0; border-radius:10px; padding:18px; margin-bottom:18px; border-left:4px solid #15803D;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <div style="display:flex; align-items:center; gap:12px;">
                        <div style="width:40px; height:40px; border-radius:50%; background:#DCFCE7; display:flex; align-items:center; justify-content:center;">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                        </div>
                        <div>
                            <strong style="font-size:0.95rem; color:#111827; display:block;">Official WhatsApp Business Account: +91 70463 63528</strong>
                            <span style="font-size:0.78rem; color:#64748B;">Provider credentials are not validated or used by the message sender.</span>
                        </div>
                    </div>
                    <div style="display:flex; align-items:center; gap:12px;">
                        <span class="adm-badge gold" style="font-weight:700;">Dispatch unavailable</span>
                        <span style="font-size:0.78rem; color:#64748B;">Health: <strong id="gtwLatencyVal" style="color:#B45309;">Not configured</strong></span>
                        <button type="button" class="wa-btn-pale" style="padding:5px 10px; font-size:11px;" disabled aria-disabled="true" title="Provider health checks are unavailable until a real WhatsApp health client is configured">Health check unavailable</button>
                    </div>
                </div>
            </div>

            <!-- Delivery Logs Table -->
            <div class="adm-card" style="background:#fff; border:1px solid #E2E8F0; border-radius:10px; padding:18px;">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; padding-bottom:8px; border-bottom:1px solid #F1F5F9;">
                    <h3 class="adm-card-title" style="font-size:14px; font-weight:800; color:#111827; margin:0;">
                        <span>Meta WhatsApp Cloud API Delivery Logs</span>
                    </h3>
                    <span style="font-size:0.78rem; color:#64748B;">Latest 20 saved WhatsApp log records</span>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>WhatsApp Mobile</th>
                                <th>Message Snippet</th>
                                <th>WAMID / Cloud Ref</th>
                                <th>Status</th>
                                <th>Sent At</th>
                                <th style="text-align:right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($waLogs === []): ?>
                                <tr><td colspan="7" style="padding:18px;text-align:center;color:#64748B;">
                                    <?= $logReadStatus === 'database' ? 'No saved WhatsApp log records were found.' : 'WhatsApp delivery logs are unavailable from the current storage source.' ?>
                                </td></tr>
                            <?php endif; ?>
                            <?php foreach ($waLogs as $l):
                                $logStatus = strtolower(trim((string)($l['status'] ?? 'unknown')));
                                $logStatusBadge = in_array($logStatus, ['sent', 'success', 'delivered'], true)
                                    ? 'success'
                                    : (in_array($logStatus, ['failed', 'error'], true) ? 'danger' : 'gold');
                            ?>
                            <tr>
                                <td><strong style="color:#111827; font-size:13px;"><?= htmlspecialchars($l['recipient_name'] ?: 'Buyer') ?></strong></td>
                                <td><code style="color:#15803D; font-size:12px;"><?= htmlspecialchars($l['recipient']) ?></code></td>
                                <td style="font-size:12px; max-width:280px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?= htmlspecialchars($l['message']) ?></td>
                                <td><code style="font-size:11px; background:#F1F5F9; padding:2px 6px; border-radius:4px;"><?= !empty($l['provider_msg_id']) ? htmlspecialchars(substr((string)$l['provider_msg_id'], 0, 16)) . '…' : 'No provider reference' ?></code></td>
                                <td><span class="adm-badge <?= $logStatusBadge ?>"><?= htmlspecialchars($logStatus) ?></span></td>
                                <td style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars(date('d M H:i', strtotime($l['sent_at']))) ?></td>
                                <td style="text-align:right;">
                                    <span style="font-size:11px;color:#64748B;">Stored log</span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
<script src="/admin/whatsapp/whatsapp.js?v=<?= @filemtime(__DIR__ . '/whatsapp.js') ?: '3.2.1' ?>"></script>
<script>
/* global DTWhatsApp */
function selectTemplateForTest(key) {
    const sel = document.getElementById('waTplSelect');
    if (sel) {
        sel.value = key;
        DTWhatsApp.applyTemplate('waTplSelect', 'waContent', 'waName', 'mockWaBody');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

window.resetWhatsAppTemplateEditor = function resetWhatsAppTemplateEditor() {
    const form = document.getElementById('waTemplateSaveForm');
    if (!form) return;
    form.reset();
    document.getElementById('waSavedTemplateKey').value = '';
    document.getElementById('waSavedTemplateCategory').value = 'Marketing';
    document.getElementById('waSavedTemplateStatus').value = '1';
    document.getElementById('waTemplateEditorHeading').textContent = 'Create or edit a saved WhatsApp template';
    document.getElementById('waTemplateSaveButton').querySelector('span').textContent = 'Save template';
    const status = document.getElementById('waTemplateSaveStatus');
    status.textContent = '';
    status.setAttribute('role', 'status');
    status.style.color = '#64748B';
};

window.editWhatsAppTemplate = function editWhatsAppTemplate(button) {
    const form = document.getElementById('waTemplateSaveForm');
    if (!form || !button) return;
    document.getElementById('waSavedTemplateKey').value = button.dataset.templateKey || '';
    document.getElementById('waSavedTemplateTitle').value = button.dataset.templateTitle || '';
    document.getElementById('waSavedTemplateCategory').value = button.dataset.templateCategory || 'Marketing';
    document.getElementById('waSavedTemplateMetaId').value = button.dataset.templateMetaId || '';
    document.getElementById('waSavedTemplateContent').value = button.dataset.templateContent || '';
    document.getElementById('waSavedTemplateStatus').value = button.dataset.templateActive === '0' ? '0' : '1';
    document.getElementById('waTemplateEditorHeading').textContent = 'Edit saved WhatsApp template';
    document.getElementById('waTemplateSaveButton').querySelector('span').textContent = 'Update template';
    const status = document.getElementById('waTemplateSaveStatus');
    status.textContent = 'Editing the saved local template. Meta approval is not changed.';
    status.setAttribute('role', 'status');
    status.style.color = '#64748B';
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.getElementById('waSavedTemplateTitle').focus({ preventScroll: true });
};

document.querySelectorAll('[data-wa-edit-template]').forEach(button => {
    button.addEventListener('click', () => window.editWhatsAppTemplate(button));
});

document.querySelectorAll('[data-wa-delete-template]').forEach(button => {
    button.addEventListener('click', () => window.deleteWhatsAppTemplate(button));
});

window.deleteWhatsAppTemplate = function deleteWhatsAppTemplate(button) {
    const templateId = button && button.dataset ? button.dataset.waDeleteTemplate : '';
    if (!/^[1-9][0-9]{0,9}$/.test(templateId || '') || Number(templateId) > 2147483647) return;

    DTWhatsApp.confirmAction(
        'Delete WhatsApp template?',
        'This permanently removes the saved local template. Meta approval is not changed.',
        () => {
            button.disabled = true;
            const params = new URLSearchParams();
            params.append('action', 'delete_template');
            params.append('id', templateId);
            window.dtAdminFetch('/api/whatsapp.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            })
            .then(response => response.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Template could not be deleted.');
                DTWhatsApp.showToast('WhatsApp template deleted.', 'success');
                setTimeout(() => window.location.reload(), 500);
            })
            .catch(error => {
                button.disabled = false;
                DTWhatsApp.showToast(error.message || 'Template could not be deleted.', 'error');
            });
        }
    );
};

window.handleSaveWhatsAppTemplate = function handleSaveWhatsAppTemplate(event) {
    event.preventDefault();
    const form = document.getElementById('waTemplateSaveForm');
    const button = document.getElementById('waTemplateSaveButton');
    const status = document.getElementById('waTemplateSaveStatus');
    if (!form || !button || !status) return;

    const params = new URLSearchParams();
    params.append('action', 'save_template');
    params.append('title', document.getElementById('waSavedTemplateTitle').value.trim());
    params.append('template_key', document.getElementById('waSavedTemplateKey').value.trim());
    params.append('category', document.getElementById('waSavedTemplateCategory').value.trim());
    params.append('meta_template_id', document.getElementById('waSavedTemplateMetaId').value.trim());
    params.append('is_active', document.getElementById('waSavedTemplateStatus').value);
    params.append('content', document.getElementById('waSavedTemplateContent').value.trim());

    button.disabled = true;
    status.textContent = 'Saving template and its audit record…';
    status.setAttribute('role', 'status');
    status.style.color = '#64748B';
    window.dtAdminFetch('/api/whatsapp.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: params.toString()
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) throw new Error(data.message || 'Template could not be saved.');
        status.textContent = data.message || 'Template saved.';
        DTWhatsApp.showToast('WhatsApp template saved.', 'success');
        setTimeout(() => window.location.reload(), 700);
    })
    .catch(error => {
        status.textContent = error.message || 'Template could not be saved.';
        status.setAttribute('role', 'alert');
        status.style.color = '#B91C1C';
        DTWhatsApp.showToast(status.textContent, 'error');
    })
    .finally(() => {
        button.disabled = false;
    });
};

function handleSendTestMessage(e) {
    e.preventDefault();
    const to = document.getElementById('waTo').value.trim();
    const name = document.getElementById('waName').value.trim();
    const cont = document.getElementById('waContent').value.trim();
    const btn = document.getElementById('btnDispatchWa');

    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Dispatching via Cloud API…';
    }

    const params = new URLSearchParams();
    params.append('action', 'send_message');
    params.append('phone', to);
    params.append('name', name);
    params.append('message', cont);

    window.dtAdminFetch('/api/whatsapp.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: params.toString()
    })
    .then(r => r.json())
    .then(d => {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = `<span>Dispatch unavailable</span>`;
        }
        if (d.success) {
            DTWhatsApp.showToast('Message dispatch response received.', 'info');
        } else {
            DTWhatsApp.showToast(d.error || 'Failed to dispatch', 'error');
        }
    })
    .catch(() => {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = `<span>Dispatch unavailable</span>`;
        }
        DTWhatsApp.showToast('Message was not sent. The server could not be reached.', 'error');
    });
}
</script>
</body>
</html>
