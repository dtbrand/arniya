<?php
declare(strict_types=1);

require_once __DIR__ . '/_sqlite_compat.php';
require_once __DIR__ . '/../src/StorefrontBrandSettings.php';
require_once __DIR__ . '/../src/OrderNumberSettings.php';
require_once __DIR__ . '/../src/PublicContactSettings.php';

use DTBrand\StorefrontBrandSettings;
use DTBrand\OrderNumberSettings;
use DTBrand\PublicContactSettings;

$checks = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$checks, &$failed): void {
    $checks++;
    if ($condition) echo "[PASS] {$message}\n";
    else { $failed++; echo "[FAIL] {$message}\n"; }
};

$installer = (string)file_get_contents(__DIR__ . '/../install.php');
$settingsPage = (string)file_get_contents(__DIR__ . '/../admin/settings/index.php');
$schema = (string)file_get_contents(__DIR__ . '/../database/schema.sql');
$master = (string)file_get_contents(__DIR__ . '/../database/arniya_master_production.sql');
$settingsApi = (string)file_get_contents(__DIR__ . '/../api/settings.php');
$paymentAdminPage = (string)file_get_contents(__DIR__ . '/../admin/settings/payment.php');
$companySettingsPage = (string)file_get_contents(__DIR__ . '/../admin/settings/company.php');
$generalSettingsPage = (string)file_get_contents(__DIR__ . '/../admin/settings/general.php');
$shippingSettingsPage = (string)file_get_contents(__DIR__ . '/../admin/settings/shipping.php');
$settingsShared = (string)file_get_contents(__DIR__ . '/../admin/settings/_shared.php');
$systemLogsPage = (string)file_get_contents(__DIR__ . '/../admin/system/logs.php');
$maintenanceGate = (string)file_get_contents(__DIR__ . '/../src/PublicMaintenanceGate.php');
$storefrontHeader = (string)file_get_contents(__DIR__ . '/../includes/shophader.php');
$orderManager = (string)file_get_contents(__DIR__ . '/../src/OrderManager.php');
$adminDashboard = (string)file_get_contents(__DIR__ . '/../admin/index.php');
$homePage = (string)file_get_contents(__DIR__ . '/../index.php');
$shopPage = (string)file_get_contents(__DIR__ . '/../shop.php');
$productPage = (string)file_get_contents(__DIR__ . '/../product.php');
$contactPage = (string)file_get_contents(__DIR__ . '/../contact.php');
$aboutPage = (string)file_get_contents(__DIR__ . '/../about-us.php');
$shippingPage = (string)file_get_contents(__DIR__ . '/../shipping.php');
$footerPartial = (string)file_get_contents(__DIR__ . '/../includes/footer.php');
$contactEditor = (string)file_get_contents(__DIR__ . '/../admin/cms/contact.php');
$cartManagerSource = (string)file_get_contents(__DIR__ . '/../src/CartManager.php');
$assert(!str_contains($installer, "DROP TABLE IF EXISTS `settings`"), 'installer does not drop the persisted settings table');
$assert(str_contains($installer, "CHANGE COLUMN `key` `key_name`"), 'installer upgrades the legacy settings key column in place');
$assert(str_contains($installer, "INSERT IGNORE INTO `settings` (`key_name`, `value`) SELECT `key`, `value`"), 'installer imports legacy settings when both key columns exist');
$assert(str_contains($schema, 'CREATE TABLE IF NOT EXISTS `settings`') && str_contains($master, 'CREATE TABLE IF NOT EXISTS `settings`'), 'both canonical schemas include settings key-value table');
$assert(!str_contains($settingsPage, "\$_SERVER['REQUEST_METHOD'] === 'POST'") && !str_contains($settingsPage, "name=\"save_settings\""), 'settings overview has no duplicate direct-write form');
$assert(str_contains($settingsPage, "WHERE `key_name` IN ('store_title', 'site_name', 'company_gstin', 'whatsapp_number', 'support_phone')") && !str_contains($settingsPage, 'FROM settings")->fetchAll'), 'settings overview reads only displayed non-secret profile keys');
$assert(str_contains($settingsPage, '/admin/settings/general.php') && str_contains($settingsPage, '/admin/settings/company.php') && str_contains($settingsPage, '/admin/settings/shipping.php'), 'settings overview routes profile changes to dedicated editors');
$assert(str_contains($settingsPage, 'Currency and timezone are fixed for this store.') && !str_contains($settingsPage, 'timezones, and support contacts'), 'settings overview does not claim the fixed timezone is editable');
$assert(str_contains($systemLogsPage, 'Automatic retention: off') && !str_contains($systemLogsPage, "getSetting('log_retention_days')"), 'system logs do not display an unenforced retention setting as active');
$assert(str_contains($maintenanceGate, 'resolveMaintenanceState($settings, $legacyFlagEnabled)') && str_contains($maintenanceGate, 'array_key_exists(\'maintenance_mode\', $settings)'), 'public maintenance gate gives an explicit saved setting priority over the legacy flag');
$assert(str_contains($settingsPage, "'Not recorded'") && !str_contains($settingsPage, 'support@jaihanumantex.in') && !str_contains($settingsPage, 'Ring Road Textile Market'), 'settings overview does not invent missing contact or dispatch values');
$assert(str_contains($settingsApi, "'success' => false") && str_contains($settingsApi, "'error' => 'storage_unavailable'") && str_contains($settingsApi, 'Settings were not saved because persistent database storage is unavailable.'), 'settings API rejects mock-mode writes instead of reporting fake success');
$assert(str_contains($settingsApi, '$settingsEditorKeys = [') && str_contains($settingsApi, '!in_array($key, $settingsEditorKeys, true)') && str_contains($settingsApi, 'in_array($singleKey, $settingsEditorKeys, true)') && str_contains($settingsApi, 'One or more settings fields are unsupported.'), 'settings API rejects unknown reads and writes outside the supported editors');
$assert(str_contains($settingsApi, 'brand_name_mismatch') && str_contains($settingsApi, '$normalizedSettings[\'store_title\'] = $canonicalStoreTitle') && str_contains($settingsApi, '$normalizedSettings[\'site_name\'] = $canonicalStoreTitle'), 'store title and legacy site name are saved as one consistent brand value');
$assert(str_contains($settingsApi, '$pdo->beginTransaction();') && str_contains($settingsApi, '$pdo->commit();') && str_contains($settingsApi, '$pdo->rollBack();'), 'multi-field settings changes commit or roll back atomically');
$assert(str_contains($settingsApi, "dt_api_require_admin('change store settings', 'system');") && str_contains($settingsApi, "dt_api_require_admin('edit public CMS contact and about content', 'marketing');") && str_contains($settingsApi, "dt_api_require_admin('publish public CMS contact and about content', 'marketing');") && str_contains($settingsApi, 'mixed_settings_permissions') && !str_contains($settingsApi, '$sessionRole'), 'settings API separates store and public CMS writes by their RBAC permissions');
$assert(str_contains($settingsApi, "'company_gstin' => ''") && str_contains($settingsApi, "'company_address' => ''") && !str_contains($settingsApi, '24AAACV1234F1Z5'), 'settings mock response does not invent a legal tax ID or registered address');
$assert(str_contains($companySettingsPage, "dt_set('company_gstin', '')") && str_contains($companySettingsPage, "dt_set('company_address', '')") && str_contains($companySettingsPage, "dt_set('company_state', '')"), 'company settings leave unverified legal identity fields blank');
$assert(str_contains($generalSettingsPage, "dt_set('support_email', '')") && !str_contains($generalSettingsPage, 'admin@jaihanumantex.in'), 'general settings do not invent a support email address');
$assert(str_contains($generalSettingsPage, 'defaultSupportEmailHelp') && str_contains($contactEditor, 'overrides General default'), 'general support email is documented as the public fallback for the Contact CMS override');
$assert(str_contains($generalSettingsPage, 'maxlength="30"') && str_contains($generalSettingsPage, 'Order IDs use this prefix plus a unique suffix') && str_contains($settingsApi, "require_once __DIR__ . '/../src/OrderNumberSettings.php'") && str_contains($settingsApi, 'OrderNumberSettings::isValidPrefix') && str_contains($orderManager, 'OrderNumberSettings::generate($pdo)'), 'configured order prefix is validated and used by order creation');
$assert(str_contains($generalSettingsPage, "dt_set('store_title', dt_set('site_name'") && str_contains($adminDashboard, "\$admSettings['store_title'] ?? (\$admSettings['site_name'] ?? '')"), 'general and dashboard editors prefer the canonical store title with a legacy fallback');
$assert(str_contains($generalSettingsPage, "'whatsapp_number'") && str_contains($generalSettingsPage, 'id="dtSet-whatsapp_number"') && str_contains($contactEditor, 'overrides General default'), 'general WhatsApp fallback is editable and the specific Contact CMS override is documented');
$assert(str_contains($contactPage, 'PublicContactSettings::resolveWhatsApp') && str_contains($aboutPage, 'PublicContactSettings::resolveWhatsApp') && str_contains($shippingPage, 'PublicContactSettings::resolveWhatsApp') && str_contains($footerPartial, 'PublicContactSettings::resolveWhatsApp'), 'contact, about, shipping, and footer links share the configured WhatsApp fallback');
$assert(str_contains($contactPage, 'PublicContactSettings::resolveSupportEmail') && str_contains($footerPartial, 'PublicContactSettings::resolveSupportEmail') && str_contains($contactEditor, 'PublicContactSettings::resolveSupportEmail'), 'public Contact, footer, and CMS editor share the saved support email fallback');
$assert(str_contains($contactEditor, 'PublicContactSettings::resolveWhatsAppOverride') && str_contains($contactEditor, 'Leave blank to use the General WhatsApp number') && str_contains($contactEditor, 'Leave blank to use the General support email'), 'blank CMS contact overrides remain blank so General defaults stay dynamically linked');
$assert(str_contains($homePage, "og:site_name\" content=\"<?= htmlspecialchars(\$storefrontBrand['title']") && str_contains($shopPage, "og:site_name\" content=\"<?= htmlspecialchars(\$storefrontBrand['title']") && str_contains($productPage, "og:site_name\" content=\"<?= htmlspecialchars(\$storefrontBrand['title']"), 'homepage, shop, and product social metadata use the saved escaped store name');
$assert(str_contains($storefrontHeader, 'StorefrontBrandSettings::load') && str_contains($storefrontHeader, '$shopHeaderBrandTitle') && str_contains($storefrontHeader, '$shopHeaderBrandTagline') && str_contains($storefrontHeader, 'ENT_QUOTES, \'UTF-8\''), 'store title and tagline are rendered from saved settings with HTML escaping');
$assert(str_contains($storefrontHeader, '.header-brand-copy') && str_contains($storefrontHeader, 'display: none;'), 'storefront brand copy is hidden in the compact mobile header');
$assert(str_contains($shippingSettingsPage, "dt_set('warehouse_address', '')") && str_contains($shippingSettingsPage, "dt_set('warehouse_pincode', '')") && !str_contains($shippingSettingsPage, "dt_set('warehouse_address', 'Ring Road Textile Market"), 'shipping settings do not invent the dispatch origin');
$assert(str_contains($shippingSettingsPage, 'Used by checkout totals; carrier rates are not connected.') && str_contains($shippingSettingsPage, 'Use standard checkout rate') && str_contains($cartManagerSource, 'getShippingRatesForRole($role)'), 'shipping settings are described as checkout inputs and are consumed by CartManager');
$assert(str_contains($settingsShared, "checkCurrentPermission('system', 'manage_settings')") && str_contains($settingsShared, '$dtSettingsCanManage && $dtSettingsLive') && str_contains($settingsShared, 'el.disabled = true') && str_contains($settingsShared, 'persistent settings storage unavailable') && str_contains($companySettingsPage, 'Company settings database unavailable') && str_contains($shippingSettingsPage, 'Shipping settings database unavailable'), 'shared settings forms follow the same system permission and persistent database state as the API');
$assert(str_contains($shippingSettingsPage, 'Trade / B2B (Wholesale &amp; Retailer Accounts)'), 'trade shipping override label matches the wholesale and retailer roles that consume it');
$assert(str_contains($companySettingsPage, 'Business identity shown on printable order summaries') && str_contains($companySettingsPage, 'does not create statutory GST invoices') && !str_contains($companySettingsPage, 'required for B2B invoicing'), 'company profile copy describes its current order-summary use without claiming tax-invoice generation');
$assert(!str_contains($paymentAdminPage, 'api.qrserver.com') && str_contains($paymentAdminPage, 'Static UPI Intent Payload Preview') && str_contains($paymentAdminPage, 'not a payable order QR'), 'payment preview stays local and does not call a third-party QR service or claim a dynamic order QR');
$assert(str_contains($settingsPage, 'Razorpay Active') === false && str_contains($settingsPage, 'Meta Connected') === false && str_contains($settingsPage, 'Registration not independently verified') !== false, 'settings dashboard does not claim unverified payment, Meta, or GST state');

