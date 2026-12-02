<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: activa o desactiva una franja maestra del centro para un día del periodo.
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
    $day = strtoupper(trim((string) ($_POST['day'] ?? '')));
    $franja = swim_valid_time((string) ($_POST['franja'] ?? ''));
    if (!isset(swim_days()[$day]) || !in_array($day, $period['weekdays_list'], true) || $franja === null) {
        return ['ok' => false, 'error' => 'Día o franja no válidos.'];
    }
    $current = null;
    foreach (swim_center_slots($pdo, $period, $day) as $c) {
        if ($c['hora'] === $franja) {
            $current = $c;
        }
    }
    if (!$current) {
        return ['ok' => false, 'error' => 'La franja ' . $franja . ' no existe en este periodo.'];
    }
    $raw = $_POST['active'] ?? null;
    $active = ($raw === null || $raw === '') ? !$current['activa'] : in_array(strtolower((string) $raw), ['1', 'true', 'on', 'si', 'sí'], true);

    $sel = $pdo->prepare('SELECT id FROM mod_swim_center_slot_overrides WHERE period_id = :p AND day = :d AND franja = :f');
    $sel->execute([':p' => $period['id'], ':d' => $day, ':f' => $franja]);
    $id = (int) ($sel->fetchColumn() ?: 0);
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_swim_center_slot_overrides SET is_active = :a WHERE id = :id')->execute([':a' => $active ? 1 : 0, ':id' => $id]);
    } else {
        $pdo->prepare('INSERT INTO mod_swim_center_slot_overrides (period_id, day, franja, is_active) VALUES (:p, :d, :f, :a)')
            ->execute([':p' => $period['id'], ':d' => $day, ':f' => $franja, ':a' => $active ? 1 : 0]);
    }
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_cribado_assignments WHERE period_id = :p AND day = :d AND franja = :f');
    $cnt->execute([':p' => $period['id'], ':d' => $day, ':f' => $franja]);
    $n = (int) $cnt->fetchColumn();
    $msg = 'Franja ' . $franja . ' ' . ($active ? 'activada' : 'desactivada') . ' el ' . swim_days()[$day];
    if (!$active && $n > 0) {
        $msg .= ' (' . $n . ' alumno' . ($n === 1 ? '' : 's') . ' asignado' . ($n === 1 ? '' : 's') . ' se conserva' . ($n === 1 ? '' : 'n') . ')';
    }
    return swim_logged($pdo, 'cribado_franja', ['ok' => true, 'message' => $msg, 'active' => $active, 'day' => $day, 'franja' => $franja], (int) $period['id']);
} catch (Throwable $e) {
    error_log('escuela_natacion cribado_toggle_franja: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar la franja.'];
}
