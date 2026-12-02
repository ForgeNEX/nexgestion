<?php

require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar', 'gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/vehicle_components.php';

gt_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$findingId = (int) ($_POST['finding_id'] ?? 0);
$componentKey = strtolower(trim((string) ($_POST['component_key'] ?? '')));
$severity = strtolower(trim((string) ($_POST['severity'] ?? 'medium')));
$status = strtolower(trim((string) ($_POST['status'] ?? 'open')));
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;

// La zona se valida contra el tipo del vehículo de la orden (moto, bici, tractor…).
// Una incidencia antigua puede conservar su zona aunque ya no exista en ese tipo.
$vehicleTipo = $orderId > 0 ? gt_vehicle_tipo_de_orden($pdo, $orderId) : 'turismo';
$zonaValida = $componentKey !== '' && gt_vehicle_component_key_is_valid($componentKey, $vehicleTipo);
if (!$zonaValida && $findingId > 0 && $componentKey !== '') {
    $prevZone = $pdo->prepare('SELECT component_key FROM mod_gt_work_order_findings WHERE id = ? AND work_order_id = ?');
    $prevZone->execute([$findingId, $orderId]);
    $zonaValida = (string) $prevZone->fetchColumn() === $componentKey;
}
if ($orderId <= 0 || !$zonaValida) {
    return ['ok' => false, 'error' => 'La orden o la zona técnica no son válidas para este tipo de vehículo.'];
}
if (!array_key_exists($severity, gt_vehicle_finding_severity_options())) {
    return ['ok' => false, 'error' => 'La severidad seleccionada no es válida.'];
}
if (!array_key_exists($status, gt_vehicle_finding_status_options())) {
    return ['ok' => false, 'error' => 'El estado seleccionado no es válido.'];
}
if ($title === '' || mb_strlen($title, 'UTF-8') > 180) {
    return ['ok' => false, 'error' => 'El título es obligatorio y no puede superar 180 caracteres.'];
}
if (mb_strlen($description, 'UTF-8') > 10000) {
    return ['ok' => false, 'error' => 'La descripción no puede superar 10.000 caracteres.'];
}

try {
    $orderStmt = $pdo->prepare('SELECT id, status FROM mod_gt_work_orders WHERE id = ? LIMIT 1');
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'error' => 'No se encontró la orden.'];
    }
    if ((string) ($order['status'] ?? '') === 'entregado') {
        return ['ok' => false, 'error' => 'Una orden entregada no admite cambios en sus incidencias.'];
    }

    $isResolved = in_array($status, ['resolved', 'not_reproducible'], true);
    $resolvedByUserId = $isResolved ? $currentUserId : null;
    $resolvedAt = $isResolved ? date('Y-m-d H:i:s') : null;
    $descriptionValue = $description !== '' ? $description : null;

    if ($findingId > 0) {
        $existsStmt = $pdo->prepare('SELECT id FROM mod_gt_work_order_findings WHERE id = ? AND work_order_id = ? LIMIT 1');
        $existsStmt->execute([$findingId, $orderId]);
        if (!$existsStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'No se encontró la incidencia de esta orden.'];
        }

        $stmt = $pdo->prepare('UPDATE mod_gt_work_order_findings SET component_key = ?, severity = ?, status = ?, title = ?, description = ?, resolved_by_user_id = ?, resolved_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND work_order_id = ?');
        $stmt->execute([$componentKey, $severity, $status, $title, $descriptionValue, $resolvedByUserId, $resolvedAt, $findingId, $orderId]);
        return ['ok' => true, 'message' => 'Incidencia técnica actualizada.'];
    }

    $stmt = $pdo->prepare('INSERT INTO mod_gt_work_order_findings (work_order_id, component_key, severity, status, title, description, created_by_user_id, resolved_by_user_id, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$orderId, $componentKey, $severity, $status, $title, $descriptionValue, $currentUserId, $resolvedByUserId, $resolvedAt]);
    return ['ok' => true, 'message' => 'Incidencia técnica guardada.'];
} catch (Throwable $e) {
    error_log('save_finding gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la incidencia técnica.'];
}
