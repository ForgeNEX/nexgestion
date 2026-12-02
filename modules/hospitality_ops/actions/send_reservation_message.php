<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$reservationId = (int) ($_POST['reservation_id'] ?? 0);
$templateId = (int) ($_POST['template_id'] ?? 0);

if ($reservationId <= 0 || $templateId <= 0) {
    return ['ok' => false, 'error' => 'Reserva y plantilla son obligatorias para el envío.'];
}

return hos_send_reservation_message_now($pdo, $reservationId, $templateId);
