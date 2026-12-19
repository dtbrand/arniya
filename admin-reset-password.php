<?php
require_once __DIR__ . '/src/Auth.php';

\DTBrand\Auth::initSession();
$csrfToken = \DTBrand\Auth::generateCsrfToken();
$nonce = bin2hex(random_bytes(18));
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'nonce-{$nonce}'; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset Administrator Password — DT Brand's</title>
    <script nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
        (() => {
            const token = new URLSearchParams(location.hash.slice(1)).get('token') || '';
            window.DT_ADMIN_RESET_TOKEN = /^[a-f0-9]{64}$/.test(token) ? token : '';
            if (window.history && window.history.replaceState) window.history.replaceState(null, document.title, location.pathname);
        })();
    </script>
    <style nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px; background: #f8f7f3; color: #111827; font-family: Inter, 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; -webkit-font-smoothing: antialiased; }
        main { width: min(100%, 480px); padding: clamp(22px, 6vw, 36px); border: 1px solid #d4af37; border-radius: 18px; background: #fff; box-shadow: 0 16px 48px rgba(24,21,18,.12); }
        .brand { margin: 0 0 8px; color: #8a681f; font-size: .76rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
        h1 { margin: 0 0 8px; font-size: clamp(1.4rem, 5vw, 1.8rem); letter-spacing: -.03em; }
        .intro { margin: 0 0 22px; color: #64748b; line-height: 1.55; font-size: .92rem; }
        form { display: grid; gap: 14px; }
        label { display: grid; gap: 6px; color: #1f2937; font-weight: 700; font-size: .84rem; }
        input { width: 100%; min-height: 46px; border: 1px solid #cbd5e1; border-radius: 9px; padding: 10px 12px; color: #111827; background: #fff; font: inherit; }
        input:focus { outline: 2px solid #d4af37; outline-offset: 2px; }
        button, .secondary { display: inline-flex; justify-content: center; align-items: center; gap: 8px; min-height: 46px; padding: 10px 16px; border-radius: 9px; font: inherit; font-weight: 800; text-decoration: none; cursor: pointer; }
        button { border: 1px solid #8a681f; color: #111827; background: linear-gradient(135deg,#b8860b,#d4af37 50%,#e6ca65); box-shadow: inset 0 1px 0 rgba(255,255,255,.4),0 2px 8px rgba(184,134,11,.28); }
        button:disabled { opacity: .6; cursor: wait; }
        .secondary { margin-top: 12px; border: 1px solid #d4af37; color: #705114; background: #faf5e8; width: 100%; }
        .status { min-height: 24px; margin: 2px 0 0; color: #334155; font-size: .86rem; line-height: 1.45; }
        .status[data-kind="error"] { color: #b42318; }
        .status[data-kind="success"] { color: #166534; }
        .back { display: block; margin-top: 18px; color: #705114; text-align: center; font-size: .86rem; font-weight: 700; }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
<main>
    <p class="brand">DT Brand's &amp; Jai Hanuman Tex</p>
    <h1>Reset administrator password</h1>
    <p class="intro">This one-time link expires after 30 minutes. Choose a password of at least 8 characters that you have not used elsewhere.</p>
    <form id="adminResetForm" novalidate>
        <label for="newPassword">New password
            <input id="newPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
        </label>
        <label for="confirmPassword">Confirm new password
            <input id="confirmPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
        </label>
        <button id="resetSubmit" type="submit">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15v2"></path><rect x="3" y="10" width="18" height="11" rx="2"></rect><path d="M7 10V7a5 5 0 0 1 10 0v3"></path></svg>
            <span>Save new password</span>
        </button>
        <p id="resetStatus" class="status" role="status" aria-live="polite"></p>
    </form>
    <a id="supportLink" class="secondary" href="/admin/login/" hidden>Return to administrator sign in</a>
    <a class="back" href="/admin/login/">Back to sign in</a>
</main>
<script nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
(() => {
    const form = document.getElementById('adminResetForm');
    const status = document.getElementById('resetStatus');
    const submit = document.getElementById('resetSubmit');
    const support = document.getElementById('supportLink');
    const csrf = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const showStatus = (message, kind) => { status.textContent = message; status.dataset.kind = kind || ''; };

    if (!window.DT_ADMIN_RESET_TOKEN) {
        form.hidden = true;
        support.hidden = false;
        showStatus('This reset link is missing or invalid. Request a new link from administrator sign in.', 'error');
        return;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const password = document.getElementById('newPassword').value;
        const confirmation = document.getElementById('confirmPassword').value;
        if (password.trim() === '' || new TextEncoder().encode(password).length < 8 || new TextEncoder().encode(password).length > 72) {
            showStatus('Use a non-blank password between 8 and 72 UTF-8 bytes.', 'error');
            return;
        }
        if (password !== confirmation) {
            showStatus('The passwords do not match.', 'error');
            return;
        }

        submit.disabled = true;
        showStatus('Saving your new password…', '');
        try {
            const response = await fetch('/api/auth.php?action=admin_reset_password', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ action: 'admin_reset_password', token: window.DT_ADMIN_RESET_TOKEN, new_password: password, csrf_token: csrf })
            });
            const result = await response.json();
            if (!response.ok || !result || result.success !== true) {
                throw new Error((result && result.message) || 'The link may have expired. Request a new administrator recovery link.');
            }
            window.DT_ADMIN_RESET_TOKEN = '';
            form.hidden = true;
            support.hidden = false;
            showStatus('Your administrator password has changed and existing sessions were signed out. You can now sign in again.', 'success');
        } catch (error) {
            showStatus(error instanceof Error ? error.message : 'Could not complete the administrator password reset. Request a new link and try again.', 'error');
            support.hidden = false;
            submit.disabled = false;
        }
    });
})();
</script>
</body>
</html>
