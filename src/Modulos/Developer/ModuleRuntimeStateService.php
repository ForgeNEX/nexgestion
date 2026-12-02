<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use PDO;
use RuntimeException;

/** Reads the tenant-local module state without invoking the mutable module synchronizer. */
final class ModuleRuntimeStateService
{
    public function __construct(private PDO $pdo, private ModuleWorkspaceGuard $guard)
    {
    }

    /** @return array<string,mixed> */
    public function describe(string $slug): array
    {
        $slug = strtolower(trim($slug));
        $workspace = new ModuleWorkspaceService($this->guard, '');
        $module = $workspace->describe($slug);
        $manifest = is_array($module['manifest'] ?? null) ? $module['manifest'] : [];
        $row = $this->moduleRow($slug);
        return [
            'slug' => $slug,
            'present' => true,
            'installed' => (bool) ($row['installed'] ?? false),
            'enabled' => (bool) ($row['enabled'] ?? false),
            'version' => (string) ($manifest['version'] ?? ($row['version'] ?? '')),
            'origin' => 'modules_custom',
            'files' => $module['files'],
            'manifest_sha256' => hash_file('sha256', $this->guard->resolveReadableFile($slug, 'manifest.json')),
            'dependencies' => array_values((array) ($manifest['depends_on'] ?? [])),
            'conflicts' => array_values((array) ($manifest['conflicts_with'] ?? [])),
            'permissions' => $this->permissions($manifest),
            'migrations' => $this->migrations($slug),
        ];
    }

    /** @return array<string,mixed> */
    private function moduleRow(string $slug): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT installed, enabled, version, is_core FROM modules WHERE slug = :slug LIMIT 1');
            $stmt->execute([':slug' => $slug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : [];
        } catch (\Throwable) { return []; }
    }

    /** @return array<int,string> */
    private function permissions(array $manifest): array
    {
        $keys = [];
        foreach ((array) ($manifest['views'] ?? []) as $view) foreach ((array) (is_array($view) ? ($view['permissions'] ?? []) : []) as $permission) if (is_string($permission) && isset($view['id'])) $keys[] = strtolower((string) $view['id'] . '.' . $permission);
        foreach (['actions', 'mounts'] as $kind) foreach ((array) ($manifest[$kind] ?? []) as $entry) if (is_array($entry) && is_string($entry['permission'] ?? null)) $keys[] = strtolower($entry['permission']);
        return array_values(array_unique($keys));
    }

    /** @return array{total:int,applied:int,failed:int,pending:int} */
    private function migrations(string $slug): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT status FROM module_schema_migrations WHERE module_slug = :slug');
            $stmt->execute([':slug' => $slug]);
            $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $applied = count(array_filter($rows, static fn($status): bool => $status === 'applied'));
            $failed = count($rows) - $applied;
            return ['total' => count($rows), 'applied' => $applied, 'failed' => $failed, 'pending' => 0];
        } catch (\Throwable) { return ['total' => 0, 'applied' => 0, 'failed' => 0, 'pending' => 0]; }
    }
}
