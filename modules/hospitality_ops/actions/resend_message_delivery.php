<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$deliveryId = (int) ($_POST['delivery_id'] ?? 0);
if ($deliveryId <= 0) {
    return ['ok' => false, 'error' => 'Entrega no válida para reenvío.'];
}

return hos_delivery_resend($pdo, $deliveryId);
