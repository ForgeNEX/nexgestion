<?php
/**
 * Ejecuta migraciones core manualmente desde Configuración > Seguridad.
 */

declare(strict_types=1);

use App\Database\MigrationRunner;
use App\Modulos\GestorModulos;

$security_action_result = ['ok' => false, 'error' => 'No se pudieron ejecutar las migraciones.'];

try {
    $groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
    $isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
    if (!$isAdminGroup) {
        return ['ok' => false, 'error' => 'Solo administradores pueden ejecutar migraciones manuales.'];
    }

    require_once __DIR__ . '/../../src/Database/MigrationRunner.php';

    $pendingBefore = 0;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE status = 'failed'");
        $failedBefore = (int) ($stmt ? $stmt->fetchColumn() : 0);
    } catch (Throwable $e) {
        $failedBefore = 0;
    }

    MigrationRunner::applyPending($pdo, DB_DRIVER, __DIR__ . '/../../db/migrations');

    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE status = 'failed'");
        $failedAfter = (int) ($stmt ? $stmt->fetchColumn() : 0);
    } catch (Throwable $e) {
        $failedAfter = $failedBefore;
    }

    if ($failedAfter > $failedBefore) {
        return ['ok' => false, 'error' => 'Migraciones core ejecutadas con fallos. Revisa logs de PHP para detalle.'];
    }

    $modulesManager = new GestorModulos($pdo, dirname(__DIR__, 2));
    $modulesResult = $modulesManager->actualizarModulosInstalados();
    if (!is_array($modulesResult) || (($modulesResult['ok'] ?? false) !== true)) {
        return [
            'ok' => false,
            'error' => 'Migraciones core aplicadas, pero falló actualización de módulos: ' . (string) ($modulesResult['error'] ?? 'error desconocido'),
        ];
    }

    return [
        'ok' => true,
        'message' => 'Migraciones core y módulos ejecutadas correctamente. ' . (string) ($modulesResult['message'] ?? ''),
    ];
} catch (Throwable $e) {
    error_log('run_migrations manual failed: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error ejecutando migraciones: ' . $e->getMessage()];
}
