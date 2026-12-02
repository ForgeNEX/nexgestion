<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/attendance_qr.php  (id attendance_qr)
// Ingreso rápido: busca al alumno por su código STU (o student_id al tocarlo en la lista),
// localiza su clase de HOY (habitual o extra reservado) y la marca como presente.
// POST: code (STU-xxxx, stu-xxxx o el número suelto xxxx) | student_id.
// No sobrepasa el cupo: si su aviso liberó la plaza y un extra ya la ocupa, se rechaza (como daily_mark).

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
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $student = null;
    if ($code !== '') {
        if (preg_match('/^[A-Z0-9 _-]{1,40}$/', $code) !== 1) {
            return ['ok' => false, 'error' => 'Código QR no encontrado en el sistema'];
        }
        $student = swim_as_find_student_by_code($pdo, $code);
        if (!$student) {
            return ['ok' => false, 'error' => 'Código QR no encontrado en el sistema'];
        }
    } elseif ($studentId > 0) {
        $st = $pdo->prepare('SELECT id, first_name, last_name, is_active FROM mod_swim_students WHERE id = :id');
        $st->execute([':id' => $studentId]);
        $student = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$student) {
            return ['ok' => false, 'error' => 'Código QR no encontrado en el sistema'];
        }
    } else {
        return ['ok' => false, 'error' => 'Introduce el código del alumno (p. ej. STU-1001).'];
    }
    $studentId = (int) $student['id'];
    $name = trim((string) $student['first_name'] . ' ' . (string) $student['last_name']);
    if ((int) $student['is_active'] !== 1) {
        return ['ok' => false, 'error' => $name . ' está de baja.'];
    }
    $today = swim_today();
    $dayName = swim_days()[swim_day_letter_for_date($today) ?? ''] ?? 'hoy';

    // Clase de HOY según la proyección del día (la misma que usan el horario diario y daily_mark).
    $proj = swim_day_projection($pdo, $today);
    if (!empty($proj['closed'])) {
        return ['ok' => false, 'error' => 'Hoy no hay clases: ' . $proj['closed'] . '.'];
    }
    $regular = null;
    $extra = null;
    foreach ($proj['teachers'] ?? [] as $col) {
        foreach ($col['slots'] as $slot) {
            foreach ($slot['regular'] as $r) {
                if ((int) $r['student_id'] === $studentId && $regular === null) {
                    $regular = ['slot' => $slot, 'row' => $r];
                }
            }
            foreach ($slot['extras'] as $x) {
                if ((int) $x['student_id'] === $studentId && $extra === null) {
                    $extra = ['slot' => $slot, 'row' => $x];
                }
            }
        }
    }
    // Con un cambio puntual hoy, el alumno entra en la franja de destino (extra).
    $target = ($regular && $regular['row']['status'] === 'cambio' && $extra) ? $extra : ($regular ?? $extra);
    if (!$target) {
        return ['ok' => false, 'error' => $name . ' no tiene clase hoy (' . mb_strtolower($dayName, 'UTF-8') . ').'];
    }
    $slot = $target['slot'];
    $slotId = (int) $slot['id'];
    $prev = (string) $target['row']['status'];
    $isExtra = $target === $extra;
    $hour = substr((string) $slot['start_time'], 0, 5) . '-' . substr((string) $slot['end_time'], 0, 5);
    if ($prev === 'presente') {
        // Mismo texto que el prototipo; «already» indica que ya constaba (no se vuelve a anotar en la actividad).
        return ['ok' => true, 'message' => '✓ Entrado: ' . $name, 'already' => true, 'student_id' => $studentId, 'slot_id' => $slotId, 'status' => 'presente', 'hours' => $hour];
    }
    if (!$isExtra && $prev === 'cambio') {
        return ['ok' => false, 'error' => $name . ' tiene un cambio puntual hoy: deshazlo antes de registrar su entrada en la clase habitual.'];
    }
    // Si su marca previa liberó la plaza (avisada) y ya la ocupa un extra, no se puede recuperar (igual que daily_mark).
    if (!$isExtra && in_array($prev, swim_freeing_statuses(), true)) {
        $occupied = 0;
        foreach ($slot['regular'] as $r) {
            if (!in_array($r['status'], swim_freeing_statuses(), true)) {
                $occupied++;
            }
        }
        $occupied += count($slot['extras']);
        if ($occupied + 1 > (int) $slot['capacity']) {
            return ['ok' => false, 'error' => 'La plaza que liberó ' . $name . ' ya está reasignada. Quita antes la reasignación de esa franja.'];
        }
    }
    $pdo->beginTransaction();
    swim_mark_set($pdo, $today, $slotId, $studentId, 'presente', ['source' => 'qr']);
    if ($isExtra && !empty($target['row']['proposal_id'])) {
        $pdo->prepare("UPDATE mod_swim_support_students SET status = 'realizado' WHERE proposal_id = :p AND student_id = :s AND assigned_date = :d AND assigned_slot_id = :slot")
            ->execute([':p' => (int) $target['row']['proposal_id'], ':s' => $studentId, ':d' => $today, ':slot' => $slotId]);
        if (function_exists('swimd_refresh_proposal')) { swimd_refresh_proposal($pdo, (int) $target['row']['proposal_id']); }
    }
    $pdo->commit();
    return swim_logged($pdo, 'asistencia_qr', ['ok' => true, 'message' => '✓ Entrado: ' . $name, 'student_id' => $studentId, 'slot_id' => $slotId, 'status' => 'presente', 'hours' => $hour], isset($proj['period']['id']) ? (int) $proj['period']['id'] : null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion attendance_qr: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar la entrada.'];
}
