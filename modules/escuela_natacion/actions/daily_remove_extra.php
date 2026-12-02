<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/daily_remove_extra.php
// POST: date, slot_id, student_id. Borra la marca extra; si era un cambio puntual borra la marca 'cambio' del origen.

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
    $date = swim_valid_date((string) ($_POST['date'] ?? ''));
    $slotId = (int) ($_POST['slot_id'] ?? 0);
    $studentId = (int) ($_POST['student_id'] ?? 0);
    if ($date === null) {
        return ['ok' => false, 'error' => 'Fecha no válida.'];
    }
    if ($slotId <= 0 || $studentId <= 0) {
        return ['ok' => false, 'error' => 'Faltan la franja o el alumno.'];
    }
    return swim_logged($pdo, 'reasignacion_deshecha', swimd_remove_extra($pdo, $date, $slotId, $studentId));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion daily_remove_extra: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo quitar la reasignación.'];
}
