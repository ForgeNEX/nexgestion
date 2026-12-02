<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_audit.php';
require_once __DIR__ . '/_identity.php';
require_once __DIR__ . '/_validation.php';

require_once __DIR__ . '/_guard.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

fichador_ensure_schema($pdo);

$adminUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$op = strtolower(trim((string) ($_POST['op'] ?? '')));
$driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
$forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';

if ($op === '') {
    return ['ok' => false, 'error' => 'Operación administrativa no indicada.'];
}

try {
    if ($op === 'save_schedule') {
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $start = trim((string) ($_POST['start_time'] ?? '09:00'));
        $end = trim((string) ($_POST['end_time'] ?? '18:00'));
        $splitStart = trim((string) ($_POST['split_start_time'] ?? ''));
        $splitEnd = trim((string) ($_POST['split_end_time'] ?? ''));
        $break = max(0, min(240, (int) ($_POST['break_minutes'] ?? 0)));
        $breakIsPaid = (int) ($_POST['break_is_paid'] ?? 0) === 1 ? 1 : 0;
        $customIntervals = fichador_parse_schedule_intervals((string) ($_POST['custom_intervals'] ?? ''));
        $tol = max(0, min(240, (int) ($_POST['tolerance_minutes'] ?? 10)));
        $night = isset($_POST['is_night_shift']) && (int) $_POST['is_night_shift'] === 1 ? 1 : 0;
        $active = isset($_POST['is_active']) && (int) $_POST['is_active'] === 0 ? 0 : 1;

        if ($name === '' || !fichador_valid_time($start) || !fichador_valid_time($end) || $customIntervals === null) {
            return ['ok' => false, 'error' => 'Datos de horario inválidos.'];
        }
        // Segundo tramo (jornada partida): opcional, pero si se rellena uno hay que rellenar el otro.
        if (($splitStart !== '' || $splitEnd !== '')
            && (!fichador_valid_time($splitStart) || !fichador_valid_time($splitEnd))) {
            return ['ok' => false, 'error' => 'Segundo tramo (jornada partida) incompleto o inválido: rellena entrada y salida.'];
        }
        if ($customIntervals === [] && $night === 0 && $end <= $start) {
            return ['ok' => false, 'error' => 'La hora de fin debe ser posterior a la de inicio salvo en turnos nocturnos.'];
        }
        if ($customIntervals === [] && $splitStart !== '' && ($night === 1 || $splitStart < $end || $splitEnd <= $splitStart)) {
            return ['ok' => false, 'error' => 'Los tramos de la jornada partida se solapan o no están ordenados.'];
        }
        $splitStart = $splitStart !== '' ? $splitStart : null;
        $splitEnd = $splitEnd !== '' ? $splitEnd : null;

        $pdo->beginTransaction();
        $beforeState = null;
        if ($scheduleId > 0) {
            $b = $pdo->prepare('SELECT * FROM time_clock_schedules WHERE id = :id LIMIT 1' . $forUpdate);
            $b->execute([':id' => $scheduleId]);
            $beforeState = $b->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($beforeState === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'La plantilla de horario ya no existe.'];
            }
        }

        if ($scheduleId > 0) {
            $stmt = $pdo->prepare('
                UPDATE time_clock_schedules
                SET name = :name, start_time = :start_time, end_time = :end_time,
                    split_start_time = :split_start_time, split_end_time = :split_end_time,
                    break_minutes = :break_minutes, break_is_paid = :break_is_paid, intervals_json = :intervals_json, tolerance_minutes = :tolerance_minutes,
                    is_night_shift = :is_night_shift, is_active = :is_active, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $stmt->execute([
                ':name' => mb_substr($name, 0, 120, 'UTF-8'),
                ':start_time' => $start,
                ':end_time' => $end,
                ':split_start_time' => $splitStart,
                ':split_end_time' => $splitEnd,
                ':break_minutes' => $break,
                ':break_is_paid' => $breakIsPaid,
                ':intervals_json' => $customIntervals !== [] ? json_encode($customIntervals, JSON_THROW_ON_ERROR) : null,
                ':tolerance_minutes' => $tol,
                ':is_night_shift' => $night,
                ':is_active' => $active,
                ':id' => $scheduleId,
            ]);
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO time_clock_schedules
                (name, start_time, end_time, split_start_time, split_end_time, break_minutes, break_is_paid, intervals_json, tolerance_minutes, is_night_shift, is_active, created_by)
                VALUES
                (:name, :start_time, :end_time, :split_start_time, :split_end_time, :break_minutes, :break_is_paid, :intervals_json, :tolerance_minutes, :is_night_shift, :is_active, :created_by)
            ');
            $stmt->execute([
                ':name' => mb_substr($name, 0, 120, 'UTF-8'),
                ':start_time' => $start,
                ':end_time' => $end,
                ':split_start_time' => $splitStart,
                ':split_end_time' => $splitEnd,
                ':break_minutes' => $break,
                ':break_is_paid' => $breakIsPaid,
                ':intervals_json' => $customIntervals !== [] ? json_encode($customIntervals, JSON_THROW_ON_ERROR) : null,
                ':tolerance_minutes' => $tol,
                ':is_night_shift' => $night,
                ':is_active' => $active,
                ':created_by' => $adminUserId > 0 ? $adminUserId : null,
            ]);
            $scheduleId = (int) $pdo->lastInsertId();
        }
        $a = $pdo->prepare('SELECT * FROM time_clock_schedules WHERE id = :id LIMIT 1');
        $a->execute([':id' => $scheduleId]);
        $afterState = $a->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($afterState === null) {
            throw new RuntimeException('La plantilla no quedó almacenada.');
        }
        fichador_audit_log(
            $pdo,
            'time_clock_schedules',
            $scheduleId > 0 ? (string) $scheduleId : null,
            $beforeState === null ? 'create_schedule' : 'update_schedule',
            $beforeState,
            $afterState,
            'Gestión de horario',
            $adminUserId > 0 ? $adminUserId : null
        );
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    }

    if ($op === 'delete_schedule') {
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        if ($scheduleId <= 0) {
            return ['ok' => false, 'error' => 'Plantilla de horario inválida.'];
        }

        $pdo->beginTransaction();
        $b = $pdo->prepare('SELECT * FROM time_clock_schedules WHERE id = :id LIMIT 1' . $forUpdate);
        $b->execute([':id' => $scheduleId]);
        $beforeState = $b->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($beforeState === null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'La plantilla de horario ya no existe.'];
        }

        // Sin FK en el esquema: desvincula referencias antes de borrar para que
        // el listado de empleados/turnos no arrastre un schedule_id fantasma.
        $pdo->prepare('UPDATE time_clock_staff SET schedule_id = NULL WHERE schedule_id = :id')->execute([':id' => $scheduleId]);
        $pdo->prepare('UPDATE time_clock_shifts SET schedule_id = NULL WHERE schedule_id = :id')->execute([':id' => $scheduleId]);
        $pdo->prepare('DELETE FROM time_clock_schedules WHERE id = :id')->execute([':id' => $scheduleId]);

        fichador_audit_log(
            $pdo,
            'time_clock_schedules',
            (string) $scheduleId,
            'delete_schedule',
            $beforeState,
            null,
            'Eliminación de plantilla de horario',
            $adminUserId > 0 ? $adminUserId : null
        );
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    }

    if ($op === 'save_employee') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $employeeCode = trim((string) ($_POST['employee_code'] ?? ''));
        $teamName = trim((string) ($_POST['team_name'] ?? ''));
        $contractType = trim((string) ($_POST['contract_type'] ?? ''));
        $isPartTime = (int) ($_POST['is_part_time'] ?? 0) === 1 ? 1 : 0;
        $status = strtolower(trim((string) ($_POST['employment_status'] ?? 'active')));
        $weeklyHours = (float) ($_POST['weekly_hours'] ?? 40);
        $startDate = trim((string) ($_POST['start_date'] ?? ''));
        $endDate = trim((string) ($_POST['end_date'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $legalFirstName = trim((string) ($_POST['legal_first_name'] ?? ''));
        $legalSurnames = trim((string) ($_POST['legal_surnames'] ?? ''));
        $legalDocumentType = strtolower(trim((string) ($_POST['legal_document_type'] ?? '')));
        $legalDocumentNumber = fichador_normalize_legal_document((string) ($_POST['legal_document_number'] ?? ''));
        $contactEmail = trim((string) ($_POST['contact_email'] ?? ''));
        $addressLine1 = trim((string) ($_POST['address_line1'] ?? ''));
        $addressPostalCode = trim((string) ($_POST['address_postal_code'] ?? ''));
        $addressLocality = trim((string) ($_POST['address_locality'] ?? ''));
        $addressCountryCode = strtoupper(trim((string) ($_POST['address_country_code'] ?? 'ES')));

        if ($userId <= 0 || !in_array($status, ['active', 'inactive', 'leave'], true)) {
            return ['ok' => false, 'error' => 'Empleado o estado inválido.'];
        }
        if ($weeklyHours < 0 || $weeklyHours > 80) {
            return ['ok' => false, 'error' => 'Horas semanales fuera de rango.'];
        }
        if ($startDate !== '' && !fichador_valid_date($startDate)) {
            return ['ok' => false, 'error' => 'Fecha de alta inválida.'];
        }
        if ($endDate !== '' && !fichador_valid_date($endDate)) {
            return ['ok' => false, 'error' => 'Fecha de baja inválida.'];
        }
        if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
            return ['ok' => false, 'error' => 'La fecha de baja no puede ser anterior a la fecha de alta.'];
        }
        if (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL) || $addressLine1 === '' || $addressPostalCode === '' || $addressLocality === '' || !preg_match('/^[A-Z]{2}$/', $addressCountryCode)) {
            return ['ok' => false, 'error' => 'Correo o dirección física del empleado inválidos.'];
        }
        if (!fichador_record_exists($pdo, 'users', $userId)) {
            return ['ok' => false, 'error' => 'El usuario seleccionado ya no existe.'];
        }
        if ($scheduleId > 0 && !fichador_record_exists($pdo, 'time_clock_schedules', $scheduleId)) {
            return ['ok' => false, 'error' => 'La plantilla de horario seleccionada ya no existe.'];
        }

        $pdo->beginTransaction();
        $existsStmt = $pdo->prepare('SELECT id FROM time_clock_staff WHERE user_id = :user_id LIMIT 1' . $forUpdate);
        $existsStmt->execute([':user_id' => $userId]);
        $staffId = (int) ($existsStmt->fetchColumn() ?: 0);

        $beforeState = null;
        if ($staffId > 0) {
            $b = $pdo->prepare('SELECT * FROM time_clock_staff WHERE user_id = :user_id LIMIT 1');
            $b->execute([':user_id' => $userId]);
            $beforeState = $b->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $identityIsLocked = $beforeState !== null && (string) ($beforeState['legal_identity_locked_at'] ?? '') !== '';
        if ($identityIsLocked) {
            $sameName = $legalFirstName === (string) $beforeState['legal_first_name'] && $legalSurnames === (string) $beforeState['legal_surnames'];
            $sameDocument = $legalDocumentType === (string) $beforeState['legal_document_type'] && $legalDocumentNumber === (string) $beforeState['legal_document_number'];
            $nieToDni = (string) $beforeState['legal_document_type'] === 'nie' && $legalDocumentType === 'dni' && fichador_validate_legal_document('dni', $legalDocumentNumber);
            if (!$sameName || (!$sameDocument && !$nieToDni)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'La identidad legal ya está bloqueada. Solo se permite la transición auditada de NIE a DNI.'];
            }
        } elseif ($legalFirstName === '' || $legalSurnames === '' || !fichador_validate_legal_document($legalDocumentType, $legalDocumentNumber)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Nombre, apellidos y DNI/NIE válido son obligatorios para habilitar el fichaje.'];
        }

        if ($staffId > 0) {
            $stmt = $pdo->prepare('
                UPDATE time_clock_staff
                SET employee_code = :employee_code, team_name = :team_name, contract_type = :contract_type, is_part_time = :is_part_time,
                    employment_status = :employment_status, schedule_id = :schedule_id, weekly_hours = :weekly_hours,
                    start_date = :start_date, end_date = :end_date, notes = :notes,
                    legal_first_name = :legal_first_name, legal_surnames = :legal_surnames,
                    legal_document_type = :legal_document_type, legal_document_number = :legal_document_number,
                    legal_identity_locked_at = COALESCE(legal_identity_locked_at, CURRENT_TIMESTAMP),
                    contact_email = :contact_email, address_line1 = :address_line1, address_postal_code = :address_postal_code,
                    address_locality = :address_locality, address_country_code = :address_country_code, updated_at = CURRENT_TIMESTAMP
                WHERE user_id = :user_id
            ');
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO time_clock_staff
                (user_id, legal_first_name, legal_surnames, legal_document_type, legal_document_number, legal_identity_locked_at, contact_email, address_line1, address_postal_code, address_locality, address_country_code, employee_code, team_name, contract_type, is_part_time, employment_status, schedule_id, weekly_hours, start_date, end_date, notes)
                VALUES
                (:user_id, :legal_first_name, :legal_surnames, :legal_document_type, :legal_document_number, CURRENT_TIMESTAMP, :contact_email, :address_line1, :address_postal_code, :address_locality, :address_country_code, :employee_code, :team_name, :contract_type, :is_part_time, :employment_status, :schedule_id, :weekly_hours, :start_date, :end_date, :notes)
            ');
        }

        $stmt->execute([
            ':user_id' => $userId,
            ':legal_first_name' => $legalFirstName !== '' ? mb_substr($legalFirstName, 0, 120, 'UTF-8') : ($beforeState['legal_first_name'] ?? null),
            ':legal_surnames' => $legalSurnames !== '' ? mb_substr($legalSurnames, 0, 180, 'UTF-8') : ($beforeState['legal_surnames'] ?? null),
            ':legal_document_type' => $legalDocumentType !== '' ? $legalDocumentType : ($beforeState['legal_document_type'] ?? null),
            ':legal_document_number' => $legalDocumentNumber !== '' ? $legalDocumentNumber : ($beforeState['legal_document_number'] ?? null),
            ':contact_email' => mb_substr($contactEmail, 0, 190, 'UTF-8'),
            ':address_line1' => mb_substr($addressLine1, 0, 190, 'UTF-8'),
            ':address_postal_code' => mb_substr($addressPostalCode, 0, 16, 'UTF-8'),
            ':address_locality' => mb_substr($addressLocality, 0, 120, 'UTF-8'),
            ':address_country_code' => $addressCountryCode,
            ':employee_code' => $employeeCode !== '' ? mb_substr($employeeCode, 0, 40, 'UTF-8') : null,
            ':team_name' => $teamName !== '' ? mb_substr($teamName, 0, 120, 'UTF-8') : null,
            ':contract_type' => $contractType !== '' ? mb_substr($contractType, 0, 80, 'UTF-8') : null,
            ':is_part_time' => $isPartTime,
            ':employment_status' => $status,
            ':schedule_id' => $scheduleId > 0 ? $scheduleId : null,
            ':weekly_hours' => round($weeklyHours, 2),
            ':start_date' => $startDate !== '' ? $startDate : null,
            ':end_date' => $endDate !== '' ? $endDate : null,
            ':notes' => $notes !== '' ? mb_substr($notes, 0, 500, 'UTF-8') : null,
        ]);

        $a = $pdo->prepare('SELECT * FROM time_clock_staff WHERE user_id = :user_id LIMIT 1');
        $a->execute([':user_id' => $userId]);
        $afterState = $a->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($afterState === null) {
            throw new RuntimeException('La ficha laboral no quedó almacenada.');
        }
        fichador_audit_log(
            $pdo,
            'time_clock_staff',
            (string) $userId,
            $beforeState === null ? 'create_employee' : 'update_employee',
            $beforeState,
            $afterState,
            'Gestión de empleado RRHH',
            $adminUserId > 0 ? $adminUserId : null
        );

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    }

    if ($op === 'save_shift') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $workDate = trim((string) ($_POST['work_date'] ?? ''));
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $plannedStart = trim((string) ($_POST['planned_start'] ?? ''));
        $plannedEnd = trim((string) ($_POST['planned_end'] ?? ''));
        $status = strtolower(trim((string) ($_POST['status'] ?? 'planned')));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($userId <= 0 || !fichador_valid_date($workDate) || !in_array($status, ['planned', 'completed', 'absent', 'cancelled'], true)) {
            return ['ok' => false, 'error' => 'Turno inválido.'];
        }
        if ($plannedStart !== '' && !fichador_valid_time($plannedStart)) {
            return ['ok' => false, 'error' => 'Hora inicio de turno inválida.'];
        }
        if ($plannedEnd !== '' && !fichador_valid_time($plannedEnd)) {
            return ['ok' => false, 'error' => 'Hora fin de turno inválida.'];
        }
        if (!fichador_record_exists($pdo, 'users', $userId)) {
            return ['ok' => false, 'error' => 'El usuario seleccionado ya no existe.'];
        }
        if ($scheduleId > 0 && !fichador_record_exists($pdo, 'time_clock_schedules', $scheduleId)) {
            return ['ok' => false, 'error' => 'La plantilla de horario seleccionada ya no existe.'];
        }

        $pdo->beginTransaction();
        $beforeStmt = $pdo->prepare('SELECT * FROM time_clock_shifts WHERE user_id = :user_id AND work_date = :work_date LIMIT 1' . $forUpdate);
        $beforeStmt->execute([':user_id' => $userId, ':work_date' => $workDate]);
        $beforeState = $beforeStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $upsertSql = $driver === 'sqlite' ? '
            INSERT INTO time_clock_shifts
            (user_id, work_date, schedule_id, planned_start, planned_end, status, notes, created_by)
            VALUES
            (:user_id, :work_date, :schedule_id, :planned_start, :planned_end, :status, :notes, :created_by)
            ON CONFLICT(user_id, work_date) DO UPDATE SET
              schedule_id = excluded.schedule_id, planned_start = excluded.planned_start,
              planned_end = excluded.planned_end, status = excluded.status, notes = excluded.notes,
              created_by = excluded.created_by, updated_at = CURRENT_TIMESTAMP
        ' : '
            INSERT INTO time_clock_shifts
            (user_id, work_date, schedule_id, planned_start, planned_end, status, notes, created_by)
            VALUES
            (:user_id, :work_date, :schedule_id, :planned_start, :planned_end, :status, :notes, :created_by)
            ON DUPLICATE KEY UPDATE
              schedule_id = VALUES(schedule_id), planned_start = VALUES(planned_start),
              planned_end = VALUES(planned_end), status = VALUES(status), notes = VALUES(notes),
              created_by = VALUES(created_by), updated_at = CURRENT_TIMESTAMP
        ';
        $stmt = $pdo->prepare($upsertSql);
        $stmt->execute([
            ':user_id' => $userId,
            ':work_date' => $workDate,
            ':schedule_id' => $scheduleId > 0 ? $scheduleId : null,
            ':planned_start' => $plannedStart !== '' ? $plannedStart : null,
            ':planned_end' => $plannedEnd !== '' ? $plannedEnd : null,
            ':status' => $status,
            ':notes' => $notes !== '' ? mb_substr($notes, 0, 500, 'UTF-8') : null,
            ':created_by' => $adminUserId > 0 ? $adminUserId : null,
        ]);

        $afterStmt = $pdo->prepare('SELECT * FROM time_clock_shifts WHERE user_id = :user_id AND work_date = :work_date LIMIT 1');
        $afterStmt->execute([':user_id' => $userId, ':work_date' => $workDate]);
        $afterState = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($afterState === null) {
            throw new RuntimeException('El turno no quedó almacenado.');
        }
        fichador_audit_log(
            $pdo,
            'time_clock_shifts',
            $userId . ':' . $workDate,
            $beforeState === null ? 'create_shift' : 'update_shift',
            $beforeState,
            $afterState,
            'Gestión de turno',
            $adminUserId > 0 ? $adminUserId : null
        );
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    }

    return ['ok' => false, 'error' => 'Operación no soportada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('fichador manage_staff error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la operación de RRHH.'];
}
