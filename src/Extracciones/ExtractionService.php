<?php
declare(strict_types=1);

namespace App\Extracciones;

use PDO;
use RuntimeException;

final class ExtractionService
{
    private const RECORD_STATUSES = ['pending_review', 'reviewed', 'discarded'];
    private const QUALIFICATIONS = ['pendiente', 'interesante', 'prioritario', 'listo_lead'];
    private const PRIORITIES = ['baja', 'media', 'alta'];
    private const CONTACT_STATUSES = ['pending', 'contacted', 'replied', 'bounced', 'do_not_contact'];

    public function __construct(private PDO $pdo)
    {
    }

    public function list(array $filters = []): array
    {
        $this->ensureLegacyColumns();
        $limit = min(100, max(1, (int) ($filters['limit'] ?? 25)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $where = [];
        $params = [];

        foreach (['status' => self::RECORD_STATUSES, 'qualification' => self::QUALIFICATIONS, 'priority' => self::PRIORITIES, 'contact_status' => self::CONTACT_STATUSES] as $key => $allowed) {
            $value = strtolower(trim((string) ($filters[$key] ?? '')));
            if ($value !== '' && in_array($value, $allowed, true)) {
                $column = match ($key) {
                    'qualification' => "COALESCE(r.qualification_status, 'pendiente')",
                    'priority' => "COALESCE(r.priority_level, 'media')",
                    default => $key === 'contact_status' ? "COALESCE(r.contact_status, 'pending')" : 'r.status',
                };
                $where[] = $column . ' = :' . $key;
                $params[':' . $key] = $value;
            }
        }
        $batchId = max(0, (int) ($filters['batch_id'] ?? 0));
        if ($batchId > 0) { $where[] = 'r.batch_id = :batch_id'; $params[':batch_id'] = $batchId; }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(r.business_name LIKE :q OR r.address LIKE :q OR r.website LIKE :q OR r.introduction LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM core_extraction_records r {$whereSql}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $sql = "SELECT r.id, r.batch_id, r.business_name, r.address, r.website, r.phone_number, r.emails_json,
                    r.introduction, r.image_path, r.status, r.qualification_status, r.priority_level, r.quick_note,
                    r.tags_text, r.contact_status, r.contact_channel, r.last_contacted_at, r.last_contact_note,
                    r.linked_entity_type, r.linked_entity_id, r.created_at, r.updated_at,
                    b.batch_name, b.batch_uid, b.query_text, b.source_app
                FROM core_extraction_records r INNER JOIN core_extraction_batches b ON b.id = r.batch_id
                {$whereSql} ORDER BY r.created_at DESC, r.id DESC LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) { $stmt->bindValue($key, $value); }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = array_map(fn(array $row): array => $this->summary($row), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit, 'pages' => max(1, (int) ceil($total / $limit))];
    }

    public function detail(int $recordId): ?array
    {
        $this->ensureLegacyColumns();
        $stmt = $this->pdo->prepare("SELECT r.*, b.batch_name, b.batch_uid, b.query_text, b.source_app, b.raw_payload_json AS batch_source_payload_json
            FROM core_extraction_records r INNER JOIN core_extraction_batches b ON b.id = r.batch_id WHERE r.id = :id LIMIT 1");
        $stmt->execute([':id' => $recordId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { return null; }
        $detail = $this->summary($row);
        $detail['place_type'] = (string) ($row['place_type'] ?? '');
        $detail['store_shopping'] = (string) ($row['store_shopping'] ?? '');
        $detail['in_store_pickup'] = (string) ($row['in_store_pickup'] ?? '');
        $detail['store_delivery'] = (string) ($row['store_delivery'] ?? '');
        $detail['opens_at'] = (string) ($row['opens_at'] ?? '');
        $detail['reviews_count'] = (int) ($row['reviews_count'] ?? 0);
        $detail['reviews_average'] = (float) ($row['reviews_average'] ?? 0);
        $detail['source_payload'] = $this->decodeJson((string) ($row['source_payload_json'] ?? '{}'));
        $detail['events'] = $this->events($recordId);
        return $detail;
    }

    public function update(int $recordId, array $input, string $actorReference): array
    {
        $this->ensureLegacyColumns();
        if ($this->detail($recordId) === null) { throw new RuntimeException('Extracción no encontrada.'); }
        $set = [];
        $params = [':id' => $recordId];
        $event = [];
        $map = [
            'status' => ['column' => 'status', 'allowed' => self::RECORD_STATUSES],
            'qualification_status' => ['column' => 'qualification_status', 'allowed' => self::QUALIFICATIONS],
            'priority_level' => ['column' => 'priority_level', 'allowed' => self::PRIORITIES],
            'contact_status' => ['column' => 'contact_status', 'allowed' => self::CONTACT_STATUSES],
            'linked_entity_type' => ['column' => 'linked_entity_type', 'allowed' => ['prospect', 'client', '']],
        ];
        foreach ($map as $field => $definition) {
            if (!array_key_exists($field, $input)) { continue; }
            $value = strtolower(trim((string) $input[$field]));
            if (!in_array($value, $definition['allowed'], true)) { throw new RuntimeException('Valor inválido para ' . $field . '.'); }
            $set[] = $definition['column'] . ' = :' . $field;
            $params[':' . $field] = $value;
            $event[$field] = $value;
        }
        foreach (['quick_note' => 1000, 'last_contact_note' => 1000, 'tags_text' => 500, 'contact_channel' => 60] as $field => $max) {
            if (!array_key_exists($field, $input)) { continue; }
            $value = $this->truncate(trim((string) $input[$field]), $max);
            if ($field === 'tags_text') { $value = $this->normalizeTags($value); }
            $set[] = $field . ' = :' . $field;
            $params[':' . $field] = $value;
            $event[$field] = $value;
        }
        if (array_key_exists('linked_entity_id', $input)) {
            $entityId = max(0, (int) $input['linked_entity_id']);
            $set[] = 'linked_entity_id = :linked_entity_id'; $params[':linked_entity_id'] = $entityId; $event['linked_entity_id'] = $entityId;
        }
        if ($set === []) { throw new RuntimeException('No hay campos actualizables.'); }
        if (array_key_exists('contact_status', $event) && $event['contact_status'] !== 'pending') { $set[] = 'last_contacted_at = ' . $this->nowExpression(); }
        $set[] = 'updated_at = ' . $this->nowExpression();
        $stmt = $this->pdo->prepare('UPDATE core_extraction_records SET ' . implode(', ', $set) . ' WHERE id = :id');
        $stmt->execute($params);
        $this->log($recordId, 'record_updated', $actorReference, $event);
        return $this->detail($recordId) ?? throw new RuntimeException('No se pudo recuperar la extracción.');
    }

    public function registerContactAttempt(int $recordId, array $input, string $actorReference): array
    {
        $channel = $this->truncate(strtolower(trim((string) ($input['channel'] ?? ''))), 60);
        if ($channel === '') { throw new RuntimeException('Debes indicar el canal del contacto.'); }
        $status = strtolower(trim((string) ($input['contact_status'] ?? 'contacted')));
        if (!in_array($status, self::CONTACT_STATUSES, true) || $status === 'pending') { throw new RuntimeException('Estado de contacto inválido.'); }
        $record = $this->update($recordId, ['contact_status' => $status, 'contact_channel' => $channel, 'last_contact_note' => (string) ($input['note'] ?? '')], $actorReference);
        $this->log($recordId, 'contact_attempt_registered', $actorReference, ['channel' => $channel, 'contact_status' => $status, 'message_id' => trim((string) ($input['message_id'] ?? ''))]);
        return $record;
    }

    public function events(int $recordId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT id, event_type, actor_type, actor_reference, payload_json, created_at FROM core_extraction_agent_events WHERE record_id = :id ORDER BY id DESC LIMIT 100');
            $stmt->execute([':id' => $recordId]);
        } catch (\Throwable) { return []; }
        return array_map(function (array $row): array { $row['payload'] = $this->decodeJson((string) ($row['payload_json'] ?? '{}')); unset($row['payload_json']); return $row; }, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    private function summary(array $row): array
    {
        return ['id' => (int) ($row['id'] ?? 0), 'batch_id' => (int) ($row['batch_id'] ?? 0), 'batch_name' => (string) ($row['batch_name'] ?? ''), 'batch_uid' => (string) ($row['batch_uid'] ?? ''), 'query_text' => (string) ($row['query_text'] ?? ''), 'source_app' => (string) ($row['source_app'] ?? ''), 'business_name' => (string) ($row['business_name'] ?? ''), 'address' => (string) ($row['address'] ?? ''), 'website' => (string) ($row['website'] ?? ''), 'phone_number' => (string) ($row['phone_number'] ?? ''), 'emails' => $this->decodeJson((string) ($row['emails_json'] ?? '[]')), 'introduction' => (string) ($row['introduction'] ?? ''), 'image_path' => (string) ($row['image_path'] ?? ''), 'status' => (string) ($row['status'] ?? 'pending_review'), 'qualification_status' => (string) ($row['qualification_status'] ?? 'pendiente'), 'priority_level' => (string) ($row['priority_level'] ?? 'media'), 'quick_note' => (string) ($row['quick_note'] ?? ''), 'tags_text' => (string) ($row['tags_text'] ?? ''), 'contact_status' => (string) ($row['contact_status'] ?? 'pending'), 'contact_channel' => (string) ($row['contact_channel'] ?? ''), 'last_contacted_at' => (string) ($row['last_contacted_at'] ?? ''), 'last_contact_note' => (string) ($row['last_contact_note'] ?? ''), 'linked_entity_type' => (string) ($row['linked_entity_type'] ?? ''), 'linked_entity_id' => (int) ($row['linked_entity_id'] ?? 0), 'created_at' => (string) ($row['created_at'] ?? ''), 'updated_at' => (string) ($row['updated_at'] ?? '')];
    }

    private function log(int $recordId, string $eventType, string $actorReference, array $payload): void
    {
        try { $stmt = $this->pdo->prepare('INSERT INTO core_extraction_agent_events (record_id, event_type, actor_type, actor_reference, payload_json, created_at) VALUES (:record_id, :event_type, :actor_type, :actor_reference, :payload_json, ' . $this->nowExpression() . ')'); $stmt->execute([':record_id' => $recordId, ':event_type' => $eventType, ':actor_type' => 'api', ':actor_reference' => $this->truncate($actorReference, 190), ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]); } catch (\Throwable) { }
    }

    private function ensureLegacyColumns(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $columns = [];
        if ($driver === 'sqlite') { foreach ($this->pdo->query('PRAGMA table_info(core_extraction_records)')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $columns[strtolower((string) $row['name'])] = true; } $definitions = ['qualification_status' => "TEXT DEFAULT 'pendiente'", 'priority_level' => "TEXT DEFAULT 'media'", 'quick_note' => "TEXT DEFAULT ''", 'tags_text' => "TEXT DEFAULT ''", 'contact_status' => "TEXT DEFAULT 'pending'", 'contact_channel' => "TEXT DEFAULT ''", 'last_contacted_at' => 'TEXT DEFAULT NULL', 'last_contact_note' => "TEXT DEFAULT ''", 'linked_entity_type' => "TEXT DEFAULT ''", 'linked_entity_id' => 'INTEGER DEFAULT 0']; }
        else { $stmt = $this->pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'core_extraction_records'"); $stmt->execute(); foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $columns[strtolower((string) $row['COLUMN_NAME'])] = true; } $definitions = ['qualification_status' => "VARCHAR(30) NOT NULL DEFAULT 'pendiente'", 'priority_level' => "VARCHAR(20) NOT NULL DEFAULT 'media'", 'quick_note' => 'TEXT NULL', 'tags_text' => 'TEXT NULL', 'contact_status' => "VARCHAR(30) NOT NULL DEFAULT 'pending'", 'contact_channel' => "VARCHAR(60) NOT NULL DEFAULT ''", 'last_contacted_at' => 'DATETIME NULL', 'last_contact_note' => 'TEXT NULL', 'linked_entity_type' => "VARCHAR(30) NOT NULL DEFAULT ''", 'linked_entity_id' => 'INT UNSIGNED NOT NULL DEFAULT 0']; }
        foreach ($definitions as $column => $definition) { if (!isset($columns[$column])) { $this->pdo->exec('ALTER TABLE core_extraction_records ADD COLUMN ' . $column . ' ' . $definition); } }
    }

    private function nowExpression(): string { return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()'; }
    private function decodeJson(string $json): array { $decoded = json_decode($json, true); return is_array($decoded) ? $decoded : []; }
    private function truncate(string $value, int $length): string { return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length); }
    private function normalizeTags(string $value): string { return implode(', ', array_values(array_filter(array_unique(array_map('trim', preg_split('/,/', $value) ?: []))))); }
}
