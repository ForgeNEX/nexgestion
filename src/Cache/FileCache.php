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
use Psr\SimpleCache\CacheInterface;

class FileCache implements CacheInterface
{
    private string $dir;
    private string $prefix;

    public function __construct(string $dir, string $prefix = '')
    {
        $this->dir    = rtrim($dir, DIRECTORY_SEPARATOR);
        $this->prefix = $prefix;

        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0755, true);
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return $default;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return $default;
        }

        if (!SerializedCachePayload::decode($raw, $data)
            || !is_array($data)
            || !array_key_exists('value', $data)
            || !array_key_exists('expiry', $data)
            || ($data['expiry'] !== null && !is_int($data['expiry']))
        ) {
            return $default;
        }

        if ($data['expiry'] !== null && $data['expiry'] < time()) {
            @unlink($file);
            return $default;
        }

        return $data['value'];
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        $seconds = $this->ttlToSeconds($ttl);
        $data    = [
            'expiry' => $seconds !== null ? time() + $seconds : null,
            'value'  => $value,
        ];

        return file_put_contents($this->path($key), serialize($data), LOCK_EX) !== false;
    }

    public function delete(string $key): bool
    {
        $file = $this->path($key);
        return !is_file($file) || @unlink($file);
    }

    public function clear(): bool
    {
        $files = glob($this->dir . DIRECTORY_SEPARATOR . '*.cache');
        if ($files === false) {
            return true;
        }
        foreach ($files as $file) {
            @unlink($file);
        }
        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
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
        $ok = true;
        foreach ($keys as $key) {
            if (!$this->delete((string) $key)) {
                $ok = false;
            }
        }
        return $ok;
    }

    public function has(string $key): bool
    {
        $sentinel = "\0__MISS__\0";
        return $this->get($key, $sentinel) !== $sentinel;
    }

    private function path(string $key): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $this->prefix . $key);
        return $this->dir . DIRECTORY_SEPARATOR . $safe . '.cache';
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
