<?php
/** NEX Obras · gob_rrhh · Eliminar un fichaje y su coste imputado a la obra. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_fichajes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Fichaje no indicado.', 'type' => 'error'];

try {
    gob_coste_delete_origen($pdo, 'fichaje', $id); // degrada sin error si Obras falta
    $pdo->prepare("DELETE FROM gob_fichajes WHERE id = ?")->execute([$id]);
    gob_audit('rrhh', 'gob_fichajes', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Fichaje eliminado.', 'type' => 'success'];
