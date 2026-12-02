<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/support_assign.php
// POST: proposal_id, student_id, date, slot_id. Asigna el alumno de la propuesta a un hueco libre de esa fecha
// con la misma lógica que daily_reassign (kind 'apoyo').

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/diario_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
$pdo = swimd_action_pdo($pdo ?? null);
if (!$pdo) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

try {
    $proposalId = (int) ($_POST['proposal_id'] ?? 0);
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $date = swim_valid_date((string) ($_POST['date'] ?? ''));
    $slotId = (int) ($_POST['slot_id'] ?? 0);
    if ($proposalId <= 0) {
        return ['ok' => false, 'error' => 'Falta la propuesta.'];
    }
    if ($date === null) {
        return ['ok' => false, 'error' => 'Fecha no válida.'];
    }
    if ($slotId <= 0) {
        return ['ok' => false, 'error' => 'Elige un hueco libre.'];
    }
    return swim_logged($pdo, 'apoyo_asignado', swimd_reassign($pdo, $date, $slotId, $studentId, 'apoyo', $proposalId, null));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion support_assign: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo asignar la clase de apoyo.'];
}
