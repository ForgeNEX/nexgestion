<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';

/** @var PDO $pdo */
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

const SWIM_DEBUG_TAG = '[DEBUG NATACION 2026]';

/** @return int */
function swimDebugClient(PDO $pdo, array $data): int
{
    $existing = $pdo->prepare('SELECT id FROM clients WHERE email = :email LIMIT 1');
    $existing->execute([':email' => $data[':email']]);
    $id = (int) ($existing->fetchColumn() ?: 0);

    if ($id > 0) {
        $update = $pdo->prepare('UPDATE clients SET name = :name, first_name = :first_name, last_name1 = :last_name1, phone = :phone, lead_notes = :lead_notes WHERE id = :id');
        $update->execute([
            ':name' => $data[':name'], ':first_name' => $data[':first_name'], ':last_name1' => $data[':last_name1'],
            ':phone' => $data[':phone'], ':lead_notes' => $data[':lead_notes'], ':id' => $id,
        ]);
        return $id;
    }

    $insert = $pdo->prepare("INSERT INTO clients (name, first_name, last_name1, client_type, lifecycle_stage, country, phone, email, marketing_consent_status, lead_notes, created_at) VALUES (:name, :first_name, :last_name1, 'persona', 'cliente', 'España', :phone, :email, 'unknown', :lead_notes, CURRENT_TIMESTAMP)");
    $insert->execute($data);
    return (int) $pdo->lastInsertId();
}

/** @return int */
function swimDebugStudent(PDO $pdo, int $clientId, array $data): int
{
    $find = $pdo->prepare('SELECT id FROM mod_swim_students WHERE notes = :notes LIMIT 1');
    $find->execute([':notes' => $data[':notes']]);
    $id = (int) ($find->fetchColumn() ?: 0);
    $params = $data + [':payer_client_id' => $clientId, ':crm_client_id' => $clientId];

    if ($id > 0) {
        $update = $pdo->prepare('UPDATE mod_swim_students SET payer_client_id = :payer_client_id, crm_client_id = :crm_client_id, first_name = :first_name, last_name = :last_name, birth_date = :birth_date, age_years = :age_years, category = :category, experience_level = :experience_level, requested_days_json = :requested_days_json, requested_time_start = :requested_time_start, requested_time_end = :requested_time_end, payment_status = :payment_status, monthly_fee_cents = :monthly_fee_cents, is_active = 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $update->execute([
            ':payer_client_id' => $clientId, ':crm_client_id' => $clientId, ':first_name' => $data[':first_name'], ':last_name' => $data[':last_name'], ':birth_date' => $data[':birth_date'],
            ':age_years' => $data[':age_years'], ':category' => $data[':category'], ':experience_level' => $data[':experience_level'],
            ':requested_days_json' => $data[':requested_days_json'], ':requested_time_start' => $data[':requested_time_start'], ':requested_time_end' => $data[':requested_time_end'],
            ':payment_status' => $data[':payment_status'], ':monthly_fee_cents' => $data[':monthly_fee_cents'], ':id' => $id,
        ]);
        return $id;
    }

    $insert = $pdo->prepare('INSERT INTO mod_swim_students (payer_client_id, crm_client_id, first_name, last_name, birth_date, age_years, category, experience_level, requested_days_json, requested_time_start, requested_time_end, payment_status, monthly_fee_cents, is_active, notes, created_at, updated_at) VALUES (:payer_client_id, :crm_client_id, :first_name, :last_name, :birth_date, :age_years, :category, :experience_level, :requested_days_json, :requested_time_start, :requested_time_end, :payment_status, :monthly_fee_cents, 1, :notes, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $insert->execute($params);
    return (int) $pdo->lastInsertId();
}

