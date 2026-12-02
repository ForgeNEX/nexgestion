<?php
require_once __DIR__ . '/_guard.php';
$guard = time_tracker_action_bootstrap(__FILE__, ['time_tracker_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_common.php';

time_tracker_ensure_schema($pdo);

$userId = time_tracker_resolve_user_id();
if ($userId <= 0) {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

$historyDateFrom = trim((string) ($_GET['history_date_from'] ?? ''));
$historyDateTo = trim((string) ($_GET['history_date_to'] ?? ''));
$historyClientId = max(0, (int) ($_GET['history_client_id'] ?? 0));
$historyUserId = max(0, (int) ($_GET['history_user_id'] ?? 0));

$canManageTimeTracker = isset($GLOBALS['gestor_modulos'])
    && isset($GLOBALS['current_group_id'])
    && method_exists($GLOBALS['gestor_modulos'], 'tienePermiso')
    && $GLOBALS['gestor_modulos']->tienePermiso('time_tracker', 'time_tracker_panel.gestionar', (int) $GLOBALS['current_group_id']);

$scopeUserId = $userId;
if ($canManageTimeTracker && $historyUserId > 0) {
    $scopeUserId = $historyUserId;
}

$sql = "
    SELECT
        t.id,
        t.start_at,
        t.end_at,
        t.duration_sec,
        t.status,
        t.start_note,
        t.end_note,
        c.name AS client_name,
        p.name AS prospect_name,
        u.name AS user_name
    FROM mod_time_entries t
    LEFT JOIN clients c ON c.id = t.client_id
    LEFT JOIN prospects p ON p.id = t.prospect_id
    LEFT JOIN users u ON u.id = t.user_id
    WHERE t.user_id = :user_id
      AND t.status = 'stopped'
";
$params = [':user_id' => $scopeUserId];

if ($historyDateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $historyDateFrom)) {
    $sql .= "\n AND DATE(t.end_at) >= :history_date_from";
    $params[':history_date_from'] = $historyDateFrom;
}
if ($historyDateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $historyDateTo)) {
    $sql .= "\n AND DATE(t.end_at) <= :history_date_to";
    $params[':history_date_to'] = $historyDateTo;
}
if ($historyClientId > 0) {
    $sql .= "\n AND t.client_id = :history_client_id";
    $params[':history_client_id'] = $historyClientId;
}

$sql .= "\n ORDER BY t.end_at DESC, t.id DESC LIMIT 5000";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="time_tracker_export_' . date('Ymd_His') . '.csv"');
$out = fopen('php://output', 'w');
if ($out === false) {
    exit;
}

fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
fputcsv($out, ['id', 'usuario', 'cliente', 'lead', 'inicio', 'fin', 'duracion_segundos', 'estado', 'nota_inicio', 'nota_fin']);

foreach ($rows as $row) {
    fputcsv($out, [
        (int) ($row['id'] ?? 0),
        (string) ($row['user_name'] ?? ''),
        (string) ($row['client_name'] ?? ''),
        (string) ($row['prospect_name'] ?? ''),
        (string) ($row['start_at'] ?? ''),
        (string) ($row['end_at'] ?? ''),
        (int) ($row['duration_sec'] ?? 0),
        (string) ($row['status'] ?? ''),
        (string) ($row['start_note'] ?? ''),
        (string) ($row['end_note'] ?? ''),
    ]);
}

fclose($out);
exit;

