<?php
/* Require the admin guard before handling shipping requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * rates.php - DT Brand's Admin Shipping Rates & Pincode Matrix
 * Section 27: Shipping Admin Architecture & Logistics Suite
 * DT Brand's & Jai Hanuman Tex — Surat Logistics Depot
 */
require_once __DIR__ . '/../../src/Database.php';
use DTBrand\Database;

$page_title = "Shipping Freight Rates & Pincode Matrix";
$active_nav = "shipping";
$active_subnav = "rates";

$slabs = [];
$ratesAvailable = false;
$pdo = Database::getConnection();
if ($pdo !== null && !Database::isMockMode()) {
    try {
        $hasZones = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_zones'")->fetchColumn();
        if ($hasZones > 0) {
            $rows = $pdo->query("SELECT * FROM `shipping_zones` WHERE is_active=1 ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
            $slabs = array_map(function($r) {
                return [
                    'zone_code' => $r['zone_code'],
                    'zone_name' => $r['zone_name'],
                    // Keep the editable city field separate from the coverage
                    // summary so saving rate values cannot copy state/pincode
                    // labels into city_names.
                    'city_names' => (string)($r['city_names'] ?? ''),
                    'coverage' => implode(' · ', array_filter([
                        trim((string)($r['city_names'] ?? '')),
                        trim((string)($r['state_names'] ?? '')),
                        trim((string)($r['pincode_prefixes'] ?? '')) !== '' ? 'PIN ' . trim((string)$r['pincode_prefixes']) : '',
                    ], static fn(string $value): bool => $value !== '')),
                    'base_rate' => (float)$r['base_rate'],
                    'per_unit_rate' => (float)$r['per_unit_rate'],
                    'free_threshold' => (float)$r['free_threshold'],
                    'sla' => $r['sla'] ?? ''
                ];
            }, $rows);
            $ratesAvailable = true;
        }
    } catch (\Throwable $e) {
        error_log('Shipping rates unavailable: ' . $e->getMessage());
    }
}

$rupeeSvg = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; display:inline-block;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shipping Rates &amp; Pincode Matrix — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        .dt-rate-group {
            display: inline-flex;
            align-items: center;
            background: #FFFFFF;
            border: 1px solid #D1D5DB;
            border-radius: 6px;
            overflow: hidden;
            transition: all 0.2s ease;
        }
        .dt-rate-group:focus-within {
            border-color: #8A681F;
            box-shadow: 0 0 0 2px rgba(184,134,11,0.2);
        }
        .dt-rate-addon {
            background: #FAF8F4;
            color: #8A681F;
            padding: 6px 8px;
            font-size: 12px;
            font-weight: 700;
            display: flex;
            align-items: center;
            border-right: 1px solid #E5E7EB;
        }
        .dt-rate-field {
            border: none !important;
            padding: 6px 8px !important;
            font-size: 13px !important;
            font-weight: 700 !important;
            color: #111827 !important;
            outline: none !important;
            background: transparent !important;
            box-shadow: none !important;
        }
        .dt-sla-field {
            border: 1px solid #D1D5DB;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 12.5px;
            font-weight: 600;
            color: #111827;
            width: 140px;
        }
        .dt-sla-field:focus {
            border-color: #8A681F;
            outline: none;
            box-shadow: 0 0 0 2px rgba(184,134,11,0.2);
        }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0;">
                        <span>Shipping Rates &amp; Pincode Matrix</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">Zone Slabs</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Maintain internal rate rules for reference. These values are not live carrier quotes and are not applied at checkout.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/shipping/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>All Shipments</span>
                    </a>
                    <a href="/admin/shipping/zones.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon><line x1="8" y1="2" x2="8" y2="18"></line><line x1="16" y1="6" x2="16" y2="22"></line></svg>
                        <span>Zones Hub</span>
                    </a>
                    <button type="button" id="btnSaveRateMatrix" class="dt-btn dt-btn-gold" style="height:32px; font-size:12px; font-weight:800; display:inline-flex; align-items:center; gap:6px;" onclick="saveShippingRateMatrix()" <?= (!$ratesAvailable || empty($slabs)) ? 'disabled' : '' ?>>
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#111827" stroke-width="2.8"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Save Rate Matrix</span>
                    </button>
                </div>
            </div>

            <!-- Rate Slabs Card -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span style="display:inline-flex; align-items:center; gap:6px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>Regional Shipping Rate Slabs</span></h3>
                    <span class="adm-badge" style="background:#FEF3C7; color:#92400E; font-weight:700; font-size:11.5px;">Admin rules only — not applied at checkout</span>
                </div>
                <div class="adm-table-responsive">
                    <form id="shippingRatesForm" onsubmit="event.preventDefault(); saveShippingRateMatrix();">
                        <table class="adm-table">
                            <thead>
                                <tr>
                                    <th>Delivery Zone Region</th>
                                    <th>Standard Base (First 500g)</th>
                                    <th>Additional 500g Slab</th>
                                    <th>Free Shipping Qualifier</th>
                                    <th style="text-align:right;">Internal planning note</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$ratesAvailable): ?>
                                    <tr><td colspan="5">Configured rate data is unavailable. Check the database connection and shipping zone migration.</td></tr>
                                <?php elseif (empty($slabs)): ?>
                                    <tr><td colspan="5">No active rate rules are configured. Add a zone in the Zones Hub first.</td></tr>
                                <?php else: ?>
                                <?php foreach ($slabs as $s): ?>
                                    <tr data-zone="<?= htmlspecialchars($s['zone_code']) ?>">
                                        <td>
                                            <input type="hidden" class="rate-zone-code" value="<?= htmlspecialchars($s['zone_code']) ?>">
                                            <input type="hidden" class="rate-zone-name" value="<?= htmlspecialchars($s['zone_name']) ?>">
                                            <input type="hidden" class="rate-coverage" value="<?= htmlspecialchars($s['city_names'] ?? '') ?>">
                                            <strong><?= htmlspecialchars($s['zone_name']) ?></strong>
                                            <div style="font-size:11px; color:#64748B; margin-top:2px;"><?= htmlspecialchars($s['coverage'] ?? '') ?></div>
                                        </td>
                                        <td>
                                            <div class="dt-rate-group">
                                                <span class="dt-rate-addon"><?= $rupeeSvg ?></span>
                                                <input type="number" min="0" max="10000000" step="0.01" class="dt-rate-field rate-base" style="width:75px;" value="<?= htmlspecialchars($s['base_rate']) ?>" required>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="dt-rate-group">
                                                <span class="dt-rate-addon"><?= $rupeeSvg ?></span>
                                                <input type="number" min="0" max="10000000" step="0.01" class="dt-rate-field rate-per-unit" style="width:75px;" value="<?= htmlspecialchars($s['per_unit_rate']) ?>" required>
                                            </div>
                                            <span style="font-size:11px; color:#64748B; margin-left:4px;"><?= $s['zone_code'] === 'wholesale_b2b' ? '/ kg' : '/ 500g' ?></span>
                                        </td>
                                        <td>
                                            <div class="dt-rate-group">
                                                <span class="dt-rate-addon">Orders &gt; <?= $rupeeSvg ?></span>
                                                <input type="number" min="0" max="99999999.99" step="0.01" class="dt-rate-field rate-free-threshold" style="width:90px;" value="<?= htmlspecialchars($s['free_threshold']) ?>" required>
                                            </div>
                                        </td>
                                        <td style="text-align:right;">
                                            <input type="text" class="dt-sla-field rate-sla" value="<?= htmlspecialchars($s['sla']) ?>" maxlength="100" placeholder="Optional internal note">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </form>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script>
