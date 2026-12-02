<?php
/**
 * gobf_aval_delete · Elimina un aval o fianza. Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_tesoreria.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$aval = $id > 0 ? gob_fetch('gob_avales', $id) : null;
if (!$aval) return ['ok' => false, 'msg' => 'Aval no encontrado.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_avales WHERE id=?')->execute([$id]);
    gob_audit('finanzas', 'gob_avales', $id, 'eliminar', 'concepto', $aval['concepto'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Aval «' . $aval['concepto'] . '» eliminado.', 'type' => 'success'];
