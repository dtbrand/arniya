<?php
/* Require the admin guard before handling any marketing request. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * discount-rules.php - DT Brand's Admin Tiered Discount & Volume Incentives Policy
 * DT Brand's & Jai Hanuman Tex — Section 26 Master Architecture
 */
$page_title = "Trade Pricing & Discount Rules";
$active_nav = "marketing";

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trade Pricing &amp; Discount Rules - DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <style>
        .dt-nav-tabs {
            display: flex;
            gap: 8px;
            border-bottom: 1.5px solid #EAE5D9;
            margin-bottom: 20px;
            overflow-x: auto;
            padding-bottom: 2px;
        }
        .dt-nav-tab {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 16px;
            font-size: 13px;
            font-weight: 700;
            color: #64748B;
            text-decoration: none;
            border-bottom: 2.5px solid transparent;
            white-space: nowrap;
            transition: all 0.2s ease;
        }
        .dt-nav-tab:hover { color: #8A681F; }
        .dt-nav-tab.active {
            color: #8A681F;
            border-bottom-color: #D4AF37;
            background: #FAF5E8;
            border-radius: 6px 6px 0 0;
        }
        .dt-policy-card {
            background: #FFFFFF;
            border: 1.2px solid #EAE5D9;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        }
        .dt-policy-card:hover {
            border-color: #D4AF37;
        }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0;">
                        <span>Trade Pricing &amp; Discount Rules</span>
                        <span class="adm-badge gold">Read-only checkout rules</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Review the pricing and eligibility checks currently enforced by checkout. This page does not edit discount rules.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <a href="/admin/marketing/coupons.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:34px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                        <span>Coupons Studio</span>
                    </a>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <div class="dt-nav-tabs">
                <a href="/admin/marketing/coupons.php" class="dt-nav-tab">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                    <span>Coupons Studio</span>
                </a>
                <a href="/admin/marketing/discount-rules.php" class="dt-nav-tab active">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                    <span>Discount Rules</span>
                </a>
                <a href="/admin/marketing/usage.php" class="dt-nav-tab">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                    <span>Coupon Usage Ledger</span>
                </a>
                <a href="/admin/marketing/expired.php" class="dt-nav-tab">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    <span>Expired Codes</span>
                </a>
                <a href="/admin/marketing/audit.php" class="dt-nav-tab">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    <span>Security Audit</span>
                </a>
            </div>

            <div role="status" style="background:#FFFBEB;border:1px solid #FCD34D;color:#92400E;padding:12px 14px;border-radius:8px;margin-bottom:16px;font-weight:600;">
                Quantity-based volume discounts are not connected to cart or checkout. Checkout applies the saved product price for the customer's authorized role, enforces wholesale MCQ and full-set eligibility, and validates saved coupon records. No volume-tier rule editor or saved tier configuration is available here.
            </div>

            <!-- Verified Checkout Rules -->
            <div class="dt-policy-card">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                    <div>
                        <h3 style="margin:0 0 4px 0; font-size:1.05rem; font-weight:800; color:#181512;">1. Wholesale Single-Piece MCQ Requirement</h3>
                        <p style="margin:0; font-size:0.8rem; color:#64748B;">Checkout rejects wholesale single-piece quantities that are below the product's MCQ or not a whole multiple of it.</p>
                    </div>
                    <span class="adm-badge success" style="font-weight:700;">Active checkout validation</span>
                </div>
                <div style="background:#FAF8F4; padding:12px 16px; border-radius:8px; border:1px solid #EAE5D9; font-size:12.5px; line-height:1.5;">
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px;">
                        <div><strong>Formula:</strong> <code>MCQ = Color Count × Size Count</code></div>
                        <div><strong>Role Scope:</strong> <span class="dt-channel-pill dt-channel-wholesaler">WHOLESALER</span></div>
                        <div><strong>Enforced in:</strong> Cart validation and order validation</div>
                        <div><strong>Price effect:</strong> Wholesale product price applies; MCQ itself is not a discount.</div>
                    </div>
                </div>
            </div>

            <div class="dt-policy-card">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                    <div>
                        <h3 style="margin:0 0 4px 0; font-size:1.05rem; font-weight:800; color:#181512;">2. Role-Specific Product Pricing</h3>
                        <p style="margin:0; font-size:0.8rem; color:#64748B;">Cart and order totals use the product price belonging to the authorized customer role.</p>
                    </div>
                    <span class="adm-badge success" style="font-weight:700;">Active checkout pricing</span>
                </div>
                <div style="background:#FAF8F4; padding:12px 16px; border-radius:8px; border:1px solid #EAE5D9; font-size:12.5px; line-height:1.5;">
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px;">
                        <div><strong>Role prices:</strong> Retail, wholesale, retailer, and reseller product fields</div>
                        <div><strong>Full-set prices:</strong> Role-specific configured price × pieces per set</div>
                        <div><strong>Quantity discount:</strong> No automatic percentage tier is applied</div>
                        <div><strong>Configured in:</strong> Product pricing fields</div>
                    </div>
                </div>
            </div>

            <div class="dt-policy-card">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                    <div>
                        <h3 style="margin:0 0 4px 0; font-size:1.05rem; font-weight:800; color:#181512;">3. Full-Set Access Control</h3>
                        <p style="margin:0; font-size:0.8rem; color:#64748B;">Checkout only permits full-set products for wholesale and retailer roles.</p>
                    </div>
                    <span class="adm-badge success" style="font-weight:700;">Active access control</span>
                </div>
                <div style="background:#FAF8F4; padding:12px 16px; border-radius:8px; border:1px solid #EAE5D9; font-size:12.5px; line-height:1.5;">
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px;">
                        <div><strong>Allowed:</strong> Wholesale and retailer roles</div>
                        <div><strong>Blocked:</strong> Customer and reseller roles</div>
                        <div><strong>Order check:</strong> Role is resolved from the authenticated session</div>
                        <div><strong>Quantity discounts:</strong> No additional full-set volume tier</div>
                    </div>
                </div>
            </div>

            <div class="dt-policy-card">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                    <div>
                        <h3 style="margin:0 0 4px 0; font-size:1.05rem; font-weight:800; color:#181512;">4. Saved Coupon Discounts</h3>
                        <p style="margin:0; font-size:0.8rem; color:#64748B;">A coupon is discounted only after the server validates its saved record and checkout conditions.</p>
                    </div>
                    <span class="adm-badge success" style="font-weight:700;">Active server-side validation</span>
                </div>
                <div style="background:#FAF8F4; padding:12px 16px; border-radius:8px; border:1px solid #EAE5D9; font-size:12.5px; line-height:1.5;">
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px;">
                        <div><strong>Checks:</strong> Status, start/end dates, channel, minimum spend, and usage limits</div>
                        <div><strong>Discount:</strong> Saved percentage or flat amount, capped by the record and subtotal</div>
                        <div><strong>Storage:</strong> <code>coupons</code>; redemptions recorded in <code>coupon_usages</code></div>
                        <div><strong>Admin editor:</strong> <a href="/admin/marketing/coupons.php" style="color:#8A681F;font-weight:700;">Coupons Studio</a></div>
                    </div>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
