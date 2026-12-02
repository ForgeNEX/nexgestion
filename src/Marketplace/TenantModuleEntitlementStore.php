<?php

declare(strict_types=1);

namespace App\Marketplace;

use PDO;
use Throwable;

/**
 * Derechos efectivos de módulos dentro de la base de datos de cada tenant.
 *
 * MODULES_ALLOWED es una proyección operativa para bootstrap y reconciliación,
 * no debe obligar a recrear el contenedor para que una compra sea utilizable.
 */
final class TenantModuleEntitlementStore
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, true> */
    public function activeSlugs(): array
    {
        try {
            $this->ensureStorage();
            $rows = $this->pdo->query("SELECT module_slug FROM tenant_owned_modules WHERE status = 'active'")?->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if ($rows === []) {
                $knownRows = (int) ($this->pdo->query('SELECT COUNT(*) FROM tenant_owned_modules')?->fetchColumn() ?: 0);
                if ($knownRows === 0) {
                    return $this->environmentSlugs();
                }
            }
        } catch (Throwable) {
            return $this->environmentSlugs();
        }

        $active = [];
        foreach ($rows as $slug) {
            $normalized = $this->normalizeSlug((string) $slug);
            if ($normalized !== '') {
                $active[$normalized] = true;
            }
        }
        return $active;
    }

    public function isActive(string $slug): bool
    {
        $slug = $this->normalizeSlug($slug);
        return $slug !== '' && isset($this->activeSlugs()[$slug]);
    }

    /**
     * Hace que la base local refleje exactamente el snapshot persistente del
     * tenant. Se usa tras una recreación/actualización o desde el deployer.
     *
     * @param array<int, string> $slugs
     * @return array<int, string>
     */
    public function synchronizeSnapshot(array $slugs, string $source = 'env_reconciliation'): array
    {
        $desired = [];
        foreach ($slugs as $slug) {
            $normalized = $this->normalizeSlug($slug);
            if ($normalized !== '') {
                $desired[$normalized] = true;
            }
        }
        ksort($desired, SORT_STRING);

        $this->ensureStorage();
        $started = false;
        try {
            if (!$this->pdo->inTransaction()) {
                $started = $this->pdo->beginTransaction();
            }
            $this->pdo->exec("UPDATE tenant_owned_modules SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE status = 'active'");
            $upsert = $this->upsertStatement();
            foreach (array_keys($desired) as $slug) {
                $upsert->execute([':module_slug' => $slug, ':source' => $source]);
            }
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return array_keys($desired);
    }

    /** @return array<string, true> */
    private function environmentSlugs(): array
    {
        $allowed = [];
        foreach (explode(',', (string) app_env('MODULES_ALLOWED', '')) as $entry) {
            $slug = $this->normalizeSlug($entry);
            if ($slug !== '') {
                $allowed[$slug] = true;
            }
        }
        return $allowed;
    }

    private function normalizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,119}$/', $slug) === 1 ? $slug : '';
    }

    private function ensureStorage(): void
    {
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS tenant_owned_modules (
                module_slug TEXT PRIMARY KEY,
                status TEXT NOT NULL DEFAULT 'active',
                source TEXT NOT NULL DEFAULT 'env_reconciliation',
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            return;
        }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS tenant_owned_modules (
            module_slug VARCHAR(120) NOT NULL PRIMARY KEY,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            source VARCHAR(40) NOT NULL DEFAULT 'env_reconciliation',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_tenant_owned_modules_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function upsertStatement(): \PDOStatement
    {
        if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite') {
            return $this->pdo->prepare("INSERT INTO tenant_owned_modules (module_slug, status, source, created_at, updated_at)
                VALUES (:module_slug, 'active', :source, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(module_slug) DO UPDATE SET status = 'active', source = excluded.source, updated_at = CURRENT_TIMESTAMP");
        }
        return $this->pdo->prepare("INSERT INTO tenant_owned_modules (module_slug, status, source, created_at, updated_at)
            VALUES (:module_slug, 'active', :source, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE status = 'active', source = VALUES(source), updated_at = CURRENT_TIMESTAMP");
    }
}
