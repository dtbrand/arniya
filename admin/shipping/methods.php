<?php
/* Require the admin guard before handling shipping requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * methods.php - DT Brand's Admin Courier Partners & Methods
 * Section 27: Shipping Admin Architecture & Logistics Suite
 * DT Brand's & Jai Hanuman Tex — Surat Logistics Depot
 */
require_once __DIR__ . '/../../src/Database.php';

use DTBrand\Database;

$page_title = "Courier Partners & Logistics Integrations";
$active_nav = "shipping";
$active_subnav = "methods";

$pdo = Database::getConnection();
$carriers = [
    'delhivery' => [
        'carrier_code' => 'delhivery',
        'carrier_name' => 'Delhivery Express Surface & Air',
        'carrier_type' => 'Express Surface / Air Parcel',
        'api_endpoint' => 'https://track.delhivery.com/api/v1/',
        'env_var' => 'DELHIVERY_API_TOKEN / DELHIVERY_WEBHOOK_SECRET',
        'sla' => 'Carrier service terms are not configured in this admin tool.',
        'is_configured' => 0,
        'connection_status' => 'Not connected',
        'last_success' => null,
        'last_error' => 'No live connector is implemented.',
        'mask' => 'Not configured'
    ],
    'bluedart' => [
        'carrier_code' => 'bluedart',
        'carrier_name' => 'BlueDart Air Express (Priority)',
        'carrier_type' => 'Overnight Air Express',
        'api_endpoint' => 'https://api.bluedart.com/servlet/RoutingServlet',
        'env_var' => 'BLUEDART_CLIENT_ID / BLUEDART_SECRET / BLUEDART_WEBHOOK_SECRET',
        'sla' => 'Carrier service terms are not configured in this admin tool.',
        'is_configured' => 0,
        'connection_status' => 'Not connected',
        'last_success' => null,
        'last_error' => 'No live connector is implemented.',
        'mask' => 'Not configured'
    ],
    'tci' => [
        'carrier_code' => 'tci',
        'carrier_name' => 'TCI Freight B2B Cargo Logistics',
        'carrier_type' => 'Heavy Surface Cargo Transport',
        'api_endpoint' => 'https://tcil.com/tcil/tracking.html',
        'env_var' => 'TCI_ACCOUNT_ID / TCI_API_KEY / TCI_WEBHOOK_SECRET',
        'sla' => 'Carrier service terms are not configured in this admin tool.',
        'is_configured' => 0,
        'connection_status' => 'Not connected',
        'last_success' => null,
        'last_error' => 'No live connector is implemented.',
        'mask' => 'Not configured'
    ],
    'dtdc' => [
        'carrier_code' => 'dtdc',
        'carrier_name' => 'DTDC Express Regional Logistics',
        'carrier_type' => 'Domestic Regional Surface',
        'api_endpoint' => 'https://tracking.dtdc.com/ct/track',
        'env_var' => 'DTDC_API_KEY / DTDC_CUSTOMER_CODE',
        'sla' => 'Carrier service terms are not configured in this admin tool.',
        'is_configured' => 0,
        'connection_status' => 'Not connected',
        'last_success' => null,
        'last_error' => 'No live connector is implemented.',
        'mask' => 'Not configured'
    ]
];

