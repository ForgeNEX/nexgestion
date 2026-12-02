<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_facturacion.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FACTURACIÓN · fraccionar en plazos mensuales.
 * POST id + n_plazos (2-12) + first_due (fecha del primer plazo).
 * Reparte el total en n plazos con redondeo al céntimo y ajuste en el último;
 * vencimientos mensuales desde first_due (día del mes acotado al máximo del
 * mes destino). Solo si ningún plazo está cobrado: refraccionar una
 * fraccionada limpia sus plazos pendientes. La factura queda «fraccionada».
 */
require_once __DIR__ . '/../includes/mod_facturacion.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$fac = cs_fetch('cs_facturas', $id);
if (!$fac) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];

if (!in_array($fac['status'], ['pendiente', 'vencida', 'fraccionada'], true)) {
    $lbl = cs_invoice_statuses()[$fac['status']]['label'] ?? $fac['status'];
    return ['ok' => false, 'msg' => 'No se puede fraccionar una factura ' . strtolower($lbl) . '.', 'type' => 'error'];
}

$st = $pdo->prepare("SELECT COUNT(*) FROM cs_factura_pagos WHERE factura_id = ? AND status = 'pagado'");
$st->execute([$id]);
if ((int)$st->fetchColumn() > 0) {
    return ['ok' => false, 'msg' => 'Ya hay plazos cobrados: no se puede refraccionar esta factura.', 'type' => 'error'];
}

$n = (int)($_POST['n_plazos'] ?? 0);
if ($n < 2 || $n > 12) return ['ok' => false, 'msg' => 'El número de plazos debe estar entre 2 y 12.', 'type' => 'error'];

$firstDue = trim((string)($_POST['first_due'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $firstDue) || !strtotime($firstDue)) {
    return ['ok' => false, 'msg' => 'Indica la fecha del primer plazo.', 'type' => 'error'];
}

$total = round((float)$fac['total'], 2);
$cuota = round($total / $n, 2);
$last  = round($total - $cuota * ($n - 1), 2);
if ($cuota <= 0 || $last <= 0) {
    return ['ok' => false, 'msg' => 'El importe total es demasiado pequeño para ' . $n . ' plazos.', 'type' => 'error'];
}

// Vencimientos mensuales con día acotado (31-ene → 28/29-feb, no 2/3-mar)
$base = new DateTime($firstDue);
$day  = (int)$base->format('j');
$dueDates = [];
for ($i = 0; $i < $n; $i++) {
    $m = (clone $base)->modify('first day of this month')->modify("+{$i} months");
    $m->setDate((int)$m->format('Y'), (int)$m->format('n'), min($day, (int)$m->format('t')));
    $dueDates[] = $m->format('Y-m-d');
}

$today = date('Y-m-d');
$pdo->prepare('DELETE FROM cs_factura_pagos WHERE factura_id = ?')->execute([$id]);
$ins = $pdo->prepare('INSERT INTO cs_factura_pagos (factura_id, installment_number, amount, due_date, paid_at, status) VALUES (?,?,?,?,NULL,?)');
for ($i = 0; $i < $n; $i++) {
    $amount = $i === $n - 1 ? $last : $cuota;
    $ins->execute([$id, $i + 1, $amount, $dueDates[$i], $dueDates[$i] < $today ? 'vencido' : 'pendiente']);
}

if ($fac['status'] !== 'fraccionada') {
    $pdo->prepare("UPDATE cs_facturas SET status = 'fraccionada', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    cs_audit('facturacion', $id, 'cambiar_estado', 'status', $fac['status'], 'fraccionada');
} else {
    $pdo->prepare("UPDATE cs_facturas SET updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
}
cs_audit('facturacion', $id, 'fraccionar', 'plazos', null,
    $n . ' plazos de ' . cs_money($cuota) . ' (último ' . cs_money($last) . ') desde ' . cs_date_es($firstDue));

return ['ok' => true, 'id' => $id,
        'msg' => 'Factura ' . $fac['invoice_number'] . ' fraccionada en ' . $n . ' plazos mensuales de ' . cs_money($cuota) . '.'];
