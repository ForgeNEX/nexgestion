<?php
/**
 * tes_estado · Cambia el estado de un movimiento de tesorería
 * (previsto | realizado | vencido). Marcar REALIZADO fija la fecha real (hoy
 * si no la tenía); volver a previsto/vencido la limpia. Devuelve flash array.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_tesoreria.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$mov    = $id > 0 ? hue_fetch('hue_tesoreria', $id) : null;

if (!$mov) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];
if (!isset(hue_estados_tesoreria()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($mov['estado'] === $estado) {
    return ['ok' => true, 'msg' => 'El movimiento ya estaba en ese estado.', 'type' => 'info'];
}

$fReal = $estado === 'realizado' ? ($mov['fecha_real'] ?: date('Y-m-d')) : null;

try {
    $pdo->prepare('UPDATE hue_tesoreria SET estado=?, fecha_real=? WHERE id=?')->execute([$estado, $fReal, $id]);
    hue_audit('finanzas', 'hue_tesoreria', $id, 'estado', 'estado', $mov['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Movimiento marcado como ' . hue_estados_tesoreria()[$estado]['label'] . '.', 'type' => 'success'];
