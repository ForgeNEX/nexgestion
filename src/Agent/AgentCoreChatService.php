<?php
declare(strict_types=1);

namespace App\Agent;

use PDO;

require_once __DIR__ . '/../../actions/corechat/_common.php';

class AgentCoreChatService
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function bootstrap(int $channelId = 0, int $topicId = 0): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }

        $payload = corechat_bootstrap_payload($this->pdo, $viewer, $channelId, $topicId);
        return ($payload['ok'] ?? false)
            ? ['ok' => true, 'status' => 200, 'data' => $payload]
            : ['ok' => false, 'status' => 403, 'error' => (string) ($payload['error'] ?? 'No se pudo cargar CoreChat.')];
    }

    public function topicDetail(int $topicId, array $filters = []): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $payload = corechat_topic_detail_payload(
            $this->pdo,
            $viewer,
            $topicId,
            trim((string) ($filters['tag'] ?? '')),
            trim((string) ($filters['scope'] ?? 'topic')),
            trim((string) ($filters['search'] ?? '')),
            max(0, (int) ($filters['before_message_id'] ?? 0))
        );

        return ($payload['ok'] ?? false)
            ? ['ok' => true, 'status' => 200, 'data' => $payload]
            : ['ok' => false, 'status' => 403, 'error' => (string) ($payload['error'] ?? 'No se pudo cargar el topic.')];
    }

    public function postMessage(int $topicId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $bodyJson = $payload['body_json'] ?? null;
        if (!is_array($bodyJson)) {
            $text = trim((string) ($payload['text'] ?? $payload['body'] ?? ''));
            if ($text === '') {
                return ['ok' => false, 'status' => 422, 'error' => 'Debes enviar body_json o text.'];
            }
            $bodyJson = $this->composeDocument($text, $payload);
            if (!($bodyJson['ok'] ?? false)) {
                return ['ok' => false, 'status' => 422, 'error' => (string) ($bodyJson['error'] ?? 'No se pudo componer el mensaje.')];
            }
            $bodyJson = is_array($bodyJson['data'] ?? null) ? $bodyJson['data'] : [];
        }

        $result = corechat_post_message(
            $this->pdo,
            $viewer,
            $topicId,
            $bodyJson,
            isset($payload['reply_to_message_id']) ? (int) $payload['reply_to_message_id'] : null
        );

        return ($result['ok'] ?? false)
            ? ['ok' => true, 'status' => 201, 'data' => $result]
            : ['ok' => false, 'status' => 422, 'error' => (string) ($result['error'] ?? 'No se pudo publicar el mensaje.')];
    }

    public function mentionLookup(string $query, int $limit = 8): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }

        $query = trim($query);
        if ($query === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'q es obligatorio.'];
        }

        $result = corechat_mention_lookup($this->pdo, $viewer, $query, max(1, min(20, $limit)));
        return ($result['ok'] ?? false)
            ? ['ok' => true, 'status' => 200, 'data' => $result]
            : ['ok' => false, 'status' => 422, 'error' => (string) ($result['error'] ?? 'No se pudieron resolver menciones.')];
    }

    public function updateMessage(int $messageId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($messageId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'message_id es obligatorio.'];
        }

        $message = $this->fetchMessageRow($messageId);
        if ($message === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Mensaje no encontrado.'];
        }
        if (!$this->canManageMessage($viewer, $message)) {
            return ['ok' => false, 'status' => 403, 'error' => 'No tienes permisos para editar este mensaje.'];
        }

        $bodyJson = $payload['body_json'] ?? null;
        if (!is_array($bodyJson)) {
            $text = trim((string) ($payload['text'] ?? $payload['body'] ?? ''));
            if ($text === '') {
                return ['ok' => false, 'status' => 422, 'error' => 'Debes enviar body_json o text.'];
            }
            $bodyJson = $this->composeDocument($text, $payload);
            if (!($bodyJson['ok'] ?? false)) {
                return ['ok' => false, 'status' => 422, 'error' => (string) ($bodyJson['error'] ?? 'No se pudo componer el mensaje.')];
            }
            $bodyJson = is_array($bodyJson['data'] ?? null) ? $bodyJson['data'] : [];
        }
        if (!corechat_doc_has_renderable_content($bodyJson)) {
            return ['ok' => false, 'status' => 422, 'error' => 'El mensaje está vacío.'];
        }

        $bodyText = corechat_extract_text($bodyJson);
        $bodyHtml = corechat_render_html($bodyJson);
        $mentions = corechat_normalize_mentions($bodyJson);
        $hashtags = corechat_normalize_hashtags($bodyJson);
        $topicId = (int) ($message['topic_id'] ?? 0);
        $channelId = (int) ($message['channel_id'] ?? 0);
        $viewerId = (int) ($viewer['id'] ?? 0);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE chat_messages
                SET body_json = :body_json,
                    body_html = :body_html,
                    body_text = :body_text,
                    edit_version = COALESCE(edit_version, 1) + 1,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':id' => $messageId,
                ':body_json' => json_encode($bodyJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':body_html' => $bodyHtml,
                ':body_text' => $bodyText,
            ]);

            if (corechat_table_exists($this->pdo, 'chat_mentions')) {
                $stmt = $this->pdo->prepare('DELETE FROM chat_mentions WHERE message_id = :message_id');
                $stmt->execute([':message_id' => $messageId]);
            }
            if (corechat_table_exists($this->pdo, 'corechat_message_entity_links')) {
                $stmt = $this->pdo->prepare('DELETE FROM corechat_message_entity_links WHERE message_id = :message_id');
                $stmt->execute([':message_id' => $messageId]);
            }
            if (corechat_table_exists($this->pdo, 'chat_message_hashtags')) {
                $stmt = $this->pdo->prepare('DELETE FROM chat_message_hashtags WHERE message_id = :message_id');
                $stmt->execute([':message_id' => $messageId]);
            }

            corechat_insert_mentions($this->pdo, $messageId, $mentions);
            corechat_sync_message_hashtags($this->pdo, $messageId, $topicId, $channelId, $viewerId, $hashtags);
            corechat_emit_event($this->pdo, 'message.updated', 'topic', $topicId, [
                'topic_id' => $topicId,
                'channel_id' => $channelId,
                'message_id' => $messageId,
                'actor_user_id' => $viewerId,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[agent_corechat] update_message: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo editar el mensaje.'];
        }

        $hydrated = $this->fetchHydratedMessage($messageId);
        return $hydrated !== null
            ? ['ok' => true, 'status' => 200, 'data' => ['message' => $hydrated, 'topic_id' => $topicId, 'channel_id' => $channelId]]
            : ['ok' => true, 'status' => 200, 'data' => ['message' => ['id' => $messageId], 'topic_id' => $topicId, 'channel_id' => $channelId]];
    }

    public function deleteMessage(int $messageId): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($messageId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'message_id es obligatorio.'];
        }
        if (!corechat_user_is_admin($viewer)) {
            return ['ok' => false, 'status' => 403, 'error' => 'No tienes permisos para eliminar mensajes.'];
        }

        $message = $this->fetchMessageRow($messageId);
        if ($message === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Mensaje no encontrado.'];
        }

        $topicId = (int) ($message['topic_id'] ?? 0);
        $channelId = (int) ($message['channel_id'] ?? 0);
        $viewerId = (int) ($viewer['id'] ?? 0);

        $this->pdo->beginTransaction();
        try {
            foreach (['chat_message_supports', 'chat_message_favorites', 'chat_mentions', 'chat_message_hashtags'] as $table) {
                if (!corechat_table_exists($this->pdo, $table)) {
                    continue;
                }
                $stmt = $this->pdo->prepare("DELETE FROM {$table} WHERE message_id = :message_id");
                $stmt->execute([':message_id' => $messageId]);
            }
            if (corechat_table_exists($this->pdo, 'corechat_message_entity_links')) {
                $stmt = $this->pdo->prepare('DELETE FROM corechat_message_entity_links WHERE message_id = :message_id');
                $stmt->execute([':message_id' => $messageId]);
            }

            $stmt = $this->pdo->prepare('DELETE FROM chat_messages WHERE id = :message_id');
            $stmt->execute([':message_id' => $messageId]);
            $this->refreshTopicMessageStats($topicId);
            corechat_emit_event($this->pdo, 'message.deleted', 'topic', $topicId, [
                'topic_id' => $topicId,
                'channel_id' => $channelId,
                'message_id' => $messageId,
                'actor_user_id' => $viewerId,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[agent_corechat] delete_message: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo eliminar el mensaje.'];
        }

        return ['ok' => true, 'status' => 200, 'data' => ['message_id' => $messageId, 'topic_id' => $topicId, 'channel_id' => $channelId]];
    }

    public function setMessageSupport(int $messageId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($messageId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'message_id es obligatorio.'];
        }
        if (!corechat_ensure_message_supports_table($this->pdo)) {
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo preparar la tabla de apoyos.'];
        }

        $message = $this->fetchMessageRow($messageId);
        if ($message === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Mensaje no encontrado.'];
        }

        $viewerId = (int) ($viewer['id'] ?? 0);
        $support = (bool) filter_var($payload['support'] ?? true, FILTER_VALIDATE_BOOL);
        $topicId = (int) ($message['topic_id'] ?? 0);
        $channelId = (int) ($message['channel_id'] ?? 0);
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        try {
            if ($support) {
                if ($driver === 'sqlite') {
                    $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO chat_message_supports (message_id, user_id, created_at) VALUES (:msg_id, :user_id, CURRENT_TIMESTAMP)');
                } else {
                    $stmt = $this->pdo->prepare('INSERT IGNORE INTO chat_message_supports (message_id, user_id, created_at) VALUES (:msg_id, :user_id, CURRENT_TIMESTAMP)');
                }
                $stmt->execute([':msg_id' => $messageId, ':user_id' => $viewerId]);
            } else {
                $stmt = $this->pdo->prepare('DELETE FROM chat_message_supports WHERE message_id = :msg_id AND user_id = :user_id');
                $stmt->execute([':msg_id' => $messageId, ':user_id' => $viewerId]);
            }

            corechat_emit_event($this->pdo, 'message_support_changed', 'topic', $topicId, [
                'message_id' => $messageId,
                'user_id' => $viewerId,
                'support' => $support,
            ]);
        } catch (\Throwable $e) {
            error_log('[agent_corechat] support_message: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo actualizar el apoyo del mensaje.'];
        }

        $hydrated = $this->fetchHydratedMessage($messageId);
        return $hydrated !== null
            ? ['ok' => true, 'status' => 200, 'data' => ['message' => $hydrated, 'topic_id' => $topicId, 'channel_id' => $channelId, 'support' => $support]]
            : ['ok' => true, 'status' => 200, 'data' => ['message_id' => $messageId, 'topic_id' => $topicId, 'channel_id' => $channelId, 'support' => $support]];
    }

    public function setMessageFavorite(int $messageId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($messageId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'message_id es obligatorio.'];
        }
        if (!corechat_ensure_message_favorites_table($this->pdo)) {
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo preparar la tabla de favoritos.'];
        }

        $message = $this->fetchMessageRow($messageId);
        if ($message === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Mensaje no encontrado.'];
        }

        $viewerId = (int) ($viewer['id'] ?? 0);
        $favorite = (bool) filter_var($payload['favorite'] ?? true, FILTER_VALIDATE_BOOL);
        $topicId = (int) ($message['topic_id'] ?? 0);
        $channelId = (int) ($message['channel_id'] ?? 0);
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        try {
            if ($favorite) {
                if ($driver === 'sqlite') {
                    $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO chat_message_favorites (message_id, user_id, created_at) VALUES (:message_id, :user_id, CURRENT_TIMESTAMP)');
                } else {
                    $stmt = $this->pdo->prepare('INSERT IGNORE INTO chat_message_favorites (message_id, user_id, created_at) VALUES (:message_id, :user_id, CURRENT_TIMESTAMP)');
                }
                $stmt->execute([':message_id' => $messageId, ':user_id' => $viewerId]);
            } else {
                $stmt = $this->pdo->prepare('DELETE FROM chat_message_favorites WHERE message_id = :message_id AND user_id = :user_id');
                $stmt->execute([':message_id' => $messageId, ':user_id' => $viewerId]);
            }

            corechat_emit_event($this->pdo, 'message_favorite_changed', 'topic', $topicId, [
                'message_id' => $messageId,
                'user_id' => $viewerId,
                'favorite' => $favorite,
            ]);
        } catch (\Throwable $e) {
            error_log('[agent_corechat] favorite_message: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo actualizar el favorito del mensaje.'];
        }

        $hydrated = $this->fetchHydratedMessage($messageId);
        return $hydrated !== null
            ? ['ok' => true, 'status' => 200, 'data' => ['message' => $hydrated, 'topic_id' => $topicId, 'channel_id' => $channelId, 'favorite' => $favorite]]
            : ['ok' => true, 'status' => 200, 'data' => ['message_id' => $messageId, 'topic_id' => $topicId, 'channel_id' => $channelId, 'favorite' => $favorite]];
    }

    public function summarizeTopic(int $topicId, array $options = []): array
    {
        $detail = $this->topicDetail($topicId, $options);
        if (!($detail['ok'] ?? false)) {
            return $detail;
        }

        $data = is_array($detail['data'] ?? null) ? $detail['data'] : [];
        $messages = is_array($data['messages'] ?? null) ? $data['messages'] : [];
        $limit = max(3, min(30, (int) ($options['limit'] ?? 12)));
        $recentMessages = array_slice($messages, -$limit);

        $timeline = [];
        $participants = [];
        foreach ($recentMessages as $message) {
            if (!is_array($message)) {
                continue;
            }
            $actor = is_array($message['actor'] ?? null) ? $message['actor'] : [];
            $actorName = trim((string) ($actor['name'] ?? $actor['label'] ?? 'Actor'));
            $bodyText = trim((string) ($message['body_text'] ?? ''));
            if ($bodyText === '') {
                continue;
            }
            $participants[$actorName] = true;
            $timeline[] = [
                'message_id' => (int) ($message['id'] ?? 0),
                'actor' => $actorName,
                'created_at' => (string) ($message['created_at'] ?? ''),
                'excerpt' => $this->excerpt($bodyText, 220),
            ];
        }

        $highlights = array_values(array_map(
            fn(array $item): string => $item['actor'] . ': ' . $item['excerpt'],
            array_slice($timeline, max(0, count($timeline) - 5))
        ));

        $summaryText = $this->buildSummaryText($data, $timeline, $participants);

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'topic_id' => $topicId,
                'channel' => $data['channel'] ?? [],
                'topic' => $data['topic'] ?? [],
                'messages_considered' => count($timeline),
                'participants' => array_values(array_keys($participants)),
                'highlights' => $highlights,
                'timeline' => $timeline,
                'summary_text' => $summaryText,
            ],
        ];
    }

    public function postTopicSummary(int $topicId, array $options = []): array
    {
        $summary = $this->summarizeTopic($topicId, $options);
        if (!($summary['ok'] ?? false)) {
            return $summary;
        }

        $summaryData = is_array($summary['data'] ?? null) ? $summary['data'] : [];
        $heading = trim((string) ($options['heading'] ?? 'Resumen operativo del topic'));
        $lines = [$heading, '', (string) ($summaryData['summary_text'] ?? '')];
        foreach ((array) ($summaryData['highlights'] ?? []) as $highlight) {
            $lines[] = '- ' . (string) $highlight;
        }

        return $this->postMessage($topicId, [
            'text' => implode("\n", array_filter($lines, static fn(string $line): bool => trim($line) !== '')),
            'reply_to_message_id' => isset($options['reply_to_message_id']) ? (int) $options['reply_to_message_id'] : null,
        ]);
    }

    public function createChannel(array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }

        $title = trim((string) ($payload['title'] ?? $payload['name'] ?? ''));
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'title es obligatorio.'];
        }

        $result = corechat_create_channel(
            $this->pdo,
            $viewer,
            $title,
            trim((string) ($payload['description'] ?? '')),
            trim((string) ($payload['channel_kind'] ?? 'ops'))
        );

        return $this->normalizeMutationResult($result, 201, 'No se pudo crear el canal.');
    }

    public function renameChannel(int $channelId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($channelId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'channel_id es obligatorio.'];
        }

        $title = trim((string) ($payload['title'] ?? $payload['name'] ?? ''));
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'title es obligatorio.'];
        }

        $result = corechat_rename_channel($this->pdo, $viewer, $channelId, $title);
        return $this->normalizeMutationResult($result, 200, 'No se pudo renombrar el canal.');
    }

    public function archiveChannel(int $channelId): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($channelId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'channel_id es obligatorio.'];
        }

        $result = corechat_archive_channel($this->pdo, $viewer, $channelId);
        return $this->normalizeMutationResult($result, 200, 'No se pudo archivar el canal.');
    }

    public function deleteChannel(int $channelId): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($channelId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'channel_id es obligatorio.'];
        }

        $result = corechat_delete_channel($this->pdo, $viewer, $channelId);
        return $this->normalizeMutationResult($result, 200, 'No se pudo eliminar el canal.');
    }

    public function createTopic(array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }

        $channelId = max(0, (int) ($payload['channel_id'] ?? 0));
        $title = trim((string) ($payload['title'] ?? ''));
        if ($channelId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'channel_id es obligatorio.'];
        }
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'title es obligatorio.'];
        }

        $result = corechat_create_topic(
            $this->pdo,
            $viewer,
            $channelId,
            $title,
            trim((string) ($payload['audience_scope'] ?? 'internal')),
            max(0, (int) ($payload['shared_client_id'] ?? 0))
        );

        return $this->normalizeMutationResult($result, 201, 'No se pudo crear el topic.');
    }

    public function renameTopic(int $topicId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'title es obligatorio.'];
        }

        $result = corechat_rename_topic($this->pdo, $viewer, $topicId, $title);
        return $this->normalizeMutationResult($result, 200, 'No se pudo renombrar el topic.');
    }

    public function archiveTopic(int $topicId): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $result = corechat_archive_topic($this->pdo, $viewer, $topicId);
        return $this->normalizeMutationResult($result, 200, 'No se pudo archivar el topic.');
    }

    public function deleteTopic(int $topicId): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $result = corechat_delete_topic($this->pdo, $viewer, $topicId);
        return $this->normalizeMutationResult($result, 200, 'No se pudo eliminar el topic.');
    }

    public function moveTopic(int $topicId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $targetChannelId = max(0, (int) ($payload['target_channel_id'] ?? $payload['channel_id'] ?? 0));
        if ($targetChannelId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'target_channel_id es obligatorio.'];
        }

        $result = corechat_move_topic($this->pdo, $viewer, $topicId, $targetChannelId);
        return $this->normalizeMutationResult($result, 200, 'No se pudo mover el topic.');
    }

    public function setTopicStatus(int $topicId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $status = trim((string) ($payload['status'] ?? ''));
        if ($status === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'status es obligatorio.'];
        }

        $result = corechat_set_topic_status($this->pdo, $viewer, $topicId, $status);
        return $this->normalizeMutationResult($result, 200, 'No se pudo cambiar el estado del topic.');
    }

    public function setTopicFollowMode(int $topicId, array $payload): array
    {
        $viewer = $this->resolveViewer();
        if ($viewer === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'La API key no está vinculada a un usuario válido para CoreChat.'];
        }
        if ($topicId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'topic_id es obligatorio.'];
        }

        $followMode = trim((string) ($payload['follow_mode'] ?? ''));
        if ($followMode === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'follow_mode es obligatorio.'];
        }

        $result = corechat_set_topic_follow_mode($this->pdo, $viewer, $topicId, $followMode);
        return $this->normalizeMutationResult($result, 200, 'No se pudo cambiar el seguimiento del topic.');
    }

    private function resolveViewer(): ?array
    {
        $userId = (int) ($this->apiKey['user_id'] ?? 0);
        if ($userId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                u.id,
                u.name,
                u.email,
                u.group_id,
                u.avatar_style,
                u.avatar_seed,
                g.name AS group_name
            FROM users u
            LEFT JOIN groups g ON g.id = u.group_id
            WHERE u.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function fetchMessageRow(int $messageId): ?array
    {
        if ($messageId <= 0 || !corechat_table_exists($this->pdo, 'chat_messages')) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM chat_messages WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function fetchHydratedMessage(int $messageId): ?array
    {
        $row = $this->fetchMessageRow($messageId);
        if ($row === null) {
            return null;
        }

        $rows = corechat_hydrate_message_rows($this->pdo, [$row]);
        return isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    }

    private function canManageMessage(array $viewer, array $message): bool
    {
        $viewerId = (int) ($viewer['id'] ?? 0);
        if ($viewerId <= 0) {
            return false;
        }
        if (corechat_user_is_admin($viewer)) {
            return true;
        }

        return (string) ($message['actor_type'] ?? '') === 'user'
            && (int) ($message['user_id'] ?? 0) === $viewerId;
    }

    private function refreshTopicMessageStats(int $topicId): void
    {
        if ($topicId <= 0) {
            return;
        }

        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS total, COALESCE(MAX(id), 0) AS last_message_id, MAX(created_at) AS last_message_at FROM chat_messages WHERE topic_id = :topic_id');
        $stmt->execute([':topic_id' => $topicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare("
            UPDATE chat_topics
            SET message_count = :message_count,
                last_message_id = :last_message_id,
                last_message_at = :last_message_at,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :topic_id
        ");
        $stmt->execute([
            ':topic_id' => $topicId,
            ':message_count' => (int) ($row['total'] ?? 0),
            ':last_message_id' => ((int) ($row['last_message_id'] ?? 0)) > 0 ? (int) $row['last_message_id'] : null,
            ':last_message_at' => (string) ($row['last_message_at'] ?? '') !== '' ? (string) $row['last_message_at'] : null,
        ]);
    }

    private function composeDocument(string $text, array $payload): array
    {
        $paragraphs = preg_split("/\R{2,}/u", trim($text)) ?: [];
        $content = [];
        $mentions = $this->resolveMentions($payload['mentions'] ?? []);
        if (!($mentions['ok'] ?? false)) {
            return $mentions;
        }
        $mentionNodes = is_array($mentions['data'] ?? null) ? $mentions['data'] : [];
        $hashtags = $this->normalizeHashtagSpecs($payload['hashtags'] ?? []);

        foreach ($paragraphs as $index => $paragraph) {
            $line = trim((string) $paragraph);
            if ($line === '') {
                continue;
            }
            $inline = [[
                'type' => 'text',
                'text' => $line,
            ]];
            if ($index === 0 && $mentionNodes !== []) {
                $inline[] = ['type' => 'text', 'text' => ' '];
                foreach ($mentionNodes as $mentionIndex => $node) {
                    if ($mentionIndex > 0) {
                        $inline[] = ['type' => 'text', 'text' => ' '];
                    }
                    $inline[] = $node;
                }
            }
            if ($index === 0 && $hashtags !== []) {
                $inline[] = ['type' => 'text', 'text' => ' '];
                foreach ($hashtags as $tagIndex => $tag) {
                    if ($tagIndex > 0) {
                        $inline[] = ['type' => 'text', 'text' => ' '];
                    }
                    $inline[] = $tag;
                }
            }
            $content[] = [
                'type' => 'paragraph',
                'content' => $inline,
            ];
        }

        return [
            'ok' => true,
            'data' => [
                'type' => 'doc',
                'content' => $content !== [] ? $content : [[
                    'type' => 'paragraph',
                    'content' => [[
                        'type' => 'text',
                        'text' => trim($text),
                    ]],
                ]],
            ],
        ];
    }

    private function textToDocument(string $text): array
    {
        $paragraphs = preg_split("/\R{2,}/u", trim($text)) ?: [];
        $content = [];
        foreach ($paragraphs as $paragraph) {
            $line = trim((string) $paragraph);
            if ($line === '') {
                continue;
            }
            $content[] = [
                'type' => 'paragraph',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $line,
                    ],
                ],
            ];
        }

        return [
            'type' => 'doc',
            'content' => $content !== [] ? $content : [[
                'type' => 'paragraph',
                'content' => [[
                    'type' => 'text',
                    'text' => trim($text),
                ]],
            ]],
        ];
    }

    private function resolveMentions(mixed $mentions): array
    {
        if (!is_array($mentions) || $mentions === []) {
            return ['ok' => true, 'data' => []];
        }

        $resolved = [];
        foreach ($mentions as $mention) {
            if (!is_array($mention)) {
                continue;
            }
            $node = $this->resolveMentionNode($mention);
            if (!($node['ok'] ?? false)) {
                return $node;
            }
            if (is_array($node['data'] ?? null)) {
                $resolved[] = $node['data'];
            }
        }

        return ['ok' => true, 'data' => $resolved];
    }

    private function resolveMentionNode(array $mention): array
    {
        $kind = strtolower(trim((string) ($mention['kind'] ?? '')));
        $entityType = strtolower(trim((string) ($mention['entity_type'] ?? $mention['type'] ?? '')));
        $entityId = max(0, (int) ($mention['entity_id'] ?? $mention['id'] ?? 0));
        $userId = max(0, (int) ($mention['user_id'] ?? 0));

        if ($kind === 'user' || $userId > 0 || $entityType === 'user') {
            $userId = $userId > 0 ? $userId : $entityId;
            $user = $this->resolveUserMentionData($userId);
            if ($user === null) {
                return ['ok' => false, 'error' => 'No se pudo resolver la mención de usuario #' . $userId . '.'];
            }
            return ['ok' => true, 'data' => [
                'type' => 'mentionEntity',
                'attrs' => $user,
            ]];
        }

        if ($entityType === '') {
            return ['ok' => false, 'error' => 'Cada mención debe indicar kind=user o entity_type.'];
        }
        if ($entityId <= 0) {
            return ['ok' => false, 'error' => 'Cada mención de entidad requiere entity_id.'];
        }

        $entity = $this->resolveEntityMentionData($entityType, $entityId);
        if ($entity === null) {
            return ['ok' => false, 'error' => 'No se pudo resolver la mención ' . $entityType . ' #' . $entityId . '.'];
        }

        return ['ok' => true, 'data' => [
            'type' => 'mentionEntity',
            'attrs' => $entity,
        ]];
    }

    private function resolveUserMentionData(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT u.id, u.name, u.email, g.name AS group_name
            FROM users u
            LEFT JOIN groups g ON g.id = u.group_id
            WHERE u.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $name = trim((string) ($row['name'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));
        $groupName = trim((string) ($row['group_name'] ?? ''));
        $subtitle = trim($email . ($groupName !== '' ? ' · ' . $groupName : ''));

        return [
            'kind' => 'user',
            'entityType' => 'user',
            'entityId' => $userId,
            'label' => '@' . ($name !== '' ? $name : ('usuario_' . $userId)),
            'subtitle' => $subtitle,
            'href' => corechat_internal_url('admin.php', ['view' => 'usuarios', 'focus_user' => $userId]),
            'versionToken' => 'user:' . $userId,
            'typeLabel' => 'Usuario',
            'tooltipContent' => trim(($name !== '' ? $name : ('Usuario #' . $userId)) . ($subtitle !== '' ? ' · ' . $subtitle : '')),
        ];
    }

    private function resolveEntityMentionData(string $entityType, int $entityId): ?array
    {
        return match ($entityType) {
            'task' => $this->resolveTaskMentionData($entityId),
            'client' => $this->resolveClientMentionData($entityId),
            'prospect' => $this->resolveProspectMentionData($entityId),
            'ticket' => $this->resolveTicketMentionData($entityId),
            'proposal', 'budget' => $this->resolveCommercialMentionData($entityType, $entityId),
            default => null,
        };
    }

    private function resolveTaskMentionData(int $taskId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, title, status, updated_at FROM tasks WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $taskId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $title = trim((string) ($row['title'] ?? ''));
        $status = trim((string) ($row['status'] ?? ''));
        return [
            'kind' => 'entity',
            'entityType' => 'task',
            'entityId' => $taskId,
            'label' => '@tarea_' . $taskId . ' · ' . ($title !== '' ? $title : ('Tarea #' . $taskId)),
            'subtitle' => $status !== '' ? 'Estado: ' . $status : '',
            'href' => corechat_internal_url('admin.php', ['view' => 'tareas', 'modo' => 'lista', 'task_id' => $taskId]),
            'versionToken' => corechat_build_version_token('task', $taskId, $row['updated_at'] ?? ''),
            'typeLabel' => 'Tarea',
            'tooltipContent' => trim(($title !== '' ? $title : ('Tarea #' . $taskId)) . ($status !== '' ? ' · Estado: ' . $status : '')),
        ];
    }

    private function resolveClientMentionData(int $clientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, email, phone, dni, updated_at FROM clients WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $name = trim((string) ($row['name'] ?? ''));
        $subtitle = implode(' · ', array_slice(array_values(array_filter([
            trim((string) ($row['email'] ?? '')),
            trim((string) ($row['phone'] ?? '')),
            trim((string) ($row['dni'] ?? '')),
        ], static fn($value): bool => $value !== '')), 0, 2));

        return [
            'kind' => 'entity',
            'entityType' => 'client',
            'entityId' => $clientId,
            'label' => '@cliente_' . $clientId . ' · ' . ($name !== '' ? $name : ('Cliente #' . $clientId)),
            'subtitle' => $subtitle,
            'href' => corechat_internal_url('admin.php', ['view' => 'clientes', 'modo' => 'detalle', 'id' => $clientId]),
            'versionToken' => corechat_build_version_token('client', $clientId, $row['updated_at'] ?? ''),
            'typeLabel' => 'Cliente',
            'tooltipContent' => trim(($name !== '' ? $name : ('Cliente #' . $clientId)) . ($subtitle !== '' ? ' · ' . $subtitle : '')),
        ];
    }

    private function resolveProspectMentionData(int $prospectId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, email, phone, status, updated_at FROM prospects WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $prospectId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $name = trim((string) ($row['name'] ?? ''));
        $subtitle = implode(' · ', array_slice(array_values(array_filter([
            trim((string) ($row['email'] ?? '')),
            trim((string) ($row['phone'] ?? '')),
            trim((string) ($row['status'] ?? '')),
        ], static fn($value): bool => $value !== '')), 0, 2));

        return [
            'kind' => 'entity',
            'entityType' => 'prospect',
            'entityId' => $prospectId,
            'label' => '@lead_' . $prospectId . ' · ' . ($name !== '' ? $name : ('Lead #' . $prospectId)),
            'subtitle' => $subtitle,
            'href' => corechat_internal_url('admin.php', ['view' => 'prospectos', 'modo' => 'detalle', 'id' => $prospectId]),
            'versionToken' => corechat_build_version_token('prospect', $prospectId, $row['updated_at'] ?? ''),
            'typeLabel' => 'Lead',
            'tooltipContent' => trim(($name !== '' ? $name : ('Lead #' . $prospectId)) . ($subtitle !== '' ? ' · ' . $subtitle : '')),
        ];
    }

    private function resolveTicketMentionData(int $ticketId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, subject, status, priority, updated_at FROM tickets WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $subject = trim((string) ($row['subject'] ?? ''));
        $subtitle = implode(' · ', array_values(array_filter([
            trim((string) ($row['status'] ?? '')),
            trim((string) ($row['priority'] ?? '')),
        ], static fn($value): bool => $value !== '')));

        return [
            'kind' => 'entity',
            'entityType' => 'ticket',
            'entityId' => $ticketId,
            'label' => '@ticket_' . $ticketId . ' · ' . ($subject !== '' ? $subject : ('Ticket #' . $ticketId)),
            'subtitle' => $subtitle,
            'href' => corechat_internal_url('admin.php', ['view' => 'tickets_view', 'id' => $ticketId]),
            'versionToken' => corechat_build_version_token('ticket', $ticketId, $row['updated_at'] ?? ''),
            'typeLabel' => 'Ticket',
            'tooltipContent' => trim(($subject !== '' ? $subject : ('Ticket #' . $ticketId)) . ($subtitle !== '' ? ' · ' . $subtitle : '')),
        ];
    }

    private function resolveCommercialMentionData(string $entityType, int $documentId): ?array
    {
        $table = $entityType === 'budget' ? 'budgets' : 'proposals';
        $prefix = $entityType === 'budget' ? '@presupuesto_' : '@propuesta_';
        $stmt = $this->pdo->prepare("SELECT id, title, status, updated_at FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $documentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $title = trim((string) ($row['title'] ?? ''));
        $status = trim((string) ($row['status'] ?? ''));
        return [
            'kind' => 'entity',
            'entityType' => $entityType,
            'entityId' => $documentId,
            'label' => $prefix . $documentId . ' · ' . ($title !== '' ? $title : (ucfirst($entityType) . ' #' . $documentId)),
            'subtitle' => $status,
            'href' => corechat_internal_url('admin.php', ['view' => 'propuestas_presupuestos']),
            'versionToken' => corechat_build_version_token($entityType, $documentId, $row['updated_at'] ?? ''),
            'typeLabel' => $entityType === 'budget' ? 'Presupuesto' : 'Propuesta',
            'tooltipContent' => trim(($title !== '' ? $title : (ucfirst($entityType) . ' #' . $documentId)) . ($status !== '' ? ' · ' . $status : '')),
        ];
    }

    private function normalizeHashtagSpecs(mixed $hashtags): array
    {
        if (!is_array($hashtags) || $hashtags === []) {
            return [];
        }

        $nodes = [];
        foreach ($hashtags as $tag) {
            $label = is_array($tag)
                ? trim((string) ($tag['label'] ?? $tag['slug'] ?? ''))
                : trim((string) $tag);
            $label = ltrim($label, '#');
            $slug = corechat_hashtag_slugify($label);
            if ($slug === '') {
                continue;
            }
            $nodes[] = [
                'type' => 'hashtagEntity',
                'attrs' => [
                    'slug' => $slug,
                    'label' => '#' . corechat_hashtag_label_from_slug($slug),
                ],
            ];
        }
        return $nodes;
    }

    private function excerpt(string $text, int $limit): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }
        return mb_substr($text, 0, max(0, $limit - 1), 'UTF-8') . '…';
    }

    private function buildSummaryText(array $detail, array $timeline, array $participants): string
    {
        $topic = is_array($detail['topic'] ?? null) ? $detail['topic'] : [];
        $channel = is_array($detail['channel'] ?? null) ? $detail['channel'] : [];
        $parts = [];
        $parts[] = 'Topic "' . (string) ($topic['title'] ?? ('#' . (int) ($topic['id'] ?? 0))) . '" en canal ' . (string) ($channel['slug'] ?? '') . '.';
        $parts[] = 'Estado: ' . (string) ($topic['status'] ?? 'open') . '.';
        if (!empty($topic['shared_client_name'])) {
            $parts[] = 'Compartido con cliente: ' . (string) $topic['shared_client_name'] . '.';
        }
        $parts[] = 'Mensajes revisados: ' . count($timeline) . '.';
        if ($participants !== []) {
            $parts[] = 'Participantes recientes: ' . implode(', ', array_keys($participants)) . '.';
        }
        if ($timeline !== []) {
            $parts[] = 'Último mensaje: ' . (string) ($timeline[count($timeline) - 1]['excerpt'] ?? '');
        }

        return trim(implode(' ', array_filter($parts, static fn(string $item): bool => trim($item) !== '')));
    }

    private function normalizeMutationResult(array $result, int $successStatus, string $fallbackError): array
    {
        if (($result['ok'] ?? false) === true) {
            return [
                'ok' => true,
                'status' => $successStatus,
                'data' => $result,
            ];
        }

        $error = (string) ($result['error'] ?? $fallbackError);
        return [
            'ok' => false,
            'status' => $this->statusFromCoreChatError($error),
            'error' => $error,
        ];
    }

    private function statusFromCoreChatError(string $error): int
    {
        $normalized = mb_strtolower(trim($error), 'UTF-8');
        if ($normalized === '') {
            return 422;
        }
        if (str_contains($normalized, 'no encontrado')) {
            return 404;
        }
        if (
            str_contains($normalized, 'no tienes permisos')
            || str_contains($normalized, 'no tienes acceso')
            || str_contains($normalized, 'no está vinculada a un usuario válido')
        ) {
            return 403;
        }
        if (
            str_contains($normalized, 'no se pudo')
            || str_contains($normalized, 'todavía no está disponible')
        ) {
            return 500;
        }
        return 422;
    }
}
