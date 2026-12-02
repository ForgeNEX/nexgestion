<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$currentSettings = hos_ttlock_settings($pdo);
$clientIdInput = trim((string) ($_POST['ttlock_client_id'] ?? ''));
$clientSecretInput = trim((string) ($_POST['ttlock_client_secret'] ?? ''));
$usernameInput = trim((string) ($_POST['ttlock_username'] ?? ''));
$passwordInput = trim((string) ($_POST['ttlock_password'] ?? ''));
// Payload legado: seguimos aceptando ttlock_password_md5 para integraciones
// existentes, pero la pantalla ya no obliga a calcular el hash manualmente.
if ($passwordInput === '') {
    $passwordInput = trim((string) ($_POST['ttlock_password_md5'] ?? ''));
}

$clientId = $clientIdInput !== '' ? $clientIdInput : (string) $currentSettings['client_id'];
$clientSecret = $clientSecretInput !== '' ? $clientSecretInput : (string) $currentSettings['client_secret'];
$username = $usernameInput !== '' ? $usernameInput : (string) $currentSettings['username'];
$passwordMd5 = $passwordInput !== '' ? hos_ttlock_normalize_password_md5($passwordInput) : (string) $currentSettings['password_md5'];
$legacyTestConnection = isset($_POST['test_connection']) && (string) $_POST['test_connection'] === '1';

if ($clientId === '' || $clientSecret === '' || $username === '' || $passwordMd5 === '') {
    return ['ok' => false, 'error' => 'Cliente, secreto, usuario y contraseña de TTLock son obligatorios.'];
}
if (!preg_match('/^[a-f0-9]{32}$/', $passwordMd5)) {
    return ['ok' => false, 'error' => 'No se pudo normalizar la contraseña de TTLock.'];
}

$credentialsChanged = $clientId !== (string) $currentSettings['client_id']
    || ($clientSecretInput !== '' && $clientSecret !== (string) $currentSettings['client_secret'])
    || $username !== (string) $currentSettings['username']
    || $passwordMd5 !== (string) $currentSettings['password_md5'];

try {
    $startedTransaction = !$pdo->inTransaction();
    if ($startedTransaction) {
        $pdo->beginTransaction();
    }

    hos_set_setting($pdo, 'hospitality_ops_ttlock_client_id', $clientId);
    hos_set_setting($pdo, 'hospitality_ops_ttlock_client_secret', app_secret_encrypt_string($clientSecret));
    hos_set_setting($pdo, 'hospitality_ops_ttlock_username', $username);
    hos_set_setting($pdo, 'hospitality_ops_ttlock_password_md5', app_secret_encrypt_string($passwordMd5));

    if ($credentialsChanged) {
        hos_ttlock_clear_tokens($pdo);
    }

    if ($startedTransaction) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if (($startedTransaction ?? false) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[hospitality_ops] Error guardando la configuración TTLock: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración TTLock. Inténtalo de nuevo.'];
}

// Compatibilidad con clientes antiguos que todavía envían test_connection=1.
// La interfaz actual usa test_ttlock_connection y no mezcla ambos flujos.
if ($legacyTestConnection) {
    return hos_ttlock_test_connection($pdo);
}

return ['ok' => true, 'message' => $credentialsChanged
    ? 'Configuración TTLock guardada. Prueba la conexión cuando quieras.'
    : 'Configuración TTLock guardada sin modificar la sesión válida.'];
