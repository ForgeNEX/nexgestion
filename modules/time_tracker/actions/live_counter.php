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
    header('Content-Type: text/plain; charset=utf-8');
    echo '00:00:00';
    exit;
}

$elapsed = 0;
try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmtElapsed = $pdo->prepare("
            SELECT CAST(strftime('%s', 'now') AS INTEGER) - CAST(strftime('%s', start_at) AS INTEGER) AS elapsed_sec
            FROM mod_time_entries
            WHERE user_id = :user_id AND status = 'running'
            ORDER BY id DESC
            LIMIT 1
        ");
    } else {
        $stmtElapsed = $pdo->prepare("
            SELECT TIMESTAMPDIFF(SECOND, start_at, NOW()) AS elapsed_sec
            FROM mod_time_entries
            WHERE user_id = :user_id AND status = 'running'
            ORDER BY id DESC
            LIMIT 1
        ");
    }
    $stmtElapsed->execute([':user_id' => $userId]);
    $elapsed = max(0, (int) ($stmtElapsed->fetchColumn() ?: 0));
} catch (Throwable $e) {
    $elapsed = 0;
}

if ($elapsed <= 0) {
    $startTs = (int) ($_GET['start_ts'] ?? 0);
    if ($startTs > 0 && $startTs <= (time() + 86400)) {
        $elapsed = max(0, time() - $startTs);
    }
}

$h = (int) floor($elapsed / 3600);
$m = (int) floor(($elapsed % 3600) / 60);
$s = (int) ($elapsed % 60);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
printf('%02d:%02d:%02d', $h, $m, $s);
exit;

