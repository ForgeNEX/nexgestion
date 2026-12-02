<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */


function notas_parse_int_list($value): array
{
    $items = [];
    if (is_array($value)) {
        $items = $value;
    } elseif (is_string($value)) {
        $items = preg_split('/[\s,;]+/u', $value) ?: [];
    }

    $result = [];
    foreach ($items as $item) {
        $id = (int) $item;
        if ($id > 0) {
            $result[$id] = $id;
        }
    }

    return array_values($result);
}

function notas_entity_exists(PDO $pdo, string $table, int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    if (!in_array($table, ['users', 'clients', 'prospects', 'tasks', 'core_notes', 'client_notes'], true)) {
        return false;
    }

    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    return (bool) $stmt->fetchColumn();
}

function notas_validar_relaciones(PDO $pdo, int $clientId, int $prospectId, int $taskId, array $assigneeIds): ?string
{
    if ($clientId > 0 && !notas_entity_exists($pdo, 'clients', $clientId)) {
        return 'El cliente seleccionado ya no existe.';
    }
    if ($prospectId > 0 && !notas_entity_exists($pdo, 'prospects', $prospectId)) {
        return 'El prospecto seleccionado ya no existe.';
    }
    if ($taskId > 0 && !notas_entity_exists($pdo, 'tasks', $taskId)) {
        return 'La tarea seleccionada ya no existe.';
    }
    foreach ($assigneeIds as $userId) {
        if (!notas_entity_exists($pdo, 'users', (int) $userId)) {
            return 'Hay usuarios asignados que ya no existen. Refresca la lista e inténtalo de nuevo.';
        }
    }
    return null;
}

function notas_categoria_normalizada(?string $value): string
{
    $category = trim((string) $value);
    if ($category === '') {
        return 'General';
    }
    if (mb_strlen($category, 'UTF-8') > 120) {
        $category = mb_substr($category, 0, 120, 'UTF-8');
    }
    return $category;
}

function notas_color_normalizado(?string $value, string $fallback = '#F59E0B'): string
{
    $color = strtoupper(trim((string) $value));
    if (preg_match('/^#[0-9A-F]{6}$/', $color) === 1) {
        return $color;
    }
    return strtoupper($fallback);
}

function notas_categoria_es_color(string $value): bool
{
    return preg_match('/^#[0-9A-Fa-f]{6}$/', trim($value)) === 1;
}

