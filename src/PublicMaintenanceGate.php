<?php

declare(strict_types=1);

namespace DTBrand;

require_once __DIR__ . '/Database.php';

/** Applies saved maintenance mode to public PHP page requests. */
final class PublicMaintenanceGate
{
    private static bool $checked = false;

    public static function enforce(): void
    {
        if (self::$checked) {
            return;
        }
        self::$checked = true;

        if (PHP_SAPI === 'cli') {
            return;
        }

        $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
        $requestPath = is_string($requestUri) ? parse_url($requestUri, PHP_URL_PATH) : '/';
        if (!is_string($requestPath) || !self::shouldEnforcePath($requestPath)) {
            return;
        }

        try {
            $pdo = Database::getConnection();
            if ($pdo === null || Database::isMockMode()) {
                return;
            }

            $stmt = $pdo->prepare('SELECT `key_name`, `value` FROM `settings` WHERE `key_name` IN (?, ?)');
            $stmt->execute(['maintenance_mode', 'maintenance_bypass_key']);
            $settings = [];
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $settings[(string)$row['key_name']] = (string)($row['value'] ?? '');
            }
            $maintenanceActive = ($settings['maintenance_mode'] ?? '0') === '1';

            if (!$maintenanceActive) {
                try {
                    $flag = $pdo->prepare('SELECT `is_enabled` FROM `feature_flags` WHERE `flag_key` = ? LIMIT 1');
                    $flag->execute(['maintenance_mode']);
                    $maintenanceActive = (int)$flag->fetchColumn() === 1;
                } catch (\Throwable $e) {
                    $maintenanceActive = false;
                }
            }
            if (!$maintenanceActive) {
                return;
            }
        } catch (\Throwable $e) {
            error_log('Public maintenance state could not be confirmed.');
            return;
        }

        require_once __DIR__ . '/SystemManager.php';
        $manager = SystemManager::getInstance($pdo);
        $requestBypass = $_GET['maintenance_bypass'] ?? $_COOKIE['maintenance_bypass'] ?? '';
        $requestBypass = is_string($requestBypass) ? $requestBypass : '';
        $sessionUser = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : null;
        if ($sessionUser === null && !empty($_SESSION['admin_logged_in'])) {
            $sessionUser = ['role' => $_SESSION['admin_role'] ?? ''];
        }

        $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
        $remoteAddress = is_string($remoteAddress) ? $remoteAddress : '';
        if ($manager->checkRequestMaintenance($remoteAddress, $requestBypass, $sessionUser)) {
            $manager->renderMaintenanceSplash();
        }
    }

    public static function shouldEnforcePath(string $path): bool
    {
        $path = '/' . ltrim($path, '/');
        if (preg_match('~^/(?:admin|api)(?:/|$)~i', $path) === 1) {
            return false;
        }

        $exemptRoutes = [
            'admin.php',
            'adminlogin.php',
            'admin-reset-password.php',
            'db_reset_migrations.php',
            'dt_install_direct.php',
            'health.php',
            'install.php',
            'logout.php',
            'reset-password.php',
            'sitemap.php'
        ];

        return !in_array(strtolower(basename($path)), $exemptRoutes, true);
    }
}
