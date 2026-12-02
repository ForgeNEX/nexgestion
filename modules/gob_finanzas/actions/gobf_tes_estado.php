<?php
/**
 * gobf_tes_estado · Cambia el estado de un movimiento de tesorería
 * (previsto | realizado | vencido). Marcar REALIZADO fija la fecha real (hoy
 * si no la tenía); volver a previsto/vencido la limpia. Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_tesoreria.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$mov    = $id > 0 ? gob_fetch('gob_tesoreria', $id) : null;

if (!$mov) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];
if (!isset(gobf_estados_tesoreria()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($mov['estado'] === $estado) {
    return ['ok' => true, 'msg' => 'El movimiento ya estaba en ese estado.', 'type' => 'info'];
}

$fReal = $estado === 'realizado' ? ($mov['fecha_real'] ?: date('Y-m-d')) : null;

try {
    $pdo->prepare('UPDATE gob_tesoreria SET estado=?, fecha_real=? WHERE id=?')->execute([$estado, $fReal, $id]);
    gob_audit('finanzas', 'gob_tesoreria', $id, 'estado', 'estado', $mov['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Movimiento marcado como ' . gobf_estados_tesoreria()[$estado]['label'] . '.', 'type' => 'success'];
