<?php
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) { http_response_code(503); exit('Admin access guard is unavailable.'); }
require_once $__dtg;
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/AdminSecurityManager.php';

use DTBrand\Database;
use DTBrand\AdminSecurityManager;

$page_title = 'B2B Wallet Requests';
$active_nav = 'payments';
$active_subnav = 'wallet-requests';
$canView = AdminSecurityManager::checkCurrentPermission('payments', 'view');
$canApprove = AdminSecurityManager::checkCurrentPermission('payments', 'approve');
$requests = [];
$pdo = Database::getConnection();
if (!$canView) { http_response_code(403); exit('You do not have permission to view payment requests.'); }
if ($pdo !== null && !Database::isMockMode()) {
    try {
        $stmt = $pdo->query("SELECT wt.id, wt.customer_id, wt.transaction_type, wt.amount, wt.reference_note, wt.status, wt.created_at, c.name AS customer_name, c.business_name, c.phone FROM wallet_transactions wt INNER JOIN customers c ON c.id = wt.customer_id WHERE wt.status = 'pending' AND wt.transaction_type IN ('credit', 'payout') ORDER BY wt.id ASC LIMIT 200");
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { error_log('Admin B2B wallet request list failed: ' . $e->getMessage()); }
}
$csrf = function_exists('dt_csrf_token') ? dt_csrf_token() : '';
$h = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= $h($csrf) ?>">
    <title>B2B Wallet Requests | DT Brand's Admin</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= (int)(@filemtime(__DIR__ . '/../assets/css/admin.css') ?: 1) ?>">
    <style>
        .wallet-request-list{display:grid;gap:12px}.wallet-request{display:grid;grid-template-columns:minmax(180px,1.2fr) minmax(150px,1fr) minmax(130px,.8fr) minmax(160px,1fr) auto;gap:14px;align-items:center;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px}.wallet-request small{display:block;color:#64748b;margin-top:4px}.wallet-actions{display:flex;gap:8px;flex-wrap:wrap}.wallet-message{padding:12px 16px;border-radius:9px;margin:0 0 14px;font-weight:700}.wallet-empty{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:28px;text-align:center;color:#64748b}
        @media(max-width:800px){.wallet-request{grid-template-columns:1fr 1fr}.wallet-actions{grid-column:1/-1}.wallet-request > div:last-child{grid-column:1/-1}}
        @media(max-width:480px){.wallet-request{grid-template-columns:1fr}}
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head">
                <div class="adm-page-title-group"><h1 class="adm-page-title">B2B Wallet Requests <span class="adm-badge gold"><?= count($requests) ?> Pending</span></h1><p class="adm-page-subtitle">Review reseller, retailer, and wholesale wallet requests. Confirm incoming funds outside this screen before approving a top-up; approval credits the wallet immediately.</p></div>
                <div class="adm-page-actions"><a class="dt-btn dt-btn-pale" href="/admin/payments/">Payments Ledger</a><button class="dt-btn dt-btn-gold" type="button" onclick="loadWalletRequests()">Refresh</button></div>
            </div>
            <div id="walletMessage" aria-live="polite"></div>
            <section id="walletRequestList" class="wallet-request-list">
                <?php if (!$requests): ?><div class="wallet-empty">No pending B2B wallet requests.</div><?php endif; ?>
                <?php foreach ($requests as $request): ?>
                    <article class="wallet-request" data-request-id="<?= (int)$request['id'] ?>">
                        <div><strong><?= $h($request['business_name'] ?: $request['customer_name']) ?></strong><small><?= $h($request['customer_name']) ?> · <?= $h($request['phone']) ?></small></div>
                        <div><strong><?= ($request['transaction_type'] ?? '') === 'payout' ? 'Payout request' : 'Top-up request' ?></strong><small>Request #<?= (int)$request['id'] ?> · Customer #<?= (int)$request['customer_id'] ?></small></div>
                        <div><strong>₹<?= number_format((float)$request['amount'], 2) ?></strong><small><?= $h($request['created_at']) ?></small></div>
                        <div><?= $h($request['reference_note'] ?: 'No note provided') ?></div>
                        <div class="wallet-actions"><?php if ($canApprove): ?><button class="dt-btn dt-btn-gold" type="button" onclick="settleWalletRequest(<?= (int)$request['id'] ?>,'approve')">Approve</button><button class="dt-btn dt-btn-pale" type="button" onclick="settleWalletRequest(<?= (int)$request['id'] ?>,'reject')">Reject</button><?php else: ?><span class="adm-badge">View only</span><?php endif; ?></div>
                    </article>
                <?php endforeach; ?>
            </section>
        </main>
    </div>
</div>
<script>
const walletCsrfToken = document.querySelector('meta[name="csrf-token"]').content;
const walletCanApprove = <?= $canApprove ? 'true' : 'false' ?>;
function walletMessage(text, error) { const box=document.getElementById('walletMessage'); box.className='wallet-message'; box.style.background=error?'#fef2f2':'#ecfdf5'; box.style.color=error?'#991b1b':'#166534'; box.textContent=text; }
async function loadWalletRequests() {
    try {
        const response=await fetch('/api/reseller.php?action=admin_wallet_requests',{credentials:'same-origin',headers:{'Accept':'application/json'}});
        const data=await response.json(); if(!response.ok||!data.success) throw new Error(data.error||'Could not load requests.');
        const list=document.getElementById('walletRequestList'); list.replaceChildren();
        if(!data.requests.length){const empty=document.createElement('div');empty.className='wallet-empty';empty.textContent='No pending B2B wallet requests.';list.appendChild(empty);return;}
        data.requests.forEach((request)=>{
            const card=document.createElement('article');card.className='wallet-request';card.dataset.requestId=request.id;
            const cells=[`${request.business_name||request.customer_name||'Business'}\n${request.customer_name||''} · ${request.phone||''}`,`${request.transaction_type==='payout'?'Payout request':'Top-up request'}\nRequest #${request.id} · Customer #${request.customer_id}`,`₹${Number(request.amount||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2})}\n${request.created_at||''}`,request.reference_note||'No note provided'];
            cells.forEach((value)=>{const cell=document.createElement('div');const strong=document.createElement('strong');strong.textContent=value.split('\n')[0];cell.appendChild(strong);if(value.includes('\n')){const small=document.createElement('small');small.textContent=value.split('\n').slice(1).join(' ');cell.appendChild(small);}card.appendChild(cell);});
            const actions=document.createElement('div');actions.className='wallet-actions';if(walletCanApprove){['approve','reject'].forEach((decision)=>{const button=document.createElement('button');button.type='button';button.className=decision==='approve'?'dt-btn dt-btn-gold':'dt-btn dt-btn-pale';button.textContent=decision==='approve'?'Approve':'Reject';button.addEventListener('click',()=>settleWalletRequest(Number(request.id),decision));actions.appendChild(button);});}else{const badge=document.createElement('span');badge.className='adm-badge';badge.textContent='View only';actions.appendChild(badge);}card.appendChild(actions);list.appendChild(card);
        });
    } catch(error) { walletMessage(error.message,true); }
}
async function settleWalletRequest(transactionId, decision) {
    if(!window.confirm(`Confirm ${decision} for wallet request #${transactionId}?`)) return;
    try {
        const response=await fetch('/api/reseller.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({action:'admin_settle_wallet_request',transaction_id:transactionId,decision:decision,csrf_token:walletCsrfToken})});
        const data=await response.json();if(!response.ok||!data.success)throw new Error(data.error||'Request could not be settled.');
        walletMessage(data.message,false);await loadWalletRequests();
    } catch(error) { walletMessage(error.message,true); }
}
</script>
</body>
</html>
