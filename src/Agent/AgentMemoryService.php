<?php
declare(strict_types=1);

namespace App\Agent;

use App\Api\RequestContext;
use App\Webhook\WebhookDispatcher;
use PDO;

class AgentMemoryService
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey,
        private array $profile
    ) {
    }

    public function list(array $filters = []): array
    {
        $apiKeyId = (int) ($this->apiKey['id'] ?? 0);
        $limit = max(1, min(50, (int) ($filters['limit'] ?? 20)));
        $fetchLimit = !empty($filters['tags']) ? max($limit * 4, 100) : $limit;
        $params = [':api_key_id' => $apiKeyId];
        $where = ['api_key_id = :api_key_id', '(expires_at IS NULL OR expires_at >= CURRENT_TIMESTAMP)'];

        $entityType = trim((string) ($filters['entity_type'] ?? ''));
        if ($entityType !== '') {
            $where[] = 'entity_type = :entity_type';
            $params[':entity_type'] = mb_substr($entityType, 0, 80, 'UTF-8');
        }

        $entityId = (int) ($filters['entity_id'] ?? 0);
        if ($entityId > 0) {
            $where[] = 'entity_id = :entity_id';
            $params[':entity_id'] = $entityId;
        }

        $memoryType = trim((string) ($filters['memory_type'] ?? ''));
        if ($memoryType !== '') {
            $where[] = 'memory_type = :memory_type';
            $params[':memory_type'] = mb_substr($memoryType, 0, 80, 'UTF-8');
        }

        $originAgent = trim((string) ($filters['origin_agent'] ?? ''));
        if ($originAgent !== '') {
            $where[] = 'origin_agent = :origin_agent';
            $params[':origin_agent'] = mb_substr($originAgent, 0, 190, 'UTF-8');
        }

        $priorityMin = max(0, min(100, (int) ($filters['priority_min'] ?? 0)));
        if ($priorityMin > 0) {
            $where[] = 'priority >= :priority_min';
            $params[':priority_min'] = $priorityMin;
        }

        $tagFilters = $this->normalizeTags($filters['tags'] ?? []);

        $sql = "
            SELECT
                id,
                entity_type,
                entity_id,
                memory_type,
                summary_text,
                detail_json,
                origin_agent,
                tags_json,
                priority,
                token_weight,
                is_pinned,
                expires_at,
                created_at,
                updated_at
            FROM agent_memory_entries
            WHERE " . implode(' AND ', $where) . "
            ORDER BY is_pinned DESC, priority DESC, updated_at DESC
            LIMIT " . $fetchLimit;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $items = [];
        $totalChars = 0;
        foreach ($rows as $row) {
            $summary = (string) ($row['summary_text'] ?? '');
            $tags = $this->decodeJsonArray($row['tags_json'] ?? null);
            if (!$this->matchesTags($tags, $tagFilters)) {
                continue;
            }
            $totalChars += mb_strlen($summary, 'UTF-8');
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'entity_type' => (string) ($row['entity_type'] ?? ''),
                'entity_id' => (int) ($row['entity_id'] ?? 0),
                'memory_type' => (string) ($row['memory_type'] ?? ''),
                'summary_text' => $summary,
                'detail' => $this->decodeJsonArray($row['detail_json'] ?? null),
                'origin_agent' => (string) ($row['origin_agent'] ?? ''),
                'tags' => $tags,
                'priority' => (int) ($row['priority'] ?? 50),
                'token_weight' => (int) ($row['token_weight'] ?? 0),
                'is_pinned' => (int) ($row['is_pinned'] ?? 0) === 1,
                'expires_at' => (string) ($row['expires_at'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
            if (count($items) >= $limit) {
                break;
            }
        }

        $this->appendActivity('memory.read', 'agent/memory', $filters, [
            'count' => count($items),
            'total_summary_chars' => $totalChars,
        ], 200);

        return [
            'items' => $items,
            'count' => count($items),
            'total_summary_chars' => $totalChars,
            'limits' => [
                'summary_max_chars' => $this->summaryMaxChars(),
                'detail_max_chars' => $this->detailMaxChars(),
                'max_items_per_read' => 50,
            ],
        ];
    }

    public function create(array $payload, bool $systemGenerated = false): array
    {
        $summary = $this->normalizeSummary((string) ($payload['summary_text'] ?? ''));
        if ($summary === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'summary_text es obligatorio.'];
        }
        if (mb_strlen($summary, 'UTF-8') > $this->summaryMaxChars()) {
            return ['ok' => false, 'status' => 422, 'error' => 'summary_text supera el máximo permitido.'];
        }

        $entityType = trim((string) ($payload['entity_type'] ?? ''));
        $entityType = $entityType !== '' ? mb_substr($entityType, 0, 80, 'UTF-8') : null;
        $entityId = max(0, (int) ($payload['entity_id'] ?? 0));
        $memoryType = trim((string) ($payload['memory_type'] ?? ($systemGenerated ? 'action_outcome' : 'working_note')));
        $memoryType = $memoryType !== '' ? mb_substr($memoryType, 0, 80, 'UTF-8') : 'working_note';
        $detail = $payload['detail'] ?? [];
        if (!is_array($detail)) {
            $detail = ['value' => (string) $detail];
        }
        $detailJson = json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($detailJson)) {
            $detailJson = '{}';
        }
        if (mb_strlen($detailJson, '8bit') > $this->detailMaxChars()) {
            return ['ok' => false, 'status' => 422, 'error' => 'detail excede el máximo permitido.'];
        }
        $originAgent = $this->normalizeOriginAgent($payload['origin_agent'] ?? RequestContext::agentName());
        $tags = $this->normalizeTags($payload['tags'] ?? []);
        $tagsJson = json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($tagsJson)) {
            $tagsJson = '[]';
        }

        $priority = max(0, min(100, (int) ($payload['priority'] ?? ($systemGenerated ? 60 : 50))));
        $isPinned = !empty($payload['is_pinned']) ? 1 : 0;
        $expiresAt = trim((string) ($payload['expires_at'] ?? ''));
        if ($expiresAt === '') {
            $ttlDays = max(1, min(365, (int) (($this->profile['knowledge_policy']['default_memory_ttl_days'] ?? 30))));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $ttlDays . ' days'));
        }
        $tokenWeight = max(1, (int) ceil(mb_strlen($summary, 'UTF-8') / 4));

        $existingId = $systemGenerated
            ? $this->findExistingSystemMemoryId($entityType, $entityId, $memoryType, $summary)
            : 0;
        if ($existingId > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE agent_memory_entries
                SET
                    detail_json = :detail_json,
                    origin_agent = :origin_agent,
                    tags_json = :tags_json,
                    priority = :priority,
                    token_weight = :token_weight,
                    is_pinned = :is_pinned,
                    expires_at = :expires_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':id' => $existingId,
                ':detail_json' => $detailJson,
                ':origin_agent' => $originAgent !== '' ? $originAgent : null,
                ':tags_json' => $tagsJson,
                ':priority' => $priority,
                ':token_weight' => $tokenWeight,
                ':is_pinned' => $isPinned,
                ':expires_at' => $expiresAt !== '' ? $expiresAt : null,
            ]);

            $response = [
                'id' => $existingId,
                'entity_type' => $entityType,
                'entity_id' => $entityId > 0 ? $entityId : null,
                'memory_type' => $memoryType,
                'summary_text' => $summary,
                'detail' => $detail,
                'origin_agent' => $originAgent,
                'tags' => $tags,
                'priority' => $priority,
                'token_weight' => $tokenWeight,
                'is_pinned' => $isPinned === 1,
                'expires_at' => $expiresAt,
                'mode' => 'updated',
            ];

            $this->appendActivity('memory.write', 'agent/memory', $payload, $response, 200);
            $this->dispatchMemoryWebhook('agent.memory.updated', $response);

            return ['ok' => true, 'status' => 200, 'data' => $response];
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO agent_memory_entries (
                api_key_id,
                agent_profile_id,
                entity_type,
                entity_id,
                memory_type,
                summary_text,
                detail_json,
                origin_agent,
                tags_json,
                priority,
                token_weight,
                is_pinned,
                expires_at,
                created_at,
                updated_at
            ) VALUES (
                :api_key_id,
                :agent_profile_id,
                :entity_type,
                :entity_id,
                :memory_type,
                :summary_text,
                :detail_json,
                :origin_agent,
                :tags_json,
                :priority,
                :token_weight,
                :is_pinned,
                :expires_at,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':api_key_id' => (int) ($this->apiKey['id'] ?? 0),
            ':agent_profile_id' => (int) ($this->profile['id'] ?? 0) > 0 ? (int) $this->profile['id'] : null,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId > 0 ? $entityId : null,
            ':memory_type' => $memoryType,
            ':summary_text' => $summary,
            ':detail_json' => $detailJson,
            ':origin_agent' => $originAgent !== '' ? $originAgent : null,
            ':tags_json' => $tagsJson,
            ':priority' => $priority,
            ':token_weight' => $tokenWeight,
            ':is_pinned' => $isPinned,
            ':expires_at' => $expiresAt !== '' ? $expiresAt : null,
        ]);

        $memoryId = (int) $this->pdo->lastInsertId();
        $response = [
            'id' => $memoryId,
            'entity_type' => $entityType,
            'entity_id' => $entityId > 0 ? $entityId : null,
            'memory_type' => $memoryType,
            'summary_text' => $summary,
            'detail' => $detail,
            'origin_agent' => $originAgent,
            'tags' => $tags,
            'priority' => $priority,
            'token_weight' => $tokenWeight,
            'is_pinned' => $isPinned === 1,
            'expires_at' => $expiresAt,
            'mode' => 'created',
        ];

        $this->appendActivity('memory.write', 'agent/memory', $payload, $response, 201);
        $this->dispatchMemoryWebhook('agent.memory.created', $response);

        return ['ok' => true, 'status' => 201, 'data' => $response];
    }

    public function update(int $memoryId, array $payload): array
    {
        $existing = $this->findOwnedMemory($memoryId);
        if ($existing === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Memoria no encontrada.'];
        }

        $summary = array_key_exists('summary_text', $payload)
            ? $this->normalizeSummary((string) ($payload['summary_text'] ?? ''))
            : (string) ($existing['summary_text'] ?? '');
        if ($summary === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'summary_text es obligatorio.'];
        }
        if (mb_strlen($summary, 'UTF-8') > $this->summaryMaxChars()) {
            return ['ok' => false, 'status' => 422, 'error' => 'summary_text supera el máximo permitido.'];
        }

        $detail = array_key_exists('detail', $payload)
            ? $payload['detail']
            : $this->decodeJsonArray($existing['detail_json'] ?? null);
        if (!is_array($detail)) {
            $detail = ['value' => (string) $detail];
        }
        $detailJson = json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($detailJson)) {
            $detailJson = '{}';
        }
        if (mb_strlen($detailJson, '8bit') > $this->detailMaxChars()) {
            return ['ok' => false, 'status' => 422, 'error' => 'detail excede el máximo permitido.'];
        }

        $originAgent = array_key_exists('origin_agent', $payload)
            ? $this->normalizeOriginAgent($payload['origin_agent'])
            : (string) ($existing['origin_agent'] ?? '');
        $tags = array_key_exists('tags', $payload)
            ? $this->normalizeTags($payload['tags'] ?? [])
            : $this->decodeJsonArray($existing['tags_json'] ?? null);
        $tagsJson = json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($tagsJson)) {
            $tagsJson = '[]';
        }

        $priority = array_key_exists('priority', $payload)
            ? max(0, min(100, (int) ($payload['priority'] ?? 50)))
            : (int) ($existing['priority'] ?? 50);
        $isPinned = array_key_exists('is_pinned', $payload)
            ? (!empty($payload['is_pinned']) ? 1 : 0)
            : ((int) ($existing['is_pinned'] ?? 0) === 1 ? 1 : 0);
        $expiresAt = array_key_exists('expires_at', $payload)
            ? trim((string) ($payload['expires_at'] ?? ''))
            : (string) ($existing['expires_at'] ?? '');
        $tokenWeight = max(1, (int) ceil(mb_strlen($summary, 'UTF-8') / 4));

        $stmt = $this->pdo->prepare("
            UPDATE agent_memory_entries
            SET
                summary_text = :summary_text,
                detail_json = :detail_json,
                origin_agent = :origin_agent,
                tags_json = :tags_json,
                priority = :priority,
                token_weight = :token_weight,
                is_pinned = :is_pinned,
                expires_at = :expires_at,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
              AND api_key_id = :api_key_id
        ");
        $stmt->execute([
            ':id' => $memoryId,
            ':api_key_id' => (int) ($this->apiKey['id'] ?? 0),
            ':summary_text' => $summary,
            ':detail_json' => $detailJson,
            ':origin_agent' => $originAgent !== '' ? $originAgent : null,
            ':tags_json' => $tagsJson,
            ':priority' => $priority,
            ':token_weight' => $tokenWeight,
            ':is_pinned' => $isPinned,
            ':expires_at' => $expiresAt !== '' ? $expiresAt : null,
        ]);

        $response = [
            'id' => $memoryId,
            'entity_type' => (string) ($existing['entity_type'] ?? ''),
            'entity_id' => isset($existing['entity_id']) ? (int) $existing['entity_id'] : null,
            'memory_type' => (string) ($existing['memory_type'] ?? ''),
            'summary_text' => $summary,
            'detail' => $detail,
            'origin_agent' => $originAgent,
            'tags' => $tags,
            'priority' => $priority,
            'token_weight' => $tokenWeight,
            'is_pinned' => $isPinned === 1,
            'expires_at' => $expiresAt,
            'mode' => 'updated',
        ];

        $this->appendActivity('memory.update', 'agent/memory/' . $memoryId, $payload, $response, 200);
        $this->dispatchMemoryWebhook('agent.memory.updated', $response);

        return ['ok' => true, 'status' => 200, 'data' => $response];
    }

    public function delete(int $memoryId): array
    {
        $existing = $this->findOwnedMemory($memoryId);
        if ($existing === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Memoria no encontrada.'];
        }

        $stmt = $this->pdo->prepare("
            DELETE FROM agent_memory_entries
            WHERE id = :id
              AND api_key_id = :api_key_id
        ");
        $stmt->execute([
            ':id' => $memoryId,
            ':api_key_id' => (int) ($this->apiKey['id'] ?? 0),
        ]);

        $response = [
            'id' => $memoryId,
            'deleted' => true,
            'entity_type' => (string) ($existing['entity_type'] ?? ''),
            'entity_id' => isset($existing['entity_id']) ? (int) $existing['entity_id'] : null,
            'memory_type' => (string) ($existing['memory_type'] ?? ''),
        ];

        $this->appendActivity('memory.delete', 'agent/memory/' . $memoryId, [], $response, 200);
        $this->dispatchMemoryWebhook('agent.memory.deleted', $response);

        return ['ok' => true, 'status' => 200, 'data' => $response];
    }

    public function recordActionOutcome(string $actionId, array $result): void
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $entityType = trim((string) ($data['entity_type'] ?? ''));
        $entityId = (int) ($data['entity_id'] ?? 0);
        $summary = $this->buildActionSummary(trim($actionId), $entityType, $entityId, $data);
        $this->create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'memory_type' => $this->memoryTypeForAction(trim($actionId)),
            'summary_text' => $summary,
            'detail' => [
                'action' => $actionId,
                'canonical_url' => (string) ($data['canonical_url'] ?? ''),
                'preview_url' => (string) ($data['preview_url'] ?? ''),
                'warnings' => is_array($data['warnings'] ?? null) ? array_values($data['warnings']) : [],
            ],
            'priority' => 60,
            'expires_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
        ], true);
    }

    private function buildActionSummary(string $actionId, string $entityType, int $entityId, array $data): string
    {
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
        return match ($actionId) {
            'summarize_corechat_topic' => 'Se generó un resumen operativo del topic de CoreChat revisado.',
            'post_corechat_message' => 'Se publicó un mensaje en CoreChat.',
            'post_corechat_topic_summary' => 'Se publicó un resumen operativo dentro del topic de CoreChat.',
            'convert_proposal_to_budget_and_send' => 'Propuesta convertida a presupuesto #' . $entityId . ' y enviada al destinatario previsto.',
            'create_and_send_proposal' => 'Propuesta #' . $entityId . ' creada y enviada al destinatario previsto.',
            'create_and_send_budget' => 'Presupuesto #' . $entityId . ' creado y enviado al destinatario previsto.',
            'create_campaign' => 'Campaña #' . $entityId . ' creada y preparada para comunicaciones.',
            'update_campaign' => 'Campaña #' . $entityId . ' actualizada en el CRM.',
            'dispatch_campaign' => 'Campaña #' . $entityId . ' despachada para envío real.',
            'pause_campaign' => 'Campaña #' . $entityId . ' pausada.',
            'resume_campaign' => 'Campaña #' . $entityId . ' reanudada.',
            'cancel_campaign' => 'Campaña #' . $entityId . ' cancelada.',
            'send_followup_email_and_log_interaction' => 'Seguimiento por email registrado sobre la entidad operativa.',
            'create_client' => 'Cliente #' . $entityId . ' creado y listo para operar.',
            'create_prospect' => 'Prospecto #' . $entityId . ' creado para seguimiento comercial.',
            'convert_prospect_and_create_task' => 'Prospecto convertido a cliente #' . $entityId . ' y tarea de seguimiento creada.',
            'convert_prospect' => 'Prospecto convertido a cliente #' . $entityId . '.',
            'reply_and_close_ticket' => 'Ticket #' . $entityId . ' respondido y cerrado.',
            'reply_ticket' => 'Ticket #' . $entityId . ' respondido por staff y dejado en seguimiento del cliente.',
            'close_ticket' => 'Ticket #' . $entityId . ' cerrado.',
            'reopen_ticket' => 'Ticket #' . $entityId . ' reabierto.',
            'move_prospect_stage' => 'Prospecto #' . $entityId . ' movido de etapa a ' . (string) ($payload['status'] ?? 'estado actualizado') . '.',
            'create_task' => 'Tarea #' . $entityId . ' creada con estado ' . (string) ($payload['status'] ?? 'por_hacer') . '.',
            'create_note' => 'Nota #' . $entityId . ' creada y vinculada en el CRM.',
            'create_calendar_event' => 'Evento de calendario #' . $entityId . ' creado.',
            'invite_event_participants' => 'Invitaciones del evento #' . $entityId . ' enviadas o reintentadas.',
            'log_interaction' => 'Interacción registrada' . ($entityType !== '' && $entityId > 0 ? ' sobre ' . $entityType . ' #' . $entityId : '') . '.',
            default => 'Acción ' . $actionId . ' confirmada' . ($entityType !== '' && $entityId > 0 ? ' sobre ' . $entityType . ' #' . $entityId : '') . '.',
        };
    }

    private function memoryTypeForAction(string $actionId): string
    {
        return match ($actionId) {
            'summarize_corechat_topic' => 'corechat_summary',
            'post_corechat_message', 'post_corechat_topic_summary' => 'corechat_outcome',
            'convert_proposal_to_budget_and_send',
            'create_and_send_proposal', 'create_and_send_budget' => 'commercial_delivery_outcome',
            'create_campaign', 'update_campaign', 'dispatch_campaign', 'pause_campaign', 'resume_campaign', 'cancel_campaign'
                => 'campaign_outcome',
            'send_followup_email_and_log_interaction' => 'interaction_outcome',
            'convert_prospect_and_create_task' => 'crm_entity_outcome',
            'reply_and_close_ticket',
            'reply_ticket', 'close_ticket', 'reopen_ticket' => 'ticket_outcome',
            'create_client', 'create_prospect', 'convert_prospect', 'move_prospect_stage' => 'crm_entity_outcome',
            default => 'action_outcome',
        };
    }

    private function summaryMaxChars(): int
    {
        return max(200, min(2000, (int) ($this->profile['knowledge_policy']['max_memory_summary_chars'] ?? 800)));
    }

    private function detailMaxChars(): int
    {
        return max(500, min(20000, (int) ($this->profile['knowledge_policy']['max_memory_detail_chars'] ?? 4000)));
    }

    private function normalizeSummary(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';
        return $value;
    }

    private function decodeJsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function normalizeOriginAgent(mixed $value): string
    {
        return mb_substr(trim((string) $value), 0, 190, 'UTF-8');
    }

    private function normalizeTags(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            return [];
        }

        $tags = [];
        foreach ($value as $tag) {
            $normalized = strtolower(trim((string) $tag));
            if ($normalized === '') {
                continue;
            }
            $tags[] = mb_substr($normalized, 0, 80, 'UTF-8');
        }

        return array_values(array_unique($tags));
    }

    private function matchesTags(array $memoryTags, array $requiredTags): bool
    {
        if ($requiredTags === []) {
            return true;
        }

        $memoryTags = array_values(array_map(
            static fn(mixed $tag): string => strtolower(trim((string) $tag)),
            $memoryTags
        ));

        foreach ($requiredTags as $tag) {
            if (!in_array($tag, $memoryTags, true)) {
                return false;
            }
        }

        return true;
    }

    private function findOwnedMemory(int $memoryId): ?array
    {
        if ($memoryId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                id,
                entity_type,
                entity_id,
                memory_type,
                summary_text,
                detail_json,
                origin_agent,
                tags_json,
                priority,
                token_weight,
                is_pinned,
                expires_at
            FROM agent_memory_entries
            WHERE id = :id
              AND api_key_id = :api_key_id
            LIMIT 1
        ");
        $stmt->execute([
            ':id' => $memoryId,
            ':api_key_id' => (int) ($this->apiKey['id'] ?? 0),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findExistingSystemMemoryId(?string $entityType, int $entityId, string $memoryType, string $summary): int
    {
        if ($entityType === null || $entityType === '' || $entityId <= 0 || $memoryType === '' || $summary === '') {
            return 0;
        }

        $stmt = $this->pdo->prepare("
            SELECT id
            FROM agent_memory_entries
            WHERE api_key_id = :api_key_id
              AND entity_type = :entity_type
              AND entity_id = :entity_id
              AND memory_type = :memory_type
              AND summary_text = :summary_text
              AND (expires_at IS NULL OR expires_at >= CURRENT_TIMESTAMP)
            ORDER BY updated_at DESC, id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':api_key_id' => (int) ($this->apiKey['id'] ?? 0),
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':memory_type' => $memoryType,
            ':summary_text' => $summary,
        ]);

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    private function appendActivity(string $eventType, string $resource, array $requestMeta, array $responseMeta, int $statusCode): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO agent_activity_log (
                api_key_id,
                agent_profile_id,
                agent_name,
                correlation_id,
                event_type,
                resource,
                request_meta_json,
                response_meta_json,
                status_code,
                created_at
            ) VALUES (
                :api_key_id,
                :agent_profile_id,
                :agent_name,
                :correlation_id,
                :event_type,
                :resource,
                :request_meta_json,
                :response_meta_json,
                :status_code,
                CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':api_key_id' => (int) ($this->apiKey['id'] ?? 0),
            ':agent_profile_id' => (int) ($this->profile['id'] ?? 0) > 0 ? (int) $this->profile['id'] : null,
            ':agent_name' => RequestContext::agentName() !== '' ? RequestContext::agentName() : (string) ($this->profile['agent_name'] ?? ''),
            ':correlation_id' => RequestContext::correlationId(),
            ':event_type' => $eventType,
            ':resource' => $resource,
            ':request_meta_json' => json_encode($requestMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':response_meta_json' => json_encode($responseMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':status_code' => $statusCode,
        ]);
    }

    private function dispatchMemoryWebhook(string $event, array $data): void
    {
        try {
            (new WebhookDispatcher($this->pdo))->fire($event, [
                'memory' => $data,
                'api_key_id' => (int) ($this->apiKey['id'] ?? 0),
                'agent_profile_id' => (int) ($this->profile['id'] ?? 0),
                'agent_name' => RequestContext::agentName() !== '' ? RequestContext::agentName() : (string) ($this->profile['agent_name'] ?? ''),
                'correlation_id' => RequestContext::correlationId(),
            ]);
        } catch (\Throwable) {
        }
    }
}
