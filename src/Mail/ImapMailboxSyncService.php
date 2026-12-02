<?php
declare(strict_types=1);

namespace App\Mail;

use PDO;
use Throwable;

final class ImapMailboxSyncService
{
    public function __construct(
        private PDO $pdo,
        private MailboxConfigService $mailboxConfig,
        private EmailMessageService $messageService
    ) {
    }

    public function syncAllActive(?int $maxPerRun = null): array
    {
        $mailboxes = $this->mailboxConfig->listActive();
        if ($mailboxes === []) {
            $legacy = $this->mailboxConfig->ensureDefaultMailboxFromLegacySettings();
            $mailboxes = $legacy !== null ? [$legacy] : [];
        }
        $results = [];
        foreach ($mailboxes as $mailbox) {
            $results[] = $this->syncMailbox((int) ($mailbox['id'] ?? 0), $maxPerRun);
        }
        return $results;
    }

    public function syncMailbox(int $mailboxId, ?int $maxPerRun = null): array
    {
        require_once __DIR__ . '/imap_ticket_ingest.php';

        $this->mailboxConfig->ensureSchema();
        $mailbox = $this->mailboxConfig->find($mailboxId);
        if ($mailbox === null || empty($mailbox['is_active'])) {
            return ['ok' => false, 'error' => 'Buzón no disponible.'];
        }

        $settings = [
            'host' => (string) ($mailbox['imap_host'] ?? ''),
            'port' => (int) ($mailbox['imap_port'] ?? 993),
            'encryption' => (string) ($mailbox['imap_encryption'] ?? 'ssl'),
            'username' => (string) ($mailbox['imap_username'] ?? ''),
            'password' => (string) ($mailbox['imap_password'] ?? ''),
            'mailbox' => (string) ($mailbox['imap_mailbox'] ?? 'INBOX'),
            'validate_cert' => !empty($mailbox['imap_validate_cert']),
            'mark_seen' => !empty($mailbox['mark_seen']),
            'max_per_run' => $maxPerRun !== null ? max(1, min(200, $maxPerRun)) : (int) ($mailbox['max_per_run'] ?? 25),
        ];

        [$ok, $error] = imap_ticket_ingest_validate($settings + ['enabled' => true]);
        if (!$ok) {
            return ['ok' => false, 'error' => $error];
        }

        $imapErr = null;
        $imap = imap_ticket_ingest_connect($settings, $imapErr);
        if ($imap === false) {
            $this->mailboxConfig->touchSyncState($mailboxId, (int) ($mailbox['last_uid'] ?? 0), $imapErr ?: 'Conexión IMAP fallida.');
            $this->recordSyncRun((int) ($mailbox['group_id'] ?? 0), $mailboxId, 'incremental', 'error', 0, 0, 0, 0, (int) ($mailbox['last_uid'] ?? 0), (int) ($mailbox['last_uid'] ?? 0), $imapErr);
            return ['ok' => false, 'error' => $imapErr ?: 'Conexión IMAP fallida.'];
        }

        $lastUid = max(0, (int) ($mailbox['last_uid'] ?? 0));
        $mode = $lastUid > 0 ? 'incremental' : strtolower(trim((string) ($mailbox['sync_start_mode'] ?? 'now')));
        $uids = @imap_search($imap, 'ALL', SE_UID);
        if (!is_array($uids)) {
            $uids = [];
        }
        sort($uids, SORT_NUMERIC);
        $highestUid = $uids !== [] ? max(array_map('intval', $uids)) : 0;

        if ($lastUid <= 0 && $mode === 'now') {
            @imap_close($imap);
            $this->mailboxConfig->touchSyncState($mailboxId, $highestUid, null);
            $this->recordSyncRun((int) ($mailbox['group_id'] ?? 0), $mailboxId, 'initial', 'ok', 0, 0, 0, 0, 0, $highestUid, null);
            return ['ok' => true, 'mode' => 'initial_now', 'processed' => 0, 'created_threads' => 0, 'created_messages' => 0, 'last_uid' => $highestUid];
        }

        if ($lastUid > 0) {
            $uids = array_values(array_filter($uids, static fn($uid): bool => (int) $uid > $lastUid));
        } elseif ($mode === 'last_days') {
            $sinceDate = date('d-M-Y', strtotime('-' . max(1, (int) ($mailbox['sync_start_days'] ?? 30)) . ' days'));
            $uids = @imap_search($imap, 'SINCE "' . $sinceDate . '"', SE_UID);
            if (!is_array($uids)) {
                $uids = [];
            }
            sort($uids, SORT_NUMERIC);
        }

        $limit = max(1, (int) ($settings['max_per_run'] ?? 25));
        if (count($uids) > $limit) {
            $uids = array_slice($uids, 0, $limit);
        }

        $processed = 0;
        $createdThreads = 0;
        $createdMessages = 0;
        $skipped = 0;
        $newLastUid = $lastUid;

        foreach ($uids as $uidRaw) {
            $uid = (int) $uidRaw;
            if ($uid <= 0) {
                continue;
            }
            $newLastUid = max($newLastUid, $uid);

            $overviewRows = @imap_fetch_overview($imap, (string) $uid, FT_UID);
            $ov = (is_array($overviewRows) && isset($overviewRows[0])) ? (array) $overviewRows[0] : [];
            $messageIds = imap_ticket_ingest_collect_message_ids($ov);
            $messageId = $messageIds[0] ?? ('<imap-uid-' . $uid . '-mailbox-' . $mailboxId . '@nexgestion.local>');

            $from = imap_ticket_ingest_parse_from((string) ($ov['from'] ?? ''));
            $subject = imap_ticket_ingest_decode_header_text((string) ($ov['subject'] ?? ''));
            $body = imap_ticket_ingest_best_body($imap, $uid);
            $attachments = $this->extractAttachments($imap, $uid);
            $receivedAt = $this->parseOverviewDate((string) ($ov['date'] ?? ''));

            try {
                $saveResult = $this->messageService->storeMessage([
                    'group_id' => (int) ($mailbox['group_id'] ?? 0),
                    'mailbox_id' => $mailboxId,
                    'direction' => 'inbound',
                    'source' => 'imap',
                    'message_id' => $messageId,
                    'in_reply_to' => trim((string) ($ov['in_reply_to'] ?? '')),
                    'references' => array_slice($messageIds, 1),
                    'references_raw' => trim((string) ($ov['references'] ?? '')),
                    'imap_uid' => $uid,
                    'from_email' => (string) ($from['email'] ?? ''),
                    'from_name' => (string) ($from['name'] ?? ''),
                    'to' => trim((string) ($ov['to'] ?? '')),
                    'subject' => $subject !== '' ? $subject : 'Correo entrante',
                    'text_body' => $body !== '' ? $body : '(mensaje sin contenido de texto)',
                    'received_at' => $receivedAt,
                    'headers' => [
                        'from' => (string) ($ov['from'] ?? ''),
                        'to' => (string) ($ov['to'] ?? ''),
                        'date' => (string) ($ov['date'] ?? ''),
                    ],
                ]);
            } catch (Throwable $e) {
                $skipped++;
                continue;
            }

            if (!empty($saveResult['created_message']) && $attachments !== []) {
                (new EmailAttachmentService($this->pdo))->storeForMessage(
                    (int) ($mailbox['group_id'] ?? 0),
                    $mailboxId,
                    (int) ($saveResult['thread_id'] ?? 0),
                    (int) ($saveResult['message_id'] ?? 0),
                    $attachments,
                    'imap'
                );
            }

            if (!empty($saveResult['created_thread'])) {
                $createdThreads++;
            }
            if (!empty($saveResult['created_message'])) {
                $createdMessages++;
            } else {
                $skipped++;
            }

            if (!empty($mailbox['mark_seen'])) {
                @imap_setflag_full($imap, (string) $uid, '\\Seen', ST_UID);
            }
            $processed++;
        }

        @imap_close($imap);
        $this->mailboxConfig->touchSyncState($mailboxId, $newLastUid, null);
        $this->recordSyncRun((int) ($mailbox['group_id'] ?? 0), $mailboxId, $mode === 'last_days' ? 'backfill' : 'incremental', 'ok', $processed, $createdThreads, $createdMessages, $skipped, $lastUid, $newLastUid, null);

        return [
            'ok' => true,
            'mode' => $mode,
            'processed' => $processed,
            'created_threads' => $createdThreads,
            'created_messages' => $createdMessages,
            'skipped' => $skipped,
            'last_uid' => $newLastUid,
        ];
    }

