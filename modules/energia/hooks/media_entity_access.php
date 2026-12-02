<?php
declare(strict_types=1);

use App\Media\MediaEntityAccessCollector;

require_once __DIR__ . '/../actions/_common.php';

return static function (mixed $collector, mixed $runtime = null): void {
    if (!$collector instanceof MediaEntityAccessCollector || !is_array($runtime)) {
        return;
    }

    $entityType = strtolower(trim((string) ($runtime['entity_type'] ?? '')));
    $contractId = (int) ($runtime['entity_id'] ?? 0);
    if (!in_array($entityType, ['contract', 'energia_contract'], true) || $contractId <= 0) {
        return;
    }
    if (!isset($GLOBALS['pdo']) || !($GLOBALS['pdo'] instanceof PDO)) {
        return;
    }
    /** @var PDO $pdo */
    $pdo = $GLOBALS['pdo'];
    if (!energia_table_exists($pdo, 'mod_energia_contratos')) {
        return;
    }

    try {
        $existsStmt = $pdo->prepare('SELECT 1 FROM mod_energia_contratos WHERE id = ? LIMIT 1');
        $existsStmt->execute([$contractId]);
        if (!(bool) $existsStmt->fetchColumn()) {
            // No es una entidad de Energia; otro proveedor puede reconocerla.
            return;
        }

        $userId = (int) ($runtime['user_id'] ?? 0);
        $groupId = (int) ($runtime['group_id'] ?? 0);
        $canView = energia_contract_is_accessible($pdo, $contractId, $userId, $groupId ?: null, true);
        $canWrite = false;
        $manager = $runtime['module_manager'] ?? null;
        if ($canView && is_object($manager) && method_exists($manager, 'tienePermiso')) {
            $canWrite = (bool) $manager->tienePermiso('energia', 'energia_contratos.editar', $groupId ?: null);
        }

        $collector->resolve(
            'energia',
            $canView,
            $canWrite,
            $canView ? '' : 'El contrato no existe o queda fuera de tu alcance.'
        );
    } catch (Throwable $e) {
        $collector->resolve('energia', false, false, 'No se pudo comprobar el acceso documental del contrato.');
    }
};
