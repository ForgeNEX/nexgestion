<?php
/**
 * gobf_fac_rectificar · Emite la factura RECTIFICATIVA de una factura:
 *  - crea una factura R-<numero> con los importes en NEGATIVO (base/iva/total),
 *    misma dirección/cliente-proveedor/obra, ligada por rectifica_id;
 *  - la original pasa a estado 'rectificada' (definitivo);
 *  - anula la previsión de tesorería pendiente de la original (previsto/vencido):
 *    ese cobro/pago ya no va a producirse. Los movimientos REALIZADOS no se
 *    tocan (rastro contable real).
 * Una factura solo se rectifica una vez. Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$fac = $id > 0 ? gob_fetch('gob_facturas', $id) : null;
if (!$fac) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if ($fac['estado'] === 'rectificada') {
    return ['ok' => false, 'msg' => 'La factura ' . $fac['numero'] . ' ya está rectificada.', 'type' => 'error'];
}
if (!empty($fac['rectifica_id'])) {
    return ['ok' => false, 'msg' => 'Una rectificativa no se rectifica: emite una factura nueva.', 'type' => 'error'];
}
$st = $pdo->prepare('SELECT numero FROM gob_facturas WHERE rectifica_id = ? LIMIT 1');
$st->execute([$id]);
if ($ya = $st->fetchColumn()) {
    return ['ok' => false, 'msg' => 'Ya existe la rectificativa ' . $ya . ' de esta factura.', 'type' => 'error'];
}

$numeroR = 'R-' . $fac['numero'];
$hoy     = date('Y-m-d');

try {
    $pdo->beginTransaction();

    $pdo->prepare("INSERT INTO gob_facturas (numero, direccion, client_id, proveedor_id, obra_id, concepto,
                       base, iva_pct, iva, total, forma_pago, condicion_pago, estado, fecha, rectifica_id)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'emitida',?,?)")
        ->execute([
            $numeroR, $fac['direccion'], $fac['client_id'] ?: null, $fac['proveedor_id'] ?: null, $fac['obra_id'] ?: null,
            'Rectificativa de ' . $fac['numero'] . ($fac['concepto'] ? ' · ' . $fac['concepto'] : ''),
            -round((float)$fac['base'], 2), (float)$fac['iva_pct'],
            -round((float)$fac['iva'], 2), -round((float)$fac['total'], 2),
            $fac['forma_pago'], $fac['condicion_pago'] ?: null, $hoy, $id,
        ]);
    $rid = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE gob_facturas SET estado='rectificada' WHERE id=?")->execute([$id]);

    // La previsión de cobro/pago de la original queda sin efecto
    $pdo->prepare("DELETE FROM gob_tesoreria WHERE factura_id=? AND estado IN ('previsto','vencido')")->execute([$id]);

    $pdo->commit();

    gob_audit('finanzas', 'gob_facturas', $id, 'rectificar', 'estado', $fac['estado'], 'rectificada');
    gob_audit('finanzas', 'gob_facturas', $rid, 'crear', 'numero', null, $numeroR);
    gob_notify(gob_current_user_id(), 'factura', 'Rectificativa ' . $numeroR,
        'Emitida rectificativa por ' . gob_money(-(float)$fac['total']) . ' sobre ' . $fac['numero'] . '.',
        'router.php?view=gobf_facturas&dir=' . $fac['direccion']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al rectificar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Rectificativa ' . $numeroR . ' emitida (' . gob_money(-(float)$fac['total']) . '); ' . $fac['numero'] . ' marcada como rectificada.', 'type' => 'success', 'id' => $rid];
