<?php
/**
 * FLOTA · Acción operacion_save — vincula un cliente al vehículo como
 * reserva o venta directa (Sección 5). Crea SIEMPRE una fila nueva en
 * fl_operaciones (histórico completo, nunca se sobrescribe), denormaliza
 * cliente_id/operacion_id en fl_vehiculos, aplica el cambio de estado
 * automático (reserva → 'reservado' · venta → 'vendido' + fecha_venta) y
 * registra historial tipo 'cliente' y tipo 'estado'.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$vehiculoId   = (int)($_POST['vehiculo_id'] ?? 0);
$tipo         = strtolower(trim((string)($_POST['tipo'] ?? '')));
$clienteId    = (int)($_POST['cliente_id'] ?? 0);
$importeSenal = fl_dec($_POST['importe_senal'] ?? '');
$precioFinal  = fl_dec($_POST['precio_final'] ?? '');
$fecha        = trim((string)($_POST['fecha'] ?? ''));
$notas        = trim((string)($_POST['notas'] ?? ''));

// ── Validaciones ─────────────────────────────────────────────────────────────
$vehiculo = $vehiculoId ? fl_vehiculo($vehiculoId) : null;
if (!$vehiculo) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El vehículo no existe o fue eliminado.']);
}
if (!isset(fl_tipos_operacion()[$tipo])) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Tipo de operación no válido (debe ser reserva o venta).']);
}
$st = $pdo->prepare("SELECT id, tipo FROM fl_operaciones WHERE vehiculo_id = ? AND estado = 'activa' ORDER BY id DESC LIMIT 1");
$st->execute([$vehiculoId]);
$opActiva = $st->fetch(PDO::FETCH_ASSOC);
if ($opActiva) {
    $tipoActiva = fl_tipos_operacion()[$opActiva['tipo']]['label'] ?? $opActiva['tipo'];
    return fl_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => 'El vehículo ya tiene una operación activa (' . $tipoActiva . ' #' . (int)$opActiva['id'] . '). Cancélala o conviértela antes de crear otra.',
    ]);
}
$cliente = $clienteId ? fl_fetch('clients', $clienteId) : null;
if (!$cliente) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El cliente seleccionado no existe. Búscalo de nuevo o créalo desde el panel.']);
}
if ($tipo === 'reserva' && (!$importeSenal || $importeSenal <= 0)) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El importe de señal es obligatorio y debe ser mayor que 0 para reservar.']);
}
if ($tipo === 'venta' && (!$precioFinal || $precioFinal <= 0)) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El precio final es obligatorio y debe ser mayor que 0 para registrar la venta.']);
}
// Fecha de la operación: ISO YYYY-MM-DD; por defecto hoy.
if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || strtotime($fecha . ' 00:00:00') === false) {
    $fecha = fl_today();
}

// Estado destino según la regla de negocio.
$claveDestino  = $tipo === 'reserva' ? 'reservado' : 'vendido';
$estadoDestino = fl_estado_by_clave($claveDestino);
if (!$estadoDestino) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No existe el estado de sistema «' . $claveDestino . '». Revisa la configuración de estados.']);
}

// ── Efectos (transacción) ────────────────────────────────────────────────────
$ahora   = fl_now();
$usuario = fl_current_user_name();
try {
    $pdo->beginTransaction();

    $st = $pdo->prepare('INSERT INTO fl_operaciones
            (vehiculo_id, cliente_id, tipo, estado, importe_senal, precio_final, fecha, notas, created_at, created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?)');
    $st->execute([
        $vehiculoId, $clienteId, $tipo, 'activa',
        $tipo === 'reserva' ? $importeSenal : null,
        $tipo === 'venta' ? $precioFinal : null,
        $fecha, $notas !== '' ? $notas : null, $ahora, $usuario,
    ]);
    $operacionId = (int)$pdo->lastInsertId();

    $fechaVenta = $tipo === 'venta' ? $fecha : ($vehiculo['fecha_venta'] ?: null);
    $pdo->prepare('UPDATE fl_vehiculos SET cliente_id = ?, operacion_id = ?, estado_id = ?, fecha_venta = ?, updated_at = ? WHERE id = ?')
        ->execute([$clienteId, $operacionId, (int)$estadoDestino['id'], $fechaVenta, $ahora, $vehiculoId]);

    // Historial: cambio de estado (nombres, no ids) + vínculo de cliente.
    $estadoAnterior = fl_estado((int)$vehiculo['estado_id']);
    if ((int)$vehiculo['estado_id'] !== (int)$estadoDestino['id']) {
        fl_historial_log($vehiculoId, 'estado', 'Estado', $estadoAnterior['nombre'] ?? null, $estadoDestino['nombre']);
    }
    $clienteAnterior = !empty($vehiculo['cliente_id']) ? fl_client_name((int)$vehiculo['cliente_id']) : null;
    $tipoLabel = fl_tipos_operacion()[$tipo]['label'];
    fl_historial_log($vehiculoId, 'cliente', 'Cliente vinculado', $clienteAnterior, (string)$cliente['name'] . ' (' . $tipoLabel . ')');

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[flota operacion_save] ' . $e->getMessage());
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo guardar la operación: ' . $e->getMessage()]);
}

$msg = $tipo === 'reserva'
    ? 'Vehículo reservado para ' . $cliente['name'] . ' (señal ' . fl_money($importeSenal) . ').'
    : 'Venta registrada a ' . $cliente['name'] . ' por ' . fl_money($precioFinal) . '.';
return fl_action_respond(['ok' => true, 'msg' => $msg, 'operacion_id' => $operacionId]);
