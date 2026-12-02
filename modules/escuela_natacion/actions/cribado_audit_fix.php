<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: «Auto-Corregir» de la auditoría. POST: period_id y la firma de la incidencia
// (code, day, franja, teacher_user_id, slot_id) o all=1 para corregir todas las corregibles.
// La auditoría se recalcula SIEMPRE en el servidor: los alumnos afectados nunca vienen del cliente.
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
    $all = (string) ($_POST['all'] ?? '') === '1';
    $codes = ['RATIO_BREACH', 'TEACHER_SHIFT_MISMATCH', 'SPECIALTY_MISMATCH', 'COURSE_RATIO_BREACH'];
    $target = null;
    if (!$all) {
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $day = strtoupper(trim((string) ($_POST['day'] ?? '')));
        $rawFranja = trim((string) ($_POST['franja'] ?? ''));
        $franja = swim_valid_time($rawFranja);
        $teacherId = (int) ($_POST['teacher_user_id'] ?? 0);
        $slotId = (int) ($_POST['slot_id'] ?? 0);
        if (!in_array($code, $codes, true)) {
            return ['ok' => false, 'error' => 'Esta incidencia no se puede corregir automáticamente.'];
        }
        if (!in_array($day, $period['weekdays_list'], true) || $franja === null || $teacherId <= 0 || $slotId < 0) {
            return ['ok' => false, 'error' => 'Faltan datos de la incidencia.'];
        }
        $target = swim_cb_issue_key(['code' => $code, 'day' => $day, 'franja' => $franja, 'teacher_user_id' => $teacherId, 'slot_id' => $slotId]);
    }

    $fixedIssues = 0;
    $moved = 0;
    $unplaced = 0;
    $messages = [];
    $tried = [];
    for ($guardLoop = 0; $guardLoop < 60; $guardLoop++) {
        $issue = null;
        foreach (swim_cb_audit_safe($pdo, $period) as $i) {
            if (!$i['fixable'] || isset($tried[$i['key']])) {
                continue;
            }
            if ($target === null || $i['key'] === $target) {
                $issue = $i;
                break;
            }
        }
        if ($issue === null) {
            break;
        }
        $tried[$issue['key']] = true;
        $pdo->beginTransaction();
        $res = swim_cribado_audit_fix($pdo, $period, $issue);
        $pdo->commit();
        $fixedIssues++;
        $moved += (int) $res['fixed'];
        $unplaced += (int) $res['unplaced'];
        $messages[] = $issue['code'] . ': ' . $res['message'];
        if (!$all) {
            break;
        }
    }
    if ($fixedIssues === 0) {
        return $all
            ? ['ok' => true, 'tone' => 'info', 'message' => 'No hay incidencias corregibles: el pre-horario ya cumple ratios, turnos y especialidades.', 'remaining' => array_map('swim_cb_issue_public', swim_cb_audit_safe($pdo, $period))]
            : ['ok' => false, 'error' => 'La incidencia ya no existe (se ha corregido o el cuadrante ha cambiado). Vuelve a ejecutar la auditoría.'];
    }
    $remaining = array_map('swim_cb_issue_public', swim_cb_audit_safe($pdo, $period));
    $msg = $all
        ? 'Auto-Corregir todo: ' . $fixedIssues . ' incidencia' . ($fixedIssues === 1 ? '' : 's') . ' tratada' . ($fixedIssues === 1 ? '' : 's') . ' · ' . $moved . ' alumno(s) recolocados' . ($unplaced > 0 ? ' · ' . $unplaced . ' sin hueco compatible (Pendientes/Excedentes)' : '')
        : $messages[0];
    $open = count(array_filter($remaining, static fn($i) => $i['severity'] !== 'info'));
    swim_log($pdo, 'cribado_auditoria', $msg, ['issues' => $fixedIssues, 'moved' => $moved, 'unplaced' => $unplaced, 'remaining' => $open, 'all' => $all ? 1 : 0], (int) $period['id']);
    return ['ok' => true, 'message' => $msg, 'fixed_issues' => $fixedIssues, 'moved' => $moved, 'unplaced' => $unplaced, 'details' => $messages, 'remaining' => $remaining];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_audit_fix: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo corregir la incidencia.'];
}
