<?php
/** tarifa_delete · Elimina una tarifa material×proveedor y su historial. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_tarifas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$tar = $id > 0 ? gob_fetch('gob_tarifas', $id) : null;
if (!$tar) return ['ok' => false, 'msg' => 'Tarifa no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_tarifa_historial WHERE tarifa_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_tarifas WHERE id = ?')->execute([$id]);
    gob_audit('compras', 'gob_tarifas', $id, 'eliminar', 'precio', $tar['precio'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarifa eliminada (el motor dejará de usarla).', 'type' => 'success'];
