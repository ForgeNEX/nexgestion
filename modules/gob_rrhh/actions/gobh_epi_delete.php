<?php
/** NEX Obras · gob_rrhh · Eliminar un registro de entrega de EPI. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajador_detalle.editar', 'gobh_prl.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'EPI no indicado.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM gob_epis WHERE id = ?")->execute([$id]);
    gob_audit('rrhh', 'gob_epis', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'EPI eliminado.', 'type' => 'success'];
