<?php
/** NEX Obras · gob_rrhh · Cambio de estado de un trabajador (activo/baja/inactivo). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajadores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
if ($id <= 0) return ['ok' => false, 'msg' => 'Trabajador no indicado.', 'type' => 'error'];
if (!isset(gobh_estados_trabajador()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $prev = (string)($pdo->query("SELECT estado FROM gob_trabajadores WHERE id = " . $id)->fetchColumn() ?: '');
    $pdo->prepare("UPDATE gob_trabajadores SET estado = ? WHERE id = ?")->execute([$estado, $id]);
    gob_audit('rrhh', 'gob_trabajadores', $id, 'estado', 'estado', $prev, $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a ' . gobh_estados_trabajador()[$estado]['label'] . '.', 'type' => 'success'];
