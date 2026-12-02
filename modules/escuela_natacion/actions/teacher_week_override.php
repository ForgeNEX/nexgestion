<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/teacher_week_override.php
// Disponibilidad del profesor por semana (ids week_override en Horario curso, daily_week_override en
// Horario de uso diario y par_week_override en Parámetros). Cambia el horario de UNA semana sin tocar
// el horario base del periodo.
// POST op=save   period_id, user_id, week_start (se normaliza al lunes), days = JSON
//                {"L":{"is_active":1,"start_time":"17:00","end_time":"20:00","notes":""},…}.
//                Un día igual al horario base se borra.
//      op=delete period_id, user_id, week_start y day (opcional: sin él, toda la semana).
//      op=copy_prev  period_id, user_id, week_start: copia los cambios de la semana anterior.

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/semana_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
try {
    $op = strtolower(swim_wk_post('op')) ?: 'save';
    if (!in_array($op, ['save', 'delete', 'copy_prev'], true)) {
        return ['ok' => false, 'error' => 'Operación no válida.'];
    }
    if (!swim_wk_ready($pdo)) {
        return ['ok' => false, 'error' => 'La disponibilidad por semana necesita la actualización 2.2.0 del módulo (migración pendiente).'];
    }

    $periodId = preg_match('/^\d{1,10}$/', swim_wk_post('period_id')) === 1 ? (int) swim_wk_post('period_id') : 0;
    $period = swim_period($pdo, $periodId);
    if (!$period) {
        return ['ok' => false, 'error' => 'El periodo no existe.'];
    }
    $userId = preg_match('/^\d{1,10}$/', swim_wk_post('user_id')) === 1 ? (int) swim_wk_post('user_id') : 0;
    $teacher = null;
    foreach (swim_period_teachers($pdo, $periodId) as $t) {
        if ($t['user_id'] === $userId) {
            $teacher = $t;
            break;
        }
    }
    if ($teacher === null) {
        return ['ok' => false, 'error' => 'El profesor no pertenece a este periodo.'];
    }
    $rawWeek = swim_valid_date(swim_wk_post('week_start'));
    if ($rawWeek === null) {
        return ['ok' => false, 'error' => 'Indica una semana válida.'];
    }
    $week = swim_week_start($rawWeek);
    $weekEnd = date('Y-m-d', (int) strtotime($week . ' +6 day'));
    if ($weekEnd < (string) $period['starts_on'] || $week > (string) $period['ends_on']) {
        return ['ok' => false, 'error' => 'La semana del ' . swim_wk_label($week, true) . ' está fuera del periodo (' . swim_wk_fmt((string) $period['starts_on'], true) . ' – ' . swim_wk_fmt((string) $period['ends_on'], true) . ').'];
    }
    $name = (string) $teacher['name'];
    $weekTxt = 'la semana del ' . swim_wk_label($week, true);
    $dayNames = swim_days();

    $existing = static function () use ($pdo, $periodId, $userId, $week): array {
        $st = $pdo->prepare('SELECT id, day FROM mod_swim_teacher_week_overrides WHERE period_id = :p AND user_id = :u AND week_start = :w');
        $st->execute([':p' => $periodId, ':u' => $userId, ':w' => $week]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(string) $r['day']] = (int) $r['id'];
        }
        return $out;
    };
    // Franjas del horario curso con alumnos que quedan fuera de las horas de esa semana (aviso).
    $outsideWithStudents = static function (string $day, bool $active, ?string $start, ?string $end) use ($pdo, $periodId, $userId, $week): int {
        $date = swim_wk_day_date($week, $day);
        $st = $pdo->prepare('SELECT cs.id, cs.start_time, cs.end_time FROM mod_swim_course_slots cs WHERE cs.period_id = :p AND cs.teacher_user_id = :u AND cs.day = :d AND EXISTS (SELECT 1 FROM mod_swim_slot_students ss WHERE ss.slot_id = cs.id AND ss.valid_from <= :d1 AND (ss.valid_until IS NULL OR ss.valid_until >= :d2))');
        $st->execute([':p' => $periodId, ':u' => $userId, ':d' => $day, ':d1' => $date, ':d2' => $date]);
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            if (!$active || swim_minutes((string) $r['start_time']) < swim_minutes((string) $start) || swim_minutes((string) $r['end_time']) > swim_minutes((string) $end)) {
                $n++;
            }
        }
        return $n;
    };
    $insert = $pdo->prepare('INSERT INTO mod_swim_teacher_week_overrides (period_id, user_id, week_start, day, is_active, start_time, end_time, notes, created_by_user_id, created_at) VALUES (:p, :u, :w, :d, :a, :s, :e, :n, :by, :now)');
    $update = $pdo->prepare('UPDATE mod_swim_teacher_week_overrides SET is_active = :a, start_time = :s, end_time = :e, notes = :n WHERE id = :id');
    $delete = $pdo->prepare('DELETE FROM mod_swim_teacher_week_overrides WHERE id = :id');

    if ($op === 'delete') {
        $onlyDay = strtoupper(swim_wk_post('day'));
        if ($onlyDay !== '' && !isset($dayNames[$onlyDay])) {
            return ['ok' => false, 'error' => 'El día no es válido.'];
        }
        $rows = $existing();
        if ($onlyDay !== '') {
            $rows = array_intersect_key($rows, [$onlyDay => true]);
        }
        if ($rows === []) {
            return ['ok' => false, 'error' => $name . ' no tiene cambios en ' . $weekTxt . ($onlyDay !== '' ? ' (' . $dayNames[$onlyDay] . ')' : '') . '.'];
        }
        $pdo->beginTransaction();
        foreach ($rows as $id) {
            $delete->execute([':id' => $id]);
        }
        $pdo->commit();
        $msg = $name . ' vuelve a su horario base en ' . $weekTxt . ($onlyDay !== '' ? ' (' . $dayNames[$onlyDay] . ')' : '') . '.';
        swim_log($pdo, 'disponibilidad_semana', $msg, ['op' => 'delete', 'user_id' => $userId, 'week_start' => $week, 'days' => implode('', array_keys($rows))], $periodId);
        return ['ok' => true, 'message' => $msg, 'week_start' => $week, 'removed' => count($rows)];
    }

    // Días a guardar: {day: {is_active, start_time, end_time, notes}}.
    if ($op === 'copy_prev') {
        $prev = date('Y-m-d', (int) strtotime($week . ' -7 day'));
        $src = swim_wk_period_overrides($pdo, $periodId, $userId)[$userId][$prev] ?? [];
        if ($src === []) {
            return ['ok' => false, 'error' => $name . ' no tiene cambios en la semana anterior (' . swim_wk_label($prev, true) . ').'];
        }
        $input = [];
        foreach ($src as $d => $o) {
            $input[$d] = ['is_active' => $o['a'] ? 1 : 0, 'start_time' => (string) $o['s'], 'end_time' => (string) $o['e'], 'notes' => $o['n']];
        }
        $replaceAll = true;
    } else {
        $raw = $_POST['days'] ?? '';
        $input = is_array($raw) ? $raw : swim_json_decode(is_string($raw) ? $raw : '', null);
        if (!is_array($input) || $input === []) {
            return ['ok' => false, 'error' => 'Indica la disponibilidad de al menos un día.'];
        }
        $replaceAll = false;
    }

    $plan = [];
    $skipped = [];
    foreach ($input as $d => $v) {
        $d = strtoupper((string) $d);
        if (!isset($dayNames[$d]) || !in_array($d, $period['weekdays_list'], true)) {
            return ['ok' => false, 'error' => 'El ' . ($dayNames[$d] ?? ('día «' . $d . '»')) . ' no es lectivo en este periodo.'];
        }
        if (!is_array($v)) {
            return ['ok' => false, 'error' => 'Los datos del ' . $dayNames[$d] . ' no son válidos.'];
        }
        $date = swim_wk_day_date($week, $d);
        $base = $teacher['days'][$d] ?? null;
        $baseActive = $base !== null && $base['is_active'];
        $active = !empty($v['is_active']) && (string) $v['is_active'] !== '0';
        $notes = mb_substr(trim((string) ($v['notes'] ?? '')), 0, 255, 'UTF-8');
        $start = null;
        $end = null;
        if ($active) {
            $start = swim_valid_time((string) ($v['start_time'] ?? ''));
            $end = swim_valid_time((string) ($v['end_time'] ?? ''));
            if ($start === null || $end === null) {
                return ['ok' => false, 'error' => $dayNames[$d] . ': indica la hora de inicio y la de fin.'];
            }
            if (swim_minutes($end) <= swim_minutes($start)) {
                return ['ok' => false, 'error' => $dayNames[$d] . ': la hora de fin debe ser posterior a la de inicio.'];
            }
        }
        $sameAsBase = $active ? ($baseActive && $start === $base['start_time'] && $end === $base['end_time']) : !$baseActive;
        if ($date < (string) $period['starts_on'] || $date > (string) $period['ends_on']) {
            if ($sameAsBase || $replaceAll) {
                $skipped[] = $d;
                continue;
            }
            return ['ok' => false, 'error' => 'El ' . mb_strtolower($dayNames[$d], 'UTF-8') . ' ' . swim_wk_fmt($date, true) . ' está fuera del periodo.'];
        }
        if ($active && !$baseActive) {
            if ($replaceAll) {
                $skipped[] = $d;
                continue;
            }
            return ['ok' => false, 'error' => $name . ' no trabaja los ' . mb_strtolower($dayNames[$d], 'UTF-8') . ' en este periodo: cambia su horario base en Temporadas y parámetros.'];
        }
        $plan[$d] = ['same' => $sameAsBase, 'is_active' => $active ? 1 : 0, 'start_time' => $start, 'end_time' => $end, 'notes' => $notes];
    }
    if ($plan === []) {
        return ['ok' => false, 'error' => 'Ningún día de ' . $weekTxt . ' se puede cambiar.'];
    }

    $rows = $existing();
    $pdo->beginTransaction();
    $changed = [];
    $removed = 0;
    if ($replaceAll) {
        foreach ($rows as $d => $id) {
            if (!isset($plan[$d]) || $plan[$d]['same']) {
                $delete->execute([':id' => $id]);
                $removed++;
                unset($rows[$d]);
            }
        }
    }
    foreach ($plan as $d => $p) {
        $id = $rows[$d] ?? 0;
        if ($p['same']) {
            if ($id > 0) {
                $delete->execute([':id' => $id]);
                $removed++;
            }
            continue;
        }
        $notes = $p['notes'] !== '' ? $p['notes'] : null;
        if ($id > 0) {
            $update->execute([':a' => $p['is_active'], ':s' => $p['start_time'], ':e' => $p['end_time'], ':n' => $notes, ':id' => $id]);
        } else {
            $insert->execute([':p' => $periodId, ':u' => $userId, ':w' => $week, ':d' => $d, ':a' => $p['is_active'], ':s' => $p['start_time'], ':e' => $p['end_time'], ':n' => $notes, ':by' => swim_user_id() ?: null, ':now' => swim_now()]);
        }
        $changed[$d] = ['a' => $p['is_active'] === 1, 's' => $p['start_time'], 'e' => $p['end_time'], 'n' => $p['notes']];
    }
    $pdo->commit();

    $outside = 0;
    foreach ($changed as $d => $c) {
        $outside += $outsideWithStudents($d, $c['a'], $c['s'], $c['e']);
    }
    if ($changed === []) {
        $msg = $name . ': ' . $weekTxt . ' coincide con su horario base' . ($removed > 0 ? ' (cambios quitados).' : '.');
    } else {
        $msg = ($op === 'copy_prev' ? 'Copiados a ' . $weekTxt . ' los cambios de ' : 'Disponibilidad de ') . $name . ($op === 'copy_prev' ? '' : ' en ' . $weekTxt) . ': ' . swim_wk_summary($changed) . '.';
    }
    if ($outside > 0) {
        $msg .= ' ' . $outside . ($outside === 1 ? ' franja con alumnos queda' : ' franjas con alumnos quedan') . ' fuera: revisa el Horario de uso diario.';
    }
    if ($skipped !== []) {
        $msg .= ' Sin copiar: ' . implode(', ', array_map(static fn($d) => $dayNames[$d], $skipped)) . '.';
    }
    swim_log($pdo, 'disponibilidad_semana', $msg, ['op' => $op, 'user_id' => $userId, 'week_start' => $week, 'days' => swim_wk_summary($changed)], $periodId);
    return ['ok' => true, 'message' => $msg, 'week_start' => $week, 'days' => $changed, 'removed' => $removed, 'outside_with_students' => $outside];
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion teacher_week_override: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la disponibilidad de la semana.'];
}
