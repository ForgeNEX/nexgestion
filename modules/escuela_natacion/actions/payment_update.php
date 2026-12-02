<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/payment_update.php  (id payment_update, vista natacion_finanzas)
// Cambia el estado de un cargo: pagado (con método), validacion, pendiente o anulado.
// POST: payment_id, status (pagado|validacion|pendiente|anulado), method (obligatorio si pagado:
// efectivo|tarjeta|transferencia|bizum; opcional en validación), notes (opcional).
// Sincroniza mod_swim_students.payment_status del alumno.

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
    $paymentId = (int) ($_POST['payment_id'] ?? 0);
    $status = strtolower(trim((string) ($_POST['status'] ?? '')));
    $method = strtolower(trim((string) ($_POST['method'] ?? '')));
    $notesRaw = isset($_POST['notes']) ? trim((string) $_POST['notes']) : null;
    if ($paymentId <= 0) {
        return ['ok' => false, 'error' => 'Cargo no válido.'];
    }
    if (!isset(swim_fin_statuses()[$status])) {
        return ['ok' => false, 'error' => 'Estado no válido.'];
    }
    if ($method !== '' && !isset(swim_fin_methods()[$method])) {
        return ['ok' => false, 'error' => 'Método de pago no válido.'];
    }
    if ($status === 'pagado' && $method === '') {
        return ['ok' => false, 'error' => 'Indica el método de pago (efectivo, tarjeta, transferencia o bizum).'];
    }
    if ($notesRaw !== null && (function_exists('mb_strlen') ? mb_strlen($notesRaw) : strlen($notesRaw)) > 500) {
        return ['ok' => false, 'error' => 'La nota no puede superar 500 caracteres.'];
    }

    $st = $pdo->prepare('SELECT p.*, s.first_name, s.last_name FROM mod_swim_payments p LEFT JOIN mod_swim_students s ON s.id = p.student_id WHERE p.id = :id');
    $st->execute([':id' => $paymentId]);
    $pay = $st->fetch(PDO::FETCH_ASSOC);
    if (!$pay) {
        return ['ok' => false, 'error' => 'El cargo no existe.'];
    }
    $current = (string) $pay['status'];
    if ($current === $status && !($status === 'pagado' && $method !== (string) ($pay['method'] ?? ''))) {
        return ['ok' => false, 'error' => 'El cargo ya está en ese estado.'];
    }

    $now = swim_now();
    $paidAt = $status === 'pagado' ? ($current === 'pagado' && $pay['paid_at'] ? (string) $pay['paid_at'] : $now) : null;
    $newMethod = match ($status) {
        'pagado' => $method,
        'validacion' => $method !== '' ? $method : ($pay['method'] ?: null),
        'pendiente' => null,
        default => $pay['method'] ?: null,
    };
    $notes = $notesRaw !== null ? ($notesRaw === '' ? null : $notesRaw) : ($pay['notes'] ?? null);

    $pdo->beginTransaction();
    $up = $pdo->prepare('UPDATE mod_swim_payments SET status = :st, paid_at = :pa, method = :me, notes = :no, updated_at = :u WHERE id = :id');
    $up->execute([':st' => $status, ':pa' => $paidAt, ':me' => $newMethod, ':no' => $notes, ':u' => $now, ':id' => $paymentId]);
    $studentStatus = swim_fin_sync_student($pdo, (int) $pay['student_id']);
    $pdo->commit();

    $name = trim((string) ($pay['first_name'] ?? '') . ' ' . (string) ($pay['last_name'] ?? ''));
    $label = match ($status) {
        'pagado' => 'Cobrado (' . swim_fin_methods()[$method] . ')',
        'validacion' => 'En validación',
        'pendiente' => 'Vuelto a pendiente',
        default => 'Anulado',
    };
    return swim_logged($pdo, 'pago', ['ok' => true, 'message' => $label . ': ' . (string) $pay['concept'] . ($name !== '' ? ' · ' . $name : '') . '.',
        'payment_id' => $paymentId, 'status' => $status, 'student_payment_status' => $studentStatus]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion payment_update: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el pago.'];
}
