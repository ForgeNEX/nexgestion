<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_estancias.ver_codigo_acceso'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$reservationId = (int) ($_POST['reservation_id'] ?? 0);
$templateId = (int) ($_POST['template_id'] ?? 0);
if ($reservationId <= 0 || $templateId <= 0) {
    return ['ok' => false, 'error' => 'La reserva y la plantilla de acceso son obligatorias.'];
}

$reservation = hos_fetch_reservation($pdo, $reservationId);
if (!$reservation || (int) ($reservation['property_id'] ?? 0) !== hos_primary_property_id($pdo)) {
    return ['ok' => false, 'error' => 'La reserva indicada no pertenece al alojamiento activo.'];
}
$template = hos_fetch_message_template($pdo, $templateId);
if (!$template || (int) ($template['is_active'] ?? 0) !== 1 || !in_array((int) ($template['property_id'] ?? 0), [0, (int) $reservation['property_id']], true)) {
    return ['ok' => false, 'error' => 'La plantilla de acceso indicada no está disponible para este alojamiento.'];
}

return hos_send_reservation_message_now($pdo, $reservationId, $templateId);