function showToastSafe(m, type) {
    if (typeof window.showToast === "function") window.showToast(m, type);
    else console.warn(m);
}

function saveShippingRateMatrix() {
    var btn = document.getElementById('btnSaveRateMatrix');
    var form = document.getElementById('shippingRatesForm');
    if (!form || !form.checkValidity()) {
        if (form) form.reportValidity();
        return;
    }

    var invalidRate = null;
    form.querySelectorAll('.rate-base, .rate-per-unit, .rate-free-threshold').forEach(function(input) {
        if (!input.value.trim() || !Number.isFinite(input.valueAsNumber) || !input.checkValidity()) {
            invalidRate = input;
        }
    });
    if (invalidRate) {
        invalidRate.reportValidity();
        return;
    }

    var originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span>Saving...</span>';

    var rows = document.querySelectorAll('#shippingRatesForm tbody tr');
    var rates = [];

    rows.forEach(function(r) {
        rates.push({
            zone_code: r.querySelector('.rate-zone-code').value,
            zone_name: r.querySelector('.rate-zone-name').value,
            coverage: r.querySelector('.rate-coverage').value,
            base_rate: Number(r.querySelector('.rate-base').value),
            per_unit_rate: Number(r.querySelector('.rate-per-unit').value),
            free_threshold: Number(r.querySelector('.rate-free-threshold').value),
            sla: r.querySelector('.rate-sla').value
        });
    });

    window.dtAdminFetch('/api/shipping.php?action=update_rates', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ rates: rates })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
        if (data.success) {
            showToastSafe('Rate Matrix Updated: ' + data.message);
        } else {
            showToastSafe('Error: ' + (data.error || 'Failed to save shipping rates.'), 'error');
        }
    })
    .catch(function(err) {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
        showToastSafe('Network Error: ' + err.message, 'error');
    });
}
</script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
