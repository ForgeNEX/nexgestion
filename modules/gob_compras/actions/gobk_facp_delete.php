<?php
/** facp_delete · Elimina una factura de proveedor NO pagada. Las pagadas se
 *  bloquean: ya generaron movimiento de tesorería y, en su caso, coste real. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_facturas_proveedor.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];


// ── Degradación obligatoria: gob_facturas pertenece a gob_finanzas ───────────
// El botón va oculto en la vista; aquí se repite el probe server-side.
if (!gob_table_exists($pdo, 'gob_facturas')) {
    return ['ok' => false, 'type' => 'warning',
            'msg' => 'Las facturas de proveedor se registran en gob_facturas, tabla del módulo Control financiero (gob_finanzas), que no está instalado.'];
}

$id  = (int)($_POST['id'] ?? 0);
$fac = $id > 0 ? gob_fetch('gob_facturas', $id) : null;
if (!$fac || $fac['direccion'] !== 'recibida') return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if ($fac['estado'] === 'pagada') {
    return ['ok' => false, 'msg' => 'No se puede eliminar una factura pagada (tesorería y coste ya registrados).', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_facturas WHERE id = ?')->execute([$id]);
    gob_audit('compras', 'gob_facturas', $id, 'eliminar', 'numero', $fac['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Factura ' . $fac['numero'] . ' eliminada.', 'type' => 'success'];
