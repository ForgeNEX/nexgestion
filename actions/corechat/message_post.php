<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$topicId = (int) ($input['topic_id'] ?? 0);
$replyToMessageId = isset($input['reply_to_message_id']) ? (int) $input['reply_to_message_id'] : null;
$bodyJson = is_array($input['body_json'] ?? null) ? $input['body_json'] : [];

return corechat_post_message($pdo, $viewer, $topicId, $bodyJson, $replyToMessageId);
