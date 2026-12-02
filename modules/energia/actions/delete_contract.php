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
$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Contrato invalido.'];
}
$actorId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
$groupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
if (!energia_contract_is_accessible($pdo, $id, $actorId, $groupId ?: null, false)) {
    return ['ok' => false, 'error' => 'Contrato no encontrado o fuera de tu alcance.'];
}
try {
    if (energia_table_has_column($pdo, 'mod_energia_contratos', 'deleted_at')) {
        $stmt = $pdo->prepare('UPDATE mod_energia_contratos SET deleted_at = CURRENT_TIMESTAMP, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ? AND ' . energia_contract_active_where($pdo, ''));
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare('DELETE FROM mod_energia_contratos WHERE id = ?');
        $stmt->execute([$id]);
    }
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'Contrato no encontrado.'];
    }
    energia_event($pdo, $id, 'contrato_eliminado', 'Contrato archivado en papelera', $actorId);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('[energia] delete_contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el contrato.'];
}
