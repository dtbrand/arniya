<?php
declare(strict_types=1);
/* Require the admin guard before handling system requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * admin/system/database.php — Database Tools & Inspector
 * DT Brand's & Jai Hanuman Tex — Section 36
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/SystemManager.php';

use DTBrand\Database;
use DTBrand\SystemManager;

$sm   = SystemManager::getInstance();
$pdo  = Database::getConnection();
$csrf = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(16));
$_SESSION['csrf_token'] = $csrf;

$tables = [];
$dbSize = 0;
$dbSizeKnown = false;
$dbName = '';
$dbConnected = $sm->isDatabaseAvailable();
$inspectorAvailable = false;
$dbDriver = $dbConnected && $pdo !== null ? (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) : 'unavailable';

if ($dbConnected && $pdo !== null && $dbDriver === 'mysql') {
    try {
        $dbName = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
        $rows = $pdo->query("
            SELECT table_name, table_rows, data_length, index_length, data_free,
                   create_time, update_time, engine, table_collation
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
            ORDER BY data_length + index_length DESC
        ")->fetchAll(\PDO::FETCH_ASSOC);
        $inspectorAvailable = true;
        $dbSizeKnown = true;
        foreach ($rows as $r) {
            $sz = (int)($r['data_length'] ?? 0) + (int)($r['index_length'] ?? 0);
            $dbSize += $sz;
            $tables[] = array_merge($r, ['total_size' => $sz]);
        }
    } catch (\Throwable $e) { $tables = []; $inspectorAvailable = false; $dbSizeKnown = false; }
} elseif ($dbConnected && $pdo !== null && $dbDriver === 'sqlite') {
    try {
        $dbName = 'SQLite database';
        $names = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
        $inspectorAvailable = true;
        foreach ($names as $name) {
            $tables[] = [
                'table_name' => (string)$name,
                'table_rows' => null,
                'data_length' => null,
                'index_length' => null,
                'data_free' => null,
                'engine' => 'SQLite',
                'table_collation' => null,
                'update_time' => null,
            ];
        }
        $mainDb = $pdo->query('PRAGMA database_list')->fetch(\PDO::FETCH_ASSOC);
        $dbFile = (string)($mainDb['file'] ?? '');
        if ($dbFile !== '' && is_file($dbFile) && is_readable($dbFile)) {
            $fileSize = filesize($dbFile);
            if ($fileSize !== false) { $dbSize = (int)$fileSize; $dbSizeKnown = true; }
        }
    } catch (\Throwable $e) { $tables = []; $inspectorAvailable = false; }
}

if (!function_exists('fmtB')) {
    function fmtB(int $b): string {
        if ($b >= 1048576) return round($b/1048576,2).' MB';
        if ($b >= 1024)    return round($b/1024,2).' KB';
        return $b.' B';
    }
}

$active_nav    = 'system';
$active_subnav = 'database';
$page_title    = 'Database Tools — DT Brand\'s';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/admin/system/system.css?v=<?= time() ?>">
</head>
<body class="sys-root">
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <?php include __DIR__ . '/_availability_notice.php'; ?>

            <div class="adm-page-head" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
                <div>
                    <h1 class="adm-page-title" style="display:flex;align-items:center;gap:8px;margin:0;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
                        Database Tools
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0;color:#64748B;font-size:.82rem;">Database-specific table metadata and optimization. MySQL row counts may be estimates; unavailable measurements are shown as such.</p>
                </div>
                <div style="display:flex;gap:8px;">
                    <button class="sys-btn-gold" onclick="sysDbOptimize()" <?= !$dbConnected ? 'disabled aria-disabled="true"' : '' ?>>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                        Optimize All Tables
                    </button>
                    <a href="/admin/system/" class="sys-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                        Suite
                    </a>
                </div>
            </div>

            <!-- Connection Stats -->
            <div class="sys-health-grid" style="margin-bottom:20px;">
                <div class="sys-health-card <?= $dbConnected ? 'pass' : 'fail' ?>">
                    <div class="sys-health-icon <?= $dbConnected ? 'pass' : 'fail' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
                    </div>
                    <div class="sys-health-label">Connection</div>
                    <div class="sys-health-value"><?= $dbConnected ? 'Active' : 'Unavailable' ?></div>
                    <div class="sys-health-meta"><?= htmlspecialchars(strtoupper($dbDriver)) ?> PDO driver</div>
                </div>
                <div class="sys-health-card <?= $dbName !== '' ? 'pass' : 'unknown' ?>">
                    <div class="sys-health-icon <?= $dbName !== '' ? 'pass' : 'unknown' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                    </div>
                    <div class="sys-health-label">Database Name</div>
                    <div class="sys-health-value" style="font-size:11px;font-family:monospace;"><?= htmlspecialchars($dbName ?: 'N/A') ?></div>
                    <div class="sys-health-meta">Active schema</div>
                </div>
                <div class="sys-health-card <?= $inspectorAvailable ? 'pass' : 'unknown' ?>">
                    <div class="sys-health-icon <?= $inspectorAvailable ? 'pass' : 'unknown' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                    </div>
                    <div class="sys-health-label">Tables</div>
                    <div class="sys-health-value"><?= count($tables) ?></div>
                    <div class="sys-health-meta"><?= $inspectorAvailable ? 'Table metadata query completed' : 'Table metadata unavailable' ?></div>
                </div>
                <div class="sys-health-card <?= $inspectorAvailable ? 'pass' : 'unknown' ?>">
                    <div class="sys-health-icon <?= $inspectorAvailable ? 'pass' : 'unknown' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                    </div>
                    <div class="sys-health-label">Total DB Size</div>
                    <div class="sys-health-value"><?= $dbSizeKnown ? fmtB($dbSize) : 'N/A' ?></div>
                    <div class="sys-health-meta"><?= $dbSizeKnown ? ($dbDriver === 'sqlite' ? 'Database file size' : 'Reported data + index size') : 'Size metadata unavailable' ?></div>
                </div>
            </div>

            <div id="dbOptimizeModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:99999;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:14px;padding:24px;max-width:440px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);">
                    <h2 style="font-size:17px;color:#991B1B;margin:0 0 8px;">Confirm database optimization</h2>
                    <p style="font-size:13px;color:#475569;margin:0 0 14px;">This runs the database driver's optimization operation on all eligible tables and may affect write latency. Enter your Super Admin password to continue.</p>
                    <label for="dbOptimizePassword" class="sys-field-label">Super-admin password</label>
                    <input type="password" id="dbOptimizePassword" class="sys-input" autocomplete="current-password">
                    <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
                        <button type="button" class="sys-btn-pale" onclick="sysCloseDbOptimize()">Cancel</button>
                        <button type="button" class="sys-btn-danger" onclick="sysConfirmDbOptimize()">Optimize Tables</button>
                    </div>
                </div>
            </div>

            <!-- Table Inspector -->
            <div class="sys-card">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">Table Inspector</h3>
                    <input type="text" id="tableSearch" class="sys-input" placeholder="Filter tables…"
                        oninput="filterTables()" style="width:180px;padding:5px 10px;font-size:12px;">
                </div>
                <div class="sys-table-wrap">
                    <table class="sys-table" id="dbTableList">
                        <thead>
                            <tr>
                                <th>Table Name</th>
                                <th>Engine</th>
                                <th>Rows (estimate)</th>
                                <th>Data</th>
                                <th>Index</th>
                                <th>Free Space</th>
                                <th>Collation</th>
                                <th>Updated</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($tables)): ?>
                            <tr><td colspan="8" style="padding:24px;text-align:center;color:#64748B;font-size:13px;"><?= $inspectorAvailable ? 'No tables exist in the selected database.' : 'Database table metadata could not be read.' ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($tables as $t):
                            $frag = is_numeric($t['data_free'] ?? null) ? (int)$t['data_free'] : null;
                        ?>
                        <tr class="db-table-row">
                            <td class="mono" style="font-weight:700;color:#1F2937;"><?= htmlspecialchars($t['table_name']) ?></td>
                            <td><span class="sys-health-badge" style="background:#EFF6FF;color:#1D4ED8;font-size:.6rem;"><?= htmlspecialchars($t['engine'] ?? 'Unknown') ?></span></td>
                            <td class="mono"><?= is_numeric($t['table_rows'] ?? null) ? number_format((int)$t['table_rows']) : 'N/A' ?></td>
                            <td class="mono"><?= is_numeric($t['data_length'] ?? null) ? fmtB((int)$t['data_length']) : 'N/A' ?></td>
                            <td class="mono"><?= is_numeric($t['index_length'] ?? null) ? fmtB((int)$t['index_length']) : 'N/A' ?></td>
                            <td>
                                <?php if ($frag !== null && $frag > 0): ?>
                                <span class="sys-health-badge warn" style="font-size:.6rem;"><?= fmtB($frag) ?></span>
                                <?php elseif ($frag === 0): ?>
                                <span style="font-size:11px;color:#64748B;font-weight:700;">0 B reported</span>
                                <?php else: ?>
                                <span style="font-size:11px;color:#64748B;">N/A</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:11px;color:#64748B;font-family:monospace;"><?= htmlspecialchars(isset($t['table_collation']) ? str_replace('_', ' ', (string)$t['table_collation']) : 'N/A') ?></td>
                            <td class="mono" style="font-size:11px;"><?= htmlspecialchars(!empty($t['update_time']) ? substr($t['update_time'], 0, 16) : '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- MySQL Server Variables -->
            <?php if ($dbConnected && $pdo !== null && $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'): ?>
            <div class="sys-card" style="margin-top:16px;">
                <div class="sys-card-head"><h3 class="sys-card-title">MySQL Server Variables</h3></div>
                <div class="sys-card-body">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
                    <?php
                    try {
                        $vRows = $pdo->query("SHOW VARIABLES WHERE Variable_name IN ('version','version_comment','max_connections','max_allowed_packet','innodb_buffer_pool_size','character_set_server','collation_server','time_zone')")->fetchAll(\PDO::FETCH_KEY_PAIR);
                    } catch (\Exception $e) { $vRows = []; }
                    if ($vRows === []): ?>
                    <div style="font-size:12px;color:#64748B;">MySQL server variable metadata is unavailable for this connection.</div>
                    <?php endif; ?>
                    <?php foreach ($vRows as $vk => $vv):
                        $display = is_numeric($vv) && (int)$vv > 1048576 ? fmtB((int)$vv) : $vv;
                    ?>
                    <div style="padding:10px 12px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;">
                        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748B;font-family:monospace;margin-bottom:3px;"><?= htmlspecialchars($vk) ?></div>
                        <div style="font-size:12.5px;font-weight:800;color:#111827;font-family:monospace;"><?= htmlspecialchars($display) ?></div>
                    </div>
                    <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= time() ?>"></script>
<script src="/admin/system/system.js?v=<?= time() ?>"></script>
<script>
function filterTables() {
    const q = document.getElementById('tableSearch').value.toLowerCase();
    document.querySelectorAll('#dbTableList .db-table-row').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}
function sysDbOptimize() {
    const modal = document.getElementById('dbOptimizeModal');
    modal.style.display = 'flex';
    document.getElementById('dbOptimizePassword').value = '';
    document.getElementById('dbOptimizePassword').focus();
}
function sysCloseDbOptimize() {
    document.getElementById('dbOptimizeModal').style.display = 'none';
}
async function sysConfirmDbOptimize() {
    const password = document.getElementById('dbOptimizePassword').value;
    if (!password) { sysToast('Enter your super-admin password.', 'warn'); return; }
    sysCloseDbOptimize();
    sysToast('Optimizing database tables…', 'info');
    try {
        const data = await sysPost('/api/system.php', { action: 'db_optimize', password, _csrf: '<?= htmlspecialchars($csrf) ?>' });
        sysToast(data.message || 'Done.', data.success ? 'success' : 'error');
        if (data.success) setTimeout(() => location.reload(), 2000);
    } catch(e) { sysToast('Optimize failed.', 'error'); }
}
</script>
</body>
</html>
