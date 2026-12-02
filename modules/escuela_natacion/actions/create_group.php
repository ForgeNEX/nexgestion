<?php
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/SwimOperations.php';

use App\Modules\EscuelaNatacion\SwimOperations;

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$code = strtoupper(trim((string) ($_POST['code'] ?? '')));
$name = trim((string) ($_POST['name'] ?? ''));
$season = trim((string) ($_POST['season_label'] ?? ''));
$teacherId = (int) ($_POST['teacher_user_id'] ?? 0);
$capacity = max(1, min(50, (int) ($_POST['capacity'] ?? 1)));
$day = (int) ($_POST['day_of_week'] ?? 0);
$start = trim((string) ($_POST['start_time'] ?? ''));
$end = trim((string) ($_POST['end_time'] ?? ''));
$validFrom = trim((string) ($_POST['valid_from'] ?? ''));
$category = strtolower(trim((string) ($_POST['category'] ?? '')));
$level = strtolower(trim((string) ($_POST['experience_level'] ?? '')));
$modality = strtolower(trim((string) ($_POST['modality'] ?? 'curso')));
$program = strtolower(trim((string) ($_POST['program_code'] ?? 'natacion')));

if (!preg_match('/^[A-Z0-9_-]{2,64}$/', $code) || $name === '' || $season === '' || $teacherId <= 0
    || $day < 1 || $day > 6 || !preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)
    || $end <= $start || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validFrom)
    || !SwimOperations::isAllowedModality($modality) || !SwimOperations::isAllowedProgram($program)
    || !SwimOperations::isAllowedOperationalCategory($category)) {
    return ['ok' => false, 'error' => 'Datos de grupo u horario inválidos.'];
}

try {
    $teacher = $pdo->prepare('SELECT u.id FROM users u INNER JOIN mod_swim_teacher_meta tm ON tm.user_id = u.id AND tm.is_pool_enabled = 1 WHERE u.id = :id AND u.status = :status');
    $teacher->execute([':id' => $teacherId, ':status' => 'active']);
    if (!$teacher->fetchColumn()) return ['ok' => false, 'error' => 'El profesor no está habilitado para natación.'];

    $pdo->beginTransaction();
    $insertGroup = $pdo->prepare('INSERT INTO mod_swim_groups (code, name, season_label, modality, program_code, teacher_user_id, capacity, category, experience_level, created_by_user_id, created_at, updated_at) VALUES (:code, :name, :season, :modality, :program, :teacher, :capacity, :category, :level, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $insertGroup->execute([
        ':code' => $code, ':name' => mb_substr($name, 0, 160), ':season' => mb_substr($season, 0, 80),
        ':modality' => $modality, ':program' => $program, ':teacher' => $teacherId, ':capacity' => $capacity, ':category' => $category !== '' ? $category : null,
        ':level' => $level !== '' ? $level : null, ':created_by' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
    ]);
    $groupId = (int) $pdo->lastInsertId();
    $schedule = $pdo->prepare('INSERT INTO mod_swim_group_schedules (group_id, day_of_week, start_time, end_time, valid_from, created_at, updated_at) VALUES (:group_id, :day, :start, :end, :valid_from, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $schedule->execute([':group_id' => $groupId, ':day' => $day, ':start' => $start . ':00', ':end' => $end . ':00', ':valid_from' => $validFrom]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Grupo y horario semanal creados.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion create_group error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el grupo.'];
}
