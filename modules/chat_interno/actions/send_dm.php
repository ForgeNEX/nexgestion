<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.dm'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$me = chat_user_id();
$targetUserId = (int) ($_POST['target_user_id'] ?? 0);
$message = trim((string) ($_POST['message'] ?? ''));
if ($me <= 0 || $targetUserId <= 0 || $targetUserId === $me || $message === '') {
    $payload = ['ok' => false, 'error' => 'Faltan datos para enviar el mensaje.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$conversationId = chat_ensure_dm($pdo, $me, $targetUserId);
$stmt = $pdo->prepare("INSERT INTO mod_chat_messages (conversation_id, sender_user_id, message_text, message_type) VALUES (?, ?, ?, 'text')");
$stmt->execute([$conversationId, $me, $message]);
$messageId = (int) $pdo->lastInsertId();
chat_store_message_references($pdo, $messageId, $_POST['references'] ?? []);

$markStmt = $pdo->prepare("UPDATE mod_chat_participants SET last_read_message_id = ? WHERE conversation_id = ? AND user_id = ?");
$markStmt->execute([$messageId, $conversationId, $me]);

$senderStmt = $pdo->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
$senderStmt->execute([$me]);
$senderName = trim((string) $senderStmt->fetchColumn());
if ($senderName === '') {
    $senderName = 'Usuario';
}
chat_notify_user($pdo, $targetUserId, 'Nuevo mensaje de ' . $senderName, 'router.php?view=chat_interno_hub', 'info');

$payload = ['ok' => true, 'conversation_id' => $conversationId, 'message_id' => $messageId];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
