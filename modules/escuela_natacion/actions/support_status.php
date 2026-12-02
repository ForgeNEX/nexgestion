<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/support_status.php
// POST: id, status (pendiente|en_revision|aprobada|asignada|realizada|cancelada).
// 'realizada' da por realizadas las clases asignadas; 'cancelada' retira las reasignaciones de hoy en adelante.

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
    $id = (int) ($_POST['id'] ?? 0);
    $status = strtolower(trim((string) ($_POST['status'] ?? '')));
    $labels = array_merge(swimd_proposal_statuses(), ['pendiente' => 'Pendiente Aprobación', 'en_revision' => 'En Revisión', 'aprobada' => 'Aprobada & Activa']);
    if (!isset($labels[$status])) {
        return ['ok' => false, 'error' => 'Estado de propuesta no válido.'];
    }
    $st = $pdo->prepare('SELECT id, code, status FROM mod_swim_support_proposals WHERE id = :id');
    $st->execute([':id' => $id]);
    $proposal = $st->fetch(PDO::FETCH_ASSOC);
    if (!$proposal) {
        return ['ok' => false, 'error' => 'La propuesta no existe.'];
    }
    if ($proposal['status'] === $status) {
        return swim_logged($pdo, 'apoyo_estado', ['ok' => true, 'message' => $proposal['code'] . ' ya estaba ' . mb_strtolower($labels[$status]) . '.']);
    }
    $rows = $pdo->prepare('SELECT student_id, status, assigned_date, assigned_slot_id FROM mod_swim_support_students WHERE proposal_id = :p');
    $rows->execute([':p' => $id]);
    $students = $rows->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $pending = count(array_filter($students, static fn($r) => $r['status'] === 'pendiente'));
    if ($status === 'asignada' && ($students === [] || $pending > 0)) {
        return ['ok' => false, 'error' => 'Solo puede pasar a «Asignada» cuando todos sus alumnos tienen hueco asignado (' . $pending . ' pendientes).'];
    }
    if ($status === 'realizada' && count($students) - $pending === 0) {
        return ['ok' => false, 'error' => 'No hay ninguna clase asignada que dar por realizada.'];
    }
    $pdo->beginTransaction();
    $removed = 0;
    if ($status === 'cancelada') {
        $today = swim_today();
        foreach ($students as $r) {
            if ($r['status'] === 'asignado' && $r['assigned_date'] && (string) $r['assigned_date'] >= $today && $r['assigned_slot_id']) {
                $res = swimd_remove_extra($pdo, (string) $r['assigned_date'], (int) $r['assigned_slot_id'], (int) $r['student_id']);
                if (!empty($res['ok'])) {
                    $removed++;
                }
            }
        }
    }
    if ($status === 'realizada') {
        $pdo->prepare("UPDATE mod_swim_support_students SET status = 'realizado' WHERE proposal_id = :p AND status = 'asignado'")->execute([':p' => $id]);
    }
    $pdo->prepare('UPDATE mod_swim_support_proposals SET status = :st, updated_at = :now WHERE id = :id')->execute([':st' => $status, ':now' => swim_now(), ':id' => $id]);
    $pdo->commit();
    return swim_logged($pdo, 'apoyo_estado', ['ok' => true, 'message' => $proposal['code'] . ': ' . $labels[$status] . ($removed > 0 ? ' · ' . $removed . ' reasignaciones retiradas.' : '.')]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion support_status: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar el estado de la propuesta.'];
}