function swimDebugGroup(PDO $pdo, ?int $teacherId, array $data): int
{
    $find = $pdo->prepare('SELECT id FROM mod_swim_groups WHERE code = :code LIMIT 1');
    $find->execute([':code' => $data[':code']]);
    $id = (int) ($find->fetchColumn() ?: 0);
    $params = $data + [':teacher_id' => $teacherId];
    if ($id > 0) {
        $update = $pdo->prepare('UPDATE mod_swim_groups SET name = :name, season_label = :season_label, modality = :modality, program_code = :program_code, teacher_user_id = :teacher_id, capacity = :capacity, category = :category, experience_level = :experience_level, resource_label = :resource_label, status = \'active\', updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $update->execute([
            ':name' => $data[':name'], ':season_label' => $data[':season_label'], ':modality' => $data[':modality'], ':program_code' => $data[':program_code'],
            ':teacher_id' => $teacherId, ':capacity' => $data[':capacity'], ':category' => $data[':category'], ':experience_level' => $data[':experience_level'],
            ':resource_label' => $data[':resource_label'], ':id' => $id,
        ]);
        return $id;
    }
    $insert = $pdo->prepare("INSERT INTO mod_swim_groups (code, name, season_label, modality, program_code, teacher_user_id, capacity, category, experience_level, resource_label, attendance_grace_minutes, status, created_at, updated_at) VALUES (:code, :name, :season_label, :modality, :program_code, :teacher_id, :capacity, :category, :experience_level, :resource_label, 15, 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
    $insert->execute($params);
    return (int) $pdo->lastInsertId();
}

