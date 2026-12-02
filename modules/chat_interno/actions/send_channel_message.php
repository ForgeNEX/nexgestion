<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.canales'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$me = chat_user_id();
$groupId = chat_group_id();
$channelId = (int) ($_POST['channel_id'] ?? 0);
$message = trim((string) ($_POST['message'] ?? ''));
if ($me <= 0 || $channelId <= 0 || $message === '') {
    $payload = ['ok' => false, 'error' => 'Faltan datos para publicar en canal.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}
if (!chat_user_can_access_channel($pdo, $channelId, $groupId)) {
    $payload = ['ok' => false, 'error' => 'No puedes publicar en este canal.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$convStmt = $pdo->prepare("SELECT id FROM mod_chat_conversations WHERE conversation_type = 'channel' AND channel_id = ? LIMIT 1");
$convStmt->execute([$channelId]);
$conversationId = (int) ($convStmt->fetchColumn() ?: 0);
if ($conversationId <= 0) {
    $ins = $pdo->prepare("INSERT INTO mod_chat_conversations (conversation_type, channel_id, created_by) VALUES ('channel', ?, ?)");
    $ins->execute([$channelId, $me]);
    $conversationId = (int) $pdo->lastInsertId();
}

$partStmt = $pdo->prepare("SELECT id FROM mod_chat_participants WHERE conversation_id = ? AND user_id = ? LIMIT 1");
$partStmt->execute([$conversationId, $me]);
if (!(int) $partStmt->fetchColumn()) {
    $pin = $pdo->prepare("INSERT INTO mod_chat_participants (conversation_id, user_id, role) VALUES (?, ?, 'member')");
    $pin->execute([$conversationId, $me]);
}

$msgStmt = $pdo->prepare("INSERT INTO mod_chat_messages (conversation_id, sender_user_id, message_text, message_type) VALUES (?, ?, ?, 'text')");
$msgStmt->execute([$conversationId, $me, $message]);
$messageId = (int) $pdo->lastInsertId();
chat_store_message_references($pdo, $messageId, $_POST['references'] ?? []);

$markStmt = $pdo->prepare("UPDATE mod_chat_participants SET last_read_message_id = ? WHERE conversation_id = ? AND user_id = ?");
$markStmt->execute([$messageId, $conversationId, $me]);

$payload = ['ok' => true, 'conversation_id' => $conversationId, 'message_id' => $messageId];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