function notas_sync_asignados(PDO $pdo, int $noteId, array $assigneeIds): void
{
    $finalIds = [];
    foreach ($assigneeIds as $userId) {
        $userId = (int) $userId;
        if ($userId > 0) {
            $finalIds[$userId] = $userId;
        }
    }

    $stmtDelete = $pdo->prepare('DELETE FROM core_note_assignments WHERE note_id = :note_id');
    $stmtDelete->execute([':note_id' => $noteId]);

    if ($finalIds === []) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmtInsert = $pdo->prepare('INSERT OR IGNORE INTO core_note_assignments (note_id, user_id) VALUES (:note_id, :user_id)');
    } else {
        $stmtInsert = $pdo->prepare('INSERT INTO core_note_assignments (note_id, user_id) VALUES (:note_id, :user_id) ON DUPLICATE KEY UPDATE id = id');
    }

    foreach (array_values($finalIds) as $userId) {
        $stmtInsert->execute([
            ':note_id' => $noteId,
            ':user_id' => $userId,
        ]);
    }

    // No confirmamos una asignación que solo exista en la pantalla que la creó.
    $stmtVerify = $pdo->prepare('SELECT user_id FROM core_note_assignments WHERE note_id = :note_id ORDER BY user_id ASC');
    $stmtVerify->execute([':note_id' => $noteId]);
    $persistedIds = array_values(array_unique(array_map('intval', $stmtVerify->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    $expectedIds = array_values($finalIds);
    sort($persistedIds, SORT_NUMERIC);
    sort($expectedIds, SORT_NUMERIC);
    if ($persistedIds !== $expectedIds) {
        throw new RuntimeException('No se pudieron guardar todos los usuarios asignados a la nota.');
    }
}

function notas_recopilar_usuarios_relacionados(PDO $pdo, int $noteId): array
{
    if ($noteId <= 0 || !notas_entity_exists($pdo, 'core_notes', $noteId)) {
        return [];
    }

    $userIds = [];
    $noteStmt = $pdo->prepare('
        SELECT n.created_by_user_id, n.client_id, n.task_id, p.client_id AS prospect_client_id
        FROM core_notes n
        LEFT JOIN prospects p ON p.id = n.prospect_id
        WHERE n.id = :id
        LIMIT 1
    ');
    $noteStmt->execute([':id' => $noteId]);
    $noteRow = $noteStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $creatorId = (int) ($noteRow['created_by_user_id'] ?? 0);
    if ($creatorId > 0) {
        $userIds[$creatorId] = $creatorId;
    }

    if (notas_table_exists($pdo, 'core_note_assignments')) {
        $assignStmt = $pdo->prepare('SELECT user_id FROM core_note_assignments WHERE note_id = :note_id');
        $assignStmt->execute([':note_id' => $noteId]);
        foreach ($assignStmt->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
            $userId = (int) $userIdRaw;
            if ($userId > 0) {
                $userIds[$userId] = $userId;
            }
        }
    }

    $resolvedClientId = (int) ($noteRow['client_id'] ?? 0);
    if ($resolvedClientId <= 0) {
        $resolvedClientId = (int) ($noteRow['prospect_client_id'] ?? 0);
    }
    if ($resolvedClientId > 0 && notas_table_exists($pdo, 'client_staff_assignments')) {
        $staffStmt = $pdo->prepare('SELECT user_id FROM client_staff_assignments WHERE client_id = :client_id');
        $staffStmt->execute([':client_id' => $resolvedClientId]);
        foreach ($staffStmt->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
            $userId = (int) $userIdRaw;
            if ($userId > 0) {
                $userIds[$userId] = $userId;
            }
        }
    }

    $taskId = (int) ($noteRow['task_id'] ?? 0);
    if ($taskId > 0 && notas_table_exists($pdo, 'task_assignments')) {
        $taskStmt = $pdo->prepare('SELECT user_id FROM task_assignments WHERE task_id = :task_id');
        $taskStmt->execute([':task_id' => $taskId]);
        foreach ($taskStmt->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
            $userId = (int) $userIdRaw;
            if ($userId > 0) {
                $userIds[$userId] = $userId;
            }
        }
    }

    return array_values($userIds);
}

function notas_push_notificaciones(
    PDO $pdo,
    array $userIds,
    string $type,
    string $title,
    string $detail,
    string $href,
    ?int $noteId = null,
    int $actorUserId = 0
): void {
    if (!function_exists('core_notify')) {
        return;
    }

    $cleanUsers = [];
    foreach ($userIds as $candidate) {
        $userId = (int) $candidate;
        if ($userId <= 0) {
            continue;
        }
        if ($actorUserId > 0 && $userId === $actorUserId) {
            continue;
        }
        $cleanUsers[$userId] = $userId;
    }
    if ($cleanUsers === []) {
        return;
    }

    $title = trim($title) !== '' ? trim($title) : 'Actualización de nota';
    $detail = trim($detail) !== '' ? trim($detail) : 'Se registró una actualización en una nota.';
    $href = trim($href) !== '' ? trim($href) : 'router.php?view=notas';
    $type = trim($type) !== '' ? trim($type) : 'note_update';

    foreach ($cleanUsers as $userId) {
        $message = $title . ': ' . mb_substr($detail, 0, 180, 'UTF-8');
        core_notify($userId, mb_substr($message, 0, 255, 'UTF-8'), 'info', mb_substr($href, 0, 255, 'UTF-8'), [
            'source' => 'note:' . $type,
            'note_id' => $noteId && $noteId > 0 ? $noteId : null,
        ]);
    }
}

function notas_table_exists(PDO $pdo, string $table): bool
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    return table_exists($pdo, $driver, $table);
}

function notas_column_exists(PDO $pdo, string $table, string $column): bool
{
    $table = trim($table);
    $column = trim($column);
    if ($table === '' || $column === '') {
        return false;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    return column_exists($pdo, $driver, $table, $column);
}

function notas_normalize_content_payload($rawContent, $rawContentJson): array
{
    $content = trim((string) $rawContent);
    $payloadRaw = trim((string) $rawContentJson);
    $payload = null;

    if ($payloadRaw !== '') {
        $decoded = json_decode($payloadRaw, true);
        if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
            $payload = $decoded;
        }
    }

    $parts = [];
    if (is_array($payload) && isset($payload['blocks']) && is_array($payload['blocks'])) {
        foreach ($payload['blocks'] as $block) {
            if (!is_array($block)) {
                continue;
            }
            $type = strtolower(trim((string) ($block['type'] ?? '')));
            $data = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
            if (in_array($type, ['paragraph', 'header', 'quote'], true)) {
                $text = trim(strip_tags((string) ($data['text'] ?? '')));
                if ($text !== '') {
                    $parts[] = $text;
                }
                continue;
            }
            if ($type === 'list') {
                $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : [];
                foreach ($items as $item) {
                    $text = trim(strip_tags((string) $item));
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
                continue;
            }
            if ($type === 'checklist') {
                $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : [];
                foreach ($items as $item) {
                    $text = trim(strip_tags((string) (is_array($item) ? ($item['text'] ?? '') : $item)));
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            }
        }
    }

    if ($parts !== []) {
        $content = trim(implode("\n", $parts));
    }
    if ($content === '') {
        $content = trim(strip_tags((string) $rawContent));
    }

    return [
        'content' => $content,
        'content_json' => $payload !== null
            ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null,
    ];
}

function notas_ensure_media_links_table(PDO $pdo): void
{
    if (notas_table_exists($pdo, 'core_note_media_links')) {
        return;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS core_note_media_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                note_id INTEGER NOT NULL,
                media_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_media_links_note ON core_note_media_links(note_id)');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_core_note_media_links_note_media ON core_note_media_links(note_id, media_id)');
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS core_note_media_links (
            id INT AUTO_INCREMENT PRIMARY KEY,
            note_id INT NOT NULL,
            media_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_core_note_media_links_note (note_id),
            UNIQUE KEY uq_core_note_media_links_note_media (note_id, media_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function notas_ensure_thread_table(PDO $pdo): void
{
    if (notas_table_exists($pdo, 'core_note_thread_messages')) {
        return;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS core_note_thread_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                note_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                message TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_thread_note ON core_note_thread_messages(note_id)');
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS core_note_thread_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            note_id INT NOT NULL,
            user_id INT NOT NULL,
            message TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_core_note_thread_note (note_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function notas_parse_media_ids($raw): array
{
    $source = is_array($raw) ? implode(',', $raw) : (string) $raw;
    return notas_parse_int_list($source);
}

function notas_parse_tags($raw): array
{
    $source = is_array($raw) ? implode(',', $raw) : (string) $raw;
    $parts = preg_split('/[\n\r,;]+/u', $source) ?: [];
    $tags = [];
    foreach ($parts as $part) {
        $tag = trim((string) $part);
        if ($tag === '') {
            continue;
        }
        if (mb_strlen($tag, 'UTF-8') > 60) {
            $tag = mb_substr($tag, 0, 60, 'UTF-8');
        }
        $key = mb_strtolower($tag, 'UTF-8');
        $tags[$key] = $tag;
    }
    return array_values($tags);
}

function notas_sync_media_links(PDO $pdo, int $noteId, array $mediaIds): void
{
    notas_ensure_media_links_table($pdo);
    $pdo->prepare('DELETE FROM core_note_media_links WHERE note_id = :note_id')->execute([':note_id' => $noteId]);
    if ($mediaIds === []) {
        return;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO core_note_media_links (note_id, media_id) VALUES (:note_id, :media_id)');
    } else {
        $stmt = $pdo->prepare('INSERT INTO core_note_media_links (note_id, media_id) VALUES (:note_id, :media_id) ON DUPLICATE KEY UPDATE id = id');
    }
    foreach ($mediaIds as $mediaId) {
        $safeId = (int) $mediaId;
        if ($safeId <= 0) {
            continue;
        }
        $stmt->execute([':note_id' => $noteId, ':media_id' => $safeId]);
    }
}

function notas_ensure_tags_table(PDO $pdo): void
{
    if (notas_table_exists($pdo, 'core_note_tags')) {
        return;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS core_note_tags (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                note_id INTEGER NOT NULL,
                tag TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_tags_note ON core_note_tags(note_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_tags_tag ON core_note_tags(tag)');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_core_note_tags_note_tag ON core_note_tags(note_id, tag)');
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS core_note_tags (
            id INT AUTO_INCREMENT PRIMARY KEY,
            note_id INT NOT NULL,
            tag VARCHAR(60) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_core_note_tags_note (note_id),
            INDEX idx_core_note_tags_tag (tag),
            UNIQUE KEY uq_core_note_tags_note_tag (note_id, tag)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function notas_sync_tags(PDO $pdo, int $noteId, array $tags): void
{
    notas_ensure_tags_table($pdo);
    $pdo->prepare('DELETE FROM core_note_tags WHERE note_id = :note_id')->execute([':note_id' => $noteId]);
    if ($tags === []) {
        return;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO core_note_tags (note_id, tag) VALUES (:note_id, :tag)');
    } else {
        $stmt = $pdo->prepare('INSERT INTO core_note_tags (note_id, tag) VALUES (:note_id, :tag) ON DUPLICATE KEY UPDATE id = id');
    }
    foreach ($tags as $tag) {
        $safeTag = trim((string) $tag);
        if ($safeTag === '') {
            continue;
        }
        $stmt->execute([':note_id' => $noteId, ':tag' => $safeTag]);
    }
}

function notas_ensure_categories_table(PDO $pdo): void
{
    if (!notas_table_exists($pdo, 'core_note_categories')) {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS core_note_categories (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL,
                    color TEXT NOT NULL DEFAULT '#F59E0B',
                    sort_order INTEGER NOT NULL DEFAULT 0,
                    is_active INTEGER NOT NULL DEFAULT 1,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_core_note_categories_name ON core_note_categories(name)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_categories_active_sort ON core_note_categories(is_active, sort_order, name)');
        } else {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS core_note_categories (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(120) NOT NULL,
                    color CHAR(7) NOT NULL DEFAULT '#F59E0B',
                    sort_order INT NOT NULL DEFAULT 0,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_core_note_categories_name (name),
                    KEY idx_core_note_categories_active_sort (is_active, sort_order, name)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
    }
    $checkStmt = $pdo->prepare('SELECT id FROM core_note_categories WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $checkStmt->execute([':name' => 'General']);
    if ($checkStmt->fetchColumn()) {
        return;
    }

    $insertStmt = $pdo->prepare('
        INSERT INTO core_note_categories (name, color, sort_order, is_active, created_at, updated_at)
        VALUES (:name, :color, :sort_order, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $insertStmt->execute([
        ':name' => 'General',
        ':color' => '#F59E0B',
        ':sort_order' => 0,
        ':is_active' => 1,
    ]);
}

function notas_upsert_categoria(PDO $pdo, string $name, ?string $color = null, ?int $sortOrder = null, ?int $isActive = null): void
{
    notas_ensure_categories_table($pdo);

    $safeName = notas_categoria_normalizada($name);
    if ($safeName === '' || notas_categoria_es_color($safeName)) {
        return;
    }

    $existingStmt = $pdo->prepare('SELECT id FROM core_note_categories WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $existingStmt->execute([':name' => $safeName]);
    $existingId = (int) ($existingStmt->fetchColumn() ?: 0);

    if ($existingId > 0) {
        $updates = [];
        $params = [':id' => $existingId];
        if ($color !== null) {
            $updates[] = 'color = :color';
            $params[':color'] = notas_color_normalizado($color, '#F59E0B');
        }
        if ($sortOrder !== null) {
            $updates[] = 'sort_order = :sort_order';
            $params[':sort_order'] = max(0, $sortOrder);
        }
        if ($isActive !== null) {
            $updates[] = 'is_active = :is_active';
            $params[':is_active'] = $isActive === 1 ? 1 : 0;
        }
        if ($updates === []) {
            return;
        }
        $updates[] = 'updated_at = CURRENT_TIMESTAMP';
        $stmt = $pdo->prepare('UPDATE core_note_categories SET ' . implode(', ', $updates) . ' WHERE id = :id');
        $stmt->execute($params);
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO core_note_categories (name, color, sort_order, is_active, created_at, updated_at) '
        . 'VALUES (:name, :color, :sort_order, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
    );
    $stmt->execute([
        ':name' => $safeName,
        ':color' => notas_color_normalizado($color, '#F59E0B'),
        ':sort_order' => max(0, $sortOrder ?? 0),
        ':is_active' => $isActive === null || $isActive === 1 ? 1 : 0,
    ]);
}

function notas_seed_categories_from_notes(PDO $pdo): void
{
    notas_ensure_categories_table($pdo);
    if (!notas_table_exists($pdo, 'core_notes')) {
        return;
    }

    $stmt = $pdo->query("
        SELECT DISTINCT TRIM(COALESCE(category, '')) AS category_name
        FROM core_notes
        WHERE COALESCE(TRIM(category), '') <> ''
        ORDER BY category_name ASC
    ");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [];
    foreach ($rows as $row) {
        $name = notas_categoria_normalizada((string) $row);
        if ($name === '' || notas_categoria_es_color($name)) {
            continue;
        }
        notas_upsert_categoria($pdo, $name, '#F59E0B', 0, 1);
    }
}

function notas_listar_categorias(PDO $pdo, bool $onlyActive = false): array
{
    notas_seed_categories_from_notes($pdo);
    $sql = 'SELECT id, name, color, sort_order, is_active FROM core_note_categories';
    if ($onlyActive) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY is_active DESC, sort_order ASC, name ASC';
    $stmt = $pdo->query($sql);
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}
