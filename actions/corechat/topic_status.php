<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$topicId = (int) ($input['id'] ?? $input['topic_id'] ?? 0);
$status = trim((string) ($input['status'] ?? 'open'));

return corechat_set_topic_status($pdo, $viewer, $topicId, $status);
