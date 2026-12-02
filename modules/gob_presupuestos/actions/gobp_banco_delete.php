<?php
/** gobp_banco_delete · Elimina una partida del banco de precios. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_banco_precios.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$r  = $id > 0 ? gob_fetch('gob_precios', $id) : null;
if (!$r) return ['ok' => false, 'msg' => 'Partida no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_precios WHERE id=?')->execute([$id]);
    gob_audit('presupuestos', 'gob_precios', $id, 'eliminar', null, $r['codigo']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $r['codigo'] . ' eliminada.', 'type' => 'success'];
