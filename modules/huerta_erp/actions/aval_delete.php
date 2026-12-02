<?php
/**
 * aval_delete · Elimina un aval o fianza. Devuelve flash array.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_tesoreria.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$aval = $id > 0 ? hue_fetch('hue_avales', $id) : null;
if (!$aval) return ['ok' => false, 'msg' => 'Aval no encontrado.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM hue_avales WHERE id=?')->execute([$id]);
    hue_audit('finanzas', 'hue_avales', $id, 'eliminar', 'concepto', $aval['concepto'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Aval «' . $aval['concepto'] . '» eliminado.', 'type' => 'success'];
