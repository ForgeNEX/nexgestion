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
$nextStatus = trim((string) ($_POST['status'] ?? 'revoked'));

if ($id <= 0 || !in_array($nextStatus, ['revoked', 'expired'], true)) {
    return ['ok' => false, 'error' => 'Revocación de credencial no válida.'];
}

try {
    $credential = hos_fetch_access_credential($pdo, $id);
    if (!$credential) {
        return ['ok' => false, 'error' => 'La credencial indicada no existe.'];
    }

    $providerKey = (string) ($credential['provider_key'] ?? 'manual');
    if ($providerKey === 'ttlock' && !empty($credential['external_credential_id'])) {
        $lockId = (int) ($credential['external_device_id'] ?? 0);
        $remoteCredentialId = (int) ($credential['external_credential_id'] ?? 0);
        if ($lockId > 0 && $remoteCredentialId > 0) {
            $remote = hos_ttlock_delete_passcode($pdo, $lockId, $remoteCredentialId);
            if (($remote['ok'] ?? false) !== true) {
                hos_log_access_event($pdo, [
                    'access_credential_id' => $id,
                    'access_device_id' => (int) ($credential['access_device_id'] ?? 0),
                    'reservation_id' => (int) ($credential['reservation_id'] ?? 0),
                    'log_type' => 'ttlock_revoke_failed',
                    'provider_key' => 'ttlock',
                    'message' => 'TTLock no aceptó la revocación remota: ' . (string) ($remote['error'] ?? 'sin detalle'),
                    'payload_json' => $remote,
                ]);
                return ['ok' => false, 'error' => 'No se pudo revocar remotamente la credencial en TTLock.'];
            }
        }
    }

    $stmt = $pdo->prepare("
        UPDATE res_access_credentials
        SET status = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([$nextStatus, $id]);

    hos_log_access_event($pdo, [
        'access_credential_id' => $id,
        'log_type' => $nextStatus === 'expired' ? 'credential_expired' : 'credential_revoked',
        'provider_key' => (string) ($credential['provider_key'] ?? 'manual'),
        'message' => $nextStatus === 'expired' ? 'Credencial marcada como expirada desde staff.' : 'Credencial revocada manualmente desde staff.',
    ]);

    return ['ok' => true, 'message' => $nextStatus === 'expired' ? 'Credencial expirada correctamente.' : 'Credencial revocada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar la credencial de acceso.'];
}
