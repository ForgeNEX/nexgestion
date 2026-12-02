<?php
/**
 * gobp_pre_aprobar · Aprueba internamente un presupuesto 'pendiente_aprobacion' y lo
 * mueve a 'enviado' (ya visible/enviable al cliente). Requiere el permiso
 * gobp_presupuestos.aprobar — si el sistema de grupos no separa roles de
 * creación/aprobación, al menos queda registrado quién aprobó vía gob_audit y
 * en las columnas aprobado_por/aprobado_at del presupuesto.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.aprobar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];
if ($pre['estado'] !== 'pendiente_aprobacion') {
    return ['ok' => false, 'msg' => 'Solo se aprueban presupuestos pendientes de aprobación (estado actual: ' . $pre['estado'] . ').', 'type' => 'error'];
}

gobp_aprobacion_ensure_schema($pdo);
$userId = gob_current_user_id();

try {
    $pdo->prepare("UPDATE gob_presupuestos SET estado='enviado', aprobado_por=?, aprobado_at=" . gob_sql_now($pdo) . ", updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$userId, $id]);
    gob_audit('presupuestos', 'gob_presupuestos', $id, 'aprobar', 'estado', 'pendiente_aprobacion', 'enviado');
    gob_notify((int)($pre['created_by'] ?? 0) ?: $userId, 'exito',
        'Presupuesto aprobado: ' . $pre['numero'],
        gob_current_user_name() . ' aprobó el envío al cliente · PEC ' . gob_money($pre['pec']),
        'router.php?view=gobp_presupuesto_detalle&id=' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Presupuesto ' . $pre['numero'] . ' aprobado y marcado como enviado.', 'type' => 'success'];
