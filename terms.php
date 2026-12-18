<?php
/** Store terms for DT Brand's & Jai Hanuman Tex. */
require_once __DIR__ . '/src/Auth.php';
\DTBrand\Auth::initSession();
$pageTitle = "Terms & Conditions — DT Brand's & Jai Hanuman Tex";
$officialWhatsApp = '917046363528';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="Terms for browsing and placing orders with DT Brand's and Jai Hanuman Tex." />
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
            <div class="dt-policy-breadcrumb"><a href="/">Home</a><span class="sep"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span><span style="color:#FAF5E8;">Terms &amp; Conditions</span></div>
            <div class="dt-policy-badge"><span>Store information</span></div>
            <h1 class="dt-policy-title">Terms &amp; <span class="gold">Conditions</span></h1>
            <p class="dt-policy-subtitle">Review the product details, account pricing, shipping charge, payment method, and total shown on the site before placing an order.</p>
        </div>
    </section>

    <div class="dt-policy-main-wrap">
        <div class="dt-policy-layout">
            <aside class="dt-policy-sidebar">
                <div class="dt-sidebar-heading"><span>Order information</span></div>
                <ul class="dt-sidebar-nav">
                    <li><a href="#terms-1"><span>Accounts and products</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#terms-2"><span>Orders and payment</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#terms-3"><span>Shipping and tracking</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#terms-4"><span>Return requests</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#terms-5"><span>Help and business quotes</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                </ul>
                <div class="dt-sidebar-concierge">
                    <h4>Need clarification?</h4>
                    <p>Ask the team about an order or a written business quote.</p>
                    <a href="https://wa.me/<?= htmlspecialchars($officialWhatsApp, ENT_QUOTES, 'UTF-8') ?>?text=<?= urlencode('Hello, I have a question about the store terms.') ?>" target="_blank" rel="noopener noreferrer" class="dt-btn-emerald" style="width:100%;box-sizing:border-box;display:inline-flex;justify-content:center;text-decoration:none;">Contact on WhatsApp</a>
                </div>
            </aside>

            <div class="dt-policy-content">
                <article class="dt-policy-card" id="terms-1">
                    <div class="dt-card-head"><div class="dt-card-num-badge">01</div><h2 class="dt-card-title">Accounts and product information</h2></div>
                    <p>Provide accurate account and delivery information. Some products and prices depend on the account type and saved account status. Product descriptions, options, availability, and the price shown for your account are the information to review before ordering.</p>
                </article>
                <article class="dt-policy-card" id="terms-2">
                    <div class="dt-card-head"><div class="dt-card-num-badge">02</div><h2 class="dt-card-title">Orders and payment</h2></div>
                    <p>The checkout recalculates item prices, discounts, tax, and shipping before creating an order. Use the payment methods displayed during checkout and review the order total before paying. An order's saved payment status is the source shown for payment confirmation.</p>
                    <p>The site does not promise unlisted bank-credit terms, advance percentages, or payment methods. Confirm any business-specific quote or arrangement with the team in writing before relying on it.</p>
                </article>
                <article class="dt-policy-card" id="terms-3">
                    <div class="dt-card-head"><div class="dt-card-num-badge">03</div><h2 class="dt-card-title">Shipping and tracking</h2></div>
                    <p>Applicable shipping charges appear in checkout. This site does not currently provide a carrier-backed delivery estimate or live carrier tracking. See <a href="/shipping.php">Shipping &amp; Delivery Information</a> for the current site behavior.</p>
                </article>
                <article class="dt-policy-card" id="terms-4">
                    <div class="dt-card-head"><div class="dt-card-num-badge">04</div><h2 class="dt-card-title">Return requests</h2></div>
                    <p>Where the return request option is available in your account, submitting it opens a review. A request does not by itself approve a refund, replacement, or store credit. The order and return record show the saved decision and any next steps.</p>
                    <p>This page does not set an unverified inspection deadline, proof requirement, or automatic refund promise. Contact the team if you need clarification about a specific order.</p>
                </article>
                <article class="dt-policy-card" id="terms-5">
                    <div class="dt-card-head"><div class="dt-card-num-badge">05</div><h2 class="dt-card-title">Help and business quotes</h2></div>
                    <p>For a business purchase, confirm any product, quantity, payment, or delivery arrangement that is not shown in your order details before proceeding. Mandatory rights under applicable law are not waived by this page.</p>
                    <div class="dt-card-btn-row"><a href="/contact.php" class="dt-btn-pale">Contact information</a></div>
                </article>
            </div>
        </div>
    </div>
</main>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
