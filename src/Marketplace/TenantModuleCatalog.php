<?php

declare(strict_types=1);

namespace App\Marketplace;

use PDO;

/**
 * Catálogo comercial que viaja con el CRM. En producción los derechos se leen
 * de la base local del tenant; MODULES_ALLOWED sólo conserva su snapshot.
 */
final class TenantModuleCatalog
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $modules = null;

    public function __construct(private ?PDO $pdo = null)
    {
        if (!$this->pdo instanceof PDO && (($GLOBALS['pdo'] ?? null) instanceof PDO)) {
            $this->pdo = $GLOBALS['pdo'];
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function modules(): array
    {
        if ($this->modules !== null) {
            return $this->modules;
        }

        $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'module_catalog.json';
        if (!is_file($path)) {
            return $this->modules = [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->modules = [];
        }

        $records = is_array($decoded['modules'] ?? null) ? $decoded['modules'] : [];
        $normalized = [];
        foreach ($records as $record) {
            if (!is_array($record)) {
                continue;
            }
            $slug = strtolower(trim((string) ($record['slug'] ?? '')));
            if ($slug === '') {
                continue;
            }
            $record['slug'] = $slug;
            $record['icon'] = $this->icon((string) ($record['icon'] ?? 'package'));
            $record['billing'] = is_array($record['billing'] ?? null) ? $record['billing'] : [];
            $normalized[] = $record;
        }

        return $this->modules = $normalized;
    }

    /** @return array<string, array<string, mixed>> */
    public function indexed(): array
    {
        $indexed = [];
        foreach ($this->modules() as $module) {
            $indexed[(string) $module['slug']] = $module;
        }
        return $indexed;
    }

    /** @return array<string, true> */
    public function allowedSlugs(): array
    {
        if ($this->pdo instanceof PDO && strtolower(trim((string) app_env('MODULES_COMMERCIAL_MODE', 'development'))) === 'production') {
            return (new TenantModuleEntitlementStore($this->pdo))->activeSlugs();
        }
        $allowed = [];
        foreach (explode(',', (string) app_env('MODULES_ALLOWED', '')) as $entry) {
            $slug = strtolower(trim($entry));
            if ($slug !== '') {
                $allowed[$slug] = true;
            }
        }
        return $allowed;
    }

    /** @param array<string, mixed> $module */
    public function isFree(array $module): bool
    {
        $billing = is_array($module['billing'] ?? null) ? $module['billing'] : [];
        return !empty($billing['sale_enabled']) && (int) ($billing['amount_cents'] ?? 0) === 0;
    }

    /** @param array<string, mixed> $module */
    public function isOwned(array $module): bool
    {
        $slug = strtolower(trim((string) ($module['slug'] ?? '')));
        if ($slug === '') {
            return false;
        }
        if (strtolower(trim((string) app_env('MODULES_COMMERCIAL_MODE', 'development'))) !== 'production') {
            return true;
        }
        return isset($this->allowedSlugs()[$slug]);
    }

    private function icon(string $icon): string
    {
        $icon = strtolower(trim($icon));
        return preg_match('/^[a-z0-9-]+$/', $icon) === 1 ? $icon : 'package';
    }
}
