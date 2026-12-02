<?php
declare(strict_types=1);

use App\Automation\ModuleLifecycleCollector;

return static function (mixed $collector, mixed $runtime = null): void {
    if (!$collector instanceof ModuleLifecycleCollector || !isset($GLOBALS['pdo']) || !($GLOBALS['pdo'] instanceof PDO)) {
        return;
    }
    /** @var PDO $pdo */
    $pdo = $GLOBALS['pdo'];
    $limit = is_array($runtime) ? max(1, min(500, (int) ($runtime['limit'] ?? 200))) : 200;
    $now = new DateTimeImmutable('now');

    try {
        $sessions = $pdo->prepare('SELECT s.id, s.group_id, s.starts_at, g.name AS group_name, COALESCE(s.teacher_user_id, g.teacher_user_id) AS teacher_user_id, g.attendance_grace_minutes FROM mod_swim_sessions s INNER JOIN mod_swim_groups g ON g.id = s.group_id WHERE s.status = :status AND s.starts_at <= :now_at ORDER BY s.starts_at ASC LIMIT ' . $limit);
        $sessions->execute([':status' => 'scheduled', ':now_at' => $now->format('Y-m-d H:i:s')]);
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        foreach ($sessions->fetchAll(PDO::FETCH_ASSOC) ?: [] as $session) {
            $sessionId = (int) ($session['id'] ?? 0);
            if ($sessionId <= 0) continue;
            try {
                $startsAt = new DateTimeImmutable((string) $session['starts_at']);
            } catch (Throwable) {
                continue;
            }
            $grace = max(0, min(120, (int) ($session['attendance_grace_minutes'] ?? 15)));
            if ($startsAt->modify('+' . $grace . ' minutes') > $now) continue;

            $expected = $pdo->prepare("SELECT e.student_id FROM mod_swim_enrollments e WHERE e.group_id = :group_id AND e.status = 'active' AND e.starts_on <= :session_date AND (e.ends_on IS NULL OR e.ends_on >= :session_date)");
            $expected->execute([':group_id' => (int) $session['group_id'], ':session_date' => $startsAt->format('Y-m-d')]);
            $studentIds = array_map(static fn(array $row): int => (int) $row['student_id'], $expected->fetchAll(PDO::FETCH_ASSOC) ?: []);
            if ($studentIds === []) continue;

            $created = 0;
            $pdo->beginTransaction();
            if ($driver === 'sqlite') {
                $insert = $pdo->prepare("INSERT OR IGNORE INTO mod_swim_session_attendance (session_id, student_id, attendance_status, source, recorded_at, created_at, updated_at) VALUES (:session_id, :student_id, 'falta', 'cron', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            } else {
                $insert = $pdo->prepare("INSERT IGNORE INTO mod_swim_session_attendance (session_id, student_id, attendance_status, source, recorded_at, created_at, updated_at) VALUES (:session_id, :student_id, 'falta', 'cron', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            }
            foreach ($studentIds as $studentId) {
                $insert->execute([':session_id' => $sessionId, ':student_id' => $studentId]);
                $created += $insert->rowCount() > 0 ? 1 : 0;
            }
            $pdo->commit();

            if ($created > 0 && function_exists('core_notify')) {
                $teacherId = (int) ($session['teacher_user_id'] ?? 0);
                if ($teacherId > 0) {
                    core_notify($teacherId, 'Asistencia pendiente cerrada: ' . $created . ' falta(s) automática(s) en ' . (string) ($session['group_name'] ?? 'grupo') . '. Revisa y corrige si procede.', 'warning', 'router.php?view=natacion_grupos', ['module' => 'escuela_natacion', 'entity_type' => 'swim_session', 'entity_id' => $sessionId, 'delivery' => 'in_app']);
                }
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('escuela_natacion lifecycle collect error: ' . $e->getMessage());
    }
};
