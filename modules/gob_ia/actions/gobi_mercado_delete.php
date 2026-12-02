<?php
/**
 * gobi_mercado_delete · Elimina un registro del radar de mercado.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$r   = gob_fetch('gob_mercado', $id);
if (!$r) return ['ok' => false, 'msg' => 'El registro no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_mercado WHERE id = ?')->execute([$id]);
    gob_audit('ia', 'gob_mercado', $id, 'eliminar', null, $r['zona'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Registro «' . $r['zona'] . '» eliminado del radar.', 'type' => 'success'];
