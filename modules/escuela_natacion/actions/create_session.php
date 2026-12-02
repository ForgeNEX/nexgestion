<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$groupId = (int) ($_POST['group_id'] ?? 0);
$sessionDate = trim((string) ($_POST['session_date'] ?? ''));
$startTime = trim((string) ($_POST['start_time'] ?? ''));
$endTime = trim((string) ($_POST['end_time'] ?? ''));
if ($groupId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sessionDate) || !preg_match('/^\d{2}:\d{2}$/', $startTime) || !preg_match('/^\d{2}:\d{2}$/', $endTime) || $endTime <= $startTime) return ['ok' => false, 'error' => 'Datos de sesión inválidos.'];

$date = DateTimeImmutable::createFromFormat('!Y-m-d', $sessionDate);
if (!$date || $date->format('Y-m-d') !== $sessionDate) return ['ok' => false, 'error' => 'Fecha de sesión inválida.'];
$startsAt = $sessionDate . ' ' . $startTime . ':00';
$endsAt = $sessionDate . ' ' . $endTime . ':00';

try {
    $groupStmt = $pdo->prepare("SELECT g.id, g.name, g.teacher_user_id, g.resource_label, u.status AS teacher_status, tm.is_pool_enabled FROM mod_swim_groups g LEFT JOIN users u ON u.id = g.teacher_user_id LEFT JOIN mod_swim_teacher_meta tm ON tm.user_id = g.teacher_user_id WHERE g.id = :id AND g.status = 'active'");
    $groupStmt->execute([':id' => $groupId]);
    $group = $groupStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$group || (int) ($group['teacher_user_id'] ?? 0) <= 0 || ($group['teacher_status'] ?? '') !== 'active' || (int) ($group['is_pool_enabled'] ?? 0) !== 1) return ['ok' => false, 'error' => 'El grupo no tiene un profesor habilitado asignado.'];

    $schedule = $pdo->prepare('SELECT id FROM mod_swim_group_schedules WHERE group_id = :group_id AND day_of_week = :day AND is_active = 1 AND valid_from <= :session_date AND (valid_until IS NULL OR valid_until >= :session_date) AND start_time = :start_time AND end_time = :end_time LIMIT 1');
    $schedule->execute([':group_id' => $groupId, ':day' => (int) $date->format('N'), ':session_date' => $sessionDate, ':start_time' => $startTime . ':00', ':end_time' => $endTime . ':00']);
    if (!$schedule->fetchColumn()) return ['ok' => false, 'error' => 'La sesión debe coincidir con un horario semanal activo del grupo.'];

    $availability = $pdo->prepare('SELECT id FROM mod_swim_teacher_availability WHERE user_id = :user_id AND day_of_week = :day AND is_active = 1 AND valid_from <= :session_date AND (valid_until IS NULL OR valid_until >= :session_date) AND start_time <= :start_time AND end_time >= :end_time LIMIT 1');
    $availability->execute([':user_id' => (int) $group['teacher_user_id'], ':day' => (int) $date->format('N'), ':session_date' => $sessionDate, ':start_time' => $startTime . ':00', ':end_time' => $endTime . ':00']);
    if (!$availability->fetchColumn()) return ['ok' => false, 'error' => 'La sesión queda fuera de la disponibilidad registrada del profesor.'];

    $overlap = $pdo->prepare('SELECT id FROM core_calendar_events WHERE owner_user_id = :teacher_id AND start_at < :ends_at AND end_at > :starts_at LIMIT 1');
    $overlap->execute([':teacher_id' => (int) $group['teacher_user_id'], ':starts_at' => $startsAt, ':ends_at' => $endsAt]);
    if ($overlap->fetchColumn()) return ['ok' => false, 'error' => 'El profesor ya tiene un evento en ese horario.'];

    $pdo->beginTransaction();
    $eventPayload = [':title' => mb_substr('Natación · ' . (string) $group['name'], 0, 190), ':description' => '[[SWIM_MODULE:escuela_natacion]]' . "\n[[SWIM_SESSION_GROUP:" . $groupId . ']]', ':location' => mb_substr((string) (($group['resource_label'] ?? '') ?: 'Piscina'), 0, 160), ':starts_at' => $startsAt, ':ends_at' => $endsAt, ':teacher_id' => (int) $group['teacher_user_id'], ':group_id' => $groupId, ':created_by' => (int) ($_SESSION['user_id'] ?? 0) ?: null];
    try {
        $event = $pdo->prepare("INSERT INTO core_calendar_events (event_type, title, description, location, start_at, end_at, all_day, color, status, client_id, prospect_id, owner_user_id, context, context_id, notify_policy, created_by_user_id, created_at, updated_at) VALUES ('meeting', :title, :description, :location, :starts_at, :ends_at, 0, 'indigo', 'active', NULL, NULL, :teacher_id, 'module', :group_id, 'staff_only', :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        $event->execute($eventPayload);
    } catch (Throwable $e) {
        $event = $pdo->prepare("INSERT INTO core_calendar_events (event_type, title, description, location, start_at, end_at, all_day, color, status, client_id, prospect_id, owner_user_id, context, context_id, created_at, updated_at) VALUES ('meeting', :title, :description, :location, :starts_at, :ends_at, 0, 'indigo', 'active', NULL, NULL, :teacher_id, 'module', :group_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        unset($eventPayload[':created_by']);
        $event->execute($eventPayload);
    }
    $session = $pdo->prepare('INSERT INTO mod_swim_sessions (group_id, teacher_user_id, calendar_event_id, starts_at, ends_at, created_by_user_id, created_at, updated_at) VALUES (:group_id, :teacher_id, :calendar_event_id, :starts_at, :ends_at, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $session->execute([':group_id' => $groupId, ':teacher_id' => (int) $group['teacher_user_id'], ':calendar_event_id' => (int) $pdo->lastInsertId(), ':starts_at' => $startsAt, ':ends_at' => $endsAt, ':created_by' => (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Sesión creada y proyectada en el calendario del profesor.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion create_session error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la sesión.'];
}
