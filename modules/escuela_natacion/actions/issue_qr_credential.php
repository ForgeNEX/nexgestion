<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$studentId = max(0, (int) ($_POST['student_id'] ?? 0));
if ($studentId <= 0) return ['ok' => false, 'error' => 'Alumno inválido.'];
try {
    $student = $pdo->prepare("SELECT id, age_years FROM mod_swim_students WHERE id = :id AND is_active = 1");
    $student->execute([':id' => $studentId]);
    $row = $student->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) return ['ok' => false, 'error' => 'El alumno no está activo.'];
    if ((int) $row['age_years'] < 18) {
        $guardian = $pdo->prepare("SELECT id FROM mod_swim_student_guardians WHERE student_id = :student_id AND authority_status = 'verified' LIMIT 1");
        $guardian->execute([':student_id' => $studentId]);
        if (!$guardian->fetchColumn()) return ['ok' => false, 'error' => 'No puede emitirse una credencial de menor sin tutela verificada.'];
    }
    $token = 'swim1.' . bin2hex(random_bytes(32));
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE mod_swim_qr_credentials SET status = 'revoked', revoked_at = CURRENT_TIMESTAMP, revoked_by_user_id = :user_id, revoke_reason = 'regenerated', updated_at = CURRENT_TIMESTAMP WHERE student_id = :student_id AND status = 'active'")->execute([':user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null, ':student_id' => $studentId]);
    $pdo->prepare("INSERT INTO mod_swim_qr_credentials (student_id, token_hash, status, issued_by_user_id, issued_at, created_at, updated_at) VALUES (:student_id, :token_hash, 'active', :user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)")->execute([':student_id' => $studentId, ':token_hash' => hash('sha256', $token), ':user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Credencial emitida. Muestre o imprima el QR ahora: no se volverá a listar.', 'credential_token' => $token];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion issue_qr_credential error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo emitir la credencial.'];
}
