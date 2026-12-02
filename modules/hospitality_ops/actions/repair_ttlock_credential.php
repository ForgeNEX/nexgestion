<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Credencial no válida para reparación.'];
}

$credential = hos_fetch_access_credential($pdo, $id);
if (!$credential) {
    return ['ok' => false, 'error' => 'La credencial indicada no existe.'];
}
if ((string) ($credential['provider_key'] ?? '') !== 'ttlock') {
    return ['ok' => false, 'error' => 'Solo las credenciales TTLock admiten reparación guiada.'];
}

$deviceId = (int) ($credential['access_device_id'] ?? 0);
if ($deviceId <= 0) {
    return ['ok' => false, 'error' => 'La credencial TTLock necesita un dispositivo asociado para repararse.'];
}

$device = hos_fetch_access_device($pdo, $deviceId);
if (!$device || (string) ($device['provider_key'] ?? '') !== 'ttlock') {
    return ['ok' => false, 'error' => 'El dispositivo TTLock asociado no existe o no es válido.'];
}

$lockId = (int) ($device['external_device_id'] ?? 0);
if ($lockId <= 0) {
    return ['ok' => false, 'error' => 'El dispositivo TTLock asociado necesita `external_device_id` válido.'];
}

$remote = hos_ttlock_list_keyboard_passwords($pdo, $lockId, 1, 100);
if (($remote['ok'] ?? false) !== true) {
    hos_log_access_event($pdo, [
        'access_credential_id' => $id,
        'access_device_id' => $deviceId,
        'reservation_id' => (int) ($credential['reservation_id'] ?? 0),
        'log_type' => 'ttlock_credential_repair_failed',
        'provider_key' => 'ttlock',
        'message' => 'No se pudo leer TTLock para reparar la credencial: ' . (string) ($remote['error'] ?? 'sin detalle'),
        'payload_json' => $remote,
    ]);
    return ['ok' => false, 'error' => 'No se pudo consultar TTLock para reparar la credencial.'];
}

$remoteList = is_array($remote['data']['list'] ?? null) ? $remote['data']['list'] : [];
$externalId = trim((string) ($credential['external_credential_id'] ?? ''));

if ($externalId !== '') {
    foreach ($remoteList as $row) {
        if (trim((string) ($row['keyboardPwdId'] ?? '')) !== $externalId) {
            continue;
        }
        $result = hos_apply_ttlock_remote_row_to_local_credential(
            $pdo,
            $credential,
            $row,
            'ttlock_credential_resynced',
            'Credencial TTLock resincronizada desde remoto.'
        );
        if (($result['ok'] ?? false) === true && (int) ($credential['reservation_id'] ?? 0) > 0) {
            $deliveryStatus = hos_reservation_delivery_access_status($pdo, (int) $credential['reservation_id']);
            if (($deliveryStatus['ok'] ?? false) === true && ($deliveryStatus['is_outdated'] ?? false) === true) {
                $latest = $deliveryStatus['latest_delivery'] ?? [];
                $result['message'] .= ' El PIN enviado quedó desfasado; conviene reenviar acceso'
                    . (!empty($latest['template_name']) ? ' con `' . (string) $latest['template_name'] . '`' : '')
                    . '.';
            }
            $autoSend = hos_handle_access_change_after_repair($pdo, (int) $credential['reservation_id']);
            if (($autoSend['sent'] ?? false) === true) {
                $result['message'] .= ' Se envió automáticamente aviso `access_changed`'
                    . (!empty($autoSend['template_name']) ? ' con `' . (string) $autoSend['template_name'] . '`' : '')
                    . '.';
            }
        }
        return $result;
    }

    $liveStatuses = hos_access_live_statuses();
    $nextStatus = in_array((string) ($credential['status'] ?? ''), $liveStatuses, true) ? 'expired' : (string) ($credential['status'] ?? 'expired');
    $stmt = $pdo->prepare("
        UPDATE res_access_credentials
        SET status = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([$nextStatus, $id]);
    hos_log_access_event($pdo, [
        'access_credential_id' => $id,
        'access_device_id' => $deviceId,
        'reservation_id' => (int) ($credential['reservation_id'] ?? 0),
        'log_type' => 'ttlock_credential_missing_remote',
        'provider_key' => 'ttlock',
        'message' => 'La credencial TTLock no existe ya en remoto. Estado local ajustado a `' . $nextStatus . '`.',
        'payload_json' => ['external_credential_id' => $externalId],
    ]);
    $result = ['ok' => true, 'message' => 'La credencial no existe ya en TTLock. El estado local se ajustó a `' . $nextStatus . '`.'];
    if ((int) ($credential['reservation_id'] ?? 0) > 0) {
        $autoSend = hos_handle_access_change_after_repair($pdo, (int) $credential['reservation_id']);
        if (($autoSend['sent'] ?? false) === true) {
            $result['message'] .= ' Se envió automáticamente aviso `access_changed`'
                . (!empty($autoSend['template_name']) ? ' con `' . (string) $autoSend['template_name'] . '`' : '')
                . '.';
        }
    }
    return $result;
}

$match = hos_find_best_ttlock_remote_match($credential, $remoteList);
if (!$match) {
    hos_log_access_event($pdo, [
        'access_credential_id' => $id,
        'access_device_id' => $deviceId,
        'reservation_id' => (int) ($credential['reservation_id'] ?? 0),
        'log_type' => 'ttlock_credential_match_not_found',
        'provider_key' => 'ttlock',
        'message' => 'No se encontró match remoto único para vincular la credencial TTLock.',
    ]);
    return ['ok' => false, 'error' => 'No se encontró un match remoto único para esta credencial TTLock.'];
}

 $result = hos_apply_ttlock_remote_row_to_local_credential(
    $pdo,
    $credential,
    $match,
    'ttlock_credential_linked',
    'Credencial TTLock vinculada con éxito a una credencial remota existente.'
);
if (($result['ok'] ?? false) === true && (int) ($credential['reservation_id'] ?? 0) > 0) {
    $autoSend = hos_handle_access_change_after_repair($pdo, (int) $credential['reservation_id']);
    if (($autoSend['sent'] ?? false) === true) {
        $result['message'] .= ' Se envió automáticamente aviso `access_changed`'
            . (!empty($autoSend['template_name']) ? ' con `' . (string) $autoSend['template_name'] . '`' : '')
            . '.';
    }
}
return $result;
