<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$studentId = (int) ($_POST['student_id'] ?? 0);
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$actorUserId = (int) ($GLOBALS['current_user_id'] ?? 0);
if ($studentId <= 0 || $assignedUserId <= 0) return ['ok' => false, 'error' => 'Alumno operativo y responsable son obligatorios.'];

try {
    $staff = $pdo->prepare("SELECT id FROM users WHERE id = :id AND status = 'active'");
    $staff->execute([':id' => $assignedUserId]);
    if (!$staff->fetchColumn()) return ['ok' => false, 'error' => 'Responsable interno no válido.'];

    $pattern = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_session_attendance a INNER JOIN mod_swim_sessions s ON s.id = a.session_id WHERE a.student_id = :student_id AND a.attendance_status IN ('falta', 'justificada') AND s.starts_at >= :from_at");
    $pattern->execute([':student_id' => $studentId, ':from_at' => date('Y-m-d H:i:s', strtotime('-60 days'))]);
    $absenceCount = (int) $pattern->fetchColumn();
    // Asistencia diaria del horario curso (v2.0.0); la tabla puede no existir aún si no se ha aplicado la migración.
    try {
        $daily = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_daily_marks WHERE student_id = :student_id AND status IN ('ausente', 'justificado') AND is_extra = 0 AND mark_date >= :from_date");
        $daily->execute([':student_id' => $studentId, ':from_date' => date('Y-m-d', strtotime('-60 days'))]);
        $absenceCount += (int) $daily->fetchColumn();
    } catch (Throwable) {
    }
    if ($absenceCount < 2) return ['ok' => false, 'error' => 'No existe un patrón operativo suficiente para crear seguimiento.'];

    $pdo->beginTransaction();
    $taskId = app_module_automation()->createTask([
        'title' => 'Revisar patrón de asistencia · Alumno #' . $studentId,
        'description' => 'Revisión interna de ' . $absenceCount . ' registros agregados en los últimos 60 días. No contiene motivos de ausencia ni autoriza contacto automático.',
        'status' => 'por_hacer',
        'priority' => 'media',
        'due_at' => date('Y-m-d H:i:s', strtotime('+2 days')),
        'created_by_user_id' => $actorUserId,
        'reminder_policy' => 'inherit',
    ]);
    if ($taskId <= 0) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo crear la tarea interna.'];
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $assignmentSql = $driver === 'sqlite'
        ? "INSERT OR IGNORE INTO task_assignments (task_id, user_id, assignment_source) VALUES (:task_id, :user_id, 'manual')"
        : "INSERT IGNORE INTO task_assignments (task_id, user_id, assignment_source) VALUES (:task_id, :user_id, 'manual')";
    $assignment = $pdo->prepare($assignmentSql);
    $assignment->execute([':task_id' => $taskId, ':user_id' => $assignedUserId]);
    $pdo->commit();
    if (function_exists('core_notify')) {
        core_notify($assignedUserId, 'Nueva tarea interna de coordinación de asistencia.', 'info', 'router.php?view=tareas&task_id=' . $taskId, [
            'module' => 'escuela_natacion', 'entity_type' => 'task', 'entity_id' => $taskId, 'delivery' => 'in_app',
        ]);
    }
    return ['ok' => true, 'message' => 'Tarea interna de seguimiento creada sin contacto automático.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion attendance followup task error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la tarea interna.'];
}
