<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_estancias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? ''));

if ($id <= 0 || !isset(hos_payment_link_status_options()[$status])) {
    return ['ok' => false, 'error' => 'Datos insuficientes para actualizar el enlace de pago.'];
}

try {
    $stmt = $pdo->prepare("UPDATE res_payment_links SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->execute([$status, $id]);
    return ['ok' => true, 'message' => 'Estado del enlace de pago actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar el enlace de pago.'];
}
