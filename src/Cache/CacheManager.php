<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Cache;

use Predis\Client;
use Psr\SimpleCache\CacheInterface;

class CacheManager
{
    private static ?CacheInterface $instance = null;

    public static function getInstance(): CacheInterface
    {
        if (self::$instance === null) {
            self::$instance = self::build();
        }
        return self::$instance;
    }

    private static function build(): CacheInterface
    {
        $driver = defined('CACHE_DRIVER') ? CACHE_DRIVER : 'file';

        if ($driver === 'redis') {
            try {
                $client = new Client([
                    'scheme'   => 'tcp',
                    'host'     => defined('REDIS_HOST')     ? REDIS_HOST     : '127.0.0.1',
                    'port'     => defined('REDIS_PORT')     ? (int) REDIS_PORT : 6379,
                    'password' => (defined('REDIS_PASSWORD') && REDIS_PASSWORD !== '') ? REDIS_PASSWORD : null,
                    'database' => defined('REDIS_DB')       ? (int) REDIS_DB : 0,
                ]);
                $client->ping();
                $prefix = defined('REDIS_PREFIX') ? REDIS_PREFIX : 'crm:';
                return new RedisCache($client, $prefix);
            } catch (\Throwable) {
                // Redis unavailable → fall through to FileCache
            }
        }

        $dir = defined('CACHE_PATH')
            ? CACHE_PATH
            : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache';

        return new FileCache($dir);
    }
}
