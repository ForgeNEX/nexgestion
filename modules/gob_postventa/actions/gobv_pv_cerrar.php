<?php
/**
 * NEX Obras · gob_postventa · CIERRE de una incidencia de postventa:
 *   1) estado → 'cerrada' + fecha_resolucion (se conserva si ya la fijó 'resuelta')
 *   2) entrada en el historial auditable con la nota de resolución
 *   3) notificación interna (gob_notify) de que el cierre se comunicó al cliente
 *   4) interacción en el 360 del cliente (gob_interacciones entity_type='cliente',
 *      tipo 'nota', título "Incidencia INC-… resuelta") — trazabilidad comercial.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_postventa_action_bootstrap(__FILE__, ['gobv_postventa_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$nota = trim((string)($_POST['nota'] ?? ''));
$in   = $id > 0 ? gob_fetch('gob_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
if ($in['estado'] === 'cerrada') return ['ok' => true, 'msg' => 'La incidencia ' . $in['numero'] . ' ya estaba cerrada.', 'type' => 'success'];

$uid        = gob_current_user_id() ?: 1;
$resolucion = $in['fecha_resolucion'] ?: date('Y-m-d');
$obraLabel  = gob_obra_label((int)$in['obra_id']);
$clienteId  = (int)($in['client_id'] ?? 0);

try {
    $pdo->beginTransaction();

    $pdo->prepare("UPDATE gob_incidencias SET estado = 'cerrada', fecha_resolucion = ? WHERE id = ?")
        ->execute([$resolucion, $id]);

    $pdo->prepare('INSERT INTO gob_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, 'Incidencia cerrada y comunicada al cliente' . ($nota !== '' ? ': ' . $nota : ''), $uid]);

    // Interacción en el 360 del cliente (si la incidencia tiene cliente ligado).
    // Probe: gob_interacciones es del módulo Clientes 360° (suggests) — sin él,
    // la incidencia se cierra igual y simplemente no queda traza comercial.
    if ($clienteId > 0 && gob_table_exists($pdo, 'gob_interacciones')) {
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('cliente', ?, ?, 'nota', ?, ?, ?)")
            ->execute([
                $clienteId, $clienteId,
                'Incidencia ' . $in['numero'] . ' resuelta',
                'Postventa · ' . (string)$in['titulo'] . ($obraLabel !== '' ? ' · ' . $obraLabel : '')
                    . ' · resuelta el ' . gob_date_es($resolucion) . ($nota !== '' ? '. ' . $nota : '.'),
                $uid,
            ]);
    }

    gob_audit('postventa', 'gob_incidencias', $id, 'cerrar', 'estado', $in['estado'], 'cerrada');
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al cerrar la incidencia: ' . $e->getMessage(), 'type' => 'error'];
}

// Notificación interna del cierre comunicado al cliente (fuera de la transacción)
$destino = (int)($in['responsable_id'] ?? 0) ?: $uid;
gob_notify($destino, 'exito', 'Incidencia ' . $in['numero'] . ' cerrada',
    'Resolución comunicada al cliente ' . ($clienteId > 0 ? gob_client_name($clienteId) : '') . ' · ' . (string)$in['titulo'],
    'router.php?view=gobv_postventa_detalle&id=' . $id);

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' cerrada: cliente notificado y registrada en su 360°.', 'type' => 'success'];
