<?php
/* Require the admin guard before reading or saving settings. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * settings/_shared.php — shared loader for the four settings pages.
 * Reads every stored key from the `settings` table into $dtSettings and
 * exposes dt_set_save_button() markup conventions. Kept here so the four
 * pages stay identical in how they load and persist values.
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/value_helpers.php';

use DTBrand\Database;

$dtSettings = [];
$dtSettingsLive = false;
$dtSettingsCanManage = \DTBrand\AdminSecurityManager::checkCurrentPermission('system', 'manage_settings');

$pdoSet = Database::getConnection();
if ($pdoSet !== null && !Database::isMockMode()) {
    try {
        foreach (Database::query('SELECT key_name, `value` FROM settings') as $r) {
            $dtSettings[$r['key_name']] = (string)$r['value'];
        }
        $dtSettingsLive = true;
    } catch (\Throwable $e) {
        $dtSettingsLive = false;
    }
}

/** Save button — a real POST when RBAC grants settings management. */
function dt_set_save_button(): string
{
    global $dtSettingsCanManage;
    global $dtSettingsLive;
    if (!$dtSettingsCanManage) {
        return '<span style="font-size:11.5px; color:#94A3B8; font-weight:600;">Read-only — system settings permission required</span>';
    }
    if (!$dtSettingsLive) {
        return '<span style="font-size:11.5px; color:#B45309; font-weight:600;">Read-only — persistent settings storage unavailable</span>';
    }
    if ($dtSettingsCanManage && $dtSettingsLive) {
        return '<button class="dt-btn dt-btn-gold" onclick="dtSettingsSave(this)" style="padding:7px 16px; font-size:12.5px; font-weight:800; display:inline-flex; align-items:center; gap:6px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span>Save Settings</span></button>';
    }
    return '<span style="font-size:11.5px; color:#94A3B8; font-weight:600;">Read-only</span>';
}

/** Shared save handler included by each settings page. */
function dt_set_save_script(array $keys): string
{
    global $dtSettingsCanManage, $dtSettingsLive;
    $keyJson = json_encode(array_values($keys));
    $canEditJson = json_encode($dtSettingsCanManage && $dtSettingsLive);
    return <<<HTML
<script>
var dtSettingsCanEdit = {$canEditJson};
(function () {
    if (dtSettingsCanEdit) return;
    document.querySelectorAll('input, select, textarea').forEach(function (el) {
        el.disabled = true;
        el.setAttribute('aria-disabled', 'true');
    });
})();
function dtSettingsSave(btn) {
    if (!dtSettingsCanEdit) { showToastSafe('Settings are read-only because the role or persistent database is unavailable.'); return; }
    var keys = {$keyJson};
    var payload = {};
    var missing = [];
    keys.forEach(function (k) {
        var el = document.getElementById('dtSet-' + k);
        if (!el) return;
        var v = el.value.trim();
        if (el.required && v === '') missing.push(k);
        payload[k] = v;
    });
    if (missing.length) { showToastSafe('Required: ' + missing.join(', ')); return; }
    btn.disabled = true;
    window.dtAdminFetch('/api/settings.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ settings: payload })
    })
    .then(function (r) { return r.json(); })
    .then(function (d) {
        btn.disabled = false;
        if (d && d.success === false) { showToastSafe(d.message || 'Save failed'); return; }
        if (typeof window.showToast === 'function') window.showToast(d.message || 'Settings saved.');
    })
    .catch(function () { btn.disabled = false; showToastSafe('Could not reach the server'); });
}
function showToastSafe(m, type) { if (typeof window.showToast === 'function') window.showToast(m, type); else console.warn(m); }
</script>
HTML;
}


/** Banner shown when the settings table is unreachable. Pages call this
 *  instead of reading $dtSettingsLive directly so phpstan sees the read
 *  inside the helper (the variable is assigned at the top of this file). */
function dt_db_unavailable_banner(string $label = 'Database unreachable'): string
{
    global $dtSettingsLive;
    if ($dtSettingsLive === false) {
        return '<p style="font-size:11.5px; color:#B45309; padding:0 18px 12px;">'
            . htmlspecialchars($label)
            . ' — values shown are defaults and cannot be saved right now.</p>';
    }
    return '';
}?>
