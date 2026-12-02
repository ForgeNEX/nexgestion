<?php
/** NEX Obras · gob_rrhh · Rechazar una ausencia (gob_ausencias.estado → rechazada),
 *  con motivo opcional (queda auditado si se indica). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_ausencias.aprobar', 'gobh_ausencias.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id     = (int)($_POST['id'] ?? 0);
$motivo = trim((string)($_POST['motivo_rechazo'] ?? '')) ?: null;
if ($id <= 0) return ['ok' => false, 'msg' => 'Ausencia no indicada.', 'type' => 'error'];

try {
    $st = $pdo->prepare("SELECT id, estado FROM gob_ausencias WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) return ['ok' => false, 'msg' => 'La ausencia no existe.', 'type' => 'error'];

    $pdo->prepare("UPDATE gob_ausencias SET estado='rechazada', aprobado_by=?, aprobado_at=" . gob_sql_now($pdo) . ", motivo_rechazo=? WHERE id=?")
        ->execute([gob_current_user_id() ?: 1, $motivo, $id]);
    gob_audit('rrhh', 'gob_ausencias', $id, 'rechazar', 'estado', $row['estado'], 'rechazada' . ($motivo ? " — $motivo" : ''));
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al rechazar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Ausencia rechazada.', 'type' => 'success'];
