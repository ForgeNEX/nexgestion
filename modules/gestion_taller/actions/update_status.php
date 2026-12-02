<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_kanban.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_notify.php';
require_once __DIR__ . '/../lib/settings.php';

if (!function_exists('gt_update_status_result')) {
    function gt_update_status_result(bool $ok, ?string $error, string $message = ''): array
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
    return gt_update_status_result(false, 'Estado o orden inválidos.');
}

try {
    $currentStmt = $pdo->prepare('SELECT status FROM mod_gt_work_orders WHERE id = ? LIMIT 1');
    $currentStmt->execute([$orderId]);
    $currentStatus = (string) ($currentStmt->fetchColumn() ?: '');
    if ($currentStatus === '') {
        return gt_update_status_result(false, 'No se encontró la orden.');
    }
    if ($currentStatus === 'entregado') {
        return gt_update_status_result(false, 'Una orden entregada no admite cambios de estado.');
    }
    if ($currentStatus === $status) {
        return gt_update_status_result(true, null, 'La orden ya estaba en ese estado.');
    }

    // Reglas de «Orden de trabajo y flujo operativo»: solo si esa sección existe y
    // el taller activó «Aplicar las reglas en todo el taller». Si no, nada cambia.
    $gtotHook = __DIR__ . '/../lib/orden_flujo.php';
    if (is_file($gtotHook)) {
        require_once $gtotHook;
    }
    if (function_exists('gtot_validar_estado_externo')) {
        $gtotCheck = gtot_validar_estado_externo($pdo, $orderId, $status);
        if (!$gtotCheck['ok']) {
            return gt_update_status_result(false, (string) $gtotCheck['error']);
        }
    }

    $settings = gt_settings_get($pdo);
    $label = gt_status_label($settings, $status);
    $closedAt = $status === 'entregado' ? date('Y-m-d H:i:s') : null;
    $pdo->beginTransaction();
    $up = $pdo->prepare('UPDATE mod_gt_work_orders SET status = ?, closed_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?');
    $up->execute([$status, $closedAt, $orderId, $currentStatus]);
    if ($up->rowCount() < 1) {
        $pdo->rollBack();
        return gt_update_status_result(false, 'La orden cambió mientras se actualizaba. Recarga el kanban.');
    }

    $ev = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'status', ?, ?, 1, ?)");
    $ev->execute([$orderId, 'Estado actualizado', $label, $currentUserId]);
    $pdo->commit();
    if (function_exists('gtot_tras_estado_externo')) {
        gtot_tras_estado_externo($pdo, $orderId, $currentUserId);
    }

    try {
        if ($status === 'listo_entrega') {
            gt_notify_for_order($pdo, $orderId, 'vehicle_ready', ['status_label' => $label]);
        } else {
            gt_notify_for_order($pdo, $orderId, 'status_changed', ['status_label' => $label]);
        }
    } catch (Throwable $notifyError) {
        error_log('update_status notify gestion_taller: ' . $notifyError->getMessage());
    }

    return gt_update_status_result(true, null, 'Estado actualizado a ' . $label . '.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_status gestion_taller: ' . $e->getMessage());
    return gt_update_status_result(false, 'No se pudo actualizar el estado.');
}
