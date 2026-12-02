<?php
declare(strict_types=1);

namespace App\Cache;

/**
 * Small stale-while-revalidate cache for expensive, read-only API payloads.
 *
 * The regular application cache stores the payload beyond its freshness
 * window. When it becomes stale, one PHP worker refreshes it while concurrent
 * callers keep receiving the last valid payload. This prevents a cache expiry
 * from creating a burst of identical database/module work.
 */
final class StaleResponseCache
{
    public static function remember(string $key, int $freshSeconds, int $staleSeconds, callable $producer): mixed
    {
        if (!function_exists('app_cache')) {
            return $producer();
        }

        try {
            $cache = \app_cache();
            $cached = self::unpack($cache->get($key));
        } catch (\Throwable) {
            return $producer();
        }
        if ($cached !== null && $cached['fresh_until'] >= time()) {
            return $cached['value'];
        }

        $lock = self::acquireLock($key);
        if ($lock === null) {
            // Another FPM worker is already rebuilding this key. Serving a
            // briefly stale response is preferable to queuing every user.
            return $cached !== null ? $cached['value'] : $producer();
        }

        try {
            // Re-read after acquiring the lock: the prior owner may have
            // finished while this request was waiting for it.
            try {
                $cached = self::unpack($cache->get($key));
            } catch (\Throwable) {
                return $producer();
            }
            if ($cached !== null && $cached['fresh_until'] >= time()) {
                return $cached['value'];
            }

            $value = $producer();
            try {
                $cache->set($key, [
                    'value' => $value,
                    'fresh_until' => time() + max(1, $freshSeconds),
                ], max($freshSeconds + 1, $staleSeconds));
            } catch (\Throwable) {
                // The fresh result is still valid even if persistence fails.
            }
            return $value;
        } finally {
            self::releaseLock($lock);
        }
    }

    private static function unpack(mixed $cached): ?array
    {
        if (!is_array($cached) || !array_key_exists('value', $cached) || !isset($cached['fresh_until'])) {
            return null;
        }

        return [
            'value' => $cached['value'],
            'fresh_until' => (int) $cached['fresh_until'],
        ];
    }

    /** @return resource|null */
    private static function acquireLock(string $key)
    {
        $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'crm-stale-cache-' . hash('sha256', $key) . '.lock';
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            return null;
        }
        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            return null;
        }
        return $handle;
    }

    /** @param resource $lock */
    private static function releaseLock($lock): void
    {
        @flock($lock, LOCK_UN);
        @fclose($lock);
    }
}
