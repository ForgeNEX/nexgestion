<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/payments_generate.php  (id payments_generate, vista natacion_finanzas)
// «Generar mensualidades del mes»: crea el cargo «Mensualidad <Mes> <Año>» por alumno.
// POST: period_month 'YYYY-MM', due_day (1-28, 5 por defecto),
//       scope 'horario' (alumnos activos con franja vigente en el horario curso ese mes, por defecto)
//             | 'todos' (todos los alumnos activos con cuota > 0).
// No duplica: si ya existe el cargo (UNIQUE student_id, period_month, concept) lo cuenta como existente.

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
    $month = swim_fin_valid_month((string) ($_POST['period_month'] ?? ''));
    if ($month === null) {
        return ['ok' => false, 'error' => 'Indica un mes válido (AAAA-MM).'];
    }
    $dueDayRaw = trim((string) ($_POST['due_day'] ?? ''));
    $dueDay = $dueDayRaw === '' ? 5 : (int) $dueDayRaw;
    if (!preg_match('/^\d{1,2}$/', $dueDayRaw === '' ? '5' : $dueDayRaw) || $dueDay < 1 || $dueDay > 28) {
        return ['ok' => false, 'error' => 'El día de vencimiento debe estar entre 1 y 28.'];
    }
    $scope = (string) ($_POST['scope'] ?? 'horario');
    if (!in_array($scope, ['horario', 'todos'], true)) {
        return ['ok' => false, 'error' => 'Criterio de generación no válido.'];
    }
    if (!swim_fin_ready($pdo)) {
        return ['ok' => false, 'error' => 'Falta aplicar la actualización del módulo (tabla de pagos).'];
    }

    $first = $month . '-01';
    $last = date('Y-m-t', strtotime($first));
    $dueDate = sprintf('%s-%02d', $month, $dueDay);
    $concept = swim_fin_concept($month);
    $today = swim_today();

    if ($scope === 'horario') {
        $st = $pdo->prepare('SELECT DISTINCT s.id, s.monthly_fee_cents FROM mod_swim_students s
            INNER JOIN mod_swim_slot_students ss ON ss.student_id = s.id
            WHERE s.is_active = 1 AND ss.valid_from <= :last AND (ss.valid_until IS NULL OR ss.valid_until >= :first)
            ORDER BY s.id');
        $st->execute([':last' => $last, ':first' => $first]);
    } else {
        $st = $pdo->query('SELECT id, monthly_fee_cents FROM mod_swim_students WHERE is_active = 1 AND monthly_fee_cents > 0 ORDER BY id');
    }
    $students = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($students === []) {
        return ['ok' => false, 'error' => $scope === 'horario'
            ? 'Ningún alumno activo tiene franja en el horario curso en ' . swim_fin_month_label($month) . '. Consolida el cribado o usa «Todos los alumnos activos».'
            : 'No hay alumnos activos con cuota mensual.'];
    }

    $exists = $pdo->prepare('SELECT id FROM mod_swim_payments WHERE student_id = :s AND period_month = :m AND concept = :c');
    $ins = $pdo->prepare('INSERT INTO mod_swim_payments (student_id, period_month, concept, due_date, amount_cents, status, created_by_user_id, created_at, updated_at)
        VALUES (:s, :m, :c, :d, :a, :st, :u, :ca, :ua)');
    $created = 0;
    $existing = 0;
    $noFee = 0;
    $amount = 0;
    $touched = [];
    $now = swim_now();
    $uid = swim_user_id() ?: null;

    $pdo->beginTransaction();
    foreach ($students as $row) {
        $sid = (int) $row['id'];
        $fee = (int) $row['monthly_fee_cents'];
        if ($fee <= 0) {
            $noFee++;
            continue;
        }
        $exists->execute([':s' => $sid, ':m' => $month, ':c' => $concept]);
        if ($exists->fetchColumn() !== false) {
            $existing++;
            continue;
        }
        try {
            $ins->execute([':s' => $sid, ':m' => $month, ':c' => $concept, ':d' => $dueDate, ':a' => $fee, ':st' => 'pendiente', ':u' => $uid, ':ca' => $now, ':ua' => $now]);
        } catch (PDOException $dup) {
            if ((string) $dup->getCode() !== '23000') {
                throw $dup;
            }
            $existing++; // otro usuario lo creó a la vez (UNIQUE)
            continue;
        }
        $created++;
        $amount += $fee;
        $touched[] = $sid;
    }
    foreach ($touched as $sid) {
        swim_fin_sync_student($pdo, $sid, $today);
    }
    $pdo->commit();

    $msg = $created > 0
        ? sprintf('%s: %d cargo%s creado%s (%s)', $concept, $created, $created === 1 ? '' : 's', $created === 1 ? '' : 's', swim_fin_eur($amount))
        : sprintf('%s: no se ha creado ningún cargo nuevo', $concept);
    if ($existing > 0) {
        $msg .= sprintf('; %d ya existía%s', $existing, $existing === 1 ? '' : 'n');
    }
    if ($noFee > 0) {
        $msg .= sprintf('; %d sin cuota', $noFee);
    }
    return swim_logged($pdo, 'mensualidades', ['ok' => true, 'message' => $msg . '.', 'created' => $created, 'existing' => $existing, 'no_fee' => $noFee,
        'amount_cents' => $amount, 'period_month' => $month, 'concept' => $concept, 'due_date' => $dueDate, 'scope' => $scope]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion payments_generate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron generar las mensualidades.'];
}
