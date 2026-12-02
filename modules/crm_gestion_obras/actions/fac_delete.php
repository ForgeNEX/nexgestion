<?php
/**
 * fac_delete · Elimina una factura. Reglas:
 *  - las PAGADAS no se eliminan (rectifícalas: rastro contable);
 *  - si otra factura la rectifica, tampoco (romperíamos el enlace R-);
 *  - al eliminar se liberan sus enlaces: la certificación vuelve a 'emitida',
 *    se borran sus movimientos de tesorería y el coste imputado por ella
 *    (origen 'factura_prov') si lo hubiera.
 * Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_facturas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$fac = $id > 0 ? go_fetch('go_facturas', $id) : null;
if (!$fac) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if ($fac['estado'] === 'pagada') {
    return ['ok' => false, 'msg' => 'Una factura pagada no se elimina: emite una rectificativa.', 'type' => 'error'];
}
$stR = $pdo->prepare('SELECT numero FROM go_facturas WHERE rectifica_id = ? LIMIT 1');
$stR->execute([$id]);
if ($rect = $stR->fetchColumn()) {
    return ['ok' => false, 'msg' => 'La rectificativa ' . $rect . ' depende de esta factura: elimínala antes.', 'type' => 'error'];
}

try {
    $pdo->beginTransaction();
    // Liberar la certificación ligada (vuelve a estar pendiente de facturar)
    $pdo->prepare("UPDATE go_certificaciones SET estado='emitida', factura_id=NULL WHERE factura_id=?")->execute([$id]);
    // Limpiar rastro financiero de la factura
    $pdo->prepare('DELETE FROM go_tesoreria WHERE factura_id=?')->execute([$id]);
    $pdo->prepare("DELETE FROM go_costes WHERE origen='factura_prov' AND origen_id=?")->execute([$id]);
    $pdo->prepare('DELETE FROM go_facturas WHERE id=?')->execute([$id]);
    $pdo->commit();
    go_audit('finanzas', 'go_facturas', $id, 'eliminar', 'numero', $fac['numero'], null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Factura ' . $fac['numero'] . ' eliminada.', 'type' => 'success'];
