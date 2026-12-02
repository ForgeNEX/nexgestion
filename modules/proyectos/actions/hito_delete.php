<?php
/**
 * PROYECTOS · actions/hito_delete.php — Elimina un hito/entrega. Los
 * documentos adjuntos al hito se conservan a nivel de proyecto (hito_id NULL).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$h  = $id > 0 ? pj_fetch('pj_hitos', $id) : null;
if (!$h) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Hito no encontrado.'];
}

try {
    $pdo->prepare('UPDATE pj_documentos SET hito_id = NULL WHERE hito_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM pj_hitos WHERE id = ?')->execute([$id]);
    pj_audit((int)$h['proyecto_id'], 'pj_hitos', $id, 'eliminar', 'nombre', $h['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar el hito: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Hito «' . (string)$h['nombre'] . '» eliminado. Sus documentos se conservan en el proyecto.'];
