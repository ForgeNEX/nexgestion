<?php
declare(strict_types=1);

namespace App\Mail;

use PDO;

final class EmailThreadService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function ensureSchema(): void
    {
        MailboxSchema::ensure($this->pdo);
    }

    public function normalizeSubject(string $subject): string
    {
        $subject = trim(mb_strtolower($subject, 'UTF-8'));
        $subject = preg_replace('/^((re|fw|fwd)\s*:\s*)+/iu', '', $subject) ?? $subject;
        $subject = preg_replace('/\s+/', ' ', $subject) ?? $subject;
        return trim($subject);
    }

    public function findThreadIdByMessageIds(array $messageIds): int
    {
        $messageIds = array_values(array_filter(array_map(static fn($v): string => strtolower(trim((string) $v)), $messageIds)));
        if ($messageIds === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
        $stmt = $this->pdo->prepare("SELECT thread_id FROM email_messages WHERE message_id IN ($placeholders) ORDER BY id DESC LIMIT 1");
        $stmt->execute($messageIds);
        return max(0, (int) ($stmt->fetchColumn() ?: 0));
    }

    public function createThread(array $payload): int
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare("
            INSERT INTO email_threads (
                group_id, mailbox_id, subject, subject_normalized, status, direction_summary,
                assigned_user_id, needs_reply, last_message_at, first_message_at,
                primary_entity_type, primary_entity_id, created_at, updated_at
            ) VALUES (
                :group_id, :mailbox_id, :subject, :subject_normalized, :status, :direction_summary,
                :assigned_user_id, :needs_reply, :last_message_at, :first_message_at,
                :primary_entity_type, :primary_entity_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':group_id' => max(0, (int) ($payload['group_id'] ?? 0)),
            ':mailbox_id' => max(0, (int) ($payload['mailbox_id'] ?? 0)),
            ':subject' => trim((string) ($payload['subject'] ?? '')),
            ':subject_normalized' => $this->normalizeSubject((string) ($payload['subject_normalized'] ?? $payload['subject'] ?? '')),
            ':status' => trim((string) ($payload['status'] ?? 'open')),
            ':direction_summary' => trim((string) ($payload['direction_summary'] ?? 'inbound')),
            ':assigned_user_id' => max(0, (int) ($payload['assigned_user_id'] ?? 0)) ?: null,
            ':needs_reply' => !empty($payload['needs_reply']) ? 1 : 0,
            ':last_message_at' => $this->normalizeDateTime($payload['last_message_at'] ?? null),
            ':first_message_at' => $this->normalizeDateTime($payload['first_message_at'] ?? null),
            ':primary_entity_type' => $payload['primary_entity_type'] ?? null,
            ':primary_entity_id' => max(0, (int) ($payload['primary_entity_id'] ?? 0)) ?: null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function touchThread(int $threadId, array $payload): void
    {
        if ($threadId <= 0) {
            return;
        }
        $fields = [];
        $params = [':id' => $threadId];
        foreach ([
            'direction_summary',
            'status',
            'primary_entity_type',
        ] as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $fields[] = "{$field} = :{$field}";
            $params[":{$field}"] = $payload[$field];
        }
        foreach ([
            'assigned_user_id',
            'primary_entity_id',
        ] as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $fields[] = "{$field} = :{$field}";
            $params[":{$field}"] = max(0, (int) $payload[$field]) ?: null;
        }
        if (array_key_exists('needs_reply', $payload)) {
            $fields[] = "needs_reply = :needs_reply";
            $params[':needs_reply'] = !empty($payload['needs_reply']) ? 1 : 0;
        }
        if (array_key_exists('last_message_at', $payload)) {
            $fields[] = "last_message_at = :last_message_at";
            $params[':last_message_at'] = $this->normalizeDateTime($payload['last_message_at']);
        }
        if ($fields === []) {
            return;
        }
        $fields[] = "updated_at = CURRENT_TIMESTAMP";
        $stmt = $this->pdo->prepare("UPDATE email_threads SET " . implode(', ', $fields) . " WHERE id = :id");
        $stmt->execute($params);
    }

    public function getThread(int $threadId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM email_threads WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $threadId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function normalizeDateTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }
}
