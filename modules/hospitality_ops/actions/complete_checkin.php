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
    return ['ok' => false, 'error' => 'Estancia no válida para check-in.'];
}

$reservation = hos_fetch_reservation($pdo, $id);
if (!$reservation) {
    return ['ok' => false, 'error' => 'La estancia no existe.'];
}

if (!in_array((string) $reservation['status'], ['confirmed', 'in_progress'], true)) {
    return ['ok' => false, 'error' => 'La estancia no puede pasar a check-in desde su estado actual.'];
}

$property = hos_fetch_property($pdo, (int) ($reservation['property_id'] ?? 0));
try {
    $checkinAt = new DateTimeImmutable('now', new DateTimeZone((string) ($property['timezone'] ?? 'Europe/Madrid')));
} catch (Throwable $e) {
    $checkinAt = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
}
$accessAdvance = hos_advance_access_bundle_for_checkin($pdo, $id, $checkinAt);
if (($accessAdvance['ok'] ?? false) !== true) {
    return ['ok' => false, 'error' => 'No se confirma el check-in porque no se pudo adelantar el acceso TTLock: ' . (string) ($accessAdvance['error'] ?? 'requiere revisión.')];
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE res_reservations
        SET status = 'checked_in', stay_status = 'checked_in', actual_checkin_at = COALESCE(actual_checkin_at, ?), updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([$checkinAt->format('Y-m-d H:i:s'), $id]);

    $stmt = $pdo->prepare("
        UPDATE res_units
        SET status = 'occupied', clean_status = 'not_required', updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([(int) $reservation['unit_id']]);

    $pdo->commit();
    $access = hos_provision_access_bundle($pdo, $id, $checkinAt);
    $automation = hos_send_event_message_if_possible($pdo, $id, 'checkin_ready');
    $message = 'Check-in realizado correctamente.';
    if (($access['ok'] ?? false) !== true) {
        $message .= ' Atención: no se pudo confirmar el acceso TTLock: ' . (string) ($access['error'] ?? 'requiere revisión') . '.';
    }
    if (($automation['ok'] ?? false) === true && !empty($automation['message']) && !in_array((string) $automation['message'], ['Evento ya enviado previamente.', 'No hay plantilla activa para el evento.'], true)) {
        $message .= ' ' . (string) $automation['message'];
    }
    return ['ok' => true, 'message' => $message];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => 'No se pudo completar el check-in.'];
}
