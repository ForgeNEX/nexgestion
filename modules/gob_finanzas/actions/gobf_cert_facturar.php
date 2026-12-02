<?php
/**
 * gobf_cert_facturar · Emite la factura parcial de una certificación:
 *  - crea gob_facturas EMITIDA ligada (certificacion_id) con numeración
 *    gob_next_number('FAC'), base = valor certificado e IVA por defecto de
 *    Ajustes (gob_iva_def, 21 si no hay dato), vencimiento a 30 días;
 *  - marca la certificación 'facturada' y guarda factura_id;
 *  - registra el cobro PREVISTO en tesorería (integración financiera).
 * Si la certificación ya está facturada → error. Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

gobf_ensure_schema($pdo);

$id   = (int)($_POST['id'] ?? 0);
$cert = $id > 0 ? gob_fetch('gob_certificaciones', $id) : null;
if (!$cert) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if ($cert['estado'] === 'facturada' || !empty($cert['factura_id'])) {
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' ya está facturada.', 'type' => 'error'];
}
// Doble aprobación interna obligatoria antes de generar la factura asociada.
if ($cert['estado'] !== 'aprobada') {
    $n = gobf_cert_aprobaciones_count($pdo, $id);
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' requiere ' . GOBF_CERT_APROBACIONES_REQUERIDAS
        . ' aprobaciones antes de facturar (tiene ' . $n . ').', 'type' => 'error'];
}

$obra = gob_fetch('gob_obras', (int)$cert['obra_id']);
if (!$obra) return ['ok' => false, 'msg' => 'La obra de la certificación no existe.', 'type' => 'error'];

$base   = round((float)$cert['importe'], 2);
if ($base <= 0) return ['ok' => false, 'msg' => 'La certificación no tiene valor: nada que facturar.', 'type' => 'error'];
$ivaPct = (float)gob_setting_get('gob_iva_def', 21);
if ($ivaPct <= 0) $ivaPct = 21.0;
$iva    = round($base * $ivaPct / 100, 2);
$total  = round($base + $iva, 2);
$hoy    = date('Y-m-d');
$vence  = date('Y-m-d', strtotime('+30 days'));

try {
    $pdo->beginTransaction();

    $numero = gob_next_number($pdo, 'FAC');
    $pdo->prepare("INSERT INTO gob_facturas (numero, direccion, client_id, obra_id, certificacion_id, concepto, base, iva_pct, iva, total, forma_pago, estado, fecha, vencimiento)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$numero, 'emitida', (int)$obra['client_id'], (int)$obra['id'], $id,
                   'Certificación ' . $cert['numero'] . ' · ' . $cert['fase'] . ' (' . gob_pct($cert['pct_completado'], 0) . ')',
                   $base, $ivaPct, $iva, $total, 'transferencia', 'emitida', $hoy, $vence]);
    $facId = (int)$pdo->lastInsertId();

    $pdo->prepare('UPDATE gob_certificaciones SET estado=?, factura_id=? WHERE id=?')
        ->execute(['facturada', $facId, $id]);

    // Cobro previsto en tesorería ligado a la nueva factura
    $pdo->prepare("INSERT INTO gob_tesoreria (tipo, concepto, importe, fecha_prevista, estado, obra_id, factura_id)
                   VALUES ('cobro', ?, ?, ?, 'previsto', ?, ?)")
        ->execute(['Cobro ' . $numero . ' · ' . $cert['numero'], $total, $vence, (int)$obra['id'], $facId]);

    $pdo->commit();

    gob_audit('finanzas', 'gob_certificaciones', $id, 'facturar', 'estado', 'emitida', 'facturada');
    gob_audit('finanzas', 'gob_facturas', $facId, 'crear', 'numero', null, $numero);
    gob_notify(gob_current_user_id(), 'factura', 'Factura ' . $numero . ' emitida',
        'Certificación ' . $cert['numero'] . ' de ' . $obra['numero'] . ' facturada por ' . gob_money($total) . '.',
        'router.php?view=gobf_facturas');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al emitir la factura: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Factura ' . $numero . ' emitida por ' . gob_money($total) . ' (IVA ' . gob_pct($ivaPct, 0) . ').', 'type' => 'success', 'factura_id' => $facId];
