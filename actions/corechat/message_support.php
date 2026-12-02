<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$input = corechat_parse_json_input();
$messageId = (int) ($input['message_id'] ?? 0);
$support = (bool) ($input['support'] ?? false);

if ($messageId <= 0) {
    return ['ok' => false, 'error' => 'Message ID inválido.'];
}

if (!corechat_ensure_message_supports_table($pdo)) {
    return ['ok' => false, 'error' => 'No se pudo preparar la tabla de apoyos.'];
}

$userId = (int) $viewer['id'];
$driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

// Check if message exists and get topic to emit event
$stmt = $pdo->prepare('SELECT topic_id, channel_id FROM chat_messages WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $messageId]);
$msg = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$msg) {
    return ['ok' => false, 'error' => 'Mensaje no encontrado.'];
}
if (!corechat_user_can_access_topic($pdo, $viewer, (int) ($msg['topic_id'] ?? 0))) {
    return ['ok' => false, 'error' => 'No tienes acceso a este mensaje.'];
}

if ($support) {
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO chat_message_supports (message_id, user_id, created_at) VALUES (:msg_id, :user_id, CURRENT_TIMESTAMP)');
        $stmt->execute([':msg_id' => $messageId, ':user_id' => $userId]);
    } else {
        $stmt = $pdo->prepare('INSERT IGNORE INTO chat_message_supports (message_id, user_id, created_at) VALUES (:msg_id, :user_id, CURRENT_TIMESTAMP)');
        $stmt->execute([':msg_id' => $messageId, ':user_id' => $userId]);
    }
} else {
    $stmt = $pdo->prepare('DELETE FROM chat_message_supports WHERE message_id = :msg_id AND user_id = :user_id');
    $stmt->execute([':msg_id' => $messageId, ':user_id' => $userId]);
}

corechat_emit_event($pdo, 'message_support_changed', 'topic', (int) $msg['topic_id'], [
    'message_id' => $messageId,
    'user_id' => $userId,
    'support' => $support
]);

return ['ok' => true];
