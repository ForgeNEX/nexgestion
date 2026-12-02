<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/save_closed_dates.php
// Días no lectivos (festivos y cierres) de un periodo (acción par_closed_dates de Parámetros).
// POST: period_id, dates = JSON [{"date":"2026-12-25","reason":"Navidad"}, …] (lista completa: sustituye a la anterior).
// Guarda en mod_swim_periods.closed_dates_json (migración 000009). Si la columna no existe, avisa.

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
try {
    $period = swim_period($pdo, (int) ($_POST['period_id'] ?? 0));
    if (!$period) {
        return ['ok' => false, 'error' => 'El periodo no existe.'];
    }
    if (!array_key_exists('closed_dates_json', $period)) {
        return ['ok' => false, 'error' => 'Falta aplicar la migración de festivos (000009): la base de datos aún no guarda días no lectivos.'];
    }
    $raw = $_POST['dates'] ?? '[]';
    $list = is_array($raw) ? $raw : json_decode((string) $raw, true);
    if (!is_array($list)) {
        return ['ok' => false, 'error' => 'La lista de días no lectivos no tiene un formato válido.'];
    }
    if (count($list) > 400) {
        return ['ok' => false, 'error' => 'Demasiados días no lectivos (máximo 400).'];
    }
    $out = [];
    foreach ($list as $item) {
        if (!is_array($item)) {
            return ['ok' => false, 'error' => 'La lista de días no lectivos no tiene un formato válido.'];
        }
        $date = swim_valid_date((string) ($item['date'] ?? ''));
        if ($date === null) {
            return ['ok' => false, 'error' => 'Fecha no válida: «' . mb_substr((string) ($item['date'] ?? ''), 0, 20) . '».'];
        }
        if ($date < (string) $period['starts_on'] || $date > (string) $period['ends_on']) {
            return ['ok' => false, 'error' => 'El ' . date('d/m/Y', (int) strtotime($date)) . ' está fuera de ' . $period['name'] . ' (' . date('d/m/Y', (int) strtotime((string) $period['starts_on'])) . ' – ' . date('d/m/Y', (int) strtotime((string) $period['ends_on'])) . ').'];
        }
        $reason = trim(preg_replace('/\s+/u', ' ', (string) ($item['reason'] ?? '')) ?? '');
        $out[$date] = mb_substr($reason, 0, 80);
    }
    ksort($out);
    $json = [];
    foreach ($out as $d => $r) {
        $json[] = ['date' => $d, 'reason' => $r];
    }
    $pdo->prepare('UPDATE mod_swim_periods SET closed_dates_json = :j, updated_at = :now WHERE id = :id')
        ->execute([':j' => $json !== [] ? swim_json($json) : null, ':now' => swim_now(), ':id' => $period['id']]);

    return swim_logged($pdo, 'parametros_festivos', [
        'ok' => true,
        'message' => $json === []
            ? 'Días no lectivos de ' . $period['name'] . ': ninguno.'
            : 'Días no lectivos de ' . $period['name'] . ' guardados: ' . count($json) . '.',
        'period_id' => $period['id'],
        'count' => count($json),
    ], (int) $period['id']);
} catch (Throwable $e) {
    error_log('escuela_natacion save_closed_dates: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los días no lectivos.'];
}
