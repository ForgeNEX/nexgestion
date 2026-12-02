<?php
/**
 * FLOTA · Acción operacion_convertir — convierte una reserva activa en venta.
 * La reserva pasa a 'convertida' (+convertida_at, la fila se conserva) y se
 * crea una operación NUEVA tipo 'venta' activa con el mismo cliente (traza
 * en notas «Conversión de la reserva #N»). El vehículo pasa al estado de
 * sistema 'vendido' con fecha_venta=hoy y operacion_id apuntando a la venta.
 * precio_final: $_POST['precio_final'] si viene y es > 0; si no, el
 * precio_venta actual del vehículo. Historial 'operacion' + 'estado'.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id         = (int)($_POST['id'] ?? 0);
$vehiculoId = (int)($_POST['vehiculo_id'] ?? 0);

$operacion = $id ? fl_fetch('fl_operaciones', $id) : null;
if (!$operacion) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La operación no existe.']);
}
if ($operacion['tipo'] !== 'reserva' || $operacion['estado'] !== 'activa') {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Solo se puede convertir en venta una reserva activa.']);
}
if ($vehiculoId && $vehiculoId !== (int)$operacion['vehiculo_id']) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La operación no corresponde a este vehículo.']);
}
$vehiculoId = (int)$operacion['vehiculo_id'];
$vehiculo   = fl_vehiculo($vehiculoId);
if (!$vehiculo) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El vehículo no existe o fue eliminado.']);
}

// Precio final: POST si viene y > 0; si no, el precio_venta actual del vehículo.
$precioFinal = fl_dec($_POST['precio_final'] ?? '');
if (!$precioFinal || $precioFinal <= 0) $precioFinal = (float)$vehiculo['precio_venta'];
if ($precioFinal <= 0) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No hay precio final válido: indica un precio o fija el precio de venta del vehículo.']);
}

$estadoVendido = fl_estado_by_clave('vendido');
if (!$estadoVendido) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No existe el estado de sistema «vendido». Revisa la configuración de estados.']);
}

$hoy     = fl_today();
$ahora   = fl_now();
$usuario = fl_current_user_name();
$clienteNombre = fl_client_name((int)$operacion['cliente_id']);

try {
    $pdo->beginTransaction();

    // 1) La reserva queda 'convertida' (traza, nunca se borra ni sobrescribe el vínculo).
    $pdo->prepare("UPDATE fl_operaciones SET estado = 'convertida', convertida_at = ? WHERE id = ?")
        ->execute([$ahora, $id]);

    // 2) Operación NUEVA tipo venta con el mismo cliente.
    $st = $pdo->prepare('INSERT INTO fl_operaciones
            (vehiculo_id, cliente_id, tipo, estado, importe_senal, precio_final, fecha, notas, created_at, created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?)');
    $st->execute([
        $vehiculoId, (int)$operacion['cliente_id'], 'venta', 'activa',
        null, $precioFinal, $hoy, 'Conversión de la reserva #' . $id, $ahora, $usuario,
    ]);
    $ventaId = (int)$pdo->lastInsertId();

    // 3) Vehículo → vendido, fecha_venta=hoy, vínculo vigente a la venta nueva.
    $pdo->prepare('UPDATE fl_vehiculos SET estado_id = ?, cliente_id = ?, operacion_id = ?, fecha_venta = ?, updated_at = ? WHERE id = ?')
        ->execute([(int)$estadoVendido['id'], (int)$operacion['cliente_id'], $ventaId, $hoy, $ahora, $vehiculoId]);

    // 4) Historial.
    fl_historial_log(
        $vehiculoId, 'operacion', 'Reserva convertida en venta',
        'Reserva #' . $id . ' · ' . $clienteNombre,
        'Venta #' . $ventaId . ' · ' . fl_money($precioFinal)
    );
    $estadoAnterior = fl_estado((int)$vehiculo['estado_id']);
    if ((int)$vehiculo['estado_id'] !== (int)$estadoVendido['id']) {
        fl_historial_log($vehiculoId, 'estado', 'Estado', $estadoAnterior['nombre'] ?? null, $estadoVendido['nombre']);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[flota operacion_convertir] ' . $e->getMessage());
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo convertir la reserva: ' . $e->getMessage()]);
}

return fl_action_respond([
    'ok' => true,
    'msg' => 'Reserva convertida en venta a ' . $clienteNombre . ' por ' . fl_money($precioFinal) . '.',
    'operacion_id' => $ventaId,
]);
