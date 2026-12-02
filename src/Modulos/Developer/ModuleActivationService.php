<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use App\Modulos\GestorModulos;
use PDO;
use RuntimeException;

/** Activates tenant-owned modules through the canonical module manager only. */
final class ModuleActivationService
{
    public function __construct(
        private PDO $pdo,
        private ModuleWorkspaceGuard $guard,
        private ModuleValidationService $validator,
        private string $rootPath,
        private string $coreModulesPath
    ) {
    }

    /** @return array{slug:string,installed:bool,enabled:bool,changed_slugs:array<int,string>} */
    public function toggle(string $slug, bool $enabled, int $ownerUserId): array
    {
        $slug = strtolower(trim($slug));
        $modulePath = $this->guard->modulePath($slug);
        if (!is_dir($modulePath) || is_link($modulePath)) {
            throw new RuntimeException('El módulo custom no existe o no es un directorio seguro.');
        }
        $coreCandidate = rtrim($this->coreModulesPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $slug;
        if (is_dir($coreCandidate)) {
            throw new RuntimeException('Un módulo incluido en el core no puede gestionarse desde MCP.');
        }

        $validation = $this->validator->validate($slug);
        if (!$validation['valid']) {
            throw new RuntimeException('El módulo no supera la validación estática; corrige los diagnósticos antes de activarlo.');
        }

        $groupId = $this->administratorGroupForOwner($ownerUserId);
        $manager = new GestorModulos($this->pdo, $this->rootPath);
        if (!$manager->esGrupoAdministrativo($groupId)) {
            throw new RuntimeException('El propietario de la API key no pertenece a un grupo administrador activo.');
        }

        $target = null;
        foreach ($manager->obtenerModulos() as $module) {
            if (($module['slug'] ?? '') === $slug) {
                $target = $module;
                break;
            }
        }
        if (!is_array($target) || !empty($target['is_core'])) {
            throw new RuntimeException('El módulo custom no está disponible para su gestión.');
        }

        $installed = !empty($target['installed']);
        $currentlyEnabled = $installed && !empty($target['enabled']);
        if (!$enabled && !$installed) {
            throw new RuntimeException('No se puede desactivar un módulo que todavía no está instalado.');
        }
        if ($enabled && !$installed) {
            $result = $manager->instalarModulo($slug, true, $groupId);
        } elseif ($currentlyEnabled === $enabled) {
            return ['slug' => $slug, 'installed' => true, 'enabled' => $enabled, 'changed_slugs' => []];
        } else {
            $result = $manager->alternarModulo($slug, $enabled);
        }
        if (!($result['ok'] ?? false)) {
            throw new RuntimeException((string) ($result['error'] ?? 'No se pudo cambiar el estado del módulo.'));
        }

        $changed = $enabled ? ($result['enabled_slugs'] ?? [$slug]) : ($result['disabled_slugs'] ?? [$slug]);
        return [
            'slug' => $slug,
            'installed' => true,
            'enabled' => $enabled,
            'changed_slugs' => array_values(array_filter(array_map('strval', is_array($changed) ? $changed : []))),
        ];
    }

    private function administratorGroupForOwner(int $ownerUserId): int
    {
        if ($ownerUserId <= 0) {
            throw new RuntimeException('La API key no tiene un propietario de tenant válido.');
        }
        try {
            $stmt = $this->pdo->prepare("SELECT group_id FROM users WHERE id = :id AND status = 'active' LIMIT 1");
            $stmt->execute([':id' => $ownerUserId]);
            $groupId = (int) ($stmt->fetchColumn() ?: 0);
        } catch (\Throwable) {
            throw new RuntimeException('No se pudo comprobar el grupo del propietario de la API key.');
        }
        if ($groupId <= 0) {
            throw new RuntimeException('El propietario de la API key no está activo en un grupo válido.');
        }
        return $groupId;
    }
}
