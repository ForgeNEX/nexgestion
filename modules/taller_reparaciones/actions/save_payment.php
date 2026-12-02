<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

tr_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$paymentStatus = trim((string) ($_POST['payment_status'] ?? 'pending'));
$paymentMethod = trim((string) ($_POST['payment_method'] ?? ''));
$paymentDueAt = trim((string) ($_POST['payment_due_at'] ?? ''));
$paidAt = trim((string) ($_POST['paid_at'] ?? ''));
$paidAmount = (float) ($_POST['paid_amount'] ?? 0);
$paymentNotes = trim((string) ($_POST['payment_notes'] ?? ''));

$allowedStatuses = array_keys(tr_payment_status_options());
$allowedMethods = array_keys(tr_payment_method_options());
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

try {
    $stmt = $pdo->prepare('UPDATE mod_tr_work_orders SET payment_status = ?, payment_method = ?, payment_due_at = ?, paid_at = ?, paid_amount = ?, payment_notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $stmt->execute([
        $paymentStatus,
        $paymentMethod !== '' ? $paymentMethod : null,
        $paymentDueAt,
        $paidAt,
        $paidAmount,
        $paymentNotes !== '' ? $paymentNotes : null,
        $orderId,
    ]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró la orden para actualizar el cobro.'];
    }

    $statusLabel = tr_payment_status_options()[$paymentStatus] ?? 'Pendiente';
    $methodLabel = $paymentMethod !== '' ? (tr_payment_method_options()[$paymentMethod] ?? $paymentMethod) : 'Sin método';
    $desc = 'Estado: ' . $statusLabel . ' · Método: ' . $methodLabel;
    if ($paidAmount > 0) {
        $desc .= ' · Importe: ' . number_format($paidAmount, 2) . ' EUR';
    }

    try {
        $ev = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'payment', 'Estado de cobro actualizado', ?, 0, ?)");
        $ev->execute([$orderId, $desc, isset($current_user_id) ? (int) $current_user_id : null]);
    } catch (Throwable $e) {
    }

    return ['ok' => true, 'message' => 'Cobro actualizado.'];
} catch (Throwable $e) {
    error_log('save_payment taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el cobro.'];
}
