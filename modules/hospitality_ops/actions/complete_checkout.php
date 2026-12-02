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
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Estancia no válida para check-out.'];
}

$reservation = hos_fetch_reservation($pdo, $id);
if (!$reservation) {
    return ['ok' => false, 'error' => 'La estancia no existe.'];
}

if (!in_array((string) $reservation['status'], ['in_progress', 'checked_in'], true)) {
    return ['ok' => false, 'error' => 'La estancia no puede pasar a check-out desde su estado actual.'];
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE res_reservations
        SET status = 'checked_out', stay_status = 'checked_out', updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([$id]);

    $stmt = $pdo->prepare("
        UPDATE res_units
        SET status = 'pending_cleaning', clean_status = 'pending', updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([(int) $reservation['unit_id']]);

    $pdo->commit();
    $access = hos_revoke_access_bundle($pdo, $id);
    $message = 'Check-out realizado correctamente.';
    if (($access['ok'] ?? false) !== true) {
        $message .= ' Atención: ' . (string) ($access['error'] ?? 'el acceso remoto requiere revisión.') . '.';
    }
    return ['ok' => true, 'message' => $message, 'access' => $access];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => 'No se pudo completar el check-out.'];
}
