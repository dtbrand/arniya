<?php
/**
 * shipping.php — checkout and delivery information for DT Brand's & Jai Hanuman Tex.
 */
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/Auth.php';
require_once __DIR__ . '/src/PublicContactSettings.php';

use DTBrand\Auth;
use DTBrand\Database;
use DTBrand\PublicContactSettings;

Auth::initSession();

$contactSettings = [];
try {
    if (Database::getConnection() !== null && !Database::isMockMode()) {
        foreach (Database::query('SELECT key_name, `value` FROM settings WHERE key_name IN ("contact_whatsapp_hotline", "whatsapp_number")') as $row) {
            $contactSettings[(string)$row['key_name']] = trim((string)($row['value'] ?? ''));
        }
    }
} catch (\Throwable $e) {
    // The confirmed official WhatsApp contact below remains available if storage is offline.
}

$publicWhatsApp = PublicContactSettings::resolveWhatsApp($contactSettings);
$whatsappHotline = $publicWhatsApp['display'];
$cleanPhone = $publicWhatsApp['target'];
$pageTitle = "Shipping & Delivery Information — DT Brand's & Jai Hanuman Tex";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="Shipping charges and delivery information for DT Brand's and Jai Hanuman Tex orders." />
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Inter:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="/assets/css/home.css?v=<?= @filemtime(__DIR__ . '/assets/css/home.css') ?: '3.3.0' ?>">
    <link rel="stylesheet" href="/assets/css/policies.css?v=<?= @filemtime(__DIR__ . '/assets/css/policies.css') ?: '3.3.0' ?>">
</head>
<body>
<?php include_once __DIR__ . '/includes/shophader.php'; ?>

<main class="dt-policy-wrapper">
    <section class="dt-policy-hero">
        <div class="dt-policy-hero-inner">
            <div class="dt-policy-breadcrumb">
                <a href="/">Home</a>
                <span class="sep"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                <span style="color:#FAF5E8;">Shipping &amp; Delivery</span>
            </div>
            <div class="dt-policy-badge">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                <span>Order Delivery Information</span>
            </div>
            <h1 class="dt-policy-title">Shipping &amp; <span class="gold">Delivery</span></h1>
            <p class="dt-policy-subtitle">Applicable shipping charges appear in checkout. Live carrier serviceability and delivery estimates are not currently available on this site.</p>
            <div class="dt-policy-meta-strip">
                <div class="dt-policy-meta-item"><span>Shipping charge: <strong>Shown before payment</strong></span></div>
                <div class="dt-policy-meta-item"><span>Carrier estimate: <strong>Not available here</strong></span></div>
            </div>
        </div>
    </section>

    <div class="dt-policy-main-wrap">
        <div class="dt-policy-layout">
            <aside class="dt-policy-sidebar">
                <div class="dt-sidebar-heading">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                    <span>Delivery Information</span>
                </div>
                <ul class="dt-sidebar-nav">
                    <li><a href="#ship-charges"><span>Shipping charges</span><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#ship-timing"><span>Delivery timing</span><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#ship-tracking"><span>Order tracking</span><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#ship-address"><span>Address and delivery issues</span><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                </ul>
                <div class="dt-sidebar-concierge">
                    <h4>Need order help?</h4>
                    <p>Contact the team on the official WhatsApp channel and include your order number.</p>
                    <a href="https://wa.me/<?= htmlspecialchars($cleanPhone, ENT_QUOTES, 'UTF-8') ?>?text=<?= urlencode('Hello, I need help with my order delivery.') ?>" target="_blank" rel="noopener noreferrer" class="dt-btn-emerald" style="width:100%; box-sizing:border-box; font-size:0.75rem; padding:8px 12px; display:inline-flex; align-items:center; justify-content:center; gap:6px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                        <span>Contact on WhatsApp</span>
                    </a>
                </div>
            </aside>

            <div class="dt-policy-content">
                <article class="dt-policy-card" id="ship-charges">
                    <div class="dt-card-head"><div class="dt-card-num-badge">01</div><h2 class="dt-card-title">Shipping charges</h2></div>
                    <p>The checkout calculates the applicable shipping charge using the store's current checkout settings. Review the final order total before you pay. The site does not currently request live carrier rates.</p>
                </article>
                <article class="dt-policy-card" id="ship-timing">
                    <div class="dt-card-head"><div class="dt-card-num-badge">02</div><h2 class="dt-card-title">Processing and delivery timing</h2></div>
                    <p>This page does not promise a dispatch date or delivery timeframe. Check your order confirmation and saved order status for current information. Actual delivery timing depends on order processing and the carrier handling the parcel.</p>
                </article>
                <article class="dt-policy-card" id="ship-tracking">
                    <div class="dt-card-head"><div class="dt-card-num-badge">03</div><h2 class="dt-card-title">Order tracking</h2></div>
                    <p>When a carrier and tracking reference are saved to an order, you can review those details in your account. The website displays saved order status and does not query carrier tracking systems live. Use the carrier's own tracking service when carrier details are available.</p>
                    <div class="dt-card-btn-row"><a href="/account.php" class="dt-btn-pale">View your account</a></div>
                </article>
                <article class="dt-policy-card" id="ship-address">
                    <div class="dt-card-head"><div class="dt-card-num-badge">04</div><h2 class="dt-card-title">Delivery address and order issues</h2></div>
                    <p>Check that the delivery address and PIN code are correct before placing your order. If you need help with an order or delivery issue, contact the team with your order number.</p>
                    <div class="dt-card-btn-row"><a href="/contact.php" class="dt-btn-pale">Contact information</a></div>
                </article>
            </div>
        </div>
    </div>
</main>

<?php include_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
