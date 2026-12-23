<?php
declare(strict_types=1);

$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/AdminSecurityManager.php';
require_once __DIR__ . '/../../src/OperatingExpenseManager.php';

use DTBrand\AdminSecurityManager;
use DTBrand\Auth;
use DTBrand\OperatingExpenseManager;

Auth::initSession();
if (!AdminSecurityManager::checkCurrentPermission('reports', 'manage_expenses')) {
    http_response_code(403);
    exit('Your admin role cannot access the operating expense ledger.');
}
$canExport = AdminSecurityManager::checkCurrentPermission('reports', 'export');

$readText = static function (array $source, string $key, int $maxLength): string {
    $value = $source[$key] ?? '';
    if (!is_string($value)) return '';
    return function_exists('mb_substr') ? mb_substr(trim($value), 0, $maxLength) : substr(trim($value), 0, $maxLength);
};
$filters = [
    'from_date' => $readText($_GET, 'from_date', 10),
    'to_date' => $readText($_GET, 'to_date', 10),
    'category' => $readText($_GET, 'category', 40),
    'search' => $readText($_GET, 'search', 120),
];
$pageInput = $readText($_GET, 'page', 6);
$page = preg_match('/^[1-9][0-9]{0,5}$/D', $pageInput) ? min(40001, (int)$pageInput) : 1;
$perPage = 25;
$ledger = OperatingExpenseManager::getEntries($filters, $perPage, ($page - 1) * $perPage);
$total = (int)($ledger['total'] ?? 0);
$totalPages = min(40001, max(1, (int)ceil($total / $perPage)));
$page = min($page, $totalPages);
if ($page !== (int)($pageInput ?: '1')) {
    $ledger = OperatingExpenseManager::getEntries($filters, $perPage, ($page - 1) * $perPage);
}
$entries = $ledger['entries'] ?? [];
$csrfToken = Auth::generateCsrfToken();
$rupeeSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
$page_title = 'Operating Expense Ledger';
$active_nav = 'reports';
$current_subnav = 'expenses';

