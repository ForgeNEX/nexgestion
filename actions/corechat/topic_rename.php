<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$topicId = (int) ($input['id'] ?? $input['topic_id'] ?? 0);
$title = trim((string) ($input['name'] ?? $input['title'] ?? ''));

return corechat_rename_topic($pdo, $viewer, $topicId, $title);
