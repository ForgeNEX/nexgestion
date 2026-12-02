<?php
/** CORECONS · Cambio de estado de un trabajador (activo/baja/inactivo). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_trabajadores.editar'], ['POST']);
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
if (!isset(go_estados_trabajador()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $prev = (string)($pdo->query("SELECT estado FROM go_trabajadores WHERE id = " . $id)->fetchColumn() ?: '');
    $pdo->prepare("UPDATE go_trabajadores SET estado = ? WHERE id = ?")->execute([$estado, $id]);
    go_audit('rrhh', 'go_trabajadores', $id, 'estado', 'estado', $prev, $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a ' . go_estados_trabajador()[$estado]['label'] . '.', 'type' => 'success'];
