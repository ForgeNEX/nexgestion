<?php

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../src/Search/SearchService.php';
require_once __DIR__ . '/../../src/Mail/smtp_mailer.php';
require_once __DIR__ . '/../../src/Mail/system_mail_template.php';

use App\Search\SearchService;

function corechat_json_response(array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function corechat_parse_json_input(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function corechat_current_user(PDO $pdo): ?array
{
    return auth_get_current_user($pdo);
}

function corechat_internal_url(string $path, array $query = []): string
{
    $url = app_path($path);
    if ($url === '' || str_contains($url, 'Standard input code/') || preg_match('#^[A-Za-z]:\\\\#', $url) === 1) {
        $url = '/' . ltrim($path, '/');
    }
    if (!empty($query)) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

function corechat_absolute_url(string $url): string
{
    $url = trim($url);
    if ($url === '' || preg_match('#^https?://#i', $url) === 1) {
        return $url;
    }
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return $url;
    }
    $scheme = 'https';
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    if ($https === 'off' || $https === '0') {
        $scheme = 'http';
    } elseif ($https === '' && isset($_SERVER['REQUEST_SCHEME'])) {
        $requestScheme = strtolower(trim((string) $_SERVER['REQUEST_SCHEME']));
        if (in_array($requestScheme, ['http', 'https'], true)) {
            $scheme = $requestScheme;
        }
    }
    return $scheme . '://' . $host . $url;
}

function corechat_topic_permalink(int $channelId, int $topicId): string
{
    return corechat_internal_url('admin.php', [
        'view' => 'corechat',
        'channel_id' => $channelId,
        'topic_id' => $topicId,
    ]);
}

function corechat_table_exists(PDO $pdo, string $tableName): bool
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    return table_exists($pdo, $driver, $tableName);
}

function corechat_ensure_message_supports_table(PDO $pdo): bool
{
    if (corechat_table_exists($pdo, 'chat_message_supports')) {
        return true;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_message_supports (
              message_id INTEGER NOT NULL,
              user_id INTEGER NOT NULL,
              created_at TEXT NOT NULL,
              PRIMARY KEY (message_id, user_id),
              FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_message_supports (
              message_id BIGINT(20) UNSIGNED NOT NULL,
              user_id INT(10) UNSIGNED NOT NULL,
              created_at DATETIME NOT NULL,
              PRIMARY KEY (message_id, user_id),
              CONSTRAINT fk_cms_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    return corechat_table_exists($pdo, 'chat_message_supports');
}

function corechat_ensure_message_favorites_table(PDO $pdo): bool
{
    if (corechat_table_exists($pdo, 'chat_message_favorites')) {
        return true;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_message_favorites (
              message_id INTEGER NOT NULL,
              user_id INTEGER NOT NULL,
              created_at TEXT NOT NULL,
              PRIMARY KEY (message_id, user_id),
              FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_message_favorites (
              message_id BIGINT(20) UNSIGNED NOT NULL,
              user_id INT(10) UNSIGNED NOT NULL,
              created_at DATETIME NOT NULL,
              PRIMARY KEY (message_id, user_id),
              CONSTRAINT fk_cmf_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    return corechat_table_exists($pdo, 'chat_message_favorites');
}

function corechat_ensure_hashtag_tables(PDO $pdo): bool
{
    $hasHashtags = corechat_table_exists($pdo, 'chat_hashtags');
    $hasMessageHashtags = corechat_table_exists($pdo, 'chat_message_hashtags');
    if ($hasHashtags && $hasMessageHashtags) {
        return true;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_hashtags (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              slug TEXT NOT NULL UNIQUE,
              label TEXT NOT NULL,
              created_by_user_id INTEGER NULL,
              created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_chat_hashtags_label ON chat_hashtags(label)');
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_message_hashtags (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              hashtag_id INTEGER NOT NULL,
              message_id INTEGER NOT NULL,
              topic_id INTEGER NOT NULL,
              channel_id INTEGER NOT NULL,
              created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
              UNIQUE (hashtag_id, message_id),
              FOREIGN KEY (hashtag_id) REFERENCES chat_hashtags(id) ON DELETE CASCADE,
              FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
              FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
              FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_chat_message_hashtags_tag_scope ON chat_message_hashtags(hashtag_id, topic_id, channel_id, message_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_chat_message_hashtags_message ON chat_message_hashtags(message_id)');
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_hashtags (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              slug VARCHAR(120) NOT NULL,
              label VARCHAR(140) NOT NULL,
              created_by_user_id INT UNSIGNED NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              UNIQUE KEY uq_chat_hashtags_slug (slug),
              KEY idx_chat_hashtags_label (label),
              CONSTRAINT fk_chat_hashtags_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chat_message_hashtags (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              hashtag_id BIGINT UNSIGNED NOT NULL,
              message_id BIGINT UNSIGNED NOT NULL,
              topic_id BIGINT UNSIGNED NOT NULL,
              channel_id BIGINT UNSIGNED NOT NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              UNIQUE KEY uq_chat_message_hashtags_tag_message (hashtag_id, message_id),
              KEY idx_chat_message_hashtags_tag_scope (hashtag_id, topic_id, channel_id, message_id),
              KEY idx_chat_message_hashtags_message (message_id),
              CONSTRAINT fk_chat_message_hashtags_tag FOREIGN KEY (hashtag_id) REFERENCES chat_hashtags(id) ON DELETE CASCADE,
              CONSTRAINT fk_chat_message_hashtags_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
              CONSTRAINT fk_chat_message_hashtags_topic FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
              CONSTRAINT fk_chat_message_hashtags_channel FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    return corechat_table_exists($pdo, 'chat_hashtags') && corechat_table_exists($pdo, 'chat_message_hashtags');
}

function corechat_hashtag_slugify(string $value): string
{
    $value = trim((string) preg_replace('/^#+/u', '', trim($value)));
    if ($value === '') {
        return '';
    }
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    if (is_string($ascii) && $ascii !== '') {
        $value = $ascii;
    }
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/u', '-', $value) ?? '';
    $value = trim($value, '-');
    return mb_substr($value, 0, 100);
}

function corechat_hashtag_label_from_slug(string $slug): string
{
    $slug = trim($slug);
    if ($slug === '') {
        return '';
    }
    return '#' . $slug;
}

function corechat_hashtag_canonical_label(string $raw): string
{
    $slug = corechat_hashtag_slugify($raw);
    return $slug !== '' ? corechat_hashtag_label_from_slug($slug) : '';
}

function corechat_extract_raw_hashtags_from_text(string $text): array
{
    $matches = [];
    preg_match_all('/(?<![\\p{L}\\p{N}_-])#([\\p{L}\\p{N}_-]{2,60})/u', $text, $matches);
    return array_values(array_filter(array_map(static fn($value): string => (string) $value, $matches[1] ?? [])));
}

function corechat_normalize_hashtags(array $doc): array
{
    $hashtags = [];
    $push = static function (string $raw, ?string $preferredLabel = null) use (&$hashtags): void {
        $slug = corechat_hashtag_slugify($raw);
        if ($slug === '') {
            return;
        }
        $label = $preferredLabel !== null && trim($preferredLabel) !== ''
            ? corechat_hashtag_canonical_label($preferredLabel)
            : corechat_hashtag_label_from_slug($slug);
        if ($label === '') {
            $label = corechat_hashtag_label_from_slug($slug);
        }
        $hashtags[$slug] = [
            'slug' => $slug,
            'label' => $label,
        ];
    };

    $walker = static function ($node) use (&$walker, &$push): void {
        if (!is_array($node)) {
            return;
        }
        $type = (string) ($node['type'] ?? '');
        if ($type === 'hashtagEntity') {
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $push((string) ($attrs['slug'] ?? $attrs['label'] ?? ''), (string) ($attrs['label'] ?? ''));
            return;
        }
        if ($type === 'text') {
            foreach (corechat_extract_raw_hashtags_from_text((string) ($node['text'] ?? '')) as $rawTag) {
                $push($rawTag);
            }
            return;
        }
        foreach ((array) ($node['content'] ?? []) as $child) {
            $walker($child);
        }
    };
    $walker($doc);

    return array_values($hashtags);
}

function corechat_sync_message_hashtags(PDO $pdo, int $messageId, int $topicId, int $channelId, int $userId, array $hashtags): void
{
    if ($messageId <= 0 || $topicId <= 0 || $channelId <= 0 || empty($hashtags)) {
        return;
    }
    if (!corechat_ensure_hashtag_tables($pdo)) {
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $insertHashtagSql = $driver === 'sqlite'
        ? 'INSERT INTO chat_hashtags (slug, label, created_by_user_id, created_at, updated_at) VALUES (:slug, :label, :user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(slug) DO UPDATE SET label = excluded.label, updated_at = CURRENT_TIMESTAMP'
        : 'INSERT INTO chat_hashtags (slug, label, created_by_user_id, created_at, updated_at) VALUES (:slug, :label, :user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE label = VALUES(label), updated_at = CURRENT_TIMESTAMP';
    $insertHashtag = $pdo->prepare($insertHashtagSql);
    $selectHashtag = $pdo->prepare('SELECT id, slug, label FROM chat_hashtags WHERE slug = :slug LIMIT 1');
    $insertLinkSql = $driver === 'sqlite'
        ? 'INSERT OR IGNORE INTO chat_message_hashtags (hashtag_id, message_id, topic_id, channel_id, created_at) VALUES (:hashtag_id, :message_id, :topic_id, :channel_id, CURRENT_TIMESTAMP)'
        : 'INSERT IGNORE INTO chat_message_hashtags (hashtag_id, message_id, topic_id, channel_id, created_at) VALUES (:hashtag_id, :message_id, :topic_id, :channel_id, CURRENT_TIMESTAMP)';
    $insertLink = $pdo->prepare($insertLinkSql);

    foreach ($hashtags as $hashtag) {
        $slug = (string) ($hashtag['slug'] ?? '');
        $label = (string) ($hashtag['label'] ?? '');
        if ($slug === '' || $label === '') {
            continue;
        }
        $insertHashtag->execute([
            ':slug' => $slug,
            ':label' => $label,
            ':user_id' => $userId > 0 ? $userId : null,
        ]);
        $selectHashtag->execute([':slug' => $slug]);
        $hashtagId = (int) (($selectHashtag->fetch(PDO::FETCH_ASSOC) ?: [])['id'] ?? 0);
        if ($hashtagId <= 0) {
            continue;
        }
        $insertLink->execute([
            ':hashtag_id' => $hashtagId,
            ':message_id' => $messageId,
            ':topic_id' => $topicId,
            ':channel_id' => $channelId,
        ]);
    }
}

function corechat_state_key(): string
{
    return 'corechat_state_v1';
}

function corechat_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function corechat_slugify(string $value): string
{
    $value = trim(mb_strtolower($value));
    $value = preg_replace('/[^a-z0-9]+/u', '-', $value) ?? '';
    $value = trim($value, '-');
    return $value !== '' ? $value : 'topic';
}

function corechat_load_user_state(PDO $pdo, int $userId): array
{
    if ($userId <= 0 || !corechat_table_exists($pdo, 'user_settings')) {
        return [];
    }

    $stmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
    $stmt->execute([
        ':user_id' => $userId,
        ':setting_key' => corechat_state_key(),
    ]);
    $raw = (string) ($stmt->fetchColumn() ?: '');
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function corechat_save_user_state(PDO $pdo, int $userId, array $state): void
{
    if ($userId <= 0 || !corechat_table_exists($pdo, 'user_settings')) {
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($driver === 'sqlite') {
        $sql = '
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(user_id, setting_key) DO UPDATE SET
                setting_value = excluded.setting_value,
                updated_at = CURRENT_TIMESTAMP
        ';
    } else {
        $sql = '
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP
        ';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':user_id' => $userId,
        ':setting_key' => corechat_state_key(),
        ':setting_value' => $json,
    ]);
}

function corechat_emit_event(PDO $pdo, string $eventType, string $aggregateType, int $aggregateId, array $payload = []): void
{
    if ($aggregateId <= 0 || !corechat_table_exists($pdo, 'chat_events')) {
        return;
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $sql = "
        INSERT INTO chat_events (event_uuid, event_type, aggregate_type, aggregate_id, payload_json, dispatched_at, created_at)
        VALUES (:event_uuid, :event_type, :aggregate_type, :aggregate_id, :payload_json, NULL, CURRENT_TIMESTAMP)
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':event_uuid' => corechat_uuid(),
        ':event_type' => $eventType,
        ':aggregate_type' => $aggregateType,
        ':aggregate_id' => $aggregateId,
        ':payload_json' => $json ?: '{}',
    ]);
}

function corechat_latest_event_id(PDO $pdo, string $aggregateType, int $aggregateId): int
{
    if ($aggregateId <= 0 || !corechat_table_exists($pdo, 'chat_events')) {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM chat_events WHERE aggregate_type = :aggregate_type AND aggregate_id = :aggregate_id');
    $stmt->execute([
        ':aggregate_type' => $aggregateType,
        ':aggregate_id' => $aggregateId,
    ]);
    return (int) $stmt->fetchColumn();
}

function corechat_events_since(PDO $pdo, array $viewer, int $topicId, int $afterId = 0): array
{
    if ($topicId <= 0) {
        return ['ok' => false, 'error' => 'Topic no válido.'];
    }

    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_user_can_access_channel_row($topic, $viewerId, $groupId, $pdo)) {
        return ['ok' => false, 'error' => 'No tienes acceso a este topic.'];
    }

    $latestEventId = corechat_latest_event_id($pdo, 'topic', $topicId);
    if ($latestEventId <= $afterId || !corechat_table_exists($pdo, 'chat_events')) {
        return [
            'ok' => true,
            'topic_id' => $topicId,
            'has_updates' => false,
            'latest_event_id' => $latestEventId,
            'event_types' => [],
        ];
    }

    $stmt = $pdo->prepare("
        SELECT id, event_type
        FROM chat_events
        WHERE aggregate_type = 'topic'
          AND aggregate_id = :aggregate_id
          AND id > :after_id
        ORDER BY id ASC
        LIMIT 50
    ");
    $stmt->execute([
        ':aggregate_id' => $topicId,
        ':after_id' => $afterId,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return [
        'ok' => true,
        'topic_id' => $topicId,
        'has_updates' => !empty($rows),
        'latest_event_id' => $latestEventId,
        'event_types' => array_values(array_unique(array_map(static fn(array $row): string => (string) ($row['event_type'] ?? ''), $rows))),
    ];
}

function corechat_ensure_seed_data(PDO $pdo, array $viewer): void
{
    if (!corechat_table_exists($pdo, 'chat_channels') || !corechat_table_exists($pdo, 'chat_topics')) {
        return;
    }

    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    if ($viewerId <= 0) {
        return;
    }

    $checkStmt = $pdo->prepare('SELECT id FROM chat_channels WHERE is_archived = 0 AND (group_id IS NULL OR group_id = :group_id) ORDER BY id ASC LIMIT 1');
    $checkStmt->execute([':group_id' => $groupId]);
    $existingChannelId = (int) ($checkStmt->fetchColumn() ?: 0);
    if ($existingChannelId > 0) {
        return;
    }

    $channelSlug = $groupId > 0 ? 'operaciones-grupo-' . $groupId : 'operaciones-general';
    $channelName = $groupId > 0 ? 'Operaciones grupo ' . $groupId : 'Operaciones general';
    $channelDescription = 'Canal base sembrado por el core para arrancar CoreChat con un workspace operativo.';

    $pdo->beginTransaction();
    try {
        $insertChannel = $pdo->prepare("
            INSERT INTO chat_channels (uuid, slug, name, description, visibility, channel_kind, group_id, created_by_user_id, is_archived, created_at, updated_at)
            VALUES (:uuid, :slug, :name, :description, 'public', 'ops', :group_id, :created_by_user_id, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $insertChannel->execute([
            ':uuid' => corechat_uuid(),
            ':slug' => $channelSlug,
            ':name' => $channelName,
            ':description' => $channelDescription,
            ':group_id' => $groupId > 0 ? $groupId : null,
            ':created_by_user_id' => $viewerId,
        ]);
        $channelId = (int) $pdo->lastInsertId();

        if (corechat_table_exists($pdo, 'chat_channel_members')) {
            $insertMember = $pdo->prepare("
                INSERT INTO chat_channel_members (channel_id, user_id, role, is_muted, created_at)
                VALUES (:channel_id, :user_id, 'owner', 0, CURRENT_TIMESTAMP)
            ");
            $insertMember->execute([
                ':channel_id' => $channelId,
                ':user_id' => $viewerId,
            ]);
        }

        $topicTitle = 'General';
        $insertTopic = $pdo->prepare("
            INSERT INTO chat_topics (uuid, channel_id, topic_key, title, created_by_user_id, status, message_count, follower_count, created_at, updated_at)
            VALUES (:uuid, :channel_id, :topic_key, :title, :created_by_user_id, 'open', 0, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $insertTopic->execute([
            ':uuid' => corechat_uuid(),
            ':channel_id' => $channelId,
            ':topic_key' => 'general',
            ':title' => $topicTitle,
            ':created_by_user_id' => $viewerId,
        ]);
        $topicId = (int) $pdo->lastInsertId();

        if (corechat_table_exists($pdo, 'chat_topic_followers')) {
            $insertFollower = $pdo->prepare("
                INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, created_at)
                VALUES (:topic_id, :user_id, 'watching', CURRENT_TIMESTAMP)
            ");
            $insertFollower->execute([
                ':topic_id' => $topicId,
                ':user_id' => $viewerId,
            ]);
        }

        $bodyJson = [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        ['type' => 'text', 'text' => 'CoreChat listo. Este topic inicial sirve como punto de arranque para el workspace operativo.'],
                    ],
                ],
            ],
        ];
        $html = corechat_render_html($bodyJson);
        $text = corechat_extract_text($bodyJson);
        $insertMessage = $pdo->prepare("
            INSERT INTO chat_messages (uuid, channel_id, topic_id, user_id, actor_type, actor_id, message_seq, body_json, body_html, body_text, message_kind, edit_version, is_deleted, created_at, updated_at)
            VALUES (:uuid, :channel_id, :topic_id, :user_id, 'system', :actor_id, 1, :body_json, :body_html, :body_text, 'system', 1, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $insertMessage->execute([
            ':uuid' => corechat_uuid(),
            ':channel_id' => $channelId,
            ':topic_id' => $topicId,
            ':user_id' => $viewerId,
            ':actor_id' => $viewerId,
            ':body_json' => json_encode($bodyJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':body_html' => $html,
            ':body_text' => $text,
        ]);
        $messageId = (int) $pdo->lastInsertId();

        $updateTopic = $pdo->prepare("
            UPDATE chat_topics
            SET message_count = 1,
                follower_count = 1,
                last_message_id = :last_message_id,
                last_message_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :topic_id
        ");
        $updateTopic->execute([
            ':last_message_id' => $messageId,
            ':topic_id' => $topicId,
        ]);

        $updateMemberRead = $pdo->prepare("
            UPDATE chat_channel_members
            SET last_read_message_id = :last_read_message_id,
                last_seen_at = CURRENT_TIMESTAMP
            WHERE channel_id = :channel_id
              AND user_id = :user_id
        ");
        if (corechat_table_exists($pdo, 'chat_channel_members')) {
            $updateMemberRead->execute([
                ':last_read_message_id' => $messageId,
                ':channel_id' => $channelId,
                ':user_id' => $viewerId,
            ]);
        }

        if (corechat_table_exists($pdo, 'chat_topic_followers')) {
            $updateFollowerRead = $pdo->prepare("
                UPDATE chat_topic_followers
                SET last_read_message_id = :last_read_message_id,
                    last_seen_at = CURRENT_TIMESTAMP
                WHERE topic_id = :topic_id
                  AND user_id = :user_id
            ");
            $updateFollowerRead->execute([
                ':last_read_message_id' => $messageId,
                ':topic_id' => $topicId,
                ':user_id' => $viewerId,
            ]);
        }

        corechat_save_user_state($pdo, $viewerId, [
            'last_channel_id' => $channelId,
            'last_topic_id' => $topicId,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[corechat] seed_data: ' . $e->getMessage());
    }
}

function corechat_channel_access_clause(bool $hasMembershipTable): string
{
    if (!$hasMembershipTable) {
        return '(c.visibility IN (\'public\', \'system\') AND (c.group_id IS NULL OR c.group_id = :group_id))';
    }

    return '(
        (c.visibility IN (\'public\', \'system\') AND (c.group_id IS NULL OR c.group_id = :group_id))
        OR EXISTS (
            SELECT 1
            FROM chat_channel_members cm
            WHERE cm.channel_id = c.id
              AND cm.user_id = :access_user_id
        )
    )';
}

function corechat_fetch_channels(PDO $pdo, int $userId, int $groupId): array
{
    if (!corechat_table_exists($pdo, 'chat_channels')) {
        return [];
    }

    $hasMembershipTable = corechat_table_exists($pdo, 'chat_channel_members');
    $hasTopicTable = corechat_table_exists($pdo, 'chat_topics');

    $sql = "
        SELECT
            c.id,
            c.uuid,
            c.slug,
            c.name,
            c.description,
            c.visibility,
            c.channel_kind,
            c.created_by_user_id,
            c.group_id,
            c.is_archived,
            " . ($hasMembershipTable ? 'COALESCE(cm.is_muted, 0)' : '0') . " AS is_muted,
            " . ($hasMembershipTable ? 'CASE WHEN cm.id IS NULL THEN 0 ELSE 1 END' : '0') . " AS is_member,
            " . ($hasMembershipTable ? 'COALESCE(cm.role, \'\')' : '\'\'') . " AS member_role,
            " . ($hasTopicTable ? '(SELECT COUNT(*) FROM chat_topics t WHERE t.channel_id = c.id AND t.status = \'open\')' : '0') . " AS topic_open_count,
            0 AS unread_count,
            0 AS mention_count
        FROM chat_channels c
        " . ($hasMembershipTable ? 'LEFT JOIN chat_channel_members cm ON cm.channel_id = c.id AND cm.user_id = :member_user_id' : '') . "
        WHERE c.is_archived = 0
          AND " . corechat_channel_access_clause($hasMembershipTable) . "
        ORDER BY
            CASE c.channel_kind
                WHEN 'ops' THEN 0
                WHEN 'team' THEN 1
                WHEN 'client' THEN 2
                WHEN 'ai' THEN 3
                ELSE 4
            END,
            c.name ASC
    ";

    $stmt = $pdo->prepare($sql);
    $params = [':group_id' => $groupId];
    if ($hasMembershipTable) {
        $params[':member_user_id'] = $userId;
        $params[':access_user_id'] = $userId;
    }
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return array_map(function (array $row) use ($pdo, $userId, $groupId): array {
        $channel = [
            'id' => (int) ($row['id'] ?? 0),
            'uuid' => (string) ($row['uuid'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'visibility' => (string) ($row['visibility'] ?? 'public'),
            'channel_kind' => (string) ($row['channel_kind'] ?? 'team'),
            'unread_count' => (int) ($row['unread_count'] ?? 0),
            'mention_count' => (int) ($row['mention_count'] ?? 0),
            'topic_open_count' => (int) ($row['topic_open_count'] ?? 0),
            'is_member' => ((int) ($row['is_member'] ?? 0)) === 1,
            'is_muted' => ((int) ($row['is_muted'] ?? 0)) === 1,
            'created_by_user_id' => (int) ($row['created_by_user_id'] ?? 0),
            'is_active' => true,
        ];
        $channel['permissions'] = corechat_channel_permissions($pdo, ['id' => $userId, 'group_id' => $groupId], $row);
        return $channel;
    }, $rows);
}

function corechat_fetch_topic_unread_index(PDO $pdo, int $userId, array $topicIds): array
{
    $topicIds = array_values(array_filter(array_map('intval', $topicIds), static fn(int $id): bool => $id > 0));
    if ($userId <= 0 || empty($topicIds) || !corechat_table_exists($pdo, 'chat_messages')) {
        return [];
    }
    $hasMentions = corechat_table_exists($pdo, 'chat_mentions');

    $placeholders = [];
    $params = [
        ':viewer_user_id_cmp' => $userId,
        ':viewer_user_id_mention_cmp' => $userId,
        ':viewer_user_id_mentioned' => $userId,
        ':viewer_user_id_follower' => $userId,
    ];
    foreach ($topicIds as $index => $topicId) {
        $key = ':topic_id_' . $index;
        $placeholders[] = $key;
        $params[$key] = $topicId;
    }

    $sql = "
        SELECT
            m.topic_id,
            SUM(CASE WHEN m.user_id <> :viewer_user_id_cmp AND m.id > COALESCE(tf.last_read_message_id, 0) THEN 1 ELSE 0 END) AS unread_count,
            SUM(CASE WHEN m.user_id <> :viewer_user_id_mention_cmp AND m.id > COALESCE(tf.last_read_message_id, 0) " . ($hasMentions ? "AND EXISTS (
                SELECT 1
                FROM chat_mentions mn
                WHERE mn.message_id = m.id
                  AND mn.mentioned_user_id = :viewer_user_id_mentioned
            )" : '') . " THEN 1 ELSE 0 END) AS mention_count
        FROM chat_messages m
        LEFT JOIN chat_topic_followers tf
            ON tf.topic_id = m.topic_id
           AND tf.user_id = :viewer_user_id_follower
        WHERE m.is_deleted = 0
          AND m.topic_id IN (" . implode(', ', $placeholders) . ")
        GROUP BY m.topic_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $index = [];
    foreach ($rows as $row) {
        $index[(int) ($row['topic_id'] ?? 0)] = [
            'unread_count' => (int) ($row['unread_count'] ?? 0),
            'mention_count' => (int) ($row['mention_count'] ?? 0),
        ];
    }
    return $index;
}

function corechat_fetch_topics(PDO $pdo, int $channelId, array $viewer): array
{
    if ($channelId <= 0 || !corechat_table_exists($pdo, 'chat_topics')) {
        return [];
    }

    $hasFollowers = corechat_table_exists($pdo, 'chat_topic_followers');
    $hasMembershipTable = corechat_table_exists($pdo, 'chat_channel_members');
    $hasTopicSharing = corechat_topic_sharing_supported($pdo);
    $viewerId = (int) ($viewer['id'] ?? 0);
    $sql = "
        SELECT
            t.id,
            t.uuid,
            t.title,
            " . ($hasTopicSharing ? "t.audience_scope, t.shared_client_id, t.shared_by_user_id, t.shared_at, cl.name AS shared_client_name," : "'internal' AS audience_scope, NULL AS shared_client_id, NULL AS shared_by_user_id, NULL AS shared_at, '' AS shared_client_name,") . "
            t.created_by_user_id,
            t.status,
            t.message_count,
            t.follower_count,
            t.last_message_at,
            c.visibility,
            c.group_id,
            c.created_by_user_id AS channel_created_by_user_id,
            " . ($hasMembershipTable ? 'COALESCE(cm.role, \'\')' : '\'\'') . " AS member_role,
            " . ($hasFollowers ? 'COALESCE(tf.follow_mode, \'watching\')' : '\'watching\'') . " AS follow_mode,
            0 AS unread_count,
            0 AS mention_count
        FROM chat_topics t
        INNER JOIN chat_channels c ON c.id = t.channel_id
        " . ($hasTopicSharing ? 'LEFT JOIN clients cl ON cl.id = t.shared_client_id' : '') . "
        " . ($hasFollowers ? 'LEFT JOIN chat_topic_followers tf ON tf.topic_id = t.id AND tf.user_id = :user_id' : '') . "
        " . ($hasMembershipTable ? 'LEFT JOIN chat_channel_members cm ON cm.channel_id = t.channel_id AND cm.user_id = :member_user_id' : '') . "
        WHERE t.channel_id = :channel_id
          AND t.status <> 'archived'
        ORDER BY
            CASE t.status WHEN 'open' THEN 0 WHEN 'resolved' THEN 1 ELSE 2 END,
            COALESCE(t.last_message_at, t.created_at) DESC,
            t.id DESC
    ";
    $stmt = $pdo->prepare($sql);
    $params = [':channel_id' => $channelId];
    if ($hasFollowers) {
        $params[':user_id'] = $viewerId;
    }
    if ($hasMembershipTable) {
        $params[':member_user_id'] = $viewerId;
    }
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $unreadIndex = corechat_fetch_topic_unread_index($pdo, $viewerId, array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $rows));

    return array_map(function (array $row) use ($pdo, $viewer, $channelId, $unreadIndex): array {
        $topicId = (int) ($row['id'] ?? 0);
        $unreadMeta = $unreadIndex[$topicId] ?? ['unread_count' => 0, 'mention_count' => 0];
        $topic = [
            'id' => $topicId,
            'uuid' => (string) ($row['uuid'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'audience_scope' => corechat_normalize_topic_audience_scope((string) ($row['audience_scope'] ?? 'internal')),
            'shared_client_id' => (int) ($row['shared_client_id'] ?? 0),
            'shared_client_name' => trim((string) ($row['shared_client_name'] ?? '')),
            'shared_at' => (string) ($row['shared_at'] ?? ''),
            'status' => (string) ($row['status'] ?? 'open'),
            'message_count' => (int) ($row['message_count'] ?? 0),
            'unread_count' => (int) ($unreadMeta['unread_count'] ?? 0),
            'mention_count' => (int) ($unreadMeta['mention_count'] ?? 0),
            'last_message_at' => (string) ($row['last_message_at'] ?? ''),
            'follow_mode' => (string) ($row['follow_mode'] ?? 'watching'),
            'created_by_user_id' => (int) ($row['created_by_user_id'] ?? 0),
            'channel_id' => $channelId,
            'participants_preview' => corechat_topic_client_preview(
                $pdo,
                $topicId,
                (int) ($row['shared_client_id'] ?? 0),
                trim((string) ($row['shared_client_name'] ?? ''))
            ),
        ];
        $topic['permissions'] = corechat_topic_permissions($pdo, $viewer, array_merge($row, ['channel_id' => $channelId]));
        return $topic;
    }, $rows);
}

function corechat_fetch_accessible_topic_ids(PDO $pdo, int $userId, int $groupId): array
{
    if ($userId <= 0 || !corechat_table_exists($pdo, 'chat_topics') || !corechat_table_exists($pdo, 'chat_channels')) {
        return [];
    }

    $hasMembershipTable = corechat_table_exists($pdo, 'chat_channel_members');
    $sql = "
        SELECT t.id
        FROM chat_topics t
        INNER JOIN chat_channels c ON c.id = t.channel_id
        " . ($hasMembershipTable ? 'LEFT JOIN chat_channel_members cm ON cm.channel_id = c.id AND cm.user_id = :member_user_id' : '') . "
        WHERE t.status <> 'archived'
          AND c.is_archived = 0
          AND " . corechat_channel_access_clause($hasMembershipTable) . "
        ORDER BY t.id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $params = [':group_id' => $groupId];
    if ($hasMembershipTable) {
        $params[':member_user_id'] = $userId;
        $params[':access_user_id'] = $userId;
    }
    $stmt->execute($params);

    return array_values(array_filter(array_map(static function ($value): int {
        return (int) $value;
    }, $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []), static fn(int $topicId): bool => $topicId > 0));
}

function corechat_apply_channel_unread_index(array $channels, array $topicsByChannel): array
{
    foreach ($channels as &$channel) {
        $channelId = (int) ($channel['id'] ?? 0);
        $channel['unread_count'] = 0;
        $channel['mention_count'] = 0;
        foreach ((array) ($topicsByChannel[$channelId] ?? []) as $topic) {
            $channel['unread_count'] += (int) ($topic['unread_count'] ?? 0);
            $channel['mention_count'] += (int) ($topic['mention_count'] ?? 0);
        }
    }
    unset($channel);
    return $channels;
}

function corechat_fetch_channel_unread_index(PDO $pdo, int $userId, array $channelIds): array
{
    $channelIds = array_values(array_filter(array_map('intval', $channelIds), static fn(int $id): bool => $id > 0));
    if ($userId <= 0 || empty($channelIds) || !corechat_table_exists($pdo, 'chat_messages')) {
        return [];
    }
    $hasMentions = corechat_table_exists($pdo, 'chat_mentions');

    $placeholders = [];
    $params = [
        ':viewer_user_id_cmp' => $userId,
        ':viewer_user_id_mention_cmp' => $userId,
        ':viewer_user_id_mentioned' => $userId,
        ':viewer_user_id_follower' => $userId,
    ];
    foreach ($channelIds as $index => $channelId) {
        $key = ':channel_id_' . $index;
        $placeholders[] = $key;
        $params[$key] = $channelId;
    }

    $sql = "
        SELECT
            m.channel_id,
            SUM(CASE WHEN m.user_id <> :viewer_user_id_cmp AND m.id > COALESCE(tf.last_read_message_id, 0) THEN 1 ELSE 0 END) AS unread_count,
            SUM(CASE WHEN m.user_id <> :viewer_user_id_mention_cmp AND m.id > COALESCE(tf.last_read_message_id, 0) " . ($hasMentions ? "AND EXISTS (
                SELECT 1
                FROM chat_mentions mn
                WHERE mn.message_id = m.id
                  AND mn.mentioned_user_id = :viewer_user_id_mentioned
            )" : '') . " THEN 1 ELSE 0 END) AS mention_count
        FROM chat_messages m
        INNER JOIN chat_topics t ON t.id = m.topic_id
        LEFT JOIN chat_topic_followers tf
            ON tf.topic_id = m.topic_id
           AND tf.user_id = :viewer_user_id_follower
        WHERE m.is_deleted = 0
          AND t.status <> 'archived'
          AND m.channel_id IN (" . implode(', ', $placeholders) . ")
        GROUP BY m.channel_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $index = [];
    foreach ($rows as $row) {
        $index[(int) ($row['channel_id'] ?? 0)] = [
            'unread_count' => (int) ($row['unread_count'] ?? 0),
            'mention_count' => (int) ($row['mention_count'] ?? 0),
        ];
    }
    return $index;
}

function corechat_fetch_topic_by_id(PDO $pdo, int $topicId): ?array
{
    if ($topicId <= 0 || !corechat_table_exists($pdo, 'chat_topics')) {
        return null;
    }
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $hasTopicAudienceScope = function_exists('column_exists') && column_exists($pdo, $driver, 'chat_topics', 'audience_scope');
    $hasTopicSharedClient = function_exists('column_exists') && column_exists($pdo, $driver, 'chat_topics', 'shared_client_id');
    $hasTopicSharedBy = function_exists('column_exists') && column_exists($pdo, $driver, 'chat_topics', 'shared_by_user_id');
    $hasTopicSharedAt = function_exists('column_exists') && column_exists($pdo, $driver, 'chat_topics', 'shared_at');
    $stmt = $pdo->prepare("
        SELECT
            t.*,
            " . ($hasTopicAudienceScope ? 't.audience_scope' : "'internal' AS audience_scope") . ",
            " . ($hasTopicSharedClient ? 't.shared_client_id' : 'NULL AS shared_client_id') . ",
            " . ($hasTopicSharedBy ? 't.shared_by_user_id' : 'NULL AS shared_by_user_id') . ",
            " . ($hasTopicSharedAt ? 't.shared_at' : 'NULL AS shared_at') . ",
            cl.name AS shared_client_name,
            c.slug AS channel_slug,
            c.name AS channel_name,
            c.channel_kind,
            c.visibility,
            c.group_id,
            c.created_by_user_id AS channel_created_by_user_id
        FROM chat_topics t
        INNER JOIN chat_channels c ON c.id = t.channel_id
        LEFT JOIN clients cl ON cl.id = " . ($hasTopicSharedClient ? 't.shared_client_id' : 'NULL') . "
        WHERE t.id = :topic_id
        LIMIT 1
    ");
    $stmt->execute([':topic_id' => $topicId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function corechat_fetch_channel_by_id(PDO $pdo, int $channelId): ?array
{
    if ($channelId <= 0 || !corechat_table_exists($pdo, 'chat_channels')) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT c.*
        FROM chat_channels c
        WHERE c.id = :channel_id
        LIMIT 1
    ");
    $stmt->execute([':channel_id' => $channelId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function corechat_topic_sharing_supported(PDO $pdo): bool
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    return function_exists('column_exists')
        && column_exists($pdo, $driver, 'chat_topics', 'audience_scope')
        && column_exists($pdo, $driver, 'chat_topics', 'shared_client_id')
        && table_exists($pdo, $driver, 'chat_topic_client_participants');
}

function corechat_normalize_topic_audience_scope(string $value): string
{
    $value = strtolower(trim($value));
    return in_array($value, ['internal', 'client_shared'], true) ? $value : 'internal';
}

function corechat_find_client_by_id(PDO $pdo, int $clientId): ?array
{
    if ($clientId <= 0 || !corechat_table_exists($pdo, 'clients')) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT id, name, email, phone, lifecycle_stage, client_type
        FROM clients
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $clientId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function corechat_find_client_portal_account_id(PDO $pdo, int $clientId): ?int
{
    if ($clientId <= 0 || !corechat_table_exists($pdo, 'client_portal_accounts')) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT id
        FROM client_portal_accounts
        WHERE client_id = :client_id
          AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([':client_id' => $clientId]);
    $portalAccountId = (int) ($stmt->fetchColumn() ?: 0);
    return $portalAccountId > 0 ? $portalAccountId : null;
}

function corechat_register_topic_client_participant(PDO $pdo, int $topicId, int $clientId): void
{
    if ($topicId <= 0 || $clientId <= 0 || !corechat_topic_sharing_supported($pdo)) {
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $portalAccountId = corechat_find_client_portal_account_id($pdo, $clientId);
    $sql = $driver === 'sqlite'
        ? "
            INSERT INTO chat_topic_client_participants (topic_id, client_id, portal_account_id, role, can_post, created_at)
            VALUES (:topic_id, :client_id, :portal_account_id, 'client_member', 1, CURRENT_TIMESTAMP)
            ON CONFLICT(topic_id, client_id) DO UPDATE SET
                portal_account_id = excluded.portal_account_id,
                can_post = excluded.can_post
        "
        : "
            INSERT INTO chat_topic_client_participants (topic_id, client_id, portal_account_id, role, can_post, created_at)
            VALUES (:topic_id, :client_id, :portal_account_id, 'client_member', 1, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                portal_account_id = VALUES(portal_account_id),
                can_post = VALUES(can_post)
        ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':topic_id' => $topicId,
        ':client_id' => $clientId,
        ':portal_account_id' => $portalAccountId,
    ]);
}

function corechat_topic_client_preview(PDO $pdo, int $topicId, int $sharedClientId = 0, string $sharedClientName = ''): array
{
    $preview = [];
    if ($sharedClientId > 0 || $sharedClientName !== '') {
        $preview[] = [
            'client_id' => $sharedClientId,
            'name' => $sharedClientName,
        ];
    }
    if ($topicId <= 0 || !corechat_topic_sharing_supported($pdo)) {
        return $preview;
    }

    $stmt = $pdo->prepare("
        SELECT p.client_id, c.name
        FROM chat_topic_client_participants p
        INNER JOIN clients c ON c.id = p.client_id
        WHERE p.topic_id = :topic_id
        ORDER BY c.name ASC
        LIMIT 5
    ");
    $stmt->execute([':topic_id' => $topicId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        $clientId = (int) ($row['client_id'] ?? 0);
        $name = trim((string) ($row['name'] ?? ''));
        if ($clientId <= 0 || $name === '') {
            continue;
        }
        $exists = false;
        foreach ($preview as $item) {
            if ((int) ($item['client_id'] ?? 0) === $clientId) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $preview[] = [
                'client_id' => $clientId,
                'name' => $name,
            ];
        }
    }
    return $preview;
}

function corechat_user_is_admin(array $viewer): bool
{
    $groupId = (int) ($viewer['group_id'] ?? 0);
    if ($groupId === 1) {
        return true;
    }
    $groupName = strtolower(trim((string) ($viewer['group_name'] ?? '')));
    return in_array($groupName, ['administrador', 'admin', 'administrator'], true);
}

function corechat_fetch_channel_role(PDO $pdo, int $channelId, int $viewerId): string
{
    if ($channelId <= 0 || $viewerId <= 0 || !corechat_table_exists($pdo, 'chat_channel_members')) {
        return '';
    }

    $stmt = $pdo->prepare('SELECT role FROM chat_channel_members WHERE channel_id = :channel_id AND user_id = :user_id LIMIT 1');
    $stmt->execute([
        ':channel_id' => $channelId,
        ':user_id' => $viewerId,
    ]);
    $role = $stmt->fetchColumn();
    return is_string($role) ? strtolower(trim($role)) : '';
}

function corechat_user_can_access_channel_row(array $channelRow, int $viewerId, int $groupId, PDO $pdo): bool
{
    $visibility = (string) ($channelRow['visibility'] ?? 'public');
    $channelGroupId = isset($channelRow['group_id']) ? (int) $channelRow['group_id'] : 0;
    if (in_array($visibility, ['public', 'system'], true) && ($channelGroupId === 0 || $channelGroupId === $groupId)) {
        return true;
    }
    if (!corechat_table_exists($pdo, 'chat_channel_members')) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM chat_channel_members WHERE channel_id = :channel_id AND user_id = :user_id LIMIT 1');
    $stmt->execute([
        ':channel_id' => (int) ($channelRow['channel_id'] ?? $channelRow['id'] ?? 0),
        ':user_id' => $viewerId,
    ]);
    return (bool) $stmt->fetchColumn();
}

function corechat_user_can_access_topic(PDO $pdo, array $viewer, int $topicId): bool
{
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return false;
    }

    return corechat_user_can_access_channel_row(
        $topic,
        (int) ($viewer['id'] ?? 0),
        (int) ($viewer['group_id'] ?? 0),
        $pdo
    );
}

function corechat_user_can_create_channel(PDO $pdo, array $viewer): bool
{
    return corechat_user_is_admin($viewer);
}

function corechat_user_can_manage_channel(PDO $pdo, array $viewer, array $channelRow): bool
{
    if (corechat_user_is_admin($viewer)) {
        return true;
    }

    $viewerId = (int) ($viewer['id'] ?? 0);
    $channelId = (int) ($channelRow['channel_id'] ?? $channelRow['id'] ?? 0);
    if ($viewerId <= 0 || $channelId <= 0) {
        return false;
    }

    $createdByUserId = (int) ($channelRow['created_by_user_id'] ?? 0);
    if ($createdByUserId > 0 && $createdByUserId === $viewerId) {
        return true;
    }

    return in_array(corechat_fetch_channel_role($pdo, $channelId, $viewerId), ['owner', 'admin'], true);
}

function corechat_user_can_create_topic(PDO $pdo, array $viewer, array $channelRow): bool
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    if ($viewerId <= 0 || ((int) ($channelRow['is_archived'] ?? 0)) === 1) {
        return false;
    }
    return corechat_user_can_access_channel_row($channelRow, $viewerId, $groupId, $pdo);
}

function corechat_user_can_manage_topic(PDO $pdo, array $viewer, array $topicRow): bool
{
    if (corechat_user_is_admin($viewer)) {
        return true;
    }

    $viewerId = (int) ($viewer['id'] ?? 0);
    if ($viewerId <= 0) {
        return false;
    }

    if (!corechat_user_can_access_channel_row($topicRow, $viewerId, (int) ($viewer['group_id'] ?? 0), $pdo)) {
        return false;
    }

    $createdByUserId = (int) ($topicRow['created_by_user_id'] ?? 0);
    if ($createdByUserId > 0 && $createdByUserId === $viewerId) {
        return true;
    }

    $channelRow = [
        'id' => (int) ($topicRow['channel_id'] ?? 0),
        'channel_id' => (int) ($topicRow['channel_id'] ?? 0),
        'visibility' => (string) ($topicRow['visibility'] ?? 'public'),
        'group_id' => (int) ($topicRow['group_id'] ?? 0),
        'created_by_user_id' => (int) ($topicRow['channel_created_by_user_id'] ?? 0),
    ];

    return corechat_user_can_manage_channel($pdo, $viewer, $channelRow);
}

function corechat_channel_permissions(PDO $pdo, array $viewer, array $channelRow): array
{
    $canManage = corechat_user_can_manage_channel($pdo, $viewer, $channelRow);
    return [
        'can_create_topic' => corechat_user_can_create_topic($pdo, $viewer, $channelRow),
        'can_rename' => $canManage,
        'can_archive' => $canManage,
        'can_delete' => $canManage,
        'can_manage' => $canManage,
    ];
}

function corechat_topic_permissions(PDO $pdo, array $viewer, array $topicRow): array
{
    $canManage = corechat_user_can_manage_topic($pdo, $viewer, $topicRow);
    return [
        'can_post' => (string) ($topicRow['status'] ?? 'open') !== 'archived',
        'can_edit_topic' => $canManage,
        'can_resolve' => $canManage,
        'can_rename' => $canManage,
        'can_archive' => $canManage,
        'can_delete' => $canManage,
        'can_manage' => $canManage,
    ];
}

function corechat_fetch_message_mentions(PDO $pdo, array $messageIds): array
{
    if (empty($messageIds) || !corechat_table_exists($pdo, 'chat_mentions')) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($messageIds), '?'));
    $stmt = $pdo->prepare("
        SELECT message_id, mention_type, mentioned_user_id, entity_type, entity_id, entity_label, entity_url, version_token, mention_status
        FROM chat_mentions
        WHERE message_id IN ($placeholders)
        ORDER BY id ASC
    ");
    $stmt->execute(array_values($messageIds));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $updateStatusStmt = $pdo->prepare('UPDATE chat_mentions SET mention_status = :mention_status WHERE message_id = :message_id AND entity_type = :entity_type AND entity_id = :entity_id');

    $grouped = [];
    foreach ($rows as $row) {
        $mentionType = (string) ($row['mention_type'] ?? 'entity');
        $entityType = (string) ($row['entity_type'] ?? '');
        $entityId = isset($row['entity_id']) ? (int) $row['entity_id'] : null;
        $storedToken = (string) ($row['version_token'] ?? '');
        $status = (string) ($row['mention_status'] ?? 'active');
        if ($mentionType === 'entity' && $entityType !== '' && $entityId) {
            $currentToken = corechat_entity_version_token($pdo, $entityType, $entityId);
            if ($currentToken !== '') {
                $nextStatus = $currentToken === $storedToken ? 'active' : 'updated';
                if ($nextStatus !== $status) {
                    $updateStatusStmt->execute([
                        ':mention_status' => $nextStatus,
                        ':message_id' => (int) ($row['message_id'] ?? 0),
                        ':entity_type' => $entityType,
                        ':entity_id' => $entityId,
                    ]);
                    $status = $nextStatus;
                }
            }
        }
        $messageId = (int) ($row['message_id'] ?? 0);
        $grouped[$messageId][] = [
            'type' => $mentionType,
            'mentioned_user_id' => isset($row['mentioned_user_id']) ? (int) $row['mentioned_user_id'] : null,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'label' => (string) ($row['entity_label'] ?? ''),
            'url' => (string) ($row['entity_url'] ?? ''),
            'version_token' => $storedToken,
            'status' => $status,
        ];
    }
    return $grouped;
}

function corechat_build_version_token(string $entityType, int $entityId, $updatedAt): string
{
    $updated = trim((string) $updatedAt);
    return $updated !== '' ? ($entityType . ':' . $entityId . ':' . $updated) : ($entityType . ':' . $entityId);
}

function corechat_entity_version_token(PDO $pdo, string $entityType, int $entityId): string
{
    if ($entityId <= 0) {
        return '';
    }

    if ($entityType === 'task' && corechat_table_exists($pdo, 'tasks')) {
        $stmt = $pdo->prepare('SELECT updated_at FROM tasks WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $entityId]);
        $updatedAt = $stmt->fetchColumn();
        return $updatedAt !== false ? corechat_build_version_token('task', $entityId, $updatedAt) : '';
    }

    if ($entityType === 'note' && corechat_table_exists($pdo, 'core_notes')) {
        $stmt = $pdo->prepare('SELECT updated_at FROM core_notes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $entityId]);
        $updatedAt = $stmt->fetchColumn();
        return $updatedAt !== false ? corechat_build_version_token('note', $entityId, $updatedAt) : '';
    }

    if ($entityType === 'user' && corechat_table_exists($pdo, 'users')) {
        $stmt = $pdo->prepare('SELECT updated_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $entityId]);
        $updatedAt = $stmt->fetchColumn();
        return $updatedAt !== false ? corechat_build_version_token('user', $entityId, $updatedAt) : ('user:' . $entityId);
    }

    return '';
}

function corechat_fetch_message_hashtags(PDO $pdo, array $messageIds): array
{
    $messageIds = array_values(array_filter(array_map('intval', $messageIds), static fn(int $id): bool => $id > 0));
    if (empty($messageIds) || !corechat_table_exists($pdo, 'chat_message_hashtags') || !corechat_table_exists($pdo, 'chat_hashtags')) {
        return [];
    }

    $placeholders = [];
    $params = [];
    foreach ($messageIds as $index => $messageId) {
        $key = ':message_id_' . $index;
        $placeholders[] = $key;
        $params[$key] = $messageId;
    }

    $stmt = $pdo->prepare("
        SELECT mh.message_id, h.id AS hashtag_id, h.slug, h.label
        FROM chat_message_hashtags mh
        INNER JOIN chat_hashtags h ON h.id = mh.hashtag_id
        WHERE mh.message_id IN (" . implode(', ', $placeholders) . ")
        ORDER BY h.label ASC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $index = [];
    foreach ($rows as $row) {
        $messageId = (int) ($row['message_id'] ?? 0);
        if ($messageId <= 0) {
            continue;
        }
        $index[$messageId][] = [
            'id' => (int) ($row['hashtag_id'] ?? 0),
            'slug' => (string) ($row['slug'] ?? ''),
            'label' => (string) ($row['label'] ?? ''),
        ];
    }
    return $index;
}

function corechat_hydrate_message_rows(PDO $pdo, array $rows): array
{
    $messageIds = array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $rows);
    $mentionsByMessage = corechat_fetch_message_mentions($pdo, $messageIds);
    $hashtagsByMessage = corechat_fetch_message_hashtags($pdo, $messageIds);

    return array_map(static function (array $row) use ($mentionsByMessage, $hashtagsByMessage): array {
        $messageId = (int) ($row['id'] ?? 0);
        $actorType = (string) ($row['actor_type'] ?? 'user');
        $actorName = trim((string) ($actorType === 'client' ? ($row['client_name'] ?? '') : ($row['user_name'] ?? '')));
        $actorEmail = trim((string) ($actorType === 'client' ? ($row['client_email'] ?? '') : ($row['user_email'] ?? '')));
        $avatarChoice = user_avatar_choice(
            (string) ($row['avatar_style'] ?? ''),
            (string) ($row['avatar_seed'] ?? ''),
            $actorEmail !== '' ? $actorEmail : ($actorName !== '' ? $actorName : 'user')
        );

        return [
            'id' => $messageId,
            'uuid' => (string) ($row['uuid'] ?? ''),
            'message_seq' => (int) ($row['message_seq'] ?? 0),
            'message_kind' => (string) ($row['message_kind'] ?? 'message'),
            'topic_id' => (int) ($row['topic_id'] ?? 0),
            'topic_title' => (string) ($row['topic_title'] ?? ''),
            'channel_id' => (int) ($row['channel_id'] ?? 0),
            'channel_slug' => (string) ($row['channel_slug'] ?? ''),
            'actor' => [
                'type' => $actorType,
                'id' => isset($row['actor_id']) ? (int) $row['actor_id'] : null,
                'name' => $actorName !== '' ? $actorName : 'Sistema',
                'avatar_url' => user_avatar_url((string) ($avatarChoice['style'] ?? 'initials'), (string) ($avatarChoice['seed'] ?? 'user'), 48),
                'role_label' => $actorType === 'system'
                    ? 'Sistema'
                    : ($actorType === 'client'
                        ? 'Cliente'
                        : (trim((string) ($row['user_group_name'] ?? '')) !== '' ? trim((string) ($row['user_group_name'] ?? '')) : 'Usuario')),
            ],
            'reply_to_message_id' => isset($row['reply_to_message_id']) ? (int) $row['reply_to_message_id'] : null,
            'body_html' => (string) ($row['body_html'] ?? ''),
            'body_text' => (string) ($row['body_text'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'edit_version' => (int) ($row['edit_version'] ?? 1),
            'mentions' => $mentionsByMessage[$messageId] ?? [],
            'hashtags' => $hashtagsByMessage[$messageId] ?? [],
            'meta' => [
                'is_own' => false,
                'is_edited' => ((int) ($row['edit_version'] ?? 1)) > 1,
                'is_unread_boundary' => false,
                'support_count' => (int) ($row['support_count'] ?? 0),
                'has_supported' => ((int) ($row['is_supported'] ?? 0)) > 0,
                'is_favorite' => ((int) ($row['is_favorite'] ?? 0)) > 0,
            ],
        ];
    }, $rows);
}

function corechat_fetch_topic_messages(PDO $pdo, int $topicId, int $userId = 0, int $limit = 40, int $beforeMessageId = 0): array
{
    if ($topicId <= 0 || !corechat_table_exists($pdo, 'chat_messages')) {
        return [];
    }

    $limit = max(1, min(100, $limit));
    $fetchLimit = min(101, $limit + 1);
    $hasSupports = corechat_table_exists($pdo, 'chat_message_supports');
    $hasFavorites = corechat_table_exists($pdo, 'chat_message_favorites');
    $sql = "
        SELECT m.*, u.name AS user_name, u.email AS user_email, u.avatar_style, u.avatar_seed, g.name AS user_group_name,
               cl.name AS client_name, cl.email AS client_email,
               t.title AS topic_title, c.slug AS channel_slug
        " . ($hasSupports ? ", (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id) AS support_count, (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id AND user_id = :user_reaction_id) AS is_supported" : "") . "
        " . ($hasFavorites ? ", (SELECT COUNT(*) FROM chat_message_favorites WHERE message_id = m.id AND user_id = :user_favorite_id) AS is_favorite" : "") . "
        FROM chat_messages m
        INNER JOIN chat_topics t ON t.id = m.topic_id
        INNER JOIN chat_channels c ON c.id = m.channel_id
        LEFT JOIN users u ON u.id = m.user_id
        LEFT JOIN groups g ON g.id = u.group_id
        LEFT JOIN clients cl ON cl.id = m.actor_id AND m.actor_type = 'client'
        WHERE m.topic_id = :topic_id
          AND m.is_deleted = 0
    ";
    $params = [':topic_id' => $topicId];
    if ($beforeMessageId > 0) {
        $sql .= ' AND m.id < :before_message_id';
        $params[':before_message_id'] = $beforeMessageId;
    }
    $sql .= "
        ORDER BY m.message_seq DESC
        LIMIT {$fetchLimit}
    ";
    $stmt = $pdo->prepare($sql);
    if ($hasSupports) {
        $params[':user_reaction_id'] = $userId;
    }
    if ($hasFavorites) {
        $params[':user_favorite_id'] = $userId;
    }
    $stmt->execute($params);
    $rows = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

    return corechat_hydrate_message_rows($pdo, $rows);
}

function corechat_fetch_channel_feed_messages(PDO $pdo, array $topicIds, int $userId = 0, int $replyLimit = 8): array
{
    $topicIds = array_values(array_filter(array_map('intval', $topicIds), static fn(int $id): bool => $id > 0));
    if (empty($topicIds) || !corechat_table_exists($pdo, 'chat_messages')) {
        return [];
    }

    $placeholders = [];
    $params = [':feed_reply_limit' => max(1, min(20, $replyLimit))];
    foreach ($topicIds as $index => $topicId) {
        $key = ':feed_topic_' . $index;
        $placeholders[] = $key;
        $params[$key] = $topicId;
    }
    $hasSupports = corechat_table_exists($pdo, 'chat_message_supports');
    $hasFavorites = corechat_table_exists($pdo, 'chat_message_favorites');
    $sql = "
        SELECT m.*, u.name AS user_name, u.email AS user_email, u.avatar_style, u.avatar_seed, g.name AS user_group_name,
               cl.name AS client_name, cl.email AS client_email,
               t.title AS topic_title, c.slug AS channel_slug
        " . ($hasSupports ? ", (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id) AS support_count, (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id AND user_id = :feed_user_reaction_id) AS is_supported" : '') . "
        " . ($hasFavorites ? ", (SELECT COUNT(*) FROM chat_message_favorites WHERE message_id = m.id AND user_id = :feed_user_favorite_id) AS is_favorite" : '') . "
        FROM chat_messages m
        INNER JOIN chat_topics t ON t.id = m.topic_id
        INNER JOIN chat_channels c ON c.id = m.channel_id
        LEFT JOIN users u ON u.id = m.user_id
        LEFT JOIN groups g ON g.id = u.group_id
        LEFT JOIN clients cl ON cl.id = m.actor_id AND m.actor_type = 'client'
        WHERE m.topic_id IN (" . implode(', ', $placeholders) . ")
          AND m.is_deleted = 0
          AND (
              m.message_seq = 1
              OR m.message_seq >= (
                  SELECT MAX(m2.message_seq) - :feed_reply_limit + 1
                  FROM chat_messages m2
                  WHERE m2.topic_id = m.topic_id
                    AND m2.is_deleted = 0
              )
          )
        ORDER BY m.topic_id ASC, m.message_seq ASC
    ";
    if ($hasSupports) {
        $params[':feed_user_reaction_id'] = $userId;
    }
    if ($hasFavorites) {
        $params[':feed_user_favorite_id'] = $userId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $messagesByTopic = [];
    foreach (corechat_hydrate_message_rows($pdo, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $message) {
        $messagesByTopic[(int) ($message['topic_id'] ?? 0)][] = $message;
    }
    return $messagesByTopic;
}

function corechat_extract_title_hashtags(string $title): array
{
    preg_match_all('/#([\p{L}\p{N}_-]+)/u', $title, $matches);
    $tags = [];
    foreach ((array) ($matches[1] ?? []) as $rawSlug) {
        $slug = corechat_hashtag_slugify((string) $rawSlug);
        if ($slug === '') {
            continue;
        }
        $tags[$slug] = [
            'id' => 0,
            'slug' => $slug,
            'label' => '#' . $slug,
            'usage_count' => 0,
        ];
    }
    return array_values($tags);
}

function corechat_fetch_channel_tag_cloud(PDO $pdo, int $channelId, array $topics, int $limit = 32): array
{
    $index = [];
    foreach ($topics as $topic) {
        $topicId = (int) ($topic['id'] ?? 0);
        if ($topicId <= 0) {
            continue;
        }
        foreach (corechat_extract_title_hashtags((string) ($topic['title'] ?? '')) as $tag) {
            $slug = (string) ($tag['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            if (!isset($index[$slug])) {
                $index[$slug] = $tag;
                $index[$slug]['topic_ids'] = [];
            }
            $index[$slug]['topic_ids'][$topicId] = true;
        }
    }
    if ($channelId > 0 && corechat_table_exists($pdo, 'chat_message_hashtags') && corechat_table_exists($pdo, 'chat_hashtags')) {
        $stmt = $pdo->prepare("SELECT h.id, h.slug, h.label, mh.topic_id
            FROM chat_message_hashtags mh
            INNER JOIN chat_hashtags h ON h.id = mh.hashtag_id
            INNER JOIN chat_messages m ON m.id = mh.message_id
            INNER JOIN chat_topics t ON t.id = mh.topic_id
                AND t.channel_id = :tag_topic_channel_id
                AND t.status <> 'archived'
            WHERE mh.channel_id = :tag_link_channel_id
              AND m.channel_id = :tag_message_channel_id
              AND m.is_deleted = 0
            GROUP BY h.id, h.slug, h.label, mh.topic_id");
        $stmt->execute([
            ':tag_topic_channel_id' => $channelId,
            ':tag_link_channel_id' => $channelId,
            ':tag_message_channel_id' => $channelId,
        ]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $slug = (string) ($row['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            if (!isset($index[$slug])) {
                $index[$slug] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'slug' => $slug,
                    'label' => (string) ($row['label'] ?? '#' . $slug),
                    'usage_count' => 0,
                    'topic_ids' => [],
                ];
            }
            $topicId = (int) ($row['topic_id'] ?? 0);
            if ($topicId > 0) {
                $index[$slug]['topic_ids'][$topicId] = true;
            }
        }
    }
    foreach ($index as &$tag) {
        $tag['usage_count'] = count((array) ($tag['topic_ids'] ?? []));
        unset($tag['topic_ids']);
    }
    unset($tag);
    usort($index, static function (array $a, array $b): int {
        $countCompare = (int) ($b['usage_count'] ?? 0) <=> (int) ($a['usage_count'] ?? 0);
        return $countCompare !== 0 ? $countCompare : strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
    });
    return array_values(array_slice($index, 0, max(1, min(80, $limit))));
}

/**
 * Returns the channel as a publication feed while keeping the topic/message
 * contract intact. The first message of each topic is the OP and the
 * remaining messages are replies rendered below it.
 */
function corechat_channel_feed_payload(PDO $pdo, array $viewer, int $channelId, int $topicLimit = 12, int $replyLimit = 8, int $page = 1): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $channel = corechat_fetch_channel_by_id($pdo, $channelId);
    if (!$channel) {
        return ['ok' => false, 'error' => 'Canal no encontrado.'];
    }
    if (!corechat_user_can_access_channel_row($channel, $viewerId, $groupId, $pdo)) {
        return ['ok' => false, 'error' => 'No tienes acceso a este canal.'];
    }

    $topicLimit = max(1, min(30, $topicLimit));
    $replyLimit = max(1, min(20, $replyLimit));
    $page = max(1, $page);
    $allTopics = corechat_fetch_topics($pdo, $channelId, $viewer);
    $topics = array_slice($allTopics, ($page - 1) * $topicLimit, $topicLimit);
    $topicIds = array_map(static fn(array $topic): int => (int) ($topic['id'] ?? 0), $topics);
    $messagesByTopic = corechat_fetch_channel_feed_messages($pdo, $topicIds, $viewerId, $replyLimit);
    $lastReadByTopic = [];
    if ($viewerId > 0 && corechat_table_exists($pdo, 'chat_topic_followers') && !empty($topicIds)) {
        $readPlaceholders = [];
        $readParams = [':feed_read_user_id' => $viewerId];
        foreach ($topicIds as $index => $topicId) {
            $key = ':feed_read_topic_' . $index;
            $readPlaceholders[] = $key;
            $readParams[$key] = $topicId;
        }
        $readStmt = $pdo->prepare('SELECT topic_id, last_read_message_id FROM chat_topic_followers WHERE user_id = :feed_read_user_id AND topic_id IN (' . implode(', ', $readPlaceholders) . ')');
        $readStmt->execute($readParams);
        foreach ($readStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $readRow) {
            $lastReadByTopic[(int) ($readRow['topic_id'] ?? 0)] = (int) ($readRow['last_read_message_id'] ?? 0);
        }
    }
    $feed = [];

    foreach ($topics as $topic) {
        $topicId = (int) ($topic['id'] ?? 0);
        if ($topicId <= 0) {
            continue;
        }
        $messages = $messagesByTopic[$topicId] ?? [];
        $lastReadMessageId = $lastReadByTopic[$topicId] ?? 0;

        foreach ($messages as &$message) {
            $messageId = (int) ($message['id'] ?? 0);
            $isOwn = ((int) ($message['actor']['id'] ?? 0)) === $viewerId
                && (string) ($message['actor']['type'] ?? '') === 'user';
            $message['meta']['is_own'] = $isOwn;
            $message['meta']['is_unread'] = !$isOwn && $messageId > $lastReadMessageId;
        }
        unset($message);

        $publication = null;
        $replies = [];
        foreach ($messages as $message) {
            if ($publication === null && (int) ($message['message_seq'] ?? 0) === 1) {
                $publication = $message;
                continue;
            }
            $replies[] = $message;
        }
        if ($publication === null && !empty($messages)) {
            $publication = array_shift($messages);
            $replies = $messages;
        }
        if (count($replies) > $replyLimit) {
            $replies = array_slice($replies, -$replyLimit);
        }

        $topic['hashtags'] = corechat_extract_title_hashtags((string) ($topic['title'] ?? ''));

        $feed[] = [
            'topic' => $topic,
            'publication' => $publication,
            'replies' => array_values($replies),
            'reply_count' => max(0, (int) ($topic['message_count'] ?? 0) - ($publication ? 1 : 0)),
            'has_more_replies' => count($replies) < max(0, (int) ($topic['message_count'] ?? 0) - ($publication ? 1 : 0)),
        ];
    }

    return [
        'ok' => true,
        'channel' => [
            'id' => $channelId,
            'name' => (string) ($channel['name'] ?? ''),
            'slug' => (string) ($channel['slug'] ?? ''),
            'description' => (string) ($channel['description'] ?? ''),
            'channel_kind' => (string) ($channel['channel_kind'] ?? 'team'),
        ],
        'feed' => $feed,
        'tags' => corechat_fetch_channel_tag_cloud($pdo, $channelId, $allTopics),
        'paging' => [
            'page' => $page,
            'per_page' => $topicLimit,
            'has_more' => count($allTopics) > (($page - 1) * $topicLimit) + count($topics),
        ],
    ];
}

function corechat_paginate_messages(array $messages, int $limit): array
{
    $limit = max(1, min(100, $limit));
    $hasOlder = count($messages) > $limit;
    if ($hasOlder) {
        array_shift($messages);
    }
    return [
        'messages' => array_values($messages),
        'has_older' => $hasOlder,
        'before_message_id' => !empty($messages) ? (int) ($messages[0]['id'] ?? 0) : null,
    ];
}

function corechat_fetch_topic_hashtag_cloud(PDO $pdo, int $topicId, int $limit = 18): array
{
    if ($topicId <= 0 || !corechat_table_exists($pdo, 'chat_message_hashtags') || !corechat_table_exists($pdo, 'chat_hashtags')) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    $stmt = $pdo->prepare("
        SELECT h.id, h.slug, h.label, COUNT(*) AS usage_count
        FROM chat_message_hashtags mh
        INNER JOIN chat_hashtags h ON h.id = mh.hashtag_id
        WHERE mh.topic_id = :topic_id
        GROUP BY h.id, h.slug, h.label
        ORDER BY usage_count DESC, h.label ASC
        LIMIT {$limit}
    ");
    $stmt->execute([':topic_id' => $topicId]);
    return array_map(static fn(array $row): array => [
        'id' => (int) ($row['id'] ?? 0),
        'slug' => (string) ($row['slug'] ?? ''),
        'label' => (string) ($row['label'] ?? ''),
        'usage_count' => (int) ($row['usage_count'] ?? 0),
    ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

function corechat_find_hashtag_by_slug(PDO $pdo, string $slug): ?array
{
    $slug = corechat_hashtag_slugify($slug);
    if ($slug === '' || !corechat_table_exists($pdo, 'chat_hashtags')) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, slug, label FROM chat_hashtags WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    return [
        'id' => (int) ($row['id'] ?? 0),
        'slug' => (string) ($row['slug'] ?? ''),
        'label' => (string) ($row['label'] ?? ''),
    ];
}

function corechat_fetch_hashtag_messages(PDO $pdo, array $viewer, int $topicId, string $tagSlug, string $scope = 'topic', int $limit = 80): array
{
    $tag = corechat_find_hashtag_by_slug($pdo, $tagSlug);
    if ($tag === null) {
        return [];
    }
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return [];
    }

    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $scope = in_array($scope, ['topic', 'channel', 'global'], true) ? $scope : 'topic';
    $limit = max(1, min(120, $limit));
    $hasSupports = corechat_table_exists($pdo, 'chat_message_supports');
    $hasFavorites = corechat_table_exists($pdo, 'chat_message_favorites');

    $sql = "
        SELECT m.*, u.name AS user_name, u.email AS user_email, u.avatar_style, u.avatar_seed, g.name AS user_group_name,
               t.title AS topic_title, c.slug AS channel_slug, c.visibility, c.group_id, c.created_by_user_id
        " . ($hasSupports ? ", (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id) AS support_count, (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id AND user_id = :user_reaction_id) AS is_supported" : "") . "
        " . ($hasFavorites ? ", (SELECT COUNT(*) FROM chat_message_favorites WHERE message_id = m.id AND user_id = :user_favorite_id) AS is_favorite" : "") . "
        FROM chat_message_hashtags mh
        INNER JOIN chat_hashtags h ON h.id = mh.hashtag_id
        INNER JOIN chat_messages m ON m.id = mh.message_id
        INNER JOIN chat_topics t ON t.id = m.topic_id
        INNER JOIN chat_channels c ON c.id = m.channel_id
        LEFT JOIN users u ON u.id = m.user_id
        LEFT JOIN groups g ON g.id = u.group_id
        WHERE h.slug = :tag_slug
          AND m.is_deleted = 0
    ";
    $params = [':tag_slug' => $tag['slug']];
    if ($hasSupports) {
        $params[':user_reaction_id'] = $viewerId;
    }
    if ($hasFavorites) {
        $params[':user_favorite_id'] = $viewerId;
    }
    if ($scope === 'topic') {
        $sql .= ' AND m.topic_id = :topic_id';
        $params[':topic_id'] = $topicId;
    } elseif ($scope === 'channel') {
        $sql .= ' AND m.channel_id = :channel_id';
        $params[':channel_id'] = (int) ($topic['channel_id'] ?? 0);
    }
    $sql .= ' ORDER BY m.created_at DESC, m.id DESC LIMIT ' . ($scope === 'global' ? max(200, $limit * 3) : $limit);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $rows = array_values(array_filter($rows, static function (array $row) use ($viewerId, $groupId, $pdo): bool {
        return corechat_user_can_access_channel_row($row, $viewerId, $groupId, $pdo);
    }));
    if ($scope === 'global' && count($rows) > $limit) {
        $rows = array_slice($rows, 0, $limit);
    }
    $rows = array_reverse($rows);
    return corechat_hydrate_message_rows($pdo, $rows);
}

function corechat_fetch_hashtag_related_topics(PDO $pdo, array $viewer, int $topicId, string $tagSlug, string $scope = 'topic', int $limit = 12): array
{
    $tag = corechat_find_hashtag_by_slug($pdo, $tagSlug);
    if ($tag === null || $scope === 'topic' || !corechat_table_exists($pdo, 'chat_message_hashtags')) {
        return [];
    }
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return [];
    }
    $scope = in_array($scope, ['channel', 'global'], true) ? $scope : 'channel';
    $limit = max(1, min(30, $limit));
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);

    $sql = "
        SELECT t.id, t.title, t.status, t.channel_id, c.slug AS channel_slug, c.visibility, c.group_id, c.created_by_user_id,
               COUNT(*) AS matched_messages, MAX(m.created_at) AS last_matched_at
        FROM chat_message_hashtags mh
        INNER JOIN chat_hashtags h ON h.id = mh.hashtag_id
        INNER JOIN chat_messages m ON m.id = mh.message_id
        INNER JOIN chat_topics t ON t.id = m.topic_id
        INNER JOIN chat_channels c ON c.id = t.channel_id
        WHERE h.slug = :tag_slug
          AND m.is_deleted = 0
    ";
    $params = [':tag_slug' => $tag['slug']];
    if ($scope === 'channel') {
        $sql .= ' AND t.channel_id = :channel_id';
        $params[':channel_id'] = (int) ($topic['channel_id'] ?? 0);
    }
    $sql .= "
        GROUP BY t.id, t.title, t.status, t.channel_id, c.slug, c.visibility, c.group_id, c.created_by_user_id
        ORDER BY last_matched_at DESC
        LIMIT {$limit}
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $rows = array_values(array_filter($rows, static function (array $row) use ($viewerId, $groupId, $pdo): bool {
        return corechat_user_can_access_channel_row($row, $viewerId, $groupId, $pdo);
    }));
    return array_map(static fn(array $row): array => [
        'id' => (int) ($row['id'] ?? 0),
        'title' => (string) ($row['title'] ?? ''),
        'status' => (string) ($row['status'] ?? 'open'),
        'channel_id' => (int) ($row['channel_id'] ?? 0),
        'channel_slug' => (string) ($row['channel_slug'] ?? ''),
        'matched_messages' => (int) ($row['matched_messages'] ?? 0),
        'last_matched_at' => (string) ($row['last_matched_at'] ?? ''),
    ], $rows);
}

function corechat_search_messages(PDO $pdo, array $viewer, int $topicId, string $query, string $scope = 'topic', int $limit = 80): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return [];
    }

    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $scope = in_array($scope, ['topic', 'channel', 'global'], true) ? $scope : 'topic';
    $limit = max(1, min(120, $limit));
    $hasSupports = corechat_table_exists($pdo, 'chat_message_supports');
    $hasFavorites = corechat_table_exists($pdo, 'chat_message_favorites');
    $needle = '%' . mb_strtolower($query) . '%';

    $sql = "
        SELECT m.*, u.name AS user_name, u.email AS user_email, u.avatar_style, u.avatar_seed, g.name AS user_group_name,
               t.title AS topic_title, c.slug AS channel_slug, c.visibility, c.group_id, c.created_by_user_id
        " . ($hasSupports ? ", (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id) AS support_count, (SELECT COUNT(*) FROM chat_message_supports WHERE message_id = m.id AND user_id = :user_reaction_id) AS is_supported" : "") . "
        " . ($hasFavorites ? ", (SELECT COUNT(*) FROM chat_message_favorites WHERE message_id = m.id AND user_id = :user_favorite_id) AS is_favorite" : "") . "
        FROM chat_messages m
        INNER JOIN chat_topics t ON t.id = m.topic_id
        INNER JOIN chat_channels c ON c.id = m.channel_id
        LEFT JOIN users u ON u.id = m.user_id
        LEFT JOIN groups g ON g.id = u.group_id
        WHERE m.is_deleted = 0
          AND LOWER(COALESCE(m.body_text, '')) LIKE :needle
    ";
    $params = [':needle' => $needle];
    if ($hasSupports) {
        $params[':user_reaction_id'] = $viewerId;
    }
    if ($hasFavorites) {
        $params[':user_favorite_id'] = $viewerId;
    }
    if ($scope === 'topic') {
        $sql .= ' AND m.topic_id = :topic_id';
        $params[':topic_id'] = $topicId;
    } elseif ($scope === 'channel') {
        $sql .= ' AND m.channel_id = :channel_id';
        $params[':channel_id'] = (int) ($topic['channel_id'] ?? 0);
    }
    $sql .= ' ORDER BY m.created_at DESC, m.id DESC LIMIT ' . ($scope === 'global' ? max(200, $limit * 3) : $limit);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $rows = array_values(array_filter($rows, static function (array $row) use ($viewerId, $groupId, $pdo): bool {
        return corechat_user_can_access_channel_row($row, $viewerId, $groupId, $pdo);
    }));
    if ($scope === 'global' && count($rows) > $limit) {
        $rows = array_slice($rows, 0, $limit);
    }
    $rows = array_reverse($rows);
    return corechat_hydrate_message_rows($pdo, $rows);
}

function corechat_search_related_topics(PDO $pdo, array $viewer, int $topicId, string $query, string $scope = 'topic', int $limit = 12): array
{
    $query = trim($query);
    if ($query === '' || $scope === 'topic') {
        return [];
    }
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return [];
    }
    $scope = in_array($scope, ['channel', 'global'], true) ? $scope : 'channel';
    $limit = max(1, min(30, $limit));
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $needle = '%' . mb_strtolower($query) . '%';

    $sql = "
        SELECT t.id, t.title, t.status, t.channel_id, c.slug AS channel_slug, c.visibility, c.group_id, c.created_by_user_id,
               COUNT(*) AS matched_messages, MAX(m.created_at) AS last_matched_at
        FROM chat_messages m
        INNER JOIN chat_topics t ON t.id = m.topic_id
        INNER JOIN chat_channels c ON c.id = t.channel_id
        WHERE m.is_deleted = 0
          AND LOWER(COALESCE(m.body_text, '')) LIKE :needle
    ";
    $params = [':needle' => $needle];
    if ($scope === 'channel') {
        $sql .= ' AND t.channel_id = :channel_id';
        $params[':channel_id'] = (int) ($topic['channel_id'] ?? 0);
    }
    $sql .= "
        GROUP BY t.id, t.title, t.status, t.channel_id, c.slug, c.visibility, c.group_id, c.created_by_user_id
        ORDER BY last_matched_at DESC
        LIMIT {$limit}
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $rows = array_values(array_filter($rows, static function (array $row) use ($viewerId, $groupId, $pdo): bool {
        return corechat_user_can_access_channel_row($row, $viewerId, $groupId, $pdo);
    }));
    return array_map(static fn(array $row): array => [
        'id' => (int) ($row['id'] ?? 0),
        'title' => (string) ($row['title'] ?? ''),
        'status' => (string) ($row['status'] ?? 'open'),
        'channel_id' => (int) ($row['channel_id'] ?? 0),
        'channel_slug' => (string) ($row['channel_slug'] ?? ''),
        'matched_messages' => (int) ($row['matched_messages'] ?? 0),
        'last_matched_at' => (string) ($row['last_matched_at'] ?? ''),
    ], $rows);
}

function corechat_hashtag_lookup(PDO $pdo, string $query, int $limit = 8): array
{
    if (!corechat_table_exists($pdo, 'chat_hashtags')) {
        return ['ok' => true, 'items' => []];
    }
    $query = trim($query);
    $slugQuery = corechat_hashtag_slugify($query);
    $limit = max(4, min(12, $limit));
    $items = [];

    if ($slugQuery !== '') {
        $stmt = $pdo->prepare("
            SELECT h.id, h.slug, h.label, COUNT(mh.id) AS usage_count
            FROM chat_hashtags h
            LEFT JOIN chat_message_hashtags mh ON mh.hashtag_id = h.id
            WHERE h.slug LIKE :needle OR h.label LIKE :label_needle
            GROUP BY h.id, h.slug, h.label
            ORDER BY usage_count DESC, h.label ASC
            LIMIT {$limit}
        ");
        $stmt->execute([
            ':needle' => $slugQuery . '%',
            ':label_needle' => '#%' . $query . '%',
        ]);
        $items = array_map(static fn(array $row): array => [
            'id' => (int) ($row['id'] ?? 0),
            'slug' => (string) ($row['slug'] ?? ''),
            'label' => (string) ($row['label'] ?? ''),
            'subtitle' => ((int) ($row['usage_count'] ?? 0)) > 0 ? ((int) $row['usage_count']) . ' mensajes etiquetados' : 'Hashtag existente',
            'kind' => 'hashtag',
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    $hasExact = false;
    foreach ($items as $item) {
        if ((string) ($item['slug'] ?? '') === $slugQuery) {
            $hasExact = true;
            break;
        }
    }
    if ($slugQuery !== '' && !$hasExact) {
        array_unshift($items, [
            'id' => 0,
            'slug' => $slugQuery,
            'label' => corechat_hashtag_label_from_slug($slugQuery),
            'subtitle' => 'Crear hashtag nuevo',
            'kind' => 'hashtag-create',
        ]);
    }

    return ['ok' => true, 'items' => array_slice($items, 0, $limit)];
}

function corechat_extract_text(array $doc): string
{
    $parts = [];
    $walker = static function ($node) use (&$parts, &$walker): void {
        if (!is_array($node)) {
            return;
        }
        $type = (string) ($node['type'] ?? '');
        if ($type === 'text') {
            $parts[] = (string) ($node['text'] ?? '');
            return;
        }
        if ($type === 'mentionEntity') {
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $parts[] = (string) ($attrs['label'] ?? '@mention');
            return;
        }
        if ($type === 'hashtagEntity') {
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $parts[] = (string) ($attrs['label'] ?? '#tag');
            return;
        }
        if ($type === 'hardBreak') {
            $parts[] = "\n";
            return;
        }
        if ($type === 'remoteImage') {
            $parts[] = '[Imagen]';
            $parts[] = "\n";
            return;
        }
        if ($type === 'youtubeEmbed') {
            $parts[] = '[Video YouTube]';
            $parts[] = "\n";
            return;
        }
        foreach ((array) ($node['content'] ?? []) as $child) {
            $walker($child);
        }
        if (in_array($type, ['paragraph', 'heading', 'blockquote', 'codeBlock', 'listItem'], true)) {
            $parts[] = "\n";
        }
    };
    $walker($doc);
    $text = trim(preg_replace("/\n{3,}/", "\n\n", implode('', $parts)) ?? '');
    return $text;
}

function corechat_build_paragraph_doc_from_text(string $text): array
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
    if ($text === '') {
        return ['type' => 'doc', 'content' => []];
    }

    $content = [];
    foreach ((preg_split("/\n{2,}/", $text) ?: []) as $paragraph) {
        $paragraph = trim($paragraph);
        if ($paragraph === '') {
            continue;
        }
        $content[] = [
            'type' => 'paragraph',
            'content' => [
                [
                    'type' => 'text',
                    'text' => $paragraph,
                ],
            ],
        ];
    }

    return ['type' => 'doc', 'content' => $content];
}

function corechat_render_hashtag_anchor(string $raw): string
{
    $slug = corechat_hashtag_slugify($raw);
    if ($slug === '') {
        return htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');
    }
    $label = corechat_hashtag_label_from_slug($slug);
    return '<a href="#" class="corechat-inline-hashtag" data-hashtag-slug="' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '" data-hashtag-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
}

function corechat_render_text_with_hashtags(string $text): string
{
    $pattern = '/(?<![\\p{L}\\p{N}_-])#([\\p{L}\\p{N}_-]{2,60})/u';
    $offset = 0;
    $html = '';
    if (!preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
    foreach ($matches[0] as $match) {
        $raw = (string) ($match[0] ?? '');
        $position = (int) ($match[1] ?? 0);
        $html .= htmlspecialchars(substr($text, $offset, $position - $offset), ENT_QUOTES, 'UTF-8');
        $html .= corechat_render_hashtag_anchor($raw);
        $offset = $position + strlen($raw);
    }
    $html .= htmlspecialchars(substr($text, $offset), ENT_QUOTES, 'UTF-8');
    return $html;
}

function corechat_normalize_remote_media_url(string $url): string
{
    $candidate = trim($url);
    if ($candidate === '') {
        return '';
    }
    $candidate = str_replace(' ', '%20', $candidate);
    if (!filter_var($candidate, FILTER_VALIDATE_URL)) {
        return '';
    }
    $parts = parse_url($candidate);
    if (!is_array($parts)) {
        return '';
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }
    return $candidate;
}

function corechat_normalize_remote_image_url(string $url): string
{
    $candidate = corechat_normalize_remote_media_url($url);
    if ($candidate === '') {
        return '';
    }
    $path = (string) parse_url($candidate, PHP_URL_PATH);
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
        return '';
    }
    return $candidate;
}

function corechat_parse_youtube_url(string $url): ?array
{
    $candidate = corechat_normalize_remote_media_url($url);
    if ($candidate === '') {
        return null;
    }

    $parts = parse_url($candidate);
    if (!is_array($parts)) {
        return null;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    $host = preg_replace('/^www\./', '', $host ?? '') ?? '';
    $path = trim((string) ($parts['path'] ?? ''), '/');
    parse_str((string) ($parts['query'] ?? ''), $query);

    $videoId = '';
    if ($host === 'youtu.be') {
        $segments = $path !== '' ? explode('/', $path) : [];
        $videoId = (string) ($segments[0] ?? '');
    } elseif (in_array($host, ['youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com'], true)) {
        if ($path === 'watch') {
            $videoId = (string) ($query['v'] ?? '');
        } else {
            $segments = $path !== '' ? explode('/', $path) : [];
            if (isset($segments[0], $segments[1]) && in_array($segments[0], ['embed', 'shorts', 'live'], true)) {
                $videoId = (string) $segments[1];
            }
        }
    }

    $videoId = trim($videoId);
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return null;
    }

    return [
        'video_id' => $videoId,
        'watch_url' => 'https://www.youtube.com/watch?v=' . $videoId,
        'embed_url' => 'https://www.youtube-nocookie.com/embed/' . $videoId,
    ];
}

function corechat_doc_has_renderable_content(array $doc): bool
{
    $hasRenderable = false;
    $walker = static function ($node) use (&$hasRenderable, &$walker): void {
        if ($hasRenderable || !is_array($node)) {
            return;
        }
        $type = (string) ($node['type'] ?? '');
        if ($type === 'text' && trim((string) ($node['text'] ?? '')) !== '') {
            $hasRenderable = true;
            return;
        }
        if ($type === 'mentionEntity') {
            $hasRenderable = true;
            return;
        }
        if ($type === 'hashtagEntity') {
            $hasRenderable = true;
            return;
        }
        if ($type === 'remoteImage' && corechat_normalize_remote_image_url((string) (($node['attrs'] ?? [])['src'] ?? '')) !== '') {
            $hasRenderable = true;
            return;
        }
        if ($type === 'youtubeEmbed' && corechat_parse_youtube_url((string) (($node['attrs'] ?? [])['src'] ?? '')) !== null) {
            $hasRenderable = true;
            return;
        }
        foreach ((array) ($node['content'] ?? []) as $child) {
            $walker($child);
        }
    };
    $walker($doc);
    return $hasRenderable;
}

function corechat_render_inline_node(array $node): string
{
    $type = (string) ($node['type'] ?? '');
    if ($type === 'text') {
        $text = corechat_render_text_with_hashtags((string) ($node['text'] ?? ''));
        foreach ((array) ($node['marks'] ?? []) as $mark) {
            $markType = (string) ($mark['type'] ?? '');
            if ($markType === 'bold') {
                $text = '<strong>' . $text . '</strong>';
            } elseif ($markType === 'italic') {
                $text = '<em>' . $text . '</em>';
            } elseif ($markType === 'code') {
                $text = '<code>' . $text . '</code>';
            }
        }
        return $text;
    }

    if ($type === 'mentionEntity') {
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $label = htmlspecialchars((string) ($attrs['label'] ?? '@mention'), ENT_QUOTES, 'UTF-8');
        $entityType = htmlspecialchars((string) ($attrs['entityType'] ?? ''), ENT_QUOTES, 'UTF-8');
        $entityId = (int) ($attrs['entityId'] ?? 0);
        $kind = htmlspecialchars((string) ($attrs['kind'] ?? 'entity'), ENT_QUOTES, 'UTF-8');
        $href = trim((string) ($attrs['href'] ?? ''));
        $typeLabel = trim((string) ($attrs['typeLabel'] ?? ''));
        $subtitle = trim((string) ($attrs['subtitle'] ?? ''));
        $tooltipContent = trim((string) ($attrs['tooltipContent'] ?? ''));
        if ($tooltipContent === '') {
            $tooltipContent = trim(($typeLabel !== '' ? $typeLabel . ' · ' : '') . preg_replace('/^@/u', '', html_entity_decode($label, ENT_QUOTES, 'UTF-8')) . ($subtitle !== '' ? ' · ' . $subtitle : ''));
        }
        $class = $kind === 'user' ? 'corechat-inline-mention corechat-inline-mention--user' : 'corechat-inline-mention corechat-inline-mention--entity';
        $attrsHtml = ' class="' . $class . '" data-entity-type="' . $entityType . '" data-entity-id="' . $entityId . '" data-mention-kind="' . $kind . '"';
        if ($typeLabel !== '') {
            $attrsHtml .= ' data-mention-type-label="' . htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8') . '"';
        }
        if ($tooltipContent !== '') {
            $attrsHtml .= ' data-core-pines-tooltip="1" data-tooltip-placement="top" data-tooltip-content="' . htmlspecialchars($tooltipContent, ENT_QUOTES, 'UTF-8') . '"';
        }
        if ($href !== '') {
            return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"' . $attrsHtml . '>' . $label . '</a>';
        }
        return '<span' . $attrsHtml . '>' . $label . '</span>';
    }

    if ($type === 'hashtagEntity') {
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $slug = corechat_hashtag_slugify((string) ($attrs['slug'] ?? $attrs['label'] ?? ''));
        $label = corechat_hashtag_canonical_label((string) ($attrs['label'] ?? ('#' . $slug)));
        if ($slug === '' || $label === '') {
            return '';
        }
        return '<a href="#" class="corechat-inline-hashtag" data-hashtag-slug="' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '" data-hashtag-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
    }

    if ($type === 'hardBreak') {
        return '<br>';
    }

    $content = '';
    foreach ((array) ($node['content'] ?? []) as $child) {
        $content .= corechat_render_inline_node((array) $child);
    }
    return $content;
}

function corechat_render_block_node(array $node): string
{
    $type = (string) ($node['type'] ?? '');
    $content = '';
    foreach ((array) ($node['content'] ?? []) as $child) {
        $content .= in_array((string) ($child['type'] ?? ''), ['paragraph', 'bulletList', 'orderedList', 'blockquote', 'codeBlock', 'heading', 'listItem'], true)
            ? corechat_render_block_node((array) $child)
            : corechat_render_inline_node((array) $child);
    }

    return match ($type) {
        'paragraph' => '<p>' . $content . '</p>',
        'heading' => '<h3>' . $content . '</h3>',
        'blockquote' => '<blockquote>' . $content . '</blockquote>',
        'bulletList' => '<ul>' . $content . '</ul>',
        'orderedList' => '<ol>' . $content . '</ol>',
        'listItem' => '<li>' . $content . '</li>',
        'codeBlock' => '<pre><code>' . htmlspecialchars(corechat_extract_text($node), ENT_QUOTES, 'UTF-8') . '</code></pre>',
        'remoteImage' => (static function (array $node): string {
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $src = corechat_normalize_remote_image_url((string) ($attrs['src'] ?? ''));
            if ($src === '') {
                return '';
            }
            $safeSrc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
            return '<figure class="corechat-media-embed corechat-media-embed--image">'
                . '<a class="corechat-media-embed__frame" href="' . $safeSrc . '" target="_blank" rel="noopener noreferrer nofollow">'
                . '<img class="corechat-media-embed__image" src="' . $safeSrc . '" alt="Imagen compartida en el chat" loading="lazy">'
                . '</a>'
                . '<figcaption class="corechat-media-embed__meta"><a href="' . $safeSrc . '" target="_blank" rel="noopener noreferrer nofollow">Ver imagen completa</a></figcaption>'
                . '</figure>';
        })($node),
        'youtubeEmbed' => (static function (array $node): string {
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $youtube = corechat_parse_youtube_url((string) ($attrs['src'] ?? ''));
            if ($youtube === null) {
                return '';
            }
            $embedUrl = htmlspecialchars((string) $youtube['embed_url'], ENT_QUOTES, 'UTF-8');
            $watchUrl = htmlspecialchars((string) $youtube['watch_url'], ENT_QUOTES, 'UTF-8');
            return '<figure class="corechat-media-embed corechat-media-embed--youtube">'
                . '<div class="corechat-media-embed__frame corechat-media-embed__frame--video">'
                . '<iframe class="corechat-media-embed__iframe" src="' . $embedUrl . '" title="Video de YouTube compartido en el chat" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>'
                . '</div>'
                . '<figcaption class="corechat-media-embed__meta"><a href="' . $watchUrl . '" target="_blank" rel="noopener noreferrer nofollow">Abrir en YouTube</a></figcaption>'
                . '</figure>';
        })($node),
        default => $content,
    };
}

function corechat_render_html(array $doc): string
{
    $html = '';
    foreach ((array) ($doc['content'] ?? []) as $node) {
        $html .= corechat_render_block_node((array) $node);
    }
    return $html !== '' ? $html : '<p></p>';
}

function corechat_normalize_mentions(array $doc): array
{
    $mentions = [];
    $walker = static function ($node) use (&$mentions, &$walker): void {
        if (!is_array($node)) {
            return;
        }
        if ((string) ($node['type'] ?? '') === 'mentionEntity') {
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $kind = (string) ($attrs['kind'] ?? 'entity');
            if ($kind === 'user') {
                $mentions[] = [
                    'mention_type' => 'user',
                    'mentioned_user_id' => (int) ($attrs['entityId'] ?? 0),
                    'entity_type' => 'user',
                    'entity_id' => (int) ($attrs['entityId'] ?? 0),
                    'entity_label' => (string) ($attrs['label'] ?? '@usuario'),
                    'entity_url' => (string) ($attrs['href'] ?? ''),
                    'version_token' => (string) ($attrs['versionToken'] ?? ''),
                ];
            } else {
                $mentions[] = [
                    'mention_type' => 'entity',
                    'mentioned_user_id' => null,
                    'entity_type' => (string) ($attrs['entityType'] ?? ''),
                    'entity_id' => (int) ($attrs['entityId'] ?? 0),
                    'entity_label' => (string) ($attrs['label'] ?? '@entidad'),
                    'entity_url' => (string) ($attrs['href'] ?? ''),
                    'version_token' => (string) ($attrs['versionToken'] ?? ''),
                ];
            }
        }
        foreach ((array) ($node['content'] ?? []) as $child) {
            $walker($child);
        }
    };
    $walker($doc);
    return array_values(array_filter($mentions, static function (array $mention): bool {
        return ($mention['mention_type'] === 'user' && (int) $mention['mentioned_user_id'] > 0)
            || ($mention['mention_type'] === 'entity' && $mention['entity_type'] !== '' && (int) $mention['entity_id'] > 0);
    }));
}

function corechat_next_message_seq(PDO $pdo, int $topicId): int
{
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(message_seq), 0) FROM chat_messages WHERE topic_id = :topic_id');
    $stmt->execute([':topic_id' => $topicId]);
    return ((int) $stmt->fetchColumn()) + 1;
}

function corechat_unique_topic_key(PDO $pdo, int $channelId, string $title, int $ignoreTopicId = 0): string
{
    $baseKey = corechat_slugify($title);
    $candidate = $baseKey;
    $suffix = 2;

    while (true) {
        $sql = 'SELECT 1 FROM chat_topics WHERE channel_id = :channel_id AND topic_key = :topic_key';
        $params = [
            ':channel_id' => $channelId,
            ':topic_key' => $candidate,
        ];
        if ($ignoreTopicId > 0) {
            $sql .= ' AND id <> :ignore_topic_id';
            $params[':ignore_topic_id'] = $ignoreTopicId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if (!$stmt->fetchColumn()) {
            return $candidate;
        }
        $candidate = $baseKey . '-' . $suffix;
        $suffix++;
    }
}

function corechat_unique_channel_slug(PDO $pdo, string $title, int $ignoreChannelId = 0): string
{
    $baseSlug = corechat_slugify($title);
    $candidate = $baseSlug;
    $suffix = 2;

    while (true) {
        $sql = 'SELECT 1 FROM chat_channels WHERE slug = :slug';
        $params = [':slug' => $candidate];
        if ($ignoreChannelId > 0) {
            $sql .= ' AND id <> :ignore_channel_id';
            $params[':ignore_channel_id'] = $ignoreChannelId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if (!$stmt->fetchColumn()) {
            return $candidate;
        }

        $candidate = $baseSlug . '-' . $suffix;
        $suffix++;
    }
}

function corechat_insert_mentions(PDO $pdo, int $messageId, array $mentions): void
{
    if ($messageId <= 0 || empty($mentions) || !corechat_table_exists($pdo, 'chat_mentions')) {
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

    $insertMention = $pdo->prepare("
        INSERT INTO chat_mentions (message_id, mention_type, mentioned_user_id, entity_type, entity_id, entity_label, entity_url, version_token, mention_status, created_at)
        VALUES (:message_id, :mention_type, :mentioned_user_id, :entity_type, :entity_id, :entity_label, :entity_url, :version_token, 'active', CURRENT_TIMESTAMP)
    ");
    $insertEntityLink = corechat_table_exists($pdo, 'chat_entity_links')
        ? $pdo->prepare($driver === 'sqlite'
            ? "
                INSERT OR IGNORE INTO chat_entity_links (message_id, entity_type, entity_id, relation_kind, entity_label, entity_url, version_token, snapshot_json, created_at)
                VALUES (:message_id, :entity_type, :entity_id, 'mention', :entity_label, :entity_url, :version_token, NULL, CURRENT_TIMESTAMP)
            "
            : "
                INSERT IGNORE INTO chat_entity_links (message_id, entity_type, entity_id, relation_kind, entity_label, entity_url, version_token, snapshot_json, created_at)
                VALUES (:message_id, :entity_type, :entity_id, 'mention', :entity_label, :entity_url, :version_token, NULL, CURRENT_TIMESTAMP)
            "
        )
        : null;

    foreach ($mentions as $mention) {
        $insertMention->execute([
            ':message_id' => $messageId,
            ':mention_type' => (string) $mention['mention_type'],
            ':mentioned_user_id' => $mention['mentioned_user_id'] ?: null,
            ':entity_type' => (string) ($mention['entity_type'] ?? ''),
            ':entity_id' => (int) ($mention['entity_id'] ?? 0) ?: null,
            ':entity_label' => (string) ($mention['entity_label'] ?? ''),
            ':entity_url' => (string) ($mention['entity_url'] ?? ''),
            ':version_token' => (string) ($mention['version_token'] ?? ''),
        ]);

        if ($insertEntityLink && (string) ($mention['entity_type'] ?? '') !== '' && (int) ($mention['entity_id'] ?? 0) > 0) {
            $insertEntityLink->execute([
                ':message_id' => $messageId,
                ':entity_type' => (string) $mention['entity_type'],
                ':entity_id' => (int) $mention['entity_id'],
                ':entity_label' => (string) ($mention['entity_label'] ?? ''),
                ':entity_url' => (string) ($mention['entity_url'] ?? ''),
                ':version_token' => (string) ($mention['version_token'] ?? ''),
            ]);
        }
    }
}

function corechat_collect_user_mentions(array $mentions, int $actorUserId = 0): array
{
    $userIds = [];
    foreach ($mentions as $mention) {
        if ((string) ($mention['mention_type'] ?? '') !== 'user') {
            continue;
        }
        $mentionedUserId = (int) ($mention['mentioned_user_id'] ?? 0);
        if ($mentionedUserId <= 0 || $mentionedUserId === $actorUserId) {
            continue;
        }
        $userIds[$mentionedUserId] = $mentionedUserId;
    }
    return array_values($userIds);
}

function corechat_fetch_users_by_ids(PDO $pdo, array $userIds): array
{
    $userIds = array_values(array_filter(array_map('intval', $userIds), static fn(int $userId): bool => $userId > 0));
    if (empty($userIds) || !corechat_table_exists($pdo, 'users')) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($userIds), '?'));
    $stmt = $pdo->prepare("
        SELECT users.id, users.name, users.email, users.status, groups.name AS group_name
        FROM users
        LEFT JOIN groups ON groups.id = users.group_id
        WHERE users.id IN ($placeholders)
          AND users.status = 'active'
    ");
    $stmt->execute($userIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $indexed = [];
    foreach ($rows as $row) {
        $indexed[(int) ($row['id'] ?? 0)] = $row;
    }
    return $indexed;
}

function corechat_message_excerpt(string $text, int $limit = 220): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    if ($text === '') {
        return 'Te han mencionado en un mensaje de CoreChat.';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr') && mb_strlen($text) > $limit) {
        return rtrim(mb_substr($text, 0, $limit - 1)) . '…';
    }
    if (strlen($text) > $limit) {
        return rtrim(substr($text, 0, $limit - 3)) . '...';
    }
    return $text;
}

function corechat_queue_user_mention_notifications(PDO $pdo, array $viewer, array $topic, int $messageId, array $mentions): array
{
    $actorUserId = (int) ($viewer['id'] ?? 0);
    $recipientIds = corechat_collect_user_mentions($mentions, $actorUserId);
    if (empty($recipientIds)) {
        return [];
    }

    $channelId = (int) ($topic['channel_id'] ?? 0);
    $topicId = (int) ($topic['id'] ?? 0);
    if ($topicId <= 0) {
        return [];
    }

    $recipients = corechat_fetch_users_by_ids($pdo, $recipientIds);
    if (empty($recipients)) {
        return [];
    }

    if (corechat_table_exists($pdo, 'chat_notifications')) {
        $insertNotification = $pdo->prepare("
            INSERT INTO chat_notifications (user_id, channel_id, topic_id, message_id, notification_type, is_read, read_at, created_at)
            VALUES (:user_id, :channel_id, :topic_id, :message_id, 'mention', 0, NULL, CURRENT_TIMESTAMP)
        ");
        foreach (array_keys($recipients) as $recipientId) {
            $insertNotification->execute([
                ':user_id' => $recipientId,
                ':channel_id' => $channelId > 0 ? $channelId : null,
                ':topic_id' => $topicId,
                ':message_id' => $messageId,
            ]);
        }
    }

    if (function_exists('core_notify')) {
        $actorName = trim((string) ($viewer['name'] ?? 'Un usuario'));
        $topicTitle = trim((string) ($topic['title'] ?? 'Topic sin título'));
        $href = corechat_internal_url('router.php', [
            'view' => 'corechat',
            'channel_id' => $channelId,
            'topic_id' => $topicId,
        ]);
        $message = $actorName . ' te ha mencionado en CoreChat: ' . $topicTitle;
        foreach (array_keys($recipients) as $recipientId) {
            core_notify($recipientId, mb_substr($message, 0, 255, 'UTF-8'), 'info', mb_substr($href, 0, 255, 'UTF-8'), [
                'source' => 'corechat:mention',
                'topic_id' => $topicId,
            ]);
        }
    }

    return array_values($recipients);
}

function corechat_send_user_mention_emails(PDO $pdo, array $recipients, array $viewer, array $topic, string $messageText, string $permalink): void
{
    if (empty($recipients) || !function_exists('smtp_mailer_transactional_send')) {
        return;
    }

    $actorName = trim((string) ($viewer['name'] ?? 'Un usuario'));
    $topicTitle = trim((string) ($topic['title'] ?? 'Topic sin título'));
    $channelSlug = trim((string) ($topic['channel_slug'] ?? ''));
    $excerpt = corechat_message_excerpt($messageText);
    $absoluteUrl = corechat_absolute_url($permalink);
    $textBody = $actorName . ' te ha mencionado en CoreChat.' . "\n\n"
        . 'Topic: ' . $topicTitle . ($channelSlug !== '' ? ' (#' . $channelSlug . ')' : '') . "\n"
        . 'Mensaje: ' . $excerpt . "\n\n"
        . 'Abrir conversación: ' . $absoluteUrl;
    $htmlBody = system_mail_render($pdo, [
        'eyebrow' => 'CoreChat',
        'title' => 'Te han mencionado en una conversación',
        'lead' => $actorName . ' te ha mencionado en CoreChat.',
        'accent' => '#2563eb',
        'accent_soft' => '#eff6ff',
        'summary_rows' => [
            ['label' => 'Conversación', 'value' => $topicTitle],
            ['label' => 'Canal', 'value' => $channelSlug !== '' ? '#' . $channelSlug : 'General'],
        ],
        'sections' => [[
            'title' => 'Mensaje',
            'content_html' => '<div style="white-space:pre-wrap;">' . system_mail_escape($excerpt) . '</div>',
        ]],
        'cta_label' => 'Abrir conversación',
        'cta_url' => $absoluteUrl,
        'footer_text' => 'Recibes este aviso porque te han mencionado en una conversación del CRM.',
    ]);
    $subject = $actorName . ' te ha mencionado en CoreChat';

    foreach ($recipients as $recipient) {
        $email = trim((string) ($recipient['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        smtp_mailer_transactional_send(
            $pdo,
            $email,
            $subject,
            $textBody,
            $htmlBody,
            trim((string) ($recipient['name'] ?? '')) !== '' ? (string) $recipient['name'] : null
        );
    }
}

function corechat_topic_detail_payload(PDO $pdo, array $viewer, int $topicId, string $tagSlug = '', string $tagScope = 'topic', string $search = '', int $beforeMessageId = 0): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_user_can_access_channel_row($topic, $viewerId, $groupId, $pdo)) {
        return ['ok' => false, 'error' => 'No tienes acceso a este topic.'];
    }

    $stmt = $pdo->prepare("SELECT last_read_message_id FROM chat_topic_followers WHERE topic_id = :topic_id AND user_id = :user_id LIMIT 1");
    $stmt->execute([':topic_id' => $topicId, ':user_id' => $viewerId]);
    $lastReadMessageId = (int) ($stmt->fetchColumn() ?: 0);
    $topicUnreadIndex = corechat_fetch_topic_unread_index($pdo, $viewerId, [$topicId]);
    $topicUnread = $topicUnreadIndex[$topicId] ?? ['unread_count' => 0, 'mention_count' => 0];

    $normalizedTagSlug = corechat_hashtag_slugify($tagSlug);
    $normalizedTagScope = in_array($tagScope, ['topic', 'channel', 'global'], true) ? $tagScope : 'topic';
    $normalizedSearch = trim($search);
    $activeTag = $normalizedTagSlug !== '' ? corechat_find_hashtag_by_slug($pdo, $normalizedTagSlug) : null;
    $relatedTopics = [];
    $searchFilter = [
        'active' => false,
        'query' => '',
        'scope' => 'topic',
    ];
    $paging = [
        'has_older' => false,
        'before_message_id' => null,
    ];
    if ($activeTag !== null) {
        $messages = corechat_fetch_hashtag_messages($pdo, $viewer, $topicId, $normalizedTagSlug, $normalizedTagScope, 80);
        $relatedTopics = corechat_fetch_hashtag_related_topics($pdo, $viewer, $topicId, (string) ($activeTag['slug'] ?? ''), $normalizedTagScope, 12);
    } elseif ($normalizedSearch !== '') {
        $messages = corechat_search_messages($pdo, $viewer, $topicId, $normalizedSearch, $normalizedTagScope, 80);
        $relatedTopics = corechat_search_related_topics($pdo, $viewer, $topicId, $normalizedSearch, $normalizedTagScope, 12);
        $searchFilter = [
            'active' => true,
            'query' => $normalizedSearch,
            'scope' => $normalizedTagScope,
        ];
    } else {
        $page = corechat_paginate_messages(corechat_fetch_topic_messages($pdo, $topicId, $viewerId, 60, $beforeMessageId), 60);
        $messages = $page['messages'];
        $paging = [
            'has_older' => (bool) ($page['has_older'] ?? false),
            'before_message_id' => $page['before_message_id'] ?? null,
        ];
    }
    foreach ($messages as &$message) {
        $messageId = (int) ($message['id'] ?? 0);
        $isOwn = ((int) ($message['actor']['id'] ?? 0)) === $viewerId && (string) ($message['actor']['type'] ?? '') === 'user';
        $message['meta']['is_own'] = $isOwn;
        $message['meta']['is_unread'] = !$isOwn && $normalizedTagScope === 'topic' && $activeTag === null && !$searchFilter['active'] && $messageId > $lastReadMessageId;
    }
    unset($message);

    $contextEntities = [];
    foreach ($messages as $messageRow) {
        foreach ((array) ($messageRow['mentions'] ?? []) as $mention) {
            if (($mention['type'] ?? '') !== 'entity') {
                continue;
            }
            $entityKey = ($mention['entity_type'] ?? '') . ':' . (int) ($mention['entity_id'] ?? 0);
            if ($entityKey === ':' || isset($contextEntities[$entityKey])) {
                continue;
            }
            $contextEntities[$entityKey] = [
                'entity_type' => (string) ($mention['entity_type'] ?? ''),
                'entity_id' => (int) ($mention['entity_id'] ?? 0),
                'label' => (string) ($mention['label'] ?? ''),
                'url' => (string) ($mention['url'] ?? ''),
                'version_token' => (string) ($mention['version_token'] ?? ''),
                'state_label' => (string) (($mention['status'] ?? 'active') === 'updated' ? 'Actualizada' : 'Activa'),
                'state_kind' => (string) ($mention['status'] ?? 'active'),
                'summary' => 'Referencia operativa viva dentro del topic.',
            ];
        }
    }

    corechat_save_user_state($pdo, $viewerId, [
        'last_channel_id' => (int) ($topic['channel_id'] ?? 0),
        'last_topic_id' => $topicId,
    ]);

    return [
        'ok' => true,
        'channel' => [
            'id' => (int) ($topic['channel_id'] ?? 0),
            'name' => (string) ($topic['channel_name'] ?? ''),
            'slug' => (string) ($topic['channel_slug'] ?? ''),
        ],
        'topic' => [
            'id' => $topicId,
            'uuid' => (string) ($topic['uuid'] ?? ''),
            'title' => (string) ($topic['title'] ?? ''),
            'status' => (string) ($topic['status'] ?? 'open'),
            'audience_scope' => corechat_normalize_topic_audience_scope((string) ($topic['audience_scope'] ?? 'internal')),
            'shared_client_id' => (int) ($topic['shared_client_id'] ?? 0),
            'shared_client_name' => trim((string) ($topic['shared_client_name'] ?? '')),
            'shared_at' => (string) ($topic['shared_at'] ?? ''),
            'message_count' => (int) ($topic['message_count'] ?? 0),
            'follower_count' => (int) ($topic['follower_count'] ?? 0),
            'follow_mode' => corechat_topic_follow_mode($pdo, $topicId, $viewerId),
            'unread_count' => (int) ($topicUnread['unread_count'] ?? 0),
            'mention_count' => (int) ($topicUnread['mention_count'] ?? 0),
            'last_message_id' => isset($topic['last_message_id']) ? (int) $topic['last_message_id'] : 0,
            'latest_event_id' => corechat_latest_event_id($pdo, 'topic', $topicId),
            'last_read_message_id' => $lastReadMessageId,
            'permissions' => corechat_topic_permissions($pdo, $viewer, $topic),
            'participants_preview' => corechat_topic_client_preview(
                $pdo,
                $topicId,
                (int) ($topic['shared_client_id'] ?? 0),
                trim((string) ($topic['shared_client_name'] ?? ''))
            ),
        ],
        'hashtags' => corechat_fetch_topic_hashtag_cloud($pdo, $topicId, 18),
        'tag_filter' => [
            'active' => $activeTag !== null,
            'slug' => (string) ($activeTag['slug'] ?? ''),
            'label' => (string) ($activeTag['label'] ?? ''),
            'scope' => $activeTag !== null ? $normalizedTagScope : 'topic',
        ],
        'search_filter' => $searchFilter,
        'related_topics' => $relatedTopics,
        'messages' => $messages,
        'context_entities' => array_values($contextEntities),
        'agents' => corechat_table_exists($pdo, 'chat_agents') ? corechat_fetch_agents($pdo) : [],
        'paging' => $paging,
    ];
}

function corechat_topic_follow_mode(PDO $pdo, int $topicId, int $userId): string
{
    if ($topicId <= 0 || $userId <= 0 || !corechat_table_exists($pdo, 'chat_topic_followers')) {
        return 'watching';
    }
    $stmt = $pdo->prepare('SELECT follow_mode FROM chat_topic_followers WHERE topic_id = :topic_id AND user_id = :user_id LIMIT 1');
    $stmt->execute([
        ':topic_id' => $topicId,
        ':user_id' => $userId,
    ]);
    $mode = $stmt->fetchColumn();
    return is_string($mode) && $mode !== '' ? $mode : 'watching';
}

function corechat_set_topic_follow_mode(PDO $pdo, array $viewer, int $topicId, string $followMode): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $followMode = strtolower(trim($followMode));
    if (!in_array($followMode, ['watching', 'participating', 'muted'], true)) {
        return ['ok' => false, 'error' => 'Modo de seguimiento no válido.'];
    }

    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_user_can_access_channel_row($topic, $viewerId, $groupId, $pdo)) {
        return ['ok' => false, 'error' => 'No tienes acceso a este topic.'];
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $sql = "
            INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, created_at)
            VALUES (:topic_id, :user_id, :follow_mode, CURRENT_TIMESTAMP)
            ON CONFLICT(topic_id, user_id) DO UPDATE SET
                follow_mode = excluded.follow_mode
        ";
    } else {
        $sql = "
            INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, created_at)
            VALUES (:topic_id, :user_id, :follow_mode, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                follow_mode = VALUES(follow_mode)
        ";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':topic_id' => $topicId,
        ':user_id' => $viewerId,
        ':follow_mode' => $followMode,
    ]);

    corechat_emit_event($pdo, 'topic.follow_mode_changed', 'topic', $topicId, [
        'topic_id' => $topicId,
        'actor_user_id' => $viewerId,
        'follow_mode' => $followMode,
    ]);

    return [
        'ok' => true,
        'follow_mode' => $followMode,
        'topic' => corechat_fetch_topic_by_id($pdo, $topicId),
        'topics' => corechat_fetch_topics($pdo, (int) ($topic['channel_id'] ?? 0), $viewer),
    ];
}

function corechat_set_topic_status(PDO $pdo, array $viewer, int $topicId, string $status): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $status = strtolower(trim($status));
    if (!in_array($status, ['open', 'resolved', 'archived'], true)) {
        return ['ok' => false, 'error' => 'Estado no válido.'];
    }

    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_user_can_manage_topic($pdo, $viewer, $topic)) {
        return ['ok' => false, 'error' => 'No tienes permisos para cambiar el estado de este topic.'];
    }

    $stmt = $pdo->prepare('UPDATE chat_topics SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([
        ':status' => $status,
        ':id' => $topicId,
    ]);

    corechat_emit_event($pdo, 'topic.status_changed', 'topic', $topicId, [
        'topic_id' => $topicId,
        'actor_user_id' => $viewerId,
        'status' => $status,
    ]);

    return [
        'ok' => true,
        'status' => $status,
        'topic' => corechat_fetch_topic_by_id($pdo, $topicId),
        'topics' => corechat_fetch_topics($pdo, (int) ($topic['channel_id'] ?? 0), $viewer),
        'channel_id' => (int) ($topic['channel_id'] ?? 0),
    ];
}

function corechat_fetch_agents(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT agent_key, name, is_active, capabilities_json FROM chat_agents WHERE is_active = 1 ORDER BY name ASC");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    return array_map(static function (array $row): array {
        $caps = json_decode((string) ($row['capabilities_json'] ?? '[]'), true);
        return [
            'agent_key' => (string) ($row['agent_key'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'status' => ((int) ($row['is_active'] ?? 0)) === 1 ? 'available' : 'inactive',
            'capabilities' => is_array($caps) ? array_values($caps) : [],
        ];
    }, $rows);
}

function corechat_post_message(PDO $pdo, array $viewer, int $topicId, array $bodyJson, ?int $replyToMessageId = null): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_user_can_access_channel_row($topic, $viewerId, $groupId, $pdo)) {
        return ['ok' => false, 'error' => 'No tienes acceso a este topic.'];
    }
    if ((string) ($topic['status'] ?? 'open') === 'archived') {
        return ['ok' => false, 'error' => 'Este topic está archivado.'];
    }

    $bodyText = corechat_extract_text($bodyJson);
    if (!corechat_doc_has_renderable_content($bodyJson)) {
        return ['ok' => false, 'error' => 'El mensaje está vacío.'];
    }
    $bodyHtml = corechat_render_html($bodyJson);
    $mentions = corechat_normalize_mentions($bodyJson);
    $hashtags = corechat_normalize_hashtags($bodyJson);
    if (function_exists('corechat_extract_title_hashtags')) {
        $hashtags = array_merge($hashtags, corechat_extract_title_hashtags((string) ($topic['title'] ?? '')));
    }
    $channelId = (int) ($topic['channel_id'] ?? 0);
    $mentionEmailRecipients = [];
    $topicPermalink = corechat_topic_permalink($channelId, $topicId);

    $pdo->beginTransaction();
    try {
        $messageSeq = corechat_next_message_seq($pdo, $topicId);
        $insert = $pdo->prepare("
            INSERT INTO chat_messages (uuid, channel_id, topic_id, user_id, actor_type, actor_id, reply_to_message_id, message_seq, body_json, body_html, body_text, message_kind, edit_version, is_deleted, created_at, updated_at)
            VALUES (:uuid, :channel_id, :topic_id, :user_id, 'user', :actor_id, :reply_to_message_id, :message_seq, :body_json, :body_html, :body_text, 'message', 1, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $insert->execute([
            ':uuid' => corechat_uuid(),
            ':channel_id' => $channelId,
            ':topic_id' => $topicId,
            ':user_id' => $viewerId,
            ':actor_id' => $viewerId,
            ':reply_to_message_id' => $replyToMessageId ?: null,
            ':message_seq' => $messageSeq,
            ':body_json' => json_encode($bodyJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':body_html' => $bodyHtml,
            ':body_text' => $bodyText,
        ]);
        $messageId = (int) $pdo->lastInsertId();

        corechat_insert_mentions($pdo, $messageId, $mentions);
        corechat_sync_message_hashtags($pdo, $messageId, $topicId, $channelId, $viewerId, $hashtags);
        $mentionEmailRecipients = corechat_queue_user_mention_notifications($pdo, $viewer, $topic, $messageId, $mentions);

        $updateTopic = $pdo->prepare("
            UPDATE chat_topics
            SET message_count = message_count + 1,
                last_message_id = :last_message_id,
                last_message_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :topic_id
        ");
        $updateTopic->execute([
            ':last_message_id' => $messageId,
            ':topic_id' => $topicId,
        ]);

        if (corechat_table_exists($pdo, 'chat_channel_members')) {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $sql = "
                    INSERT INTO chat_channel_members (channel_id, user_id, role, is_muted, last_read_message_id, last_seen_at, created_at)
                    VALUES (:channel_id, :user_id, 'member', 0, :last_read_message_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(channel_id, user_id) DO UPDATE SET
                        last_read_message_id = excluded.last_read_message_id,
                        last_seen_at = CURRENT_TIMESTAMP
                ";
            } else {
                $sql = "
                    INSERT INTO chat_channel_members (channel_id, user_id, role, is_muted, last_read_message_id, last_seen_at, created_at)
                    VALUES (:channel_id, :user_id, 'member', 0, :last_read_message_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        last_read_message_id = VALUES(last_read_message_id),
                        last_seen_at = CURRENT_TIMESTAMP
                ";
            }
            $updateMember = $pdo->prepare($sql);
            $updateMember->execute([
                ':channel_id' => $channelId,
                ':user_id' => $viewerId,
                ':last_read_message_id' => $messageId,
            ]);
        }

        if (corechat_table_exists($pdo, 'chat_topic_followers')) {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $sql = "
                    INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, last_read_message_id, last_seen_at, created_at)
                    VALUES (:topic_id, :user_id, 'participating', :last_read_message_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(topic_id, user_id) DO UPDATE SET
                        last_read_message_id = excluded.last_read_message_id,
                        last_seen_at = CURRENT_TIMESTAMP
                ";
            } else {
                $sql = "
                    INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, last_read_message_id, last_seen_at, created_at)
                    VALUES (:topic_id, :user_id, 'participating', :last_read_message_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        last_read_message_id = VALUES(last_read_message_id),
                        last_seen_at = CURRENT_TIMESTAMP
                ";
            }
            $stmtFollower = $pdo->prepare($sql);
            $stmtFollower->execute([
                ':topic_id' => $topicId,
                ':user_id' => $viewerId,
                ':last_read_message_id' => $messageId,
            ]);
        }

        corechat_save_user_state($pdo, $viewerId, [
            'last_channel_id' => $channelId,
            'last_topic_id' => $topicId,
        ]);

        corechat_emit_event($pdo, 'message.posted', 'topic', $topicId, [
            'topic_id' => $topicId,
            'channel_id' => $channelId,
            'message_id' => $messageId,
            'actor_user_id' => $viewerId,
        ]);

        $pdo->commit();

        $payload = corechat_topic_detail_payload($pdo, $viewer, $topicId);
        if (!$payload['ok']) {
            return $payload;
        }
        $message = null;
        foreach ((array) ($payload['messages'] ?? []) as $messageRow) {
            if ((int) ($messageRow['id'] ?? 0) === $messageId) {
                $message = $messageRow;
                break;
            }
        }
        return [
            'ok' => true,
            'message' => $message,
            'topic' => [
                'id' => $topicId,
                'message_count' => (int) (($payload['topic']['message_count'] ?? 0)),
                'last_message_id' => $messageId,
                'last_message_at' => (string) ($message['created_at'] ?? ''),
                'last_event_id' => corechat_latest_event_id($pdo, 'topic', $topicId),
            ],
            'events' => ['corechat.message.created', 'corechat.unread.changed'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[corechat] post_message: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo guardar el mensaje.', 'debug' => $e->getMessage()];
    }
}

function corechat_client_can_access_topic(PDO $pdo, int $clientId, int $topicId): bool
{
    if ($clientId <= 0 || $topicId <= 0 || !corechat_topic_sharing_supported($pdo)) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM chat_topics t
        INNER JOIN chat_topic_client_participants tcp ON tcp.topic_id = t.id
        WHERE t.id = :topic_id
          AND t.audience_scope = 'client_shared'
          AND tcp.client_id = :client_id
    ");
    $stmt->execute([
        ':topic_id' => $topicId,
        ':client_id' => $clientId,
    ]);

    return ((int) $stmt->fetchColumn()) > 0;
}

function corechat_fetch_topics_for_client(PDO $pdo, int $clientId, string $status = 'all'): array
{
    if ($clientId <= 0 || !corechat_topic_sharing_supported($pdo)) {
        return [];
    }

    $status = strtolower(trim($status));
    if (!in_array($status, ['all', 'open', 'resolved', 'archived'], true)) {
        $status = 'all';
    }

    $sql = "
        SELECT
            t.id,
            t.uuid,
            t.channel_id,
            t.title,
            t.status,
            t.message_count,
            t.last_message_id,
            t.last_message_at,
            t.shared_at,
            c.name AS channel_name,
            c.slug AS channel_slug,
            (
                SELECT m.body_text
                FROM chat_messages m
                WHERE m.id = t.last_message_id
                LIMIT 1
            ) AS last_message_text
        FROM chat_topics t
        INNER JOIN chat_topic_client_participants tcp ON tcp.topic_id = t.id
        INNER JOIN chat_channels c ON c.id = t.channel_id
        WHERE tcp.client_id = :client_id
          AND t.audience_scope = 'client_shared'
    ";
    $params = [':client_id' => $clientId];
    if ($status !== 'all') {
        $sql .= ' AND t.status = :status';
        $params[':status'] = $status;
    }
    $sql .= ' ORDER BY COALESCE(t.last_message_at, t.created_at) DESC, t.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return array_map(static function (array $row): array {
        $preview = trim((string) ($row['last_message_text'] ?? ''));
        if ($preview !== '' && mb_strlen($preview, 'UTF-8') > 140) {
            $preview = mb_substr($preview, 0, 137, 'UTF-8') . '...';
        }
        return [
            'id' => (int) ($row['id'] ?? 0),
            'uuid' => (string) ($row['uuid'] ?? ''),
            'channel_id' => (int) ($row['channel_id'] ?? 0),
            'channel_name' => (string) ($row['channel_name'] ?? ''),
            'channel_slug' => (string) ($row['channel_slug'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'status' => (string) ($row['status'] ?? 'open'),
            'message_count' => (int) ($row['message_count'] ?? 0),
            'last_message_id' => (int) ($row['last_message_id'] ?? 0),
            'last_message_at' => (string) ($row['last_message_at'] ?? ''),
            'shared_at' => (string) ($row['shared_at'] ?? ''),
            'last_message_preview' => $preview,
        ];
    }, $rows);
}

function corechat_fetch_client_topic_payload(PDO $pdo, int $clientId, int $topicId, int $beforeMessageId = 0): array
{
    if (!corechat_client_can_access_topic($pdo, $clientId, $topicId)) {
        return ['ok' => false, 'error' => 'No tienes acceso a este topic.'];
    }

    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }

    $page = corechat_paginate_messages(corechat_fetch_topic_messages($pdo, $topicId, 0, 60, $beforeMessageId), 60);

    return [
        'ok' => true,
        'channel' => [
            'id' => (int) ($topic['channel_id'] ?? 0),
            'name' => (string) ($topic['channel_name'] ?? ''),
            'slug' => (string) ($topic['channel_slug'] ?? ''),
        ],
        'topic' => [
            'id' => $topicId,
            'uuid' => (string) ($topic['uuid'] ?? ''),
            'title' => (string) ($topic['title'] ?? ''),
            'status' => (string) ($topic['status'] ?? 'open'),
            'audience_scope' => corechat_normalize_topic_audience_scope((string) ($topic['audience_scope'] ?? 'internal')),
            'shared_client_id' => (int) ($topic['shared_client_id'] ?? 0),
            'shared_client_name' => trim((string) ($topic['shared_client_name'] ?? '')),
            'message_count' => (int) ($topic['message_count'] ?? 0),
            'last_message_id' => (int) ($topic['last_message_id'] ?? 0),
            'last_message_at' => (string) ($topic['last_message_at'] ?? ''),
            'participants_preview' => corechat_topic_client_preview(
                $pdo,
                $topicId,
                (int) ($topic['shared_client_id'] ?? 0),
                trim((string) ($topic['shared_client_name'] ?? ''))
            ),
        ],
        'messages' => $page['messages'],
        'hashtags' => corechat_fetch_topic_hashtag_cloud($pdo, $topicId, 18),
        'paging' => [
            'has_older' => (bool) ($page['has_older'] ?? false),
            'before_message_id' => $page['before_message_id'] ?? null,
        ],
    ];
}

function corechat_post_client_message(PDO $pdo, array $clientActor, int $topicId, array $bodyJson, ?int $replyToMessageId = null): array
{
    $clientId = (int) ($clientActor['id'] ?? 0);
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_client_can_access_topic($pdo, $clientId, $topicId)) {
        return ['ok' => false, 'error' => 'No tienes acceso a este topic.'];
    }
    if ((string) ($topic['status'] ?? 'open') === 'archived') {
        return ['ok' => false, 'error' => 'Este topic está archivado.'];
    }

    $bodyText = corechat_extract_text($bodyJson);
    if (!corechat_doc_has_renderable_content($bodyJson)) {
        return ['ok' => false, 'error' => 'El mensaje está vacío.'];
    }
    $bodyHtml = corechat_render_html($bodyJson);
    $mentions = corechat_normalize_mentions($bodyJson);
    $hashtags = corechat_normalize_hashtags($bodyJson);
    $channelId = (int) ($topic['channel_id'] ?? 0);

    $pdo->beginTransaction();
    try {
        $messageSeq = corechat_next_message_seq($pdo, $topicId);
        $insert = $pdo->prepare("
            INSERT INTO chat_messages (uuid, channel_id, topic_id, user_id, actor_type, actor_id, reply_to_message_id, message_seq, body_json, body_html, body_text, message_kind, edit_version, is_deleted, created_at, updated_at)
            VALUES (:uuid, :channel_id, :topic_id, NULL, :actor_type, :actor_id, :reply_to_message_id, :message_seq, :body_json, :body_html, :body_text, 'message', 1, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $insert->execute([
            ':uuid' => corechat_uuid(),
            ':channel_id' => $channelId,
            ':topic_id' => $topicId,
            ':actor_type' => 'client',
            ':actor_id' => $clientId,
            ':reply_to_message_id' => $replyToMessageId ?: null,
            ':message_seq' => $messageSeq,
            ':body_json' => json_encode($bodyJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':body_html' => $bodyHtml,
            ':body_text' => $bodyText,
        ]);
        $messageId = (int) $pdo->lastInsertId();

        corechat_insert_mentions($pdo, $messageId, $mentions);
        corechat_sync_message_hashtags($pdo, $messageId, $topicId, $channelId, 0, $hashtags);

        $updateTopic = $pdo->prepare("
            UPDATE chat_topics
            SET message_count = message_count + 1,
                last_message_id = :last_message_id,
                last_message_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :topic_id
        ");
        $updateTopic->execute([
            ':last_message_id' => $messageId,
            ':topic_id' => $topicId,
        ]);

        corechat_emit_event($pdo, 'message.posted', 'topic', $topicId, [
            'topic_id' => $topicId,
            'channel_id' => $channelId,
            'message_id' => $messageId,
            'actor_type' => 'client',
            'actor_client_id' => $clientId,
        ]);

        $pdo->commit();

        $payload = corechat_fetch_client_topic_payload($pdo, $clientId, $topicId);
        if (!$payload['ok']) {
            return $payload;
        }

        $message = null;
        foreach ((array) ($payload['messages'] ?? []) as $messageRow) {
            if ((int) ($messageRow['id'] ?? 0) === $messageId) {
                $message = $messageRow;
                break;
            }
        }

        return [
            'ok' => true,
            'message' => $message,
            'topic' => $payload['topic'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[corechat] post_client_message: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo publicar el mensaje ahora mismo.'];
    }
}

function corechat_create_topic(PDO $pdo, array $viewer, int $channelId, string $title, string $audienceScope = 'internal', int $sharedClientId = 0): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $title = trim($title);

    if ($channelId <= 0) {
        return ['ok' => false, 'error' => 'Canal no válido.'];
    }
    if ($title === '') {
        return ['ok' => false, 'error' => 'El topic necesita un título.'];
    }
    $audienceScope = corechat_normalize_topic_audience_scope($audienceScope);

    $channel = corechat_fetch_channel_by_id($pdo, $channelId);
    if (!$channel) {
        return ['ok' => false, 'error' => 'Canal no encontrado.'];
    }
    if (!corechat_user_can_create_topic($pdo, $viewer, $channel)) {
        return ['ok' => false, 'error' => 'No tienes permisos para crear topics en este canal.'];
    }

    $sharedClient = null;
    if ($audienceScope === 'client_shared') {
        if (!corechat_topic_sharing_supported($pdo)) {
            return ['ok' => false, 'error' => 'La compartición con cliente todavía no está disponible en este entorno.'];
        }
        $sharedClient = corechat_find_client_by_id($pdo, $sharedClientId);
        if (!$sharedClient) {
            return ['ok' => false, 'error' => 'Selecciona un cliente válido para compartir el topic.'];
        }
    } else {
        $sharedClientId = 0;
    }

    $pdo->beginTransaction();
    try {
        $topicKey = corechat_unique_topic_key($pdo, $channelId, $title);
        if (corechat_topic_sharing_supported($pdo)) {
            $insertTopic = $pdo->prepare("
                INSERT INTO chat_topics (
                    uuid, channel_id, topic_key, title, audience_scope, shared_client_id, shared_by_user_id, shared_at,
                    created_by_user_id, status, message_count, follower_count, created_at, updated_at
                )
                VALUES (
                    :uuid, :channel_id, :topic_key, :title, :audience_scope, :shared_client_id, :shared_by_user_id, :shared_at,
                    :created_by_user_id, 'open', 0, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $insertTopic->execute([
                ':uuid' => corechat_uuid(),
                ':channel_id' => $channelId,
                ':topic_key' => $topicKey,
                ':title' => $title,
                ':audience_scope' => $audienceScope,
                ':shared_client_id' => $sharedClientId > 0 ? $sharedClientId : null,
                ':shared_by_user_id' => $audienceScope === 'client_shared' ? ($viewerId ?: null) : null,
                ':shared_at' => $audienceScope === 'client_shared' ? date('Y-m-d H:i:s') : null,
                ':created_by_user_id' => $viewerId ?: null,
            ]);
        } else {
            $insertTopic = $pdo->prepare("
                INSERT INTO chat_topics (uuid, channel_id, topic_key, title, created_by_user_id, status, message_count, follower_count, created_at, updated_at)
                VALUES (:uuid, :channel_id, :topic_key, :title, :created_by_user_id, 'open', 0, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ");
            $insertTopic->execute([
                ':uuid' => corechat_uuid(),
                ':channel_id' => $channelId,
                ':topic_key' => $topicKey,
                ':title' => $title,
                ':created_by_user_id' => $viewerId ?: null,
            ]);
        }
        $topicId = (int) $pdo->lastInsertId();

        if ($audienceScope === 'client_shared' && $sharedClientId > 0) {
            corechat_register_topic_client_participant($pdo, $topicId, $sharedClientId);
        }

        if (corechat_table_exists($pdo, 'chat_topic_followers')) {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $sql = "
                    INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, created_at)
                    VALUES (:topic_id, :user_id, 'watching', CURRENT_TIMESTAMP)
                    ON CONFLICT(topic_id, user_id) DO NOTHING
                ";
            } else {
                $sql = "
                    INSERT INTO chat_topic_followers (topic_id, user_id, follow_mode, created_at)
                    VALUES (:topic_id, :user_id, 'watching', CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE follow_mode = VALUES(follow_mode)
                ";
            }
            $stmtFollower = $pdo->prepare($sql);
            $stmtFollower->execute([
                ':topic_id' => $topicId,
                ':user_id' => $viewerId,
            ]);
        }

        corechat_save_user_state($pdo, $viewerId, [
            'last_channel_id' => $channelId,
            'last_topic_id' => $topicId,
        ]);

        corechat_emit_event($pdo, 'topic.created', 'channel', $channelId, [
            'channel_id' => $channelId,
            'topic_id' => $topicId,
            'actor_user_id' => $viewerId,
            'audience_scope' => $audienceScope,
            'shared_client_id' => $sharedClientId > 0 ? $sharedClientId : null,
        ]);

        $pdo->commit();

        $topics = corechat_fetch_topics($pdo, $channelId, $viewer);
        $topic = null;
        foreach ($topics as $topicRow) {
            if ((int) ($topicRow['id'] ?? 0) === $topicId) {
                $topic = $topicRow;
                break;
            }
        }

        return [
            'ok' => true,
            'topic' => $topic ?: [
                'id' => $topicId,
                'title' => $title,
                'audience_scope' => $audienceScope,
                'shared_client_id' => $sharedClientId,
                'shared_client_name' => trim((string) ($sharedClient['name'] ?? '')),
                'shared_at' => $audienceScope === 'client_shared' ? date('Y-m-d H:i:s') : '',
                'status' => 'open',
                'message_count' => 0,
                'unread_count' => 0,
                'mention_count' => 0,
                'last_message_at' => '',
                'follow_mode' => 'watching',
                'participants_preview' => $sharedClientId > 0 ? [[
                    'client_id' => $sharedClientId,
                    'name' => trim((string) ($sharedClient['name'] ?? '')),
                ]] : [],
            ],
            'channel' => [
                'id' => $channelId,
                'slug' => (string) ($channel['slug'] ?? ''),
                'name' => (string) ($channel['name'] ?? ''),
            ],
            'topics' => $topics,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[corechat] create_topic: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo crear el topic.', 'debug' => $e->getMessage()];
    }
}

function corechat_create_channel(PDO $pdo, array $viewer, string $title, string $description = '', string $channelKind = 'ops'): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $title = trim($title);
    $description = trim($description);

    if (!corechat_user_can_create_channel($pdo, $viewer)) {
        return ['ok' => false, 'error' => 'No tienes permisos para crear canales.'];
    }
    if ($title === '') {
        return ['ok' => false, 'error' => 'El canal necesita un nombre.'];
    }

    $channelKind = in_array($channelKind, ['team', 'client', 'ops', 'ai', 'system'], true) ? $channelKind : 'ops';

    try {
        $pdo->beginTransaction();
        $insertChannel = $pdo->prepare("
            INSERT INTO chat_channels (uuid, slug, name, description, visibility, channel_kind, group_id, created_by_user_id, is_archived, created_at, updated_at)
            VALUES (:uuid, :slug, :name, :description, 'public', :channel_kind, :group_id, :created_by_user_id, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $insertChannel->execute([
            ':uuid' => corechat_uuid(),
            ':slug' => corechat_unique_channel_slug($pdo, $title),
            ':name' => $title,
            ':description' => $description,
            ':channel_kind' => $channelKind,
            ':group_id' => $groupId > 0 ? $groupId : null,
            ':created_by_user_id' => $viewerId ?: null,
        ]);
        $channelId = (int) $pdo->lastInsertId();

        if (corechat_table_exists($pdo, 'chat_channel_members')) {
            $insertMember = $pdo->prepare("
                INSERT INTO chat_channel_members (channel_id, user_id, role, is_muted, created_at)
                VALUES (:channel_id, :user_id, 'owner', 0, CURRENT_TIMESTAMP)
            ");
            $insertMember->execute([
                ':channel_id' => $channelId,
                ':user_id' => $viewerId,
            ]);
        }

        corechat_emit_event($pdo, 'channel.created', 'channel', $channelId, [
            'channel_id' => $channelId,
            'actor_user_id' => $viewerId,
        ]);

        corechat_save_user_state($pdo, $viewerId, [
            'last_channel_id' => $channelId,
            'last_topic_id' => 0,
        ]);

        $pdo->commit();

        $channels = corechat_fetch_channels($pdo, $viewerId, $groupId);
        $channelPayload = null;
        foreach ($channels as $channelRow) {
            if ((int) ($channelRow['id'] ?? 0) === $channelId) {
                $channelPayload = $channelRow;
                break;
            }
        }

        return [
            'ok' => true,
            'channel' => $channelPayload,
            'channels' => $channels,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[corechat] create_channel: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo crear el canal.', 'debug' => $e->getMessage()];
    }
}

function corechat_rename_channel(PDO $pdo, array $viewer, int $channelId, string $title): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $title = trim($title);
    if ($channelId <= 0 || $title === '') {
        return ['ok' => false, 'error' => 'Canal o nombre no válido.'];
    }

    $channel = corechat_fetch_channel_by_id($pdo, $channelId);
    if (!$channel) {
        return ['ok' => false, 'error' => 'Canal no encontrado.'];
    }
    if (!corechat_user_can_manage_channel($pdo, $viewer, $channel)) {
        return ['ok' => false, 'error' => 'No tienes permisos para renombrar este canal.'];
    }

    $stmt = $pdo->prepare('UPDATE chat_channels SET name = :name, slug = :slug, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([
        ':id' => $channelId,
        ':name' => $title,
        ':slug' => corechat_unique_channel_slug($pdo, $title, $channelId),
    ]);

    corechat_emit_event($pdo, 'channel.updated', 'channel', $channelId, [
        'channel_id' => $channelId,
        'actor_user_id' => $viewerId,
        'field' => 'name',
    ]);

    $channels = corechat_fetch_channels($pdo, $viewerId, $groupId);
    $channelPayload = null;
    foreach ($channels as $channelRow) {
        if ((int) ($channelRow['id'] ?? 0) === $channelId) {
            $channelPayload = $channelRow;
            break;
        }
    }

    return [
        'ok' => true,
        'channel' => $channelPayload,
        'channels' => $channels,
    ];
}

function corechat_archive_channel(PDO $pdo, array $viewer, int $channelId): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $channel = corechat_fetch_channel_by_id($pdo, $channelId);
    if (!$channel) {
        return ['ok' => false, 'error' => 'Canal no encontrado.'];
    }
    if (!corechat_user_can_manage_channel($pdo, $viewer, $channel)) {
        return ['ok' => false, 'error' => 'No tienes permisos para archivar este canal.'];
    }

    $stmt = $pdo->prepare('UPDATE chat_channels SET is_archived = 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':id' => $channelId]);

    corechat_emit_event($pdo, 'channel.archived', 'channel', $channelId, [
        'channel_id' => $channelId,
        'actor_user_id' => $viewerId,
    ]);

    return [
        'ok' => true,
        'channels' => corechat_fetch_channels($pdo, $viewerId, $groupId),
    ];
}

function corechat_delete_channel(PDO $pdo, array $viewer, int $channelId): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $channel = corechat_fetch_channel_by_id($pdo, $channelId);
    if (!$channel) {
        return ['ok' => false, 'error' => 'Canal no encontrado.'];
    }
    if (!corechat_user_can_manage_channel($pdo, $viewer, $channel)) {
        return ['ok' => false, 'error' => 'No tienes permisos para eliminar este canal.'];
    }

    $stmt = $pdo->prepare('DELETE FROM chat_channels WHERE id = :id');
    $stmt->execute([':id' => $channelId]);

    return [
        'ok' => true,
        'channels' => corechat_fetch_channels($pdo, $viewerId, $groupId),
    ];
}

function corechat_rename_topic(PDO $pdo, array $viewer, int $topicId, string $title): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }

    $title = trim($title);
    if ($title === '') {
        return ['ok' => false, 'error' => 'El topic necesita un nombre.'];
    }
    if (!corechat_user_can_manage_topic($pdo, $viewer, $topic)) {
        return ['ok' => false, 'error' => 'No tienes permisos para renombrar este topic.'];
    }

    $stmt = $pdo->prepare('UPDATE chat_topics SET title = :title, topic_key = :topic_key, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([
        ':id' => $topicId,
        ':title' => $title,
        ':topic_key' => corechat_unique_topic_key($pdo, (int) ($topic['channel_id'] ?? 0), $title, $topicId),
    ]);

    corechat_emit_event($pdo, 'topic.updated', 'topic', $topicId, [
        'topic_id' => $topicId,
        'actor_user_id' => $viewerId,
        'field' => 'title',
    ]);

    return [
        'ok' => true,
        'topics' => corechat_fetch_topics($pdo, (int) ($topic['channel_id'] ?? 0), $viewer),
        'topic' => corechat_fetch_topic_by_id($pdo, $topicId),
    ];
}

function corechat_archive_topic(PDO $pdo, array $viewer, int $topicId): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_user_can_manage_topic($pdo, $viewer, $topic)) {
        return ['ok' => false, 'error' => 'No tienes permisos para archivar este topic.'];
    }

    $stmt = $pdo->prepare("UPDATE chat_topics SET status = 'archived', updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $stmt->execute([':id' => $topicId]);

    corechat_emit_event($pdo, 'topic.archived', 'topic', $topicId, [
        'topic_id' => $topicId,
        'actor_user_id' => $viewerId,
    ]);

    return [
        'ok' => true,
        'topics' => corechat_fetch_topics($pdo, (int) ($topic['channel_id'] ?? 0), $viewer),
    ];
}

function corechat_delete_topic(PDO $pdo, array $viewer, int $topicId): array
{
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }
    if (!corechat_user_can_manage_topic($pdo, $viewer, $topic)) {
        return ['ok' => false, 'error' => 'No tienes permisos para eliminar este topic.'];
    }

    $channelId = (int) ($topic['channel_id'] ?? 0);
    $stmt = $pdo->prepare('DELETE FROM chat_topics WHERE id = :id');
    $stmt->execute([':id' => $topicId]);

    return [
        'ok' => true,
        'topics' => corechat_fetch_topics($pdo, $channelId, $viewer),
        'channel_id' => $channelId,
    ];
}

function corechat_move_topic(PDO $pdo, array $viewer, int $topicId, int $targetChannelId): array
{
    if ($topicId <= 0 || $targetChannelId <= 0) {
        return ['ok' => false, 'error' => 'Topic o canal no válido.'];
    }

    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $topic = corechat_fetch_topic_by_id($pdo, $topicId);
    if (!$topic) {
        return ['ok' => false, 'error' => 'Topic no encontrado.'];
    }

    $sourceChannelId = (int) ($topic['channel_id'] ?? 0);
    if ($sourceChannelId === $targetChannelId) {
        return ['ok' => true, 'topic_id' => $topicId, 'channel_id' => $targetChannelId];
    }

    $targetChannel = corechat_fetch_channel_by_id($pdo, $targetChannelId);
    if (!$targetChannel) {
        return ['ok' => false, 'error' => 'Canal destino no encontrado.'];
    }
    if (((int) ($targetChannel['is_archived'] ?? 0)) === 1) {
        return ['ok' => false, 'error' => 'No puedes mover topics a un canal archivado.'];
    }
    if (!corechat_user_can_manage_topic($pdo, $viewer, $topic)) {
        return ['ok' => false, 'error' => 'No tienes permisos para mover este topic.'];
    }
    if (!corechat_user_can_create_topic($pdo, $viewer, $targetChannel)) {
        return ['ok' => false, 'error' => 'No tienes permisos en el canal destino.'];
    }
    if (!corechat_user_can_access_channel_row($targetChannel, $viewerId, $groupId, $pdo)) {
        return ['ok' => false, 'error' => 'No tienes acceso al canal destino.'];
    }

    $stmt = $pdo->prepare('UPDATE chat_topics SET channel_id = :channel_id, topic_key = :topic_key, updated_at = CURRENT_TIMESTAMP WHERE id = :topic_id');
    $stmt->execute([
        ':channel_id' => $targetChannelId,
        ':topic_key' => corechat_unique_topic_key($pdo, $targetChannelId, (string) ($topic['title'] ?? 'topic'), $topicId),
        ':topic_id' => $topicId,
    ]);

    corechat_save_user_state($pdo, $viewerId, [
        'last_channel_id' => $targetChannelId,
        'last_topic_id' => $topicId,
    ]);

    corechat_emit_event($pdo, 'topic.moved', 'channel', $targetChannelId, [
        'topic_id' => $topicId,
        'from_channel_id' => $sourceChannelId,
        'to_channel_id' => $targetChannelId,
        'actor_user_id' => $viewerId,
    ]);

    return [
        'ok' => true,
        'topic_id' => $topicId,
        'channel_id' => $targetChannelId,
        'from_channel_id' => $sourceChannelId,
        'topics' => corechat_fetch_topics($pdo, $targetChannelId, $viewer),
    ];
}

function corechat_mention_type_label(string $entityType): string
{
    return match ($entityType) {
        'user' => 'Usuario',
        'client' => 'Cliente',
        'prospect' => 'Lead',
        'task' => 'Tarea',
        'note' => 'Nota',
        'ticket' => 'Ticket',
        'calendar_event' => 'Calendario',
        'whiteboard' => 'Pizarra',
        'proposal' => 'Propuesta',
        'budget' => 'Presupuesto',
        default => ucfirst(str_replace('_', ' ', $entityType)),
    };
}

function corechat_mention_item(
    string $kind,
    string $entityType,
    int $entityId,
    string $label,
    string $subtitle,
    string $href,
    string $versionToken = '',
    string $tooltip = ''
): array {
    return [
        'kind' => $kind,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'label' => $label,
        'subtitle' => $subtitle,
        'href' => $href,
        'version_token' => $versionToken,
        'type_label' => corechat_mention_type_label($entityType),
        'tooltip' => $tooltip !== '' ? $tooltip : trim($label . ($subtitle !== '' ? ' · ' . $subtitle : '')),
    ];
}

function corechat_search_service(PDO $pdo): SearchService
{
    static $service = null;
    if ($service instanceof SearchService) {
        return $service;
    }
    $service = new SearchService($pdo, strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)));
    return $service;
}

function corechat_mention_lookup_users(PDO $pdo, string $query, int $groupId, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchUsers($query, $limit);
    $items = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));
        $groupName = trim((string) ($row['group_name'] ?? ''));
        $subtitle = trim($email . ($groupName !== '' ? ' · ' . $groupName : ''));
        $items[] = corechat_mention_item(
            'user',
            'user',
            $id,
            '@' . ($name !== '' ? $name : ('usuario_' . $id)),
            $subtitle,
            corechat_internal_url('admin.php', ['view' => 'usuarios', 'focus_user' => $id]),
            'user:' . $id
        );
    }
    return $items;
}

function corechat_mention_lookup_clients(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchClients($query, $limit);
    $items = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $subtitle = implode(' · ', array_slice(array_values(array_filter([
            trim((string) ($row['email'] ?? '')),
            trim((string) ($row['phone'] ?? '')),
            trim((string) ($row['dni'] ?? '')),
        ], static fn($value): bool => $value !== '')), 0, 2));
        $items[] = corechat_mention_item(
            'entity',
            'client',
            $id,
            '@cliente_' . $id . ' · ' . ($name !== '' ? $name : ('Cliente #' . $id)),
            $subtitle,
            corechat_internal_url('admin.php', ['view' => 'clientes', 'modo' => 'detalle', 'id' => $id])
        );
    }
    return $items;
}

function corechat_mention_lookup_prospects(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchProspects($query, $limit);
    $items = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $subtitle = implode(' · ', array_slice(array_values(array_filter([
            trim((string) ($row['email'] ?? '')),
            trim((string) ($row['phone'] ?? '')),
            trim((string) ($row['status'] ?? '')),
        ], static fn($value): bool => $value !== '')), 0, 2));
        $items[] = corechat_mention_item(
            'entity',
            'prospect',
            $id,
            '@lead_' . $id . ' · ' . ($name !== '' ? $name : ('Lead #' . $id)),
            $subtitle,
            corechat_internal_url('admin.php', ['view' => 'prospectos', 'modo' => 'detalle', 'id' => $id])
        );
    }
    return $items;
}

function corechat_mention_lookup_tasks(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchTasks($query, $limit);
    return array_map(static function (array $row): array {
        $id = (int) ($row['id'] ?? 0);
        $title = trim((string) ($row['title'] ?? ''));
        $status = trim((string) ($row['status'] ?? ''));
        return corechat_mention_item(
            'entity',
            'task',
            $id,
            '@tarea_' . $id . ' · ' . ($title !== '' ? $title : ('Tarea #' . $id)),
            $status !== '' ? 'Estado: ' . $status : '',
            corechat_internal_url('admin.php', ['view' => 'tareas', 'modo' => 'lista', 'task_id' => $id]),
            corechat_build_version_token('task', $id, $row['updated_at'] ?? '')
        );
    }, $rows);
}

function corechat_mention_lookup_notes(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchNotes($query, $limit);
    return array_map(static function (array $row): array {
        $id = (int) ($row['id'] ?? 0);
        $title = trim((string) ($row['title'] ?? ''));
        $category = trim((string) ($row['category'] ?? ''));
        return corechat_mention_item(
            'entity',
            'note',
            $id,
            '@nota_' . $id . ' · ' . ($title !== '' ? $title : ('Nota #' . $id)),
            $category,
            corechat_internal_url('admin.php', ['view' => 'notas', 'focus_note' => $id]),
            corechat_build_version_token('note', $id, $row['updated_at'] ?? '')
        );
    }, $rows);
}

function corechat_mention_lookup_tickets(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchTickets($query, $limit);
    return array_map(static function (array $row): array {
        $id = (int) ($row['id'] ?? 0);
        $subject = trim((string) ($row['subject'] ?? ''));
        $subtitle = implode(' · ', array_values(array_filter([
            trim((string) ($row['status'] ?? '')),
            trim((string) ($row['priority'] ?? '')),
        ], static fn($value): bool => $value !== '')));
        return corechat_mention_item(
            'entity',
            'ticket',
            $id,
            '@ticket_' . $id . ' · ' . ($subject !== '' ? $subject : ('Ticket #' . $id)),
            $subtitle,
            corechat_internal_url('admin.php', ['view' => 'tickets_view', 'id' => $id]),
            corechat_build_version_token('ticket', $id, $row['updated_at'] ?? '')
        );
    }, $rows);
}

function corechat_mention_lookup_calendar_events(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchCalendarEvents($query, $limit);
    return array_map(static function (array $row): array {
        $id = (int) ($row['id'] ?? 0);
        $title = trim((string) ($row['title'] ?? ''));
        $initialDate = substr((string) ($row['start_at'] ?? ''), 0, 10);
        $subtitle = implode(' · ', array_slice(array_values(array_filter([
            trim((string) ($row['event_type'] ?? '')),
            trim((string) ($row['client_name'] ?? '')),
            trim((string) ($row['prospect_name'] ?? '')),
        ], static fn($value): bool => $value !== '')), 0, 2));
        return corechat_mention_item(
            'entity',
            'calendar_event',
            $id,
            '@evento_' . $id . ' · ' . ($title !== '' ? $title : ('Evento #' . $id)),
            $subtitle,
            corechat_internal_url('admin.php', ['view' => 'calendario', 'initial_date' => $initialDate])
        );
    }, $rows);
}

function corechat_mention_lookup_whiteboards(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchWhiteboards($query, $limit);
    return array_map(static function (array $row): array {
        $id = (int) ($row['id'] ?? 0);
        $title = trim((string) ($row['title'] ?? ''));
        return corechat_mention_item(
            'entity',
            'whiteboard',
            $id,
            '@pizarra_' . $id . ' · ' . ($title !== '' ? $title : ('Pizarra #' . $id)),
            trim((string) ($row['description'] ?? '')),
            corechat_internal_url('admin.php', ['view' => 'whiteboards', 'modo' => 'editar', 'id' => $id]),
            corechat_build_version_token('whiteboard', $id, $row['updated_at'] ?? '')
        );
    }, $rows);
}

function corechat_mention_lookup_commercial_documents(PDO $pdo, string $query, int $limit): array
{
    $rows = corechat_search_service($pdo)->searchCommercialDocuments($query, $limit);
    $items = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $entityType = ((string) ($row['document_type'] ?? 'proposal')) === 'budget' ? 'budget' : 'proposal';
        $title = trim((string) ($row['title'] ?? ''));
        $context = trim((string) ($row['client_name'] ?? $row['prospect_name'] ?? $row['status'] ?? ''));
        $prefix = $entityType === 'budget' ? '@presupuesto_' : '@propuesta_';
        $items[] = corechat_mention_item(
            'entity',
            $entityType,
            $id,
            $prefix . $id . ' · ' . ($title !== '' ? $title : (corechat_mention_type_label($entityType) . ' #' . $id)),
            $context,
            corechat_internal_url('admin.php', ['view' => 'propuestas_presupuestos']),
            corechat_build_version_token($entityType, $id, $row['updated_at'] ?? '')
        );
    }
    return $items;
}

function corechat_mention_lookup(PDO $pdo, array $viewer, string $query, int $limit = 8): array
{
    $query = trim($query);
    if ($query === '') {
        return ['ok' => true, 'items' => []];
    }
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $perType = max(2, min(6, $limit));
    $items = array_merge(
        corechat_mention_lookup_users($pdo, $query, $groupId, $perType),
        corechat_mention_lookup_clients($pdo, $query, $perType),
        corechat_mention_lookup_prospects($pdo, $query, $perType),
        corechat_mention_lookup_tasks($pdo, $query, $perType),
        corechat_mention_lookup_notes($pdo, $query, $perType),
        corechat_mention_lookup_tickets($pdo, $query, $perType),
        corechat_mention_lookup_calendar_events($pdo, $query, $perType),
        corechat_mention_lookup_whiteboards($pdo, $query, $perType),
        corechat_mention_lookup_commercial_documents($pdo, $query, $perType)
    );

    usort($items, static function (array $a, array $b): int {
        $labelCompare = strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
        if ($labelCompare !== 0) {
            return $labelCompare;
        }
        return strcmp((string) ($a['type_label'] ?? ''), (string) ($b['type_label'] ?? ''));
    });

    return ['ok' => true, 'items' => array_slice($items, 0, $limit)];
}

function corechat_fetch_unread_counters(PDO $pdo, int $userId, int $groupId = 0): array
{
    if ($userId <= 0 || !corechat_table_exists($pdo, 'chat_messages')) {
        return [
            'unread_total' => 0,
            'mention_total' => 0,
            'active_topics_total' => 0,
        ];
    }
    $topicIds = corechat_fetch_accessible_topic_ids($pdo, $userId, $groupId);
    if (empty($topicIds)) {
        return [
            'unread_total' => 0,
            'mention_total' => 0,
            'active_topics_total' => 0,
        ];
    }

    $topicUnreadIndex = corechat_fetch_topic_unread_index($pdo, $userId, $topicIds);
    $unreadTotal = 0;
    $mentionTotal = 0;
    $activeTopicsTotal = 0;

    foreach ($topicUnreadIndex as $row) {
        $topicUnread = (int) ($row['unread_count'] ?? 0);
        $topicMentions = (int) ($row['mention_count'] ?? 0);
        $unreadTotal += $topicUnread;
        $mentionTotal += $topicMentions;
        if ($topicUnread > 0) {
            $activeTopicsTotal++;
        }
    }

    return [
        'unread_total' => $unreadTotal,
        'mention_total' => $mentionTotal,
        'active_topics_total' => $activeTopicsTotal,
    ];
}

function corechat_bootstrap_payload(PDO $pdo, array $viewer, int $preferredChannelId = 0, int $preferredTopicId = 0): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $groupId = (int) ($viewer['group_id'] ?? 0);
    $avatarChoice = user_avatar_choice(
        (string) ($viewer['avatar_style'] ?? ''),
        (string) ($viewer['avatar_seed'] ?? ''),
        (string) ($viewer['email'] ?? $viewer['name'] ?? 'user')
    );
    corechat_ensure_seed_data($pdo, $viewer);
    $state = corechat_load_user_state($pdo, $viewerId);
    $counters = corechat_fetch_unread_counters($pdo, $viewerId, $groupId);
    $channels = corechat_fetch_channels($pdo, $viewerId, $groupId);
    $activeChannelId = $preferredChannelId > 0 ? $preferredChannelId : (int) ($state['last_channel_id'] ?? 0);
    if ($activeChannelId > 0) {
        $requestedChannel = corechat_fetch_channel_by_id($pdo, $activeChannelId);
        if (!$requestedChannel || !corechat_user_can_access_channel_row($requestedChannel, $viewerId, $groupId, $pdo) || ((int) ($requestedChannel['is_archived'] ?? 0)) === 1) {
            $activeChannelId = 0;
        }
    }
    if ($activeChannelId <= 0 && !empty($channels)) {
        $activeChannelId = (int) $channels[0]['id'];
    }

    $topics = $activeChannelId > 0 ? corechat_fetch_topics($pdo, $activeChannelId, $viewer) : [];
    $channelUnreadIndex = corechat_fetch_channel_unread_index($pdo, $viewerId, array_map(static fn(array $channel): int => (int) ($channel['id'] ?? 0), $channels));
    foreach ($channels as &$channel) {
        $channelId = (int) ($channel['id'] ?? 0);
        $channelUnread = $channelUnreadIndex[$channelId] ?? ['unread_count' => 0, 'mention_count' => 0];
        $channel['unread_count'] = (int) ($channelUnread['unread_count'] ?? 0);
        $channel['mention_count'] = (int) ($channelUnread['mention_count'] ?? 0);
    }
    unset($channel);
    $activeTopicId = $preferredTopicId > 0 ? $preferredTopicId : (int) ($state['last_topic_id'] ?? 0);
    if ($activeTopicId > 0) {
        $topicExistsInChannel = false;
        foreach ($topics as $topicRow) {
            if ((int) ($topicRow['id'] ?? 0) === $activeTopicId) {
                $topicExistsInChannel = true;
                break;
            }
        }
        if (!$topicExistsInChannel) {
            $activeTopicId = 0;
        }
    }
    if ($activeTopicId <= 0 && !empty($topics)) {
        $activeTopicId = (int) $topics[0]['id'];
    }

    return [
        'ok' => true,
        'viewer' => [
            'id' => $viewerId,
            'name' => (string) ($viewer['name'] ?? 'Usuario'),
            'group_id' => $groupId,
            'is_admin' => corechat_user_is_admin($viewer),
            'avatar_url' => user_avatar_url(
                (string) ($avatarChoice['style'] ?? 'initials'),
                (string) ($avatarChoice['seed'] ?? 'user'),
                48
            ),
        ],
        'launcher' => $counters,
        'preferences' => [
            'last_channel_id' => $activeChannelId,
            'last_topic_id' => $activeTopicId,
            'theme_variant' => 'inherit',
            'density' => 'compact',
        ],
        'channels' => $channels,
        'active_channel' => ['id' => $activeChannelId],
        'topics' => $topics,
        'active_topic' => ['id' => $activeTopicId],
        'permissions' => [
            'can_create_channel' => corechat_user_can_create_channel($pdo, $viewer),
        ],
        'meta' => [
            'db_ready' => corechat_table_exists($pdo, 'chat_channels'),
            'empty_reason' => empty($channels) ? 'no_channels' : null,
        ],
    ];
}
