<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Database;

use App\Cache\CacheManager;
use PDO;

/**
 * Evita consultar information_schema repetidamente desde rutas web.
 *
 * La caché se invalida al aplicar una migración. El prefijo de cache de cada
 * tenant mantiene los metadatos aislados cuando Redis es compartido.
 */
final class SchemaMetadataCache
{
    private const VERSION_KEY = 'schema:metadata:version';
    private const TTL_SECONDS = 3600;

    /** @var array<string,bool> */
    private static array $memory = [];

    public static function tableExists(PDO $pdo, string $driver, string $table): bool
    {
        $table = self::identifier($table);
        if ($table === '') {
            return false;
        }

        return self::remember($pdo, $driver, 'table:' . $table, static function () use ($pdo, $driver, $table): bool {
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table');
                $stmt->execute([':table' => $table]);
                return (int) $stmt->fetchColumn() > 0;
            }

            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
            $stmt->execute([':table' => $table]);
            return (bool) $stmt->fetchColumn();
        });
    }

    public static function columnExists(PDO $pdo, string $driver, string $table, string $column): bool
    {
        $table = self::identifier($table);
        $column = self::identifier($column);
        if ($table === '' || $column === '') {
            return false;
        }

        return self::remember($pdo, $driver, 'column:' . $table . ':' . $column, static function () use ($pdo, $driver, $table, $column): bool {
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column');
                $stmt->execute([':table' => $table, ':column' => $column]);
                return (int) $stmt->fetchColumn() > 0;
            }

            $stmt = $pdo->query("PRAGMA table_info({$table})");
            $columns = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($columns as $item) {
                if ((string) ($item['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        });
    }

    public static function invalidate(): void
    {
        self::$memory = [];
        try {
            CacheManager::getInstance()->set(self::VERSION_KEY, bin2hex(random_bytes(8)), self::TTL_SECONDS);
        } catch (\Throwable) {
            // La caché en memoria seguirá siendo segura para la siguiente petición.
        }
    }

    private static function remember(PDO $pdo, string $driver, string $subject, callable $resolver): bool
    {
        $driver = strtolower(trim($driver));
        $database = $driver === 'mysql'
            ? (defined('DB_NAME') ? (string) DB_NAME : '')
            : (defined('DB_PATH') ? (string) DB_PATH : 'sqlite');
        $memoryKey = $driver . ':' . $database . ':' . $subject;
        if (array_key_exists($memoryKey, self::$memory)) {
            return self::$memory[$memoryKey];
        }

        try {
            $cache = CacheManager::getInstance();
            $version = (string) $cache->get(self::VERSION_KEY, '1');
            $cacheKey = 'schema:metadata:' . hash('sha256', $version . ':' . $memoryKey);
            if ($cache->has($cacheKey)) {
                return self::$memory[$memoryKey] = (bool) $cache->get($cacheKey);
            }

            $value = (bool) $resolver();
            $cache->set($cacheKey, $value, self::TTL_SECONDS);
            return self::$memory[$memoryKey] = $value;
        } catch (\Throwable) {
            return self::$memory[$memoryKey] = (bool) $resolver();
        }
    }

    private static function identifier(string $value): string
    {
        $value = trim($value);
        return preg_match('/^[A-Za-z0-9_]+$/', $value) === 1 ? $value : '';
    }
}