$pdo->beginTransaction();
try {
    $actorId = (int) ($pdo->query("SELECT id FROM users WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);
    $teacherId = $actorId > 0 ? $actorId : null;
    $families = [
        ['client' => ['name' => 'DEBUG NATACIÓN · Familia Azul', 'first_name' => 'Familia', 'last_name1' => 'Azul', 'phone' => '+34 600 000 101', 'email' => 'debug.natacion.azul@example.test', 'lead_notes' => SWIM_DEBUG_TAG], 'student' => ['first_name' => 'Alex', 'last_name' => 'Azul', 'birth_date' => '2016-05-12', 'age_years' => 10, 'category' => 'nino', 'experience_level' => 'iniciacion', 'requested_days_json' => '["L","X"]', 'requested_time_start' => '17:00:00', 'requested_time_end' => '19:00:00', 'payment_status' => 'pagado', 'monthly_fee_cents' => 4800, 'notes' => SWIM_DEBUG_TAG . ' alumno azul']],
        ['client' => ['name' => 'DEBUG NATACIÓN · Familia Verde', 'first_name' => 'Familia', 'last_name1' => 'Verde', 'phone' => '+34 600 000 102', 'email' => 'debug.natacion.verde@example.test', 'lead_notes' => SWIM_DEBUG_TAG], 'student' => ['first_name' => 'Blanca', 'last_name' => 'Verde', 'birth_date' => '2013-09-22', 'age_years' => 12, 'category' => 'nino', 'experience_level' => 'intermedio', 'requested_days_json' => '["M","J"]', 'requested_time_start' => '17:00:00', 'requested_time_end' => '19:00:00', 'payment_status' => 'pendiente', 'monthly_fee_cents' => 5200, 'notes' => SWIM_DEBUG_TAG . ' alumna verde']],
        ['client' => ['name' => 'DEBUG NATACIÓN · Familia Coral', 'first_name' => 'Familia', 'last_name1' => 'Coral', 'phone' => '+34 600 000 103', 'email' => 'debug.natacion.coral@example.test', 'lead_notes' => SWIM_DEBUG_TAG], 'student' => ['first_name' => 'Ciro', 'last_name' => 'Coral', 'birth_date' => '2009-02-03', 'age_years' => 17, 'category' => 'adolescente', 'experience_level' => 'avanzado', 'requested_days_json' => '["L","V"]', 'requested_time_start' => '18:00:00', 'requested_time_end' => '20:00:00', 'payment_status' => 'fallido', 'monthly_fee_cents' => 5900, 'notes' => SWIM_DEBUG_TAG . ' alumno coral']],
        ['client' => ['name' => 'DEBUG NATACIÓN · Diana Adultos', 'first_name' => 'Diana', 'last_name1' => 'Debug', 'phone' => '+34 600 000 104', 'email' => 'debug.natacion.adultos@example.test', 'lead_notes' => SWIM_DEBUG_TAG], 'student' => ['first_name' => 'Diana', 'last_name' => 'Adultos', 'birth_date' => '1988-07-19', 'age_years' => 38, 'category' => 'adulto', 'experience_level' => 'intermedio', 'requested_days_json' => '["M","J"]', 'requested_time_start' => '19:00:00', 'requested_time_end' => '21:00:00', 'payment_status' => 'pagado', 'monthly_fee_cents' => 6500, 'notes' => SWIM_DEBUG_TAG . ' alumna adultos']],
        ['client' => ['name' => 'DEBUG NATACIÓN · Familia Espera', 'first_name' => 'Familia', 'last_name1' => 'Espera', 'phone' => '+34 600 000 105', 'email' => 'debug.natacion.espera@example.test', 'lead_notes' => SWIM_DEBUG_TAG], 'student' => ['first_name' => 'Elena', 'last_name' => 'Espera', 'birth_date' => '2017-11-01', 'age_years' => 8, 'category' => 'nino', 'experience_level' => 'sin_experiencia', 'requested_days_json' => '["S"]', 'requested_time_start' => '10:00:00', 'requested_time_end' => '12:00:00', 'payment_status' => 'pendiente', 'monthly_fee_cents' => 4500, 'notes' => SWIM_DEBUG_TAG . ' alumna espera']],
    ];

    $studentIds = [];
    foreach ($families as $index => $family) {
        $clientId = swimDebugClient($pdo, array_combine(array_map(static fn(string $key): string => ':' . $key, array_keys($family['client'])), array_values($family['client'])) ?: []);
        $studentData = array_combine(array_map(static fn(string $key): string => ':' . $key, array_keys($family['student'])), array_values($family['student'])) ?: [];
        $studentId = swimDebugStudent($pdo, $clientId, $studentData);
        $studentIds[$index] = $studentId;
        if ((int) $family['student']['age_years'] < 18) {
            $guardian = $pdo->prepare("INSERT INTO mod_swim_student_guardians (student_id, guardian_client_id, relationship_type, authority_status, is_payer, verified_at, verified_by_user_id, created_at, updated_at) VALUES (:student_id, :client_id, 'parent', 'verified', 1, CURRENT_TIMESTAMP, :actor_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE authority_status = 'verified', is_payer = 1, verified_at = CURRENT_TIMESTAMP, verified_by_user_id = VALUES(verified_by_user_id), updated_at = CURRENT_TIMESTAMP");
            $guardian->execute([':student_id' => $studentId, ':client_id' => $clientId, ':actor_id' => $teacherId]);
        }
    }

    if ($teacherId !== null) {
        $pdo->prepare("INSERT INTO mod_swim_teacher_meta (user_id, color_hex, specialties_json, is_pool_enabled, notes, created_at, updated_at) VALUES (:user_id, '#2563eb', '[\"nino\",\"adolescente\",\"adulto\"]', 1, :notes, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE is_pool_enabled = 1, specialties_json = VALUES(specialties_json), updated_at = CURRENT_TIMESTAMP")
            ->execute([':user_id' => $teacherId, ':notes' => SWIM_DEBUG_TAG]);
    }

    $courseGroup = swimDebugGroup($pdo, $teacherId, [':code' => 'DEBUG-NAT-CURSO', ':name' => 'DEBUG NATACIÓN · Curso infantil', ':season_label' => '2026', ':modality' => 'curso', ':program_code' => 'natacion', ':capacity' => 8, ':category' => 'nino', ':experience_level' => 'iniciacion', ':resource_label' => 'Calle 1']);
    $adultGroup = swimDebugGroup($pdo, $teacherId, [':code' => 'DEBUG-NAT-ADULT', ':name' => 'DEBUG NATACIÓN · Adultos', ':season_label' => '2026', ':modality' => 'intensivo', ':program_code' => 'adultos', ':capacity' => 6, ':category' => 'adulto', ':experience_level' => 'intermedio', ':resource_label' => 'Calle 2']);

    $enroll = $pdo->prepare("INSERT INTO mod_swim_enrollments (student_id, group_id, modality, program_code, starts_on, status, created_by_user_id, created_at, updated_at) VALUES (:student_id, :group_id, :modality, :program_code, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), 'active', :actor_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE status = 'active', modality = VALUES(modality), program_code = VALUES(program_code), updated_at = CURRENT_TIMESTAMP");
    foreach ([[$studentIds[0], $courseGroup, 'curso', 'natacion'], [$studentIds[1], $courseGroup, 'curso', 'natacion'], [$studentIds[2], $courseGroup, 'curso', 'natacion'], [$studentIds[3], $adultGroup, 'intensivo', 'adultos']] as [$studentId, $groupId, $modality, $program]) {
        $enroll->execute([':student_id' => $studentId, ':group_id' => $groupId, ':modality' => $modality, ':program_code' => $program, ':actor_id' => $teacherId]);
    }

    $sessionLookup = $pdo->prepare('SELECT id FROM mod_swim_sessions WHERE group_id = :group_id AND starts_at = :starts_at LIMIT 1');
    $sessionInsert = $pdo->prepare("INSERT INTO mod_swim_sessions (group_id, teacher_user_id, starts_at, ends_at, status, created_by_user_id, created_at, updated_at) VALUES (:group_id, :teacher_id, :starts_at, :ends_at, 'scheduled', :actor_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
    $attendance = $pdo->prepare("INSERT INTO mod_swim_session_attendance (session_id, student_id, attendance_status, source, recorded_at, created_at, updated_at) VALUES (:session_id, :student_id, :status, 'staff', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE attendance_status = VALUES(attendance_status), source = 'staff', recorded_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP");
    $sessionIds = [];
    foreach ([[0, $courseGroup], [7, $courseGroup], [14, $courseGroup], [0, $adultGroup]] as [$daysAgo, $groupId]) {
        $start = (new DateTimeImmutable('today 17:00:00'))->modify('-' . $daysAgo . ' days');
        if ($groupId === $adultGroup) $start = $start->setTime(19, 0);
        $end = $start->modify('+1 hour');
        $sessionLookup->execute([':group_id' => $groupId, ':starts_at' => $start->format('Y-m-d H:i:s')]);
        $sessionId = (int) ($sessionLookup->fetchColumn() ?: 0);
        if ($sessionId === 0) {
            $sessionInsert->execute([':group_id' => $groupId, ':teacher_id' => $teacherId, ':starts_at' => $start->format('Y-m-d H:i:s'), ':ends_at' => $end->format('Y-m-d H:i:s'), ':actor_id' => $teacherId]);
            $sessionId = (int) $pdo->lastInsertId();
        }
        $sessionIds[] = $sessionId;
    }
    foreach ([[0, $studentIds[0], 'falta'], [0, $studentIds[1], 'justificada'], [0, $studentIds[2], 'presente'], [1, $studentIds[0], 'falta'], [1, $studentIds[1], 'presente'], [2, $studentIds[0], 'justificada'], [2, $studentIds[2], 'falta'], [3, $studentIds[3], 'presente']] as [$sessionIndex, $studentId, $status]) {
        $attendance->execute([':session_id' => $sessionIds[$sessionIndex], ':student_id' => $studentId, ':status' => $status]);
    }

    $incident = $pdo->prepare("INSERT INTO mod_swim_operational_incidents (category, title, description, status, assigned_user_id, created_by_user_id, created_at, updated_at) SELECT :category, :title, :description, :status, :assigned_user_id, :actor_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM mod_swim_operational_incidents WHERE title = :title_check)");
    foreach ([['material', 'DEBUG NATACIÓN · Revisión de material', 'Comprobar disponibilidad de tablas y churros antes de la sesión.', 'abierta'], ['organizacion', 'DEBUG NATACIÓN · Ajuste de calle', 'Revisar la distribución operativa de calles para el grupo de adultos.', 'en_progreso']] as [$category, $title, $description, $status]) {
        $incident->execute([':category' => $category, ':title' => $title, ':description' => $description, ':status' => $status, ':assigned_user_id' => $teacherId, ':actor_id' => $teacherId, ':title_check' => $title]);
    }

    if ($teacherId !== null) {
        $availability = $pdo->prepare("INSERT INTO mod_swim_teacher_availability (user_id, day_of_week, start_time, end_time, valid_from, is_active, created_by_user_id, created_at, updated_at) SELECT :user_id, 1, '16:00:00', '21:00:00', DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), 1, :actor_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM mod_swim_teacher_availability WHERE user_id = :user_id_check AND day_of_week = 1 AND start_time = '16:00:00' AND end_time = '21:00:00')");
        $availability->execute([':user_id' => $teacherId, ':actor_id' => $teacherId, ':user_id_check' => $teacherId]);
    }

    $pdo->commit();
    printf("Datos DEBUG NATACIÓN listos: %d clientes, %d alumnos (%d matriculados), 2 grupos, %d sesiones e incidencias operativas.\n", count($families), count($studentIds), 4, count($sessionIds));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'No se pudieron crear los datos DEBUG NATACIÓN: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
