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
$walletPageSize = 50;
$requests = [];
$walletTotalRequests = null;
$walletTotalPages = 1;
$walletDataStatus = 'unavailable';
$pdo = Database::getConnection();
if (!$canView) { http_response_code(403); exit('You do not have permission to view payment requests.'); }
if ($pdo !== null && !Database::isMockMode()) {
    try {
        $countStmt = $pdo->query("SELECT COUNT(*) FROM wallet_transactions wt INNER JOIN customers c ON c.id = wt.customer_id WHERE wt.status = 'pending' AND wt.transaction_type IN ('credit', 'payout')");
        $walletTotalRequests = (int)$countStmt->fetchColumn();
        $walletTotalPages = max(1, (int)ceil($walletTotalRequests / $walletPageSize));
        $stmt = $pdo->prepare("SELECT wt.id, wt.customer_id, wt.transaction_type, wt.amount, wt.reference_note, wt.status, wt.created_at, c.name AS customer_name, c.business_name, c.phone FROM wallet_transactions wt INNER JOIN customers c ON c.id = wt.customer_id WHERE wt.status = 'pending' AND wt.transaction_type IN ('credit', 'payout') ORDER BY wt.id ASC LIMIT :page_size OFFSET 0");
        $stmt->bindValue(':page_size', $walletPageSize, PDO::PARAM_INT);
        $stmt->execute();
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $walletDataStatus = 'database';
    } catch (Throwable $e) {
        $walletDataStatus = 'query_error';
        error_log('Admin B2B wallet request list failed: ' . $e->getMessage());
    }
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
        .wallet-request-list{display:grid;gap:12px}.wallet-request{display:grid;grid-template-columns:minmax(180px,1.2fr) minmax(150px,1fr) minmax(130px,.8fr) minmax(160px,1fr) auto;gap:14px;align-items:center;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px}.wallet-request small{display:block;color:#64748b;margin-top:4px}.wallet-actions{display:flex;gap:8px;flex-wrap:wrap}.wallet-message{padding:12px 16px;border-radius:9px;margin:0 0 14px;font-weight:700}.wallet-empty{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:28px;text-align:center;color:#64748b}.wallet-empty-error{background:#fef2f2;border-color:#fecaca;color:#991b1b}.wallet-pagination{display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;margin:16px 0}.wallet-pagination[hidden]{display:none}.wallet-pagination-status{color:#64748b;font-size:.82rem;font-weight:700;text-align:center}
        .wallet-confirm-dialog{width:min(520px,calc(100% - 28px));max-width:520px;max-height:90vh;overflow-y:auto;padding:0;border:1px solid #d4af37;border-radius:16px;color:#1f2937;box-shadow:0 24px 64px rgba(15,23,42,.3)}.wallet-confirm-dialog::backdrop{background:rgba(15,23,42,.58)}.wallet-confirm-content{padding:22px}.wallet-confirm-content h2{margin:0;color:#111827;font-size:1.2rem}.wallet-confirm-summary{display:grid;grid-template-columns:1fr 1fr;gap:10px 16px;margin:18px 0}.wallet-confirm-summary dt{font-size:.7rem;color:#64748b;font-weight:700;text-transform:uppercase}.wallet-confirm-summary dd{margin:3px 0 0;color:#1f2937;font-weight:700;overflow-wrap:anywhere}.wallet-confirm-impact{padding:12px;border:1px solid #e6ca65;border-radius:9px;background:#faf5e8;color:#705114;font-size:.84rem;line-height:1.5}.wallet-confirm-error{margin:12px 0 0;padding:10px;border-radius:8px;background:#fef2f2;color:#991b1b;font-weight:700;font-size:.82rem}.wallet-confirm-actions{display:flex;justify-content:flex-end;gap:9px;flex-wrap:wrap;margin-top:20px}.wallet-confirm-actions button{min-height:40px}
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
                <div class="adm-page-title-group"><h1 class="adm-page-title">B2B Wallet Requests <span id="walletPendingCount" class="adm-badge gold"><?= $walletDataStatus === 'database' ? $walletTotalRequests : 'N/A' ?> Pending</span></h1><p class="adm-page-subtitle">Review reseller, retailer, and wholesale wallet requests. Confirm incoming funds or completed payouts outside this screen before approval.</p></div>
                <div class="adm-page-actions"><a class="dt-btn dt-btn-pale" href="/admin/payments/">Payments Ledger</a><button class="dt-btn dt-btn-gold" type="button" onclick="loadWalletRequests()">Refresh</button></div>
            </div>
            <div id="walletMessage" role="status" aria-live="polite"></div>
            <section id="walletRequestList" class="wallet-request-list">
                <?php if ($walletDataStatus !== 'database'): ?><div id="walletQueueNotice" class="wallet-empty wallet-empty-error" role="alert">Wallet request data is unavailable<?= $walletDataStatus === 'query_error' ? ' because the saved records could not be read' : '' ?>. The queue is not confirmed empty.</div>
                <?php elseif (!$requests): ?><div class="wallet-empty">No pending B2B wallet requests.</div><?php endif; ?>
                <?php foreach ($requests as $request): ?>
                    <article class="wallet-request" data-request-id="<?= (int)$request['id'] ?>" data-request-type="<?= $h($request['transaction_type'] ?? '') ?>" data-amount="<?= $h(number_format((float)($request['amount'] ?? 0), 2, '.', '')) ?>" data-customer-id="<?= (int)($request['customer_id'] ?? 0) ?>" data-customer-name="<?= $h($request['customer_name'] ?? '') ?>" data-business-name="<?= $h($request['business_name'] ?? '') ?>" data-created-at="<?= $h($request['created_at'] ?? '') ?>">
                        <div><strong><?= $h($request['business_name'] ?: $request['customer_name']) ?></strong><small><?= $h($request['customer_name']) ?> · <?= $h($request['phone']) ?></small></div>
                        <div><strong><?= ($request['transaction_type'] ?? '') === 'payout' ? 'Payout request' : 'Top-up request' ?></strong><small>Request #<?= (int)$request['id'] ?> · Customer #<?= (int)$request['customer_id'] ?></small></div>
                        <div><strong><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg> <?= number_format((float)$request['amount'], 2) ?></strong><small><?= $h($request['created_at']) ?></small></div>
                        <div><?= $h($request['reference_note'] ?: 'No note provided') ?></div>
                        <div class="wallet-actions"><?php if ($canApprove): ?><button class="dt-btn dt-btn-gold" type="button" data-wallet-decision="approve">Approve</button><button class="dt-btn dt-btn-pale" type="button" data-wallet-decision="reject">Reject</button><?php else: ?><span class="adm-badge">View only</span><?php endif; ?></div>
                    </article>
                <?php endforeach; ?>
            </section>
            <nav id="walletPagination" class="wallet-pagination" aria-label="Wallet request pages" <?= $walletDataStatus !== 'database' || $walletTotalPages <= 1 ? 'hidden' : '' ?>>
                <button id="walletPreviousPage" class="dt-btn dt-btn-pale" type="button" disabled>Previous</button>
                <span id="walletPaginationStatus" class="wallet-pagination-status" aria-live="polite"><?= $walletDataStatus === 'database' && $walletTotalRequests > 0 ? 'Page 1 of ' . $walletTotalPages . ' · Showing 1–' . min($walletPageSize, $walletTotalRequests) . ' of ' . $walletTotalRequests . ' pending requests' : 'No pending B2B wallet requests.' ?></span>
                <button id="walletNextPage" class="dt-btn dt-btn-gold" type="button" <?= $walletDataStatus !== 'database' || $walletTotalPages <= 1 ? 'disabled' : '' ?>>Next</button>
            </nav>
            <dialog id="walletConfirmDialog" class="wallet-confirm-dialog" aria-labelledby="walletConfirmTitle" aria-describedby="walletConfirmImpact">
                <div class="wallet-confirm-content">
                    <h2 id="walletConfirmTitle">Review wallet request</h2>
                    <dl class="wallet-confirm-summary">
                        <div><dt>Decision</dt><dd id="walletConfirmDecision"></dd></div>
                        <div><dt>Request</dt><dd id="walletConfirmRequestId"></dd></div>
                        <div><dt>Customer</dt><dd id="walletConfirmCustomer"></dd></div>
                        <div><dt>Type</dt><dd id="walletConfirmType"></dd></div>
                        <div><dt>Amount</dt><dd id="walletConfirmAmount"></dd></div>
                        <div><dt>Created</dt><dd id="walletConfirmCreated"></dd></div>
                    </dl>
                    <p id="walletConfirmImpact" class="wallet-confirm-impact"></p>
                    <p id="walletConfirmError" class="wallet-confirm-error" role="alert" hidden></p>
                    <div class="wallet-confirm-actions">
                        <button id="walletConfirmCancel" class="dt-btn dt-btn-pale" type="button">Cancel</button>
                        <button id="walletConfirmSubmit" class="dt-btn dt-btn-gold" type="button">Confirm</button>
                    </div>
                </div>
            </dialog>
        </main>
    </div>
</div>
<script>
const walletCsrfToken = document.querySelector('meta[name="csrf-token"]').content;
const walletCanApprove = <?= $canApprove ? 'true' : 'false' ?>;
const walletPageSize = <?= $walletPageSize ?>;
const walletDialog = document.getElementById('walletConfirmDialog');
let walletPendingDecision = null;
let walletSettlementBusy = false;
let walletCurrentPage = 1;
let walletTotalPages = <?= $walletDataStatus === 'database' ? (int)$walletTotalPages : 1 ?>;
let walletPageLoadBusy = false;
function walletMessage(text, error) { const box=document.getElementById('walletMessage'); box.className='wallet-message'; box.style.background=error?'#fef2f2':'#ecfdf5'; box.style.color=error?'#991b1b':'#166534'; box.textContent=text; }
function walletAmountText(amount) { return new Intl.NumberFormat('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2}).format(amount); }
function walletRupeeIcon() {
    const ns='http://www.w3.org/2000/svg';const svg=document.createElementNS(ns,'svg');svg.setAttribute('width','15');svg.setAttribute('height','15');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('fill','none');svg.setAttribute('stroke','currentColor');svg.setAttribute('stroke-width','2.2');svg.setAttribute('stroke-linecap','round');svg.setAttribute('stroke-linejoin','round');svg.setAttribute('aria-hidden','true');
    const path=document.createElementNS(ns,'path');path.setAttribute('d','M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8');svg.appendChild(path);return svg;
}
function updateWalletPagination(pagination) {
    walletCurrentPage=pagination.page;
    const total= pagination.total;
    const pageSize=pagination.page_size;
    walletTotalPages=pagination.total_pages;
    const pageCount=walletTotalPages;
    const first=total===0?0:(walletCurrentPage-1)*pageSize+1;
    const last=Math.min(total,walletCurrentPage*pageSize);
    document.getElementById('walletPendingCount').textContent=`${total} Pending`;
    document.getElementById('walletPaginationStatus').textContent=total===0?'No pending B2B wallet requests.':`Page ${walletCurrentPage} of ${pageCount} · Showing ${first}–${last} of ${total} pending requests`;
    document.getElementById('walletPreviousPage').disabled=walletCurrentPage<=1;
    document.getElementById('walletNextPage').disabled=walletCurrentPage>=pageCount;
    document.getElementById('walletPagination').hidden=pageCount<=1;
}
async function loadWalletRequests(options = {}) {
    if(walletPageLoadBusy)return false;
    walletPageLoadBusy=true;
    const requestedPage=Number.isSafeInteger(options.page)&&options.page>0?options.page:walletCurrentPage;
    const previousButton=document.getElementById('walletPreviousPage');const nextButton=document.getElementById('walletNextPage');previousButton.disabled=true;nextButton.disabled=true;
    try {
        const response=await fetch(`/api/reseller.php?action=admin_wallet_requests&page=${requestedPage}`,{credentials:'same-origin',headers:{'Accept':'application/json'}});
        const data=await response.json(); if(!response.ok||!data.success) throw new Error(data.error||'Could not load requests.');
        if(!Array.isArray(data.requests)) throw new Error('The wallet request response was invalid. The queue is not confirmed empty.');
        const pagination=data.pagination;const page=Number(pagination?.page);const total=Number(pagination?.total);const pageSize=Number(pagination?.page_size);const totalPages=Number(pagination?.total_pages);
        if(!Number.isSafeInteger(page)||page<1||!Number.isSafeInteger(total)||total<0||pageSize!==walletPageSize||!Number.isSafeInteger(totalPages)||totalPages<1||page>totalPages||data.requests.length>pageSize)throw new Error('Wallet pagination data is invalid. The queue was not replaced.');
        const expectedPages=Math.max(1,Math.ceil(total/pageSize));const expectedRows=Math.min(pageSize,Math.max(0,total-(page-1)*pageSize));
        if(totalPages!==expectedPages||data.requests.length!==expectedRows)throw new Error('The wallet queue changed while loading. Refresh the list to confirm its current count.');
        const requests=data.requests.map((request)=>{
            if(!request||typeof request!=='object') throw new Error('A wallet request record is invalid. Refresh the queue; no decision was made.');
            const transactionId=Number(request.id);const customerId=Number(request.customer_id);const amount=Number(request.amount);
            if(!Number.isSafeInteger(transactionId)||transactionId<=0||!Number.isSafeInteger(customerId)||customerId<=0||!Number.isFinite(amount)||amount<=0||!['credit','payout'].includes(request.transaction_type)) throw new Error('A wallet request has invalid review data. The queue is not confirmed empty.');
            return {...request,id:transactionId,customer_id:customerId,amount};
        });
        const list=document.getElementById('walletRequestList'); list.replaceChildren();
        const queueNotice=document.getElementById('walletQueueNotice');if(queueNotice)queueNotice.remove();
        if(!requests.length){const empty=document.createElement('div');empty.className='wallet-empty';empty.textContent='No pending B2B wallet requests.';list.appendChild(empty);updateWalletPagination({page,total:0,page_size:pageSize,total_pages:1});return true;}
        requests.forEach((request)=>{
            const card=document.createElement('article');card.className='wallet-request';card.dataset.requestId=String(request.id??'');card.dataset.requestType=String(request.transaction_type??'');card.dataset.amount=String(request.amount??'');card.dataset.customerId=String(request.customer_id??'');card.dataset.customerName=String(request.customer_name??'');card.dataset.businessName=String(request.business_name??'');card.dataset.createdAt=String(request.created_at??'');
            const person=document.createElement('div');const business=document.createElement('strong');business.textContent=request.business_name||request.customer_name||'Business';const contact=document.createElement('small');contact.textContent=`${request.customer_name||''} · ${request.phone||''}`;person.append(business,contact);card.appendChild(person);
            const identity=document.createElement('div');const type=document.createElement('strong');type.textContent=request.transaction_type==='payout'?'Payout request':'Top-up request';const ids=document.createElement('small');ids.textContent=`Request #${request.id} · Customer #${request.customer_id}`;identity.append(type,ids);card.appendChild(identity);
            const amountCell=document.createElement('div');const amount=document.createElement('strong');amount.append(walletRupeeIcon(),document.createTextNode(` ${walletAmountText(Number(request.amount))}`));const created=document.createElement('small');created.textContent=String(request.created_at||'');amountCell.append(amount,created);card.appendChild(amountCell);
            const note=document.createElement('div');note.textContent=request.reference_note||'No note provided';card.appendChild(note);
            const actions=document.createElement('div');actions.className='wallet-actions';if(walletCanApprove){['approve','reject'].forEach((decision)=>{const button=document.createElement('button');button.type='button';button.className=decision==='approve'?'dt-btn dt-btn-gold':'dt-btn dt-btn-pale';button.textContent=decision==='approve'?'Approve':'Reject';button.dataset.walletDecision=decision;actions.appendChild(button);});}else{const badge=document.createElement('span');badge.className='adm-badge';badge.textContent='View only';actions.appendChild(badge);}card.appendChild(actions);list.appendChild(card);
        });
        updateWalletPagination({page,total,page_size:pageSize,total_pages:totalPages});
        return true;
    } catch(error) { if(options.reportError!==false)walletMessage(error.message||'Could not load wallet requests.',true);return false; }
    finally {walletPageLoadBusy=false;previousButton.disabled=walletCurrentPage<=1;nextButton.disabled=walletCurrentPage>=walletTotalPages;}
}
function openWalletConfirmation(card, decision) {
    if(!walletCanApprove){walletMessage('Your role cannot settle wallet requests.',true);return;}
    if(!walletDialog||typeof walletDialog.showModal!=='function'){walletMessage('Secure confirmation is unavailable in this browser. No wallet change was made.',true);return;}
    const transactionId=Number(card.dataset.requestId);const customerId=Number(card.dataset.customerId);const amount=Number(card.dataset.amount);const type=card.dataset.requestType;
    if(!Number.isSafeInteger(transactionId)||transactionId<=0||!Number.isSafeInteger(customerId)||customerId<=0||!Number.isFinite(amount)||amount<=0||!['credit','payout'].includes(type)||!['approve','reject'].includes(decision)){walletMessage('This wallet request has invalid review data. Refresh the queue; no change was made.',true);return;}
    const request={transactionId,customerId,amount,type,decision,customerName:card.dataset.customerName||'',businessName:card.dataset.businessName||'',createdAt:card.dataset.createdAt||''};walletPendingDecision=request;
    const isApproval=decision==='approve';const displayType=type==='payout'?'Payout request':'Wallet top-up';
    document.getElementById('walletConfirmDecision').textContent=isApproval?'Approve':'Reject';document.getElementById('walletConfirmRequestId').textContent=`#${transactionId}`;document.getElementById('walletConfirmCustomer').textContent=`${request.businessName||request.customerName||'Customer'} (customer #${customerId})`;document.getElementById('walletConfirmType').textContent=displayType;document.getElementById('walletConfirmCreated').textContent=request.createdAt||'Not recorded';
    const amountLabel=document.getElementById('walletConfirmAmount');amountLabel.replaceChildren(walletRupeeIcon(),document.createTextNode(` ${walletAmountText(amount)}`));
    let impact='';if(isApproval&&type==='credit')impact='Approving this top-up immediately credits the wallet. Confirm the incoming funds outside this screen before proceeding.';else if(isApproval&&type==='payout')impact='Approving this payout immediately debits the wallet and marks the request complete. Confirm the payout was sent outside this screen before proceeding.';else if(type==='payout')impact='Rejecting this payout releases its pending reservation. No payout will be sent and the available balance will remain unchanged.';else impact='Rejecting this top-up leaves the wallet balance unchanged and declines the request.';
    document.getElementById('walletConfirmImpact').textContent=impact;document.getElementById('walletConfirmTitle').textContent=isApproval?'Confirm wallet approval':'Confirm wallet rejection';document.getElementById('walletConfirmSubmit').textContent=isApproval?(type==='payout'?'Confirm payout sent':'Approve top-up'):'Reject request';document.getElementById('walletConfirmSubmit').className=isApproval?'dt-btn dt-btn-gold':'dt-btn dt-btn-pale';document.getElementById('walletConfirmError').hidden=true;document.getElementById('walletConfirmError').textContent='';
    walletDialog.showModal();document.getElementById('walletConfirmCancel').focus();
}
async function settleWalletRequest() {
    const request=walletPendingDecision;if(!walletCanApprove||!request||walletSettlementBusy)return;
    walletSettlementBusy=true;const submitButton=document.getElementById('walletConfirmSubmit');const cancelButton=document.getElementById('walletConfirmCancel');const errorBox=document.getElementById('walletConfirmError');submitButton.disabled=true;cancelButton.disabled=true;errorBox.hidden=true;submitButton.textContent='Saving…';
    try {
        const response=await fetch('/api/reseller.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({action:'admin_settle_wallet_request',transaction_id:request.transactionId,decision:request.decision,csrf_token:walletCsrfToken})});
        const data=await response.json();if(!response.ok||!data.success)throw new Error(data.error||'Request could not be settled.');
        walletDialog.close();walletPendingDecision=null;walletMessage(data.message||'Wallet request was settled.',false);const refreshed=await loadWalletRequests({reportError:false});if(!refreshed)walletMessage('Wallet settlement was saved, but the queue could not be refreshed. Reload the page to verify remaining requests.',true);
    } catch(error) { errorBox.textContent=error.message||'Request could not be settled. Refresh the queue and try again.';errorBox.hidden=false; }
    finally { walletSettlementBusy=false;submitButton.disabled=false;cancelButton.disabled=false; }
}
document.getElementById('walletRequestList').addEventListener('click',(event)=>{const target=event.target instanceof Element?event.target:null;const button=target?.closest('[data-wallet-decision]');if(!button)return;const card=button.closest('[data-request-id]');if(card)openWalletConfirmation(card,button.dataset.walletDecision);});
document.getElementById('walletPreviousPage').addEventListener('click',()=>{if(!walletPageLoadBusy&&walletCurrentPage>1)loadWalletRequests({page:walletCurrentPage-1});});
document.getElementById('walletNextPage').addEventListener('click',()=>{if(!walletPageLoadBusy)loadWalletRequests({page:walletCurrentPage+1});});
document.getElementById('walletConfirmCancel').addEventListener('click',()=>{if(!walletSettlementBusy)walletDialog.close();});
document.getElementById('walletConfirmSubmit').addEventListener('click',settleWalletRequest);
walletDialog.addEventListener('cancel',(event)=>{if(walletSettlementBusy)event.preventDefault();});
walletDialog.addEventListener('close',()=>{if(!walletSettlementBusy)walletPendingDecision=null;});
</script>
</body>
</html>
