<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$sessionId = (int) ($_POST['session_id'] ?? 0);
$studentId = (int) ($_POST['student_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['attendance_status'] ?? '')));
if ($sessionId <= 0 || $studentId <= 0 || !in_array($status, ['presente', 'falta', 'justificada', 'tarde'], true)) return ['ok' => false, 'error' => 'Asistencia de sesión inválida.'];

try {
    $eligible = $pdo->prepare("SELECT s.id FROM mod_swim_sessions s INNER JOIN mod_swim_enrollments e ON e.group_id = s.group_id AND e.student_id = :student_id AND e.status = 'active' AND e.starts_on <= DATE(s.starts_at) AND (e.ends_on IS NULL OR e.ends_on >= DATE(s.starts_at)) WHERE s.id = :session_id AND s.status = 'scheduled' AND s.starts_at <= CURRENT_TIMESTAMP");
    $eligible->execute([':student_id' => $studentId, ':session_id' => $sessionId]);
    if (!$eligible->fetchColumn()) return ['ok' => false, 'error' => 'El alumno no está matriculado en esta sesión o aún no ha comenzado.'];
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = $driver === 'sqlite'
        ? "INSERT INTO mod_swim_session_attendance (session_id, student_id, attendance_status, source, recorded_by_user_id, created_at, updated_at) VALUES (:session_id, :student_id, :status, 'staff', :user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(session_id, student_id) DO UPDATE SET attendance_status = excluded.attendance_status, source = 'staff', recorded_by_user_id = excluded.recorded_by_user_id, recorded_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP"
        : "INSERT INTO mod_swim_session_attendance (session_id, student_id, attendance_status, source, recorded_by_user_id, created_at, updated_at) VALUES (:session_id, :student_id, :status, 'staff', :user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE attendance_status = VALUES(attendance_status), source = 'staff', recorded_by_user_id = VALUES(recorded_by_user_id), recorded_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP";
    $pdo->prepare($sql)->execute([':session_id' => $sessionId, ':student_id' => $studentId, ':status' => $status, ':user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    return ['ok' => true, 'message' => 'Asistencia de sesión registrada.'];
} catch (Throwable $e) {
    error_log('escuela_natacion register_session_attendance error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar la asistencia.'];
}
