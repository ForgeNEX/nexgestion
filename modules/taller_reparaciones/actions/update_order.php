<?php

require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_activos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/settings.php';

tr_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$orderType = strtolower(trim((string) ($_POST['order_type'] ?? 'reparacion')));
$breakdownReason = trim((string) ($_POST['breakdown_reason'] ?? ''));
$generalNotes = trim((string) ($_POST['general_notes'] ?? ''));
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$priority = strtolower(trim((string) ($_POST['priority'] ?? 'media')));
$promisedDeliveryRaw = trim((string) ($_POST['promised_delivery_at'] ?? ''));
$currentUserId = (int) ($GLOBALS['current_user_id'] ?? 0);

$orderTypeOptions = tr_order_type_options();
$priorityOptions = tr_priority_options();
if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'La orden no es válida.'];
}
if (!array_key_exists($orderType, $orderTypeOptions)) {
    return ['ok' => false, 'error' => 'El tipo de orden seleccionado no es válido.'];
}
if ($breakdownReason === '') {
    return ['ok' => false, 'error' => 'El motivo de avería es obligatorio.'];
}
if (!array_key_exists($priority, $priorityOptions)) {
    return ['ok' => false, 'error' => 'La prioridad seleccionada no es válida.'];
}

$promisedDeliveryAt = null;
if ($promisedDeliveryRaw !== '') {
    $parsedDelivery = null;
    foreach (['!Y-m-d\\TH:i', '!Y-m-d H:i:s', '!Y-m-d H:i'] as $format) {
        $candidate = DateTimeImmutable::createFromFormat($format, $promisedDeliveryRaw);
        $dateErrors = DateTimeImmutable::getLastErrors();
        $hasDateErrors = is_array($dateErrors)
            && ((int) ($dateErrors['warning_count'] ?? 0) > 0 || (int) ($dateErrors['error_count'] ?? 0) > 0);
        if ($candidate instanceof DateTimeImmutable && !$hasDateErrors) {
            $parsedDelivery = $candidate;
            break;
        }
    }
    if (!$parsedDelivery) {
        return ['ok' => false, 'error' => 'La fecha de entrega prometida no es válida.'];
    }
    $promisedDeliveryAt = $parsedDelivery->format('Y-m-d H:i:s');
}

try {
    $orderStmt = $pdo->prepare('SELECT id, status, order_type, breakdown_reason, general_notes, assigned_user_id, priority, promised_delivery_at FROM mod_tr_work_orders WHERE id = ? LIMIT 1');
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($order)) {
        return ['ok' => false, 'error' => 'No se encontró la orden.'];
    }
    if ((string) ($order['status'] ?? '') === 'entregado') {
        return ['ok' => false, 'error' => 'Una orden entregada no admite cambios.'];
    }

    if ($assignedUserId > 0) {
        $userStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND (status IS NULL OR LOWER(TRIM(status)) <> 'inactivo') LIMIT 1");
        $userStmt->execute([$assignedUserId]);
        if (!$userStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable seleccionado no está disponible.'];
        }
    }

    $previousDelivery = trim((string) ($order['promised_delivery_at'] ?? ''));
    $newDelivery = $promisedDeliveryAt ?? '';
    $previousNotes = trim((string) ($order['general_notes'] ?? ''));
    $changes = [];
    if ((string) ($order['order_type'] ?? '') !== $orderType) {
        $changes[] = 'Tipo: ' . (string) ($orderTypeOptions[$orderType] ?? $orderType);
    }
    if (trim((string) ($order['breakdown_reason'] ?? '')) !== $breakdownReason) {
        $changes[] = 'Motivo de avería actualizado';
    }
    if ($previousNotes !== $generalNotes) {
        $changes[] = $generalNotes !== '' ? 'Notas actualizadas' : 'Notas eliminadas';
    }
    if ((int) ($order['assigned_user_id'] ?? 0) !== $assignedUserId) {
        $changes[] = $assignedUserId > 0 ? 'Responsable actualizado' : 'Orden sin responsable';
    }
    if ((string) ($order['priority'] ?? 'media') !== $priority) {
        $changes[] = 'Prioridad: ' . (string) ($priorityOptions[$priority] ?? $priority);
    }
    if ($previousDelivery !== $newDelivery) {
        $changes[] = $promisedDeliveryAt !== null ? 'Entrega: ' . $promisedDeliveryAt : 'Entrega sin compromiso';
    }
    if ($changes === []) {
        return ['ok' => true, 'message' => 'La orden ya estaba actualizada.'];
    }

    $pdo->beginTransaction();
    $update = $pdo->prepare('UPDATE mod_tr_work_orders SET order_type = ?, breakdown_reason = ?, general_notes = ?, assigned_user_id = ?, priority = ?, promised_delivery_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status <> ?');
    $update->execute([
        $orderType,
        $breakdownReason,
        $generalNotes !== '' ? $generalNotes : null,
        $assignedUserId > 0 ? $assignedUserId : null,
        $priority,
        $promisedDeliveryAt,
        $orderId,
        'entregado',
    ]);
    if ($update->rowCount() < 1) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'La orden cambió mientras se actualizaba. Recarga e inténtalo de nuevo.'];
    }
    $event = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'order_edit', 'Orden actualizada', ?, 0, ?)");
    $event->execute([$orderId, implode(' · ', $changes), $currentUserId]);
    $pdo->commit();

    if ($assignedUserId > 0 && $assignedUserId !== (int) ($order['assigned_user_id'] ?? 0) && function_exists('core_notify')) {
        try {
            core_notify(
                $assignedUserId,
                'Orden de taller #' . $orderId . ' actualizada y asignada con prioridad ' . mb_strtolower((string) ($priorityOptions[$priority] ?? $priority), 'UTF-8') . '.',
                in_array($priority, ['alta', 'urgente'], true) ? 'warning' : 'info',
                'router.php?view=tr_orden&id=' . $orderId,
                [
                    'module' => 'taller_reparaciones',
                    'entity_type' => 'work_order',
                    'entity_id' => $orderId,
                    'priority' => $priority,
                ]
            );
        } catch (Throwable $notifyError) {
            error_log('update_order notify taller_reparaciones: ' . $notifyError->getMessage());
        }
    }

    return ['ok' => true, 'message' => 'Orden actualizada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_order taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la orden.'];
}
