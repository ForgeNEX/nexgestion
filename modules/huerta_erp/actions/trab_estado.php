<?php
/** Grupo Huerta · Cambio de estado de un trabajador (activo/baja/inactivo). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_trabajadores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
if ($id <= 0) return ['ok' => false, 'msg' => 'Trabajador no indicado.', 'type' => 'error'];
if (!isset(hue_estados_trabajador()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $prev = (string)($pdo->query("SELECT estado FROM hue_trabajadores WHERE id = " . $id)->fetchColumn() ?: '');
    $pdo->prepare("UPDATE hue_trabajadores SET estado = ? WHERE id = ?")->execute([$estado, $id]);
    hue_audit('rrhh', 'hue_trabajadores', $id, 'estado', 'estado', $prev, $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a ' . hue_estados_trabajador()[$estado]['label'] . '.', 'type' => 'success'];
