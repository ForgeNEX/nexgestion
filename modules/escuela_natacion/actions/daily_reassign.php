<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/daily_reassign.php  (ids daily_reassign | panel_reassign)
// POST: date, slot_id (destino), student_id, kind (apoyo|cambio_puntual|recuperacion), proposal_id?, origin_slot_id?, notes?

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
    if ($date === null) {
        return ['ok' => false, 'error' => 'Fecha no válida.'];
    }
    $proposalId = (int) ($_POST['proposal_id'] ?? 0);
    $originSlotId = (int) ($_POST['origin_slot_id'] ?? 0);
    return swim_logged($pdo, 'reasignacion', swimd_reassign(
        $pdo,
        $date,
        (int) ($_POST['slot_id'] ?? 0),
        (int) ($_POST['student_id'] ?? 0),
        strtolower(trim((string) ($_POST['kind'] ?? 'apoyo'))),
        $proposalId > 0 ? $proposalId : null,
        $originSlotId > 0 ? $originSlotId : null,
        mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 500)
    ));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion daily_reassign: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reasignar el hueco.'];
}
