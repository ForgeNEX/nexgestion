<?php
/**
 * gobf_fac_delete · Elimina una factura. Reglas:
 *  - las PAGADAS no se eliminan (rectifícalas: rastro contable);
 *  - si otra factura la rectifica, tampoco (romperíamos el enlace R-);
 *  - al eliminar se liberan sus enlaces: la certificación vuelve a 'emitida',
 *    se borran sus movimientos de tesorería y el coste imputado por ella
 *    (origen 'factura_prov') si lo hubiera.
 * Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$fac = $id > 0 ? gob_fetch('gob_facturas', $id) : null;
if (!$fac) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if ($fac['estado'] === 'pagada') {
    return ['ok' => false, 'msg' => 'Una factura pagada no se elimina: emite una rectificativa.', 'type' => 'error'];
}
$stR = $pdo->prepare('SELECT numero FROM gob_facturas WHERE rectifica_id = ? LIMIT 1');
$stR->execute([$id]);
if ($rect = $stR->fetchColumn()) {
    return ['ok' => false, 'msg' => 'La rectificativa ' . $rect . ' depende de esta factura: elimínala antes.', 'type' => 'error'];
}

try {
    $pdo->beginTransaction();
    // Liberar la certificación ligada (vuelve a estar pendiente de facturar)
    $pdo->prepare("UPDATE gob_certificaciones SET estado='emitida', factura_id=NULL WHERE factura_id=?")->execute([$id]);
    // Limpiar rastro financiero de la factura
    $pdo->prepare('DELETE FROM gob_tesoreria WHERE factura_id=?')->execute([$id]);
    gob_coste_delete_origen($pdo, 'factura_prov', (int)$id); // contrato de base (probe interno)
    $pdo->prepare('DELETE FROM gob_facturas WHERE id=?')->execute([$id]);
    $pdo->commit();
    gob_audit('finanzas', 'gob_facturas', $id, 'eliminar', 'numero', $fac['numero'], null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Factura ' . $fac['numero'] . ' eliminada.', 'type' => 'success'];
