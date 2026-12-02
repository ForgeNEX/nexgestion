<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */


namespace App\Database;

use PDO;
use Throwable;

final class MigrationRunner
{
    public static function applyPending(PDO $pdo, string $driver, string $migrationsRoot): void
    {
        $driver = strtolower(trim($driver));
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        $migrationDir = rtrim($migrationsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $driver;
        if (!is_dir($migrationDir)) {
            return;
        }

        self::ensureMigrationsTable($pdo, $driver);
        self::ensureMigrationsColumns($pdo, $driver);
        $applied = self::fetchAppliedMigrations($pdo);
        $failed = self::fetchFailedMigrations($pdo);
        $blockingFailed = array_diff_key($failed, array_flip(self::deferredMigrations()));
        if ($blockingFailed !== []) {
            error_log('[MigrationRunner] Pending failed migrations detected. Halting new migrations until resolved.');
            return;
        }

        $files = glob($migrationDir . DIRECTORY_SEPARATOR . '*.sql');
        if (!is_array($files) || $files === []) {
            return;
        }
        sort($files, SORT_STRING);

        $appliedAny = false;
        foreach ($files as $filePath) {
            $migration = basename($filePath);
            if (isset($applied[$migration])) {
                self::checkChecksumDrift($pdo, $migration, (string) @file_get_contents($filePath));
                continue;
            }

            if (isset($failed[$migration]) && self::shouldDeferMigration($pdo, $migration)) {
                error_log('[MigrationRunner] Deferring ' . $migration . ' until its module dependency is registered.');
                continue;
            }

            $sql = @file_get_contents($filePath);
            if (!is_string($sql) || trim($sql) === '') {
                continue;
            }

            $statements = self::splitSqlStatements($sql);
            if ($statements === []) {
                self::markApplied($pdo, $migration, self::migrationChecksum($sql));
                $appliedAny = true;
                continue;
            }

            $inTx = false;
            try {
                if (!$pdo->inTransaction()) {
                    $pdo->beginTransaction();
                    $inTx = true;
                }
                foreach ($statements as $statement) {
                    if ($driver === 'sqlite') {
                        if (self::sqliteStatementAlreadyApplied($pdo, $statement)) {
                            continue;
                        }
                        $statement = self::sqliteCompatibleStatement($statement);
                    }
                    $pdo->exec($statement);
                }
                self::markApplied($pdo, $migration, self::migrationChecksum($sql));
                $appliedAny = true;
                // En MySQL, ciertos DDL (ALTER/CREATE/DROP) hacen commit implícito.
                // Evitamos "There is no active transaction" validando estado real.
                if ($inTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
            } catch (\Throwable $e) {
                if ($inTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (self::shouldDeferMigration($pdo, $migration)) {
                    error_log('[MigrationRunner] Deferred ' . $migration . ': ' . $e->getMessage());
                    continue;
                }
                self::markFailed($pdo, $migration, self::migrationChecksum($sql), $e);
                // Loguear sin romper el arranque de la aplicación
                error_log('[MigrationRunner] Failed to apply ' . $migration . ': ' . $e->getMessage());
                // Detener migraciones — no intentar las siguientes si una falla
                break;
            }
        }

        if ($appliedAny) {
            SchemaMetadataCache::invalidate();
        }
    }

    private static function ensureMigrationsTable(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS schema_migrations (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    migration VARCHAR(255) NOT NULL UNIQUE,
                    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            return;
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                migration TEXT NOT NULL UNIQUE,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
    }

    /**
     * @return array<string, bool>
     */
    private static function fetchAppliedMigrations(PDO $pdo): array
    {
        $result = [];
        try {
            $stmt = $pdo->query("SELECT migration FROM schema_migrations WHERE status = 'applied'");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            foreach ($rows as $migration) {
                $name = trim((string) $migration);
                if ($name !== '') {
                    $result[$name] = true;
                }
            }
        } catch (Throwable $e) {
            // If table/query fails unexpectedly, do not block app boot.
            return [];
        }
        return $result;
    }

    private static function markApplied(PDO $pdo, string $migration, string $checksum): void
    {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO schema_migrations (migration, checksum, status, error_message, applied_at, last_attempted_at)
                VALUES (:migration, :checksum, 'applied', NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(migration) DO UPDATE SET
                    checksum = excluded.checksum,
                    status = 'applied',
                    error_message = NULL,
                    applied_at = CURRENT_TIMESTAMP,
                    last_attempted_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([':migration' => $migration, ':checksum' => $checksum]);
            return;
        } catch (Throwable $e) {
            // MySQL fallback (no ON CONFLICT)
        }
        $stmt = $pdo->prepare("
            INSERT INTO schema_migrations (migration, checksum, status, error_message, applied_at, last_attempted_at)
            VALUES (:migration, :checksum, 'applied', NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                checksum = VALUES(checksum),
                status = 'applied',
                error_message = NULL,
                applied_at = CURRENT_TIMESTAMP,
                last_attempted_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([':migration' => $migration, ':checksum' => $checksum]);
    }

    private static function markFailed(PDO $pdo, string $migration, string $checksum, Throwable $e): void
    {
        $error = mb_substr(trim($e->getMessage()), 0, 2000, 'UTF-8');
        try {
            $stmt = $pdo->prepare("
                INSERT INTO schema_migrations (migration, checksum, status, error_message, last_attempted_at)
                VALUES (:migration, :checksum, 'failed', :error_message, CURRENT_TIMESTAMP)
                ON CONFLICT(migration) DO UPDATE SET
                    checksum = excluded.checksum,
                    status = 'failed',
                    error_message = excluded.error_message,
                    last_attempted_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([
                ':migration' => $migration,
                ':checksum' => $checksum,
                ':error_message' => $error,
            ]);
            return;
        } catch (Throwable $ignored) {
            // MySQL fallback (no ON CONFLICT)
        }
        $stmt = $pdo->prepare("
            INSERT INTO schema_migrations (migration, checksum, status, error_message, last_attempted_at)
            VALUES (:migration, :checksum, 'failed', :error_message, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                checksum = VALUES(checksum),
                status = 'failed',
                error_message = VALUES(error_message),
                last_attempted_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([
            ':migration' => $migration,
            ':checksum' => $checksum,
            ':error_message' => $error,
        ]);
    }

    private static function hasFailedMigrations(PDO $pdo): bool
    {
        try {
            $stmt = $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE status = 'failed'");
            return (int) ($stmt ? $stmt->fetchColumn() : 0) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Estas migraciones antiguas dependen de registros de módulos que se
     * sincronizan después del bootstrap. Se difieren solo mientras falte esa
     * dependencia; el resto de fallos continúa bloqueando nuevas migraciones.
     *
     * @return string[]
     */
    private static function deferredMigrations(): array
    {
        return ['20260601_000085_grant_booking_to_usuarios.sql'];
    }

    /**
     * @return array<string, bool>
     */
    private static function fetchFailedMigrations(PDO $pdo): array
    {
        $result = [];
        try {
            $stmt = $pdo->query("SELECT migration FROM schema_migrations WHERE status = 'failed'");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            foreach ($rows as $migration) {
                $name = trim((string) $migration);
                if ($name !== '') {
                    $result[$name] = true;
                }
            }
        } catch (Throwable $e) {
            return [];
        }
        return $result;
    }

    private static function shouldDeferMigration(PDO $pdo, string $migration): bool
    {
        if (!in_array($migration, self::deferredMigrations(), true)) {
            return false;
        }

        try {
            $stmt = $pdo->query("SELECT 1 FROM modules WHERE slug = 'booking' LIMIT 1");
            return ($stmt ? $stmt->fetchColumn() : false) === false;
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function checkChecksumDrift(PDO $pdo, string $migration, string $sql): void
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $sql);
        $validChecksums = array_unique([
            self::migrationChecksum($sql),
            hash('sha256', $sql),
            hash('sha256', str_replace("\n", "\r\n", $normalized)),
        ]);
        try {
            $stmt = $pdo->prepare('SELECT checksum FROM schema_migrations WHERE migration = :migration LIMIT 1');
            $stmt->execute([':migration' => $migration]);
            $stored = trim((string) ($stmt->fetchColumn() ?: ''));
            $matches = false;
            foreach ($validChecksums as $checksum) {
                if ($stored !== '' && hash_equals($stored, $checksum)) {
                    $matches = true;
                    break;
                }
            }
            if ($stored !== '' && !$matches) {
                error_log('[MigrationRunner] Drift detected in already applied migration: ' . $migration);
            }
        } catch (Throwable $e) {
        }
    }

    private static function migrationChecksum(string $sql): string
    {
        return hash('sha256', str_replace(["\r\n", "\r"], "\n", $sql));
    }

    private static function sqliteStatementAlreadyApplied(PDO $pdo, string $statement): bool
    {
        if (preg_match(
            '/^\s*ALTER\s+TABLE\s+["`]?([a-zA-Z0-9_]+)["`]?\s+ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?["`]?([a-zA-Z0-9_]+)["`]?\b/i',
            $statement,
            $matches
        ) !== 1) {
            return false;
        }

        $table = str_replace('"', '""', (string) ($matches[1] ?? ''));
        $column = (string) ($matches[2] ?? '');
        if ($table === '' || $column === '') {
            return false;
        }
        foreach ($pdo->query('PRAGMA table_info("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (strcasecmp((string) ($row['name'] ?? ''), $column) === 0) {
                return true;
            }
        }
        return false;
    }

    private static function sqliteCompatibleStatement(string $statement): string
    {
        return (string) preg_replace(
            '/^(\s*ALTER\s+TABLE\s+["`]?[a-zA-Z0-9_]+["`]?\s+ADD\s+(?:COLUMN\s+)?)IF\s+NOT\s+EXISTS\s+/i',
            '$1',
            $statement
        );
    }

    private static function ensureMigrationsColumns(PDO $pdo, string $driver): void
    {
        $columns = self::migrationColumns($pdo, $driver);
        $ensure = static function (string $name, string $sql) use ($pdo, $columns): void {
            if (isset($columns[$name])) {
                return;
            }
            try {
                $pdo->exec($sql);
            } catch (Throwable $e) {
            }
        };
        $ensure('checksum', 'ALTER TABLE schema_migrations ADD COLUMN checksum VARCHAR(64) NULL');
        $ensure('status', "ALTER TABLE schema_migrations ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'applied'");
        $ensure('error_message', 'ALTER TABLE schema_migrations ADD COLUMN error_message TEXT NULL');
        $ensure('last_attempted_at', 'ALTER TABLE schema_migrations ADD COLUMN last_attempted_at DATETIME NULL');
    }

    /**
     * @return array<string,bool>
     */
    private static function migrationColumns(PDO $pdo, string $driver): array
    {
        $out = [];
        try {
            if ($driver === 'mysql') {
                $stmt = $pdo->query('SHOW COLUMNS FROM schema_migrations');
                $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
                foreach ($rows as $row) {
                    $name = trim((string) ($row['Field'] ?? ''));
                    if ($name !== '') {
                        $out[$name] = true;
                    }
                }
                return $out;
            }
            $stmt = $pdo->query('PRAGMA table_info(schema_migrations)');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                $name = trim((string) ($row['name'] ?? ''));
                if ($name !== '') {
                    $out[$name] = true;
                }
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /**
     * @return string[]
     */
    private static function splitSqlStatements(string $sql): array
    {
        $lines = preg_split('/\R/u', $sql) ?: [];
        $statements = [];
        $buffer = '';
        $delimiter = ';';
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (preg_match('/^\/\*!/u', $trimmed) === 1) {
                continue;
            }

            if (preg_match('/^DELIMITER\s+(\S+)\s*$/iu', trim($line), $matches) === 1) {
                if (trim($buffer) !== '') {
                    throw new \RuntimeException('No se puede cambiar el delimitador SQL con una sentencia pendiente.');
                }
                $delimiter = $matches[1];
                continue;
            }

            $buffer .= $line . "\n";
            $trimmedBuffer = rtrim($buffer);
            if (!str_ends_with($trimmedBuffer, $delimiter)) {
                continue;
            }

            $statement = trim(substr($trimmedBuffer, 0, -strlen($delimiter)));
            if ($statement !== '') {
                $statements[] = $statement;
            }
            $buffer = '';
        }
        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }
        return $statements;
    }
}

