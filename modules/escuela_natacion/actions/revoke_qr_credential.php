<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$credentialId = max(0, (int) ($_POST['credential_id'] ?? 0));
if ($credentialId <= 0) return ['ok' => false, 'error' => 'Credencial inválida.'];
try {
    $stmt = $pdo->prepare("UPDATE mod_swim_qr_credentials SET status = 'revoked', revoked_at = CURRENT_TIMESTAMP, revoked_by_user_id = :user_id, revoke_reason = 'staff_revoked', updated_at = CURRENT_TIMESTAMP WHERE id = :id AND status = 'active'");
    $stmt->execute([':id' => $credentialId, ':user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    return $stmt->rowCount() === 1 ? ['ok' => true, 'message' => 'Credencial revocada.'] : ['ok' => false, 'error' => 'La credencial no existe o ya estaba revocada.'];
} catch (Throwable $e) {
    error_log('escuela_natacion revoke_qr_credential error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo revocar la credencial.'];
}
