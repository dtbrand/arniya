<?php

namespace DTBrand;

/** Loads project .env values without overriding server-provided environment. */
final class Environment
{
    private static bool $loaded = false;

    public static function load(): void
    {
        if (self::$loaded) return;
        self::$loaded = true;

        $candidates = [dirname(__DIR__) . '/.env', dirname(dirname(__DIR__)) . '/.env'];
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $candidates[] = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\') . '/.env';
        }
        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $path = $candidate;
                break;
            }
        }
        if ($path === null) return;

        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) continue;
            $existing = getenv($key);
            if ($existing !== false && $existing !== '') continue;

            $value = trim($value);
            if (strlen($value) >= 2) {
                $first = $value[0];
                $last = $value[strlen($value) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                    if ($first === '"') $value = stripcslashes($value);
                }
            }
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
