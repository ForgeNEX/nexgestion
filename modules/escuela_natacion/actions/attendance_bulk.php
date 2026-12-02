<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/attendance_bulk.php  (id attendance_bulk)
// «Guardar Parte de Asistencia»: marca como presentes a los alumnos que siguen sin marca
// (habituales pendientes y extras reservados) en una fecha, para una clase o para todo el día.
// POST: date, slot_id (opcional; vacío = todas las clases del día).

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/diario_helpers.php';
require_once dirname(__DIR__) . '/includes/asistencia_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$pdo = swim_as_pdo($pdo ?? null);
if (!$pdo) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

try {
    $date = swim_valid_date((string) ($_POST['date'] ?? ''));
    $slotId = (int) ($_POST['slot_id'] ?? 0);
    if ($date === null) {
        return ['ok' => false, 'error' => 'Fecha no válida.'];
    }
    if ($date > swim_today()) {
        return ['ok' => false, 'error' => 'No se puede pasar lista de un día futuro (solo avisos de ausencia).'];
    }
    $proj = swim_day_projection($pdo, $date);
    if (!$proj['period'] || $proj['teachers'] === []) {
        return ['ok' => false, 'error' => 'No hay clases programadas ese día.'];
    }
    $found = $slotId <= 0;
    $count = 0;
    $done = $pdo->prepare("UPDATE mod_swim_support_students SET status = 'realizado' WHERE proposal_id = :p AND student_id = :s AND assigned_date = :d AND assigned_slot_id = :slot");
    $pdo->beginTransaction();
    foreach ($proj['teachers'] as $col) {
        foreach ($col['slots'] as $slot) {
            if ($slotId > 0 && (int) $slot['id'] !== $slotId) {
                continue;
            }
            $found = true;
            if ($col['absent'] && $slotId <= 0) {
                continue; // profesor ausente ese día: no se da la clase por impartida en bloque
            }
            foreach ($slot['regular'] as $r) {
                if ($r['status'] === 'pendiente') {
                    swim_mark_set($pdo, $date, (int) $slot['id'], (int) $r['student_id'], 'presente', ['source' => 'parte']);
                    $count++;
                }
            }
            foreach ($slot['extras'] as $x) {
                if ($x['status'] === 'reservado') {
                    swim_mark_set($pdo, $date, (int) $slot['id'], (int) $x['student_id'], 'presente', ['source' => 'parte']);
                    $count++;
                    if (!empty($x['proposal_id'])) {
                        // Clase de apoyo impartida: el alumno de la propuesta pasa a «realizado» (igual que daily_mark).
                        $done->execute([':p' => (int) $x['proposal_id'], ':s' => (int) $x['student_id'], ':d' => $date, ':slot' => (int) $slot['id']]);
                        if (function_exists('swimd_refresh_proposal')) { swimd_refresh_proposal($pdo, (int) $x['proposal_id']); }
                    }
                }
            }
        }
    }
    $pdo->commit();
    if (!$found) {
        return ['ok' => false, 'error' => 'La clase no existe ese día.'];
    }
    return swim_logged($pdo, 'parte_asistencia', ['ok' => true, 'message' => $count > 0
        ? 'Parte guardado: ' . $count . ' alumno' . ($count === 1 ? '' : 's') . ' sin marca pasa' . ($count === 1 ? '' : 'n') . ' a presente.'
        : 'Parte guardado: todos los alumnos ya tenían marca.', 'count' => $count], isset($proj['period']['id']) ? (int) $proj['period']['id'] : null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion attendance_bulk: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el parte de asistencia.'];
}
