<?php
/** NEX Obras · gob_rrhh · Eliminar una versión de documento del trabajador (gob_rrhh_documentos).
 *  Solo borra el registro/versión indicada; NO borra las demás versiones del historial. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajador_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Documento no indicado.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM gob_rrhh_documentos WHERE id = ?")->execute([$id]);
    gob_audit('rrhh', 'gob_rrhh_documentos', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento eliminado.', 'type' => 'success'];
