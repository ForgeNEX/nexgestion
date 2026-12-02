<?php
/** Crea o actualiza una reserva y sincroniza el estado operativo del inmueble. */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$propertyId = (int) ($_POST['property_id'] ?? 0);
$reservationId = (int) ($_POST['reservation_id'] ?? 0);
$offerId = (int) ($_POST['offer_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'pending'));
$reservationPrice = (float) re_normalize_nullable_number($_POST['reservation_price'] ?? '', false);
$depositAmount = re_normalize_nullable_number($_POST['deposit_amount'] ?? '', false);
$expiresAt = re_normalize_date((string) ($_POST['expires_at'] ?? ''));
$contractReference = trim((string) ($_POST['contract_reference'] ?? ''));
$closingNotes = trim((string) ($_POST['closing_notes'] ?? ''));
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

if (!re_property_exists($pdo, $propertyId)) {
    return ['ok' => false, 'error' => 'El inmueble seleccionado no existe.'];
}
if (!isset(re_get_reservation_status_options()[$status])) {
    $status = 'pending';
}

try {
    if ($offerId > 0) {
        $offerStmt = $pdo->prepare('SELECT client_id, prospect_id, offered_price, status FROM mod_re_property_offers WHERE id = :id AND property_id = :property_id LIMIT 1');
        $offerStmt->execute([':id' => $offerId, ':property_id' => $propertyId]);
        $offer = $offerStmt->fetch(PDO::FETCH_ASSOC);
        if (!$offer) {
            return ['ok' => false, 'error' => 'La oferta seleccionada no pertenece a este inmueble.'];
        }
        $clientId = $clientId > 0 ? $clientId : (int) ($offer['client_id'] ?? 0);
        $prospectId = $prospectId > 0 ? $prospectId : (int) ($offer['prospect_id'] ?? 0);
        if ($reservationPrice <= 0) {
            $reservationPrice = (float) ($offer['offered_price'] ?? 0);
        }
    }
    if ($clientId <= 0 && $prospectId <= 0) {
        return ['ok' => false, 'error' => 'La reserva debe vincularse a un cliente o prospecto.'];
    }
    if ($clientId > 0 && $prospectId > 0) {
        return ['ok' => false, 'error' => 'Selecciona un solo titular para la reserva.'];
    }
    if ($reservationPrice <= 0) {
        return ['ok' => false, 'error' => 'El importe de reserva debe ser mayor que cero.'];
    }
    if (in_array($status, ['pending', 'active'], true)) {
        $activeSql = 'SELECT id FROM mod_re_property_reservations WHERE property_id = :property_id AND status IN (\'pending\', \'active\')';
        $activeParams = [':property_id' => $propertyId];
        if ($reservationId > 0) {
            $activeSql .= ' AND id <> :id';
            $activeParams[':id'] = $reservationId;
        }
        $activeSql .= ' LIMIT 1';
        $activeStmt = $pdo->prepare($activeSql);
        $activeStmt->execute($activeParams);
        if ($activeStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'Este inmueble ya tiene una reserva pendiente o activa.'];
        }
    }

    $paidAt = in_array($status, ['active', 'completed'], true) ? date('Y-m-d H:i:s') : null;
    $cancelledAt = $status === 'cancelled' ? date('Y-m-d H:i:s') : null;
    $completedAt = $status === 'completed' ? date('Y-m-d H:i:s') : null;
    if ($reservationId > 0) {
        $stmt = $pdo->prepare('UPDATE mod_re_property_reservations SET offer_id = :offer_id, client_id = :client_id, prospect_id = :prospect_id, status = :status, reservation_price = :reservation_price, deposit_amount = :deposit_amount, expires_at = :expires_at, paid_at = COALESCE(:paid_at, paid_at), cancelled_at = :cancelled_at, completed_at = :completed_at, contract_reference = :contract_reference, closing_notes = :closing_notes, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND property_id = :property_id');
        $stmt->execute([
            ':offer_id' => $offerId > 0 ? $offerId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':status' => $status,
            ':reservation_price' => $reservationPrice,
            ':deposit_amount' => $depositAmount,
            ':expires_at' => $expiresAt,
            ':paid_at' => $paidAt,
            ':cancelled_at' => $cancelledAt,
            ':completed_at' => $completedAt,
            ':contract_reference' => $contractReference !== '' ? $contractReference : null,
            ':closing_notes' => $closingNotes !== '' ? $closingNotes : null,
            ':id' => $reservationId,
            ':property_id' => $propertyId,
        ]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO mod_re_property_reservations (property_id, offer_id, client_id, prospect_id, status, reservation_price, deposit_amount, expires_at, paid_at, cancelled_at, completed_at, contract_reference, closing_notes, created_by_user_id) VALUES (:property_id, :offer_id, :client_id, :prospect_id, :status, :reservation_price, :deposit_amount, :expires_at, :paid_at, :cancelled_at, :completed_at, :contract_reference, :closing_notes, :created_by_user_id)');
        $stmt->execute([
            ':property_id' => $propertyId,
            ':offer_id' => $offerId > 0 ? $offerId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':status' => $status,
            ':reservation_price' => $reservationPrice,
            ':deposit_amount' => $depositAmount,
            ':expires_at' => $expiresAt,
            ':paid_at' => $paidAt,
            ':cancelled_at' => $cancelledAt,
            ':completed_at' => $completedAt,
            ':contract_reference' => $contractReference !== '' ? $contractReference : null,
            ':closing_notes' => $closingNotes !== '' ? $closingNotes : null,
            ':created_by_user_id' => $userId > 0 ? $userId : null,
        ]);
        $reservationId = (int) $pdo->lastInsertId();
    }

    $propertyStatus = null;
    if (in_array($status, ['pending', 'active'], true)) {
        $propertyStatus = 'reserved';
    } elseif ($status === 'completed') {
        $propertyStmt = $pdo->prepare('SELECT transaction_type FROM mod_re_properties WHERE id = :id LIMIT 1');
        $propertyStmt->execute([':id' => $propertyId]);
        $propertyStatus = ((string) $propertyStmt->fetchColumn() === 'rent') ? 'rented' : 'sold';
    } elseif (in_array($status, ['cancelled', 'expired'], true)) {
        $currentStmt = $pdo->prepare('SELECT status FROM mod_re_properties WHERE id = :id LIMIT 1');
        $currentStmt->execute([':id' => $propertyId]);
        if ((string) $currentStmt->fetchColumn() === 'reserved') {
            $propertyStatus = 'available';
        }
    }
    if ($propertyStatus !== null) {
        $pdo->prepare('UPDATE mod_re_properties SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([':status' => $propertyStatus, ':id' => $propertyId]);
    }
    re_record_activity($pdo, $propertyId, 'reservation_updated', 'Reserva / cierre actualizado', re_get_reservation_status_options()[$status] ?? $status, ['reservation_id' => $reservationId, 'status' => $status, 'reservation_price' => $reservationPrice], $userId);
    $_GET['id'] = $propertyId;
    return ['ok' => true, 'id' => $propertyId, 'reservation_id' => $reservationId, 'message' => $status === 'completed' ? 'Operación cerrada y estado del inmueble actualizado.' : 'Reserva guardada correctamente.'];
} catch (Throwable $e) {
    error_log('Error saving real_estate reservation: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la reserva.'];
}
