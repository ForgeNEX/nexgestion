<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$channelId = (int) ($input['channel_id'] ?? 0);
$title = trim((string) ($input['title'] ?? ''));
$audienceScope = trim((string) ($input['audience_scope'] ?? 'internal'));
$sharedClientId = (int) ($input['shared_client_id'] ?? 0);

return corechat_create_topic($pdo, $viewer, $channelId, $title, $audienceScope, $sharedClientId);
