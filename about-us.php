<?php
/**
 * about-us.php — saved brand story for DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/Auth.php';
require_once __DIR__ . '/src/PublicContactSettings.php';
use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\PublicContactSettings;

Auth::initSession();

$contactSettings = [];
$aboutContentReadStatus = 'unavailable';
try {
    if (Database::getConnection() !== null && !Database::isMockMode()) {
        foreach (Database::query('SELECT key_name, `value` FROM settings WHERE key_name LIKE "contact_%" OR key_name LIKE "about_%" OR key_name = "whatsapp_number"') as $r) {
            $contactSettings[$r['key_name']] = (string)$r['value'];
        }
        $aboutContentReadStatus = 'database';
    }
} catch (\Throwable $e) {
    $aboutContentReadStatus = 'query_error';
}

function getContactSetting(string $k, string $def, array $settings): string {
    $v = trim((string)($settings[$k] ?? ''));
    return $v !== '' ? $v : $def;
}

$showroomAddress    = getContactSetting('contact_showroom_address', '', $contactSettings);
$publicWhatsApp     = PublicContactSettings::resolveWhatsApp($contactSettings);
$whatsappHotline    = $publicWhatsApp['display'];
$aboutHeadline      = getContactSetting('about_headline', "About DT Brand's", $contactSettings);
$aboutNarrative     = getContactSetting('about_narrative', '', $contactSettings);
$aboutLoomsStat     = getContactSetting('about_looms_stat', '', $contactSettings);
$aboutEstablished   = getContactSetting('about_wholesale_stat', '', $contactSettings);
$aboutMetaDesc      = getContactSetting('about_meta_desc', "Learn about DT Brand's and Jai Hanuman Tex.", $contactSettings);

$cleanPhone = $publicWhatsApp['target'];

$pageTitle = "About DT Brand's & Jai Hanuman Tex";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="<?= htmlspecialchars($aboutMetaDesc !== '' ? $aboutMetaDesc : "Learn about DT Brand's and Jai Hanuman Tex.", ENT_QUOTES, 'UTF-8') ?>" />
    <title><?= htmlspecialchars($pageTitle) ?></title>

    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Inter:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />

    <link rel="stylesheet" href="/assets/css/home.css?v=<?= @filemtime(__DIR__ . '/assets/css/home.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/assets/css/policies.css?v=<?= @filemtime(__DIR__ . '/assets/css/policies.css') ?: '3.2.1' ?>">
</head>
<body>

<?php include_once __DIR__ . '/includes/shophader.php'; ?>

<main class="dt-policy-wrapper">
    <!-- ════════════ MASTER LUXURY HERO BANNER ════════════ -->
    <section class="dt-policy-hero">
        <div class="dt-policy-hero-inner">
            <div class="dt-policy-breadcrumb">
                <a href="/">Home</a>
                <span class="sep"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                <span>Brand Story</span>
                <span class="sep"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                <span style="color:#FAF5E8;">About Our Heritage</span>
            </div>

            <div class="dt-policy-badge">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 2L2 7l10 5 10-5-10-5z"></path><path d="M2 17l10 5 10-5"></path><path d="M2 12l10 5 10-5"></path></svg>
                <span>Brand Story</span>
            </div>

            <h1 class="dt-policy-title"><?= htmlspecialchars($aboutHeadline !== '' ? $aboutHeadline : "About DT Brand's", ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="dt-policy-subtitle">Information about DT Brand's and Jai Hanuman Tex.</p>

            <?php if ($aboutEstablished !== '' || $aboutLoomsStat !== '' || $showroomAddress !== ''): ?>
            <div class="dt-policy-meta-strip">
                <?php if ($aboutEstablished !== ''): ?>
                <div class="dt-policy-meta-item">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    <span>Established: <strong><?= htmlspecialchars($aboutEstablished, ENT_QUOTES, 'UTF-8') ?></strong></span>
                </div>
                <?php endif; ?>
                <?php if ($aboutLoomsStat !== ''): ?>
                <div class="dt-policy-meta-item">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                    <span>Loom Capacity: <strong><?= htmlspecialchars($aboutLoomsStat, ENT_QUOTES, 'UTF-8') ?></strong></span>
                </div>
                <?php endif; ?>
                <?php if ($showroomAddress !== ''): ?>
                <div class="dt-policy-meta-item">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                    <span>Hub: <strong><?= htmlspecialchars($showroomAddress, ENT_QUOTES, 'UTF-8') ?></strong></span>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ════════════ TWO-COLUMN CONTENT GRID ════════════ -->
    <div class="dt-policy-grid">
        
        <!-- MAIN EDITORIAL CONTENT -->
        <div class="dt-policy-content">

            <!-- Saved About content -->
            <article class="dt-policy-section">
                <div class="dt-section-badge">01</div>
                <h2 class="dt-section-title">About the Brand</h2>
                <?php if ($aboutNarrative !== ''): ?>
                    <p><?= nl2br(htmlspecialchars($aboutNarrative, ENT_QUOTES, 'UTF-8')) ?></p>
                <?php else: ?>
                    <p>Our brand story is not available yet. Contact our team for current product and business information.</p>
                <?php endif; ?>
            </article>

        </div>

        <!-- SIDEBAR: SAVED BUSINESS INFORMATION AND TRADE LINKS -->
        <aside class="dt-policy-sidebar">

            <!-- Saved business information -->
            <div class="dt-policy-card">
                <h3 class="dt-policy-card-title">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><line x1="9" y1="22" x2="9" y2="22.01"></line><line x1="15" y1="22" x2="15" y2="22.01"></line></svg>
                    <span>Business Information</span>
                </h3>
                
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px; font-size:0.85rem;">
                    <?php if ($aboutEstablished !== ''): ?>
                    <div style="display:flex; justify-content:space-between; border-bottom:1px solid #E2E8F0; padding-bottom:8px;">
                        <span style="color:#64748B;">Established:</span>
                        <strong style="color:#111827;"><?= htmlspecialchars($aboutEstablished, ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if ($aboutLoomsStat !== ''): ?>
                    <div style="display:flex; justify-content:space-between; border-bottom:1px solid #E2E8F0; padding-bottom:8px;">
                        <span style="color:#64748B;">Loom Capacity:</span>
                        <strong style="color:#111827;"><?= htmlspecialchars($aboutLoomsStat, ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if ($showroomAddress !== ''): ?>
                    <div style="display:flex; justify-content:space-between; border-bottom:1px solid #E2E8F0; padding-bottom:8px;">
                        <span style="color:#64748B;">Address:</span>
                        <strong style="color:#111827;"><?= htmlspecialchars($showroomAddress, ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if ($aboutEstablished === '' && $aboutLoomsStat === '' && $showroomAddress === ''): ?>
                        <p style="margin:0;color:#64748B;">No business details have been published.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Trade Quick Links -->
            <div class="dt-policy-card">
                <h3 class="dt-policy-card-title">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><polyline points="17 11 19 13 23 9"></polyline></svg>
                    <span>Trade Portals</span>
                </h3>
                <div style="display:flex; flex-direction:column; gap:8px; margin-top:12px;">
                    <a href="/wholesale" class="dt-policy-side-link" style="display:flex; align-items:center; justify-content:space-between; padding:10px 12px; background:#FAF5E8; border:1px solid #D4AF37; border-radius:6px; text-decoration:none; color:#181512; font-weight:700; font-size:12.5px;">
                        <span>Wholesale B2B Portal</span>
                        <span style="color:#8A681F; display:inline-flex; align-items:center;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                    </a>
                    <a href="/retailer" class="dt-policy-side-link" style="display:flex; align-items:center; justify-content:space-between; padding:10px 12px; background:#FAF5E8; border:1px solid #D4AF37; border-radius:6px; text-decoration:none; color:#181512; font-weight:700; font-size:12.5px;">
                        <span>Retailer Boutique Hub</span>
                        <span style="color:#8A681F; display:inline-flex; align-items:center;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                    </a>
                    <a href="/reseller" class="dt-policy-side-link" style="display:flex; align-items:center; justify-content:space-between; padding:10px 12px; background:#FAF5E8; border:1px solid #D4AF37; border-radius:6px; text-decoration:none; color:#181512; font-weight:700; font-size:12.5px;">
                        <span>Reseller Digital Passbook</span>
                        <span style="color:#8A681F; display:inline-flex; align-items:center;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                    </a>
                </div>
            </div>

            <!-- Direct WhatsApp Contact Card -->
            <div class="dt-policy-card dt-policy-cta-card" style="background:linear-gradient(135deg, #181512 0%, #2A241E 100%); border:1.5px solid #8A681F; border-radius:12px; padding:22px; color:#FAF5E8;">
                <h3 style="font-family:'Cinzel',serif; color:#D4AF37; font-size:1.05rem; margin:0 0 8px 0;">Contact Our Team</h3>
                <p style="font-size:0.82rem; color:#E5E1D7; margin-bottom:14px; line-height:1.5;">Ask us about our products and business services.</p>
                <a href="https://wa.me/<?= htmlspecialchars($cleanPhone, ENT_QUOTES, 'UTF-8') ?>?text=Namaste%20DT%20Brand%27s!%20I%20would%20like%20to%20learn%20more." target="_blank" rel="noopener noreferrer" class="dt-btn-emerald" style="display:inline-flex; align-items:center; justify-content:center; gap:8px; width:100%; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:800; font-size:13px; box-sizing:border-box;">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="#FFFFFF"><path d="M12 2C6.48 2 2 6.48 2 12c0 1.95.56 3.77 1.53 5.31L2 22l4.82-1.5C8.32 21.46 10.1 22 12 22c5.52 0 10-4.48 10-10S17.52 2 12 2zm5.42 14.19c-.23.64-1.32 1.25-1.84 1.32-.48.06-1.1.1-3.23-.78-2.56-1.06-4.22-3.66-4.35-3.83-.13-.17-1.04-1.38-1.04-2.63 0-1.25.66-1.86.89-2.12.23-.26.51-.32.68-.32.17 0 .34 0 .49.01.16.01.37-.06.58.44.22.53.75 1.83.82 1.96.07.13.11.29.02.47-.09.18-.14.29-.27.45-.13.16-.28.36-.4.48-.13.13-.26.28-.11.54.15.26.67 1.11 1.44 1.79.99.88 1.82 1.16 2.08 1.29.26.13.41.11.56-.06.15-.17.65-.76.82-1.02.17-.26.34-.22.58-.13.24.09 1.52.72 1.78.85.26.13.43.19.49.3.06.11.06.66-.17 1.3z"/></svg>
                    <span>Message on WhatsApp</span>
                </a>
            </div>

        </aside>
    </div>
</main>

<?php include_once __DIR__ . '/includes/footer.php'; ?>
<?php include_once __DIR__ . '/Shared/cart.php'; ?>
<?php include_once __DIR__ . '/Shared/wishlist.php'; ?>
<?php include_once __DIR__ . '/Shared/quickview.php'; ?>

</body>
</html>
