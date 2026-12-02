<?php
/**
 * FLOTA · Acción operacion_cancelar — cancela la reserva/venta activa de un
 * vehículo. La operación pasa a 'cancelada' (con motivo y cancelada_at, la
 * fila NUNCA se borra: histórico completo), el vehículo vuelve al estado de
 * sistema 'disponible' con cliente_id/operacion_id a NULL (y fecha_venta NULL
 * si la operación era una venta). Historial tipo 'operacion' + tipo 'estado'.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
// La vista envía el motivo como 'motivo' y también como 'motivo_cancelacion'.
$motivo = trim((string)($_POST['motivo'] ?? ''));
if ($motivo === '') $motivo = trim((string)($_POST['motivo_cancelacion'] ?? ''));

$operacion = $id ? fl_fetch('fl_operaciones', $id) : null;
if (!$operacion) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La operación no existe.']);
}
if ($operacion['estado'] !== 'activa') {
    $estadoLabel = fl_estados_operacion()[$operacion['estado']]['label'] ?? $operacion['estado'];
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Solo se pueden cancelar operaciones activas (esta está «' . $estadoLabel . '»).']);
}

$vehiculoId = (int)$operacion['vehiculo_id'];
$vehiculo   = fl_vehiculo($vehiculoId, true); // el histórico se cancela aunque el vehículo esté borrado
$esVenta    = $operacion['tipo'] === 'venta';
$tipoLabel  = fl_tipos_operacion()[$operacion['tipo']]['label'] ?? $operacion['tipo'];

$estadoDisponible = fl_estado_by_clave('disponible');
if (!$estadoDisponible) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No existe el estado de sistema «disponible». Revisa la configuración de estados.']);
}

$ahora = fl_now();
try {
    $pdo->beginTransaction();

    $pdo->prepare("UPDATE fl_operaciones SET estado = 'cancelada', motivo_cancelacion = ?, cancelada_at = ? WHERE id = ?")
        ->execute([$motivo !== '' ? $motivo : null, $ahora, $id]);

    if ($vehiculo) {
        $fechaVenta = $esVenta ? null : ($vehiculo['fecha_venta'] ?: null);
        $pdo->prepare('UPDATE fl_vehiculos SET estado_id = ?, cliente_id = NULL, operacion_id = NULL, fecha_venta = ?, updated_at = ? WHERE id = ?')
            ->execute([(int)$estadoDisponible['id'], $fechaVenta, $ahora, $vehiculoId]);

        fl_historial_log(
            $vehiculoId, 'operacion', $tipoLabel . ' cancelada',
            'Cliente: ' . fl_client_name((int)$operacion['cliente_id']),
            $motivo !== '' ? 'Motivo: ' . $motivo : 'Sin motivo indicado'
        );
        $estadoAnterior = fl_estado((int)$vehiculo['estado_id']);
        if ((int)$vehiculo['estado_id'] !== (int)$estadoDisponible['id']) {
            fl_historial_log($vehiculoId, 'estado', 'Estado', $estadoAnterior['nombre'] ?? null, $estadoDisponible['nombre']);
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[flota operacion_cancelar] ' . $e->getMessage());
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo cancelar la operación: ' . $e->getMessage()]);
}

return fl_action_respond(['ok' => true, 'msg' => $tipoLabel . ' cancelada. El vehículo vuelve a estar disponible.']);
