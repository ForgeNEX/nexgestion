<?php
declare(strict_types=1);

namespace App\Mail;

use PDO;

final class MailboxSchema
{
    public static function ensure(PDO $pdo): void
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            self::ensureSqlite($pdo);
            return;
        }
        self::ensureMysql($pdo);
    }

    private static function ensureSqlite(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mailboxes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL DEFAULT 0,
                name TEXT NOT NULL,
                slug TEXT NOT NULL,
                channel_type TEXT NOT NULL DEFAULT 'general',
                is_active INTEGER NOT NULL DEFAULT 1,
                imap_host TEXT NOT NULL DEFAULT '',
                imap_port INTEGER NOT NULL DEFAULT 993,
                imap_encryption TEXT NOT NULL DEFAULT 'ssl',
                imap_username TEXT NOT NULL DEFAULT '',
                imap_password_enc TEXT NOT NULL DEFAULT '',
                imap_mailbox TEXT NOT NULL DEFAULT 'INBOX',
                imap_validate_cert INTEGER NOT NULL DEFAULT 1,
                sync_start_mode TEXT NOT NULL DEFAULT 'now',
                sync_start_days INTEGER NOT NULL DEFAULT 30,
                mark_seen INTEGER NOT NULL DEFAULT 1,
                max_per_run INTEGER NOT NULL DEFAULT 25,
                last_uid INTEGER NOT NULL DEFAULT 0,
                last_sync_at TEXT NULL,
                last_error TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(group_id, slug)
            );
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_threads (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL DEFAULT 0,
                mailbox_id INTEGER NOT NULL,
                subject TEXT NOT NULL DEFAULT '',
                subject_normalized TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'open',
                direction_summary TEXT NOT NULL DEFAULT 'inbound',
                assigned_user_id INTEGER NULL,
                needs_reply INTEGER NOT NULL DEFAULT 1,
                last_message_at TEXT NULL,
                first_message_at TEXT NULL,
                primary_entity_type TEXT NULL,
                primary_entity_id INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_threads_mailbox_last ON email_threads(mailbox_id, last_message_at);");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL DEFAULT 0,
                mailbox_id INTEGER NULL,
                thread_id INTEGER NOT NULL,
                direction TEXT NOT NULL,
                source TEXT NOT NULL DEFAULT 'system',
                message_id TEXT NOT NULL,
                in_reply_to TEXT NULL,
                references_raw TEXT NULL,
                imap_uid INTEGER NULL,
                from_email TEXT NOT NULL DEFAULT '',
                from_name TEXT NOT NULL DEFAULT '',
                to_json TEXT NULL,
                cc_json TEXT NULL,
                bcc_json TEXT NULL,
                subject TEXT NOT NULL DEFAULT '',
                text_body TEXT NOT NULL DEFAULT '',
                html_body TEXT NULL,
                headers_json TEXT NULL,
                received_at TEXT NULL,
                sent_at TEXT NULL,
                actor_user_id INTEGER NULL,
                outbound_log_id INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(message_id),
                UNIQUE(mailbox_id, imap_uid)
            );
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_messages_thread_created ON email_messages(thread_id, created_at);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_messages_reply ON email_messages(in_reply_to);");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL DEFAULT 0,
                mailbox_id INTEGER NULL,
                thread_id INTEGER NOT NULL,
                message_id INTEGER NOT NULL,
                source TEXT NOT NULL DEFAULT 'system',
                actor_user_id INTEGER NULL,
                original_name TEXT NOT NULL DEFAULT '',
                stored_name TEXT NOT NULL DEFAULT '',
                mime_type TEXT NOT NULL DEFAULT 'application/octet-stream',
                size_bytes INTEGER NOT NULL DEFAULT 0,
                storage_path TEXT NOT NULL,
                checksum_sha256 TEXT NULL,
                content_id TEXT NULL,
                disposition TEXT NOT NULL DEFAULT 'attachment',
                is_inline INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_attachments_message ON email_attachments(message_id, id);");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_entity_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL DEFAULT 0,
                thread_id INTEGER NOT NULL,
                message_id INTEGER NULL,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NOT NULL,
                is_primary INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_entity_links_entity ON email_entity_links(entity_type, entity_id);");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_sync_runs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL DEFAULT 0,
                mailbox_id INTEGER NOT NULL,
                mode TEXT NOT NULL DEFAULT 'incremental',
                status TEXT NOT NULL DEFAULT 'ok',
                processed_count INTEGER NOT NULL DEFAULT 0,
                created_threads INTEGER NOT NULL DEFAULT 0,
                created_messages INTEGER NOT NULL DEFAULT 0,
                skipped_count INTEGER NOT NULL DEFAULT 0,
                last_uid_before INTEGER NOT NULL DEFAULT 0,
                last_uid_after INTEGER NOT NULL DEFAULT 0,
                error_text TEXT NULL,
                started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                finished_at TEXT NULL
            );
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_sync_runs_mailbox_started ON email_sync_runs(mailbox_id, started_at);");
    }

    private static function ensureMysql(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mailboxes (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                name VARCHAR(191) NOT NULL,
                slug VARCHAR(191) NOT NULL,
                channel_type VARCHAR(50) NOT NULL DEFAULT 'general',
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                imap_host VARCHAR(191) NOT NULL DEFAULT '',
                imap_port INT UNSIGNED NOT NULL DEFAULT 993,
                imap_encryption VARCHAR(20) NOT NULL DEFAULT 'ssl',
                imap_username VARCHAR(191) NOT NULL DEFAULT '',
                imap_password_enc TEXT NOT NULL,
                imap_mailbox VARCHAR(191) NOT NULL DEFAULT 'INBOX',
                imap_validate_cert TINYINT(1) NOT NULL DEFAULT 1,
                sync_start_mode VARCHAR(20) NOT NULL DEFAULT 'now',
                sync_start_days INT UNSIGNED NOT NULL DEFAULT 30,
                mark_seen TINYINT(1) NOT NULL DEFAULT 1,
                max_per_run INT UNSIGNED NOT NULL DEFAULT 25,
                last_uid BIGINT UNSIGNED NOT NULL DEFAULT 0,
                last_sync_at DATETIME NULL,
                last_error TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_mailboxes_group_slug (group_id, slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_threads (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                mailbox_id BIGINT UNSIGNED NOT NULL,
                subject VARCHAR(255) NOT NULL DEFAULT '',
                subject_normalized VARCHAR(255) NOT NULL DEFAULT '',
                status VARCHAR(30) NOT NULL DEFAULT 'open',
                direction_summary VARCHAR(20) NOT NULL DEFAULT 'inbound',
                assigned_user_id BIGINT UNSIGNED NULL,
                needs_reply TINYINT(1) NOT NULL DEFAULT 1,
                last_message_at DATETIME NULL,
                first_message_at DATETIME NULL,
                primary_entity_type VARCHAR(50) NULL,
                primary_entity_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_email_threads_mailbox_last (mailbox_id, last_message_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_messages (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                mailbox_id BIGINT UNSIGNED NULL,
                thread_id BIGINT UNSIGNED NOT NULL,
                direction VARCHAR(20) NOT NULL,
                source VARCHAR(30) NOT NULL DEFAULT 'system',
                message_id VARCHAR(255) NOT NULL,
                in_reply_to VARCHAR(255) NULL,
                references_raw TEXT NULL,
                imap_uid BIGINT UNSIGNED NULL,
                from_email VARCHAR(191) NOT NULL DEFAULT '',
                from_name VARCHAR(191) NOT NULL DEFAULT '',
                to_json LONGTEXT NULL,
                cc_json LONGTEXT NULL,
                bcc_json LONGTEXT NULL,
                subject VARCHAR(255) NOT NULL DEFAULT '',
                text_body MEDIUMTEXT NOT NULL,
                html_body MEDIUMTEXT NULL,
                headers_json LONGTEXT NULL,
                received_at DATETIME NULL,
                sent_at DATETIME NULL,
                actor_user_id BIGINT UNSIGNED NULL,
                outbound_log_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_email_messages_message_id (message_id),
                UNIQUE KEY uq_email_messages_mailbox_uid (mailbox_id, imap_uid),
                KEY idx_email_messages_thread_created (thread_id, created_at),
                KEY idx_email_messages_reply (in_reply_to)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_attachments (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                mailbox_id BIGINT UNSIGNED NULL,
                thread_id BIGINT UNSIGNED NOT NULL,
                message_id BIGINT UNSIGNED NOT NULL,
                source VARCHAR(30) NOT NULL DEFAULT 'system',
                actor_user_id BIGINT UNSIGNED NULL,
                original_name VARCHAR(255) NOT NULL DEFAULT '',
                stored_name VARCHAR(255) NOT NULL DEFAULT '',
                mime_type VARCHAR(191) NOT NULL DEFAULT 'application/octet-stream',
                size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
                storage_path VARCHAR(500) NOT NULL,
                checksum_sha256 CHAR(64) NULL,
                content_id VARCHAR(191) NULL,
                disposition VARCHAR(30) NOT NULL DEFAULT 'attachment',
                is_inline TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_email_attachments_message (message_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_entity_links (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                thread_id BIGINT UNSIGNED NOT NULL,
                message_id BIGINT UNSIGNED NULL,
                entity_type VARCHAR(50) NOT NULL,
                entity_id BIGINT UNSIGNED NOT NULL,
                is_primary TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_email_entity_links_entity (entity_type, entity_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_sync_runs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                mailbox_id BIGINT UNSIGNED NOT NULL,
                mode VARCHAR(20) NOT NULL DEFAULT 'incremental',
                status VARCHAR(20) NOT NULL DEFAULT 'ok',
                processed_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_threads INT UNSIGNED NOT NULL DEFAULT 0,
                created_messages INT UNSIGNED NOT NULL DEFAULT 0,
                skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
                last_uid_before BIGINT UNSIGNED NOT NULL DEFAULT 0,
                last_uid_after BIGINT UNSIGNED NOT NULL DEFAULT 0,
                error_text TEXT NULL,
                started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                finished_at DATETIME NULL,
                KEY idx_email_sync_runs_mailbox_started (mailbox_id, started_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    }
}
