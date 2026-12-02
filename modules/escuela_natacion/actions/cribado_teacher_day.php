<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: operaciones sobre la columna de un profesor en un día del periodo.
//  op = morning | afternoon  → enciende/apaga el turno ☀/🌙 (value opcional 1/0; si falta, alterna)
//  op = freeze               → congela/descongela la columna (is_frozen del profesor en el periodo)
//  op = remove               → quita al profesor de ese día (is_active = 0); sus alumnos del día vuelven a Pendientes
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/cribado_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;
/** @var PDO $pdo */
try {
    $period = swim_cb_period_from_post($pdo);
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    $userId = (int) ($_POST['user_id'] ?? 0);
    $op = strtolower(trim((string) ($_POST['op'] ?? '')));
    $day = strtoupper(trim((string) ($_POST['day'] ?? '')));
    if (!in_array($op, ['morning', 'afternoon', 'freeze', 'remove'], true)) {
        return ['ok' => false, 'error' => 'Operación no válida.'];
    }
    $teacher = $userId > 0 ? swim_cb_teacher($pdo, (int) $period['id'], $userId) : null;
    if (!$teacher) {
        return ['ok' => false, 'error' => 'El profesor no pertenece a este periodo.'];
    }
    $raw = $_POST['value'] ?? null;
    $explicit = ($raw === null || $raw === '') ? null : in_array(strtolower((string) $raw), ['1', 'true', 'on'], true);

    if ($op === 'freeze') {
        $frozen = $explicit ?? !$teacher['is_frozen'];
        $pdo->prepare('UPDATE mod_swim_period_teachers SET is_frozen = :f, updated_at = :now WHERE period_id = :p AND user_id = :u')
            ->execute([':f' => $frozen ? 1 : 0, ':now' => swim_now(), ':p' => $period['id'], ':u' => $userId]);
        return swim_logged($pdo, 'cribado_profesor', ['ok' => true, 'message' => $frozen ? 'Columna de ' . $teacher['name'] . ' congelada' : 'Columna de ' . $teacher['name'] . ' descongelada', 'frozen' => $frozen], (int) $period['id']);
    }

    if (!isset(swim_days()[$day]) || !in_array($day, $period['weekdays_list'], true)) {
        return ['ok' => false, 'error' => 'El día no es lectivo en este periodo.'];
    }
    $dayName = swim_days()[$day];
    $cfg = $teacher['days'][$day] ?? null;
    if (!$cfg || !$cfg['is_active']) {
        return ['ok' => false, 'error' => $teacher['name'] . ' no trabaja el ' . $dayName . '.'];
    }

    if ($op === 'morning' || $op === 'afternoon') {
        $key = $op === 'morning' ? 'shift_morning' : 'shift_afternoon';
        $on = $explicit ?? !$cfg[$key];
        $values = [
            'is_active' => 1,
            'start_time' => $cfg['start_time'],
            'end_time' => $cfg['end_time'],
            'shift_morning' => $cfg['shift_morning'] ? 1 : 0,
            'shift_afternoon' => $cfg['shift_afternoon'] ? 1 : 0,
        ];
        $values[$key] = $on ? 1 : 0;
        // Como el prototipo: al encender un turno, si la disponibilidad no cubre sus franjas, se amplía
        // hasta las 09:00 (mañana) o las 21:00 (tarde).
        $widened = false;
        $keptStart = false;
        if ($on) {
            if ($op === 'morning' && swim_minutes((string) $values['start_time']) > swim_minutes('09:00')) {
                // Adelantar el inicio desplaza la cascada del Horario curso: solo si ese día aún no tiene alumnos allí.
                $ref = swim_reference_date($period);
                $busy = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND cs.teacher_user_id = :t AND cs.day = :d AND (ss.valid_until IS NULL OR ss.valid_until >= :ref)');
                $busy->execute([':p' => $period['id'], ':t' => $userId, ':d' => $day, ':ref' => $ref]);
                if ((int) $busy->fetchColumn() === 0) {
                    $values['start_time'] = '09:00';
                    $widened = true;
                } else {
                    $keptStart = true;
                }
            }
            if ($op === 'afternoon' && swim_minutes((string) $values['end_time']) < swim_minutes('21:00')) {
                $values['end_time'] = '21:00';
                $widened = true;
            }
        }
        $pdo->beginTransaction();
        swim_upsert_teacher_day($pdo, (int) $period['id'], $userId, $day, $values);
        if ($widened) {
            swim_recompute_teacher_day($pdo, $period, $userId, $day); // el horario curso sigue a la nueva jornada
        }
        $pdo->commit();
        $msg = 'Turno de ' . ($op === 'morning' ? 'mañana' : 'tarde') . ' de ' . $teacher['name'] . ' ' . ($on ? 'activado' : 'desactivado') . ' el ' . $dayName;
        if ($widened) {
            $msg .= ' (disponibilidad ampliada a ' . $values['start_time'] . '-' . $values['end_time'] . ')';
        }
        if ($keptStart) {
            $msg .= ' (la disponibilidad sigue desde las ' . $values['start_time'] . ' porque ya tiene alumnos en el Horario curso ese día: amplíala en Parámetros)';
        }
        if (!$on) {
            $cnt = $pdo->prepare('SELECT franja FROM mod_swim_cribado_assignments WHERE period_id = :p AND teacher_user_id = :t AND day = :d');
            $cnt->execute([':p' => $period['id'], ':t' => $userId, ':d' => $day]);
            $n = 0;
            foreach ($cnt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $franja) {
                if (swim_cb_is_morning((string) $franja) === ($op === 'morning')) {
                    $n++;
                }
            }
            if ($n > 0) {
                $msg .= ' (' . $n . ' alumno' . ($n === 1 ? '' : 's') . ' siguen asignados en ese turno)';
            }
        }
        return swim_logged($pdo, 'cribado_profesor', ['ok' => true, 'message' => $msg, 'on' => $on, 'start_time' => $values['start_time'], 'end_time' => $values['end_time']], (int) $period['id']);
    }

    // remove: no se puede si el profesor ya tiene alumnos vigentes o futuros en el Horario curso de ese día.
    $ref = swim_reference_date($period);
    $inCourse = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND cs.teacher_user_id = :t AND cs.day = :d AND (ss.valid_until IS NULL OR ss.valid_until >= :ref)');
    $inCourse->execute([':p' => $period['id'], ':t' => $userId, ':d' => $day, ':ref' => $ref]);
    $courseCount = (int) $inCourse->fetchColumn();
    if ($courseCount > 0) {
        return ['ok' => false, 'error' => $teacher['name'] . ' tiene ' . $courseCount . ' alumno' . ($courseCount === 1 ? '' : 's') . ' en el Horario curso del ' . $dayName . '. Retíralos allí antes de quitarlo de este día.'];
    }
    $pdo->beginTransaction();
    $students = $pdo->prepare('SELECT student_id FROM mod_swim_cribado_assignments WHERE period_id = :p AND teacher_user_id = :t AND day = :d');
    $students->execute([':p' => $period['id'], ':t' => $userId, ':d' => $day]);
    $ids = array_map('intval', $students->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p AND teacher_user_id = :t AND day = :d')
        ->execute([':p' => $period['id'], ':t' => $userId, ':d' => $day]);
    swim_upsert_teacher_day($pdo, (int) $period['id'], $userId, $day, [
        'is_active' => 0,
        'start_time' => $cfg['start_time'],
        'end_time' => $cfg['end_time'],
        'shift_morning' => $cfg['shift_morning'] ? 1 : 0,
        'shift_afternoon' => $cfg['shift_afternoon'] ? 1 : 0,
    ]);
    foreach ($ids as $sid) {
        swim_refresh_period_student($pdo, $period, $sid);
    }
    $pdo->commit();
    $msg = 'Profesor eliminado del día ' . $dayName;
    if ($ids !== []) {
        $msg .= ': ' . count($ids) . ' alumno' . (count($ids) === 1 ? ' vuelve' : 's vuelven') . ' a Pendientes';
    }
    return swim_logged($pdo, 'cribado_profesor', ['ok' => true, 'message' => $msg, 'released' => count($ids), 'user_id' => $userId, 'day' => $day], (int) $period['id']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_teacher_day: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el profesor.'];
}
