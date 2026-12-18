<?php
/** Privacy information for DT Brand's & Jai Hanuman Tex. */
require_once __DIR__ . '/src/Auth.php';
\DTBrand\Auth::initSession();
$pageTitle = "Privacy Information — DT Brand's & Jai Hanuman Tex";
$officialWhatsApp = '917046363528';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="How DT Brand's and Jai Hanuman Tex use information submitted through this website." />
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
            <div class="dt-policy-breadcrumb"><a href="/">Home</a><span class="sep"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span><span style="color:#FAF5E8;">Privacy Information</span></div>
            <div class="dt-policy-badge"><span>Privacy information</span></div>
            <h1 class="dt-policy-title">Privacy <span class="gold">Information</span></h1>
            <p class="dt-policy-subtitle">This page describes the information the website may handle when you browse, use an account, or place an order.</p>
        </div>
    </section>

    <div class="dt-policy-main-wrap">
        <div class="dt-policy-layout">
            <aside class="dt-policy-sidebar">
                <div class="dt-sidebar-heading"><span>Privacy topics</span></div>
                <ul class="dt-sidebar-nav">
                    <li><a href="#privacy-1"><span>Information handled</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#privacy-2"><span>How it is used</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#privacy-3"><span>Service providers</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#privacy-4"><span>Security and retention</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                    <li><a href="#privacy-5"><span>Requests and contact</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a></li>
                </ul>
            </aside>

            <div class="dt-policy-content">
                <article class="dt-policy-card" id="privacy-1">
                    <div class="dt-card-head"><div class="dt-card-num-badge">01</div><h2 class="dt-card-title">Information handled by the website</h2></div>
                    <p>Depending on the features you use, information may include your name, phone number, email, account or business profile, delivery and billing address, products and orders, payment references, return requests, and messages you submit. Security and transaction records may also include technical details such as IP address, browser user agent, and event time.</p>
                </article>
                <article class="dt-policy-card" id="privacy-2">
                    <div class="dt-card-head"><div class="dt-card-num-badge">02</div><h2 class="dt-card-title">How information is used</h2></div>
                    <p>Information is used to operate accounts and the catalog, calculate and process orders, record payment and return status, provide customer support, protect accounts and transactions, and maintain operational records.</p>
                    <p>Only submit information needed for your request. Do not send passwords, one-time codes, or full payment credentials through a support message.</p>
                </article>
                <article class="dt-policy-card" id="privacy-3">
                    <div class="dt-card-head"><div class="dt-card-num-badge">03</div><h2 class="dt-card-title">Service providers and external services</h2></div>
                    <p>When a third-party payment, hosting, messaging, or other service is used, information needed for that service may be processed by its provider under that provider's own terms and privacy practices. Some pages load web fonts from Google Fonts, which means the browser requests those font assets from Google.</p>
                    <p>The site does not currently have a live carrier tracking connector or claim that every order triggers automated WhatsApp or SMS updates. Contact forms that open WhatsApp prepare a draft; the message is sent only if you choose to send it in WhatsApp.</p>
                </article>
                <article class="dt-policy-card" id="privacy-4">
                    <div class="dt-card-head"><div class="dt-card-num-badge">04</div><h2 class="dt-card-title">Security and retention</h2></div>
                    <p>The application uses account permissions, session protections, request validation, and security or transaction records. These application controls do not certify the security, encryption, or backup configuration of every hosting or external service.</p>
                    <p>Account, order, support, and security records may be retained for service operation, dispute handling, security, and applicable record-keeping needs. This site does not publish a fixed retention period here.</p>
                </article>
                <article class="dt-policy-card" id="privacy-5">
                    <div class="dt-card-head"><div class="dt-card-num-badge">05</div><h2 class="dt-card-title">Privacy requests and contact</h2></div>
                    <p>You can update some account information through your account. For a privacy question or request to review, correct, or remove information, contact the team using the official WhatsApp channel. We may need to verify account ownership before acting on a request.</p>
                    <div class="dt-card-btn-row"><a href="https://wa.me/<?= htmlspecialchars($officialWhatsApp, ENT_QUOTES, 'UTF-8') ?>?text=<?= urlencode('Hello, I have a privacy question or data request.') ?>" target="_blank" rel="noopener noreferrer" class="dt-btn-emerald" style="display:inline-flex;justify-content:center;text-decoration:none;">Contact on WhatsApp</a><a href="/contact.php" class="dt-btn-pale">Contact information</a></div>
                </article>
            </div>
        </div>
    </div>
</main>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