$pdo = dt_test_sqlite_pdo();
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$pdo->exec("INSERT INTO settings (`key`, `value`) VALUES ('support_phone', '7046363528')");
$pdo->exec('ALTER TABLE settings RENAME COLUMN `key` TO key_name');
$pdo->exec('CREATE UNIQUE INDEX settings_key_name_unique ON settings (key_name)');
$pdo->exec("INSERT INTO settings (key_name, value) VALUES ('site_name', 'DT Brands') ON CONFLICT(key_name) DO UPDATE SET value=excluded.value");
$assert($pdo->query("SELECT value FROM settings WHERE key_name='support_phone'")->fetchColumn() === '7046363528', 'legacy settings values survive key-column migration');
$assert($pdo->query("SELECT value FROM settings WHERE key_name='site_name'")->fetchColumn() === 'DT Brands', 'new settings remain writable after migration');
$pdo->exec("INSERT INTO settings (key_name, value) VALUES ('store_title', 'Saved DT Brand'), ('store_tagline', 'Textile made for everyday celebrations')");
$savedBrand = StorefrontBrandSettings::load($pdo);
$assert($savedBrand === ['title' => 'Saved DT Brand', 'tagline' => 'Textile made for everyday celebrations'], 'saved store title and tagline are loaded for the storefront header');
$pdo->exec("UPDATE settings SET value='' WHERE key_name='store_tagline'");
$brandWithBlankTagline = StorefrontBrandSettings::load($pdo, ['tagline' => 'Default brand tagline']);
$assert($brandWithBlankTagline['title'] === 'Saved DT Brand' && $brandWithBlankTagline['tagline'] === 'Default brand tagline', 'blank brand fields fall back to the configured storefront defaults');
$pdo->exec("DELETE FROM settings WHERE key_name='store_title'");
$legacyBrand = StorefrontBrandSettings::load($pdo);
$assert($legacyBrand['title'] === 'DT Brands', 'legacy site_name remains a fallback for storefront branding');
$specificWhatsApp = PublicContactSettings::resolveWhatsApp([
    'contact_whatsapp_hotline' => '+91 70000 11111',
    'whatsapp_number' => '+91 70000 22222'
]);
$defaultWhatsApp = PublicContactSettings::resolveWhatsApp([
    'contact_whatsapp_hotline' => '',
    'whatsapp_number' => '+91 70000 22222'
]);
$assert($specificWhatsApp['target'] === '917000011111' && $defaultWhatsApp['target'] === '917000022222', 'specific contact hotline overrides the saved general WhatsApp fallback');
$whatsappOverride = PublicContactSettings::resolveWhatsAppOverride(['contact_whatsapp_hotline' => '+91 70000 11111']);
$noWhatsAppOverride = PublicContactSettings::resolveWhatsAppOverride(['contact_whatsapp_hotline' => '']);
$assert($whatsappOverride === '+91 70000 11111' && $noWhatsAppOverride === '', 'CMS WhatsApp editor can preserve an empty override and keep the General default active');
$specificSupportEmail = PublicContactSettings::resolveSupportEmail([
    'contact_support_email' => 'contact@example.in',
    'support_email' => 'general@example.in'
]);
$defaultSupportEmail = PublicContactSettings::resolveSupportEmail([
    'contact_support_email' => '',
    'support_email' => 'general@example.in'
]);
$invalidOverrideSupportEmail = PublicContactSettings::resolveSupportEmail([
    'contact_support_email' => 'invalid email',
    'support_email' => 'general@example.in'
]);
$assert($specificSupportEmail === 'contact@example.in' && $defaultSupportEmail === 'general@example.in' && $invalidOverrideSupportEmail === 'general@example.in', 'valid Contact CMS email overrides General email and invalid override falls back safely');
$pdo->exec("INSERT INTO settings (key_name, value) VALUES ('contact_whatsapp_hotline', '+91 70000 33333'), ('whatsapp_number', '+91 70000 44444')");
$loadedContactWhatsApp = PublicContactSettings::loadWhatsApp($pdo);
$assert($loadedContactWhatsApp['display'] === '+91 70000 33333' && $loadedContactWhatsApp['target'] === '917000033333', 'saved Contact WhatsApp override loads from canonical settings columns');
$pdo->exec("UPDATE settings SET value='' WHERE key_name='contact_whatsapp_hotline'");
$loadedGeneralWhatsApp = PublicContactSettings::loadWhatsApp($pdo);
$assert($loadedGeneralWhatsApp['display'] === '+91 70000 44444' && $loadedGeneralWhatsApp['target'] === '917000044444', 'blank Contact WhatsApp override falls back to saved General WhatsApp value');
$pdo->exec("UPDATE settings SET value='' WHERE key_name='whatsapp_number'");
$mediaDownload = (string)file_get_contents(__DIR__ . '/../api/download_product_media.php');
$assert(str_contains($mediaDownload, 'PublicContactSettings::loadWhatsApp') && !str_contains($mediaDownload, 'setting_key') && !str_contains($mediaDownload, 'setting_value'), 'downloaded product details use shared WhatsApp resolution and the canonical settings schema');
$pdo->exec("INSERT INTO settings (key_name, value) VALUES ('order_prefix', 'CUSTOM-')");
$customOrderNumber = OrderNumberSettings::generate($pdo);
$assert(preg_match('/^CUSTOM-[A-F0-9]{16}$/D', $customOrderNumber) === 1, 'new order numbers use the saved prefix with a unique random suffix');
$pdo->exec("UPDATE settings SET value='../unsafe' WHERE key_name='order_prefix'");
$assert(OrderNumberSettings::loadPrefix($pdo) === OrderNumberSettings::DEFAULT_PREFIX, 'invalid saved order prefixes fall back to the safe default');

echo "{$checks} checks, {$failed} failures\n";
exit($failed === 0 ? 0 : 1);
