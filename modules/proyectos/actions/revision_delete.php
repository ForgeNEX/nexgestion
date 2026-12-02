<?php
/**
 * PROYECTOS · actions/revision_delete.php — Elimina una revisión (programada
 * o realizada) y recalcula la proxima_revision del proyecto con la siguiente
 * programada pendiente. Audita la eliminación.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$r  = $id > 0 ? pj_fetch('pj_revisiones', $id) : null;
if (!$r) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Revisión no encontrada.'];
}
$pid = (int)$r['proyecto_id'];

try {
    $pdo->prepare('DELETE FROM pj_revisiones WHERE id = ?')->execute([$id]);
    pj_audit($pid, 'pj_revisiones', $id, 'eliminar', 'fecha', $r['fecha'], null);

    // Recalcular la próxima revisión pendiente del proyecto
    $st = $pdo->prepare("SELECT MIN(fecha) FROM pj_revisiones WHERE proyecto_id = ? AND estado = 'programada' AND fecha >= ?");
    $st->execute([$pid, date('Y-m-d')]);
    $proxima = $st->fetchColumn() ?: null;
    $pdo->prepare('UPDATE pj_proyectos SET proxima_revision = ?, updated_at = ? WHERE id = ?')
        ->execute([$proxima, date('Y-m-d H:i:s'), $pid]);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar la revisión: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Revisión del ' . pj_date_es((string)$r['fecha']) . ' eliminada.'];
