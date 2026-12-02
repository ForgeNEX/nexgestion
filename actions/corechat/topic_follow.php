<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$topicId = (int) ($input['id'] ?? $input['topic_id'] ?? 0);
$followMode = trim((string) ($input['follow_mode'] ?? 'watching'));

return corechat_set_topic_follow_mode($pdo, $viewer, $topicId, $followMode);
