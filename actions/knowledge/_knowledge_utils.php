<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

use App\Storage\StorageManager;

function knowledge_table_exists(PDO $pdo, string $table): bool
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $stmt->execute([':name' => $table]);
        return (bool) $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = :name
    ");
    $stmt->execute([':name' => $table]);
    return ((int) $stmt->fetchColumn()) > 0;
}

function knowledge_slugify(string $value): string
{
    $value = trim(mb_strtolower($value, 'UTF-8'));
    $value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';
    $value = trim($value, '-');
    return $value !== '' ? $value : 'item';
}

function knowledge_bootstrap_schema(PDO $pdo): void
{
    static $bootstrapped = false;
    if ($bootstrapped) {
        return;
    }

    $webSchemaBootstrapEnabled = filter_var(
        (string) (function_exists('app_env') ? app_env('WEB_SCHEMA_BOOTSTRAP', 'false') : 'false'),
        FILTER_VALIDATE_BOOL
    );
    if (PHP_SAPI !== 'cli' && defined('CRM_INSTALLED') && CRM_INSTALLED && !$webSchemaBootstrapEnabled) {
        $bootstrapped = true;
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_books (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                description TEXT NULL,
                status TEXT NOT NULL DEFAULT 'draft',
                visibility TEXT NOT NULL DEFAULT 'internal',
                owner_user_id INTEGER NOT NULL DEFAULT 0,
                created_by_user_id INTEGER NOT NULL DEFAULT 0,
                updated_by_user_id INTEGER NOT NULL DEFAULT 0,
                published_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_articles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                book_id INTEGER NOT NULL,
                slug TEXT NOT NULL,
                title TEXT NOT NULL,
                summary TEXT NULL,
                status TEXT NOT NULL DEFAULT 'draft',
                visibility TEXT NOT NULL DEFAULT 'internal',
                sort_order INTEGER NOT NULL DEFAULT 10,
                owner_user_id INTEGER NOT NULL DEFAULT 0,
                created_by_user_id INTEGER NOT NULL DEFAULT 0,
                updated_by_user_id INTEGER NOT NULL DEFAULT 0,
                published_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(book_id, slug)
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                book_id INTEGER NOT NULL,
                article_id INTEGER NOT NULL,
                slug TEXT NOT NULL,
                title TEXT NOT NULL,
                summary TEXT NULL,
                status TEXT NOT NULL DEFAULT 'draft',
                visibility TEXT NOT NULL DEFAULT 'internal',
                sort_order INTEGER NOT NULL DEFAULT 10,
                content_html TEXT NULL,
                content_json TEXT NULL,
                content_text TEXT NULL,
                page_type TEXT NOT NULL DEFAULT 'general',
                review_due_at TEXT NULL,
                expires_at TEXT NULL,
                owner_user_id INTEGER NOT NULL DEFAULT 0,
                created_by_user_id INTEGER NOT NULL DEFAULT 0,
                updated_by_user_id INTEGER NOT NULL DEFAULT 0,
                published_at TEXT NULL,
                published_revision_id INTEGER NULL,
                published_by_user_id INTEGER NOT NULL DEFAULT 0,
                publication_note TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(article_id, slug)
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_page_steps (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                body TEXT NULL,
                sort_order INTEGER NOT NULL DEFAULT 10,
                is_required INTEGER NOT NULL DEFAULT 0,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_tags (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                color TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_tag_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tag_id INTEGER NOT NULL,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_book_members (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                book_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                role TEXT NOT NULL DEFAULT 'viewer',
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(book_id, user_id)
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_article_members (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                article_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                role TEXT NOT NULL DEFAULT 'viewer',
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(article_id, user_id)
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_page_revisions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL,
                revision_no INTEGER NOT NULL,
                title TEXT NOT NULL,
                summary TEXT NULL,
                content_html TEXT NULL,
                content_json TEXT NULL,
                content_text TEXT NULL,
                saved_by_user_id INTEGER NOT NULL DEFAULT 0,
                saved_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_page_attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL,
                storage_path TEXT NOT NULL,
                original_name TEXT NOT NULL,
                mime_type TEXT NULL,
                size_bytes INTEGER NOT NULL DEFAULT 0,
                uploaded_by_user_id INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_activity (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NOT NULL,
                event_type TEXT NOT NULL,
                actor_type TEXT NOT NULL DEFAULT 'user',
                actor_id INTEGER NOT NULL DEFAULT 0,
                payload_json TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_portal_access (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                book_id INTEGER NOT NULL,
                article_id INTEGER NULL,
                granted_by_user_id INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_books (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(191) NOT NULL,
                title VARCHAR(191) NOT NULL,
                description TEXT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'draft',
                visibility VARCHAR(32) NOT NULL DEFAULT 'internal',
                owner_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                created_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                updated_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                published_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_knowledge_books_slug (slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_articles (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                book_id INT UNSIGNED NOT NULL,
                slug VARCHAR(191) NOT NULL,
                title VARCHAR(191) NOT NULL,
                summary TEXT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'draft',
                visibility VARCHAR(32) NOT NULL DEFAULT 'internal',
                sort_order INT NOT NULL DEFAULT 10,
                owner_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                created_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                updated_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                published_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_knowledge_articles_book_slug (book_id, slug),
                KEY idx_knowledge_articles_book (book_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_pages (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                book_id INT UNSIGNED NOT NULL,
                article_id INT UNSIGNED NOT NULL,
                slug VARCHAR(191) NOT NULL,
                title VARCHAR(191) NOT NULL,
                summary TEXT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'draft',
                visibility VARCHAR(32) NOT NULL DEFAULT 'internal',
                sort_order INT NOT NULL DEFAULT 10,
                content_html MEDIUMTEXT NULL,
                content_json MEDIUMTEXT NULL,
                content_text MEDIUMTEXT NULL,
                page_type VARCHAR(32) NOT NULL DEFAULT 'general',
                review_due_at DATE NULL,
                expires_at DATE NULL,
                owner_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                created_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                updated_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                published_at DATETIME NULL,
                published_revision_id INT UNSIGNED NULL,
                published_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                publication_note TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_knowledge_pages_article_slug (article_id, slug),
                KEY idx_knowledge_pages_article (article_id),
                KEY idx_knowledge_pages_book (book_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_page_steps (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                page_id INT UNSIGNED NOT NULL,
                title VARCHAR(191) NOT NULL,
                body TEXT NULL,
                sort_order INT NOT NULL DEFAULT 10,
                is_required TINYINT(1) NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_knowledge_page_steps_page (page_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_tags (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(191) NOT NULL,
                name VARCHAR(191) NOT NULL,
                color VARCHAR(32) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_knowledge_tags_slug (slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_tag_links (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                tag_id INT UNSIGNED NOT NULL,
                entity_type VARCHAR(32) NOT NULL,
                entity_id INT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_knowledge_tag_links_tag (tag_id),
                KEY idx_knowledge_tag_links_entity (entity_type, entity_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_book_members (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                book_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                role VARCHAR(32) NOT NULL DEFAULT 'viewer',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_knowledge_book_members (book_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_article_members (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                article_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                role VARCHAR(32) NOT NULL DEFAULT 'viewer',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_knowledge_article_members (article_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_page_revisions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                page_id INT UNSIGNED NOT NULL,
                revision_no INT NOT NULL,
                title VARCHAR(191) NOT NULL,
                summary TEXT NULL,
                content_html MEDIUMTEXT NULL,
                content_json MEDIUMTEXT NULL,
                content_text MEDIUMTEXT NULL,
                saved_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                saved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_knowledge_page_revisions_page (page_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_page_attachments (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                page_id INT UNSIGNED NOT NULL,
                storage_path VARCHAR(255) NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                mime_type VARCHAR(191) NULL,
                size_bytes BIGINT NOT NULL DEFAULT 0,
                uploaded_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_knowledge_page_attachments_page (page_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_activity (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                entity_type VARCHAR(32) NOT NULL,
                entity_id INT UNSIGNED NOT NULL,
                event_type VARCHAR(64) NOT NULL,
                actor_type VARCHAR(32) NOT NULL DEFAULT 'user',
                actor_id INT UNSIGNED NOT NULL DEFAULT 0,
                payload_json MEDIUMTEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_knowledge_activity_entity (entity_type, entity_id),
                KEY idx_knowledge_activity_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_portal_access (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                client_id INT UNSIGNED NOT NULL,
                book_id INT UNSIGNED NOT NULL,
                article_id INT UNSIGNED NULL,
                granted_by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_knowledge_portal_access_client (client_id),
                KEY idx_knowledge_portal_access_book (book_id),
                KEY idx_knowledge_portal_access_article (article_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    knowledge_ensure_editorial_columns($pdo);
    knowledge_backfill_legacy_publications($pdo);
    $bootstrapped = true;
}

function knowledge_column_exists(PDO $pdo, string $table, string $column): bool
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?: '';
        $stmt = $pdo->query('PRAGMA table_info(' . $safeTable . ')');
        foreach ($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $row) {
            if ((string) ($row['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column
    ');
    $stmt->execute([':table' => $table, ':column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function knowledge_ensure_editorial_columns(PDO $pdo): void
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $columns = [
        'published_revision_id' => $driver === 'sqlite'
            ? 'ALTER TABLE knowledge_pages ADD COLUMN published_revision_id INTEGER NULL'
            : 'ALTER TABLE knowledge_pages ADD COLUMN published_revision_id INT UNSIGNED NULL AFTER published_at',
        'published_by_user_id' => $driver === 'sqlite'
            ? 'ALTER TABLE knowledge_pages ADD COLUMN published_by_user_id INTEGER NOT NULL DEFAULT 0'
            : 'ALTER TABLE knowledge_pages ADD COLUMN published_by_user_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER published_revision_id',
        'publication_note' => $driver === 'sqlite'
            ? 'ALTER TABLE knowledge_pages ADD COLUMN publication_note TEXT NULL'
            : 'ALTER TABLE knowledge_pages ADD COLUMN publication_note TEXT NULL AFTER published_by_user_id',
        'page_type' => $driver === 'sqlite'
            ? "ALTER TABLE knowledge_pages ADD COLUMN page_type TEXT NOT NULL DEFAULT 'general'"
            : "ALTER TABLE knowledge_pages ADD COLUMN page_type VARCHAR(32) NOT NULL DEFAULT 'general' AFTER content_text",
        'review_due_at' => $driver === 'sqlite'
            ? 'ALTER TABLE knowledge_pages ADD COLUMN review_due_at TEXT NULL'
            : 'ALTER TABLE knowledge_pages ADD COLUMN review_due_at DATE NULL AFTER page_type',
        'expires_at' => $driver === 'sqlite'
            ? 'ALTER TABLE knowledge_pages ADD COLUMN expires_at TEXT NULL'
            : 'ALTER TABLE knowledge_pages ADD COLUMN expires_at DATE NULL AFTER review_due_at',
    ];
    foreach ($columns as $name => $sql) {
        if (!knowledge_column_exists($pdo, 'knowledge_pages', $name)) {
            $pdo->exec($sql);
        }
    }
}

function knowledge_snapshot_page_revision(PDO $pdo, int $pageId, int $actorUserId): int
{
    $revisionStmt = $pdo->prepare('SELECT COALESCE(MAX(revision_no), 0) FROM knowledge_page_revisions WHERE page_id = :page_id');
    $revisionStmt->execute([':page_id' => $pageId]);
    $nextRevision = ((int) $revisionStmt->fetchColumn()) + 1;
    $pageStmt = $pdo->prepare('SELECT title, summary, content_html, content_json, content_text FROM knowledge_pages WHERE id = :id LIMIT 1');
    $pageStmt->execute([':id' => $pageId]);
    $page = $pageStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($page === null) {
        return 0;
    }
    $snapshot = $pdo->prepare('
        INSERT INTO knowledge_page_revisions (
            page_id, revision_no, title, summary, content_html, content_json, content_text, saved_by_user_id, saved_at
        ) VALUES (
            :page_id, :revision_no, :title, :summary, :content_html, :content_json, :content_text, :saved_by_user_id, CURRENT_TIMESTAMP
        )
    ');
    $snapshot->execute([
        ':page_id' => $pageId,
        ':revision_no' => $nextRevision,
        ':title' => (string) ($page['title'] ?? ''),
        ':summary' => $page['summary'] !== null ? (string) $page['summary'] : null,
        ':content_html' => $page['content_html'] !== null ? (string) $page['content_html'] : null,
        ':content_json' => $page['content_json'] !== null ? (string) $page['content_json'] : null,
        ':content_text' => $page['content_text'] !== null ? (string) $page['content_text'] : null,
        ':saved_by_user_id' => max(0, $actorUserId),
    ]);
    return (int) $pdo->lastInsertId();
}

function knowledge_backfill_legacy_publications(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT id, COALESCE(updated_by_user_id, created_by_user_id, 0) AS actor_id FROM knowledge_pages WHERE status = 'published' AND published_revision_id IS NULL");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($rows as $row) {
        $pageId = (int) ($row['id'] ?? 0);
        $revisionId = knowledge_snapshot_page_revision($pdo, $pageId, (int) ($row['actor_id'] ?? 0));
        if ($revisionId <= 0) {
            continue;
        }
        $update = $pdo->prepare('UPDATE knowledge_pages SET published_revision_id = :revision_id, published_by_user_id = :user_id WHERE id = :id');
        $update->execute([':revision_id' => $revisionId, ':user_id' => (int) ($row['actor_id'] ?? 0), ':id' => $pageId]);
    }
}

/** @return array<string,mixed> */
function knowledge_apply_published_revision(PDO $pdo, array $page): array
{
    $revisionId = (int) ($page['published_revision_id'] ?? 0);
    if ($revisionId <= 0) {
        return $page;
    }
    $stmt = $pdo->prepare('SELECT id, revision_no, title, summary, content_html, content_json, content_text, saved_at FROM knowledge_page_revisions WHERE id = :id AND page_id = :page_id LIMIT 1');
    $stmt->execute([':id' => $revisionId, ':page_id' => (int) ($page['id'] ?? 0)]);
    $revision = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($revision === null) {
        return $page;
    }
    foreach (['title', 'summary', 'content_html', 'content_json', 'content_text'] as $field) {
        $page[$field] = $revision[$field] ?? null;
    }
    $page['published_revision_no'] = (int) ($revision['revision_no'] ?? 0);
    $page['published_revision_saved_at'] = (string) ($revision['saved_at'] ?? '');
    return $page;
}

/** @return array{ok:bool,error:?string,revision_id?:int} */
function knowledge_publish_page(PDO $pdo, int $pageId, int $actorUserId, string $publicationNote = ''): array
{
    if ($pageId <= 0) {
        return ['ok' => false, 'error' => 'Página inválida.'];
    }

    $pageStmt = $pdo->prepare('SELECT id, book_id, article_id, visibility FROM knowledge_pages WHERE id = :id LIMIT 1');
    $pageStmt->execute([':id' => $pageId]);
    $page = $pageStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($page === null) {
        return ['ok' => false, 'error' => 'La página seleccionada no existe.'];
    }

    $publicationError = knowledge_validate_page_publication(
        $pdo,
        (int) ($page['book_id'] ?? 0),
        (int) ($page['article_id'] ?? 0),
        'published',
        (string) ($page['visibility'] ?? 'internal'),
    );
    if ($publicationError !== null) {
        return ['ok' => false, 'error' => $publicationError];
    }

    try {
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }
        $revisionId = knowledge_snapshot_page_revision($pdo, $pageId, $actorUserId);
        if ($revisionId <= 0) {
            throw new RuntimeException('No se pudo crear la revisión publicada.');
        }

        $update = $pdo->prepare('
            UPDATE knowledge_pages
            SET status = \'published\',
                published_revision_id = :revision_id,
                published_by_user_id = :published_by_user_id,
                publication_note = :publication_note,
                published_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':revision_id' => $revisionId,
            ':published_by_user_id' => max(0, $actorUserId),
            ':publication_note' => ($publicationNote = trim($publicationNote)) !== '' ? mb_substr($publicationNote, 0, 500, 'UTF-8') : null,
            ':id' => $pageId,
        ]);
        knowledge_append_activity($pdo, 'page', $pageId, 'page.published', $actorUserId, ['revision_id' => $revisionId]);
        if ($startedTransaction) {
            $pdo->commit();
        }
        return ['ok' => true, 'error' => null, 'revision_id' => $revisionId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('knowledge/publish_page: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo publicar la revisión.'];
    }
}

function knowledge_normalize_status(string $status): string
{
    $status = strtolower(trim($status));
    return array_key_exists($status, knowledge_status_options()) ? $status : 'draft';
}

/** @return array<string,string> */
function knowledge_status_options(): array
{
    return [
        'draft' => 'Borrador',
        'published' => 'Publicado',
        'archived' => 'Archivado',
    ];
}

function knowledge_status_label(string $status): string
{
    $status = knowledge_normalize_status($status);
    return knowledge_status_options()[$status];
}

function knowledge_normalize_visibility(string $visibility): string
{
    $visibility = strtolower(trim($visibility));
    return array_key_exists($visibility, knowledge_visibility_options()) ? $visibility : 'internal';
}

/** @return array<string,string> */
function knowledge_visibility_options(): array
{
    return [
        'internal' => 'Solo interno',
        'portal_shared' => 'Visible en portal',
    ];
}

function knowledge_visibility_label(string $visibility): string
{
    $visibility = knowledge_normalize_visibility($visibility);
    return knowledge_visibility_options()[$visibility];
}

/** @return array<string,string> */
function knowledge_page_type_options(): array
{
    return [
        'general' => 'Documento general',
        'procedure' => 'Procedimiento',
        'policy' => 'Política o norma',
        'role_guide' => 'Guía de puesto',
        'faq' => 'Preguntas frecuentes',
        'client_guide' => 'Guía de cliente',
    ];
}

function knowledge_normalize_page_type(string $type): string
{
    $type = strtolower(trim($type));
    return array_key_exists($type, knowledge_page_type_options()) ? $type : 'general';
}

function knowledge_normalize_iso_date(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function knowledge_page_template_html(string $type): string
{
    return match (knowledge_normalize_page_type($type)) {
        'procedure' => '<h2>Objetivo</h2><p>Describe qué resultado se debe conseguir.</p><h2>Cuándo aplicar</h2><p>Indica el contexto y las condiciones previas.</p><h2>Procedimiento</h2><ol><li>Primer paso.</li><li>Segundo paso.</li></ol><h2>Escalado y excepciones</h2><p>Explica cuándo y a quién escalar una incidencia.</p>',
        'policy' => '<h2>Propósito</h2><p>Explica la regla y a quién aplica.</p><h2>Norma</h2><p>Redacta la obligación de forma clara.</p><h2>Excepciones</h2><p>Indica los casos permitidos y quién los autoriza.</p><h2>Incumplimientos</h2><p>Describe el canal de consulta o reporte.</p>',
        'role_guide' => '<h2>Alcance del puesto</h2><p>Qué responsabilidad cubre esta guía.</p><h2>Rutina diaria</h2><ol><li>Prioridad de inicio.</li><li>Comprobaciones obligatorias.</li></ol><h2>Herramientas y accesos</h2><p>Relaciona los sistemas necesarios.</p><h2>Cuándo pedir ayuda</h2><p>Detalla los casos que deben escalarse.</p>',
        'faq' => '<h2>Pregunta</h2><p>Respuesta clara y verificable.</p><h2>Pregunta</h2><p>Respuesta clara y verificable.</p>',
        'client_guide' => '<h2>Bienvenida</h2><p>Explica al cliente qué puede resolver con esta guía.</p><h2>Pasos</h2><ol><li>Primer paso para el cliente.</li><li>Segundo paso para el cliente.</li></ol><h2>¿Necesitas ayuda?</h2><p>Indica el canal de soporte y la información que debe aportar.</p>',
        default => '',
    };
}

/**
 * El editor produce HTML para lectura humana. Antes de persistirlo eliminamos
 * superficies ejecutables y enlaces no seguros; content_text queda como fuente
 * estable para búsqueda y consumo agentic.
 */
function knowledge_sanitize_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    if (!class_exists(DOMDocument::class)) {
        return trim(strip_tags($html, '<p><br><strong><b><em><i><u><s><h1><h2><h3><h4><ul><ol><li><a><blockquote><code><pre><hr><table><thead><tbody><tr><th><td><img>'));
    }

    $allowedTags = array_flip([
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'h1', 'h2', 'h3', 'h4',
        'ul', 'ol', 'li', 'a', 'blockquote', 'code', 'pre', 'hr', 'table',
        'thead', 'tbody', 'tr', 'th', 'td', 'img', 'span',
    ]);
    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8" ?><div id="knowledge-sanitize-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = $document->getElementById('knowledge-sanitize-root');
    if ($root === null) {
        return trim(strip_tags($html));
    }

    $walk = static function (DOMNode $node) use (&$walk, $allowedTags): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (!isset($allowedTags[$tag])) {
                    while ($child->firstChild !== null) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }

                foreach (iterator_to_array($child->attributes) as $attribute) {
                    $name = strtolower($attribute->name);
                    $value = trim($attribute->value);
                    $allowed = match ($tag) {
                        'a' => in_array($name, ['href', 'title', 'target', 'rel'], true),
                        'img' => in_array($name, ['src', 'alt', 'title'], true),
                        'th', 'td' => in_array($name, ['colspan', 'rowspan'], true),
                        default => false,
                    };
                    if (!$allowed || str_starts_with($name, 'on') || $name === 'style') {
                        $child->removeAttribute($attribute->name);
                        continue;
                    }
                    if (in_array($name, ['href', 'src'], true)
                        && !preg_match('~^(https?://|mailto:|tel:|/|\\#)~i', $value)) {
                        $child->removeAttribute($attribute->name);
                    }
                    if ($tag === 'a' && $name === 'target' && $value === '_blank') {
                        $child->setAttribute('rel', 'noopener noreferrer');
                    }
                }
            }
            $walk($child);
        }
    };
    $walk($root);

    $clean = '';
    foreach ($root->childNodes as $child) {
        $clean .= $document->saveHTML($child);
    }
    return trim($clean);
}

function knowledge_normalize_content_text(string $html, string $providedText = ''): string
{
    $text = trim(html_entity_decode(strip_tags($providedText), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($text === '') {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/** @return string|null Error de coherencia editorial o null si el árbol puede publicarse. */
function knowledge_validate_article_publication(PDO $pdo, int $bookId, string $status, string $visibility): ?string
{
    if ($status !== 'published' && $visibility !== 'portal_shared') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT status, visibility FROM knowledge_books WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $bookId]);
    $book = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($book === null) {
        return 'La biblioteca seleccionada no existe.';
    }
    if ($status === 'published' && (string) ($book['status'] ?? '') !== 'published') {
        return 'Publica primero la biblioteca antes de publicar este artículo.';
    }
    if ($visibility === 'portal_shared' && (string) ($book['visibility'] ?? '') !== 'portal_shared') {
        return 'Comparte primero la biblioteca con el portal antes de compartir este artículo.';
    }
    return null;
}

/** @return string|null Error de coherencia editorial o null si el árbol puede publicarse. */
function knowledge_validate_page_publication(PDO $pdo, int $bookId, int $articleId, string $status, string $visibility): ?string
{
    if ($status !== 'published' && $visibility !== 'portal_shared') {
        return null;
    }
    $stmt = $pdo->prepare('
        SELECT ka.book_id, ka.status AS article_status, ka.visibility AS article_visibility,
               kb.status AS book_status, kb.visibility AS book_visibility
        FROM knowledge_articles ka
        INNER JOIN knowledge_books kb ON kb.id = ka.book_id
        WHERE ka.id = :article_id
        LIMIT 1
    ');
    $stmt->execute([':article_id' => $articleId]);
    $parent = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($parent === null || (int) ($parent['book_id'] ?? 0) !== $bookId) {
        return 'El artículo seleccionado no pertenece a la biblioteca indicada.';
    }
    if ($status === 'published' && ((string) ($parent['book_status'] ?? '') !== 'published' || (string) ($parent['article_status'] ?? '') !== 'published')) {
        return 'Publica primero la biblioteca y el artículo antes de publicar esta página.';
    }
    if ($visibility === 'portal_shared' && ((string) ($parent['book_visibility'] ?? '') !== 'portal_shared' || (string) ($parent['article_visibility'] ?? '') !== 'portal_shared')) {
        return 'Comparte primero la biblioteca y el artículo con el portal antes de compartir esta página.';
    }
    return null;
}

function knowledge_user_is_member_or_open(PDO $pdo, string $table, string $column, int $entityId, int $userId): bool
{
    if ($entityId <= 0) {
        return false;
    }
    $count = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = :entity_id");
    $count->execute([':entity_id' => $entityId]);
    if ((int) $count->fetchColumn() === 0) {
        return true;
    }
    if ($userId <= 0) {
        return false;
    }
    $member = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = :entity_id AND user_id = :user_id");
    $member->execute([':entity_id' => $entityId, ':user_id' => $userId]);
    return (int) $member->fetchColumn() > 0;
}

function knowledge_user_can_read_page(PDO $pdo, array $page, int $userId, bool $canManage = false): bool
{
    if ($canManage) {
        return true;
    }
    if ((string) ($page['status'] ?? '') !== 'published'
        || (string) ($page['article_status'] ?? '') !== 'published'
        || (string) ($page['book_status'] ?? '') !== 'published') {
        return false;
    }
    return knowledge_user_is_member_or_open($pdo, 'knowledge_book_members', 'book_id', (int) ($page['book_id'] ?? 0), $userId)
        && knowledge_user_is_member_or_open($pdo, 'knowledge_article_members', 'article_id', (int) ($page['article_id'] ?? 0), $userId);
}

/** @return array<int,array<string,mixed>> */
function knowledge_filter_pages_for_user(PDO $pdo, array $pages, int $userId, bool $canManage = false): array
{
    return array_values(array_filter($pages, static fn(array $page): bool => knowledge_user_can_read_page($pdo, $page, $userId, $canManage)));
}

function knowledge_append_activity(PDO $pdo, string $entityType, int $entityId, string $eventType, int $actorId, array $payload = []): void
{
    if ($entityId <= 0 || $entityType === '' || $eventType === '') {
        return;
    }

    $stmt = $pdo->prepare("
        INSERT INTO knowledge_activity (
            entity_type, entity_id, event_type, actor_type, actor_id, payload_json, created_at
        ) VALUES (
            :entity_type, :entity_id, :event_type, 'user', :actor_id, :payload_json, CURRENT_TIMESTAMP
        )
    ");
    $stmt->execute([
        ':entity_type' => $entityType,
        ':entity_id' => $entityId,
        ':event_type' => $eventType,
        ':actor_id' => max(0, $actorId),
        ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

function knowledge_fetch_books(PDO $pdo): array
{
    knowledge_bootstrap_schema($pdo);
    $stmt = $pdo->query("
        SELECT kb.*, u.name AS owner_name
        FROM knowledge_books kb
        LEFT JOIN users u ON u.id = kb.owner_user_id
        ORDER BY kb.title ASC, kb.id ASC
    ");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function knowledge_fetch_articles(PDO $pdo): array
{
    knowledge_bootstrap_schema($pdo);
    $stmt = $pdo->query("
        SELECT ka.*, kb.title AS book_title, u.name AS owner_name
        FROM knowledge_articles ka
        INNER JOIN knowledge_books kb ON kb.id = ka.book_id
        LEFT JOIN users u ON u.id = ka.owner_user_id
        ORDER BY kb.title ASC, ka.sort_order ASC, ka.title ASC, ka.id ASC
    ");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function knowledge_fetch_pages(PDO $pdo, array $filters = []): array
{
    knowledge_bootstrap_schema($pdo);

    $where = [];
    $params = [];
    $search = trim((string) ($filters['search'] ?? ''));
    $bookId = (int) ($filters['book_id'] ?? 0);
    $articleId = (int) ($filters['article_id'] ?? 0);
    $status = trim((string) ($filters['status'] ?? ''));
    $visibility = trim((string) ($filters['visibility'] ?? ''));

    if ($bookId > 0) {
        $where[] = 'kp.book_id = :book_id';
        $params[':book_id'] = $bookId;
    }
    if ($articleId > 0) {
        $where[] = 'kp.article_id = :article_id';
        $params[':article_id'] = $articleId;
    }
    if (in_array($status, ['draft', 'published', 'archived'], true)) {
        $where[] = 'kp.status = :status';
        $params[':status'] = $status;
    }
    if (in_array($visibility, ['internal', 'portal_shared'], true)) {
        $where[] = 'kp.visibility = :visibility';
        $params[':visibility'] = $visibility;
    }
    if ($search !== '') {
        $where[] = '(kp.title LIKE :search OR kp.summary LIKE :search OR kp.content_text LIKE :search OR ka.title LIKE :search OR kb.title LIKE :search)';
        $params[':search'] = '%' . $search . '%';
    }

    $sql = "
        SELECT
            kp.*,
            kb.title AS book_title, kb.status AS book_status, kb.visibility AS book_visibility,
            ka.title AS article_title, ka.status AS article_status, ka.visibility AS article_visibility,
            u.name AS owner_name,
            (
                SELECT COUNT(*)
                FROM knowledge_page_steps ks
                WHERE ks.page_id = kp.id
                  AND ks.is_active = 1
            ) AS steps_count
        FROM knowledge_pages kp
        INNER JOIN knowledge_books kb ON kb.id = kp.book_id
        INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
        LEFT JOIN users u ON u.id = kp.owner_user_id
    ";
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY kb.title ASC, ka.sort_order ASC, ka.title ASC, kp.sort_order ASC, kp.title ASC, kp.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_fetch_activity(PDO $pdo, int $limit = 8): array
{
    knowledge_bootstrap_schema($pdo);
    $stmt = $pdo->prepare("
        SELECT ka.*, u.name AS actor_name
        FROM knowledge_activity ka
        LEFT JOIN users u ON u.id = ka.actor_id
        ORDER BY ka.created_at DESC, ka.id DESC
        LIMIT :limit
    ");
    $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_fetch_page_steps(PDO $pdo, int $pageId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($pageId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT *
        FROM knowledge_page_steps
        WHERE page_id = :page_id
        ORDER BY sort_order ASC, id ASC
    ");
    $stmt->execute([':page_id' => $pageId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_fetch_page_tags(PDO $pdo, int $pageId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($pageId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT kt.id, kt.slug, kt.name, kt.color
        FROM knowledge_tag_links ktl
        INNER JOIN knowledge_tags kt ON kt.id = ktl.tag_id
        WHERE ktl.entity_type = 'page'
          AND ktl.entity_id = :page_id
        ORDER BY kt.name ASC, kt.id ASC
    ");
    $stmt->execute([':page_id' => $pageId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_fetch_all_tags(PDO $pdo): array
{
    knowledge_bootstrap_schema($pdo);
    $stmt = $pdo->query("SELECT id, slug, name, color FROM knowledge_tags ORDER BY name ASC, id ASC");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function knowledge_fetch_book_member_ids(PDO $pdo, int $bookId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($bookId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("SELECT user_id FROM knowledge_book_members WHERE book_id = :book_id ORDER BY user_id ASC");
    $stmt->execute([':book_id' => $bookId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
}

function knowledge_fetch_article_member_ids(PDO $pdo, int $articleId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($articleId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("SELECT user_id FROM knowledge_article_members WHERE article_id = :article_id ORDER BY user_id ASC");
    $stmt->execute([':article_id' => $articleId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
}

function knowledge_fetch_page_attachments(PDO $pdo, int $pageId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($pageId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT kpa.*, u.name AS uploaded_by_name
        FROM knowledge_page_attachments kpa
        LEFT JOIN users u ON u.id = kpa.uploaded_by_user_id
        WHERE kpa.page_id = :page_id
        ORDER BY kpa.created_at DESC, kpa.id DESC
    ");
    $stmt->execute([':page_id' => $pageId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_store_uploaded_attachment(PDO $pdo, string $projectRoot, int $pageId, array $file, int $uploadedByUserId): array
{
    knowledge_bootstrap_schema($pdo);

    if ($pageId <= 0) {
        return ['ok' => false, 'error' => 'Página inválida.'];
    }

    $tmpPath = trim((string) ($file['tmp_name'] ?? ''));
    $originalName = trim((string) ($file['name'] ?? ''));
    $size = max(0, (int) ($file['size'] ?? 0));
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errorCode !== UPLOAD_ERR_OK || $tmpPath === '' || $originalName === '') {
        return ['ok' => false, 'error' => 'Adjunto inválido.'];
    }
    if (!is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'El archivo subido no es válido.'];
    }
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'El archivo está vacío.'];
    }
    if ($size > (15 * 1024 * 1024)) {
        return ['ok' => false, 'error' => 'El archivo supera el máximo de 15 MB.'];
    }

    $safeOriginalName = mb_substr($originalName, 0, 255, 'UTF-8');
    $extension = strtolower(pathinfo($safeOriginalName, PATHINFO_EXTENSION));
    $blocked = ['php', 'php3', 'php4', 'php5', 'phtml', 'exe', 'bat', 'cmd', 'com', 'scr', 'js', 'jar', 'msi', 'sh', 'ps1'];
    if ($extension !== '' && in_array($extension, $blocked, true)) {
        return ['ok' => false, 'error' => 'Tipo de archivo no permitido.'];
    }

    $mimeType = trim((string) (mime_content_type($tmpPath) ?: 'application/octet-stream'));
    if ($mimeType === '') {
        $mimeType = 'application/octet-stream';
    }

    $safeBase = knowledge_slugify(pathinfo($safeOriginalName, PATHINFO_FILENAME));
    if ($safeBase === '') {
        $safeBase = 'knowledge_attachment';
    }
    if ($extension === '') {
        $extension = 'bin';
    }
    $storedName = $safeBase . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $relativePath = 'uploads/knowledge/' . date('Y') . '/' . date('m') . '/p' . $pageId . '/' . $storedName;

    $manager = new StorageManager($pdo, $projectRoot);
    $stored = $manager->driver()->storeUploadedFile($tmpPath, $relativePath, true);
    if (!$stored) {
        return ['ok' => false, 'error' => 'No se pudo guardar el adjunto en storage.'];
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO knowledge_page_attachments (
                page_id, storage_path, original_name, mime_type, size_bytes, uploaded_by_user_id, created_at
            ) VALUES (
                :page_id, :storage_path, :original_name, :mime_type, :size_bytes, :uploaded_by_user_id, CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':page_id' => $pageId,
            ':storage_path' => $relativePath,
            ':original_name' => $safeOriginalName,
            ':mime_type' => mb_substr($mimeType, 0, 191, 'UTF-8'),
            ':size_bytes' => $size,
            ':uploaded_by_user_id' => max(0, $uploadedByUserId),
        ]);
        $attachmentId = (int) $pdo->lastInsertId();
        knowledge_append_activity($pdo, 'page', $pageId, 'page.attachment_uploaded', $uploadedByUserId, [
            'attachment_id' => $attachmentId,
            'original_name' => $safeOriginalName,
        ]);
        return ['ok' => true, 'attachment_id' => $attachmentId];
    } catch (Throwable $e) {
        $manager->driver()->delete($relativePath);
        error_log('knowledge/store_uploaded_attachment: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo registrar el adjunto.'];
    }
}

function knowledge_fetch_book_portal_client_ids(PDO $pdo, int $bookId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($bookId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT client_id
        FROM knowledge_portal_access
        WHERE book_id = :book_id
          AND article_id IS NULL
        ORDER BY client_id ASC
    ");
    $stmt->execute([':book_id' => $bookId]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
}

function knowledge_fetch_article_portal_client_ids(PDO $pdo, int $articleId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($articleId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT client_id
        FROM knowledge_portal_access
        WHERE article_id = :article_id
        ORDER BY client_id ASC
    ");
    $stmt->execute([':article_id' => $articleId]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
}

function knowledge_fetch_portal_books(PDO $pdo, int $clientId): array
{
    knowledge_bootstrap_schema($pdo);
    if ($clientId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT DISTINCT
            kb.id,
            kb.slug,
            kb.title,
            kb.description,
            kb.updated_at,
            kb.published_at
        FROM knowledge_books kb
        WHERE kb.status = 'published'
          AND kb.visibility = 'portal_shared'
          AND EXISTS (
              SELECT 1
              FROM knowledge_portal_access kpa
              WHERE kpa.client_id = :client_id
                AND kpa.book_id = kb.id
          )
        ORDER BY kb.title ASC, kb.id ASC
    ");
    $stmt->execute([':client_id' => $clientId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_fetch_portal_articles(PDO $pdo, int $clientId, int $bookId = 0): array
{
    knowledge_bootstrap_schema($pdo);
    if ($clientId <= 0) {
        return [];
    }

    $params = [':client_id' => $clientId];
    $where = [];
    if ($bookId > 0) {
        $where[] = 'ka.book_id = :book_id';
        $params[':book_id'] = $bookId;
    }

    $sql = "
        SELECT DISTINCT
            ka.id,
            ka.book_id,
            ka.slug,
            ka.title,
            ka.summary,
            ka.sort_order,
            ka.updated_at,
            kb.title AS book_title
        FROM knowledge_articles ka
        INNER JOIN knowledge_books kb ON kb.id = ka.book_id
        WHERE ka.status = 'published'
          AND ka.visibility = 'portal_shared'
          AND kb.status = 'published'
          AND kb.visibility = 'portal_shared'
          AND EXISTS (
              SELECT 1
              FROM knowledge_portal_access kpa
              WHERE kpa.client_id = :client_id
                AND kpa.book_id = ka.book_id
                AND (kpa.article_id IS NULL OR kpa.article_id = ka.id)
          )
    ";
    if ($where !== []) {
        $sql .= ' AND ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY kb.title ASC, ka.sort_order ASC, ka.title ASC, ka.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_fetch_portal_pages(PDO $pdo, int $clientId, array $filters = []): array
{
    knowledge_bootstrap_schema($pdo);
    if ($clientId <= 0) {
        return [];
    }

    $params = [':client_id' => $clientId];
    $where = [];
    $bookId = (int) ($filters['book_id'] ?? 0);
    $articleId = (int) ($filters['article_id'] ?? 0);
    $search = trim((string) ($filters['search'] ?? ''));
    $tagSlug = trim((string) ($filters['tag'] ?? ''));

    if ($bookId > 0) {
        $where[] = 'kp.book_id = :book_id';
        $params[':book_id'] = $bookId;
    }
    if ($articleId > 0) {
        $where[] = 'kp.article_id = :article_id';
        $params[':article_id'] = $articleId;
    }
    if ($search !== '') {
        $where[] = '(kp.title LIKE :search OR kp.summary LIKE :search OR kp.content_text LIKE :search)';
        $params[':search'] = '%' . $search . '%';
    }
    if ($tagSlug !== '') {
        $where[] = "EXISTS (
            SELECT 1
            FROM knowledge_tag_links ktl
            INNER JOIN knowledge_tags kt ON kt.id = ktl.tag_id
            WHERE ktl.entity_type = 'page'
              AND ktl.entity_id = kp.id
              AND kt.slug = :tag_slug
        )";
        $params[':tag_slug'] = $tagSlug;
    }

    $sql = "
        SELECT
            kp.*,
            kb.title AS book_title,
            ka.title AS article_title,
            (
                SELECT COUNT(*)
                FROM knowledge_page_steps ks
                WHERE ks.page_id = kp.id
                  AND ks.is_active = 1
            ) AS steps_count
        FROM knowledge_pages kp
        INNER JOIN knowledge_books kb ON kb.id = kp.book_id
        INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
        WHERE kp.status = 'published'
          AND kp.visibility = 'portal_shared'
          AND ka.status = 'published'
          AND ka.visibility = 'portal_shared'
          AND kb.status = 'published'
          AND kb.visibility = 'portal_shared'
          AND EXISTS (
              SELECT 1
              FROM knowledge_portal_access kpa
              WHERE kpa.client_id = :client_id
                AND kpa.book_id = kp.book_id
                AND (kpa.article_id IS NULL OR kpa.article_id = kp.article_id)
          )
    ";
    if ($where !== []) {
        $sql .= ' AND ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY kb.title ASC, ka.sort_order ASC, ka.title ASC, kp.sort_order ASC, kp.title ASC, kp.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return array_map(
        static fn(array $page): array => knowledge_apply_published_revision($pdo, $page),
        $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []
    );
}

function knowledge_fetch_portal_tags(PDO $pdo, int $clientId, array $filters = []): array
{
    knowledge_bootstrap_schema($pdo);
    if ($clientId <= 0) {
        return [];
    }

    $params = [':client_id' => $clientId];
    $where = [];
    $bookId = (int) ($filters['book_id'] ?? 0);
    $articleId = (int) ($filters['article_id'] ?? 0);

    if ($bookId > 0) {
        $where[] = 'kp.book_id = :book_id';
        $params[':book_id'] = $bookId;
    }
    if ($articleId > 0) {
        $where[] = 'kp.article_id = :article_id';
        $params[':article_id'] = $articleId;
    }

    $sql = "
        SELECT DISTINCT kt.id, kt.slug, kt.name, kt.color
        FROM knowledge_tags kt
        INNER JOIN knowledge_tag_links ktl ON ktl.tag_id = kt.id
        INNER JOIN knowledge_pages kp ON kp.id = ktl.entity_id
        INNER JOIN knowledge_books kb ON kb.id = kp.book_id
        INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
        WHERE ktl.entity_type = 'page'
          AND kp.status = 'published'
          AND kp.visibility = 'portal_shared'
          AND ka.status = 'published'
          AND ka.visibility = 'portal_shared'
          AND kb.status = 'published'
          AND kb.visibility = 'portal_shared'
          AND EXISTS (
              SELECT 1
              FROM knowledge_portal_access kpa
              WHERE kpa.client_id = :client_id
                AND kpa.book_id = kp.book_id
                AND (kpa.article_id IS NULL OR kpa.article_id = kp.article_id)
          )
    ";
    if ($where !== []) {
        $sql .= ' AND ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY kt.name ASC, kt.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function knowledge_client_can_access_page(PDO $pdo, int $clientId, int $pageId): bool
{
    knowledge_bootstrap_schema($pdo);
    if ($clientId <= 0 || $pageId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM knowledge_pages kp
        INNER JOIN knowledge_books kb ON kb.id = kp.book_id
        INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
        WHERE kp.id = :page_id
          AND kp.status = 'published'
          AND kp.visibility = 'portal_shared'
          AND ka.status = 'published'
          AND ka.visibility = 'portal_shared'
          AND kb.status = 'published'
          AND kb.visibility = 'portal_shared'
          AND EXISTS (
              SELECT 1
              FROM knowledge_portal_access kpa
              WHERE kpa.client_id = :client_id
                AND kpa.book_id = kp.book_id
                AND (kpa.article_id IS NULL OR kpa.article_id = kp.article_id)
          )
    ");
    $stmt->execute([
        ':client_id' => $clientId,
        ':page_id' => $pageId,
    ]);

    return ((int) $stmt->fetchColumn()) > 0;
}

function knowledge_client_can_access_attachment(PDO $pdo, int $clientId, int $attachmentId): bool
{
    knowledge_bootstrap_schema($pdo);
    if ($clientId <= 0 || $attachmentId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT page_id
        FROM knowledge_page_attachments
        WHERE id = :attachment_id
        LIMIT 1
    ");
    $stmt->execute([':attachment_id' => $attachmentId]);
    $pageId = (int) ($stmt->fetchColumn() ?: 0);

    return $pageId > 0 && knowledge_client_can_access_page($pdo, $clientId, $pageId);
}
