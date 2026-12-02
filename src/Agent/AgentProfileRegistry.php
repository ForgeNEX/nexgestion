<?php
declare(strict_types=1);

namespace App\Agent;

use PDO;

class AgentProfileRegistry
{
    /**
     * These actions always require an explicit confirmation. A profile policy
     * may add more actions, but it must not be able to remove this safeguard.
     */
    private const HIGH_RISK_CONFIRMATION_ACTIONS = [
        'reply_mail_thread',
        'forward_mail_message',
        'convert_mail_thread_to_ticket',
        'convert_mail_message_to_ticket',
        'post_corechat_message',
        'post_corechat_topic_summary',
        'archive_corechat_channel',
        'delete_corechat_channel',
        'archive_corechat_topic',
        'delete_corechat_topic',
        'delete_corechat_message',
        'convert_proposal_to_budget_and_send',
        'create_and_send_proposal',
        'create_and_send_budget',
        'convert_proposal_to_budget',
        'delete_expense',
        'send_commercial_document',
        'send_followup_email_and_log_interaction',
        'send_email',
        'dispatch_campaign',
        'pause_campaign',
        'resume_campaign',
        'cancel_campaign',
        'delete_form',
        'publish_form',
        'delete_knowledge_book',
        'publish_knowledge_book_portal',
        'delete_knowledge_article',
        'publish_knowledge_article_portal',
        'publish_knowledge_page',
        'delete_knowledge_page',
        'restore_knowledge_page_revision',
        'delete_media',
        'delete_booking_appointment',
        'invite_event_participants',
        'reply_and_close_ticket',
        'reply_ticket',
        'close_ticket',
        'reopen_ticket',
    ];

