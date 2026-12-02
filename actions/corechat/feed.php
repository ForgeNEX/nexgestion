<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$channelId = (int) ($_GET['channel_id'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
if ($channelId <= 0) {
    return ['ok' => false, 'error' => 'Canal no válido.'];
}

return corechat_channel_feed_payload($pdo, $viewer, $channelId, 12, 8, $page);
