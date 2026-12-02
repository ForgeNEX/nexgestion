<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$messageId = (int) ($input['message_id'] ?? 0);

if ($messageId <= 0) {
    return ['ok' => false, 'error' => 'Message ID inválido.'];
}

// Find message to get topic_id and channel_id
$stmt = $pdo->prepare('SELECT topic_id, channel_id FROM chat_messages WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $messageId]);
$msg = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$msg) {
    return ['ok' => false, 'error' => 'Mensaje no encontrado.'];
}

$topicId = (int) $msg['topic_id'];
$channelId = (int) $msg['channel_id'];
$userId = (int) $viewer['id'];
$groupId = (int) ($viewer['group_id'] ?? 0);

$topic = corechat_fetch_topic_by_id($pdo, $topicId);
if (!$topic) {
    return ['ok' => false, 'error' => 'Topic no encontrado.'];
}
if (!corechat_user_can_access_channel_row($topic, $userId, $groupId, $pdo)) {
    http_response_code(403);
    return ['ok' => false, 'error' => 'No tienes acceso a este mensaje.'];
}

if (corechat_table_exists($pdo, 'chat_topic_followers')) {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $sql = '
            INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, last_read_message_id, last_seen_at, created_at)
            VALUES (:topic_id, :user_id, \'watching\', :msg_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(topic_id, user_id) DO UPDATE SET
                last_read_message_id = MAX(COALESCE(chat_topic_followers.last_read_message_id, 0), excluded.last_read_message_id),
                last_seen_at = CURRENT_TIMESTAMP
        ';
    } else {
        $sql = '
            INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, last_read_message_id, last_seen_at, created_at)
            VALUES (:topic_id, :user_id, \'watching\', :msg_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), VALUES(last_read_message_id)),
                last_seen_at = CURRENT_TIMESTAMP
        ';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':msg_id' => $messageId,
        ':topic_id' => $topicId,
        ':user_id' => $userId
    ]);
}

if (corechat_table_exists($pdo, 'chat_channel_members')) {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $sql = '
            INSERT INTO chat_channel_members (channel_id, user_id, role, is_muted, last_read_message_id, last_seen_at, created_at)
            VALUES (:channel_id, :user_id, \'member\', 0, :msg_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(channel_id, user_id) DO UPDATE SET
                last_read_message_id = MAX(COALESCE(chat_channel_members.last_read_message_id, 0), excluded.last_read_message_id),
                last_seen_at = CURRENT_TIMESTAMP
        ';
    } else {
        $sql = '
            INSERT INTO chat_channel_members (channel_id, user_id, role, is_muted, last_read_message_id, last_seen_at, created_at)
            VALUES (:channel_id, :user_id, \'member\', 0, :msg_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), VALUES(last_read_message_id)),
                last_seen_at = CURRENT_TIMESTAMP
        ';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':msg_id' => $messageId,
        ':channel_id' => $channelId,
        ':user_id' => $userId
    ]);
}

return [
    'ok' => true,
    'launcher' => corechat_fetch_unread_counters($pdo, $userId, $groupId),
];
