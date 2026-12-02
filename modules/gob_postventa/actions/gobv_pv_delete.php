<?php
/**
 * NEX Obras · gob_postventa · Eliminación de una incidencia de POSTVENTA y su historial de
 * acciones (gob_incidencia_acciones). Solo ámbito 'postventa'.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_postventa_action_bootstrap(__FILE__, ['gobv_postventa.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$in = $id > 0 ? gob_fetch('gob_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') {
    return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_incidencia_acciones WHERE incidencia_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_incidencias WHERE id = ?')->execute([$id]);
    gob_audit('postventa', 'gob_incidencias', $id, 'eliminar', 'numero', $in['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar la incidencia: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' eliminada con su historial.', 'type' => 'success'];
