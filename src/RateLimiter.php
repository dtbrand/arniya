<?php
/**
 * RateLimiter — Sliding Window Rate Limiter with Redis Fallback to File/DB
 * DT Brand's & Jai Hanuman Tex
 * 
 * Usage:
 *   RateLimiter::check('login', $ip, 5, 15); // 5 attempts per 15 minutes
 *   RateLimiter::check('register', $ip, 3, 60); // 3 attempts per hour
 *   RateLimiter::check('forgot_password', $ip, 2, 60); // 2 per hour
 */

class RateLimiter
{
    private static array $memCache = [];
    
    /**
     * Check and increment rate limit counter
     * 
     * @param string $action    Action identifier (login, register, forgot_password, etc.)
     * @param string $key       Unique key (IP, user_id, email, etc.)
     * @param int $maxAttempts  Maximum attempts allowed
     * @param int $windowMinutes Time window in minutes
     * @return array ['allowed' => bool, 'remaining' => int, 'retry_after' => int|null]
     */
    public static function check(string $action, string $key, int $maxAttempts, int $windowMinutes): array
    {
        $maxAttempts = max(1, $maxAttempts);
        $windowMinutes = max(1, $windowMinutes);
        $now = time();
        $windowSeconds = $windowMinutes * 60;
        $cacheKey = "ratelimit:{$action}:{$key}";
        
        // Try Redis first
        if (extension_loaded('redis') && class_exists('Redis')) {
            try {
                $redisClass = 'Redis';
                $redis = new $redisClass();
                $redis->connect('127.0.0.1', 6379, 1);
                $redis->select(1); // Use DB 1 for rate limiting
                
                $script = <<<'LUA'
local key = KEYS[1]
local now = tonumber(ARGV[1])
local window = tonumber(ARGV[2])
local maximum = tonumber(ARGV[3])
redis.call('ZREMRANGEBYSCORE', key, '-inf', now - window)
local count = redis.call('ZCARD', key)
if count >= maximum then
  local oldest = redis.call('ZRANGE', key, 0, 0, 'WITHSCORES')
  return {0, count, tonumber(oldest[2]) or now}
end
redis.call('ZADD', key, now, ARGV[4])
redis.call('EXPIRE', key, window + 60)
return {1, count + 1, 0}
LUA;
                $result = $redis->eval($script, [$cacheKey, (string)$now, (string)$windowSeconds, (string)$maxAttempts, bin2hex(random_bytes(16))], 1);
                if (is_array($result) && count($result) >= 3) {
                    $allowed = (int)$result[0] === 1;
                    $currentCount = (int)$result[1];
                    $oldest = (int)$result[2];
                    return [
                        'allowed' => $allowed,
                        'remaining' => $allowed ? max(0, $maxAttempts - $currentCount) : 0,
                        'retry_after' => $allowed ? null : max(1, (int)ceil(($windowSeconds - ($now - $oldest)) / 60)),
                        'limit' => $maxAttempts,
                        'window' => $windowMinutes
                    ];
                }
            } catch (Throwable $e) {
                // Fall through to file-based
                error_log("RateLimiter Redis error: " . $e->getMessage());
            }
        }
        
        // File-based fallback
        return self::checkFile($action, $key, $maxAttempts, $windowSeconds, $now);
    }
    
