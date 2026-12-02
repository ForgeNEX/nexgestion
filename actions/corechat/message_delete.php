<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}
if (!corechat_user_is_admin($viewer)) {
    return ['ok' => false, 'error' => 'No tienes permisos para eliminar mensajes.'];
}

$input = corechat_parse_json_input();
$messageId = (int) ($input['message_id'] ?? 0);
if ($messageId <= 0) {
    return ['ok' => false, 'error' => 'ID inválido.'];
}

$pdo->beginTransaction();
try {
    $messageStmt = $pdo->prepare('SELECT topic_id, channel_id FROM chat_messages WHERE id = :message_id LIMIT 1');
    $messageStmt->execute([':message_id' => $messageId]);
    $message = $messageStmt->fetch(PDO::FETCH_ASSOC);
    if (!$message) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'Mensaje no encontrado.'];
    }
    $topicId = (int) ($message['topic_id'] ?? 0);
    $channelId = (int) ($message['channel_id'] ?? 0);

    if (corechat_table_exists($pdo, 'chat_message_supports')) {
        $stmt = $pdo->prepare('DELETE FROM chat_message_supports WHERE message_id = :message_id');
        $stmt->execute([':message_id' => $messageId]);
    }
    if (corechat_table_exists($pdo, 'chat_message_favorites')) {
        $stmt = $pdo->prepare('DELETE FROM chat_message_favorites WHERE message_id = :message_id');
        $stmt->execute([':message_id' => $messageId]);
    }

    $stmt = $pdo->prepare('DELETE FROM chat_messages WHERE id = :message_id');
    $stmt->execute([':message_id' => $messageId]);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM chat_messages WHERE topic_id = :topic_id');
    $countStmt->execute([':topic_id' => $topicId]);
    $messageCount = (int) $countStmt->fetchColumn();
    $lastMessageStmt = $pdo->prepare('SELECT id, created_at FROM chat_messages WHERE topic_id = :topic_id ORDER BY message_seq DESC, id DESC LIMIT 1');
    $lastMessageStmt->execute([':topic_id' => $topicId]);
    $lastMessage = $lastMessageStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $topicStmt = $pdo->prepare('UPDATE chat_topics SET message_count = :message_count, last_message_id = :last_message_id, last_message_at = :last_message_at, updated_at = CURRENT_TIMESTAMP WHERE id = :topic_id');
    $topicStmt->execute([
        ':message_count' => $messageCount,
        ':last_message_id' => isset($lastMessage['id']) ? (int) $lastMessage['id'] : null,
        ':last_message_at' => isset($lastMessage['created_at']) ? (string) $lastMessage['created_at'] : null,
        ':topic_id' => $topicId,
    ]);

    corechat_emit_event($pdo, 'message.deleted', 'topic', $topicId, [
        'message_id' => $messageId,
        'topic_id' => $topicId,
        'channel_id' => $channelId,
        'actor_user_id' => (int) ($viewer['id'] ?? 0),
    ]);
    $pdo->commit();

    return ['ok' => true, 'topic_id' => $topicId, 'message_count' => $messageCount];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[corechat] message_delete: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error interno al eliminar el mensaje.'];
}
