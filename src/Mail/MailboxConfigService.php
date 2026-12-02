<?php
declare(strict_types=1);

namespace App\Mail;

use PDO;

final class MailboxConfigService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function ensureSchema(): void
    {
        MailboxSchema::ensure($this->pdo);
    }

    public function ensureDefaultMailboxFromLegacySettings(): ?array
    {
        $this->ensureSchema();
        $settings = $this->loadLegacyImapSettings();
        if (!($settings['enabled'] ?? false) || trim((string) ($settings['host'] ?? '')) === '' || trim((string) ($settings['username'] ?? '')) === '') {
            return null;
        }

        $mailbox = $this->findBySlug(0, 'legacy-default');
        $passwordEnc = app_secret_encrypt_string((string) ($settings['password'] ?? ''));

        if ($mailbox !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE mailboxes
                SET name = :name,
                    channel_type = :channel_type,
                    is_active = 1,
                    imap_host = :imap_host,
                    imap_port = :imap_port,
                    imap_encryption = :imap_encryption,
                    imap_username = :imap_username,
                    imap_password_enc = :imap_password_enc,
                    imap_mailbox = :imap_mailbox,
                    imap_validate_cert = :imap_validate_cert,
                    mark_seen = :mark_seen,
                    max_per_run = :max_per_run,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':name' => 'Buzón operativo',
                ':channel_type' => 'general',
                ':imap_host' => (string) $settings['host'],
                ':imap_port' => (int) $settings['port'],
                ':imap_encryption' => (string) $settings['encryption'],
                ':imap_username' => (string) $settings['username'],
                ':imap_password_enc' => $passwordEnc,
                ':imap_mailbox' => (string) $settings['mailbox'],
                ':imap_validate_cert' => !empty($settings['validate_cert']) ? 1 : 0,
                ':mark_seen' => !empty($settings['mark_seen']) ? 1 : 0,
                ':max_per_run' => (int) $settings['max_per_run'],
                ':id' => (int) $mailbox['id'],
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO mailboxes (
                    group_id, name, slug, channel_type, is_active, imap_host, imap_port, imap_encryption,
                    imap_username, imap_password_enc, imap_mailbox, imap_validate_cert,
                    sync_start_mode, sync_start_days, mark_seen, max_per_run,
                    last_uid, created_at, updated_at
                ) VALUES (
                    0, :name, :slug, :channel_type, 1, :imap_host, :imap_port, :imap_encryption,
                    :imap_username, :imap_password_enc, :imap_mailbox, :imap_validate_cert,
                    'now', 30, :mark_seen, :max_per_run,
                    0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':name' => 'Buzón operativo',
                ':slug' => 'legacy-default',
                ':channel_type' => 'general',
                ':imap_host' => (string) $settings['host'],
                ':imap_port' => (int) $settings['port'],
                ':imap_encryption' => (string) $settings['encryption'],
                ':imap_username' => (string) $settings['username'],
                ':imap_password_enc' => $passwordEnc,
                ':imap_mailbox' => (string) $settings['mailbox'],
                ':imap_validate_cert' => !empty($settings['validate_cert']) ? 1 : 0,
                ':mark_seen' => !empty($settings['mark_seen']) ? 1 : 0,
                ':max_per_run' => (int) $settings['max_per_run'],
            ]);
        }

        return $this->findBySlug(0, 'legacy-default');
    }

    public function listActive(): array
    {
        $this->ensureSchema();
        $stmt = $this->pdo->query("SELECT * FROM mailboxes WHERE is_active = 1 ORDER BY id ASC");
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        return array_map(fn(array $row): array => $this->hydrateMailbox($row), $rows);
    }

    public function find(int $mailboxId): ?array
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare("SELECT * FROM mailboxes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $mailboxId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateMailbox($row) : null;
    }

    public function touchSyncState(int $mailboxId, int $lastUid, ?string $error = null): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE mailboxes
            SET last_uid = :last_uid,
                last_sync_at = CURRENT_TIMESTAMP,
                last_error = :last_error,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':last_uid' => max(0, $lastUid),
            ':last_error' => $error,
            ':id' => $mailboxId,
        ]);
    }

    private function findBySlug(int $groupId, string $slug): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM mailboxes WHERE group_id = :group_id AND slug = :slug LIMIT 1");
        $stmt->execute([':group_id' => $groupId, ':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateMailbox($row) : null;
    }

    private function loadLegacyImapSettings(): array
    {
        require_once __DIR__ . '/imap_ticket_ingest.php';
        return imap_ticket_ingest_load_settings($this->pdo);
    }

    private function hydrateMailbox(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'group_id' => (int) ($row['group_id'] ?? 0),
            'name' => trim((string) ($row['name'] ?? '')),
            'slug' => trim((string) ($row['slug'] ?? '')),
            'channel_type' => trim((string) ($row['channel_type'] ?? 'general')),
            'is_active' => (int) ($row['is_active'] ?? 0) === 1,
            'imap_host' => trim((string) ($row['imap_host'] ?? '')),
            'imap_port' => max(1, (int) ($row['imap_port'] ?? 993)),
            'imap_encryption' => strtolower(trim((string) ($row['imap_encryption'] ?? 'ssl'))),
            'imap_username' => trim((string) ($row['imap_username'] ?? '')),
            'imap_password' => app_secret_decrypt_string((string) ($row['imap_password_enc'] ?? '')),
            'imap_mailbox' => trim((string) ($row['imap_mailbox'] ?? 'INBOX')),
            'imap_validate_cert' => (int) ($row['imap_validate_cert'] ?? 1) === 1,
            'sync_start_mode' => trim((string) ($row['sync_start_mode'] ?? 'now')),
            'sync_start_days' => max(1, (int) ($row['sync_start_days'] ?? 30)),
            'mark_seen' => (int) ($row['mark_seen'] ?? 1) === 1,
            'max_per_run' => max(1, min(200, (int) ($row['max_per_run'] ?? 25))),
            'last_uid' => max(0, (int) ($row['last_uid'] ?? 0)),
            'last_sync_at' => (string) ($row['last_sync_at'] ?? ''),
            'last_error' => (string) ($row['last_error'] ?? ''),
        ];
    }
}