    /**
     * File-based rate limiting (for environments without Redis)
     */
    private static function checkFile(string $action, string $key, int $maxAttempts, int $windowSeconds, int $now): array
    {
        $file = self::counterFilePath($action, $key);
        $handle = $file !== null ? self::openCounterFile($file, true) : false;
        if ($handle === false || !flock($handle, LOCK_EX)) {
            if (is_resource($handle)) fclose($handle);
            return self::storageUnavailable($maxAttempts, $windowSeconds);
        }

        try {
            rewind($handle);
            $content = stream_get_contents($handle);
            $decoded = is_string($content) ? json_decode($content, true) : null;
            if ($content !== '' && (!is_array($decoded) || !isset($decoded['requests']) || !is_array($decoded['requests']))) {
                return self::storageUnavailable($maxAttempts, $windowSeconds);
            }
            $requests = is_array($decoded['requests'] ?? null) ? $decoded['requests'] : [];
            $requests = array_values(array_filter($requests, static function ($timestamp) use ($now, $windowSeconds): bool {
                if (!is_numeric($timestamp)) return false;
                $timestamp = (int)$timestamp;
                return $timestamp > $now - $windowSeconds && $timestamp <= $now;
            }));

            $currentCount = count($requests);
            $allowed = $currentCount < $maxAttempts;
            if ($allowed) $requests[] = $now;
            $serialized = json_encode(['requests' => $requests]);
            if (!is_string($serialized) || !ftruncate($handle, 0) || !rewind($handle)) {
                return self::storageUnavailable($maxAttempts, $windowSeconds);
            }
            $written = fwrite($handle, $serialized);
            if ($written !== strlen($serialized) || !fflush($handle)) {
                return self::storageUnavailable($maxAttempts, $windowSeconds);
            }

            $retryAfter = null;
            if (!$allowed) {
                $oldest = min(array_map('intval', $requests));
                $retryAfter = max(1, (int)ceil(($windowSeconds - ($now - $oldest)) / 60));
            }
            return [
                'allowed' => $allowed,
                'remaining' => $allowed ? max(0, $maxAttempts - $currentCount - 1) : 0,
                'retry_after' => $retryAfter,
                'limit' => $maxAttempts,
                'window' => $windowSeconds / 60
            ];
        } catch (Throwable $e) {
            error_log('RateLimiter file storage error: ' . $e->getMessage());
            return self::storageUnavailable($maxAttempts, $windowSeconds);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function storageUnavailable(int $maxAttempts, int $windowSeconds): array
    {
        return [
            'allowed' => false,
            'remaining' => 0,
            'retry_after' => max(1, (int)ceil($windowSeconds / 60)),
            'limit' => $maxAttempts,
            'window' => $windowSeconds / 60,
            'error' => 'storage_unavailable'
        ];
    }

    /** Resolve counters into a private application directory, never shared /tmp by default. */
    private static function counterFilePath(string $action, string $key): ?string
    {
        $configured = trim((string)(getenv('DT_RATE_LIMIT_DIR') ?: ''));
        $directory = $configured !== '' ? $configured : dirname(__DIR__) . '/storage/rate-limits';
        if (is_link($directory)) return null;
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) return null;
        if (is_link($directory)) return null;
        $realDirectory = realpath($directory);
        if ($realDirectory === false || !is_dir($realDirectory) || !is_writable($realDirectory)) return null;
        // Rate-limit records contain identity-derived state and must not be shared-readable.
        if ($configured === '') {
            @chmod($realDirectory, 0700);
        } else {
            $permissions = @fileperms($realDirectory);
            if ($permissions === false || ($permissions & 0077) !== 0) return null;
        }

        $safeAction = preg_replace('/[^a-zA-Z0-9_-]/', '_', $action) ?: 'unknown';
        $safeKey = hash('sha256', $action . ':' . $key);
        return $realDirectory . DIRECTORY_SEPARATOR . "ratelimit_{$safeAction}_{$safeKey}.json";
    }

    /** Open a regular counter file and verify its path still names the opened inode. */
    private static function openCounterFile(string $file, bool $create)
    {
        $before = @lstat($file);
        if ($before !== false && (($before['mode'] & 0170000) !== 0100000)) return false;
        if ($before === false && !$create) return false;
        $handle = @fopen($file, $create ? 'c+' : 'r+');
        if ($handle === false) return false;
        $opened = @fstat($handle);
        $after = @lstat($file);
        if (!is_array($opened) || !is_array($after)
            || (($opened['mode'] & 0170000) !== 0100000)
            || (($after['mode'] & 0170000) !== 0100000)
            || $opened['dev'] !== $after['dev'] || $opened['ino'] !== $after['ino']) {
            fclose($handle);
            return false;
        }
        return $handle;
    }
    
    /**
     * Get rate limit headers for response
     */
    public static function headers(array $result): array
    {
        return [
            'X-RateLimit-Limit' => $result['limit'],
            'X-RateLimit-Remaining' => max(0, $result['remaining']),
            'X-RateLimit-Window' => $result['window'] . 'm',
        ];
    }
    
    /**
     * Send rate limit headers and return 429 if not allowed
     */
    public static function enforce(string $action, string $key, int $maxAttempts, int $windowMinutes): bool
    {
        $result = self::check($action, $key, $maxAttempts, $windowMinutes);
        
        foreach (self::headers($result) as $header => $value) {
            header("{$header}: {$value}");
        }
        
        if (!$result['allowed']) {
            $storageUnavailable = ($result['error'] ?? '') === 'storage_unavailable';
            http_response_code($storageUnavailable ? 503 : 429);
            header('Retry-After: ' . ($result['retry_after'] * 60));
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => $storageUnavailable ? 'rate_limit_unavailable' : 'rate_limited',
                'message' => $storageUnavailable ? 'Request processing is temporarily unavailable because rate-limit storage could not be checked.' : "Too many {$action} attempts. Please try again in {$result['retry_after']} minute(s).",
                'retry_after' => $result['retry_after']
            ]);
            exit;
        }
        
        return true;
    }

    /**
     * Reset/clear rate limit counter (e.g. after successful login)
     */
    public static function clear(string $action, string $key): void
    {
        $cacheKey = "ratelimit:{$action}:{$key}";
        unset(self::$memCache[$cacheKey]);

        // Clear Redis key
        if (extension_loaded('redis') && class_exists('Redis')) {
            try {
                $redisClass = 'Redis';
                $redis = new $redisClass();
                $redis->connect('127.0.0.1', 6379, 1);
                $redis->select(1);
                $redis->del($cacheKey);
            } catch (\Throwable $e) {}
        }

        // Clear the file counter under the same lock used for check/increment.
        $file = self::counterFilePath($action, $key);
        $handle = $file !== null ? self::openCounterFile($file, false) : false;
        if ($handle !== false) {
            if (flock($handle, LOCK_EX)) {
                ftruncate($handle, 0);
                fflush($handle);
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }
    }
}

if (!class_exists('DTBrand\\RateLimiter', false)) {
    class_alias('RateLimiter', 'DTBrand\\RateLimiter');
}
