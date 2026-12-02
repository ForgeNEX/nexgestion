<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$topicId = (int) ($_GET['topic_id'] ?? 0);
$afterId = (int) ($_GET['after_id'] ?? 0);

return corechat_events_since($pdo, $viewer, $topicId, $afterId);
