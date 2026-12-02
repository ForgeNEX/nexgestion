<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_facturacion.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FACTURACIÓN · cambio de estado con transiciones validadas.
 * POST id + status:
 *   → pagada  (desde pendiente/vencida): exige payment_method + paid_at.
 *   → anulada (desde pendiente/vencida/fraccionada): exige cs_can('anular')
 *     y motivo; el motivo queda en notas y en la auditoría.
 * Las pagadas y anuladas son intocables. Las fraccionadas se cobran por
 * plazos (fac_installment_pay), nunca con «marcar pagada» directa.
 */
require_once __DIR__ . '/../includes/mod_facturacion.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$fac = cs_fetch('cs_facturas', $id);
if (!$fac) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];

$status = (string)($_POST['status'] ?? '');
if (!isset(cs_invoice_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

$cur      = (string)$fac['status'];
$labelCur = cs_invoice_statuses()[$cur]['label'] ?? $cur;
if ($cur === 'pagada')  return ['ok' => false, 'msg' => 'La factura ya está pagada: no admite cambios.', 'type' => 'error'];
if ($cur === 'anulada') return ['ok' => false, 'msg' => 'La factura está anulada: no admite cambios.', 'type' => 'error'];

if ($status === 'pagada') {
    if ($cur === 'fraccionada') {
        return ['ok' => false, 'msg' => 'La factura está fraccionada: cobra sus plazos uno a uno.', 'type' => 'error'];
    }
    $method = (string)($_POST['payment_method'] ?? '');
    if (!isset(cs_payment_methods()[$method])) {
        return ['ok' => false, 'msg' => 'Selecciona el método de pago del cobro.', 'type' => 'error'];
    }
    $paidAt = trim((string)($_POST['paid_at'] ?? '')) ?: date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidAt) || !strtotime($paidAt)) {
        return ['ok' => false, 'msg' => 'Fecha de cobro no válida.', 'type' => 'error'];
    }
    $after = ['status' => 'pagada', 'paid_at' => $paidAt, 'payment_method' => $method];
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($after)));
    $pdo->prepare("UPDATE cs_facturas SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($after), $id]);
    cs_audit_diff('facturacion', $id, $fac, $after, array_fill_keys(array_keys($after), true));
    cs_notify(1, 'cobro', 'Factura cobrada: ' . $fac['invoice_number'],
        ($fac['client_name_cache'] ?? '') . ' · ' . cs_money($fac['total']) . ' · ' . cs_payment_methods()[$method],
        'router.php?view=correduria_factura_detalle&id=' . $id);
    return ['ok' => true, 'id' => $id,
            'msg' => 'Factura ' . $fac['invoice_number'] . ' marcada como pagada (' . cs_money($fac['total']) . ').'];
}

if ($status === 'anulada') {
    if (!cs_can('anular')) return ['ok' => false, 'msg' => 'No tienes permiso para anular facturas.', 'type' => 'error'];
    $motivo = trim((string)($_POST['motivo'] ?? ''));
    if ($motivo === '') return ['ok' => false, 'msg' => 'Indica el motivo de la anulación.', 'type' => 'error'];

    $notes = trim((string)($fac['notes'] ?? ''));
    $notes = ($notes !== '' ? $notes . "\n" : '') . '[Anulada ' . date('d/m/Y') . '] ' . $motivo;
    $pdo->prepare("UPDATE cs_facturas SET status = 'anulada', notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$notes, $id]);
    cs_audit('facturacion', $id, 'cambiar_estado', 'status', $cur, 'anulada');
    cs_audit('facturacion', $id, 'anular', 'motivo', null, $motivo);
    cs_notify(1, 'factura', 'Factura anulada: ' . $fac['invoice_number'],
        ($fac['client_name_cache'] ?? '') . ' · ' . $motivo,
        'router.php?view=correduria_factura_detalle&id=' . $id);
    return ['ok' => true, 'id' => $id, 'msg' => 'Factura ' . $fac['invoice_number'] . ' anulada.'];
}

return ['ok' => false, 'msg' => 'Transición «' . $labelCur . ' → ' . cs_invoice_statuses()[$status]['label'] . '» no permitida.', 'type' => 'error'];
