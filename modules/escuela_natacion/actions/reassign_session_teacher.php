<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$sessionId = (int) ($_POST['session_id'] ?? 0);
$teacherId = (int) ($_POST['teacher_user_id'] ?? 0);
if ($sessionId <= 0 || $teacherId <= 0) return ['ok' => false, 'error' => 'Sesión o profesor inválido.'];
try {
    $sessionStmt = $pdo->prepare('SELECT s.*, g.name AS group_name FROM mod_swim_sessions s INNER JOIN mod_swim_groups g ON g.id = s.group_id WHERE s.id = :id AND s.status = :status');
    $sessionStmt->execute([':id' => $sessionId, ':status' => 'scheduled']);
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$session || (new DateTimeImmutable((string) $session['starts_at'])) <= new DateTimeImmutable('now')) return ['ok' => false, 'error' => 'Solo pueden reasignarse sesiones futuras programadas.'];
    $teacher = $pdo->prepare('SELECT u.id FROM users u INNER JOIN mod_swim_teacher_meta tm ON tm.user_id = u.id AND tm.is_pool_enabled = 1 WHERE u.id = :id AND u.status = :status');
    $teacher->execute([':id' => $teacherId, ':status' => 'active']);
    if (!$teacher->fetchColumn()) return ['ok' => false, 'error' => 'El profesor no está habilitado para natación.'];
    $startsAt = new DateTimeImmutable((string) $session['starts_at']);
    $endsAt = new DateTimeImmutable((string) $session['ends_at']);
    $availability = $pdo->prepare('SELECT id FROM mod_swim_teacher_availability WHERE user_id = :user_id AND day_of_week = :day AND is_active = 1 AND valid_from <= :session_date AND (valid_until IS NULL OR valid_until >= :session_date) AND start_time <= :start_time AND end_time >= :end_time LIMIT 1');
    $availability->execute([':user_id' => $teacherId, ':day' => (int) $startsAt->format('N'), ':session_date' => $startsAt->format('Y-m-d'), ':start_time' => $startsAt->format('H:i:s'), ':end_time' => $endsAt->format('H:i:s')]);
    if (!$availability->fetchColumn()) return ['ok' => false, 'error' => 'El profesor no cubre la franja de esta sesión.'];
    $overlap = $pdo->prepare('SELECT id FROM core_calendar_events WHERE owner_user_id = :teacher_id AND id <> :event_id AND start_at < :ends_at AND end_at > :starts_at LIMIT 1');
    $overlap->execute([':teacher_id' => $teacherId, ':event_id' => (int) ($session['calendar_event_id'] ?? 0), ':starts_at' => $startsAt->format('Y-m-d H:i:s'), ':ends_at' => $endsAt->format('Y-m-d H:i:s')]);
    if ($overlap->fetchColumn()) return ['ok' => false, 'error' => 'El profesor tiene un solape de agenda.'];
    $pdo->beginTransaction();
    if ((int) ($session['calendar_event_id'] ?? 0) > 0) {
        $event = $pdo->prepare('UPDATE core_calendar_events SET owner_user_id = :teacher_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $event->execute([':teacher_id' => $teacherId, ':id' => (int) $session['calendar_event_id']]);
    }
    $update = $pdo->prepare('UPDATE mod_swim_sessions SET teacher_user_id = :teacher_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $update->execute([':teacher_id' => $teacherId, ':id' => $sessionId]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Profesor de la sesión reasignado.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion reassign_session_teacher error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reasignar la sesión.'];
}
