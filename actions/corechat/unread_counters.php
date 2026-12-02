<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

return [
    'ok' => true,
    'launcher' => corechat_fetch_unread_counters($pdo, (int) ($viewer['id'] ?? 0), (int) ($viewer['group_id'] ?? 0)),
];
