<?php
/**
 * PROYECTOS · actions/nota_delete.php — Elimina una nota del proyecto (con
 * confirmación previa en la UI). Audita la eliminación.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$n  = $id > 0 ? pj_fetch('pj_notas', $id) : null;
if (!$n) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Nota no encontrada.'];
}

try {
    $pdo->prepare('DELETE FROM pj_notas WHERE id = ?')->execute([$id]);
    pj_audit((int)$n['proyecto_id'], 'pj_notas', $id, 'eliminar', 'body', mb_substr((string)$n['body'], 0, 120), null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar la nota: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Nota eliminada.'];