    private function parseOverviewDate(string $value): string
    {
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return date('Y-m-d H:i:s');
        }
        return date('Y-m-d H:i:s', $timestamp);
    }

    private function recordSyncRun(
        int $groupId,
        int $mailboxId,
        string $mode,
        string $status,
        int $processed,
        int $createdThreads,
        int $createdMessages,
        int $skipped,
        int $lastUidBefore,
        int $lastUidAfter,
        ?string $errorText
    ): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO email_sync_runs (
                group_id, mailbox_id, mode, status, processed_count, created_threads, created_messages,
                skipped_count, last_uid_before, last_uid_after, error_text, started_at, finished_at
            ) VALUES (
                :group_id, :mailbox_id, :mode, :status, :processed_count, :created_threads, :created_messages,
                :skipped_count, :last_uid_before, :last_uid_after, :error_text, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':group_id' => max(0, $groupId),
            ':mailbox_id' => $mailboxId,
            ':mode' => $mode,
            ':status' => $status,
            ':processed_count' => max(0, $processed),
            ':created_threads' => max(0, $createdThreads),
            ':created_messages' => max(0, $createdMessages),
            ':skipped_count' => max(0, $skipped),
            ':last_uid_before' => max(0, $lastUidBefore),
            ':last_uid_after' => max(0, $lastUidAfter),
            ':error_text' => $errorText,
        ]);
    }

    private function extractAttachments($imap, int $uid): array
    {
        $structure = @imap_fetchstructure($imap, (string) $uid, FT_UID);
        if (!$structure instanceof \stdClass) {
            return [];
        }

        $attachments = [];
        $this->collectAttachmentParts($imap, $uid, $structure, '', $attachments);
        return $attachments;
    }

    private function collectAttachmentParts($imap, int $uid, \stdClass $part, string $prefix, array &$attachments): void
    {
        if (count($attachments) >= 12) {
            return;
        }

        $partNumber = $prefix === '' ? '1' : $prefix;
        $params = $this->partParameters($part);
        $filename = trim((string) ($params['filename'] ?? $params['name'] ?? ''));
        $contentId = trim((string) ($part->id ?? ''));
        $contentId = trim($contentId, '<> ');
        $disposition = strtolower(trim((string) ($part->disposition ?? '')));
        $hasAttachmentMarker = $filename !== '' || $contentId !== '' || in_array($disposition, ['attachment', 'inline'], true);

        if ($hasAttachmentMarker) {
            $rawBody = @imap_fetchbody($imap, (string) $uid, $partNumber, FT_UID);
            if (is_string($rawBody) && $rawBody !== '') {
                $binary = imap_ticket_ingest_decode_text($rawBody, (int) ($part->encoding ?? 0));
                if ($binary !== '') {
                    $tmpPath = tempnam(sys_get_temp_dir(), 'imapatt_');
                    if (is_string($tmpPath) && $tmpPath !== '' && @file_put_contents($tmpPath, $binary) !== false) {
                        $mimeType = $this->partMimeType($part);
                        $generatedName = $filename !== ''
                            ? imap_ticket_ingest_decode_header_text($filename)
                            : $this->generatedAttachmentName($mimeType, $contentId, count($attachments) + 1);
                        $attachments[] = [
                            'tmp_path' => $tmpPath,
                            'name' => $generatedName,
                            'mime' => $mimeType,
                            'size' => strlen($binary),
                            'content_id' => $contentId,
                            'disposition' => $disposition !== '' ? $disposition : 'attachment',
                            'is_inline' => $disposition === 'inline',
                        ];
                    }
                }
            }
        }

        if (!empty($part->parts) && is_array($part->parts)) {
            foreach ($part->parts as $index => $childPart) {
                if (!$childPart instanceof \stdClass) {
                    continue;
                }
                $childNumber = $prefix === '' ? (string) ($index + 1) : ($prefix . '.' . ($index + 1));
                $this->collectAttachmentParts($imap, $uid, $childPart, $childNumber, $attachments);
            }
        }
    }

    private function partParameters(\stdClass $part): array
    {
        $params = [];
        foreach (['parameters', 'dparameters'] as $property) {
            if (empty($part->{$property}) || !is_array($part->{$property})) {
                continue;
            }
            foreach ($part->{$property} as $param) {
                if (!$param instanceof \stdClass) {
                    continue;
                }
                $attribute = strtolower(trim((string) ($param->attribute ?? '')));
                $value = trim((string) ($param->value ?? ''));
                if ($attribute !== '' && $value !== '') {
                    $params[$attribute] = $value;
                }
            }
        }
        return $params;
    }

    private function partMimeType(\stdClass $part): string
    {
        $map = [
            0 => 'text',
            1 => 'multipart',
            2 => 'message',
            3 => 'application',
            4 => 'audio',
            5 => 'image',
            6 => 'video',
            7 => 'application',
        ];
        $type = $map[(int) ($part->type ?? 7)] ?? 'application';
        $subtype = strtolower(trim((string) ($part->subtype ?? 'octet-stream')));
        if ($subtype === '') {
            $subtype = 'octet-stream';
        }
        return $type . '/' . $subtype;
    }

    private function generatedAttachmentName(string $mimeType, string $contentId, int $index): string
    {
        $extension = match (strtolower(trim($mimeType))) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/zip' => 'zip',
            default => 'bin',
        };
        $base = $contentId !== '' ? preg_replace('/[^A-Za-z0-9._-]+/', '_', $contentId) : ('adjunto_' . $index);
        $base = trim((string) $base, '._-');
        if ($base === '') {
            $base = 'adjunto_' . $index;
        }
        return $base . '.' . $extension;
    }
}
