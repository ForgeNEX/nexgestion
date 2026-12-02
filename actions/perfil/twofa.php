<?php

declare(strict_types=1);

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../src/Security/TwoFactorAuth.php';
require_once __DIR__ . '/../../src/Security/SecurityPolicy.php';

use App\Security\SecurityPolicy;
use App\Security\TwoFactorAuth;

$currentUser = auth_get_current_user($pdo);
$userId = isset($currentUser['id']) ? (int) $currentUser['id'] : 0;
if ($userId <= 0) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

// auth_get_current_user() deliberately releases the session lock. Re-open it
// before writing the short-lived profile enrollment secret below.
auth_start_session();
$lockedSessionUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($lockedSessionUserId !== $userId) {
    auth_logout($pdo);
    return ['ok' => false, 'error' => 'La sesión ha cambiado. Vuelve a iniciar sesión.'];
}

$action = strtolower(trim((string) ($_POST['twofa_action'] ?? '')));
if (!in_array($action, ['prepare_enable', 'confirm_enable', 'disable'], true)) {
    return ['ok' => false, 'error' => 'Acción 2FA inválida.'];
}

$securityPolicy = SecurityPolicy::load($pdo);
if ($action === 'disable' && SecurityPolicy::isForceStaffTwofaOperational($securityPolicy)) {
    return ['ok' => false, 'error' => 'No puedes desactivar 2FA mientras la política global lo exige para el personal.'];
}

try {
    $stmtCurrent = $pdo->prepare('SELECT id, email, twofa_enabled, twofa_secret FROM users WHERE id = :id LIMIT 1');
    $stmtCurrent->execute([':id' => $userId]);
    $userRow = $stmtCurrent->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$userRow) {
        return ['ok' => false, 'error' => 'Usuario no encontrado.'];
    }

    if ($action === 'prepare_enable') {
        $secret = TwoFactorAuth::generateSecret();
        $_SESSION['profile_2fa_setup_secret'] = $secret;
        $_SESSION['profile_2fa_setup_user_id'] = $userId;
        return ['ok' => true, 'setup_secret' => $secret];
    }

    if ($action === 'confirm_enable') {
        $setupSecret = (string) ($_SESSION['profile_2fa_setup_secret'] ?? '');
        $setupUserId = (int) ($_SESSION['profile_2fa_setup_user_id'] ?? 0);
        $otpCode = trim((string) ($_POST['otp_code'] ?? ''));
        if ($setupSecret === '' || $setupUserId !== $userId) {
            return ['ok' => false, 'error' => 'Primero genera el secreto de activación 2FA.'];
        }
        if (!TwoFactorAuth::verifyTotp($setupSecret, $otpCode)) {
            return ['ok' => false, 'error' => 'Código OTP inválido para activar 2FA.'];
        }

        $recovery = TwoFactorAuth::generateRecoveryCodes(8);
        $stmtEnable = $pdo->prepare('UPDATE users SET twofa_enabled = 1, twofa_secret = :secret, twofa_recovery_codes = :codes, twofa_confirmed_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmtEnable->execute([
            ':secret' => $setupSecret,
            ':codes' => json_encode($recovery['hashed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':id' => $userId,
        ]);

        unset($_SESSION['profile_2fa_setup_secret'], $_SESSION['profile_2fa_setup_user_id']);
        return ['ok' => true, 'message' => '2FA activado. Guarda los códigos de recuperación.', 'recovery_codes' => $recovery['plain']];
    }

    $otpCode = trim((string) ($_POST['otp_code'] ?? ''));
    $secret = (string) ($userRow['twofa_secret'] ?? '');
    if ((int) ($userRow['twofa_enabled'] ?? 0) !== 1 || $secret === '') {
        return ['ok' => false, 'error' => '2FA no está activo en tu cuenta.'];
    }
    if (!TwoFactorAuth::verifyTotp($secret, $otpCode)) {
        return ['ok' => false, 'error' => 'Código OTP inválido para desactivar 2FA.'];
    }

    $stmtDisable = $pdo->prepare('UPDATE users SET twofa_enabled = 0, twofa_secret = NULL, twofa_recovery_codes = NULL, twofa_confirmed_at = NULL WHERE id = :id');
    $stmtDisable->execute([':id' => $userId]);
    unset($_SESSION['profile_2fa_setup_secret'], $_SESSION['profile_2fa_setup_user_id']);

    return ['ok' => true, 'message' => '2FA desactivado en tu cuenta.'];
} catch (Throwable $e) {
    error_log('Error perfil 2FA: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la configuración 2FA.'];
}
