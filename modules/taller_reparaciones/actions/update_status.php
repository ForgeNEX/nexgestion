<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_kanban.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_notify.php';
require_once __DIR__ . '/../lib/settings.php';

if (!function_exists('tr_update_status_result')) {
    function tr_update_status_result(bool $ok, ?string $error, string $message = ''): array
    {
        if (!headers_sent()) {
            header('X-Task-Status-Ok: ' . ($ok ? '1' : '0'));
            if ($error !== null && $error !== '') {
                header('X-Task-Status-Error: ' . rawurlencode($error));
            }
        }
        return ['ok' => $ok, 'error' => $error, 'message' => $message];
    }
}

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? ''));
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;
$allowed = ['recibido','diagnostico','esperando_aprobacion','esperando_piezas','reparando','control_calidad','listo_entrega','entregado'];

if ($orderId <= 0 || !in_array($status, $allowed, true)) {
    return tr_update_status_result(false, 'Estado o orden inválidos.');
}

try {
    $currentStmt = $pdo->prepare('SELECT status FROM mod_tr_work_orders WHERE id = ? LIMIT 1');
    $currentStmt->execute([$orderId]);
    $currentStatus = (string) ($currentStmt->fetchColumn() ?: '');
    if ($currentStatus === '') {
        return tr_update_status_result(false, 'No se encontró la orden.');
    }
    if ($currentStatus === 'entregado') {
        return tr_update_status_result(false, 'Una orden entregada no admite cambios de estado.');
    }
    if ($currentStatus === $status) {
        return tr_update_status_result(true, null, 'La orden ya estaba en ese estado.');
    }

    $settings = tr_settings_get($pdo);
    $label = tr_status_label($settings, $status);
    $closedAt = $status === 'entregado' ? date('Y-m-d H:i:s') : null;
    $pdo->beginTransaction();
    $up = $pdo->prepare('UPDATE mod_tr_work_orders SET status = ?, closed_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?');
    $up->execute([$status, $closedAt, $orderId, $currentStatus]);
    if ($up->rowCount() < 1) {
        $pdo->rollBack();
        return tr_update_status_result(false, 'La orden cambió mientras se actualizaba. Recarga el kanban.');
    }

    $ev = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'status', ?, ?, 1, ?)");
    $ev->execute([$orderId, 'Estado actualizado', $label, $currentUserId]);
    $pdo->commit();

    try {
        if ($status === 'listo_entrega') {
            tr_notify_for_order($pdo, $orderId, 'vehicle_ready', ['status_label' => $label]);
        } else {
            tr_notify_for_order($pdo, $orderId, 'status_changed', ['status_label' => $label]);
        }
    } catch (Throwable $notifyError) {
        error_log('update_status notify taller_reparaciones: ' . $notifyError->getMessage());
    }

    return tr_update_status_result(true, null, 'Estado actualizado a ' . $label . '.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_status taller_reparaciones: ' . $e->getMessage());
    return tr_update_status_result(false, 'No se pudo actualizar el estado.');
}
