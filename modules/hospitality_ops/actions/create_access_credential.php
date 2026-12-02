<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$reservationId = (int) ($_POST['reservation_id'] ?? 0);
$unitId = (int) ($_POST['unit_id'] ?? 0);
$accessDeviceId = (int) ($_POST['access_device_id'] ?? 0);
$accessType = trim((string) ($_POST['access_type'] ?? 'manual_pin'));
$providerKey = trim((string) ($_POST['provider_key'] ?? 'manual'));
$credentialLabel = trim((string) ($_POST['credential_label'] ?? ''));
$codeValue = trim((string) ($_POST['code_value'] ?? ''));
$validFrom = trim((string) ($_POST['valid_from'] ?? ''));
$validUntil = trim((string) ($_POST['valid_until'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'active'));

if (!isset(hos_access_credential_type_options()[$accessType])) {
    $accessType = 'manual_pin';
}
if (!isset(hos_access_provider_options()[$providerKey])) {
    $providerKey = 'manual';
}
if (!isset(hos_access_credential_status_options()[$status])) {
    $status = 'active';
}

$reservation = null;
if ($reservationId > 0) {
    $reservation = hos_fetch_reservation($pdo, $reservationId);
    if (!$reservation) {
        return ['ok' => false, 'error' => 'La estancia indicada no existe.'];
    }
    if ($unitId <= 0) {
        $unitId = (int) $reservation['unit_id'];
    }
}

if ($unitId <= 0) {
    return ['ok' => false, 'error' => 'La unidad es obligatoria para crear una credencial.'];
}
if ($validFrom !== '' && $validUntil !== '' && $validUntil < $validFrom) {
    return ['ok' => false, 'error' => 'La validez final debe ser posterior a la inicial.'];
}

$unit = hos_fetch_unit($pdo, $unitId);
if (!$unit) {
    return ['ok' => false, 'error' => 'La unidad indicada no existe.'];
}

if ($reservation && (int) $reservation['unit_id'] !== $unitId) {
    return ['ok' => false, 'error' => 'La estancia indicada no pertenece a la unidad seleccionada.'];
}

$device = null;
if ($accessDeviceId > 0) {
    $device = hos_fetch_access_device($pdo, $accessDeviceId);
    if (!$device) {
        return ['ok' => false, 'error' => 'El dispositivo seleccionado no existe.'];
    }
    if ((int) $device['unit_id'] !== $unitId) {
        return ['ok' => false, 'error' => 'El dispositivo no pertenece a la unidad seleccionada.'];
    }
}

if ($device && $providerKey === 'manual' && in_array((string) ($device['provider_key'] ?? ''), ['ttlock'], true)) {
    $providerKey = (string) $device['provider_key'];
}

if ($credentialLabel === '') {
    $credentialLabel = $reservation ? ('Acceso ' . (string) $reservation['guest_name']) : ('Acceso ' . (string) $unit['unit_code']);
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO res_access_credentials (
            reservation_id, unit_id, access_device_id, access_type, provider_key,
            credential_label, code_value, valid_from, valid_until, status, payload_json
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $payload = [
        'origin' => 'manual_staff',
        'reservation_id' => $reservationId > 0 ? $reservationId : null,
        'unit_id' => $unitId,
    ];
    $stmt->execute([
        $reservationId > 0 ? $reservationId : null,
        $unitId,
        $accessDeviceId > 0 ? $accessDeviceId : null,
        $accessType,
        $providerKey,
        $credentialLabel,
        $codeValue !== '' ? $codeValue : null,
        $validFrom !== '' ? $validFrom : null,
        $validUntil !== '' ? $validUntil : null,
        $status,
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $credentialId = (int) $pdo->lastInsertId();

    $finalStatus = $status;
    $remotePayload = null;

    if ($providerKey === 'ttlock') {
        if (!$device || (int) ($device['external_device_id'] ?? 0) <= 0) {
            $pdo->prepare("UPDATE res_access_credentials SET status = 'failed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$credentialId]);
            hos_log_access_event($pdo, [
                'access_credential_id' => $credentialId,
                'access_device_id' => $accessDeviceId,
                'reservation_id' => $reservationId,
                'log_type' => 'ttlock_provision_failed',
                'provider_key' => 'ttlock',
                'message' => 'No se puede provisionar TTLock sin dispositivo remoto asociado.',
            ]);
            return ['ok' => false, 'error' => 'La credencial local se creó, pero TTLock exige un dispositivo con `external_device_id` válido.'];
        }
        if (!in_array($accessType, ['manual_pin', 'smart_lock_pin'], true)) {
            return ['ok' => true, 'message' => 'Credencial local creada. El tipo seleccionado aún no se provisiona remotamente en TTLock.'];
        }
        if ($codeValue === '' || $validFrom === '' || $validUntil === '') {
            $pdo->prepare("UPDATE res_access_credentials SET status = 'failed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$credentialId]);
            hos_log_access_event($pdo, [
                'access_credential_id' => $credentialId,
                'access_device_id' => $accessDeviceId,
                'reservation_id' => $reservationId,
                'log_type' => 'ttlock_provision_failed',
                'provider_key' => 'ttlock',
                'message' => 'Faltan PIN o ventana de validez para provisionar TTLock.',
            ]);
            return ['ok' => false, 'error' => 'La credencial local se creó, pero TTLock requiere PIN y ventana de validez para provisionar el acceso remoto.'];
        }

        $startMs = ((int) strtotime($validFrom)) * 1000;
        $endMs = ((int) strtotime($validUntil)) * 1000;
        $remote = hos_ttlock_add_passcode($pdo, (int) $device['external_device_id'], $codeValue, $credentialLabel, $startMs, $endMs);
        if (($remote['ok'] ?? false) !== true) {
            $pdo->prepare("UPDATE res_access_credentials SET status = 'failed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$credentialId]);
            hos_log_access_event($pdo, [
                'access_credential_id' => $credentialId,
                'access_device_id' => $accessDeviceId,
                'reservation_id' => $reservationId,
                'log_type' => 'ttlock_provision_failed',
                'provider_key' => 'ttlock',
                'message' => 'TTLock rechazó la creación del PIN: ' . (string) ($remote['error'] ?? 'sin detalle'),
                'payload_json' => $remote,
            ]);
            return ['ok' => false, 'error' => 'La credencial local se creó, pero TTLock no aceptó el PIN remoto.'];
        }

        $remotePayload = $remote['data'] ?? [];
        $finalStatus = 'active';
        $pdo->prepare("
            UPDATE res_access_credentials
            SET external_credential_id = ?, status = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ")->execute([
            (string) ($remotePayload['keyboardPwdId'] ?? ''),
            $finalStatus,
            $credentialId,
        ]);
    }

    hos_log_access_event($pdo, [
        'access_credential_id' => $credentialId,
        'access_device_id' => $accessDeviceId,
        'reservation_id' => $reservationId,
        'log_type' => 'credential_created',
        'provider_key' => $providerKey,
        'message' => $providerKey === 'ttlock' ? 'Credencial creada y provisionada en TTLock.' : 'Credencial de acceso creada manualmente.',
        'payload_json' => array_merge($payload, ['remote' => $remotePayload]),
    ]);

    return ['ok' => true, 'message' => $providerKey === 'ttlock' ? 'Credencial creada y enviada a TTLock correctamente.' : 'Credencial de acceso creada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear la credencial de acceso.'];
}
