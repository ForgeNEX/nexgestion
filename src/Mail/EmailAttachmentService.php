<?php
declare(strict_types=1);

namespace App\Mail;

use App\Storage\StorageManager;
use PDO;
use Throwable;

final class EmailAttachmentService
{
    private const MAX_ATTACHMENT_SIZE = 15728640; // 15 MB
    private const MAX_ATTACHMENTS_PER_MESSAGE = 12;
    /** @var array<string, bool> */
    private const BLOCKED_EXTENSIONS = [
        'exe' => true,
        'msi' => true,
        'bat' => true,
        'cmd' => true,
        'com' => true,
        'scr' => true,
        'pif' => true,
        'ps1' => true,
        'psm1' => true,
        'psd1' => true,
        'vbs' => true,
        'vbe' => true,
        'js' => true,
        'jse' => true,
        'jar' => true,
        'reg' => true,
        'dll' => true,
        'apk' => true,
    ];

    public function __construct(
        private PDO $pdo,
        private ?string $projectRoot = null
    ) {
        $this->projectRoot ??= dirname(__DIR__, 2);
    }

    public function ensureSchema(): void
    {
        MailboxSchema::ensure($this->pdo);
    }

    public function storeForMessage(
        int $groupId,
        int $mailboxId,
        int $threadId,
        int $messageId,
        array $attachments,
        string $source = 'system',
        int $actorUserId = 0
    ): array {
        $this->ensureSchema();
        if ($messageId <= 0 || $threadId <= 0 || $attachments === []) {
            return ['stored' => [], 'skipped' => []];
        }

        $stored = [];
        $skipped = [];
        $count = 0;
        foreach ($attachments as $index => $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            if ($count >= self::MAX_ATTACHMENTS_PER_MESSAGE) {
                $skipped[] = ['index' => $index, 'reason' => 'max_attachments_per_message'];
                continue;
            }
            $result = $this->storeSingleAttachment($groupId, $mailboxId, $threadId, $messageId, $attachment, $source, $actorUserId);
            if (!empty($result['ok'])) {
                $stored[] = $result['attachment'];
                $count++;
                continue;
            }
            $skipped[] = [
                'index' => $index,
                'reason' => (string) ($result['reason'] ?? 'store_failed'),
                'name' => trim((string) ($attachment['name'] ?? '')),
            ];
        }

        return ['stored' => $stored, 'skipped' => $skipped];
    }

