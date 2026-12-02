<?php
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/SwimOperations.php';

use App\Modules\EscuelaNatacion\SwimOperations;

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$studentId = (int) ($_POST['student_id'] ?? 0);
$groupId = (int) ($_POST['group_id'] ?? 0);
$startsOn = trim((string) ($_POST['starts_on'] ?? date('Y-m-d')));
if ($studentId <= 0 || $groupId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startsOn)) return ['ok' => false, 'error' => 'Matrícula inválida.'];

try {
    $student = $pdo->prepare('SELECT id, age_years FROM mod_swim_students WHERE id = :id AND is_active = 1');
    $student->execute([':id' => $studentId]);
    $studentRow = $student->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$studentRow) return ['ok' => false, 'error' => 'Alumno no activo.'];
    if ((int) ($studentRow['age_years'] ?? 0) < 18) {
        $guardian = $pdo->prepare("SELECT id FROM mod_swim_student_guardians WHERE student_id = :student_id AND authority_status = 'verified' LIMIT 1");
        $guardian->execute([':student_id' => $studentId]);
        if (!$guardian->fetchColumn()) return ['ok' => false, 'error' => 'Debe verificarse un tutor legal antes de matricular a un menor.'];
    }
    $group = $pdo->prepare("SELECT id, capacity, modality, program_code FROM mod_swim_groups WHERE id = :id AND status = 'active'");
    $group->execute([':id' => $groupId]);
    $groupRow = $group->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$groupRow) return ['ok' => false, 'error' => 'Grupo no activo.'];
    $modality = strtolower((string) ($groupRow['modality'] ?? ''));
    $program = strtolower((string) ($groupRow['program_code'] ?? ''));
    if (!SwimOperations::isAllowedModality($modality) || !SwimOperations::isAllowedProgram($program)) {
        return ['ok' => false, 'error' => 'El grupo utiliza una modalidad o programa no permitido.'];
    }
    $count = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_enrollments WHERE group_id = :group_id AND status = 'active' AND (ends_on IS NULL OR ends_on >= :starts_on)");
    $count->execute([':group_id' => $groupId, ':starts_on' => $startsOn]);
    if ((int) $count->fetchColumn() >= (int) $groupRow['capacity']) return ['ok' => false, 'error' => 'El grupo ya ha alcanzado su capacidad.'];
    $insert = $pdo->prepare("INSERT INTO mod_swim_enrollments (student_id, group_id, modality, program_code, starts_on, created_by_user_id, created_at, updated_at) VALUES (:student_id, :group_id, :modality, :program, :starts_on, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
    $insert->execute([':student_id' => $studentId, ':group_id' => $groupId, ':modality' => $modality, ':program' => $program, ':starts_on' => $startsOn, ':created_by' => (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    return ['ok' => true, 'message' => 'Alumno matriculado en el grupo.'];
} catch (Throwable $e) {
    error_log('escuela_natacion enroll_student error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la matrícula.'];
}
