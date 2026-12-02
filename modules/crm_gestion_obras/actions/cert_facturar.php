<?php
/**
 * cert_facturar · Emite la factura parcial de una certificación:
 *  - crea go_facturas EMITIDA ligada (certificacion_id) con numeración
 *    go_next_number('FAC'), base = valor certificado e IVA por defecto de
 *    Ajustes (go_iva_def, 21 si no hay dato), vencimiento a 30 días;
 *  - marca la certificación 'facturada' y guarda factura_id;
 *  - registra el cobro PREVISTO en tesorería (integración financiera).
 * Si la certificación ya está facturada → error. Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$cert = $id > 0 ? go_fetch('go_certificaciones', $id) : null;
if (!$cert) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if ($cert['estado'] === 'facturada' || !empty($cert['factura_id'])) {
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' ya está facturada.', 'type' => 'error'];
}

$obra = go_fetch('go_obras', (int)$cert['obra_id']);
if (!$obra) return ['ok' => false, 'msg' => 'La obra de la certificación no existe.', 'type' => 'error'];

$base   = round((float)$cert['importe'], 2);
if ($base <= 0) return ['ok' => false, 'msg' => 'La certificación no tiene valor: nada que facturar.', 'type' => 'error'];
$ivaPct = (float)go_setting_get('go_iva_def', 21);
if ($ivaPct <= 0) $ivaPct = 21.0;
$iva    = round($base * $ivaPct / 100, 2);
$total  = round($base + $iva, 2);
$hoy    = date('Y-m-d');
$vence  = date('Y-m-d', strtotime('+30 days'));

try {
    $pdo->beginTransaction();

    $numero = go_next_number($pdo, 'FAC');
    $pdo->prepare("INSERT INTO go_facturas (numero, direccion, client_id, obra_id, certificacion_id, concepto, base, iva_pct, iva, total, forma_pago, estado, fecha, vencimiento)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$numero, 'emitida', (int)$obra['client_id'], (int)$obra['id'], $id,
                   'Certificación ' . $cert['numero'] . ' · ' . $cert['fase'] . ' (' . go_pct($cert['pct_completado'], 0) . ')',
                   $base, $ivaPct, $iva, $total, 'transferencia', 'emitida', $hoy, $vence]);
    $facId = (int)$pdo->lastInsertId();

    $pdo->prepare('UPDATE go_certificaciones SET estado=?, factura_id=? WHERE id=?')
        ->execute(['facturada', $facId, $id]);

    // Cobro previsto en tesorería ligado a la nueva factura
    $pdo->prepare("INSERT INTO go_tesoreria (tipo, concepto, importe, fecha_prevista, estado, obra_id, factura_id)
                   VALUES ('cobro', ?, ?, ?, 'previsto', ?, ?)")
        ->execute(['Cobro ' . $numero . ' · ' . $cert['numero'], $total, $vence, (int)$obra['id'], $facId]);

    $pdo->commit();

    go_audit('finanzas', 'go_certificaciones', $id, 'facturar', 'estado', 'emitida', 'facturada');
    go_audit('finanzas', 'go_facturas', $facId, 'crear', 'numero', null, $numero);
    go_notify(go_current_user_id(), 'factura', 'Factura ' . $numero . ' emitida',
        'Certificación ' . $cert['numero'] . ' de ' . $obra['numero'] . ' facturada por ' . go_money($total) . '.',
        'router.php?view=obras_facturas');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al emitir la factura: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Factura ' . $numero . ' emitida por ' . go_money($total) . ' (IVA ' . go_pct($ivaPct, 0) . ').', 'type' => 'success', 'factura_id' => $facId];
