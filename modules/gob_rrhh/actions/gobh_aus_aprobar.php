<?php
/** NEX Obras · gob_rrhh · Aprobar una ausencia (gob_ausencias.estado: pendiente → aprobada).
 *  Permiso de aprobación separado de edición ('gobh_ausencias.aprobar'), aunque
 *  quien tiene 'editar' también puede (mismo criterio que el resto de la suite). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_ausencias.aprobar', 'gobh_ausencias.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Ausencia no indicada.', 'type' => 'error'];

try {
    $st = $pdo->prepare("SELECT id, estado FROM gob_ausencias WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) return ['ok' => false, 'msg' => 'La ausencia no existe.', 'type' => 'error'];

    $pdo->prepare("UPDATE gob_ausencias SET estado='aprobada', aprobado_by=?, aprobado_at=" . gob_sql_now($pdo) . ", motivo_rechazo=NULL WHERE id=?")
        ->execute([gob_current_user_id() ?: 1, $id]);
    gob_audit('rrhh', 'gob_ausencias', $id, 'aprobar', 'estado', $row['estado'], 'aprobada');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al aprobar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Ausencia aprobada.', 'type' => 'success'];
