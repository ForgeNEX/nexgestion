<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$title = trim((string) ($input['slug'] ?? $input['title'] ?? $input['name'] ?? ''));
$description = trim((string) ($input['description'] ?? ''));
$channelKind = trim((string) ($input['channel_kind'] ?? 'ops'));

return corechat_create_channel($pdo, $viewer, $title, $description, $channelKind);
