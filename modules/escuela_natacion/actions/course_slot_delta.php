<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/course_slot_delta.php
// Horario curso: alarga o acorta una franja de clase un paso (step_minutes del periodo) dentro de
// los límites delta_min/delta_max y recalcula en cascada las franjas siguientes del profesor.
// POST: period_id, slot_id, delta (+1 / -1; también se acepta "up"/"down").

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/horario_curso_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
try {
    $period = swim_period($pdo, swim_hc_post_int('period_id'));
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    if ((string) $period['status'] === 'cerrado') {
        return ['ok' => false, 'error' => 'El periodo está cerrado.'];
    }
    $slot = swim_hc_slot($pdo, (int) $period['id'], swim_hc_post_int('slot_id'));
    if (!$slot) {
        return ['ok' => false, 'error' => 'La franja no existe en este periodo.'];
    }
    $raw = strtolower(swim_hc_post('delta'));
    $sign = match (true) {
        $raw === 'up' || $raw === '+' || (is_numeric($raw) && (int) $raw > 0) => 1,
        $raw === 'down' || $raw === '-' || (is_numeric($raw) && (int) $raw < 0) => -1,
        default => 0,
    };
    if ($sign === 0) {
        return ['ok' => false, 'error' => 'Indica si alargas (+) o acortas (−) la franja.'];
    }
    $current = (int) $slot['manual_delta_min'];
    $next = swim_clamp_delta($period, $current + $sign * (int) $period['step_minutes']);
    if ($next === $current) {
        return ['ok' => false, 'error' => 'Límite de ajuste alcanzado (' . $period['delta_min'] . ' / +' . $period['delta_max'] . ' min).'];
    }

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE mod_swim_course_slots SET manual_delta_min = :d, updated_at = :now WHERE id = :id')
        ->execute([':d' => $next, ':now' => swim_now(), ':id' => (int) $slot['id']]);
    swim_recompute_teacher_day($pdo, $period, (int) $slot['teacher_user_id'], (string) $slot['day']);
    $pdo->commit();

    $fresh = swim_hc_slot($pdo, (int) $period['id'], (int) $slot['id']);
    return swim_logged($pdo, 'horario_duracion', [
        'ok' => true,
        'message' => 'Franja ' . substr((string) ($fresh['start_time'] ?? ''), 0, 5) . ' → ' . substr((string) ($fresh['end_time'] ?? ''), 0, 5) . ' (' . (int) ($fresh['duration_min'] ?? 0) . ' min).',
        'slot_id' => (int) $slot['id'],
        'manual_delta_min' => $next,
        'duration_min' => (int) ($fresh['duration_min'] ?? 0),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion course_slot_delta: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo ajustar la duración de la franja.'];
}
