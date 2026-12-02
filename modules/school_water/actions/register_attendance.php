<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_alumnos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * HTMX Action: Registrar Asistencia
 * @var PDO $pdo
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;

$studentId = (int)($_POST['student_id'] ?? 0);
$status = trim((string)($_POST['attendance_status'] ?? ''));

$validStatuses = ['presente', 'falta', 'justificada'];

if ($studentId > 0 && in_array($status, $validStatuses, true)) {
    try {
        // Insertamos o actualizamos la asistencia para HOY.
        // Asumimos 1 registro por alumno por día en la tabla.
        $today = date('Y-m-d');
        
        $stmtCheck = $pdo->prepare("SELECT id FROM mod_water_attendance WHERE student_id = ? AND attendance_date = ?");
        $stmtCheck->execute([$studentId, $today]);
        $existing = $stmtCheck->fetchColumn();

        if ($existing) {
            $stmtUpdate = $pdo->prepare("UPDATE mod_water_attendance SET attendance_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmtUpdate->execute([$status, $existing]);
        } else {
            $stmtInsert = $pdo->prepare("INSERT INTO mod_water_attendance (student_id, attendance_date, attendance_status, created_at, updated_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            $stmtInsert->execute([$studentId, $today, $status]);
        }
        
        $module_action_result = [
            'ok' => true,
            'message' => 'Asistencia (' . $status . ') registrada correctamente para hoy.'
        ];
    } catch (Throwable $e) {
        $module_action_result = [
            'ok' => false,
            'error' => 'Error al registrar la asistencia: ' . $e->getMessage()
        ];
    }
} else {
    $module_action_result = [
        'ok' => false,
        'error' => 'Datos inválidos.'
    ];
}

return $module_action_result;