    public function listByMessageIds(array $messageIds): array
    {
        $this->ensureSchema();
        $messageIds = array_values(array_unique(array_filter(array_map(static fn($id): int => max(0, (int) $id), $messageIds))));
        if ($messageIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM email_attachments
            WHERE message_id IN ({$placeholders})
            ORDER BY id ASC
        ");
        $stmt->execute($messageIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $grouped = [];
        foreach ($messageIds as $messageId) {
            $grouped[$messageId] = [];
        }
        foreach ($rows as $row) {
            $messageId = max(0, (int) ($row['message_id'] ?? 0));
            if ($messageId <= 0) {
                continue;
            }
            if (!isset($grouped[$messageId])) {
                $grouped[$messageId] = [];
            }
            $grouped[$messageId][] = $this->hydrateRow($row);
        }
        return $grouped;
    }

    public function findById(int $attachmentId): ?array
    {
        $this->ensureSchema();
        if ($attachmentId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM email_attachments WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $attachmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateRow($row) : null;
    }

    public function resolveRead(array $attachment): array
    {
        $path = trim((string) ($attachment['storage_path'] ?? ''));
        if ($path === '') {
            return ['mode' => 'path', 'path' => ''];
        }
        $manager = new StorageManager($this->pdo, (string) $this->projectRoot);
        return $manager->driver()->resolveRead($path, 300);
    }

    public function loadContent(array $attachment, int $maxBytes = 2097152): ?string
    {
        $size = max(0, (int) ($attachment['size_bytes'] ?? 0));
        if ($size <= 0 || $size > $maxBytes) {
            return null;
        }
        $resolved = $this->resolveRead($attachment);
        $path = trim((string) ($resolved['path'] ?? ''));
        if (($resolved['mode'] ?? '') !== 'path' || $path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $content = file_get_contents($path);
        return is_string($content) ? $content : null;
    }

    private function storeSingleAttachment(
        int $groupId,
        int $mailboxId,
        int $threadId,
        int $messageId,
        array $attachment,
        string $source,
        int $actorUserId
    ): array {
        $tmpPath = trim((string) ($attachment['tmp_path'] ?? ''));
        $originalPath = trim((string) ($attachment['path'] ?? ''));
        $workingPath = '';
        $tempCopy = null;
        $deleteWorkingPath = false;

        try {
            if ($tmpPath !== '' && is_file($tmpPath)) {
                $workingPath = $tmpPath;
                $deleteWorkingPath = true;
            } elseif ($originalPath !== '') {
                $resolvedOriginalPath = $this->resolveExistingPath($originalPath);
                if ($resolvedOriginalPath === null) {
                    return ['ok' => false, 'reason' => 'missing_source_file'];
                }
                $tempCopy = tempnam(sys_get_temp_dir(), 'mailatt_');
                if (!is_string($tempCopy) || $tempCopy === '' || !@copy($resolvedOriginalPath, $tempCopy)) {
                    return ['ok' => false, 'reason' => 'copy_source_failed'];
                }
                $workingPath = $tempCopy;
                $deleteWorkingPath = true;
            } else {
                return ['ok' => false, 'reason' => 'missing_source_file'];
            }

            $size = max(0, (int) ($attachment['size'] ?? filesize($workingPath) ?: 0));
            if ($size <= 0 || $size > self::MAX_ATTACHMENT_SIZE) {
                return ['ok' => false, 'reason' => 'invalid_size'];
            }

            $originalName = trim((string) ($attachment['name'] ?? basename($originalPath !== '' ? $originalPath : $workingPath)));
            if ($originalName === '') {
                $originalName = 'adjunto.bin';
            }
            $safeOriginalName = $this->sanitizeFileName($originalName);
            $extension = strtolower(pathinfo($safeOriginalName, PATHINFO_EXTENSION));
            if ($extension !== '' && isset(self::BLOCKED_EXTENSIONS[$extension])) {
                return ['ok' => false, 'reason' => 'blocked_extension'];
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detectedMime = strtolower(trim((string) $finfo->file($workingPath)));
            $mimeType = trim((string) ($attachment['mime'] ?? '')) !== ''
                ? strtolower(trim((string) $attachment['mime']))
                : ($detectedMime !== '' ? $detectedMime : 'application/octet-stream');

            $contentId = trim((string) ($attachment['content_id'] ?? ''));
            $contentId = trim($contentId, '<> ');
            $disposition = strtolower(trim((string) ($attachment['disposition'] ?? 'attachment')));
            if (!in_array($disposition, ['attachment', 'inline'], true)) {
                $disposition = 'attachment';
            }
            $isInline = !empty($attachment['is_inline']) || $disposition === 'inline';

            $storedNameBase = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($safeOriginalName, PATHINFO_FILENAME));
            $storedNameBase = trim((string) $storedNameBase, '._-');
            if ($storedNameBase === '') {
                $storedNameBase = 'mail_attachment';
            }
            $storedExtension = $extension !== '' ? $extension : $this->extensionFromMime($mimeType);
            if ($storedExtension === '') {
                $storedExtension = 'bin';
            }
            $storedName = $storedNameBase . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $storedExtension;
            $relativePath = 'uploads/mail_attachments/' . date('Y') . '/' . date('m') . '/m' . $messageId . '/' . $storedName;
            $checksum = hash_file('sha256', $workingPath) ?: '';

            $manager = new StorageManager($this->pdo, (string) $this->projectRoot);
            $stored = $manager->driver()->storeUploadedFile($workingPath, $relativePath, false);
            if (!$stored) {
                return ['ok' => false, 'reason' => 'storage_write_failed'];
            }
            $workingPath = '';

            $stmt = $this->pdo->prepare("
                INSERT INTO email_attachments (
                    group_id, mailbox_id, thread_id, message_id, source, actor_user_id,
                    original_name, stored_name, mime_type, size_bytes, storage_path,
                    checksum_sha256, content_id, disposition, is_inline, created_at
                ) VALUES (
                    :group_id, :mailbox_id, :thread_id, :message_id, :source, :actor_user_id,
                    :original_name, :stored_name, :mime_type, :size_bytes, :storage_path,
                    :checksum_sha256, :content_id, :disposition, :is_inline, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':group_id' => max(0, $groupId),
                ':mailbox_id' => $mailboxId > 0 ? $mailboxId : null,
                ':thread_id' => $threadId,
                ':message_id' => $messageId,
                ':source' => mb_substr(trim($source) !== '' ? trim($source) : 'system', 0, 30, 'UTF-8'),
                ':actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                ':original_name' => mb_substr($safeOriginalName, 0, 255, 'UTF-8'),
                ':stored_name' => mb_substr($storedName, 0, 255, 'UTF-8'),
                ':mime_type' => mb_substr($mimeType !== '' ? $mimeType : 'application/octet-stream', 0, 191, 'UTF-8'),
                ':size_bytes' => $size,
                ':storage_path' => $relativePath,
                ':checksum_sha256' => $checksum !== '' ? $checksum : null,
                ':content_id' => $contentId !== '' ? mb_substr($contentId, 0, 191, 'UTF-8') : null,
                ':disposition' => $disposition,
                ':is_inline' => $isInline ? 1 : 0,
            ]);
            $attachmentId = (int) $this->pdo->lastInsertId();

            return [
                'ok' => true,
                'attachment' => $this->findById($attachmentId),
            ];
        } catch (Throwable) {
            return ['ok' => false, 'reason' => 'exception'];
        } finally {
            if ($deleteWorkingPath && $workingPath !== '' && is_file($workingPath)) {
                @unlink($workingPath);
            }
            if ($tempCopy !== null && is_file($tempCopy)) {
                @unlink($tempCopy);
            }
        }
    }

    private function hydrateRow(array $row): array
    {
        $attachmentId = (int) ($row['id'] ?? 0);
        return [
            'id' => $attachmentId,
            'group_id' => (int) ($row['group_id'] ?? 0),
            'mailbox_id' => (int) ($row['mailbox_id'] ?? 0),
            'thread_id' => (int) ($row['thread_id'] ?? 0),
            'message_id' => (int) ($row['message_id'] ?? 0),
            'source' => trim((string) ($row['source'] ?? 'system')),
            'actor_user_id' => (int) ($row['actor_user_id'] ?? 0),
            'original_name' => trim((string) ($row['original_name'] ?? '')),
            'stored_name' => trim((string) ($row['stored_name'] ?? '')),
            'mime_type' => trim((string) ($row['mime_type'] ?? 'application/octet-stream')),
            'size_bytes' => (int) ($row['size_bytes'] ?? 0),
            'storage_path' => trim((string) ($row['storage_path'] ?? '')),
            'checksum_sha256' => trim((string) ($row['checksum_sha256'] ?? '')),
            'content_id' => trim((string) ($row['content_id'] ?? '')),
            'disposition' => trim((string) ($row['disposition'] ?? 'attachment')),
            'is_inline' => (int) ($row['is_inline'] ?? 0) === 1,
            'created_at' => trim((string) ($row['created_at'] ?? '')),
            '_download_url' => '/actions/mail/download_attachment.php?id=' . $attachmentId,
        ];
    }

    private function sanitizeFileName(string $value): string
    {
        $value = str_replace(["\r", "\n", "\t"], ' ', trim($value));
        $value = preg_replace('/[\\\\\\/:"*?<>|]+/', '_', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        $value = trim($value, ' .');
        return $value !== '' ? $value : 'adjunto.bin';
    }

    private function extensionFromMime(string $mimeType): string
    {
        return match (strtolower(trim($mimeType))) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/zip' => 'zip',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/msword' => 'doc',
            'application/vnd.ms-excel' => 'xls',
            default => '',
        };
    }

    private function resolveExistingPath(string $path): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
        $relative = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        $candidate = rtrim((string) $this->projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $relative;
        if (is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }
        return null;
    }
}
