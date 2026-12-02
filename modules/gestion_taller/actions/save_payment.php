<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

gt_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$paymentStatus = trim((string) ($_POST['payment_status'] ?? 'pending'));
$paymentMethod = trim((string) ($_POST['payment_method'] ?? ''));
$paymentDueAt = trim((string) ($_POST['payment_due_at'] ?? ''));
$paidAt = trim((string) ($_POST['paid_at'] ?? ''));
$paidAmount = (float) ($_POST['paid_amount'] ?? 0);
$paymentNotes = trim((string) ($_POST['payment_notes'] ?? ''));

$allowedStatuses = array_keys(gt_payment_status_options());
$allowedMethods = array_keys(gt_payment_method_options());
if (!in_array($paymentStatus, $allowedStatuses, true)) {
    $paymentStatus = 'pending';
}
if ($paymentMethod !== '' && !in_array($paymentMethod, $allowedMethods, true)) {
    $paymentMethod = '';
}
if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'Orden inválida para cobro.'];
}

$normalizeDate = static function (string $value): ?string {
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $value = str_replace('T', ' ', $value);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
        $value .= ':00';
    }
    return $value;
};

$paymentDueAt = $normalizeDate($paymentDueAt);
$paidAt = $normalizeDate($paidAt);
if ($paymentStatus === 'paid' && $paidAt === null) {
    $paidAt = date('Y-m-d H:i:s');
}
if ($paymentStatus === 'pending') {
    $paidAt = null;
    if ($paidAmount <= 0) {
        $paidAmount = 0;
    }
}
if ($paymentStatus === 'waived') {
    $paidAmount = 0;
}
if ($paidAmount < 0) {
    $paidAmount = 0;
}

// Desde 1.7.0 los cobros se guardan uno a uno (mod_gt_cobros, pestaña Cobro de la
// orden). Esta acción conserva su contrato: recibe el importe TOTAL cobrado y registra
// la diferencia con lo ya cobrado como pago (o devolución); el resumen payment_* se recalcula.
require_once __DIR__ . '/../lib/cierre.php';
gtcie_ensure_schema($pdo);
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;
try {
    $exists = $pdo->prepare('SELECT id FROM mod_gt_work_orders WHERE id = ?');
    $exists->execute([$orderId]);
    if (!$exists->fetchColumn()) {
        return ['ok' => false, 'error' => 'No se encontró la orden para actualizar el cobro.'];
    }
    if ($paymentStatus === 'waived') {
        $r = gtcob_accion('cobro_sin_cobro', $pdo, ['work_order_id' => $orderId, 'sin_cobro' => '1', 'motivo' => $paymentNotes !== '' ? $paymentNotes : 'Sin cobro'], $currentUserId);
    } else {
        $actual = gtcob_resumen($pdo, $orderId);
        if ($actual['sin_cobro']) {
            gtcob_accion('cobro_sin_cobro', $pdo, ['work_order_id' => $orderId, 'sin_cobro' => '0'], $currentUserId);
            $actual = gtcob_resumen($pdo, $orderId);
        }
        $objetivo = $paymentStatus === 'paid' && $paidAmount <= 0 ? $actual['total'] : $paidAmount;
        $dif = round($objetivo - $actual['cobrado'], 2);
        $r = ['ok' => true, 'message' => 'Cobro sin cambios.'];
        if (abs($dif) >= 0.01) {
            $r = gtcob_registrar($pdo, $orderId, $dif > 0 ? 'pago' : 'devolucion', abs($dif), $paymentMethod, $paidAt, '', $paymentNotes, $currentUserId);
        }
    }
    if (!($r['ok'] ?? false)) {
        return $r;
    }
    $pdo->prepare('UPDATE mod_gt_work_orders SET payment_due_at = ?, payment_notes = COALESCE(?, payment_notes), updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$paymentDueAt, $paymentNotes !== '' ? $paymentNotes : null, $orderId]);
    return ['ok' => true, 'message' => 'Estado de cobro actualizado. ' . (string) ($r['message'] ?? '')];
} catch (Throwable $e) {
    error_log('save_payment gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el cobro.'];
}
