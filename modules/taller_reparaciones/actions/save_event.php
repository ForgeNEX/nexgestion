<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$isPublic = isset($_POST['is_public']) ? 1 : 0;
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;

if ($orderId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'Título y orden son obligatorios.'];
}

try {
    $stmt = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'note', ?, ?, ?, ?)");
    $stmt->execute([$orderId, $title, $description !== '' ? $description : null, $isPublic, $currentUserId]);
    return ['ok' => true, 'message' => 'Evento añadido a la orden.'];
} catch (Throwable $e) {
    error_log('save_event taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el evento.'];
}