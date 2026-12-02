<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$guardianId = (int) ($_POST['guardian_id'] ?? 0);
if ($guardianId <= 0) return ['ok' => false, 'error' => 'Tutor inválido.'];
try {
    $stmt = $pdo->prepare("UPDATE mod_swim_student_guardians SET authority_status = 'verified', verified_at = CURRENT_TIMESTAMP, verified_by_user_id = :user_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND authority_status = 'pending'");
    $stmt->execute([':id' => $guardianId, ':user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    return $stmt->rowCount() === 1 ? ['ok' => true, 'message' => 'Tutela verificada.'] : ['ok' => false, 'error' => 'La tutela no está pendiente o no existe.'];
} catch (Throwable $e) {
    error_log('escuela_natacion verify_guardian error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo verificar la tutela.'];
}
