<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_pool_tetris.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$eventId = (int) ($_POST['event_id'] ?? 0);
$studentId = (int) ($_POST['student_id'] ?? 0);

if ($eventId <= 0 || $studentId <= 0) {
    return ['ok' => false, 'error' => 'Datos inválidos para quitar alumno.'];
}

try {
    $stmt = $pdo->prepare("
        DELETE FROM mod_water_block_students
        WHERE calendar_event_id = :calendar_event_id
          AND student_id = :student_id
    ");
    $stmt->execute([
        ':calendar_event_id' => $eventId,
        ':student_id' => $studentId,
    ]);
    return ['ok' => true, 'message' => 'Alumno quitado del bloque.'];
} catch (Throwable $e) {
    error_log('school_water unassign_student_block error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo quitar el alumno del bloque.'];
}
