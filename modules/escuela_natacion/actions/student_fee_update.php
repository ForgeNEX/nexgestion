<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/student_fee_update.php  (id student_fee_update, vista natacion_finanzas)
// Cambia la cuota mensual de un alumno (se guarda en céntimos).
// POST: student_id, euros ('65', '65,50' o '65.5'; 0 a 5.000), apply_pending (1 = actualizar también
// sus cargos pendientes o en validación de este mes y posteriores).

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/finanzas_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$pdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

try {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $cents = swim_fin_parse_euros($_POST['euros'] ?? '');
    $applyPending = in_array((string) ($_POST['apply_pending'] ?? '0'), ['1', 'true', 'on', 'si'], true);
    if ($studentId <= 0) {
        return ['ok' => false, 'error' => 'Alumno no válido.'];
    }
    if ($cents === null || $cents > 500000) {
        return ['ok' => false, 'error' => 'Indica una cuota válida en euros (0 a 5.000, hasta 2 decimales).'];
    }
    $st = $pdo->prepare('SELECT id, first_name, last_name, monthly_fee_cents FROM mod_swim_students WHERE id = :id');
    $st->execute([':id' => $studentId]);
    $student = $st->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        return ['ok' => false, 'error' => 'El alumno no existe.'];
    }

    $now = swim_now();
    $pdo->beginTransaction();
    $up = $pdo->prepare('UPDATE mod_swim_students SET monthly_fee_cents = :f, updated_at = :u WHERE id = :id');
    $up->execute([':f' => $cents, ':u' => $now, ':id' => $studentId]);
    $updatedCharges = 0;
    if ($applyPending && swim_fin_ready($pdo)) {
        $upP = $pdo->prepare("UPDATE mod_swim_payments SET amount_cents = :a, updated_at = :u WHERE student_id = :s AND status IN ('pendiente','validacion') AND period_month >= :m");
        $upP->execute([':a' => $cents, ':u' => $now, ':s' => $studentId, ':m' => date('Y-m')]);
        $updatedCharges = $upP->rowCount();
    }
    $pdo->commit();

    $name = trim((string) $student['first_name'] . ' ' . (string) $student['last_name']);
    $msg = 'Cuota de ' . $name . ': ' . swim_fin_eur($cents) . '/mes';
    if ($updatedCharges > 0) {
        $msg .= sprintf(' (%d cargo%s pendiente%s actualizado%s)', $updatedCharges, $updatedCharges === 1 ? '' : 's', $updatedCharges === 1 ? '' : 's', $updatedCharges === 1 ? '' : 's');
    }
    return ['ok' => true, 'message' => $msg . '.', 'student_id' => $studentId, 'monthly_fee_cents' => $cents,
        'previous_fee_cents' => (int) $student['monthly_fee_cents'], 'updated_charges' => $updatedCharges];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion student_fee_update: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la cuota.'];
}
