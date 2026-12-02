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
$propertyId = hos_primary_property_id($pdo);
$unitId = (int) ($_POST['unit_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$companionClientIds = is_array($_POST['companion_client_ids'] ?? null) ? $_POST['companion_client_ids'] : [];
$checkinDate = trim((string) ($_POST['checkin_date'] ?? ''));
$checkoutDate = trim((string) ($_POST['checkout_date'] ?? ''));
$arrivalTime = trim((string) ($_POST['arrival_time_expected'] ?? '08:00'));
$departureTime = trim((string) ($_POST['departure_time_expected'] ?? '19:00'));
$status = (string) ($_POST['status'] ?? 'confirmed');
$nightlyRate = (float) ($_POST['nightly_rate'] ?? 0);
$formData = [
    'unit_id' => $unitId,
    'client_id' => $clientId,
    'companion_client_ids' => $companionClientIds,
    'checkin_date' => $checkinDate,
    'checkout_date' => $checkoutDate,
    'arrival_time_expected' => $arrivalTime,
    'departure_time_expected' => $departureTime,
    'status' => $status,
    'nightly_rate' => $nightlyRate > 0 ? (string) $nightlyRate : '',
];
$isHtmx = strtolower(trim((string) ($_SERVER['HTTP_HX_REQUEST'] ?? ''))) === 'true';
$respond = static function (array $response, bool $reopenForm = false) use ($id, $formData, $isHtmx): array {
    if ($reopenForm && $id > 0) {
        $response['reopen_edit'] = $id;
        $response['form_data'] = $formData;
    }
    $targetUrl = 'admin.php?view=hospitality_ops_estancias' . ($reopenForm && $id > 0 ? '&open_edit=' . $id : '');
    if ($isHtmx) {
        if (!headers_sent()) {
            header('HX-Push-Url: ' . $targetUrl);
        }
        return $response;
    }
    if (!headers_sent()) {
        $_SESSION['hospitality_ops_reservation_result'] = $response;
        header('Location: ' . $targetUrl, true, 303);
        exit;
    }
    return $response;
};

if ($id <= 0 || $propertyId <= 0 || $unitId <= 0 || $clientId <= 0 || $checkinDate === '' || $checkoutDate === '') {
    return $respond(['ok' => false, 'error' => 'Habitación, huésped CRM, entrada y salida son obligatorios.'], true);
}
if (hos_reservation_interval($checkinDate, $checkoutDate, $arrivalTime, $departureTime) === null) {
    return $respond(['ok' => false, 'error' => 'La salida debe ser posterior a la entrada. Revisa fechas y horas.'], true);
}
$currentReservation = hos_fetch_reservation($pdo, $id);
if (!$currentReservation) {
    return $respond(['ok' => false, 'error' => 'La reserva indicada no existe.'], true);
}
if (!hos_reservation_transition_allowed((string) ($currentReservation['status'] ?? ''), $status)) {
    return $respond(['ok' => false, 'error' => 'La reserva no puede pasar a ese estado desde su estado actual.'], true);
}
$unit = hos_fetch_property_unit($pdo, $propertyId, $unitId);
if (!$unit) {
    return $respond(['ok' => false, 'error' => 'La habitación seleccionada no está disponible para reservar.'], true);
}
$guests = hos_resolve_reservation_guests($pdo, $clientId, $companionClientIds);
if ($guests === null) {
    return $respond(['ok' => false, 'error' => 'Selecciona huéspedes CRM válidos para la reserva.'], true);
}
$guestCount = count($guests['companions']) + 1;
if ($guestCount > (int) ($unit['capacity_max'] ?? 1)) {
    return $respond(['ok' => false, 'error' => 'Los huéspedes registrados superan la capacidad máxima de la habitación.'], true);
}
if (hos_has_reservation_datetime_overlap($pdo, $unitId, $checkinDate, $checkoutDate, $arrivalTime, $departureTime, $id)) {
    return $respond(['ok' => false, 'error' => 'La habitación ya está reservada en parte de ese intervalo de fecha y hora.'], true);
}
$blockEndDate = $checkoutDate > $checkinDate ? date('Y-m-d', strtotime($checkoutDate . ' -1 day')) : $checkoutDate;
if (hos_has_block_overlap($pdo, $unitId, $checkinDate, $blockEndDate)) {
    return $respond(['ok' => false, 'error' => 'La habitación está bloqueada en parte de ese intervalo.'], true);
}

$nights = max(1, (int) ((strtotime($checkoutDate) - strtotime($checkinDate)) / 86400));
$subtotal = $nightlyRate * $nights;

try {
    $pdo->beginTransaction();
    if (!hos_lock_reservation_unit($pdo, $unitId) || hos_has_reservation_datetime_overlap($pdo, $unitId, $checkinDate, $checkoutDate, $arrivalTime, $departureTime, $id)) {
        $pdo->rollBack();
        return $respond(['ok' => false, 'error' => 'La habitación acaba de ocuparse en ese intervalo. Revisa la disponibilidad.'], true);
    }
    $primaryGuest = $guests['primary'];
    $paymentStatus = strtolower(trim((string) ($currentReservation['payment_status'] ?? 'pending')));
    if ($paymentStatus === 'pending') {
        $stmt = $pdo->prepare("
            UPDATE res_reservations
            SET property_id = ?, unit_id = ?, client_id = ?, prospect_id = ?, guest_name = ?, guest_email = ?, guest_phone = ?,
                checkin_date = ?, checkout_date = ?, arrival_time_expected = ?, departure_time_expected = ?, adults = ?, children = 0, babies = 0, status = ?, nightly_rate = ?,
                subtotal_amount = ?, total_amount = ?, balance_due_amount = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$propertyId, $unitId, $clientId, null, (string) $primaryGuest['name'], ($primaryGuest['email'] ?? '') ?: null, ($primaryGuest['phone'] ?? '') ?: null, $checkinDate, $checkoutDate, $arrivalTime, $departureTime, $guestCount, $status, $nightlyRate, $subtotal, $subtotal, $subtotal, $id]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE res_reservations
            SET property_id = ?, unit_id = ?, client_id = ?, prospect_id = ?, guest_name = ?, guest_email = ?, guest_phone = ?,
                checkin_date = ?, checkout_date = ?, arrival_time_expected = ?, departure_time_expected = ?, adults = ?, children = 0, babies = 0, status = ?, nightly_rate = ?, subtotal_amount = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$propertyId, $unitId, $clientId, null, (string) $primaryGuest['name'], ($primaryGuest['email'] ?? '') ?: null, ($primaryGuest['phone'] ?? '') ?: null, $checkinDate, $checkoutDate, $arrivalTime, $departureTime, $guestCount, $status, $nightlyRate, $subtotal, $id]);
    }
    hos_sync_reservation_guests($pdo, $id, $clientId, $companionClientIds);
    $pdo->commit();
    $access = null;
    if ($status === 'confirmed') {
        $access = hos_provision_access_bundle($pdo, $id);
    }
    $message = 'Estancia actualizada correctamente.';
    if (is_array($access) && ($access['ok'] ?? false) !== true) {
        $message .= ' Acceso pendiente: ' . (string) ($access['error'] ?? 'No se pudo provisionar TTLock.') . '.';
    }
    return $respond(['ok' => true, 'message' => $message, 'access' => $access]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[hospitality_ops] No se pudo actualizar la estancia: ' . $e->getMessage());
    return $respond(['ok' => false, 'error' => 'No se pudo actualizar la reserva. Inténtalo de nuevo.'], true);
}
