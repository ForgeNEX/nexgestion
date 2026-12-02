<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_facturacion.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FACTURACIÓN · cobrar un plazo del fraccionamiento.
 * POST id (plazo) + paid_at (opcional, hoy por defecto) + payment_method
 * (opcional: actualiza el método de la factura). Marca el plazo como pagado
 * y, si con él quedan todos cobrados, cs_fac_sync_installments deja la
 * factura como pagada (paid_at = fecha del último plazo).
 */
require_once __DIR__ . '/../includes/mod_facturacion.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT p.*, f.invoice_number, f.status AS fac_status, f.deleted_at AS fac_deleted, f.id AS fac_id
                     FROM cs_factura_pagos p JOIN cs_facturas f ON f.id = p.factura_id WHERE p.id = ?');
$st->execute([$id]);
$plazo = $st->fetch();
if (!$plazo || $plazo['fac_deleted'] !== null) return ['ok' => false, 'msg' => 'Plazo no encontrado.', 'type' => 'error'];
if ($plazo['fac_status'] === 'anulada') return ['ok' => false, 'msg' => 'La factura está anulada: no se pueden cobrar sus plazos.', 'type' => 'error'];
if ($plazo['status'] === 'pagado') return ['ok' => false, 'msg' => 'Este plazo ya está cobrado.', 'type' => 'error'];

$paidAt = trim((string)($_POST['paid_at'] ?? '')) ?: date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidAt) || !strtotime($paidAt)) {
    return ['ok' => false, 'msg' => 'Fecha de cobro no válida.', 'type' => 'error'];
}

$facId = (int)$plazo['fac_id'];
$pdo->prepare("UPDATE cs_factura_pagos SET status = 'pagado', paid_at = ? WHERE id = ?")->execute([$paidAt, $id]);
cs_audit('facturacion', $facId, 'cobrar_plazo', 'plazo ' . (int)$plazo['installment_number'],
    $plazo['status'], 'pagado (' . cs_money($plazo['amount']) . ')');

$method = (string)($_POST['payment_method'] ?? '');
if (isset(cs_payment_methods()[$method])) {
    $pdo->prepare("UPDATE cs_facturas SET payment_method = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$method, $facId]);
}

$saldada = cs_fac_sync_installments($pdo, $facId);
if ($saldada) {
    cs_notify(1, 'cobro', 'Factura saldada: ' . $plazo['invoice_number'],
        'Cobrado el último plazo (' . cs_money($plazo['amount']) . ').',
        'router.php?view=correduria_factura_detalle&id=' . $facId);
}

return ['ok' => true, 'id' => $facId, 'saldada' => $saldada,
        'msg' => 'Plazo ' . (int)$plazo['installment_number'] . ' cobrado (' . cs_money($plazo['amount']) . ').'
              . ($saldada ? ' Todos los plazos cobrados: la factura queda pagada.' : '')];
