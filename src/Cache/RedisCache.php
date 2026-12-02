<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Cache;

use DateInterval;
use DateTime;
use Predis\Client;
use Psr\SimpleCache\CacheInterface;

class RedisCache implements CacheInterface
{
    private Client $redis;
    private string $prefix;

    public function __construct(Client $redis, string $prefix = 'crm:')
    {
        $this->redis  = $redis;
        $this->prefix = $prefix;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $raw = $this->redis->get($this->prefix . $key);
        if ($raw === null) {
            return $default;
        }
        return SerializedCachePayload::decode($raw, $value) ? $value : $default;
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        $serialized = serialize($value);
        $seconds    = $this->ttlToSeconds($ttl);

        if ($seconds !== null) {
            $result = $this->redis->setex($this->prefix . $key, $seconds, $serialized);
        } else {
            $result = $this->redis->set($this->prefix . $key, $serialized);
        }

        return $result !== null;
    }

    public function delete(string $key): bool
    {
        $this->redis->del([$this->prefix . $key]);
        return true;
    }

    public function clear(): bool
    {
        $keys = $this->redis->keys($this->prefix . '*');
        if (!empty($keys)) {
            $this->redis->del($keys);
        }
        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keyList  = [];
        foreach ($keys as $key) {
            $keyList[] = (string) $key;
        }

        if (empty($keyList)) {
            return [];
        }

        $prefixed = array_map(fn($k) => $this->prefix . $k, $keyList);
        $values   = $this->redis->mget($prefixed);

        $result = [];
        foreach ($keyList as $i => $key) {
            $v           = $values[$i] ?? null;
            $result[$key] = $v !== null && SerializedCachePayload::decode($v, $value)
                ? $value
                : $default;
        }
        return $result;
    }

    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        $ok = true;
        foreach ($values as $key => $value) {
            if (!$this->set((string) $key, $value, $ttl)) {
                $ok = false;
            }
        }
        return $ok;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        $prefixed = [];
        foreach ($keys as $key) {
            $prefixed[] = $this->prefix . (string) $key;
        }
        if (!empty($prefixed)) {
            $this->redis->del($prefixed);
        }
        return true;
    }

    public function has(string $key): bool
    {
        return (bool) $this->redis->exists($this->prefix . $key);
    }

    private function ttlToSeconds(null|int|DateInterval $ttl): ?int
    {
        if ($ttl === null) {
            return null;
        }
        if (is_int($ttl)) {
            return $ttl;
        }
        $now  = new DateTime();
        $then = (new DateTime())->add($ttl);
        return $then->getTimestamp() - $now->getTimestamp();
    }
}
