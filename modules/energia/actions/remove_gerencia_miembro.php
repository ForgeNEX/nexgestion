<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_gerencias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$gerenciaId = (int) ($_POST['gerencia_id'] ?? 0);
$userId = (int) ($_POST['user_id'] ?? 0);
if ($gerenciaId <= 0 || $userId <= 0) {
    return ['ok' => false, 'error' => 'Datos de miembro no validos.'];
}
try {
    $stmt = $pdo->prepare('DELETE FROM mod_energia_gerencia_miembros WHERE gerencia_id = ? AND user_id = ?');
    $stmt->execute([$gerenciaId, $userId]);
    return ['ok' => true, 'message' => 'Miembro eliminado de la gerencia.'];
} catch (Throwable $e) {
    error_log('[energia] remove_gerencia_miembro: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el miembro.'];
}

