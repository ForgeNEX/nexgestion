<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/delete_period.php
// Elimina un periodo SOLO si no tiene horario curso, alumnos inscritos, cribado ni asistencia.
// Se llevan con él su profesorado, días, ratios de categorías y excepciones de franjas maestras.
// POST: period_id.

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
    $periodId = (int) swim_par_post('period_id');
    $period = swim_period($pdo, $periodId);
    if (!$period) {
        return ['ok' => false, 'error' => 'El periodo no existe.'];
    }
    $u = swim_par_period_usage($pdo, $periodId);
    if ($u['slots'] > 0 || $u['enrolled'] > 0 || $u['cribado'] > 0 || $u['students'] > 0 || $u['marks'] > 0 || $u['followups'] > 0) {
        $parts = [];
        if ($u['enrolled'] > 0) { $parts[] = $u['enrolled'] . ' alumnos inscritos'; }
        if ($u['cribado'] > 0) { $parts[] = $u['cribado'] . ' asignaciones de cribado'; }
        if ($u['slots'] > 0) { $parts[] = $u['slots'] . ' franjas de horario curso' . ($u['students'] > 0 ? ' con ' . $u['students'] . ' alumnos' : ''); }
        if ($u['marks'] > 0) { $parts[] = $u['marks'] . ' marcas de asistencia'; }
        if ($u['followups'] > 0) { $parts[] = $u['followups'] . ' seguimientos de llamada'; }
        return ['ok' => false, 'error' => 'No se puede eliminar «' . $period['name'] . '»: tiene ' . implode(', ', $parts) . '. Márcalo como «cerrado» para conservar el historial.', 'usage' => $u];
    }
    $pdo->beginTransaction();
    foreach (['mod_swim_period_teacher_days', 'mod_swim_period_teachers', 'mod_swim_period_categories', 'mod_swim_center_slot_overrides'] as $table) {
        $pdo->prepare('DELETE FROM ' . $table . ' WHERE period_id = :p')->execute([':p' => $periodId]);
    }
    $pdo->prepare('DELETE FROM mod_swim_periods WHERE id = :p')->execute([':p' => $periodId]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Periodo «' . $period['name'] . '» eliminado.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion delete_period: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el periodo.'];
}
