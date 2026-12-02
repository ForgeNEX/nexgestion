<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
if (!energia_table_has_column($pdo, 'mod_energia_contratos', 'deleted_at')) {
    return ['ok' => false, 'error' => 'La papelera no esta disponible hasta aplicar la migracion de archivado.'];
}
$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Contrato invalido.'];
}
$actorId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
$groupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
if (!energia_contract_is_accessible($pdo, $id, $actorId, $groupId ?: null, true)) {
    return ['ok' => false, 'error' => 'Contrato no encontrado o fuera de tu alcance.'];
}
try {
    $stmt = $pdo->prepare('UPDATE mod_energia_contratos SET deleted_at = NULL, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ? AND ' . energia_contract_archived_where($pdo, ''));
    $stmt->execute([$id]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'Contrato no encontrado en papelera.'];
    }
    energia_event($pdo, $id, 'contrato_restaurado', 'Contrato restaurado desde papelera', $actorId);
    return ['ok' => true, 'message' => 'Contrato restaurado.'];
} catch (Throwable $e) {
    error_log('[energia] restore_contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo restaurar el contrato.'];
}
