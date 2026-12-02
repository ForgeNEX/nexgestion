<?php
/** Grupo Huerta · Eliminar un registro de entrega de EPI. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_trabajador_detalle.editar', 'hue_prl.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'EPI no indicado.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM hue_epis WHERE id = ?")->execute([$id]);
    hue_audit('rrhh', 'hue_epis', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'EPI eliminado.', 'type' => 'success'];
