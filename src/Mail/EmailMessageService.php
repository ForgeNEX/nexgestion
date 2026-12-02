<?php
declare(strict_types=1);

namespace App\Mail;

use PDO;

final class EmailMessageService
{
    public function __construct(
        private PDO $pdo,
        private EmailThreadService $threadService,
        private EmailLinkingService $linkingService
    ) {
    }

    public function ensureSchema(): void
    {
        MailboxSchema::ensure($this->pdo);
    }

    public function storeMessage(array $payload): array
    {
        $this->ensureSchema();

        $messageId = strtolower(trim((string) ($payload['message_id'] ?? '')));
        if ($messageId === '') {
            $messageId = '<crm-mail-' . bin2hex(random_bytes(12)) . '@nexgestion.local>';
        }

        $existing = $this->findByMessageId($messageId);
        if ($existing !== null) {
            return ['message_id' => (int) ($existing['id'] ?? 0), 'thread_id' => (int) ($existing['thread_id'] ?? 0), 'created_thread' => false, 'created_message' => false];
        }

        $groupId = max(0, (int) ($payload['group_id'] ?? 0));
        $mailboxId = max(0, (int) ($payload['mailbox_id'] ?? 0));
        $subject = trim((string) ($payload['subject'] ?? ''));
        $threadId = max(0, (int) ($payload['thread_id'] ?? 0));
        $createdThread = false;

        if ($threadId <= 0) {
            $refIds = [];
            foreach (['message_id', 'in_reply_to'] as $headerKey) {
                $value = trim((string) ($payload[$headerKey] ?? ''));
                if ($value !== '') {
                    $refIds[] = strtolower($value);
                }
            }
            $references = $payload['references'] ?? [];
            if (is_array($references)) {
                foreach ($references as $ref) {
                    $ref = strtolower(trim((string) $ref));
                    if ($ref !== '') {
                        $refIds[] = $ref;
                    }
                }
            }
            $threadId = $this->threadService->findThreadIdByMessageIds(array_values(array_unique($refIds)));
        }

        $entity = $this->linkingService->resolvePrimaryEntity($payload);
        if ($threadId <= 0) {
            $threadId = $this->threadService->createThread([
                'group_id' => $groupId,
                'mailbox_id' => $mailboxId,
                'subject' => $subject !== '' ? $subject : 'Correo',
                'direction_summary' => (string) ($payload['direction'] ?? 'inbound'),
                'needs_reply' => (string) ($payload['direction'] ?? 'inbound') === 'inbound',
                'last_message_at' => $payload['received_at'] ?? $payload['sent_at'] ?? date('Y-m-d H:i:s'),
                'first_message_at' => $payload['received_at'] ?? $payload['sent_at'] ?? date('Y-m-d H:i:s'),
                'primary_entity_type' => $entity['entity_type'],
                'primary_entity_id' => (int) ($entity['entity_id'] ?? 0),
            ]);
            $createdThread = true;
        } elseif (($entity['entity_id'] ?? 0) > 0) {
            $thread = $this->threadService->getThread($threadId);
            if (is_array($thread) && (int) ($thread['primary_entity_id'] ?? 0) <= 0) {
                $this->threadService->touchThread($threadId, [
                    'primary_entity_type' => $entity['entity_type'],
                    'primary_entity_id' => (int) ($entity['entity_id'] ?? 0),
                ]);
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO email_messages (
                group_id, mailbox_id, thread_id, direction, source, message_id, in_reply_to, references_raw,
                imap_uid, from_email, from_name, to_json, cc_json, bcc_json, subject, text_body, html_body,
                headers_json, received_at, sent_at, actor_user_id, outbound_log_id, created_at
            ) VALUES (
                :group_id, :mailbox_id, :thread_id, :direction, :source, :message_id, :in_reply_to, :references_raw,
                :imap_uid, :from_email, :from_name, :to_json, :cc_json, :bcc_json, :subject, :text_body, :html_body,
                :headers_json, :received_at, :sent_at, :actor_user_id, :outbound_log_id, CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':group_id' => $groupId,
            ':mailbox_id' => $mailboxId > 0 ? $mailboxId : null,
            ':thread_id' => $threadId,
            ':direction' => trim((string) ($payload['direction'] ?? 'outbound')),
            ':source' => trim((string) ($payload['source'] ?? 'system')),
            ':message_id' => $messageId,
            ':in_reply_to' => $this->nullableString($payload['in_reply_to'] ?? null),
            ':references_raw' => $this->nullableString($payload['references_raw'] ?? null),
            ':imap_uid' => max(0, (int) ($payload['imap_uid'] ?? 0)) ?: null,
            ':from_email' => strtolower(trim((string) ($payload['from_email'] ?? ''))),
            ':from_name' => trim((string) ($payload['from_name'] ?? '')),
            ':to_json' => $this->encodeJson($payload['to'] ?? null),
            ':cc_json' => $this->encodeJson($payload['cc'] ?? null),
            ':bcc_json' => $this->encodeJson($payload['bcc'] ?? null),
            ':subject' => $subject,
            ':text_body' => (string) ($payload['text_body'] ?? ''),
            ':html_body' => $this->nullableString($payload['html_body'] ?? null),
            ':headers_json' => $this->encodeJson($payload['headers'] ?? null),
            ':received_at' => $this->nullableString($payload['received_at'] ?? null),
            ':sent_at' => $this->nullableString($payload['sent_at'] ?? null),
            ':actor_user_id' => max(0, (int) ($payload['actor_user_id'] ?? 0)) ?: null,
            ':outbound_log_id' => max(0, (int) ($payload['outbound_log_id'] ?? 0)) ?: null,
        ]);
        $createdMessageId = (int) $this->pdo->lastInsertId();

        $direction = trim((string) ($payload['direction'] ?? 'outbound'));
        $messageAt = (string) ($payload['received_at'] ?? $payload['sent_at'] ?? date('Y-m-d H:i:s'));
        $this->threadService->touchThread($threadId, [
            'direction_summary' => $direction === 'outbound' ? 'mixed' : ($createdThread ? 'inbound' : 'mixed'),
            'needs_reply' => $direction === 'inbound',
            'last_message_at' => $messageAt,
        ]);

        if (($entity['entity_id'] ?? 0) > 0) {
            $this->linkingService->link($groupId, $threadId, $createdMessageId, (string) $entity['entity_type'], (int) $entity['entity_id'], $createdThread);
        }

        return ['message_id' => $createdMessageId, 'thread_id' => $threadId, 'created_thread' => $createdThread, 'created_message' => true];
    }

    private function findByMessageId(string $messageId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT id, thread_id FROM email_messages WHERE message_id = :message_id LIMIT 1");
        $stmt->execute([':message_id' => strtolower(trim($messageId))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function encodeJson(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value) && trim($value) !== '') {
            return json_encode([$value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (!is_array($value)) {
            return null;
        }
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }
}
