<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: asigna (o mueve) un alumno a un bloque profesor × día × franja maestra.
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
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $teacherId = (int) ($_POST['teacher_user_id'] ?? 0);
    $day = strtoupper(trim((string) ($_POST['day'] ?? '')));
    $franja = swim_valid_time((string) ($_POST['franja'] ?? ''));
    if ($studentId <= 0 || $teacherId <= 0 || $franja === null) {
        return ['ok' => false, 'error' => 'Faltan datos de la asignación.'];
    }
    if (!isset(swim_days()[$day]) || !in_array($day, $period['weekdays_list'], true)) {
        return ['ok' => false, 'error' => 'El día no es lectivo en este periodo.'];
    }
    $dayName = swim_days()[$day];

    $ps = $pdo->prepare('SELECT ps.status, s.first_name, s.last_name, s.category, s.is_active FROM mod_swim_period_students ps INNER JOIN mod_swim_students s ON s.id = ps.student_id WHERE ps.period_id = :p AND ps.student_id = :s');
    $ps->execute([':p' => $period['id'], ':s' => $studentId]);
    $student = $ps->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        return ['ok' => false, 'error' => 'El alumno no está inscrito en este periodo.'];
    }
    if ((string) $student['status'] === 'baja' || (int) $student['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'El alumno está de baja.'];
    }
    $studentName = trim((string) $student['first_name'] . ' ' . (string) $student['last_name']);
    $cat = (string) $student['category'];

    $teacher = swim_cb_teacher($pdo, (int) $period['id'], $teacherId);
    if (!$teacher) {
        return ['ok' => false, 'error' => 'El profesor no pertenece a este periodo.'];
    }
    $cfg = $teacher['days'][$day] ?? null;
    if (!$cfg || !$cfg['is_active']) {
        return ['ok' => false, 'error' => $teacher['name'] . ' no trabaja el ' . $dayName . ' en este periodo.'];
    }
    $categories = swim_categories($pdo, (int) $period['id']);
    if ($teacher['specialties'] !== [] && !in_array($cat, $teacher['specialties'], true)) {
        return ['ok' => false, 'error' => $teacher['name'] . ' no da clases de ' . swim_category_label($categories, $cat)];
    }
    $center = null;
    foreach (swim_center_slots($pdo, $period, $day) as $c) {
        if ($c['hora'] === $franja) {
            $center = $c;
        }
    }
    if (!$center) {
        return ['ok' => false, 'error' => 'La franja ' . $franja . ' no existe en este periodo.'];
    }
    if (!$center['activa']) {
        return ['ok' => false, 'error' => 'La franja de las ' . $franja . ' está deshabilitada el ' . $dayName . '.'];
    }
    $morning = swim_cb_is_morning($franja);
    if (($morning && !$cfg['shift_morning']) || (!$morning && !$cfg['shift_afternoon'])) {
        return ['ok' => false, 'error' => 'El turno de ' . ($morning ? 'mañana' : 'tarde') . ' de ' . $teacher['name'] . ' está apagado el ' . $dayName . '.'];
    }
    if (!swim_cb_franja_visible($center, $cfg)) {
        return ['ok' => false, 'error' => $teacher['name'] . ' no está disponible en esa franja (' . $cfg['start_time'] . '-' . $cfg['end_time'] . ').'];
    }

    // Reglas del prototipo (las mismas que swim_franja_fits): 1 clase por bloque, sin mezclar categorías
    // y cupo = ratio de la categoría del bloque.
    $slotsAvailable = swim_slots_per_franja($period, $center['hora'], $center['fin']);
    $counts = swim_cb_block_counts($pdo, (int) $period['id'], $teacherId, $day, $franja, $studentId);
    if (!swim_franja_fits($period, $categories, $counts, $cat, $slotsAvailable)) {
        $others = array_filter($counts, static fn($n, $code) => (int) $n > 0 && (string) $code !== $cat, ARRAY_FILTER_USE_BOTH);
        if ($others !== []) {
            $first = $pdo->prepare('SELECT s.category FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p AND a.teacher_user_id = :t AND a.day = :d AND a.franja = :f AND a.student_id <> :x ORDER BY a.id LIMIT 1');
            $first->execute([':p' => $period['id'], ':t' => $teacherId, ':d' => $day, ':f' => $franja, ':x' => $studentId]);
            $blockCat = (string) ($first->fetchColumn() ?: array_key_first($others));
            return ['ok' => false, 'error' => 'La clase es de ' . swim_category_label($categories, $blockCat) . ': no se mezclan categorías'];
        }
        $max = max(1, $slotsAvailable) * swim_slot_capacity($period, $categories, $cat);
        return ['ok' => false, 'error' => 'La clase está llena (Máx ' . $max . ')'];
    }

    $pdo->beginTransaction();
    $cur = $pdo->prepare('SELECT id, teacher_user_id, franja FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s AND day = :d');
    $cur->execute([':p' => $period['id'], ':s' => $studentId, ':d' => $day]);
    $existing = $cur->fetch(PDO::FETCH_ASSOC);
    $moved = false;
    if ($existing) {
        if ((int) $existing['teacher_user_id'] === $teacherId && (string) $existing['franja'] === $franja) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $studentName . ' ya está en esta clase.'];
        }
        $pdo->prepare("UPDATE mod_swim_cribado_assignments SET teacher_user_id = :t, franja = :f, source = 'manual', created_by_user_id = :u WHERE id = :id")
            ->execute([':t' => $teacherId, ':f' => $franja, ':u' => swim_user_id() ?: null, ':id' => (int) $existing['id']]);
        $moved = true;
        try { // una asignación manual deja de ser forzada (sin la migración 000008 no hay columna)
            $pdo->prepare('UPDATE mod_swim_cribado_assignments SET forced = 0, force_reason = NULL WHERE id = :id')->execute([':id' => (int) $existing['id']]);
        } catch (Throwable) {
        }
    } else {
        $pdo->prepare("INSERT INTO mod_swim_cribado_assignments (period_id, student_id, teacher_user_id, day, franja, source, created_by_user_id, created_at) VALUES (:p, :s, :t, :d, :f, 'manual', :u, :now)")
            ->execute([':p' => $period['id'], ':s' => $studentId, ':t' => $teacherId, ':d' => $day, ':f' => $franja, ':u' => swim_user_id() ?: null, ':now' => swim_now()]);
    }
    swim_refresh_period_student($pdo, $period, $studentId);
    $pdo->commit();
    // Actividad reciente con contexto; el toast es el del prototipo («Asignado a {profesor}»).
    swim_logged($pdo, 'cribado_asignacion', ['ok' => true, 'message' => $studentName . ($moved ? ' movido a ' : ' asignado a ') . $teacher['name'] . ' · ' . $dayName . ' ' . $franja, 'student_id' => $studentId, 'teacher_user_id' => $teacherId, 'day' => $day, 'franja' => $franja], (int) $period['id']);
    return ['ok' => true, 'message' => 'Asignado a ' . $teacher['name'], 'moved' => $moved];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_assign: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo asignar el alumno.'];
}
