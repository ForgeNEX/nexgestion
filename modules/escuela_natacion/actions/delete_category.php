<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */
// modules/escuela_natacion/actions/delete_category.php
// Borra una categoría del catálogo global (alta de alumno › Gestionar categorías).
// POST: code. No se borra si hay alumnos activos en ella ni si es la última activa; al borrar se quitan
// sus ratios por periodo y la referencia en franjas y propuestas de apoyo (quedan «sin categoría»).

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
    $st = $pdo->prepare('SELECT code, label, is_active FROM mod_swim_categories WHERE code = :c');
    $st->execute([':c' => $code]);
    $cat = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($code === '' || !$cat) {
        return ['ok' => false, 'error' => 'La categoría no existe.'];
    }
    $label = (string) $cat['label'];
    $inUse = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_students WHERE category = :c AND is_active = 1');
    $inUse->execute([':c' => $code]);
    $n = (int) $inUse->fetchColumn();
    if ($n > 0) {
        return ['ok' => false, 'error' => 'No se puede borrar «' . $label . '»: tiene ' . $n . ' alumno' . ($n === 1 ? '' : 's') . ' activo' . ($n === 1 ? '' : 's') . '. Cámbialos de categoría antes de borrarla.', 'in_use' => $n];
    }
    if ((int) $cat['is_active'] === 1) {
        $others = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_categories WHERE is_active = 1 AND code <> :c');
        $others->execute([':c' => $code]);
        if ((int) $others->fetchColumn() === 0) {
            return ['ok' => false, 'error' => 'Es la única categoría activa: crea otra antes de borrarla.'];
        }
    }
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM mod_swim_period_categories WHERE category_code = :c')->execute([':c' => $code]);
    $pdo->prepare('UPDATE mod_swim_course_slots SET category_code = NULL WHERE category_code = :c')->execute([':c' => $code]);
    $pdo->prepare('UPDATE mod_swim_support_proposals SET category_code = NULL WHERE category_code = :c')->execute([':c' => $code]);
    $pdo->prepare('DELETE FROM mod_swim_categories WHERE code = :c')->execute([':c' => $code]);
    $pdo->commit();
    if (function_exists('swim_log')) {
        swim_log($pdo, 'categoria', 'Categoría «' . $label . '» borrada', ['code' => $code]);
    }
    return ['ok' => true, 'message' => 'Categoría «' . $label . '» borrada.', 'code' => $code];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion delete_category: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo borrar la categoría.'];
}
