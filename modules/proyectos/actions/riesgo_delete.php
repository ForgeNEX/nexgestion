<?php
/**
 * PROYECTOS · actions/riesgo_delete.php — Elimina un riesgo (con confirmación
 * previa en la UI). Audita la eliminación.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$r  = $id > 0 ? pj_fetch('pj_riesgos', $id) : null;
if (!$r) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Riesgo no encontrado.'];
}

try {
    $pdo->prepare('DELETE FROM pj_riesgos WHERE id = ?')->execute([$id]);
    pj_audit((int)$r['proyecto_id'], 'pj_riesgos', $id, 'eliminar', 'descripcion', mb_substr((string)$r['descripcion'], 0, 120), null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar el riesgo: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Riesgo eliminado.'];
