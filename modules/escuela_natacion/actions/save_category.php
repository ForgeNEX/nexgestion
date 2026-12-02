<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/save_category.php
// Catálogo global de categorías: alta (código generado del nombre en [a-z_], sin dígitos) o edición.
// POST: code (vacío = nueva), label, color_text, color_dot (#rrggbb), min_age_months, max_age_months (opcionales),
//       max_per_slot (1..20), is_active (1/0), sort_order (opcional).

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
    $code = swim_par_post('code');
    $existing = null;
    if ($code !== '') {
        $st = $pdo->prepare('SELECT * FROM mod_swim_categories WHERE code = :c');
        $st->execute([':c' => $code]);
        $existing = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$existing) {
            return ['ok' => false, 'error' => 'La categoría no existe.'];
        }
    }
    $label = mb_substr(swim_par_post('label'), 0, 60, 'UTF-8');
    if ($label === '') {
        return ['ok' => false, 'error' => 'Pon un nombre a la categoría.'];
    }
    $dup = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_categories WHERE LOWER(label) = :l AND code <> :c');
    $dup->execute([':l' => mb_strtolower($label, 'UTF-8'), ':c' => $code]);
    if ((int) $dup->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe una categoría llamada «' . $label . '».'];
    }
    $colorText = swim_par_valid_hex(swim_par_post('color_text') ?: (string) ($existing['color_text'] ?? '#334155'));
    $colorDot = swim_par_valid_hex(swim_par_post('color_dot') ?: (string) ($existing['color_dot'] ?? '#64748b'));
    if ($colorText === null || $colorDot === null) {
        return ['ok' => false, 'error' => 'Los colores deben tener el formato #rrggbb.'];
    }
    $age = static function (string $key) use ($existing): array {
        if ($existing !== null && !array_key_exists($key, $_POST)) {
            return [true, $existing[$key] !== null ? (int) $existing[$key] : null];
        }
        $raw = swim_par_post($key);
        if ($raw === '') {
            return [true, null];
        }
        $v = filter_var($raw, FILTER_VALIDATE_INT);
        return ($v === false || $v < 0 || $v > 1200) ? [false, null] : [true, (int) $v];
    };
    [$okMin, $minAge] = $age('min_age_months');
    [$okMax, $maxAge] = $age('max_age_months');
    if (!$okMin || !$okMax) {
        return ['ok' => false, 'error' => 'Las edades van en meses, entre 0 y 1200.'];
    }
    if ($minAge !== null && $maxAge !== null && $maxAge < $minAge) {
        return ['ok' => false, 'error' => 'La edad máxima no puede ser menor que la mínima.'];
    }
    $maxRaw = swim_par_post('max_per_slot');
    $max = filter_var($maxRaw === '' ? (string) ($existing['max_per_slot'] ?? 4) : $maxRaw, FILTER_VALIDATE_INT);
    if ($max === false || $max < 1 || $max > 20) {
        return ['ok' => false, 'error' => 'El cupo por defecto debe estar entre 1 y 20 alumnos.'];
    }
    $activeRaw = swim_par_post('is_active');
    $active = $activeRaw === '' ? (int) ($existing['is_active'] ?? 1) : (in_array($activeRaw, ['1', 'true', 'on'], true) ? 1 : 0);
    $sortRaw = swim_par_post('sort_order');

    if ($existing === null) {
        $base = swim_par_slug($label);
        if ($base === '') {
            return ['ok' => false, 'error' => 'El nombre debe contener letras para generar el código.'];
        }
        $newCode = swim_par_unique_code($pdo, 'mod_swim_categories', $base);
        $sort = $sortRaw !== '' && filter_var($sortRaw, FILTER_VALIDATE_INT) !== false ? (int) $sortRaw : (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM mod_swim_categories')->fetchColumn() + 1;
        $pdo->prepare('INSERT INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order, is_active, created_at, updated_at) VALUES (:code, :label, :max, :ct, :cd, :amin, :amax, :sort, :act, :now1, :now2)')
            ->execute([':code' => $newCode, ':label' => $label, ':max' => $max, ':ct' => $colorText, ':cd' => $colorDot, ':amin' => $minAge, ':amax' => $maxAge, ':sort' => $sort, ':act' => $active, ':now1' => swim_now(), ':now2' => swim_now()]);
        return ['ok' => true, 'message' => 'Categoría «' . $label . '» creada (código ' . $newCode . ').', 'code' => $newCode];
    }
    if ($active === 0) {
        $inUse = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_students WHERE category = :c AND is_active = 1");
        $inUse->execute([':c' => $code]);
        $n = (int) $inUse->fetchColumn();
        if ($n > 0 && swim_par_post('force') !== '1') {
            return ['ok' => false, 'error' => 'Hay ' . $n . ' alumnos activos en ' . $label . '. Cámbialos de categoría antes de desactivarla.', 'in_use' => $n];
        }
    }
    $sort = $sortRaw !== '' && filter_var($sortRaw, FILTER_VALIDATE_INT) !== false ? (int) $sortRaw : (int) $existing['sort_order'];
    $pdo->prepare('UPDATE mod_swim_categories SET label = :label, max_per_slot = :max, color_text = :ct, color_dot = :cd, min_age_months = :amin, max_age_months = :amax, sort_order = :sort, is_active = :act, updated_at = :now WHERE code = :code')
        ->execute([':label' => $label, ':max' => $max, ':ct' => $colorText, ':cd' => $colorDot, ':amin' => $minAge, ':amax' => $maxAge, ':sort' => $sort, ':act' => $active, ':now' => swim_now(), ':code' => $code]);
    return ['ok' => true, 'message' => 'Categoría «' . $label . '» guardada.', 'code' => $code];
} catch (Throwable $e) {
    error_log('escuela_natacion save_category: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la categoría.'];
}
