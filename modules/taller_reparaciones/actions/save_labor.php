<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
$orderId = (int) ($_POST['work_order_id'] ?? 0);
$concept = trim((string) ($_POST['concept'] ?? ''));
$minutes = (int) ($_POST['minutes'] ?? 0);
$isPublic = isset($_POST['is_public']) ? 1 : 0;

if ($orderId <= 0 || $concept === '' || $minutes <= 0) {
    return ['ok' => false, 'error' => 'Concepto, minutos y orden son obligatorios.'];
}

try {
    $stmt = $pdo->prepare('INSERT INTO mod_tr_labor_entries (work_order_id, concept, minutes, hourly_rate, is_public) VALUES (?, ?, ?, 0, ?)');
    $stmt->execute([$orderId, $concept, $minutes, $isPublic]);
    return ['ok' => true, 'message' => 'Mano de obra agregada.'];
} catch (Throwable $e) {
    error_log('save_labor taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la mano de obra.'];
}
