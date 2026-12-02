<?php
/**
 * Restablece los permisos de un grupo a su instantánea inicial.
 */

require_once __DIR__ . '/../_guard.php';
core_action_require_permission($pdo, 'crm_core.modulos.permisos');
require_once __DIR__ . '/../../db.php';

$groupId = (int) ($_POST['id'] ?? $_POST['group_id'] ?? 0);
if ($groupId <= 0) {
    return ['ok' => false, 'error' => 'ID de grupo no válido.'];
}

try {
    if (!isset($gestor_modulos)) {
        $gestor_modulos = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__, 2));
    }
    return $gestor_modulos->restablecerConfiguracionAccesoGrupo($groupId);
} catch (Throwable $e) {
    error_log('[groups.reset_permissions] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo restablecer la configuración del grupo.'];
}
