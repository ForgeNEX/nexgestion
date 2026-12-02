<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$teacherId = (int) ($_POST['teacher_user_id'] ?? 0);
$day = (int) ($_POST['day_of_week'] ?? 0);
$start = trim((string) ($_POST['start_time'] ?? ''));
$end = trim((string) ($_POST['end_time'] ?? ''));
$validFrom = trim((string) ($_POST['valid_from'] ?? ''));
$validUntil = trim((string) ($_POST['valid_until'] ?? ''));
if ($teacherId <= 0 || $day < 1 || $day > 6 || !preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end) || $end <= $start || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validFrom) || ($validUntil !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil) || $validUntil < $validFrom))) return ['ok' => false, 'error' => 'Disponibilidad inválida.'];
try {
    $teacher = $pdo->prepare('SELECT u.id FROM users u INNER JOIN mod_swim_teacher_meta tm ON tm.user_id = u.id AND tm.is_pool_enabled = 1 WHERE u.id = :id AND u.status = :status');
    $teacher->execute([':id' => $teacherId, ':status' => 'active']);
    if (!$teacher->fetchColumn()) return ['ok' => false, 'error' => 'El profesor no está habilitado para natación.'];
    $duplicate = $pdo->prepare('SELECT id FROM mod_swim_teacher_availability WHERE user_id = :user_id AND day_of_week = :day AND start_time = :start AND end_time = :end AND valid_from = :valid_from AND ((valid_until IS NULL AND :valid_until IS NULL) OR valid_until = :valid_until) AND is_active = 1 LIMIT 1');
    $duplicate->execute([':user_id' => $teacherId, ':day' => $day, ':start' => $start . ':00', ':end' => $end . ':00', ':valid_from' => $validFrom, ':valid_until' => $validUntil !== '' ? $validUntil : null]);
    if ($duplicate->fetchColumn()) return ['ok' => true, 'message' => 'La disponibilidad ya estaba registrada.'];
    $insert = $pdo->prepare('INSERT INTO mod_swim_teacher_availability (user_id, day_of_week, start_time, end_time, valid_from, valid_until, created_by_user_id, created_at, updated_at) VALUES (:user_id, :day, :start, :end, :valid_from, :valid_until, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $insert->execute([':user_id' => $teacherId, ':day' => $day, ':start' => $start . ':00', ':end' => $end . ':00', ':valid_from' => $validFrom, ':valid_until' => $validUntil !== '' ? $validUntil : null, ':created_by' => (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    return ['ok' => true, 'message' => 'Disponibilidad docente registrada.'];
} catch (Throwable $e) {
    error_log('escuela_natacion add_teacher_availability error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar la disponibilidad.'];
}
