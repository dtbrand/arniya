<?php

namespace DTBrand;

require_once __DIR__ . '/Environment.php';

/** Minimal SMTP mail sender for account recovery messages. */
final class MailService
{
    private static ?\Closure $testSender = null;

    /** Install an in-process sender fake. This seam is only available in CLI tests. */
    public static function setSenderForTests(?callable $sender): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new \LogicException('Test mail senders can only be installed from CLI.');
        }
        self::$testSender = $sender === null ? null : \Closure::fromCallable($sender);
    }

    /** @return array{driver:string,host:string,port:int,username:string,password:string,encryption:string,from:array{address:string,name:string}} */
    private static function config(): array
    {
        Environment::load();
        $config = require __DIR__ . '/../config/mail.php';
        return is_array($config) ? $config : [];
    }

    public static function isConfigured(): bool
    {
        if (self::$testSender !== null) return true;
        if (PHP_SAPI === 'cli') return false;

        $config = self::config();
        return ($config['driver'] ?? '') === 'smtp'
            && trim((string)($config['host'] ?? '')) !== ''
            && trim((string)($config['username'] ?? '')) !== ''
            && (string)($config['password'] ?? '') !== ''
            && filter_var($config['from']['address'] ?? '', FILTER_VALIDATE_EMAIL) !== false
            && in_array((string)($config['encryption'] ?? ''), ['ssl', 'tls'], true)
            && (int)($config['port'] ?? 0) >= 1
            && (int)($config['port'] ?? 0) <= 65535;
    }

    /** Send a one-time recovery link. The raw token is never written to logs or storage. */
    public static function sendPasswordResetLink(string $recipient, string $token): bool
    {
        return self::sendResetLink($recipient, $token, '/reset-password.php', "DT Brand's account password reset", "your DT Brand's account");
    }

    /** Send a one-time administrator recovery link using the same hardened mail transport. */
    public static function sendAdminPasswordResetLink(string $recipient, string $token): bool
    {
        return self::sendResetLink($recipient, $token, '/admin-reset-password.php', "DT Brand's administrator password reset", "your administrator account");
    }

    private static function sendResetLink(string $recipient, string $token, string $path, string $subject, string $accountLabel): bool
    {
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

        $config = self::config();
        $appConfig = require __DIR__ . '/../config/app.php';
        $baseUrl = self::trustedBaseUrl(is_array($appConfig) ? (string)($appConfig['url'] ?? '') : '');
        if ($baseUrl === null) return false;

        $resetUrl = $baseUrl . $path . '#token=' . rawurlencode($token);
        $escapedUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = "A password reset was requested for {$accountLabel}.\n\n"
            . "Use this one-time link within 30 minutes to choose a new password:\n"
            . $resetUrl . "\n\nIf you did not request this change, ignore this email. Your password will not change unless the link is used.";
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"></head><body style="font-family:Arial,sans-serif;color:#1f2937;line-height:1.6">'
            . '<h1 style="color:#8a681f;font-size:22px">Reset your password</h1>'
            . '<p>A password reset was requested for ' . htmlspecialchars($accountLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '.</p>'
            . '<p><a href="' . $escapedUrl . '" style="display:inline-block;padding:12px 20px;background:#d4af37;color:#111827;text-decoration:none;font-weight:bold;border-radius:6px">Choose a new password</a></p>'
            . '<p>This one-time link expires in 30 minutes. If you did not request this change, ignore this email; your password will not change unless the link is used.</p>'
            . '<p style="font-size:12px;color:#64748b">If the button does not work, open this link:<br>' . $escapedUrl . '</p>'
            . '</body></html>';

        if (self::$testSender !== null) {
            try {
                return (self::$testSender)($recipient, $subject, $html, $text) === true;
            } catch (\Throwable $error) {
                error_log('DT password reset email delivery failed.');
                return false;
            }
        }

        // Never use production SMTP credentials from CLI scripts or test harnesses.
        if (PHP_SAPI === 'cli' || !self::isConfigured()) return false;

        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoload)) {
            error_log('DT password reset email delivery failed: mail dependency unavailable.');
            return false;
        }

        try {
            require_once $autoload;
            $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = (string)$config['host'];
            $mailer->SMTPAuth = true;
            $mailer->Username = (string)$config['username'];
            $mailer->Password = (string)$config['password'];
            $mailer->SMTPSecure = $config['encryption'] === 'ssl'
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mailer->Port = (int)$config['port'];
            $mailer->Timeout = 10;
            $mailer->SMTPKeepAlive = false;
            $mailer->CharSet = 'UTF-8';
            $mailer->setFrom((string)$config['from']['address'], (string)$config['from']['name']);
            $mailer->addAddress($recipient);
            $mailer->isHTML(true);
            $mailer->Subject = $subject;
            $mailer->Body = $html;
            $mailer->AltBody = $text;
            return $mailer->send();
        } catch (\Throwable $error) {
            // Do not log SMTP diagnostics: they can contain addresses or provider details.
            error_log('DT password reset email delivery failed.');
            return false;
        }
    }

    private static function trustedBaseUrl(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $scheme = strtolower((string)$parts['scheme']);
        $environment = strtolower((string)(getenv('APP_ENV') ?: 'production'));
        $host = strtolower((string)$parts['host']);
        $localHttpAllowed = in_array($environment, ['local', 'development', 'test'], true)
            && in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
        if ($scheme !== 'https' && !($scheme === 'http' && $localHttpAllowed)) return null;
        return $url;
    }
}
