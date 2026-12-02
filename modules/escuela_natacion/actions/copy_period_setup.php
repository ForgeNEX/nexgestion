<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/copy_period_setup.php
// Copia la configuración de un periodo a otro (p. ej. del curso a un intensivo: su «homólogo»).
// POST: period_id (origen), target_period_id, mode = merge (solo añade lo que falta) | overwrite (sustituye),
//       parts[] = teachers | categories | center_slots (por defecto, todo).
// Copia profesores (rol, color, especialidades, contrato, notas) y sus días con horas y turnos (solo los días
// lectivos del destino), ratios de categorías y franjas maestras. NO copia alumnos, cribado ni horario curso.
// Recalcula el horario curso del destino en las jornadas de profesor que cambian.

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/parametros_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

try {
    $source = swim_period($pdo, (int) swim_par_post('period_id'));
    $target = swim_period($pdo, (int) swim_par_post('target_period_id'));
    if (!$source || !$target) {
        return ['ok' => false, 'error' => 'Elige un periodo de origen y otro de destino.'];
    }
    if ($source['id'] === $target['id']) {
        return ['ok' => false, 'error' => 'El destino debe ser un periodo distinto del actual.'];
    }
    if ($target['status'] === 'cerrado') {
        return ['ok' => false, 'error' => '«' . $target['name'] . '» está cerrado: reábrelo (activo o borrador) para copiarle la configuración.'];
    }
    $mode = swim_par_post('mode') === 'overwrite' ? 'overwrite' : 'merge';
    if (!in_array(swim_par_post('mode'), ['', 'merge', 'overwrite'], true)) {
        return ['ok' => false, 'error' => 'Modo no válido (merge u overwrite).'];
    }
    $parts = swim_par_post_list('parts') ?: ['teachers', 'categories', 'center_slots'];
    foreach ($parts as $p) {
        if (!in_array($p, ['teachers', 'categories', 'center_slots'], true)) {
            return ['ok' => false, 'error' => 'Parte no válida: «' . $p . '».'];
        }
    }
    $tid = (int) $target['id'];
    $summary = [];
    $recomputed = 0;
    $pdo->beginTransaction();

    if (in_array('categories', $parts, true)) {
        $src = swim_categories($pdo, (int) $source['id']);
        $sel = $pdo->prepare('SELECT id FROM mod_swim_period_categories WHERE period_id = :p AND category_code = :c');
        $upd = $pdo->prepare('UPDATE mod_swim_period_categories SET max_per_slot = :m, is_enabled = :e WHERE id = :id');
        $ins = $pdo->prepare('INSERT INTO mod_swim_period_categories (period_id, category_code, max_per_slot, is_enabled) VALUES (:p, :c, :m, :e)');
        $n = 0;
        foreach ($src as $code => $cat) {
            $sel->execute([':p' => $tid, ':c' => $code]);
            $id = (int) ($sel->fetchColumn() ?: 0);
            if ($id > 0 && $mode === 'overwrite') {
                $upd->execute([':m' => $cat['max'], ':e' => $cat['enabled'] ? 1 : 0, ':id' => $id]);
                $n++;
            } elseif ($id === 0) {
                $ins->execute([':p' => $tid, ':c' => $code, ':m' => $cat['max'], ':e' => $cat['enabled'] ? 1 : 0]);
                $n++;
            }
        }
        $summary[] = $n . ' ratios de categoría';
    }

    if (in_array('center_slots', $parts, true)) {
        if ($mode === 'overwrite') {
            $center = $source['center_slots'];
        } else {
            $byHora = [];
            foreach ($target['center_slots'] as $s) { $byHora[(string) $s['hora']] = $s; }
            $added = 0;
            foreach ($source['center_slots'] as $s) {
                if (!isset($byHora[(string) $s['hora']])) { $byHora[(string) $s['hora']] = $s; $added++; }
            }
            ksort($byHora);
            $center = array_values($byHora);
        }
        $vc = swim_par_validate_center_slots($center);
        if ($vc['error'] !== null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Las franjas maestras combinadas no son válidas: ' . $vc['error'] . ' Prueba con «sobrescribir».'];
        }
        $pdo->prepare('UPDATE mod_swim_periods SET center_slots_json = :c, updated_at = :now WHERE id = :id')->execute([':c' => swim_json($vc['slots']), ':now' => swim_now(), ':id' => $tid]);
        $summary[] = count($vc['slots']) . ' franjas maestras';
    }

    if (in_array('teachers', $parts, true)) {
        $targetFresh = swim_period($pdo, $tid);
        $existing = [];
        foreach (swim_period_teachers($pdo, $tid) as $t) { $existing[$t['user_id']] = $t; }
        $active = $pdo->query("SELECT id FROM users WHERE status = 'active'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $active = array_flip(array_map('intval', $active));
        $sort = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM mod_swim_period_teachers WHERE period_id = :p');
        $ins = $pdo->prepare('INSERT INTO mod_swim_period_teachers (period_id, user_id, role_label, color_hex, specialties_json, contract_from, contract_until, notes, is_frozen, sort_order, created_at, updated_at) VALUES (:p, :u, :r, :c, :s, :cf, :cu, :n, 0, :o, :now1, :now2)');
        $upd = $pdo->prepare('UPDATE mod_swim_period_teachers SET role_label = :r, color_hex = :c, specialties_json = :s, contract_from = :cf, contract_until = :cu, notes = :n, updated_at = :now WHERE period_id = :p AND user_id = :u');
        $added = 0; $updated = 0; $skippedUsers = 0;
        foreach (swim_period_teachers($pdo, (int) $source['id']) as $t) {
            $uid = $t['user_id'];
            if (!isset($active[$uid])) { $skippedUsers++; continue; }
            // El contrato temporal solo se copia si cubre algo del destino.
            $cf = $t['contract_from']; $cu = $t['contract_until'];
            if ($cu !== null && $cu < $targetFresh['starts_on']) { $cf = null; $cu = null; }
            $isNew = !isset($existing[$uid]);
            if ($isNew) {
                $sort->execute([':p' => $tid]);
                $ins->execute([':p' => $tid, ':u' => $uid, ':r' => $t['role'], ':c' => $t['color'], ':s' => swim_json($t['specialties']), ':cf' => $cf, ':cu' => $cu,
                    ':n' => $t['notes'] ?: null, ':o' => (int) $sort->fetchColumn() + 1, ':now1' => swim_now(), ':now2' => swim_now()]);
                $added++;
            } elseif ($mode === 'overwrite') {
                $upd->execute([':r' => $t['role'], ':c' => $t['color'], ':s' => swim_json($t['specialties']), ':cf' => $cf, ':cu' => $cu, ':n' => $t['notes'] ?: null, ':now' => swim_now(), ':p' => $tid, ':u' => $uid]);
                $updated++;
            }
            // Días: los lectivos del destino. merge → solo los que falten; overwrite → todos.
            $days = [];
            $have = $isNew ? [] : swim_par_teacher_day_rows($pdo, $tid, $uid);
            foreach ($targetFresh['weekdays_list'] as $d) {
                if (!$isNew && $mode === 'merge' && isset($have[$d])) { continue; }
                $cfg = $t['days'][$d] ?? null;
                if ($cfg === null) {
                    if ($isNew || $mode === 'overwrite') {
                        $days[$d] = ['is_active' => 0, 'start_time' => $d === 'S' ? '09:00' : '16:00', 'end_time' => $d === 'S' ? '13:00' : '21:00', 'shift_morning' => 0, 'shift_afternoon' => 0];
                    }
                    continue;
                }
                $days[$d] = ['is_active' => $cfg['is_active'] ? 1 : 0, 'start_time' => $cfg['start_time'], 'end_time' => $cfg['end_time'], 'shift_morning' => $cfg['shift_morning'] ? 1 : 0, 'shift_afternoon' => $cfg['shift_afternoon'] ? 1 : 0];
            }
            $recomputed += count(swim_par_apply_teacher_days($pdo, $targetFresh, $uid, $days));
        }
        $summary[] = $added . ' profesores añadidos' . ($mode === 'overwrite' ? ', ' . $updated . ' actualizados' : '') . ($skippedUsers > 0 ? ' (' . $skippedUsers . ' con usuario inactivo omitidos)' : '');
    }
    $pdo->commit();
    return swim_logged($pdo, 'periodo_copia', ['ok' => true, 'message' => 'Copiado de «' . $source['name'] . '» a «' . $target['name'] . '» (' . ($mode === 'overwrite' ? 'sobrescribiendo' : 'solo lo que faltaba') . '): ' . implode(', ', $summary) . '.' . ($recomputed > 0 ? ' Horario curso preparado en ' . $recomputed . ' jornadas.' : ''),
        'target_period_id' => $tid, 'recomputed' => $recomputed]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion copy_period_setup: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo copiar la configuración.'];
}