$dateFilterInvalid = false;
foreach (['from_date', 'to_date'] as $dateField) {
    if ($filters[$dateField] !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$dateField]);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || $date->format('Y-m-d') !== $filters[$dateField] || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            $dateFilterInvalid = true;
        }
    }
}
if ($filters['from_date'] !== '' && $filters['to_date'] !== '' && $filters['from_date'] > $filters['to_date']) $dateFilterInvalid = true;
if ($filters['category'] !== '' && !isset(OperatingExpenseManager::CATEGORIES[$filters['category']])) $dateFilterInvalid = true;
if ($dateFilterInvalid) {
    $filters['from_date'] = '';
    $filters['to_date'] = '';
    $filters['category'] = '';
    $ledger = OperatingExpenseManager::getEntries($filters, $perPage, 0);
    $entries = $ledger['entries'] ?? [];
    $total = (int)($ledger['total'] ?? 0);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = 1;
}
$ledgerAvailable = (bool)($ledger['success'] ?? false);
$ledgerAmountTotal = (float)($ledger['amount_total'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#8A681F">
    <title><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?> — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        .dt-expense-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
        .dt-expense-field { min-width:0; }
        .dt-expense-field label { display:block; margin:0 0 5px; font-size:.75rem; font-weight:750; color:#1F2937; }
        .dt-expense-field input,.dt-expense-field select,.dt-expense-field textarea { width:100%; box-sizing:border-box; min-height:40px; padding:9px 11px; border:1px solid #CBD5E1; border-radius:8px; background:#fff; color:#1F2937; font:600 .85rem Inter, sans-serif; }
        .dt-expense-field textarea { min-height:72px; resize:vertical; }
        .dt-expense-field.full { grid-column:1/-1; }
        .dt-expense-summary { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:12px; margin-bottom:16px; }
        .dt-expense-stat { padding:14px 16px; border:1px solid #E7E1D3; border-radius:12px; background:#fff; }
        .dt-expense-stat span { display:block; color:#64748B; font-size:.72rem; font-weight:700; }
        .dt-expense-stat strong { display:block; margin-top:5px; color:#111827; font-size:1.15rem; font-weight:800; }
        .dt-expense-inline-form { display:flex; gap:6px; min-width:230px; align-items:center; }
        .dt-expense-inline-form input { min-width:120px; width:100%; min-height:36px; border:1px solid #CBD5E1; border-radius:7px; padding:6px 8px; }
        .dt-expense-toolbar { display:flex; gap:10px; align-items:end; flex-wrap:wrap; padding:16px; }
        .dt-expense-toolbar .dt-expense-field { flex:1 1 150px; }
        @media (max-width:640px) { .dt-expense-form-grid { grid-template-columns:1fr; } .dt-expense-field.full { grid-column:auto; } }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">Operating Expense Ledger <span class="adm-badge gold" style="font-size:.68rem;">INR · Append-only</span></h1>
                    <p class="adm-page-subtitle">Record dated operating expenses. Corrections append a linked full reversal dated today; saved entries cannot be edited or deleted.</p>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="/admin/reports/" class="dt-btn dt-btn-pale" style="text-decoration:none;">All Reports</a>
                    <?php if ($canExport): ?>
                        <button type="button" class="dt-btn dt-btn-gold" onclick="downloadExpenseCsv()">Export filtered CSV</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($dateFilterInvalid): ?>
                <div role="alert" style="margin-bottom:14px;padding:12px;border:1px solid #FECACA;border-radius:9px;background:#FEF2F2;color:#991B1B;">One or more date or category filters were invalid. The ledger is shown without those filters.</div>
            <?php endif; ?>
            <?php if (!$ledgerAvailable): ?>
                <div role="alert" style="margin-bottom:14px;padding:12px;border:1px solid #FECACA;border-radius:9px;background:#FEF2F2;color:#991B1B;">Expense ledger storage is unavailable. No empty-state or total is being assumed.</div>
            <?php endif; ?>

            <div class="dt-expense-summary">
                <div class="dt-expense-stat"><span>Filtered signed ledger total</span><strong><?= $ledgerAvailable ? $rupeeSvg . ' ' . number_format($ledgerAmountTotal, 2) : 'N/A' ?></strong></div>
                <div class="dt-expense-stat"><span>Filtered ledger rows</span><strong><?= $ledgerAvailable ? number_format($total) : 'N/A' ?></strong></div>
                <div class="dt-expense-stat"><span>Accounting state</span><strong style="font-size:.95rem;">Recorded app entries only</strong></div>
            </div>

            <div class="adm-card" style="margin-bottom:16px;">
                <div class="adm-card-head"><h2 class="adm-card-title">Record an expense</h2></div>
                <form id="expenseCreateForm" class="dt-expense-form-grid" style="padding:16px;" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="dt-expense-field">
                        <label for="expenseAmount">Amount (<?= $rupeeSvg ?> INR) *</label>
                        <input id="expenseAmount" name="amount" type="number" inputmode="decimal" min="0.01" max="9999999999.99" step="0.01" required>
                    </div>
                    <div class="dt-expense-field">
                        <label for="expenseCategory">Category *</label>
                        <select id="expenseCategory" name="category" required>
                            <?php foreach (OperatingExpenseManager::CATEGORIES as $category => $label): ?>
                                <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="dt-expense-field">
                        <label for="expenseDate">Date incurred *</label>
                        <input id="expenseDate" name="incurred_on" type="date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="dt-expense-field">
                        <label for="expenseVendor">Vendor / payee</label>
                        <input id="expenseVendor" name="vendor" type="text" maxlength="120" autocomplete="organization">
                    </div>
                    <div class="dt-expense-field">
                        <label for="expenseReference">Invoice / payment reference</label>
                        <input id="expenseReference" name="reference_text" type="text" maxlength="100">
                    </div>
                    <div class="dt-expense-field full">
                        <label for="expenseDescription">Description *</label>
                        <textarea id="expenseDescription" name="description" maxlength="500" required placeholder="What was paid, and why?"></textarea>
                    </div>
                    <div class="dt-expense-field full" style="display:flex;justify-content:flex-end;">
                        <button type="submit" class="dt-btn dt-btn-gold">Record expense</button>
                    </div>
                </form>
            </div>

            <div class="adm-card" style="margin-bottom:16px;">
                <form method="get" class="dt-expense-toolbar">
                    <div class="dt-expense-field"><label for="filterFrom">From</label><input id="filterFrom" name="from_date" type="date" value="<?= htmlspecialchars($filters['from_date'], ENT_QUOTES, 'UTF-8') ?>"></div>
                    <div class="dt-expense-field"><label for="filterTo">To</label><input id="filterTo" name="to_date" type="date" value="<?= htmlspecialchars($filters['to_date'], ENT_QUOTES, 'UTF-8') ?>"></div>
                    <div class="dt-expense-field"><label for="filterCategory">Category</label><select id="filterCategory" name="category"><option value="">All categories</option><?php foreach (OperatingExpenseManager::CATEGORIES as $category => $label): ?><option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" <?= $filters['category'] === $category ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                    <div class="dt-expense-field"><label for="filterSearch">Search</label><input id="filterSearch" name="search" type="search" maxlength="120" value="<?= htmlspecialchars($filters['search'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Description, vendor, reference"></div>
                    <button type="submit" class="dt-btn dt-btn-gold">Apply filters</button>
                    <a href="/admin/reports/expenses.php" class="dt-btn dt-btn-pale" style="text-decoration:none;">Reset</a>
                </form>
            </div>

            <div class="adm-card">
                <div class="adm-card-head"><h2 class="adm-card-title">Saved expense entries <span class="adm-badge gold"><?= $ledgerAvailable ? number_format($total) : 'N/A' ?></span></h2></div>
                <div class="adm-table-responsive">
                    <table class="adm-table" style="min-width:1040px;">
                        <thead><tr><th>Date / Entry</th><th>Category &amp; Description</th><th>Vendor / Reference</th><th style="text-align:right;">Signed INR</th><th>Correction</th><th>Recorded</th></tr></thead>
                        <tbody id="expensesTableBody">
                        <?php if (!$ledgerAvailable): ?>
                            <tr><td colspan="6" style="text-align:center;padding:32px;color:#991B1B;">The expense ledger could not be read.</td></tr>
                        <?php elseif ($entries === []): ?>
                            <tr><td colspan="6" style="text-align:center;padding:32px;color:#64748B;">No expense entries match these filters.</td></tr>
                        <?php else: foreach ($entries as $entry): ?>
                            <?php $entryId = (int)$entry['id']; $entryType = (string)$entry['entry_type']; $signedAmount = (float)$entry['amount_signed']; ?>
                            <tr>
                                <td><strong>#<?= $entryId ?></strong><br><small><?= htmlspecialchars((string)$entry['incurred_on'], ENT_QUOTES, 'UTF-8') ?></small><br><span class="adm-badge <?= $entryType === 'reversal' ? 'crimson' : 'emerald' ?>"><?= $entryType === 'reversal' ? 'REVERSAL' : 'EXPENSE' ?></span></td>
                                <td><strong><?= htmlspecialchars(OperatingExpenseManager::CATEGORIES[$entry['category']] ?? $entry['category'], ENT_QUOTES, 'UTF-8') ?></strong><br><span><?= htmlspecialchars((string)$entry['description'], ENT_QUOTES, 'UTF-8') ?></span><?php if ($entry['reverses_entry_id'] !== null): ?><br><small>Reverses entry #<?= (int)$entry['reverses_entry_id'] ?></small><?php endif; ?></td>
                                <td><?= htmlspecialchars((string)($entry['vendor'] ?? '—'), ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars((string)($entry['reference_text'] ?? 'No reference'), ENT_QUOTES, 'UTF-8') ?></small></td>
                                <td style="text-align:right;font-weight:800;color:<?= $signedAmount < 0 ? '#B91C1C' : '#111827' ?>;white-space:nowrap;"><?= $signedAmount < 0 ? '− ' : '+ ' ?><?= $rupeeSvg ?> <?= number_format(abs($signedAmount), 2) ?></td>
                                <td>
                                    <?php if ($entryType === 'expense' && empty($entry['is_reversed'])): ?>
                                        <details><summary class="dt-btn dt-btn-pale" style="cursor:pointer;display:inline-flex;">Reverse</summary>
                                            <form class="expenseReverseForm dt-expense-inline-form" style="margin-top:7px;" data-entry-id="<?= $entryId ?>" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="text" name="reason" maxlength="500" required placeholder="Reason for full reversal">
                                                <button class="dt-btn dt-btn-gold" type="submit">Save reversal</button>
                                            </form>
                                        </details>
                                    <?php elseif ($entryType === 'expense'): ?>
                                        <span class="adm-badge crimson">Reversed</span>
                                    <?php else: ?>
                                        <span style="color:#64748B;">Append-only</span>
                                    <?php endif; ?>
                                </td>
                                <td><small><?= htmlspecialchars((string)$entry['created_at'], ENT_QUOTES, 'UTF-8') ?></small></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
<?php if ($total > 1000025): ?><div role="status" style="padding:0 18px 12px;color:#64748B;font-size:.78rem;">Pagination covers the newest 1,000,025 ledger rows. Narrow the date, category, or search filters to reach older entries.</div><?php endif; ?>
                <?php if ($totalPages > 1): ?>
                    <div style="padding:14px 18px;border-top:1px solid #EAE5D9;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                        <span>Page <?= $page ?> of <?= $totalPages ?> · <?= number_format($total) ?> rows</span>
                        <div style="display:flex;gap:6px;">
                            <?php if ($page > 1): ?><a class="dt-btn dt-btn-pale" style="text-decoration:none;" href="?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page - 1])), ENT_QUOTES, 'UTF-8') ?>">Previous</a><?php endif; ?>
                            <?php if ($page < $totalPages): ?><a class="dt-btn dt-btn-pale" style="text-decoration:none;" href="?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page + 1])), ENT_QUOTES, 'UTF-8') ?>">Next</a><?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/reports/assets/js/expense-idempotency.js?v=<?= @filemtime(__DIR__ . '/assets/js/expense-idempotency.js') ?: '1.0.0' ?>"></script>
<script>
const expenseApi = '/api/expenses.php';
async function submitExpenseRequest(payload, button) {
    const actionButton = button || document.querySelector(payload.action === 'reverse' ? '.expenseReverseForm button[type="submit"]' : '#expenseCreateForm button[type="submit"]');
    const oldText = actionButton?.textContent || 'Save';
    if (actionButton) { actionButton.disabled = true; actionButton.textContent = 'Saving…'; }
    try {
        const idempotencyKey = await window.DTExpenseIdempotency.stableExpenseRequestKey(payload);
        payload.idempotency_key = idempotencyKey;
        const response = await fetch(expenseApi, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify(payload)});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Expense request was not saved.');
        window.DTExpenseIdempotency.clearExpenseRequestKey(payload, idempotencyKey);
        window.showToast?.(result.message || 'Expense ledger updated.', 'success');
        if (payload.action === 'create') document.getElementById('expenseCreateForm')?.reset();
        await window.refreshAdminList('expenses');
        if (actionButton) { actionButton.disabled = false; actionButton.textContent = oldText; }
    } catch (error) {
        window.showToast?.(error.message || 'Expense request failed. No success was confirmed.', 'error');
        if (actionButton) { actionButton.disabled = false; actionButton.textContent = oldText; }
    }
}
document.getElementById('expenseCreateForm')?.addEventListener('submit', event => {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    submitExpenseRequest({action:'create', csrf_token:form.dataset.csrf, amount:String(values.get('amount') || ''), category:String(values.get('category') || ''), description:String(values.get('description') || '').trim(), incurred_on:String(values.get('incurred_on') || ''), vendor:String(values.get('vendor') || '').trim(), reference_text:String(values.get('reference_text') || '').trim()}, event.submitter || form.querySelector('button[type="submit"]'));
});
document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.matches('.expenseReverseForm')) return;
    event.preventDefault();
    const values = new FormData(form);
    submitExpenseRequest({action:'reverse', csrf_token:form.dataset.csrf, entry_id:form.dataset.entryId, reason:String(values.get('reason') || '').trim()}, event.submitter || form.querySelector('button[type="submit"]'));
});
function downloadExpenseCsv() {
    const params = new URLSearchParams(new FormData(document.querySelector('.dt-expense-toolbar')));
    params.set('action', 'export');
    window.dtDownloadCsv(`${expenseApi}?${params.toString()}`, 'DT_Brands_Operating_Expenses.csv');
}
</script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
