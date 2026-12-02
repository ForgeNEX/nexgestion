<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_comunicaciones.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$reservationId = (int) ($_GET['reservation_id'] ?? 0);
$templateId = (int) ($_GET['template_id'] ?? 0);

if ($reservationId <= 0 || $templateId <= 0) {
    return ['ok' => false, 'error' => 'Reserva y plantilla son obligatorias para la preview.'];
}

return hos_preview_reservation_message($pdo, $reservationId, $templateId);
