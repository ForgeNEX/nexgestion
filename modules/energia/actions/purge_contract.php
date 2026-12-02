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
if (!energia_contract_is_accessible($pdo, $id, $actorId, $groupId ?: null, true)) {
    return ['ok' => false, 'error' => 'Contrato no encontrado o fuera de tu alcance.'];
}

$guard = energia_contract_purge_guard($pdo, $id);
if (!$guard['allowed']) {
    return ['ok' => false, 'error' => (string) ($guard['reason'] ?? 'No se puede purgar el contrato.')];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_energia_contratos WHERE id = ? AND ' . energia_contract_archived_where($pdo, ''));
    $stmt->execute([$id]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'Contrato no encontrado o ya no está archivado.'];
    }
    return ['ok' => true, 'message' => 'Contrato purgado permanentemente.'];
} catch (Throwable $e) {
    error_log('[energia] purge_contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo purgar el contrato.'];
}
