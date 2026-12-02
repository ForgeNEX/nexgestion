<?php
/**
 * PROYECTOS · actions/plantilla_delete.php — Elimina una plantilla. Los
 * proyectos ya creados con ella no se tocan (solo pierden la referencia
 * plantilla_id, que se deja a NULL para no apuntar a un id inexistente).
 * La confirmación la pide la vista (pjConfirm). Audita la eliminación.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_plantillas.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? pj_fetch('pj_plantillas', $id) : null;
if (!$row) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Plantilla no encontrada.'];
}

try {
    $pdo->prepare('UPDATE pj_proyectos SET plantilla_id = NULL WHERE plantilla_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM pj_plantillas WHERE id = ?')->execute([$id]);
    pj_audit(null, 'pj_plantillas', $id, 'eliminar', 'nombre', $row['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar la plantilla: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Plantilla «' . (string)$row['nombre'] . '» eliminada. Los proyectos creados con ella no se ven afectados.'];
