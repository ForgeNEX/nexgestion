<?php
/**
 * FLOTA · Acción vehiculo_estado — cambio rápido de estado del ciclo de vida.
 * Valida que el estado destino existe y está activo, guarda, registra
 * historial tipo 'estado' (con NOMBRES, no ids) y aplica la regla de
 * fecha_venta: entra en 'vendido' → fecha_venta=hoy si vacía; sale de
 * 'vendido' → fecha_venta=NULL salvo que exista operación de venta activa.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id       = (int)($_POST['id'] ?? 0);
$estadoId = (int)($_POST['estado_id'] ?? 0);

$vehiculo = $id ? fl_vehiculo($id) : null;
if (!$vehiculo) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El vehículo no existe o fue eliminado.']);
}
$nuevo = fl_estado($estadoId);
if (!$nuevo || (int)$nuevo['activo'] !== 1) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El estado seleccionado no existe o está inactivo.']);
}
$anterior = fl_estado((int)$vehiculo['estado_id']);
if ($estadoId === (int)$vehiculo['estado_id']) {
    return fl_action_respond(['ok' => true, 'msg' => 'El vehículo ya está en el estado ' . $nuevo['nombre'] . '.']);
}

// Regla fecha_venta según clave del estado.
$hoy        = fl_today();
$fechaVenta = $vehiculo['fecha_venta'] ?: null;
if (($nuevo['clave'] ?? '') === 'vendido') {
    if (empty($fechaVenta)) $fechaVenta = $hoy;
} elseif (($anterior['clave'] ?? '') === 'vendido' && !empty($fechaVenta)) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM fl_operaciones WHERE vehiculo_id = ? AND tipo = 'venta' AND estado = 'activa'");
    $st->execute([$id]);
    if (!(int)$st->fetchColumn()) $fechaVenta = null;
}

$pdo->prepare('UPDATE fl_vehiculos SET estado_id = ?, fecha_venta = ?, updated_at = ? WHERE id = ?')
    ->execute([$estadoId, $fechaVenta, fl_now(), $id]);

fl_historial_log($id, 'estado', 'Estado', $anterior['nombre'] ?? null, $nuevo['nombre']);

return fl_action_respond(['ok' => true, 'msg' => 'Estado cambiado a ' . $nuevo['nombre'] . '.']);
