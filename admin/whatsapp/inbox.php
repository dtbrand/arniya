<?php
/* WhatsApp Cloud API inbound conversation inbox. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

$page_title = 'WhatsApp Inbox';
$active_nav = 'whatsapp';
$current_subnav = 'inbox';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WhatsApp Inbox — DT Brand's &amp; Jai Hanuman Tex</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/whatsapp/whatsapp.css?v=<?= @filemtime(__DIR__ . '/whatsapp.css') ?: '3.2.1' ?>">
</head>
<body class="wa-suite">
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <header class="wa-inbox-page-head">
                <div>
                    <h1 class="adm-page-title">WhatsApp Inbox</h1>
                    <p class="adm-page-subtitle">Inbound messages received and verified by the WhatsApp Cloud API webhook.</p>
                </div>
                <button type="button" class="wa-btn-gold" id="waInboxRefresh">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 7v5h-5"></path><path d="M4 17v-5h5"></path><path d="M5.6 9A7 7 0 0 1 18 6l2 6M4 12l2 6a7 7 0 0 0 12.4-3"></path></svg>
                    <span>Refresh</span>
                </button>
            </header>

            <nav class="wa-inbox-tabs" aria-label="WhatsApp tools">
                <a href="/admin/whatsapp/" class="wa-btn-pale">Concierge Hub</a>
                <a href="/admin/whatsapp/inbox.php" class="wa-btn-emerald" aria-current="page">Inbox</a>
                <a href="/admin/whatsapp/broadcast.php" class="wa-btn-pale">Broadcast Studio</a>
                <a href="/admin/whatsapp/leads.php" class="wa-btn-pale">Lead Pipeline</a>
                <a href="/admin/whatsapp/templates.php" class="wa-btn-pale">Message Templates</a>
                <a href="/admin/whatsapp/templates.php?tab=gateway" class="wa-btn-pale">Cloud API Gateway</a>
            </nav>

            <div class="wa-inbox-notice" role="note">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4M12 8h.01"></path></svg>
                <span>This inbox is read-only. Use <strong>Open in WhatsApp</strong> to reply. Cloud API message sending is not configured here.</span>
            </div>

            <div id="waInboxAlert" class="wa-inbox-alert" role="alert" hidden></div>
            <div class="wa-inbox-shell">
                <aside class="wa-inbox-list-card" aria-label="Conversations">
                    <div class="wa-inbox-list-head">
                        <div>
                            <h2>Conversations</h2>
                            <p id="waInboxConversationCount" aria-live="polite">Loading conversations…</p>
                        </div>
                        <span class="wa-inbox-live-label"><span class="wa-radar-dot" aria-hidden="true"></span> Received</span>
                    </div>
                    <label class="wa-inbox-search-label" for="waInboxSearch">Search loaded conversations</label>
                    <input id="waInboxSearch" class="wa-input wa-inbox-search" type="search" maxlength="120" placeholder="Name, number, or message" autocomplete="off" aria-describedby="waInboxConversationCount">
                    <div id="waInboxConversationList" class="wa-inbox-conversation-list" aria-live="polite">
                        <p class="wa-inbox-empty">Loading conversations…</p>
                    </div>
                    <button type="button" class="wa-btn-pale wa-inbox-more" id="waInboxMoreConversations" hidden>Load older conversations</button>
                </aside>

                <section class="wa-inbox-thread-card" aria-label="Message thread">
                    <header class="wa-inbox-thread-head">
                        <div class="wa-inbox-contact-mark" aria-hidden="true">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                        </div>
                        <div class="wa-inbox-thread-title">
                            <h2 id="waInboxContactName">Select a conversation</h2>
                            <p id="waInboxContactNumber">Inbound WhatsApp messages</p>
                        </div>
                        <a id="waInboxOpenWhatsApp" class="wa-btn-emerald wa-inbox-open-chat" href="#" target="_blank" rel="noopener noreferrer" hidden>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                            <span>Open in WhatsApp</span>
                        </a>
                    </header>
                    <button type="button" class="wa-btn-pale wa-inbox-older-messages" id="waInboxOlderMessages" hidden>Load older messages</button>
                    <div id="waInboxThread" class="wa-inbox-thread" aria-live="polite" aria-relevant="additions text">
                        <p class="wa-inbox-thread-placeholder">Choose a conversation to view its inbound messages.</p>
                    </div>
                    <div class="wa-inbox-thread-foot">Messages shown here were received through the signed Cloud API webhook.</div>
                </section>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
<script src="/admin/whatsapp/inbox.js?v=<?= @filemtime(__DIR__ . '/inbox.js') ?: '1' ?>" defer></script>
</body>
</html>
