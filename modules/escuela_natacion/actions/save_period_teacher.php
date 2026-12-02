<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/save_period_teacher.php
// Acción COMPARTIDA (ids save_period_teacher | add_cribado_teacher | add_course_teacher): alta o edición de un
// profesor en un periodo. Contrato (BUILD_SPEC §5):
// POST: period_id, user_id (usuario activo del CRM), role_label, color_hex, specialties[] (códigos de categoría),
//       contract_from, contract_until, notes, days (JSON opcional {"L":{"is_active":1,"start_time":"16:00","end_time":"21:00",
//       "shift_morning":1,"shift_afternoon":1},…}).
// Crea o actualiza (en una edición solo cambia los campos que llegan). Si es nuevo y no viene days, crea los días
// lectivos del periodo activos 16:00-21:00 (S 09:00-13:00). Recalcula el horario curso en los días que cambian.
// ⇒ {ok, message, user_id, recomputed_days[]}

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
    $period = swim_period($pdo, (int) swim_par_post('period_id'));
    if (!$period) {
        return ['ok' => false, 'error' => 'El periodo no existe.'];
    }
    $userId = (int) swim_par_post('user_id');
    $user = swim_par_active_user($pdo, $userId);
    if (!$user) {
        return ['ok' => false, 'error' => 'Elige un usuario activo del CRM.'];
    }
    $st = $pdo->prepare('SELECT * FROM mod_swim_period_teachers WHERE period_id = :p AND user_id = :u');
    $st->execute([':p' => $period['id'], ':u' => $userId]);
    $existing = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    $has = static fn(string $k): bool => array_key_exists($k, $_POST);

    // Campos
    $role = $has('role_label') ? mb_substr(swim_par_post('role_label'), 0, 60, 'UTF-8') : (string) ($existing['role_label'] ?? '');
    $color = (string) ($existing['color_hex'] ?? '');
    if ($has('color_hex') && swim_par_post('color_hex') !== '') {
        $color = swim_par_valid_hex(swim_par_post('color_hex')) ?? '';
        if ($color === '') {
            return ['ok' => false, 'error' => 'Color no válido (#rrggbb).'];
        }
    }
    if ($color === '') {
        $palette = swim_teacher_palette();
        $n = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_period_teachers WHERE period_id = :p');
        $n->execute([':p' => $period['id']]);
        $color = $palette[(int) $n->fetchColumn() % count($palette)];
    }
    $specs = swim_json_decode((string) ($existing['specialties_json'] ?? ''), []);
    if ($has('specialties') || $has('specialties[]')) {
        $specs = swim_par_post_list($has('specialties') ? 'specialties' : 'specialties[]');
        $catalog = swim_categories($pdo);
        foreach ($specs as $code) {
            if (!isset($catalog[$code])) {
                return ['ok' => false, 'error' => 'Categoría desconocida: «' . $code . '».'];
            }
        }
    }
    if (!is_array($specs)) {
        $specs = [];
    }
    if ($specs === [] && ($existing === null || $has('specialties'))) {
        return ['ok' => false, 'error' => 'Marca al menos una categoría habilitada para el profesor.'];
    }
    $contractFrom = $existing['contract_from'] ?? null;
    $contractUntil = $existing['contract_until'] ?? null;
    foreach (['contract_from' => 'inicio', 'contract_until' => 'fin'] as $k => $label) {
        if ($has($k)) {
            $raw = swim_par_post($k);
            $val = $raw === '' ? null : swim_valid_date($raw);
            if ($raw !== '' && $val === null) {
                return ['ok' => false, 'error' => 'Fecha de ' . $label . ' de contrato no válida.'];
            }
            if ($k === 'contract_from') { $contractFrom = $val; } else { $contractUntil = $val; }
        }
    }
    if ($contractFrom && $contractUntil && $contractUntil < $contractFrom) {
        return ['ok' => false, 'error' => 'El fin del contrato no puede ser anterior a su inicio.'];
    }
    $notes = $has('notes') ? mb_substr(swim_par_post('notes'), 0, 1000, 'UTF-8') : (string) ($existing['notes'] ?? '');

    // Días
    $days = null;
    if ($has('days') && swim_par_post('days') !== '') {
        $raw = swim_par_post_json('days');
        if ($raw === null) {
            return ['ok' => false, 'error' => 'Los días del profesor no tienen un formato válido.'];
        }
        $vd = swim_par_validate_days($raw, $period['weekdays_list']);
        if ($vd['error'] !== null) {
            return ['ok' => false, 'error' => $vd['error']];
        }
        $days = $vd['days'];
    } elseif ($existing === null) {
        $days = swim_par_default_days($period);
    }

    $pdo->beginTransaction();
    if ($existing === null) {
        $sort = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM mod_swim_period_teachers WHERE period_id = :p');
        $sort->execute([':p' => $period['id']]);
        $pdo->prepare('INSERT INTO mod_swim_period_teachers (period_id, user_id, role_label, color_hex, specialties_json, contract_from, contract_until, notes, is_frozen, sort_order, created_at, updated_at) VALUES (:p, :u, :r, :c, :s, :cf, :cu, :n, 0, :o, :now1, :now2)')
            ->execute([':p' => $period['id'], ':u' => $userId, ':r' => $role ?: null, ':c' => $color, ':s' => swim_json(array_values($specs)), ':cf' => $contractFrom, ':cu' => $contractUntil,
                ':n' => $notes ?: null, ':o' => (int) $sort->fetchColumn() + 1, ':now1' => swim_now(), ':now2' => swim_now()]);
    } else {
        $pdo->prepare('UPDATE mod_swim_period_teachers SET role_label = :r, color_hex = :c, specialties_json = :s, contract_from = :cf, contract_until = :cu, notes = :n, updated_at = :now WHERE id = :id')
            ->execute([':r' => $role ?: null, ':c' => $color, ':s' => swim_json(array_values($specs)), ':cf' => $contractFrom, ':cu' => $contractUntil, ':n' => $notes ?: null, ':now' => swim_now(), ':id' => (int) $existing['id']]);
    }
    $recomputed = $days !== null ? swim_par_apply_teacher_days($pdo, $period, $userId, $days) : [];
    $pdo->commit();

    $msg = ($existing === null ? 'Profesor ' . $user['name'] . ' añadido a «' . $period['name'] . '».' : 'Profesor ' . $user['name'] . ' guardado.');
    if ($recomputed !== []) {
        $msg .= ' Horario curso recalculado: ' . implode(', ', $recomputed) . '.';
    }
    return swim_logged($pdo, 'profesor', ['ok' => true, 'message' => $msg, 'user_id' => $userId, 'recomputed_days' => $recomputed]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion save_period_teacher: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el profesor.'];
}
