<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$availabilityId = (int) ($_POST['availability_id'] ?? 0);
if ($availabilityId <= 0) return ['ok' => false, 'error' => 'Franja inválida.'];
try {
    $availabilityStmt = $pdo->prepare('SELECT * FROM mod_swim_teacher_availability WHERE id = :id AND is_active = 1');
    $availabilityStmt->execute([':id' => $availabilityId]);
    $availability = $availabilityStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$availability) return ['ok' => false, 'error' => 'La franja no está activa o no existe.'];

    $futureSessions = $pdo->prepare('SELECT se.id, se.starts_at, se.ends_at FROM mod_swim_sessions se INNER JOIN mod_swim_groups g ON g.id = se.group_id WHERE se.status = :status AND g.teacher_user_id = :user_id AND se.starts_at >= :now_at ORDER BY se.starts_at ASC LIMIT 500');
    $futureSessions->execute([':status' => 'scheduled', ':user_id' => (int) $availability['user_id'], ':now_at' => date('Y-m-d H:i:s')]);
    foreach ($futureSessions->fetchAll(PDO::FETCH_ASSOC) ?: [] as $session) {
        $startsAt = new DateTimeImmutable((string) $session['starts_at']);
        $sessionDate = $startsAt->format('Y-m-d');
        $sessionStart = $startsAt->format('H:i:s');
        $sessionEnd = (new DateTimeImmutable((string) $session['ends_at']))->format('H:i:s');
        if ((int) $startsAt->format('N') !== (int) $availability['day_of_week'] || $sessionDate < (string) $availability['valid_from'] || ((string) ($availability['valid_until'] ?? '') !== '' && $sessionDate > (string) $availability['valid_until']) || $sessionStart < (string) $availability['start_time'] || $sessionEnd > (string) $availability['end_time']) continue;
        $alternative = $pdo->prepare('SELECT id FROM mod_swim_teacher_availability WHERE user_id = :user_id AND id <> :id AND day_of_week = :day AND is_active = 1 AND valid_from <= :session_date AND (valid_until IS NULL OR valid_until >= :session_date) AND start_time <= :start_time AND end_time >= :end_time LIMIT 1');
        $alternative->execute([':user_id' => (int) $availability['user_id'], ':id' => $availabilityId, ':day' => (int) $startsAt->format('N'), ':session_date' => $sessionDate, ':start_time' => $sessionStart, ':end_time' => $sessionEnd]);
        if (!$alternative->fetchColumn()) return ['ok' => false, 'error' => 'No se puede retirar: dejaría una sesión futura fuera de disponibilidad. Reasigna o ajusta la sesión primero.'];
    }
    $update = $pdo->prepare('UPDATE mod_swim_teacher_availability SET is_active = 0, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND is_active = 1');
    $update->execute([':id' => $availabilityId]);
    return $update->rowCount() === 1 ? ['ok' => true, 'message' => 'Franja desactivada.'] : ['ok' => false, 'error' => 'No se pudo desactivar la franja.'];
} catch (Throwable $e) {
    error_log('escuela_natacion deactivate_teacher_availability error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo revisar la retirada de disponibilidad.'];
}
