<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Api;

use Psr\SimpleCache\CacheInterface;

class RateLimit
{
    public function __construct(
        private CacheInterface $cache,
        private int $maxRequests = 60,
        private int $windowSeconds = 60,
        private int $ipMaxRequests = 180
    ) {}

    public function check(int|string $keyId, string $ip = ''): void
    {
        $keyBucket = $this->checkBucket('ratelimit:api:key:' . $keyId, $this->maxRequests);
        $ipBucket = null;
        if ($ip !== '') {
            $ipBucket = $this->checkBucket('ratelimit:api:ip:' . $ip, $this->ipMaxRequests);
        }

        $remaining = $keyBucket['remaining'];
        if (is_array($ipBucket)) {
            $remaining = min($remaining, $ipBucket['remaining']);
        }

        header('X-RateLimit-Limit: ' . $this->maxRequests);
        header('X-RateLimit-Remaining: ' . max(0, $remaining));
        header('X-RateLimit-Policy: sliding-window;window=' . $this->windowSeconds);

        $retryAfter = 0;
        $isBlocked = false;
        if ($keyBucket['blocked']) {
            $isBlocked = true;
            $retryAfter = max($retryAfter, (int) $keyBucket['retry_after']);
        }
        if (is_array($ipBucket) && $ipBucket['blocked']) {
            $isBlocked = true;
            $retryAfter = max($retryAfter, (int) $ipBucket['retry_after']);
        }
        if ($isBlocked) {
            Response::tooManyRequests(max(1, $retryAfter));
        }
    }

    /**
     * @return array{remaining:int,blocked:bool,retry_after:int}
     */
    private function checkBucket(string $bucketKey, int $limit): array
    {
        $limit = max(1, $limit);
        $now = time();
        $windowStart = $now - $this->windowSeconds;

        $raw = $this->cache->get($bucketKey, []);
        $timestamps = is_array($raw) ? $raw : [];
        $timestamps = array_values(array_filter(array_map('intval', $timestamps), static function (int $ts) use ($windowStart): bool {
            return $ts > $windowStart;
        }));

        $currentCount = count($timestamps);
        if ($currentCount >= $limit) {
            $oldest = (int) ($timestamps[0] ?? $now);
            $retryAfter = max(1, ($oldest + $this->windowSeconds) - $now);
            $ttl = max(1, $this->windowSeconds);
            $this->cache->set($bucketKey, $timestamps, $ttl);
            return [
                'remaining' => 0,
                'blocked' => true,
                'retry_after' => $retryAfter,
            ];
        }

        $timestamps[] = $now;
        $ttl = max(1, $this->windowSeconds);
        $this->cache->set($bucketKey, $timestamps, $ttl);

        return [
            'remaining' => max(0, $limit - count($timestamps)),
            'blocked' => false,
            'retry_after' => 0,
        ];
    }
}
