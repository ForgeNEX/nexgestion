<?php
/**
 * pre_enviar · Marca un presupuesto (borrador) como enviado al cliente y notifica
 * al creador. Solo se puede enviar desde borrador.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_presupuestos.enviar', 'hue_presupuesto_detalle.enviar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? hue_fetch('hue_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];
if ($pre['estado'] !== 'borrador') {
    return ['ok' => false, 'msg' => 'Solo se envían presupuestos en borrador (estado actual: ' . $pre['estado'] . ').', 'type' => 'error'];
}

try {
    $pdo->prepare("UPDATE hue_presupuestos SET estado='enviado', updated_at=" . hue_sql_now($pdo) . " WHERE id=?")->execute([$id]);
    hue_audit('presupuestos', 'hue_presupuestos', $id, 'estado', 'estado', 'borrador', 'enviado');
    hue_notify((int)($pre['created_by'] ?? 0) ?: hue_current_user_id(), 'info',
        'Presupuesto enviado: ' . $pre['numero'],
        hue_client_name((int)$pre['client_id']) . ' · PEC ' . hue_money($pre['pec']),
        'router.php?view=hue_presupuesto_detalle&id=' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Presupuesto ' . $pre['numero'] . ' marcado como enviado.', 'type' => 'success'];
