<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: motor de autoasignación (limit = 10 | 50 | all).
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/cribado_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;
/** @var PDO $pdo */
try {
    $period = swim_cb_period_from_post($pdo);
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    $rawLimit = strtolower(trim((string) ($_POST['limit'] ?? 'all')));
    $limit = null;
    if ($rawLimit !== 'all' && $rawLimit !== '') {
        $limit = (int) $rawLimit;
        if ($limit < 1 || $limit > 5000) {
            return ['ok' => false, 'error' => 'Número de alumnos no válido.'];
        }
    }
    $pdo->beginTransaction();
    // El motor cuenta alumnos colocados (students) y procesados (processed); el límite se aplica a los colocados.
    $res = swim_cribado_autoassign($pdo, $period, $limit, swim_valid_date((string) ($_POST['date'] ?? '')));
    $pdo->commit();
    $placed = (int) ($res['students'] ?? 0);
    $processed = (int) ($res['processed'] ?? $placed);
    if ((int) $res['assigned'] > 0) {
        $msg = '🚀 Éxito: Se asignaron ' . $res['assigned'] . ' huecos a ' . $placed . ' alumnos';
        if ($res['unplaced'] > 0) {
            $msg .= ' (' . $res['unplaced'] . ' quedan como excedente o pendientes)';
        }
        swim_log($pdo, 'cribado_autoasignacion', 'Autoasignación del cribado: ' . $res['assigned'] . ' huecos a ' . $placed . ' alumnos' . ($res['unplaced'] > 0 ? ' · ' . $res['unplaced'] . ' excedentes o pendientes' : ''), ['assigned' => $res['assigned'], 'students' => $placed, 'processed' => $processed, 'unplaced' => $res['unplaced'], 'limit' => $limit ?? 'all'], (int) $period['id']);
        return ['ok' => true, 'message' => $msg, 'assigned' => $res['assigned'], 'students' => $placed, 'processed' => $processed, 'unplaced' => $res['unplaced']];
    }
    return ['ok' => true, 'tone' => 'info', 'message' => 'No se encontraron huecos compatibles (Horario/Día/Especialidad)', 'assigned' => 0, 'students' => 0, 'processed' => $processed, 'unplaced' => $res['unplaced']];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_autoassign: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo ejecutar la autoasignación.'];
}
