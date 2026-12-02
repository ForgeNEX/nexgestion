<?php
/**
 * PROYECTOS · actions/horas_delete.php — Elimina un registro de horas y
 * recalcula la caché horas_reales de su tarea. Confirmación en la UI.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$h  = $id > 0 ? pj_fetch('pj_horas', $id) : null;
if (!$h) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Registro de horas no encontrado.'];
}

try {
    $pdo->prepare('DELETE FROM pj_horas WHERE id = ?')->execute([$id]);
    if (!empty($h['tarea_id'])) {
        pj_recalc_avance_tarea($pdo, (int)$h['tarea_id']);
    }
    pj_audit((int)$h['proyecto_id'], 'pj_horas', $id, 'eliminar', 'horas', $h['horas'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar el registro: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Registro de ' . pj_horas_fmt($h['horas']) . ' del ' . pj_date_es((string)$h['fecha']) . ' eliminado.'];
