<?php
/** mat_delete · Elimina un material del catálogo. Se BLOQUEA si tiene tarifas
 *  (bórralas antes en Tarifas); las líneas de pedido antiguas conservan su
 *  descripción y se desvinculan (material_id = NULL). */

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
$mat = $id > 0 ? go_fetch('go_materiales', $id) : null;
if (!$mat) return ['ok' => false, 'msg' => 'Material no encontrado.', 'type' => 'error'];

$st = $pdo->prepare('SELECT COUNT(*) FROM go_tarifas WHERE material_id = ?');
$st->execute([$id]);
$nTar = (int)$st->fetchColumn();
if ($nTar > 0) {
    return ['ok' => false, 'msg' => "No se puede eliminar: tiene $nTar tarifa(s) vigente(s). Elimínalas primero.", 'type' => 'error'];
}

try {
    $pdo->prepare('UPDATE go_pedido_lineas SET material_id = NULL WHERE material_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_materiales WHERE id = ?')->execute([$id]);
    go_audit('compras', 'go_materiales', $id, 'eliminar', 'codigo', $mat['codigo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Material eliminado del catálogo.', 'type' => 'success'];