    private const ACTION_CONFIRMATION_ALIASES = [
        'summarize_corechat_topic' => ['summarize_corechat_topic', 'agent.read', 'corechat.read'],
        'post_corechat_message' => ['post_corechat_message', 'agent.memory.write', 'corechat.write'],
        'post_corechat_topic_summary' => ['post_corechat_topic_summary', 'agent.memory.write', 'corechat.write'],
        'create_corechat_channel' => ['create_corechat_channel', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'rename_corechat_channel' => ['rename_corechat_channel', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'archive_corechat_channel' => ['archive_corechat_channel', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'delete_corechat_channel' => ['delete_corechat_channel', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'create_corechat_topic' => ['create_corechat_topic', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'rename_corechat_topic' => ['rename_corechat_topic', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'archive_corechat_topic' => ['archive_corechat_topic', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'delete_corechat_topic' => ['delete_corechat_topic', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'move_corechat_topic' => ['move_corechat_topic', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'set_corechat_topic_status' => ['set_corechat_topic_status', 'agent.memory.write', 'corechat.write', 'corechat.admin'],
        'set_corechat_topic_follow_mode' => ['set_corechat_topic_follow_mode', 'agent.memory.write', 'corechat.write'],
        'create_corechat_task' => ['create_corechat_task', 'tasks.write', 'agent.memory.write', 'corechat.write'],
        'edit_corechat_message' => ['edit_corechat_message', 'agent.memory.write', 'corechat.write'],
        'delete_corechat_message' => ['delete_corechat_message', 'agent.memory.write', 'corechat.write'],
        'support_corechat_message' => ['support_corechat_message', 'agent.memory.write', 'corechat.write'],
        'favorite_corechat_message' => ['favorite_corechat_message', 'agent.memory.write', 'corechat.write'],
        'run_corechat_command' => ['run_corechat_command', 'agent.memory.write', 'corechat.write'],
        'list_mail_threads' => ['list_mail_threads', 'mailboxes.read'],
        'read_mail_thread' => ['read_mail_thread', 'mailboxes.read'],
        'read_mail_message' => ['read_mail_message', 'mailboxes.read'],
        'read_mail_attachment' => ['read_mail_attachment', 'mailboxes.read'],
        'reply_mail_thread' => ['reply_mail_thread', 'mailboxes.reply', 'emails.send'],
        'forward_mail_message' => ['forward_mail_message', 'mailboxes.reply', 'emails.send'],
        'assign_mail_thread' => ['assign_mail_thread', 'mailboxes.manage'],
        'link_mail_thread_to_entity' => ['link_mail_thread_to_entity', 'mailboxes.manage'],
        'convert_mail_thread_to_ticket' => ['convert_mail_thread_to_ticket', 'mailboxes.manage', 'tickets.write'],
        'link_mail_message_to_entity' => ['link_mail_message_to_entity', 'mailboxes.manage'],
        'convert_mail_message_to_ticket' => ['convert_mail_message_to_ticket', 'mailboxes.manage', 'tickets.write'],
        'convert_proposal_to_budget_and_send' => ['convert_proposal_to_budget_and_send', 'commercial_documents.convert', 'commercial_documents.send', 'emails.send'],
        'create_and_send_proposal' => ['create_and_send_proposal', 'commercial_documents.write', 'commercial_documents.send', 'emails.send'],
        'create_and_send_budget' => ['create_and_send_budget', 'commercial_documents.write', 'commercial_documents.send', 'emails.send'],
        'convert_proposal_to_budget' => ['convert_proposal_to_budget', 'commercial_documents.convert'],
        'send_followup_email_and_log_interaction' => ['send_followup_email_and_log_interaction', 'emails.send', 'clients.write', 'prospects.write'],
        'reply_and_close_ticket' => ['reply_and_close_ticket', 'tickets.reply', 'tickets.close'],
        'create_proposal' => ['create_proposal', 'commercial_documents.write'],
        'create_budget' => ['create_budget', 'commercial_documents.write'],
        'update_commercial_document_status' => ['update_commercial_document_status', 'commercial_documents.write'],
        'send_commercial_document' => ['send_commercial_document', 'commercial_documents.send', 'emails.send'],
        'send_email' => ['send_email', 'emails.send'],
        'list_campaigns' => ['list_campaigns', 'campaigns.read'],
        'read_campaign' => ['read_campaign', 'campaigns.read'],
        'create_campaign' => ['create_campaign', 'campaigns.write'],
        'update_campaign' => ['update_campaign', 'campaigns.write'],
        'dispatch_campaign' => ['dispatch_campaign', 'campaigns.write'],
        'pause_campaign' => ['pause_campaign', 'campaigns.write'],
        'resume_campaign' => ['resume_campaign', 'campaigns.write'],
        'cancel_campaign' => ['cancel_campaign', 'campaigns.write'],
        'read_campaign_deliveries' => ['read_campaign_deliveries', 'campaigns.read'],
        'read_campaign_events' => ['read_campaign_events', 'campaigns.read'],
        'list_knowledge_books' => ['list_knowledge_books', 'knowledge.read'],
        'create_knowledge_book' => ['create_knowledge_book', 'knowledge.write'],
        'update_knowledge_book' => ['update_knowledge_book', 'knowledge.write'],
        'publish_knowledge_book_portal' => ['publish_knowledge_book_portal', 'knowledge.publish'],
        'list_knowledge_articles' => ['list_knowledge_articles', 'knowledge.read'],
        'create_knowledge_article' => ['create_knowledge_article', 'knowledge.write'],
        'update_knowledge_article' => ['update_knowledge_article', 'knowledge.write'],
        'publish_knowledge_article_portal' => ['publish_knowledge_article_portal', 'knowledge.publish'],
        'list_knowledge_pages' => ['list_knowledge_pages', 'knowledge.read'],
        'read_knowledge_page' => ['read_knowledge_page', 'knowledge.read'],
        'create_knowledge_page' => ['create_knowledge_page', 'knowledge.write'],
        'update_knowledge_page' => ['update_knowledge_page', 'knowledge.write'],
        'save_knowledge_page_steps' => ['save_knowledge_page_steps', 'knowledge.write'],
        'save_knowledge_page_tags' => ['save_knowledge_page_tags', 'knowledge.write'],
        'create_client' => ['create_client', 'clients.write'],
        'create_prospect' => ['create_prospect', 'prospects.write'],
        'convert_prospect_and_create_task' => ['convert_prospect_and_create_task', 'prospects.convert', 'tasks.write'],
        'move_prospect_stage' => ['move_prospect_stage', 'prospects.write'],
        'convert_prospect' => ['convert_prospect', 'prospects.convert'],
        'reply_ticket' => ['reply_ticket', 'tickets.reply'],
        'close_ticket' => ['close_ticket', 'tickets.close'],
        'reopen_ticket' => ['reopen_ticket', 'tickets.reopen'],
    ];

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function resolveActiveProfile(): array
    {
        $apiKeyId = (int) ($this->apiKey['id'] ?? 0);
        if ($apiKeyId > 0) {
            $stmt = $this->pdo->prepare("
                SELECT
                    p.id,
                    p.slug,
                    p.name,
                    p.description,
                    p.base_instruction,
                    p.confirmation_policy_json,
                    p.default_scopes_json,
                    p.knowledge_policy_json,
                    p.updated_at,
                    apk.agent_name,
                    apk.last_used_at
                FROM agent_profile_api_keys apk
                INNER JOIN agent_profiles p ON p.id = apk.agent_profile_id
                WHERE apk.api_key_id = :api_key_id
                  AND apk.is_active = 1
                  AND p.is_active = 1
                ORDER BY apk.id DESC
                LIMIT 1
            ");
            $stmt->execute([':api_key_id' => $apiKeyId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                return $this->normalizeProfile($row, true);
            }
        }

        $stmt = $this->pdo->query("
            SELECT
                id,
                slug,
                name,
                description,
                base_instruction,
                confirmation_policy_json,
                default_scopes_json,
                knowledge_policy_json,
                updated_at
            FROM agent_profiles
            WHERE slug = 'system-default'
              AND is_active = 1
            LIMIT 1
        ");
        $row = $stmt instanceof \PDOStatement ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (is_array($row)) {
            return $this->normalizeProfile($row, false);
        }

        return [
            'id' => 0,
            'slug' => 'synthetic-default',
            'name' => 'Synthetic Default Agent',
            'description' => 'Perfil de fallback cuando aún no existe perfil persistido.',
            'base_instruction' => 'Lee primero el runtime profile, la policy del agente y el catálogo de acciones antes de ejecutar ninguna mutación.',
            'confirmation_policy' => [
                'mode' => 'mixed',
                'require_confirmation_for' => ['tickets.reply', 'tickets.close'],
            ],
            'default_scopes' => ['agent:read'],
            'knowledge_policy' => [
                'max_memory_summary_chars' => 800,
                'max_memory_detail_chars' => 4000,
                'default_memory_ttl_days' => 30,
            ],
            'updated_at' => null,
            'linked_to_key' => false,
            'agent_name' => trim((string) ($this->apiKey['name'] ?? '')),
            'last_used_at' => null,
        ];
    }

    public function listKnowledgeSections(array $keys = []): array
    {
        $params = [];
        $sql = "
            SELECT
                section_key,
                title,
                content_markdown,
                content_json,
                visibility_policy_json,
                sort_order,
                updated_at
            FROM agent_knowledge_sections
            WHERE is_active = 1
        ";
        if ($keys !== []) {
            $placeholders = [];
            foreach (array_values($keys) as $index => $key) {
                $param = ':key_' . $index;
                $placeholders[] = $param;
                $params[$param] = (string) $key;
            }
            $sql .= ' AND section_key IN (' . implode(', ', $placeholders) . ')';
        }
        $sql .= ' ORDER BY sort_order ASC, section_key ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $items = [];
        foreach ($rows as $row) {
            $items[(string) $row['section_key']] = [
                'section_key' => (string) $row['section_key'],
                'title' => (string) $row['title'],
                'content_markdown' => (string) ($row['content_markdown'] ?? ''),
                'content_json' => $this->decodeJsonArray($row['content_json'] ?? null),
                'visibility_policy' => $this->decodeJsonArray($row['visibility_policy_json'] ?? null),
                'sort_order' => (int) ($row['sort_order'] ?? 100),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }

        return $items;
    }

    public function listKnowledgeChanges(?string $since = null): array
    {
        $items = [];
        $profile = $this->resolveActiveProfile();
        if ($since === null || $since === '' || ($profile['updated_at'] ?? '') >= $since) {
            $items[] = [
                'type' => 'profile',
                'key' => (string) ($profile['slug'] ?? 'default'),
                'title' => (string) ($profile['name'] ?? 'Agent profile'),
                'updated_at' => (string) ($profile['updated_at'] ?? ''),
            ];
        }

        $params = [];
        $sql = "
            SELECT section_key, title, updated_at
            FROM agent_knowledge_sections
            WHERE is_active = 1
        ";
        if ($since !== null && $since !== '') {
            $sql .= ' AND updated_at >= :since';
            $params[':since'] = $since;
        }
        $sql .= ' ORDER BY updated_at DESC, sort_order ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $items[] = [
                'type' => 'section',
                'key' => (string) ($row['section_key'] ?? ''),
                'title' => (string) ($row['title'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }

        return $items;
    }

    public function actionRequiresConfirmation(array $profile, string $actionId): bool
    {
        $actionId = strtolower(trim($actionId));
        if ($actionId === '') {
            return false;
        }

        if (in_array($actionId, self::HIGH_RISK_CONFIRMATION_ACTIONS, true)) {
            return true;
        }

        $policy = is_array($profile['confirmation_policy'] ?? null) ? $profile['confirmation_policy'] : [];
        $mode = strtolower(trim((string) ($policy['mode'] ?? 'mixed')));
        if ($mode === 'all') {
            return true;
        }
        if ($mode === 'none') {
            return false;
        }

        $required = array_values(array_filter(array_map('strval', (array) ($policy['require_confirmation_for'] ?? []))));
        if ($required === []) {
            return false;
        }

        foreach ($this->actionConfirmationAliases($actionId) as $alias) {
            if (in_array($alias, $required, true)) {
                return true;
            }
        }

        return false;
    }

    public function actionConfirmationAliases(string $actionId): array
    {
        $actionId = strtolower(trim($actionId));
        if ($actionId === '') {
            return [];
        }

        $aliases = self::ACTION_CONFIRMATION_ALIASES[$actionId] ?? [$actionId];
        $aliases[] = $actionId;
        $aliases = array_values(array_unique(array_filter(array_map(
            static fn(mixed $alias): string => strtolower(trim((string) $alias)),
            $aliases
        ))));

        return $aliases;
    }

    private function normalizeProfile(array $row, bool $linkedToKey): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'slug' => (string) ($row['slug'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'base_instruction' => (string) ($row['base_instruction'] ?? ''),
            'confirmation_policy' => $this->decodeJsonArray($row['confirmation_policy_json'] ?? null),
            'default_scopes' => array_values(array_map('strval', $this->decodeJsonArray($row['default_scopes_json'] ?? null))),
            'knowledge_policy' => $this->decodeJsonArray($row['knowledge_policy_json'] ?? null),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'linked_to_key' => $linkedToKey,
            'agent_name' => (string) ($row['agent_name'] ?? ($this->apiKey['name'] ?? '')),
            'last_used_at' => (string) ($row['last_used_at'] ?? ''),
        ];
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
}
