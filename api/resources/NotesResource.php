<?php
namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use PDO;

class NotesResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'notes:read');

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        $search = trim((string) ($_GET['q'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? ''));
        $tag = trim((string) ($_GET['tag'] ?? ''));

        $where = ['1=1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(n.title LIKE :q OR n.content LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }
        if ($category !== '') {
            $where[] = 'n.category = :category';
            $params[':category'] = $category;
        }
        if ($tag !== '') {
            if (!$this->tableExists('core_note_tags')) {
                Response::json([
                    'ok' => true,
                    'data' => [],
                    'count' => 0,
                    'total' => 0,
                    'page' => $page,
                    'pages' => 0,
                ]);
            }
            $where[] = 'EXISTS (SELECT 1 FROM core_note_tags nt WHERE nt.note_id = n.id AND nt.tag = :tag)';
            $params[':tag'] = $tag;
        }
        $whereClause = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM core_notes n WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $listStmt = $this->pdo->prepare("
            SELECT n.id, n.title, n.content, n.category, n.client_id, n.prospect_id, n.task_id, n.media_id, n.created_at, n.updated_at
            FROM core_notes n
            WHERE {$whereClause}
            ORDER BY n.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $listStmt->bindValue($k, $v);
        }
        $listStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listStmt->execute();
        $rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);

        $ids = array_values(array_filter(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows)));
        $tagsMap = $this->fetchTagsMap($ids);
        $mediaMap = $this->fetchMediaMap($ids);

        $items = [];
        foreach ($rows as $row) {
            $noteId = (int) ($row['id'] ?? 0);
            $items[] = [
                'id' => $noteId,
                'title' => (string) ($row['title'] ?? ''),
                'content' => (string) ($row['content'] ?? ''),
                'category' => (string) ($row['category'] ?? 'General'),
                'client_id' => (int) ($row['client_id'] ?? 0),
                'prospect_id' => (int) ($row['prospect_id'] ?? 0),
                'task_id' => (int) ($row['task_id'] ?? 0),
                'media_id' => (int) ($row['media_id'] ?? 0),
                'media_ids' => $mediaMap[$noteId] ?? [],
                'tags' => $tagsMap[$noteId] ?? [],
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }

        Response::json([
            'ok' => true,
            'data' => $items,
            'count' => count($items),
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil(max(1, $total) / $limit),
        ]);
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'notes:read');
        Response::ok($this->fetchNotePayload($id));
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'notes:write');
        $body = $this->jsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        $content = trim((string) ($body['content'] ?? ''));
        if ($title === '' || $content === '') {
            Response::validation('Error de validación', [['field' => 'title/content', 'message' => 'title y content son obligatorios']]);
        }
        $category = trim((string) ($body['category'] ?? 'General'));
        if ($category === '') {
            $category = 'General';
        }
        $clientId = max(0, (int) ($body['client_id'] ?? 0));
        $prospectId = max(0, (int) ($body['prospect_id'] ?? 0));
        $taskId = max(0, (int) ($body['task_id'] ?? 0));
        $mediaId = max(0, (int) ($body['media_id'] ?? 0));
        $mediaIds = $this->parseIntList($body['media_ids'] ?? []);
        if ($mediaId > 0 && !in_array($mediaId, $mediaIds, true)) {
            $mediaIds[] = $mediaId;
        }
        $tags = $this->parseTags($body['tags'] ?? []);

        $this->pdo->beginTransaction();
        $stmt = $this->pdo->prepare("
            INSERT INTO core_notes (title, content, category, source_type, source_module, source_ref, is_editable, client_id, prospect_id, task_id, media_id, created_by_user_id)
            VALUES (:title, :content, :category, 'manual', 'api', NULL, 1, :client_id, :prospect_id, :task_id, :media_id, :created_by)
        ");
        $stmt->execute([
            ':title' => $title,
            ':content' => $content,
            ':category' => $category,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
            ':created_by' => (int) ($this->apiKey['user_id'] ?? 0) > 0 ? (int) $this->apiKey['user_id'] : null,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->syncTags($id, $tags);
        $this->syncMediaLinks($id, $mediaIds);
        $this->pdo->commit();

        Response::created($this->fetchNotePayload($id), 'Nota creada');
    }

    public function update(int $id): never
    {
        Auth::requireScope($this->apiKey, 'notes:write');
        $exists = $this->pdo->prepare("SELECT id FROM core_notes WHERE id = :id LIMIT 1");
        $exists->execute([':id' => $id]);
        if (!$exists->fetchColumn()) {
            Response::notFound('Nota');
        }
        $body = $this->jsonBody();

        $allowed = ['title', 'content', 'category', 'client_id', 'prospect_id', 'task_id', 'media_id'];
        $sets = [];
        $params = [':id' => $id];
        foreach ($allowed as $field) {
            if (!array_key_exists($field, $body)) {
                continue;
            }
            $sets[] = "{$field} = :{$field}";
            $params[":{$field}"] = in_array($field, ['client_id', 'prospect_id', 'task_id', 'media_id'], true)
                ? (max(0, (int) $body[$field]) > 0 ? max(0, (int) $body[$field]) : null)
                : (string) $body[$field];
        }
        if ($sets !== []) {
            $sets[] = 'updated_at = CURRENT_TIMESTAMP';
            $stmt = $this->pdo->prepare('UPDATE core_notes SET ' . implode(', ', $sets) . ' WHERE id = :id');
            $stmt->execute($params);
        }

        if (array_key_exists('tags', $body)) {
            $this->syncTags($id, $this->parseTags($body['tags']));
        }
        if (array_key_exists('media_ids', $body)) {
            $this->syncMediaLinks($id, $this->parseIntList($body['media_ids']));
        }

        Response::ok($this->fetchNotePayload($id), 'Nota actualizada');
    }

    public function destroy(int $id): never
    {
        Auth::requireScope($this->apiKey, 'notes:write');
        $exists = $this->pdo->prepare("SELECT id FROM core_notes WHERE id = :id LIMIT 1");
        $exists->execute([':id' => $id]);
        if (!$exists->fetchColumn()) {
            Response::notFound('Nota');
        }

        $this->pdo->beginTransaction();
        if ($this->tableExists('core_note_assignments')) {
            $this->pdo->prepare('DELETE FROM core_note_assignments WHERE note_id = :id')->execute([':id' => $id]);
        }
        if ($this->tableExists('core_note_media_links')) {
            $this->pdo->prepare('DELETE FROM core_note_media_links WHERE note_id = :id')->execute([':id' => $id]);
        }
        if ($this->tableExists('core_note_tags')) {
            $this->pdo->prepare('DELETE FROM core_note_tags WHERE note_id = :id')->execute([':id' => $id]);
        }
        if ($this->tableExists('core_note_thread_messages')) {
            $this->pdo->prepare('DELETE FROM core_note_thread_messages WHERE note_id = :id')->execute([':id' => $id]);
        }
        $this->pdo->prepare('DELETE FROM core_notes WHERE id = :id')->execute([':id' => $id]);
        $this->pdo->commit();

        Response::ok(['id' => $id], 'Nota eliminada');
    }

    private function fetchTagsMap(array $noteIds): array
    {
        if ($noteIds === [] || !$this->tableExists('core_note_tags')) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($noteIds), '?'));
        $stmt = $this->pdo->prepare("SELECT note_id, tag FROM core_note_tags WHERE note_id IN ($placeholders) ORDER BY tag ASC");
        $stmt->execute($noteIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nid = (int) ($row['note_id'] ?? 0);
            $tag = trim((string) ($row['tag'] ?? ''));
            if ($nid <= 0 || $tag === '') {
                continue;
            }
            $map[$nid][] = $tag;
        }
        return $map;
    }

    private function fetchMediaMap(array $noteIds): array
    {
        if ($noteIds === [] || !$this->tableExists('core_note_media_links')) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($noteIds), '?'));
        $stmt = $this->pdo->prepare("SELECT note_id, media_id FROM core_note_media_links WHERE note_id IN ($placeholders)");
        $stmt->execute($noteIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nid = (int) ($row['note_id'] ?? 0);
            $mid = (int) ($row['media_id'] ?? 0);
            if ($nid <= 0 || $mid <= 0) {
                continue;
            }
            $map[$nid][] = $mid;
        }
        return $map;
    }

    private function syncTags(int $noteId, array $tags): void
    {
        $this->ensureTagsTable();
        $this->pdo->prepare('DELETE FROM core_note_tags WHERE note_id = :id')->execute([':id' => $noteId]);
        if ($tags === []) {
            return;
        }
        $stmt = $driver === 'sqlite'
            ? $this->pdo->prepare('INSERT OR IGNORE INTO core_note_tags (note_id, tag) VALUES (:note_id, :tag)')
            : $this->pdo->prepare('INSERT INTO core_note_tags (note_id, tag) VALUES (:note_id, :tag) ON DUPLICATE KEY UPDATE id=id');
        foreach ($tags as $tag) {
            $stmt->execute([':note_id' => $noteId, ':tag' => $tag]);
        }
    }

    private function syncMediaLinks(int $noteId, array $mediaIds): void
    {
        $this->ensureMediaLinksTable();
        $this->pdo->prepare('DELETE FROM core_note_media_links WHERE note_id = :id')->execute([':id' => $noteId]);
        if ($mediaIds === []) {
            return;
        }
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $stmt = $driver === 'sqlite'
            ? $this->pdo->prepare('INSERT OR IGNORE INTO core_note_media_links (note_id, media_id) VALUES (:note_id, :media_id)')
            : $this->pdo->prepare('INSERT INTO core_note_media_links (note_id, media_id) VALUES (:note_id, :media_id) ON DUPLICATE KEY UPDATE id=id');
        foreach ($mediaIds as $mid) {
            if ($mid <= 0) {
                continue;
            }
            $stmt->execute([':note_id' => $noteId, ':media_id' => $mid]);
        }
    }

    private function fetchNotePayload(int $id): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM core_notes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            Response::notFound('Nota');
        }
        $tagsMap = $this->fetchTagsMap([$id]);
        $mediaMap = $this->fetchMediaMap([$id]);
        $row['tags'] = $tagsMap[$id] ?? [];
        $row['media_ids'] = $mediaMap[$id] ?? [];
        return $row;
    }

    private function ensureTagsTable(): void
    {
        if ($this->tableExists('core_note_tags')) {
            return;
        }
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS core_note_tags (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                note_id INTEGER NOT NULL,
                tag TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_tags_note ON core_note_tags(note_id)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_tags_tag ON core_note_tags(tag)');
            $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_core_note_tags_note_tag ON core_note_tags(note_id, tag)');
            return;
        }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS core_note_tags (
            id INT AUTO_INCREMENT PRIMARY KEY,
            note_id INT NOT NULL,
            tag VARCHAR(60) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_core_note_tags_note (note_id),
            INDEX idx_core_note_tags_tag (tag),
            UNIQUE KEY uq_core_note_tags_note_tag (note_id, tag)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function ensureMediaLinksTable(): void
    {
        if ($this->tableExists('core_note_media_links')) {
            return;
        }
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS core_note_media_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                note_id INTEGER NOT NULL,
                media_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_note_media_links_note ON core_note_media_links(note_id)');
            $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_core_note_media_links_note_media ON core_note_media_links(note_id, media_id)');
            return;
        }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS core_note_media_links (
            id INT AUTO_INCREMENT PRIMARY KEY,
            note_id INT NOT NULL,
            media_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_core_note_media_links_note (note_id),
            UNIQUE KEY uq_core_note_media_links_note_media (note_id, media_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function parseIntList($raw): array
    {
        $source = is_array($raw) ? $raw : preg_split('/[\s,;]+/u', (string) $raw);
        $out = [];
        foreach ((array) $source as $v) {
            $id = (int) $v;
            if ($id > 0) {
                $out[$id] = $id;
            }
        }
        return array_values($out);
    }

    private function parseTags($raw): array
    {
        $source = is_array($raw) ? $raw : preg_split('/[\s,;]+/u', (string) $raw);
        $out = [];
        foreach ((array) $source as $v) {
            $tag = trim((string) $v);
            if ($tag === '') {
                continue;
            }
            if (mb_strlen($tag, 'UTF-8') > 60) {
                $tag = mb_substr($tag, 0, 60, 'UTF-8');
            }
            $out[mb_strtolower($tag, 'UTF-8')] = $tag;
        }
        return array_values($out);
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function tableExists(string $table): bool
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name');
        $stmt->execute([':name' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}
