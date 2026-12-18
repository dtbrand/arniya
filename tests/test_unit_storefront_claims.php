<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    'header' => file_get_contents($root . '/includes/header.php'),
    'productHeader' => file_get_contents($root . '/includes/singelproduthader.php'),
    'footer' => file_get_contents($root . '/includes/footer.php'),
    'product' => file_get_contents($root . '/product.php'),
    'about' => file_get_contents($root . '/about-us.php'),
    'contact' => file_get_contents($root . '/contact.php'),
    'shipping' => file_get_contents($root . '/shipping.php'),
    'terms' => file_get_contents($root . '/terms.php'),
    'privacy' => file_get_contents($root . '/privacy.php'),
];

foreach ($files as $name => $contents) {
    if (!is_string($contents)) {
        fwrite(STDERR, "FAIL: Could not read {$name} source\n");
        exit(1);
    }
}

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$removedClaims = [
    '100% Original Product', 'Certified Pure Handloom Silk', 'Fast Delivery in 3–5 Days',
    '7-Day Fast Exchange', 'Zero-Hassle Doorstep Pickup', 'Complimentary Royal Packaging',
    'Certified Handlooms', 'Tested gold zari', 'Pan-India Insured Dispatch',
    'Express courier to all pin codes', 'Silk Mark Certified', 'Authentic ethnic couture',
    'silk authenticity guarantee',
];
foreach ($removedClaims as $claim) {
    $assert(!str_contains($files['header'] . $files['productHeader'] . $files['footer'] . $files['product'] . $files['about'] . $files['contact'] . $files['shipping'] . $files['terms'] . $files['privacy'], $claim), "Unverified storefront claim must not render: {$claim}");
}

$aboutSource = $files['about'];
$assert(str_contains($aboutSource, "getContactSetting('about_narrative', '', \$contactSettings)")
    && str_contains($aboutSource, "getContactSetting('contact_showroom_address', '', \$contactSettings)"), 'About page uses saved narrative and address or leaves them blank');
$assert(!str_contains($aboutSource, '120+ Active Looms') && !str_contains($aboutSource, '50,000+ Sarees')
    && !str_contains($aboutSource, '28,000+ Across India') && !str_contains($aboutSource, '24AAACR4920M1Z2')
    && !str_contains($aboutSource, '100% Genuine Mill Guarantee'), 'About page contains no invented production, shipping, or GST claims');
$assert(str_contains($files['contact'], "getContactVal('contact_showroom_address', '', \$contactSettings)")
    && str_contains($files['contact'], 'Address not published')
    && !str_contains($files['contact'], 'Surat Central Cargo Terminal')
    && !str_contains($files['contact'], 'maps.google.com/?q=Surat+Textile'), 'Contact page only displays saved business address and does not invent a cargo facility or map location');
$assert(str_contains($files['contact'], 'This form prepares a message in WhatsApp')
    && str_contains($files['contact'], 'window.open(')
    && str_contains($files['contact'], 'noopener,noreferrer'), 'Contact form accurately describes its WhatsApp draft and opens it safely');
$assert(str_contains($files['shipping'], 'Live carrier serviceability and delivery estimates are not currently available')
    && str_contains($files['shipping'], 'does not query carrier tracking systems live')
    && !str_contains($files['shipping'], '100% Transit Insured')
    && !str_contains($files['shipping'], '28,000+ Indian pincodes')
    && !str_contains($files['shipping'], '24–48 Hours'), 'Shipping page states current carrier limits and has no invented coverage, insurance, or timeline claims');
$assert(str_contains($files['terms'], 'id="terms-4"')
    && str_contains($files['terms'], 'submitting it opens a review')
    && !str_contains($files['terms'], 'Net-15')
    && !str_contains($files['terms'], '50% advance booking')
    && !str_contains($files['terms'], 'Surat Textile Market Association'), 'Terms page preserves the return anchor and reflects recorded order/return behavior instead of invented trade terms');
$assert(str_contains($files['privacy'], 'IP address, browser user agent')
    && str_contains($files['privacy'], 'Google Fonts')
    && str_contains($files['privacy'], 'does not publish a fixed retention period')
    && !str_contains($files['privacy'], 'TLS 1.3')
    && !str_contains($files['privacy'], 'daily automated backups')
    && !str_contains($files['privacy'], 'Zero Third-Party Selling'), 'Privacy page identifies actual data categories and external services without unsupported security/retention promises');
$assert(!str_contains($files['terms'] . $files['privacy'] . $files['shipping'], 'August 2026')
    && !str_contains($files['terms'] . $files['privacy'] . $files['shipping'], '›'), 'Policy pages have no stale effective date or text glyph masquerading as a navigation icon');

$assert(str_contains($files['header'], 'Availability, timing, and charges depend on destination.'), 'Global header must explain destination-dependent delivery details');
$assert(str_contains($files['product'], 'Contact us to confirm these details before placing your order.'), 'Product page must direct customers to confirm delivery details');
$assert(str_contains($files['footer'], 'https://wa.me/917046363528'), 'Footer must retain the confirmed official WhatsApp contact');
$assert(!str_contains($files['footer'], 'https://instagram.com"') && !str_contains($files['footer'], 'https://facebook.com"') && !str_contains($files['footer'], 'https://youtube.com"'), 'Footer must not link to generic, unverified social homepages');

fwrite(STDOUT, "PASS: {$checks} storefront claim checks\n");
