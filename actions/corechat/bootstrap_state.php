<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$preferredChannelId = (int) ($_GET['channel_id'] ?? 0);
$preferredTopicId = (int) ($_GET['topic_id'] ?? 0);

return corechat_bootstrap_payload($pdo, $viewer, $preferredChannelId, $preferredTopicId);
