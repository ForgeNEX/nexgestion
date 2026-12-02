<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/waitlist_find_spots.php
// Lista de Espera · «Buscar Cupo»: franjas del HORARIO CURSO del periodo compatibles con los días
// pedidos que aún no tiene cubiertos, la categoría (misma categoría o franja vacía dentro de la
// jornada), la especialidad del profesor y el cupo libre desde la fecha elegida, ordenadas por
// cercanía a la hora pedida.
// POST: period_id, student_id, valid_from (opcional = hoy o inicio del periodo).

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/lista_espera_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
try {
    $period = swim_period($pdo, swim_le_post_int('period_id'));
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    if ((string) $period['status'] === 'cerrado') {
        return ['ok' => false, 'error' => 'El periodo está cerrado.'];
    }
    $studentId = swim_le_post_int('student_id');
    $st = $pdo->prepare('SELECT status FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
    $st->execute([':p' => $period['id'], ':s' => $studentId]);
    $status = $st->fetchColumn();
    if ($studentId <= 0 || $status === false) {
        return ['ok' => false, 'error' => 'El alumno no está inscrito en este periodo.'];
    }
    if ((string) $status === 'baja') {
        return ['ok' => false, 'error' => 'El alumno está de baja en este periodo.'];
    }
    [$validFrom, $dateError] = swim_le_valid_from($period, swim_le_post('valid_from'));
    if ($dateError !== null) {
        return ['ok' => false, 'error' => $dateError];
    }
    $result = swim_le_find_spots($pdo, $period, $studentId, (string) $validFrom);
    if ($result['student']['category'] === '') {
        return ['ok' => false, 'error' => $result['student']['name'] . ' no tiene categoría: asígnale una en Alumnos antes de buscar cupo.'];
    }
    $first = explode(' ', $result['student']['name'])[0];
    $pendingDays = array_map(static fn($d) => $d['name'], $result['days']);
    if ($result['days'] === []) {
        $message = $first . ' ya tiene franja en todos los días que pidió.';
    } elseif ($result['total'] === 0) {
        $message = 'No hay cupo compatible para ' . $first . ' (' . implode(', ', $pendingDays) . '). Revisa el Cribado para abrir hueco o añadir un profesor.';
    } else {
        $message = $result['total'] . ($result['total'] === 1 ? ' franja compatible' : ' franjas compatibles') . ' para ' . $first . '.';
    }
    return [
        'ok' => true,
        'message' => $message,
        'valid_from' => $validFrom,
        'student' => $result['student'],
        'requested' => $result['requested'],
        'covered' => $result['covered'],
        'days' => $result['days'],
        'total' => $result['total'],
        'suggest_cribado' => $result['days'] !== [] && $result['total'] === 0,
        'cribado_url' => 'router.php?view=natacion_cribado&period_id=' . (int) $period['id'],
    ];
} catch (Throwable $e) {
    error_log('escuela_natacion waitlist_find_spots: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo buscar cupo.'];
}
