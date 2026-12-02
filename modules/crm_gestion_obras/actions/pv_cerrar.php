<?php
/**
 * CORECONS · CIERRE de una incidencia de postventa:
 *   1) estado → 'cerrada' + fecha_resolucion (se conserva si ya la fijó 'resuelta')
 *   2) entrada en el historial auditable con la nota de resolución
 *   3) notificación interna (go_notify) de que el cierre se comunicó al cliente
 *   4) interacción en el 360 del cliente (go_interacciones entity_type='cliente',
 *      tipo 'nota', título "Incidencia INC-… resuelta") — trazabilidad comercial.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$nota = trim((string)($_POST['nota'] ?? ''));
$in   = $id > 0 ? go_fetch('go_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
if ($in['estado'] === 'cerrada') return ['ok' => true, 'msg' => 'La incidencia ' . $in['numero'] . ' ya estaba cerrada.', 'type' => 'success'];

$uid        = go_current_user_id() ?: 1;
$resolucion = $in['fecha_resolucion'] ?: date('Y-m-d');
$obraLabel  = go_obra_label((int)$in['obra_id']);
$clienteId  = (int)($in['client_id'] ?? 0);

try {
    $pdo->beginTransaction();

    $pdo->prepare("UPDATE go_incidencias SET estado = 'cerrada', fecha_resolucion = ? WHERE id = ?")
        ->execute([$resolucion, $id]);

    $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, 'Incidencia cerrada y comunicada al cliente' . ($nota !== '' ? ': ' . $nota : ''), $uid]);

    // Interacción en el 360 del cliente (si la incidencia tiene cliente ligado)
    if ($clienteId > 0) {
        $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('cliente', ?, ?, 'nota', ?, ?, ?)")
            ->execute([
                $clienteId, $clienteId,
                'Incidencia ' . $in['numero'] . ' resuelta',
                'Postventa · ' . (string)$in['titulo'] . ($obraLabel !== '' ? ' · ' . $obraLabel : '')
                    . ' · resuelta el ' . go_date_es($resolucion) . ($nota !== '' ? '. ' . $nota : '.'),
                $uid,
            ]);
    }

    go_audit('postventa', 'go_incidencias', $id, 'cerrar', 'estado', $in['estado'], 'cerrada');
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al cerrar la incidencia: ' . $e->getMessage(), 'type' => 'error'];
}

// Notificación interna del cierre comunicado al cliente (fuera de la transacción)
$destino = (int)($in['responsable_id'] ?? 0) ?: $uid;
go_notify($destino, 'exito', 'Incidencia ' . $in['numero'] . ' cerrada',
    'Resolución comunicada al cliente ' . ($clienteId > 0 ? go_client_name($clienteId) : '') . ' · ' . (string)$in['titulo'],
    'router.php?view=obras_postventa_detalle&id=' . $id);

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' cerrada: cliente notificado y registrada en su 360°.', 'type' => 'success'];
