<?php
/** tarifa_delete · Elimina una tarifa material×proveedor y su historial. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_tarifas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$tar = $id > 0 ? go_fetch('go_tarifas', $id) : null;
if (!$tar) return ['ok' => false, 'msg' => 'Tarifa no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM go_tarifa_historial WHERE tarifa_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_tarifas WHERE id = ?')->execute([$id]);
    go_audit('compras', 'go_tarifas', $id, 'eliminar', 'precio', $tar['precio'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarifa eliminada (el motor dejará de usarla).', 'type' => 'success'];
