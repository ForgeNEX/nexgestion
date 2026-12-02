<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/settings.php';

gt_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$priority = strtolower(trim((string) ($_POST['priority'] ?? 'media')));
$promisedDeliveryRaw = trim((string) ($_POST['promised_delivery_at'] ?? ''));
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;

if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'La orden no es válida.'];
}
if (!array_key_exists($priority, gt_priority_options())) {
    return ['ok' => false, 'error' => 'La prioridad seleccionada no es válida.'];
}

$promisedDeliveryAt = null;
if ($promisedDeliveryRaw !== '') {
    // Formato del datepicker (Y-m-d\TH:i) y también con segundos, con espacio o d/m/Y H:i (lo que teclea el usuario).
    require_once __DIR__ . '/../lib/panel_indicadores.php';
    $parsedDelivery = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $promisedDeliveryRaw);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if ($parsedDelivery && !(is_array($dateErrors) && ((int) ($dateErrors['warning_count'] ?? 0) > 0 || (int) ($dateErrors['error_count'] ?? 0) > 0))) {
        $promisedDeliveryAt = $parsedDelivery->format('Y-m-d H:i:s');
    } elseif (preg_match('#^(\d{4}-\d{2}-\d{2}|\d{1,2}/\d{1,2}/\d{4})([ T]\d{1,2}:\d{2}(:\d{2})?)?$#', $promisedDeliveryRaw) && ($deliveryTs = gt_panel_fecha_ts($promisedDeliveryRaw)) !== null) {
        $promisedDeliveryAt = date('Y-m-d H:i:s', $deliveryTs);
    } else {
        return ['ok' => false, 'error' => 'La fecha de entrega prometida no es válida.'];
    }
}

try {
    $orderStmt = $pdo->prepare('SELECT id, status, public_code, assigned_user_id, promised_delivery_at, priority FROM mod_gt_work_orders WHERE id = ? LIMIT 1');
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'error' => 'No se encontró la orden.'];
    }
    if ((string) ($order['status'] ?? '') === 'entregado') {
        return ['ok' => false, 'error' => 'Una orden entregada no admite cambios de planificación.'];
    }

    if ($assignedUserId > 0) {
        $userStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND (status IS NULL OR LOWER(TRIM(status)) <> 'inactivo') LIMIT 1");
        $userStmt->execute([$assignedUserId]);
        if (!$userStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable seleccionado no está disponible.'];
        }
    }

    $previousAssignedUserId = (int) ($order['assigned_user_id'] ?? 0);
    $previousPriority = (string) ($order['priority'] ?? 'media');
    $previousDelivery = trim((string) ($order['promised_delivery_at'] ?? ''));
    $changes = [];
    if ($previousAssignedUserId !== $assignedUserId) {
        $changes[] = $assignedUserId > 0 ? 'Responsable actualizado' : 'Orden sin responsable';
    }
    if ($previousPriority !== $priority) {
        $changes[] = 'Prioridad: ' . gt_priority_label($priority);
    }
    if ($previousDelivery !== (string) ($promisedDeliveryAt ?? '')) {
        $changes[] = $promisedDeliveryAt !== null ? 'Entrega: ' . $promisedDeliveryAt : 'Entrega sin compromiso';
    }
    if ($changes === []) {
        return ['ok' => true, 'message' => 'La planificación ya estaba actualizada.'];
    }

    $pdo->beginTransaction();
    $update = $pdo->prepare('UPDATE mod_gt_work_orders SET assigned_user_id = ?, promised_delivery_at = ?, priority = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status <> ?');
    $update->execute([
        $assignedUserId > 0 ? $assignedUserId : null,
        $promisedDeliveryAt,
        $priority,
        $orderId,
        'entregado',
    ]);
    if ($update->rowCount() < 1) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'La orden cambió mientras se actualizaba. Recarga la ficha e inténtalo de nuevo.'];
    }
    $event = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'planning', 'Planificación actualizada', ?, 0, ?)");
    $event->execute([$orderId, implode(' · ', $changes), $currentUserId]);
    $pdo->commit();

    if ($assignedUserId > 0 && $assignedUserId !== $previousAssignedUserId && function_exists('core_notify')) {
        try {
            core_notify(
                $assignedUserId,
                'Orden de taller #' . $orderId . ' asignada con prioridad ' . mb_strtolower(gt_priority_label($priority), 'UTF-8') . '.',
                in_array($priority, ['alta', 'urgente'], true) ? 'warning' : 'info',
                'router.php?view=gt_orden&id=' . $orderId,
                [
                    'module' => 'gestion_taller',
                    'entity_type' => 'work_order',
                    'entity_id' => $orderId,
                    'priority' => $priority,
                ]
            );
        } catch (Throwable $notifyError) {
            error_log('update_planning notify gestion_taller: ' . $notifyError->getMessage());
        }
    }

    return ['ok' => true, 'message' => 'Planificación actualizada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_planning gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la planificación.'];
}
