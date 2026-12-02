<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Modulos\GestorModulos;
use PDO;
use Throwable;

/** Mantiene consistentes derechos comerciales y lifecycle modular del tenant. */
final class TenantModuleEntitlementSynchronizer
{
    public function __construct(private PDO $pdo, private string $rootPath)
    {
    }

    /** @param array<int, string> $requested */
    public function synchronize(array $requested, string $source = 'env_reconciliation'): array
    {
        $store = new TenantModuleEntitlementStore($this->pdo);
        $previous = array_keys($store->activeSlugs());
        $manager = new GestorModulos($this->pdo, $this->rootPath);
        $manager->sincronizar(true);

        $desired = $this->normalize($requested);
        $affected = array_values(array_unique(array_merge($previous, $desired)));
        $states = $this->moduleStates($affected);

        try {
            // Primero se conceden los derechos necesarios para que GestorModulos
            // pueda validar e instalar. Las retiradas sólo se confirman cuando
            // todas las altas han terminado correctamente.
            $active = $store->synchronizeSnapshot($desired, $source);
            foreach ($active as $slug) {
                $result = $manager->instalarModulo($slug, true);
                if (str_contains((string) ($result['error'] ?? ''), 'ya está instalado')) {
                    $result = $manager->alternarModulo($slug, true);
                }
                if (($result['ok'] ?? false) !== true) {
                    throw new \RuntimeException((string) ($result['error'] ?? 'No se pudo activar ' . $slug));
                }
            }

            $disable = $this->pdo->prepare('UPDATE modules SET enabled = 0, updated_at = CURRENT_TIMESTAMP WHERE slug = :slug AND is_core = 0');
            foreach (array_diff($previous, $active) as $slug) {
                $disable->execute([':slug' => $slug]);
            }
            return $active;
        } catch (Throwable $e) {
            // Los DDL de módulos no siempre son reversibles en MySQL, pero el
            // contrato observable sí lo es: se restauran derechos, instalación
            // y activación para que ningún módulo quede utilizable por accidente.
            try {
                $store->synchronizeSnapshot($previous, 'rollback');
                $restore = $this->pdo->prepare('UPDATE modules SET installed = :installed, enabled = :enabled, updated_at = CURRENT_TIMESTAMP WHERE slug = :slug AND is_core = 0');
                foreach ($states as $slug => $state) {
                    $restore->execute([
                        ':slug' => $slug,
                        ':installed' => $state['installed'] ? 1 : 0,
                        ':enabled' => $state['enabled'] ? 1 : 0,
                    ]);
                }
                $manager->sincronizar(true);
            } catch (Throwable $rollbackError) {
                throw new \RuntimeException('No se pudo sincronizar ni restaurar los derechos anteriores: ' . $rollbackError->getMessage(), 0, $e);
            }
            throw new \RuntimeException('No se pudo sincronizar los módulos; los derechos anteriores fueron restaurados.', 0, $e);
        }
    }

    /** @param array<int, string> $slugs @return array<int, string> */
    private function normalize(array $slugs): array
    {
        $normalized = [];
        foreach ($slugs as $slug) {
            $slug = strtolower(trim((string) $slug));
            if (preg_match('/^[a-z0-9][a-z0-9_-]{0,119}$/', $slug) === 1) {
                $normalized[$slug] = true;
            }
        }
        ksort($normalized, SORT_STRING);
        return array_keys($normalized);
    }

    /** @param array<int, string> $slugs @return array<string, array{installed: bool, enabled: bool}> */
    private function moduleStates(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($slugs), '?'));
        $stmt = $this->pdo->prepare("SELECT slug, installed, enabled FROM modules WHERE slug IN ({$placeholders}) AND is_core = 0");
        $stmt->execute($slugs);
        $states = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $slug = strtolower(trim((string) ($row['slug'] ?? '')));
            if ($slug !== '') {
                $states[$slug] = [
                    'installed' => (bool) ($row['installed'] ?? false),
                    'enabled' => (bool) ($row['enabled'] ?? false),
                ];
            }
        }
        return $states;
    }
}