if ($pdo !== null && !Database::isMockMode()) {
    try {
        $hasTable = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shipping_carriers'")->fetchColumn();
        if ($hasTable > 0) {
            $rows = $pdo->query("SELECT * FROM `shipping_carriers`")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $code = $r['carrier_code'];
                if (isset($carriers[$code])) {
                    $carriers[$code]['is_configured'] = (int)$r['is_configured'];
                }
            }
        }
    } catch (\Throwable $e) {}
}
foreach ($carriers as &$carrier) {
    $carrier['connection_status'] = 'Not connected';
    $carrier['last_success'] = null;
    $carrier['last_error'] = 'No live connector is implemented.';
    $carrier['is_configured'] = 0;
    $carrier['mask'] = 'Not configured';
}
unset($carrier);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Courier Partners &amp; Methods — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        .dt-courier-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 16px;
        }
        .dt-courier-card {
            border: 1.5px solid #EAE5D9;
            border-radius: 12px;
            padding: 18px 20px;
            background: #FFFFFF;
            box-shadow: 0 2px 8px rgba(0,0,0,0.03);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .dt-courier-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 14px rgba(184,134,11,0.1);
            border-color: #D4AF37;
        }
        .dt-meta-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 11.5px;
            padding: 5px 0;
            border-bottom: 1px dashed #F1EDE5;
        }
        .dt-meta-row:last-child {
            border-bottom: none;
        }
        .dt-meta-label {
            color: #64748B;
            font-weight: 600;
        }
        .dt-meta-val {
            color: #111827;
            font-weight: 700;
        }

        /* Courier Modal */
        .dt-modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(17,24,39,0.7);
            backdrop-filter: blur(4px);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .dt-modal-overlay.active {
            display: flex;
        }
        .dt-modal-box {
            background: #FFFFFF;
            border-radius: 12px;
            width: 100%;
            max-width: 560px;
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
            border: 1.5px solid #E5E7EB;
            overflow: hidden;
            animation: dtModalSlide 0.25s ease-out;
        }
        @keyframes dtModalSlide {
            from { transform: translateY(16px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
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
                        <span>Courier Partners &amp; Methods</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">Carrier APIs not connected</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Review carrier options and saved configuration. Carrier booking, live tracking, and carrier label generation are not connected.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/shipping/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>All Shipments</span>
                    </a>
                    <a href="/admin/shipping/rates.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
                        <span>Rate Matrix</span>
                    </a>
                    <a href="/admin/shipping/audit.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        <span>Shipping Audit</span>
                    </a>
                </div>
            </div>

            <!-- Security Notice Banner -->
            <div style="background:#FAF8F4; border:1px solid #EAE5D9; border-left:4px solid #8A681F; border-radius:8px; padding:12px 16px; margin-bottom:18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <div style="width:32px; height:32px; border-radius:8px; background:#FAF5E8; border:1px solid #D4AF37; display:flex; align-items:center; justify-content:center;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    </div>
                    <div>
                        <div style="font-size:12.5px; font-weight:800; color:#181512;">Section 27 Zero Secret Exposure Protocol Active</div>
                        <div style="font-size:11.5px; color:#64748B;">This project has no live carrier connector. No API credentials are loaded or tested on this page.</div>
                    </div>
                </div>
                <span class="adm-badge gold" style="font-size:11px;">Webhook signature checks are implemented</span>
            </div>

            <!-- Courier Cards Grid -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span style="display:inline-flex; align-items:center; gap:6px;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>Available Carrier Options</span></h3>
                    <span class="adm-badge" style="background:#FAF5E8; color:#705114; font-weight:700; font-size:11.5px;"><span style="display:inline-block; width:6px; height:6px; border-radius:50%; background:#B8860B; margin-right:4px;"></span>Carrier booking unavailable</span>
                </div>
                <div class="dt-courier-grid" style="padding:18px 20px;">
                    <?php foreach ($carriers as $key => $c): ?>
                        <div class="dt-courier-card" id="carrier-card-<?= $key ?>">
                            <div>
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                    <h4 style="margin:0; font-size:1.02rem; font-weight:800; color:#181512;"><?= htmlspecialchars($c['carrier_name']) ?></h4>
                                    <span class="adm-badge <?= $c['is_configured'] ? 'success' : 'gold' ?>">
                                        Not connected
                                    </span>
                                </div>
                                <p style="font-size:0.80rem; color:#64748B; margin:0 0 12px 0;"><?= htmlspecialchars($c['sla']) ?></p>

                                <div style="background:#FAF8F4; border:1px solid #EAE5D9; border-radius:8px; padding:8px 12px; margin-bottom:14px;">
                                    <div class="dt-meta-row">
                                        <span class="dt-meta-label">Connection Status</span>
                                        <span class="dt-meta-val" id="status-<?= $key ?>" style="color:<?= $c['connection_status'] === 'Operational' ? '#15803D' : '#D97706' ?>; display:inline-flex; align-items:center; gap:4px;">
                                            <span style="display:inline-block; width:6px; height:6px; border-radius:50%; background:currentColor;"></span>
                                            <?= htmlspecialchars($c['connection_status']) ?>
                                        </span>
                                    </div>
                                    <div class="dt-meta-row">
                                        <span class="dt-meta-label">Provider Secret</span>
                                        <span class="dt-meta-val"><code style="font-size:11px; background:#FFFFFF; padding:2px 6px; border-radius:4px; border:1px solid #E5E7EB; color:#8A681F; font-family:monospace;"><?= htmlspecialchars($c['mask']) ?></code></span>
                                    </div>
                                    <div class="dt-meta-row">
                                        <span class="dt-meta-label">Last Successful Call</span>
                                        <span class="dt-meta-val" id="last-success-<?= $key ?>" style="font-size:11px;"><?= htmlspecialchars((string)$c['last_success']) ?></span>
                                    </div>
                                    <div class="dt-meta-row">
                                        <span class="dt-meta-label">Last Error</span>
                                        <span class="dt-meta-val" id="last-error-<?= $key ?>" style="font-size:11px; color:<?= $c['last_error'] === 'None' ? '#15803D' : '#DC2626' ?>;"><?= htmlspecialchars($c['last_error']) ?></span>
                                    </div>
                                </div>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; margin-top:10px;">
                                <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" id="test-btn-<?= $key ?>" disabled title="Live carrier connector is not implemented" style="display:inline-flex; align-items:center; gap:5px; font-size:11.5px; font-weight:700; opacity:.65; cursor:not-allowed;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                                    <span>Connector unavailable</span>
                                </button>
                                <button type="button" class="dt-btn dt-btn-gold dt-btn-sm" onclick="openCourierConfig(<?php echo htmlspecialchars(json_encode((string)($key), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($c['carrier_name'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($c['env_var'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($c['api_endpoint'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo in_array($key, ['delhivery', 'bluedart', 'tci'], true) ? 'true' : 'false'; ?>)" style="font-size:11.5px; font-weight:800; display:inline-flex; align-items:center; gap:5px;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                                    <span>View setup</span>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<!-- Courier Configuration Modal -->
<div id="dtCourierConfigModal" class="dt-modal-overlay" onclick="if(event.target===this) closeCourierConfig();">
    <div class="dt-modal-box">
        <div style="padding:16px 20px; border-bottom:1px solid #E5E7EB; display:flex; justify-content:space-between; align-items:center; background:#FAF8F4;">
            <div style="display:flex; align-items:center; gap:8px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                <h3 id="cfgModalTitle" style="margin:0; font-size:1.05rem; font-weight:800; color:#181512;">Logistics Carrier Config</h3>
            </div>
            <button type="button" onclick="closeCourierConfig()" style="background:none; border:none; cursor:pointer; color:#64748B; padding:4px; display:flex;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div style="padding:20px;">
            <div id="cfgWebhookSection" style="margin-bottom:14px;">
                <label style="display:block; font-size:12px; font-weight:700; color:#374151; margin-bottom:4px;">Webhook receiver URL</label>
                <div style="display:flex; gap:6px;">
                    <input type="text" id="cfgWebhookUrl" readonly style="flex:1; background:#F9FAFB; border:1px solid #D1D5DB; border-radius:6px; padding:7px 10px; font-size:12px; font-family:monospace; color:#1F2937;" value="">
                    <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" onclick="copyWebhookUrl()" style="font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                        <span>Copy</span>
                    </button>
                </div>
                <div style="font-size:11px; color:#64748B; margin-top:3px;">Receiver route only. Live status sync requires a configured shared secret and courier-side webhook setup.</div>
            </div>

            <div id="cfgWebhookUnavailable" style="display:none; margin-bottom:14px; padding:10px; border:1px solid #FCD34D; border-radius:6px; color:#7C2D12; background:#FFFBEB; font-size:12px;">No webhook receiver is implemented for this carrier.</div>

            <div style="margin-bottom:14px;">
                <label style="display:block; font-size:12px; font-weight:700; color:#374151; margin-bottom:4px;">Setup environment keys (not saved here)</label>
                <div id="cfgEnvVars" style="background:#FAF8F4; border:1px solid #E5E7EB; border-radius:6px; padding:8px 12px; font-family:monospace; font-size:12px; color:#8A681F; font-weight:700;">
                    DELHIVERY_API_TOKEN
                </div>
                <div style="font-size:11px; color:#64748B; margin-top:4px;">In compliance with Section 27 security protocol, secrets are never stored in HTML or plain database fields.</div>
            </div>

            <div style="margin-bottom:16px;">
                <label style="display:block; font-size:12px; font-weight:700; color:#374151; margin-bottom:4px;">Provider endpoint reference (not connected)</label>
                <input type="text" id="cfgApiEndpoint" readonly style="width:100%; background:#F9FAFB; border:1px solid #D1D5DB; border-radius:6px; padding:7px 10px; font-size:12px; font-family:monospace; color:#4B5563;" value="">
            </div>

            <div style="display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" onclick="closeCourierConfig()">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function testCarrierHealth(carrierCode, btn) {
    if (!btn || btn.disabled) return;
    if (typeof window.showToast === 'function') {
        window.showToast('No live carrier connector is configured; no connection test was performed.', 'warning');
    }
}

function openCourierConfig(code, name, envVar, endpoint, webhookSupported) {
    document.getElementById('cfgModalTitle').innerText = name + ' Configuration';
    document.getElementById('cfgEnvVars').innerText = envVar;
    document.getElementById('cfgApiEndpoint').value = endpoint;
    document.getElementById('cfgWebhookSection').style.display = webhookSupported ? '' : 'none';
    document.getElementById('cfgWebhookUnavailable').style.display = webhookSupported ? 'none' : '';
    document.getElementById('cfgWebhookUrl').value = webhookSupported ? window.location.origin + '/api/webhooks/' + code + '.php' : '';
    document.getElementById('dtCourierConfigModal').classList.add('active');
}

function closeCourierConfig() {
    document.getElementById('dtCourierConfigModal').classList.remove('active');
}

function copyWebhookUrl() {
    var input = document.getElementById('cfgWebhookUrl');
    input.select();
    if (!input.value) return;
    navigator.clipboard.writeText(input.value).then(function() {
        if (typeof window.showToast === 'function') window.showToast('Webhook receiver URL copied. Courier-side setup and secret configuration are still required.', 'warning');
    }).catch(function() {
        if (typeof window.showToast === 'function') window.showToast('Clipboard access failed. Copy the selected URL manually.', 'warning');
    });
}
</script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
