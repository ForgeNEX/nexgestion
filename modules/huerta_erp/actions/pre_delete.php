<?php
/** pre_delete · Elimina un presupuesto y sus capítulos/partidas. Devuelve flash/JSON. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_presupuestos.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? hue_fetch('hue_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];

// Integridad: un presupuesto aceptado con obra es el baseline financiero de ésta
if ($pre['estado'] === 'aceptado' && !empty($pre['obra_id'])) {
    return ['ok' => false, 'msg' => 'No se puede eliminar: es el baseline de la obra ' . hue_obra_label((int)$pre['obra_id']) . '.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM hue_presupuesto_partidas WHERE presupuesto_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_presupuesto_capitulos WHERE presupuesto_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_presupuestos WHERE id=?')->execute([$id]);
    hue_audit('presupuestos', 'hue_presupuestos', $id, 'eliminar', null, $pre['numero']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Presupuesto ' . $pre['numero'] . ' eliminado.', 'type' => 'success'];
