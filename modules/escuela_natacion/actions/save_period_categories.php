<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/save_period_categories.php
// Ratios por categoría de un periodo (píldoras «Max: N» + interruptor de habilitada).
// POST: period_id, categories = JSON [{"code":"bebe","max":2,"enabled":1}, …] (solo códigos del catálogo; max 1..20).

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
    $rows = swim_par_post_json('categories');
    if ($rows === null || $rows === []) {
        return ['ok' => false, 'error' => 'No llegaron categorías que guardar.'];
    }
    $catalog = swim_categories($pdo);
    $clean = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'Formato de categorías no válido.'];
        }
        $code = (string) ($row['code'] ?? '');
        if (!isset($catalog[$code])) {
            return ['ok' => false, 'error' => 'La categoría «' . $code . '» no existe en el catálogo.'];
        }
        $max = filter_var($row['max'] ?? null, FILTER_VALIDATE_INT);
        if ($max === false || $max === null || $max < 1 || $max > 20) {
            return ['ok' => false, 'error' => 'El máximo de ' . $catalog[$code]['label'] . ' debe estar entre 1 y 20 alumnos.'];
        }
        $enabled = in_array($row['enabled'] ?? 1, [true, 1, '1', 'true', 'on'], true) ? 1 : 0;
        $clean[$code] = ['max' => (int) $max, 'enabled' => $enabled];
    }
    if (!array_filter($clean, static fn($c) => $c['enabled'] === 1)) {
        return ['ok' => false, 'error' => 'Deja al menos una categoría habilitada en el periodo.'];
    }
    $pdo->beginTransaction();
    $sel = $pdo->prepare('SELECT id FROM mod_swim_period_categories WHERE period_id = :p AND category_code = :c');
    $upd = $pdo->prepare('UPDATE mod_swim_period_categories SET max_per_slot = :m, is_enabled = :e WHERE id = :id');
    $ins = $pdo->prepare('INSERT INTO mod_swim_period_categories (period_id, category_code, max_per_slot, is_enabled) VALUES (:p, :c, :m, :e)');
    foreach ($clean as $code => $c) {
        $sel->execute([':p' => $period['id'], ':c' => $code]);
        $id = (int) ($sel->fetchColumn() ?: 0);
        if ($id > 0) {
            $upd->execute([':m' => $c['max'], ':e' => $c['enabled'], ':id' => $id]);
        } else {
            $ins->execute([':p' => $period['id'], ':c' => $code, ':m' => $c['max'], ':e' => $c['enabled']]);
        }
    }
    $pdo->commit();
    $on = count(array_filter($clean, static fn($c) => $c['enabled'] === 1));
    return ['ok' => true, 'message' => 'Ratios guardados: ' . $on . ' categorías habilitadas en «' . $period['name'] . '».'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion save_period_categories: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los ratios.'];
}
