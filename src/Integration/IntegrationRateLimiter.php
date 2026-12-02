<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Integration;

use PDO;
use Psr\SimpleCache\CacheInterface;

class IntegrationRateLimiter
{
    public function __construct(
        private CacheInterface $cache,
        private PDO $pdo
    ) {}

    public function resolveLimitPerMin(string $provider, int $default = 120): int
    {
        $provider = $this->sanitizeProvider($provider);
        $default = max(1, min(100000, $default));

        try {
            $stmt = $this->pdo->prepare('SELECT max_requests_per_min, is_active FROM core_integration_rate_limits WHERE provider = :provider LIMIT 1');
            $stmt->execute([':provider' => $provider]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return $default;
            }
            if ((int) ($row['is_active'] ?? 1) !== 1) {
                return 100000;
            }
            $limit = (int) ($row['max_requests_per_min'] ?? $default);
            return max(1, min(100000, $limit));
        } catch (\Throwable) {
            return $default;
        }
    }

    public function acquire(string $provider, int $units = 1, ?int $limitPerMinute = null): bool
    {
        $provider = $this->sanitizeProvider($provider);
        $units = max(1, $units);
        $limit = $limitPerMinute !== null ? max(1, $limitPerMinute) : $this->resolveLimitPerMin($provider);

        $window = (int) floor(time() / 60);
        $key = 'integrations:ratelimit:' . $provider . ':' . $window;
        $current = (int) $this->cache->get($key, 0);
        if (($current + $units) > $limit) {
            return false;
        }

        if ($current === 0) {
            $this->cache->set($key, $units, 70);
            return true;
        }

        $this->cache->set($key, $current + $units, 70);
        return true;
    }

    public function upsertLimit(string $provider, int $maxRequestsPerMinute, bool $isActive = true): void
    {
        $provider = $this->sanitizeProvider($provider);
        $max = max(1, min(100000, $maxRequestsPerMinute));
        $active = $isActive ? 1 : 0;
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        if ($driver === 'sqlite') {
            $sql = 'INSERT INTO core_integration_rate_limits (provider, max_requests_per_min, is_active, created_at, updated_at)
                    VALUES (:provider, :max, :active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(provider) DO UPDATE SET
                        max_requests_per_min = excluded.max_requests_per_min,
                        is_active = excluded.is_active,
                        updated_at = CURRENT_TIMESTAMP';
        } else {
            $sql = 'INSERT INTO core_integration_rate_limits (provider, max_requests_per_min, is_active, created_at, updated_at)
                    VALUES (:provider, :max, :active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        max_requests_per_min = VALUES(max_requests_per_min),
                        is_active = VALUES(is_active),
                        updated_at = CURRENT_TIMESTAMP';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':provider' => $provider,
            ':max' => $max,
            ':active' => $active,
        ]);
    }

    private function sanitizeProvider(string $provider): string
    {
        $provider = strtolower(trim($provider));
        if ($provider === '') {
            $provider = 'external';
        }
        if (preg_match('/^[a-z0-9._:-]{2,120}$/', $provider) !== 1) {
            return 'external';
        }
        return $provider;
    }
}
