<?php
/** gobp_pre_delete · Elimina un presupuesto y sus capítulos/partidas. Devuelve flash/JSON. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];

// Integridad: un presupuesto aceptado con obra es el baseline financiero de ésta
if ($pre['estado'] === 'aceptado' && !empty($pre['obra_id'])) {
    return ['ok' => false, 'msg' => 'No se puede eliminar: es el baseline de la obra ' . gob_obra_label((int)$pre['obra_id']) . '.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_presupuesto_partidas WHERE presupuesto_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_presupuesto_capitulos WHERE presupuesto_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_presupuestos WHERE id=?')->execute([$id]);
    gob_audit('presupuestos', 'gob_presupuestos', $id, 'eliminar', null, $pre['numero']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Presupuesto ' . $pre['numero'] . ' eliminado.', 'type' => 'success'];
