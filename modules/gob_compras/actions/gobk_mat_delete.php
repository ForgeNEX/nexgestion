<?php
/** mat_delete · Elimina un material del catálogo. Se BLOQUEA si tiene tarifas
 *  (bórralas antes en Tarifas); las líneas de pedido antiguas conservan su
 *  descripción y se desvinculan (material_id = NULL). */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_tarifas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$mat = $id > 0 ? gob_fetch('gob_materiales', $id) : null;
if (!$mat) return ['ok' => false, 'msg' => 'Material no encontrado.', 'type' => 'error'];

$st = $pdo->prepare('SELECT COUNT(*) FROM gob_tarifas WHERE material_id = ?');
$st->execute([$id]);
$nTar = (int)$st->fetchColumn();
if ($nTar > 0) {
    return ['ok' => false, 'msg' => "No se puede eliminar: tiene $nTar tarifa(s) vigente(s). Elimínalas primero.", 'type' => 'error'];
}

try {
    $pdo->prepare('UPDATE gob_pedido_lineas SET material_id = NULL WHERE material_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_materiales WHERE id = ?')->execute([$id]);
    gob_audit('compras', 'gob_materiales', $id, 'eliminar', 'codigo', $mat['codigo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Material eliminado del catálogo.', 'type' => 'success'];
