<?php
declare(strict_types=1);

namespace App\Mail;

use PDO;

final class MailMonitoringService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function ensureSchema(): void
    {
        MailboxSchema::ensure($this->pdo);
    }

    public function getRecentSyncRuns(int $limit = 6): array
    {
        $this->ensureSchema();
        $limit = max(1, min(20, $limit));
        $stmt = $this->pdo->query("
            SELECT
                r.id,
                r.mailbox_id,
                r.mode,
                r.status,
                r.processed_count,
                r.created_threads,
                r.created_messages,
                r.skipped_count,
                r.last_uid_before,
                r.last_uid_after,
                r.error_text,
                r.finished_at,
                COALESCE(m.name, '') AS mailbox_name
            FROM email_sync_runs r
            LEFT JOIN mailboxes m ON m.id = r.mailbox_id
            ORDER BY r.id DESC
            LIMIT " . $limit
        );
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        return array_map(static function (array $row): array {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'mailbox_id' => (int) ($row['mailbox_id'] ?? 0),
                'mailbox_name' => trim((string) ($row['mailbox_name'] ?? '')) !== ''
                    ? trim((string) ($row['mailbox_name'] ?? ''))
                    : ('Buzón #' . max(0, (int) ($row['mailbox_id'] ?? 0))),
                'mode' => trim((string) ($row['mode'] ?? '')),
                'status' => trim((string) ($row['status'] ?? '')),
                'processed_count' => max(0, (int) ($row['processed_count'] ?? 0)),
                'created_threads' => max(0, (int) ($row['created_threads'] ?? 0)),
                'created_messages' => max(0, (int) ($row['created_messages'] ?? 0)),
                'skipped_count' => max(0, (int) ($row['skipped_count'] ?? 0)),
                'last_uid_before' => max(0, (int) ($row['last_uid_before'] ?? 0)),
                'last_uid_after' => max(0, (int) ($row['last_uid_after'] ?? 0)),
                'error_text' => trim((string) ($row['error_text'] ?? '')),
                'finished_at' => trim((string) ($row['finished_at'] ?? '')),
            ];
        }, $rows);
    }

    public function getRecentThreads(int $limit = 8): array
    {
        $this->ensureSchema();
        $limit = max(1, min(20, $limit));
        $stmt = $this->pdo->query("
            SELECT
                t.id,
                t.mailbox_id,
                t.subject,
                t.status,
                t.direction_summary,
                t.needs_reply,
                t.last_message_at,
                t.primary_entity_type,
                t.primary_entity_id,
                COALESCE(m.name, '') AS mailbox_name,
                COUNT(em.id) AS message_count,
                MAX(CASE WHEN em.direction = 'inbound' THEN em.from_email ELSE '' END) AS latest_inbound_from
            FROM email_threads t
            LEFT JOIN mailboxes m ON m.id = t.mailbox_id
            LEFT JOIN email_messages em ON em.thread_id = t.id
            GROUP BY
                t.id,
                t.subject,
                t.status,
                t.direction_summary,
                t.needs_reply,
                t.last_message_at,
                t.primary_entity_type,
                t.primary_entity_id,
                m.name
            ORDER BY t.last_message_at DESC, t.id DESC
            LIMIT " . $limit
        );
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        return array_map(static function (array $row): array {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'mailbox_id' => (int) ($row['mailbox_id'] ?? 0),
                'subject' => trim((string) ($row['subject'] ?? '')),
                'status' => trim((string) ($row['status'] ?? '')),
                'direction_summary' => trim((string) ($row['direction_summary'] ?? '')),
                'needs_reply' => (int) ($row['needs_reply'] ?? 0) === 1,
                'last_message_at' => trim((string) ($row['last_message_at'] ?? '')),
                'primary_entity_type' => trim((string) ($row['primary_entity_type'] ?? '')),
                'primary_entity_id' => max(0, (int) ($row['primary_entity_id'] ?? 0)),
                'mailbox_name' => trim((string) ($row['mailbox_name'] ?? '')) !== ''
                    ? trim((string) ($row['mailbox_name'] ?? ''))
                    : ('Buzón #' . max(0, (int) ($row['mailbox_id'] ?? 0))),
                'message_count' => max(0, (int) ($row['message_count'] ?? 0)),
                'latest_inbound_from' => trim((string) ($row['latest_inbound_from'] ?? '')),
            ];
        }, $rows);
    }

    public function listThreads(array $filters = []): array
    {
        $this->ensureSchema();

        $page = max(1, (int) ($filters['page'] ?? 1));
        $limit = min(100, max(1, (int) ($filters['limit'] ?? 25)));
        $mailboxId = max(0, (int) ($filters['mailbox_id'] ?? 0));
        $needsReply = $filters['needs_reply'] ?? null;
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        $entityType = strtolower(trim((string) ($filters['entity_type'] ?? '')));
        $entityId = max(0, (int) ($filters['entity_id'] ?? 0));
        $search = trim((string) ($filters['q'] ?? ''));

        $where = ['1=1'];
        $params = [];
        if ($mailboxId > 0) {
            $where[] = 't.mailbox_id = :mailbox_id';
            $params[':mailbox_id'] = $mailboxId;
        }
        if ($status !== '') {
            $where[] = 'LOWER(COALESCE(t.status, \'\')) = :status';
            $params[':status'] = $status;
        }
        if ($entityType !== '') {
            $where[] = 'LOWER(COALESCE(t.primary_entity_type, \'\')) = :entity_type';
            $params[':entity_type'] = $entityType;
        }
        if ($entityId > 0) {
            $where[] = 't.primary_entity_id = :entity_id';
            $params[':entity_id'] = $entityId;
        }
        if ($needsReply !== null && $needsReply !== '') {
            $where[] = 't.needs_reply = :needs_reply';
            $params[':needs_reply'] = $this->toBoolInt($needsReply);
        }
        if ($search !== '') {
            $where[] = '(
                LOWER(COALESCE(t.subject, \'\')) LIKE LOWER(:q)
                OR EXISTS (
                    SELECT 1
                    FROM email_messages ems
                    WHERE ems.thread_id = t.id
                      AND (
                        LOWER(COALESCE(ems.from_email, \'\')) LIKE LOWER(:q)
                        OR LOWER(COALESCE(ems.from_name, \'\')) LIKE LOWER(:q)
                        OR LOWER(COALESCE(ems.subject, \'\')) LIKE LOWER(:q)
                      )
                )
            )';
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);
        $countStmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM email_threads t
            WHERE {$whereSql}
        ");
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetchColumn() ?: 0);
        $pages = max(1, (int) ceil(max(1, $total) / $limit));
        $page = min($page, $pages);
        $offset = ($page - 1) * $limit;

        $stmt = $this->pdo->prepare("
            SELECT
                t.id,
                t.mailbox_id,
                t.subject,
                t.status,
                t.direction_summary,
                t.needs_reply,
                t.last_message_at,
                t.first_message_at,
                t.primary_entity_type,
                t.primary_entity_id,
                t.assigned_user_id,
                COALESCE(m.name, '') AS mailbox_name,
                COUNT(em.id) AS message_count,
                MAX(CASE WHEN em.direction = 'inbound' THEN COALESCE(em.from_email, '') ELSE '' END) AS latest_inbound_from
            FROM email_threads t
            LEFT JOIN mailboxes m ON m.id = t.mailbox_id
            LEFT JOIN email_messages em ON em.thread_id = t.id
            WHERE {$whereSql}
            GROUP BY
                t.id,
                t.mailbox_id,
                t.subject,
                t.status,
                t.direction_summary,
                t.needs_reply,
                t.last_message_at,
                t.first_message_at,
                t.primary_entity_type,
                t.primary_entity_id,
                t.assigned_user_id,
                m.name
            ORDER BY t.last_message_at DESC, t.id DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $key => $value) {
            $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($key, $value, $type);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'items' => array_map(fn(array $row): array => $this->hydrateThreadSummary($row), $rows),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    public function getThreadStatsForEntities(string $entityType, array $entityIds, int $sampleLimit = 2): array
    {
        $this->ensureSchema();

        $entityType = strtolower(trim($entityType));
        $entityIds = array_values(array_unique(array_filter(array_map(static fn($id): int => max(0, (int) $id), $entityIds))));
        $sampleLimit = max(1, min(5, $sampleLimit));
        if ($entityType === '' || $entityIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($entityIds), '?'));
        $sql = "
            SELECT
                t.id,
                t.subject,
                t.status,
                t.direction_summary,
                t.needs_reply,
                t.last_message_at,
                t.primary_entity_id,
                COALESCE(m.name, '') AS mailbox_name,
                COUNT(em.id) AS message_count,
                MAX(CASE WHEN em.direction = 'inbound' THEN COALESCE(em.from_email, '') ELSE '' END) AS latest_inbound_from
            FROM email_threads t
            LEFT JOIN mailboxes m ON m.id = t.mailbox_id
            LEFT JOIN email_messages em ON em.thread_id = t.id
            WHERE LOWER(COALESCE(t.primary_entity_type, '')) = ?
              AND t.primary_entity_id IN ({$placeholders})
            GROUP BY
                t.id,
                t.subject,
                t.status,
                t.direction_summary,
                t.needs_reply,
                t.last_message_at,
                t.primary_entity_id,
                m.name
            ORDER BY t.primary_entity_id ASC, t.last_message_at DESC, t.id DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$entityType], $entityIds));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stats = [];
        foreach ($entityIds as $entityId) {
            $stats[$entityId] = [
                'total' => 0,
                'needs_reply' => 0,
                'latest_message_at' => '',
                'samples' => [],
            ];
        }

        foreach ($rows as $row) {
            $entityId = max(0, (int) ($row['primary_entity_id'] ?? 0));
            if ($entityId <= 0 || !isset($stats[$entityId])) {
                continue;
            }

            $thread = $this->hydrateThreadSummary($row);
            $stats[$entityId]['total']++;
            if (!empty($thread['needs_reply'])) {
                $stats[$entityId]['needs_reply']++;
            }
            if ($stats[$entityId]['latest_message_at'] === '' && trim((string) ($thread['last_message_at'] ?? '')) !== '') {
                $stats[$entityId]['latest_message_at'] = trim((string) ($thread['last_message_at'] ?? ''));
            }
            if (count($stats[$entityId]['samples']) < $sampleLimit) {
                $stats[$entityId]['samples'][] = $thread;
            }
        }

        return $stats;
    }

    public function getThreadDetail(int $threadId): ?array
    {
        $this->ensureSchema();
        if ($threadId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                t.id,
                t.mailbox_id,
                t.subject,
                t.status,
                t.direction_summary,
                t.needs_reply,
                t.last_message_at,
                t.first_message_at,
                t.primary_entity_type,
                t.primary_entity_id,
                t.assigned_user_id,
                COALESCE(m.name, '') AS mailbox_name
            FROM email_threads t
            LEFT JOIN mailboxes m ON m.id = t.mailbox_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $threadId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM email_messages WHERE thread_id = :thread_id");
        $countStmt->execute([':thread_id' => $threadId]);

        $attachments = (new EmailAttachmentService($this->pdo))->listByMessageIds([$messageId]);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'mailbox_id' => (int) ($row['mailbox_id'] ?? 0),
            'mailbox_name' => trim((string) ($row['mailbox_name'] ?? '')) !== ''
                ? trim((string) ($row['mailbox_name'] ?? ''))
                : ('Buzón #' . max(0, (int) ($row['mailbox_id'] ?? 0))),
            'subject' => trim((string) ($row['subject'] ?? '')),
            'status' => trim((string) ($row['status'] ?? '')),
            'direction_summary' => trim((string) ($row['direction_summary'] ?? '')),
            'needs_reply' => (int) ($row['needs_reply'] ?? 0) === 1,
            'last_message_at' => trim((string) ($row['last_message_at'] ?? '')),
            'first_message_at' => trim((string) ($row['first_message_at'] ?? '')),
            'primary_entity_type' => trim((string) ($row['primary_entity_type'] ?? '')),
            'primary_entity_id' => max(0, (int) ($row['primary_entity_id'] ?? 0)),
            'assigned_user_id' => max(0, (int) ($row['assigned_user_id'] ?? 0)),
            'message_count' => max(0, (int) ($countStmt->fetchColumn() ?: 0)),
        ];
    }

    public function getMessageDetail(int $messageId): ?array
    {
        $this->ensureSchema();
        if ($messageId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                id,
                thread_id,
                mailbox_id,
                direction,
                source,
                message_id,
                in_reply_to,
                references_raw,
                from_email,
                from_name,
                to_json,
                cc_json,
                bcc_json,
                subject,
                text_body,
                html_body,
                headers_json,
                received_at,
                sent_at,
                created_at,
                actor_user_id,
                outbound_log_id
            FROM email_messages
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $headers = $this->decodeJsonMap($row['headers_json'] ?? null);
        $linksStmt = $this->pdo->prepare("
            SELECT id, thread_id, message_id, entity_type, entity_id, is_primary, created_at
            FROM email_entity_links
            WHERE message_id = :message_id
            ORDER BY is_primary DESC, id ASC
        ");
        $linksStmt->execute([':message_id' => $messageId]);
        $links = array_map(static function (array $link): array {
            return [
                'id' => (int) ($link['id'] ?? 0),
                'thread_id' => (int) ($link['thread_id'] ?? 0),
                'message_id' => (int) ($link['message_id'] ?? 0),
                'entity_type' => trim((string) ($link['entity_type'] ?? '')),
                'entity_id' => (int) ($link['entity_id'] ?? 0),
                'is_primary' => (int) ($link['is_primary'] ?? 0) === 1,
                'created_at' => trim((string) ($link['created_at'] ?? '')),
            ];
        }, $linksStmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'thread_id' => (int) ($row['thread_id'] ?? 0),
            'mailbox_id' => (int) ($row['mailbox_id'] ?? 0),
            'direction' => trim((string) ($row['direction'] ?? '')),
            'source' => trim((string) ($row['source'] ?? '')),
            'message_id' => trim((string) ($row['message_id'] ?? '')),
            'in_reply_to' => trim((string) ($row['in_reply_to'] ?? '')),
            'references_raw' => trim((string) ($row['references_raw'] ?? '')),
            'from_email' => trim((string) ($row['from_email'] ?? '')),
            'from_name' => trim((string) ($row['from_name'] ?? '')),
            'to' => $this->decodeAddressList($row['to_json'] ?? null),
            'cc' => $this->decodeAddressList($row['cc_json'] ?? null),
            'bcc' => $this->decodeAddressList($row['bcc_json'] ?? null),
            'subject' => trim((string) ($row['subject'] ?? '')),
            'text_body' => trim((string) ($row['text_body'] ?? '')),
            'html_body' => trim((string) ($row['html_body'] ?? '')),
            'headers' => $headers,
            'approval' => $this->extractApprovalMeta($headers),
            'received_at' => trim((string) ($row['received_at'] ?? '')),
            'sent_at' => trim((string) ($row['sent_at'] ?? '')),
            'created_at' => trim((string) ($row['created_at'] ?? '')),
            'actor_user_id' => (int) ($row['actor_user_id'] ?? 0),
            'outbound_log_id' => (int) ($row['outbound_log_id'] ?? 0),
            'thread' => $this->getThreadDetail((int) ($row['thread_id'] ?? 0)),
            'links' => $links,
            'attachments' => $attachments[$messageId] ?? [],
        ];
    }

    public function getLatestInboundContact(int $threadId): ?array
    {
        $this->ensureSchema();
        if ($threadId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT from_email, from_name, message_id
            FROM email_messages
            WHERE thread_id = :thread_id
              AND direction = 'inbound'
              AND COALESCE(from_email, '') <> ''
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->execute([':thread_id' => $threadId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return [
            'email' => strtolower(trim((string) ($row['from_email'] ?? ''))),
            'name' => trim((string) ($row['from_name'] ?? '')),
            'message_id' => trim((string) ($row['message_id'] ?? '')),
        ];
    }

    public function getThreadMessages(int $threadId, int $limit = 80): array
    {
        $this->ensureSchema();
        if ($threadId <= 0) {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare("
            SELECT
                id,
                direction,
                source,
                message_id,
                from_email,
                from_name,
                to_json,
                cc_json,
                bcc_json,
                subject,
                text_body,
                html_body,
                headers_json,
                received_at,
                sent_at,
                created_at
            FROM email_messages
            WHERE thread_id = :thread_id
            ORDER BY id ASC
            LIMIT " . $limit
        );
        $stmt->execute([':thread_id' => $threadId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $messageIds = array_values(array_filter(array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $rows)));
        $attachmentsByMessage = (new EmailAttachmentService($this->pdo))->listByMessageIds($messageIds);

        return array_map(function (array $row) use ($attachmentsByMessage): array {
            $headers = $this->decodeJsonMap($row['headers_json'] ?? null);
            $messageId = (int) ($row['id'] ?? 0);
            return [
                'id' => $messageId,
                'direction' => trim((string) ($row['direction'] ?? '')),
                'source' => trim((string) ($row['source'] ?? '')),
                'message_id' => trim((string) ($row['message_id'] ?? '')),
                'from_email' => trim((string) ($row['from_email'] ?? '')),
                'from_name' => trim((string) ($row['from_name'] ?? '')),
                'to' => $this->decodeAddressList($row['to_json'] ?? null),
                'cc' => $this->decodeAddressList($row['cc_json'] ?? null),
                'bcc' => $this->decodeAddressList($row['bcc_json'] ?? null),
                'subject' => trim((string) ($row['subject'] ?? '')),
                'text_body' => trim((string) ($row['text_body'] ?? '')),
                'html_body' => trim((string) ($row['html_body'] ?? '')),
                'headers' => $headers,
                'approval' => $this->extractApprovalMeta($headers),
                'received_at' => trim((string) ($row['received_at'] ?? '')),
                'sent_at' => trim((string) ($row['sent_at'] ?? '')),
                'created_at' => trim((string) ($row['created_at'] ?? '')),
                'attachments' => $attachmentsByMessage[$messageId] ?? [],
            ];
        }, $rows);
    }

    private function decodeAddressList(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $item) {
            if (is_array($item)) {
                $email = strtolower(trim((string) ($item['email'] ?? '')));
                $name = trim((string) ($item['name'] ?? ''));
                if ($email !== '' && $name !== '') {
                    $result[] = $name . ' <' . $email . '>';
                    continue;
                }
                if ($email !== '') {
                    $result[] = $email;
                    continue;
                }
                if ($name !== '') {
                    $result[] = $name;
                    continue;
                }
                continue;
            }
            $text = trim((string) $item);
            if ($text !== '') {
                $result[] = $text;
            }
        }
        return array_values($result);
    }

    private function decodeJsonMap(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function extractApprovalMeta(array $headers): array
    {
        $approval = $headers['_crm']['approval'] ?? null;
        return is_array($approval) ? $approval : [];
    }

    private function hydrateThreadSummary(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'mailbox_id' => (int) ($row['mailbox_id'] ?? 0),
            'subject' => trim((string) ($row['subject'] ?? '')),
            'status' => trim((string) ($row['status'] ?? '')),
            'direction_summary' => trim((string) ($row['direction_summary'] ?? '')),
            'needs_reply' => (int) ($row['needs_reply'] ?? 0) === 1,
            'last_message_at' => trim((string) ($row['last_message_at'] ?? '')),
            'first_message_at' => trim((string) ($row['first_message_at'] ?? '')),
            'primary_entity_type' => trim((string) ($row['primary_entity_type'] ?? '')),
            'primary_entity_id' => max(0, (int) ($row['primary_entity_id'] ?? 0)),
            'assigned_user_id' => max(0, (int) ($row['assigned_user_id'] ?? 0)),
            'mailbox_name' => trim((string) ($row['mailbox_name'] ?? '')) !== ''
                ? trim((string) ($row['mailbox_name'] ?? ''))
                : ('Buzón #' . max(0, (int) ($row['mailbox_id'] ?? 0))),
            'message_count' => max(0, (int) ($row['message_count'] ?? 0)),
            'latest_inbound_from' => trim((string) ($row['latest_inbound_from'] ?? '')),
        ];
    }

    private function toBoolInt(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on', 'si'], true) ? 1 : 0;
    }
}
