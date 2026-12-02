<?php
/** NEX Obras · gob_rrhh · Eliminar una ausencia. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_ausencias.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Ausencia no indicada.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM gob_ausencias WHERE id = ?")->execute([$id]);
    gob_audit('rrhh', 'gob_ausencias', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Ausencia eliminada.', 'type' => 'success'];
