<?php
/**
 * gobp_pre_enviar · Marca un presupuesto (borrador) como enviado al cliente y notifica
 * al creador. Solo se puede enviar desde borrador.
 *
 * Si el flujo de aprobación interna está activo (gobp_flujo_aprobacion_activo),
 * "Enviar" en realidad solicita aprobación: el presupuesto pasa a
 * 'pendiente_aprobacion' en vez de 'enviado', y hace falta gobp_pre_aprobar.php
 * (permiso gobp_presupuestos.aprobar) para completar el envío.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.enviar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];
if ($pre['estado'] !== 'borrador') {
    return ['ok' => false, 'msg' => 'Solo se envían presupuestos en borrador (estado actual: ' . $pre['estado'] . ').', 'type' => 'error'];
}

$flujoAprobacion = gobp_flujo_aprobacion_activo();
$nuevoEstado = $flujoAprobacion ? 'pendiente_aprobacion' : 'enviado';

try {
    $pdo->prepare("UPDATE gob_presupuestos SET estado=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")->execute([$nuevoEstado, $id]);
    gob_audit('presupuestos', 'gob_presupuestos', $id, 'estado', 'estado', 'borrador', $nuevoEstado);
    if ($flujoAprobacion) {
        gob_notify((int)($pre['created_by'] ?? 0) ?: gob_current_user_id(), 'info',
            'Presupuesto pendiente de aprobación: ' . $pre['numero'],
            gob_client_name((int)$pre['client_id']) . ' · PEC ' . gob_money($pre['pec']) . ' · a la espera de aprobación interna antes de enviarse al cliente',
            'router.php?view=gobp_presupuesto_detalle&id=' . $id);
    } else {
        gob_notify((int)($pre['created_by'] ?? 0) ?: gob_current_user_id(), 'info',
            'Presupuesto enviado: ' . $pre['numero'],
            gob_client_name((int)$pre['client_id']) . ' · PEC ' . gob_money($pre['pec']),
            'router.php?view=gobp_presupuesto_detalle&id=' . $id);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return $flujoAprobacion
    ? ['ok' => true, 'msg' => 'Presupuesto ' . $pre['numero'] . ' enviado a aprobación interna.', 'type' => 'success']
    : ['ok' => true, 'msg' => 'Presupuesto ' . $pre['numero'] . ' marcado como enviado.', 'type' => 'success'];
