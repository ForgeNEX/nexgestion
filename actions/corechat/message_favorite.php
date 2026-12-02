<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$messageId = (int) ($input['message_id'] ?? 0);
$favorite = (bool) ($input['favorite'] ?? false);
if ($messageId <= 0) {
    return ['ok' => false, 'error' => 'ID inválido.'];
}

if (!corechat_ensure_message_favorites_table($pdo)) {
    return ['ok' => false, 'error' => 'No se pudo preparar la tabla de favoritos.'];
}

$userId = (int) ($viewer['id'] ?? 0);
$driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

$stmt = $pdo->prepare('SELECT topic_id, channel_id FROM chat_messages WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $messageId]);
$message = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$message) {
    return ['ok' => false, 'error' => 'Mensaje no encontrado.'];
}
if (!corechat_user_can_access_topic($pdo, $viewer, (int) ($message['topic_id'] ?? 0))) {
    return ['ok' => false, 'error' => 'No tienes acceso a este mensaje.'];
}

if ($favorite) {
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO chat_message_favorites (message_id, user_id, created_at) VALUES (:message_id, :user_id, CURRENT_TIMESTAMP)');
        $stmt->execute([':message_id' => $messageId, ':user_id' => $userId]);
    } else {
        $stmt = $pdo->prepare('INSERT IGNORE INTO chat_message_favorites (message_id, user_id, created_at) VALUES (:message_id, :user_id, CURRENT_TIMESTAMP)');
        $stmt->execute([':message_id' => $messageId, ':user_id' => $userId]);
    }
} else {
    $stmt = $pdo->prepare('DELETE FROM chat_message_favorites WHERE message_id = :message_id AND user_id = :user_id');
    $stmt->execute([':message_id' => $messageId, ':user_id' => $userId]);
}

corechat_emit_event($pdo, 'message_favorite_changed', 'topic', (int) ($message['topic_id'] ?? 0), [
    'message_id' => $messageId,
    'user_id' => $userId,
    'favorite' => $favorite,
]);

return ['ok' => true];
