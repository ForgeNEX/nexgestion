<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_cribado.ejecutar'], ['POST']);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$weekInput = trim((string) ($_POST['week'] ?? date('Y-m-d')));
try { $weekStart = (new DateTimeImmutable($weekInput))->modify('monday this week'); } catch (Throwable) { $weekStart = new DateTimeImmutable('monday this week'); }
$dayNumbers = ['L' => 1, 'M' => 2, 'X' => 3, 'J' => 4, 'V' => 5, 'S' => 6];

try {
    $pdo->beginTransaction();

    $pdo->exec("DELETE FROM mod_water_sandbox_assignments WHERE sandbox_block_id IN (SELECT id FROM mod_water_sandbox_blocks WHERE is_frozen = 0)");
    $pdo->exec('DELETE FROM mod_water_sandbox_excedentes');

    $blockStmt = $pdo->query("SELECT b.id, b.staff_user_id, b.day_of_week, b.start_time, b.end_time, b.capacity, b.allowed_categories_json, b.is_frozen, COALESCE(m.specialties_json, '[]') AS specialties_json FROM mod_water_sandbox_blocks b LEFT JOIN mod_water_teacher_meta m ON m.user_id = b.staff_user_id AND m.is_pool_enabled = 1 ORDER BY b.day_of_week, b.start_time, b.id");
    $blocks = $blockStmt ? $blockStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $countStmt = $pdo->query('SELECT sandbox_block_id, COUNT(*) AS total FROM mod_water_sandbox_assignments GROUP BY sandbox_block_id');
    $assignedByBlock = [];
    foreach (($countStmt ? $countStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $countRow) $assignedByBlock[(int) $countRow['sandbox_block_id']] = (int) $countRow['total'];
    foreach ($blocks as &$block) {
        $block['assigned_count'] = $assignedByBlock[(int) $block['id']] ?? 0;
        $block['specialties'] = array_map('strtolower', json_decode((string) ($block['specialties_json'] ?? '[]'), true) ?: []);
        $block['allowed_categories'] = array_map('strtolower', json_decode((string) ($block['allowed_categories_json'] ?? '[]'), true) ?: []);
    }
    unset($block);

    $studentStmt = $pdo->query("SELECT s.id, s.category, s.requested_days_json, s.requested_time_start, s.requested_time_end FROM mod_water_students s LEFT JOIN mod_water_block_students production ON production.student_id = s.id LEFT JOIN mod_water_sandbox_assignments frozen_assignment ON frozen_assignment.student_id = s.id AND frozen_assignment.sandbox_block_id IN (SELECT id FROM mod_water_sandbox_blocks WHERE is_frozen = 1) WHERE s.is_active = 1 AND production.id IS NULL AND frozen_assignment.id IS NULL ORDER BY s.created_at, s.id");
    $students = $studentStmt ? $studentStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $insertAssignment = $pdo->prepare('INSERT INTO mod_water_sandbox_assignments (sandbox_block_id, student_id) VALUES (:block_id, :student_id)');
    $insertExcess = $pdo->prepare('INSERT INTO mod_water_sandbox_excedentes (student_id, reject_reason) VALUES (:student_id, :reason)');
    $availability = $pdo->prepare('SELECT 1 FROM mod_water_teacher_availability WHERE user_id = :user_id AND day_of_week = :day AND is_active = 1 AND valid_from <= :proposal_date AND (valid_until IS NULL OR valid_until >= :proposal_date) AND start_time <= :start_time AND end_time >= :end_time LIMIT 1');
    $assignedStudents = 0;
    $unassignedStudents = 0;

    foreach ($students as $student) {
        $requestedDays = array_values(array_intersect(array_keys($dayNumbers), json_decode((string) ($student['requested_days_json'] ?? '[]'), true) ?: []));
        if ($requestedDays === []) {
            $insertExcess->execute([':student_id' => (int) $student['id'], ':reason' => 'Sin disponibilidad semanal indicada.']);
            $unassignedStudents++;
            continue;
        }
        $category = strtolower(trim((string) ($student['category'] ?? '')));
        $assignedDays = [];
        $reasons = [];
        foreach ($requestedDays as $requestedDay) {
            $dayHadBlock = $dayHadTime = $dayHadSpecialty = $dayHadAvailability = false;
            foreach ($blocks as $key => $block) {
                if ((int) $block['is_frozen'] === 1 || (string) $block['day_of_week'] !== $requestedDay || (int) $block['staff_user_id'] <= 0) continue;
                $dayHadBlock = true;
                if (((string) ($student['requested_time_start'] ?? '') !== '' && (string) $block['end_time'] <= (string) $student['requested_time_start']) || ((string) ($student['requested_time_end'] ?? '') !== '' && (string) $block['start_time'] >= (string) $student['requested_time_end'])) continue;
                $dayHadTime = true;
                if (($block['specialties'] !== [] && !in_array($category, $block['specialties'], true)) || ($block['allowed_categories'] !== [] && !in_array($category, $block['allowed_categories'], true))) continue;
                $dayHadSpecialty = true;
                $proposalDate = $weekStart->modify('+' . ($dayNumbers[$requestedDay] - 1) . ' days')->format('Y-m-d');
                $availability->execute([':user_id' => (int) $block['staff_user_id'], ':day' => $dayNumbers[$requestedDay], ':proposal_date' => $proposalDate, ':start_time' => (string) $block['start_time'], ':end_time' => (string) $block['end_time']]);
                if (!$availability->fetchColumn()) continue;
                $dayHadAvailability = true;
                if ((int) $block['assigned_count'] >= (int) $block['capacity']) continue;
                $insertAssignment->execute([':block_id' => (int) $block['id'], ':student_id' => (int) $student['id']]);
                $blocks[$key]['assigned_count']++;
                $assignedDays[] = $requestedDay;
                break;
            }
            if (!in_array($requestedDay, $assignedDays, true)) {
                $reasons[] = !$dayHadBlock ? $requestedDay . ': sin bloque operativo' : (!$dayHadTime ? $requestedDay . ': horario incompatible' : (!$dayHadSpecialty ? $requestedDay . ': especialidad no compatible' : (!$dayHadAvailability ? $requestedDay . ': profesor no disponible' : $requestedDay . ': capacidad completa')));
            }
        }
        if ($assignedDays !== []) $assignedStudents++;
        if (count($assignedDays) !== count($requestedDays)) {
            $insertExcess->execute([':student_id' => (int) $student['id'], ':reason' => mb_substr(implode('; ', $reasons), 0, 255, 'UTF-8')]);
            if ($assignedDays === []) $unassignedStudents++;
        }
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Propuesta recalculada. Ubicados: ' . $assignedStudents . '. Sin encaje: ' . $unassignedStudents . '. Las columnas congeladas se conservaron.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('school_water run cribado error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo recalcular la propuesta.'];
}
