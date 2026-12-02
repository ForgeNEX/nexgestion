<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: menú «BD» y botón «Limpiar» de la bandeja. Vacía el cribado del periodo (nunca borra alumnos ni usuarios del CRM).
//  scope = pendientes → inscripciones pendientes/excedentes del periodo que no tienen ninguna asignación (bandeja «Limpiar»)
//  scope = alumnos    → inscripciones del periodo (period_students) y asignaciones del cribado
//  scope = profesores → profesores del periodo, sus días y sus asignaciones (solo sin alumnos en el Horario curso)
//  scope = todo       → ambos; si hay Horario curso, borra al menos los pendientes y explica el resto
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
    $scope = strtolower(trim((string) ($_POST['scope'] ?? '')));
    if (!in_array($scope, ['pendientes', 'alumnos', 'profesores', 'todo'], true)) {
        return ['ok' => false, 'error' => 'Indica qué quieres borrar (pendientes, alumnos, profesores o todo).'];
    }
    $pid = (int) $period['id'];

    // Inscripciones pendientes o excedentes sin ninguna asignación del cribado en el periodo.
    $clearPending = static function () use ($pdo, $pid): int {
        $del = $pdo->prepare("DELETE FROM mod_swim_period_students WHERE period_id = :p AND status IN ('pendiente','excedente') AND student_id NOT IN (SELECT a.student_id FROM mod_swim_cribado_assignments a WHERE a.period_id = :p2)");
        $del->execute([':p' => $pid, ':p2' => $pid]);
        return $del->rowCount();
    };

    if ($scope === 'pendientes') {
        $pdo->beginTransaction();
        $n = $clearPending();
        $pdo->commit();
        if ($n === 0) {
            return ['ok' => true, 'tone' => 'info', 'message' => 'La lista de pendientes ya estaba vacía', 'deleted' => 0];
        }
        return swim_logged($pdo, 'cribado_borrado', ['ok' => true, 'message' => 'Lista de pendientes vaciada (' . $n . ($n === 1 ? ' alumno' : ' alumnos') . ')', 'deleted' => $n], $pid);
    }

    $wantTeachers = $scope !== 'alumnos';
    $wantStudents = $scope !== 'profesores';

    if ($wantTeachers) {
        $inCourse = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p');
        $inCourse->execute([':p' => $pid]);
        $n = (int) $inCourse->fetchColumn();
        if ($n > 0) {
            $why = 'el Horario curso ya tiene ' . $n . ' alta' . ($n === 1 ? '' : 's') . ' de alumnos. Retíralas en el Horario curso o crea un periodo nuevo.';
            if ($scope !== 'todo') {
                return ['ok' => false, 'error' => 'No se pueden borrar los profesores de «' . $period['name'] . '»: ' . $why];
            }
            // «Borrar Todo» con Horario curso: se borran al menos los alumnos pendientes y se explica el resto.
            $pdo->beginTransaction();
            $d = $clearPending();
            $pdo->commit();
            $msg = ($d > 0 ? 'Se borraron ' . $d . ($d === 1 ? ' alumno pendiente' : ' alumnos pendientes') : 'No había alumnos pendientes que borrar')
                . '. Los profesores y los alumnos ya asignados se conservan porque ' . $why;
            if ($d > 0) {
                swim_logged($pdo, 'cribado_borrado', ['ok' => true, 'message' => 'Borrado parcial del cribado («' . $period['name'] . '»): ' . $d . ' pendientes; profesores conservados por el Horario curso', 'deleted' => $d], $pid);
            }
            return ['ok' => true, 'tone' => 'info', 'message' => $msg, 'deleted' => $d, 'partial' => true];
        }
    }

    $pdo->beginTransaction();
    $out = [];
    $delAssign = $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p');
    $delAssign->execute([':p' => $pid]);
    $assignments = $delAssign->rowCount();

    if ($wantStudents) {
        $del = $pdo->prepare('DELETE FROM mod_swim_period_students WHERE period_id = :p');
        $del->execute([':p' => $pid]);
        $n = $del->rowCount();
        $out[] = $n . ($n === 1 ? ' inscripción de alumno' : ' inscripciones de alumnos');
    } else {
        // Solo profesores: los alumnos vuelven a Pendientes.
        $pdo->prepare("UPDATE mod_swim_period_students SET status = 'pendiente', reject_reason = NULL, updated_at = :now WHERE period_id = :p AND status IN ('encuadrado','excedente')")
            ->execute([':now' => swim_now(), ':p' => $pid]);
    }
    if ($wantTeachers) {
        $pdo->prepare('DELETE FROM mod_swim_period_teacher_days WHERE period_id = :p')->execute([':p' => $pid]);
        $delT = $pdo->prepare('DELETE FROM mod_swim_period_teachers WHERE period_id = :p');
        $delT->execute([':p' => $pid]);
        $n = $delT->rowCount();
        $out[] = $n . ($n === 1 ? ' profesor' : ' profesores');
        // Franjas de clase vacías del horario curso (sin altas ni marcas) que quedarían huérfanas.
        $pdo->prepare('DELETE FROM mod_swim_course_slots WHERE period_id = :p AND id NOT IN (SELECT slot_id FROM mod_swim_slot_students) AND id NOT IN (SELECT slot_id FROM mod_swim_daily_marks)')
            ->execute([':p' => $pid]);
    }
    $pdo->commit();
    // Textos del prototipo.
    $label = ['alumnos' => 'Base de datos de alumnos borrada', 'profesores' => 'Base de datos de profesores borrada', 'todo' => 'Toda la base de datos ha sido borrada'][$scope];
    swim_log($pdo, 'cribado_borrado', $label . ' («' . $period['name'] . '»: ' . implode(', ', $out) . ', ' . $assignments . ' asignaciones)', ['scope' => $scope, 'assignments' => $assignments], $pid);
    return ['ok' => true, 'message' => $label, 'detail' => implode(', ', $out) . ', ' . $assignments . ($assignments === 1 ? ' asignación' : ' asignaciones'), 'assignments' => $assignments];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_reset: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo borrar la base de datos del cribado.'];
}
