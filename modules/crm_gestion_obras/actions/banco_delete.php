<?php
/** banco_delete · Elimina una partida del banco de precios. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_banco_precios.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$r  = $id > 0 ? go_fetch('go_precios', $id) : null;
if (!$r) return ['ok' => false, 'msg' => 'Partida no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM go_precios WHERE id=?')->execute([$id]);
    go_audit('presupuestos', 'go_precios', $id, 'eliminar', null, $r['codigo']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $r['codigo'] . ' eliminada.', 'type' => 'success'];
