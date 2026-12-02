<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use PDO;
use Throwable;

final class InboundResource
{
    private const DEFAULT_MAX_PAYLOAD_BYTES = 262144; // 256KB

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function mappingsIndex(): never
    {
        Auth::requireScope($this->apiKey, 'inbound:read');
        $stmt = $this->pdo->prepare("
            SELECT id, name, event_name, target_entity, field_map_json, transformation_rules_json, require_signature, is_active, created_at, updated_at
            FROM webhook_inbound_mappings
            ORDER BY event_name ASC, id DESC
        ");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['field_map'] = $this->safeJsonDecode((string) ($row['field_map_json'] ?? '{}'));
            $row['transformation_rules'] = $this->safeJsonDecode((string) ($row['transformation_rules_json'] ?? '{}'));
            unset($row['field_map_json'], $row['transformation_rules_json']);
        }
        Response::collection($rows);
    }

    public function mappingsStore(): never
    {
        Auth::requireScope($this->apiKey, 'inbound:write');
        $body = $this->jsonBody();
        $name = trim((string) ($body['name'] ?? ''));
        $eventName = strtolower(trim((string) ($body['event_name'] ?? '')));
        $target = strtolower(trim((string) ($body['target_entity'] ?? '')));
        $fieldMap = is_array($body['field_map'] ?? null) ? (array) $body['field_map'] : [];
        $rules = is_array($body['transformation_rules'] ?? null) ? (array) $body['transformation_rules'] : [];
        $isActive = (int) ($body['is_active'] ?? 1) === 1 ? 1 : 0;
        $requireSignature = (int) ($body['require_signature'] ?? 0) === 1 ? 1 : 0;
        $signingSecret = trim((string) ($body['signing_secret'] ?? ''));
        if ($requireSignature === 1 && $signingSecret === '') {
            $signingSecret = bin2hex(random_bytes(32));
        }

        if ($name === '') {
            Response::validation('Error de validación', [['field' => 'name', 'message' => 'name es obligatorio']]);
        }
        if (!preg_match('/^[a-z0-9._:-]{2,120}$/', $eventName)) {
            Response::validation('Error de validación', [['field' => 'event_name', 'message' => 'event_name inválido']]);
        }
        if (!in_array($target, ['prospect', 'client', 'task'], true)) {
            Response::validation('Error de validación', [['field' => 'target_entity', 'message' => 'target_entity inválido']]);
        }
        if ($fieldMap === []) {
            Response::validation('Error de validación', [['field' => 'field_map', 'message' => 'field_map no puede estar vacío']]);
        }

        $normalizedMap = $this->normalizeFieldMap($target, $fieldMap);
        if ($normalizedMap === []) {
            Response::validation('Error de validación', [['field' => 'field_map', 'message' => 'field_map sin entradas válidas']]);
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO webhook_inbound_mappings
            (name, event_name, target_entity, field_map_json, transformation_rules_json, require_signature, signing_secret, is_active, created_by, created_at, updated_at)
            VALUES
            (:name, :event_name, :target_entity, :field_map_json, :transformation_rules_json, :require_signature, :signing_secret, :is_active, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':name' => $name,
            ':event_name' => $eventName,
            ':target_entity' => $target,
            ':field_map_json' => json_encode($normalizedMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':transformation_rules_json' => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':require_signature' => $requireSignature,
            ':signing_secret' => $signingSecret !== '' ? $signingSecret : null,
            ':is_active' => $isActive,
            ':created_by' => (int) ($this->apiKey['user_id'] ?? 0) > 0 ? (int) $this->apiKey['user_id'] : null,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $row = $this->fetchMapping($id);
        Response::created($row, 'Inbound mapping creado');
    }

    public function mappingsDelete(int $id): never
    {
        Auth::requireScope($this->apiKey, 'inbound:write');
        $id = max(0, $id);
        if ($id <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'id inválido']]);
        }
        $stmt = $this->pdo->prepare('DELETE FROM webhook_inbound_mappings WHERE id = :id');
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() < 1) {
            Response::notFound('Inbound mapping');
        }
        Response::ok(['id' => $id], 'Inbound mapping eliminado');
    }

    public function mappingsUpdate(int $id): never
    {
        Auth::requireScope($this->apiKey, 'inbound:write');
        $id = max(0, $id);
        if ($id <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'id inválido']]);
        }
        $current = $this->fetchMapping($id);
        if ($current === []) {
            Response::notFound('Inbound mapping');
        }

        $body = $this->jsonBody();
        $name = trim((string) ($body['name'] ?? ($current['name'] ?? '')));
        $eventName = strtolower(trim((string) ($body['event_name'] ?? ($current['event_name'] ?? ''))));
        $target = strtolower(trim((string) ($body['target_entity'] ?? ($current['target_entity'] ?? ''))));
        $fieldMap = is_array($body['field_map'] ?? null) ? (array) $body['field_map'] : ((array) ($current['field_map'] ?? []));
        $rules = is_array($body['transformation_rules'] ?? null) ? (array) $body['transformation_rules'] : ((array) ($current['transformation_rules'] ?? []));
        $isActive = array_key_exists('is_active', $body) ? ((int) ($body['is_active'] ?? 0) === 1 ? 1 : 0) : (int) ($current['is_active'] ?? 1);
        $requireSignature = array_key_exists('require_signature', $body) ? ((int) ($body['require_signature'] ?? 0) === 1 ? 1 : 0) : (int) ($current['require_signature'] ?? 0);
        $signingSecret = trim((string) ($body['signing_secret'] ?? ($current['signing_secret'] ?? '')));
        if ($requireSignature === 1 && $signingSecret === '') {
            $signingSecret = bin2hex(random_bytes(32));
        }

        if ($name === '' || !preg_match('/^[a-z0-9._:-]{2,120}$/', $eventName) || !in_array($target, ['prospect', 'client', 'task'], true) || !is_array($fieldMap) || $fieldMap === []) {
            Response::validation('Error de validación', [['field' => '*', 'message' => 'datos inválidos de mapping']]);
        }
        $normalizedMap = $this->normalizeFieldMap($target, $fieldMap);
        if ($normalizedMap === []) {
            Response::validation('Error de validación', [['field' => 'field_map', 'message' => 'field_map sin columnas válidas para el target']]);
        }

        $stmt = $this->pdo->prepare("
            UPDATE webhook_inbound_mappings
            SET name = :name,
                event_name = :event_name,
                target_entity = :target_entity,
                field_map_json = :field_map_json,
                transformation_rules_json = :rules_json,
                require_signature = :require_signature,
                signing_secret = :signing_secret,
                is_active = :is_active,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':name' => $name,
            ':event_name' => $eventName,
            ':target_entity' => $target,
            ':field_map_json' => json_encode($normalizedMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':rules_json' => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':require_signature' => $requireSignature,
            ':signing_secret' => $signingSecret !== '' ? $signingSecret : null,
            ':is_active' => $isActive,
            ':id' => $id,
        ]);
        Response::ok($this->fetchMapping($id), 'Inbound mapping actualizado');
    }

    public function mappingsTest(int $id): never
    {
        Auth::requireScope($this->apiKey, 'inbound:write');
        $id = max(0, $id);
        if ($id <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'id inválido']]);
        }
        $mapping = $this->fetchMapping($id);
        if ($mapping === []) {
            Response::notFound('Inbound mapping');
        }

        $payload = $this->jsonBody();
        if (!is_array($payload) || $payload === []) {
            Response::validation('Payload de prueba vacío');
        }

        $mapped = $this->applyMapping($payload, (array) ($mapping['field_map'] ?? []));
        $transformed = $this->applyTransformations($mapped, (array) ($mapping['transformation_rules'] ?? []));

        Response::ok([
            'mapping_id' => $id,
            'target_entity' => (string) ($mapping['target_entity'] ?? ''),
            'input' => $payload,
            'mapped' => $mapped,
            'transformed' => $transformed,
        ], 'Test de mapping OK');
    }

    public function ingest(string $eventName): never
    {
        Auth::requireScope($this->apiKey, 'inbound:write');
        $eventName = strtolower(trim($eventName));
        if (!preg_match('/^[a-z0-9._:-]{2,120}$/', $eventName)) {
            Response::validation('Error de validación', [['field' => 'event_name', 'message' => 'event_name inválido']]);
        }

        $rawBody = file_get_contents('php://input');
        $rawBody = is_string($rawBody) ? $rawBody : '';
        $payloadLimit = $this->maxPayloadBytes();
        if ($rawBody !== '' && strlen($rawBody) > $payloadLimit) {
            Response::error('Payload inbound excede límite (' . $payloadLimit . ' bytes)', 413);
        }
        $idempotencyKey = trim((string) ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ''));
        if ($idempotencyKey !== '') {
            $idempotencyKey = mb_substr($idempotencyKey, 0, 190);
        }
        $payload = $this->jsonBodyFromRaw($rawBody);
        if ($payload === []) {
            $payload = $_POST ?: [];
        }
        if (!is_array($payload) || $payload === []) {
            $this->logInbound(null, $eventName, 'ignored', 'payload vacío', null, null, []);
            Response::validation('Payload vacío');
        }

        $mapping = $this->findActiveMapping($eventName);
        if (!$mapping) {
            $this->logInbound(null, $eventName, 'ignored', 'sin mapping activo', null, null, $payload, $idempotencyKey);
            Response::notFound('Mapping inbound para evento');
        }

        if ($idempotencyKey !== '') {
            $existing = $this->findByIdempotency((int) $mapping['id'], $eventName, $idempotencyKey);
            if (is_array($existing)) {
                Response::ok([
                    'event_name' => $eventName,
                    'mapping_id' => (int) $mapping['id'],
                    'idempotency_key' => $idempotencyKey,
                    'deduplicated' => true,
                    'status' => (string) ($existing['status'] ?? 'processed'),
                    'target_entity' => (string) ($existing['created_entity_type'] ?? ''),
                    'entity_id' => (int) ($existing['created_entity_id'] ?? 0),
                    'log_id' => (int) ($existing['id'] ?? 0),
                ], 'Inbound duplicado: resultado previo reutilizado');
            }
        }

        if ((int) ($mapping['require_signature'] ?? 0) === 1) {
            $provided = trim((string) ($_SERVER['HTTP_X_CRM_SIGNATURE'] ?? ''));
            if (!$this->verifySignature($rawBody, $provided, (string) ($mapping['signing_secret'] ?? ''))) {
                $this->logInbound((int) $mapping['id'], $eventName, 'failed', 'firma inválida', null, null, $payload, $idempotencyKey);
                Response::forbidden('Firma inválida');
            }
        }

        $mapped = $this->applyMapping($payload, (array) $mapping['field_map']);
        $mapped = $this->applyTransformations($mapped, (array) $mapping['transformation_rules']);

        try {
            [$entityType, $entityId] = $this->createEntity((string) $mapping['target_entity'], $mapped);
            $this->logInbound((int) $mapping['id'], $eventName, 'processed', 'ok', $entityType, $entityId, $payload, $idempotencyKey);
            Response::created([
                'event_name' => $eventName,
                'mapping_id' => (int) $mapping['id'],
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                'target_entity' => $entityType,
                'entity_id' => $entityId,
            ], 'Inbound procesado');
        } catch (Throwable $e) {
            $this->logInbound((int) $mapping['id'], $eventName, 'failed', mb_substr($e->getMessage(), 0, 240), null, null, $payload, $idempotencyKey);
            Response::error('Inbound failed: ' . $e->getMessage(), 400);
        }
    }

    private function createEntity(string $targetEntity, array $data): array
    {
        if ($targetEntity === 'prospect') {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                throw new \RuntimeException('Prospect requiere name');
            }
            $allowed = ['name', 'prospect_type', 'status', 'source', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'dni', 'notes'];
            $insert = [];
            foreach ($allowed as $f) {
                if (array_key_exists($f, $data)) {
                    $insert[$f] = $data[$f] !== '' ? $data[$f] : null;
                }
            }
            $insert['name'] = $name;
            $insert['prospect_type'] = (string) ($insert['prospect_type'] ?? 'persona');
            $insert['status'] = (string) ($insert['status'] ?? 'nuevo');
            $this->insertDynamic('prospects', $insert);
            $id = (int) $this->pdo->lastInsertId();
            if ($id > 0 && function_exists('app_webhook')) {
                $row = $this->fetchRowById('prospects', $id);
                app_webhook()->fire('prospect.created', $row);
            }
            return ['prospect', $id];
        }

        if ($targetEntity === 'client') {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                throw new \RuntimeException('Cliente requiere name');
            }
            $allowed = ['name', 'client_type', 'lifecycle_stage', 'dni', 'address', 'zip_code', 'city', 'province', 'phone', 'email', 'lead_status', 'lead_source', 'lead_notes'];
            $insert = [];
            foreach ($allowed as $f) {
                if (array_key_exists($f, $data)) {
                    $insert[$f] = $data[$f] !== '' ? $data[$f] : null;
                }
            }
            $insert['name'] = $name;
            $insert['client_type'] = (string) ($insert['client_type'] ?? 'persona');
            $insert['lifecycle_stage'] = (string) ($insert['lifecycle_stage'] ?? 'cliente');
            $this->insertDynamic('clients', $insert);
            $id = (int) $this->pdo->lastInsertId();
            if ($id > 0 && function_exists('app_webhook')) {
                $row = $this->fetchRowById('clients', $id);
                app_webhook()->fire('client.created', $row);
            }
            return ['client', $id];
        }

        if ($targetEntity === 'task') {
            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '') {
                throw new \RuntimeException('Tarea requiere title');
            }
            $allowed = ['title', 'description', 'status', 'priority', 'start_at', 'due_at', 'prospect_id', 'client_id', 'created_by_user_id'];
            $insert = [];
            foreach ($allowed as $f) {
                if (array_key_exists($f, $data)) {
                    $insert[$f] = $data[$f] !== '' ? $data[$f] : null;
                }
            }
            $insert['title'] = $title;
            $insert['status'] = (string) ($insert['status'] ?? 'por_hacer');
            $insert['priority'] = (string) ($insert['priority'] ?? 'media');
            $this->insertDynamic('tasks', $insert);
            return ['task', (int) $this->pdo->lastInsertId()];
        }

        throw new \RuntimeException('target_entity no soportado');
    }

    private function insertDynamic(string $table, array $insert): void
    {
        if ($insert === []) {
            throw new \RuntimeException('sin datos para insertar');
        }
        $cols = implode(', ', array_keys($insert));
        $params = implode(', ', array_map(static fn(string $k): string => ':' . $k, array_keys($insert)));
        $sql = "INSERT INTO {$table} ({$cols}) VALUES ({$params})";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($insert);
    }

    private function fetchRowById(string $table, int $id): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function findActiveMapping(string $eventName): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, event_name, target_entity, field_map_json, transformation_rules_json, require_signature, signing_secret
            FROM webhook_inbound_mappings
            WHERE event_name = :event_name
              AND is_active = 1
            ORDER BY id ASC
            LIMIT 1
        ");
        $stmt->execute([':event_name' => $eventName]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        return [
            'id' => (int) ($row['id'] ?? 0),
            'event_name' => (string) ($row['event_name'] ?? ''),
            'target_entity' => (string) ($row['target_entity'] ?? ''),
            'field_map' => $this->safeJsonDecode((string) ($row['field_map_json'] ?? '{}')),
            'transformation_rules' => $this->safeJsonDecode((string) ($row['transformation_rules_json'] ?? '{}')),
            'require_signature' => (int) ($row['require_signature'] ?? 0),
            'signing_secret' => (string) ($row['signing_secret'] ?? ''),
        ];
    }

    private function applyMapping(array $payload, array $fieldMap): array
    {
        $result = [];
        foreach ($fieldMap as $remote => $local) {
            $remote = trim((string) $remote);
            $local = trim((string) $local);
            if ($remote === '' || $local === '') {
                continue;
            }
            $value = $payload[$remote] ?? null;
            if (is_scalar($value) || $value === null) {
                $result[$local] = $value;
            }
        }
        return $result;
    }

    private function applyTransformations(array $mapped, array $rules): array
    {
        foreach ($rules as $field => $rule) {
            $field = trim((string) $field);
            if ($field === '' || !array_key_exists($field, $mapped)) {
                continue;
            }
            $rule = strtolower(trim((string) $rule));
            $value = $mapped[$field];
            if (!is_scalar($value) && $value !== null) {
                continue;
            }
            $text = trim((string) $value);
            if ($rule === 'trim') {
                $mapped[$field] = $text;
                continue;
            }
            if ($rule === 'lower') {
                $mapped[$field] = mb_strtolower($text, 'UTF-8');
                continue;
            }
            if ($rule === 'upper') {
                $mapped[$field] = mb_strtoupper($text, 'UTF-8');
                continue;
            }
            if ($rule === 'phone_digits') {
                $mapped[$field] = preg_replace('/\D+/', '', $text) ?? '';
                continue;
            }
            if ($rule === 'date_to_datetime') {
                $ts = strtotime($text);
                if ($ts !== false) {
                    $mapped[$field] = date('Y-m-d H:i:s', $ts);
                }
            }
        }
        return $mapped;
    }

    private function fetchMapping(int $id): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, name, event_name, target_entity, field_map_json, transformation_rules_json, require_signature, signing_secret, is_active, created_at, updated_at
            FROM webhook_inbound_mappings
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        if ($row === []) {
            return [];
        }
        $row['field_map'] = $this->safeJsonDecode((string) ($row['field_map_json'] ?? '{}'));
        $row['transformation_rules'] = $this->safeJsonDecode((string) ($row['transformation_rules_json'] ?? '{}'));
        unset($row['field_map_json'], $row['transformation_rules_json']);
        return $row;
    }

    private function safeJsonDecode(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function logInbound(?int $mappingId, string $eventName, string $status, ?string $message, ?string $entityType, ?int $entityId, array $payload, string $idempotencyKey = ''): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO inbound_events_log
            (mapping_id, event_name, status, message, payload_json, idempotency_key, payload_hash, created_entity_type, created_entity_id, created_at)
            VALUES
            (:mapping_id, :event_name, :status, :message, :payload_json, :idempotency_key, :payload_hash, :created_entity_type, :created_entity_id, CURRENT_TIMESTAMP)
        ");
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $payloadHash = hash('sha256', (string) $payloadJson);
        $stmt->execute([
            ':mapping_id' => $mappingId,
            ':event_name' => $eventName,
            ':status' => in_array($status, ['processed', 'failed', 'ignored'], true) ? $status : 'failed',
            ':message' => $message !== null ? mb_substr($message, 0, 255) : null,
            ':payload_json' => $payloadJson,
            ':idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
            ':payload_hash' => $payloadHash,
            ':created_entity_type' => $entityType,
            ':created_entity_id' => $entityId,
        ]);
    }

    private function jsonBodyFromRaw(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        return $this->jsonBodyFromRaw($raw);
    }

    private function verifySignature(string $rawBody, string $providedHeader, string $secret): bool
    {
        $secret = trim($secret);
        if ($secret === '') {
            return false;
        }
        $providedHeader = trim($providedHeader);
        if ($providedHeader === '') {
            return false;
        }
        $provided = $providedHeader;
        if (str_starts_with(strtolower($providedHeader), 'sha256=')) {
            $provided = substr($providedHeader, 7);
        }
        $expected = hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, strtolower(trim($provided)));
    }

    private function findByIdempotency(int $mappingId, string $eventName, string $idempotencyKey): ?array
    {
        if ($mappingId <= 0 || $eventName === '' || $idempotencyKey === '') {
            return null;
        }
        $stmt = $this->pdo->prepare("
            SELECT id, status, created_entity_type, created_entity_id
            FROM inbound_events_log
            WHERE mapping_id = :mapping_id
              AND event_name = :event_name
              AND idempotency_key = :idempotency_key
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':mapping_id' => $mappingId,
            ':event_name' => $eventName,
            ':idempotency_key' => $idempotencyKey,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function allowedLocalFields(string $target): array
    {
        if ($target === 'prospect') {
            return ['name', 'prospect_type', 'status', 'source', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'dni', 'notes'];
        }
        if ($target === 'client') {
            return ['name', 'client_type', 'lifecycle_stage', 'dni', 'address', 'zip_code', 'city', 'province', 'phone', 'email', 'lead_status', 'lead_source', 'lead_notes'];
        }
        if ($target === 'task') {
            return ['title', 'description', 'status', 'priority', 'start_at', 'due_at', 'prospect_id', 'client_id', 'created_by_user_id'];
        }
        return [];
    }

    private function normalizeFieldMap(string $target, array $fieldMap): array
    {
        $allowed = $this->allowedLocalFields($target);
        $allowedLookup = array_fill_keys($allowed, true);
        $normalizedMap = [];
        foreach ($fieldMap as $remote => $local) {
            $remote = trim((string) $remote);
            $local = trim((string) $local);
            if ($remote === '' || $local === '') {
                continue;
            }
            if (!isset($allowedLookup[$local])) {
                continue;
            }
            $normalizedMap[$remote] = $local;
        }
        return $normalizedMap;
    }

    private function maxPayloadBytes(): int
    {
        $raw = getenv('INBOUND_MAX_PAYLOAD_BYTES');
        $n = is_string($raw) ? (int) $raw : 0;
        if ($n <= 0) {
            return self::DEFAULT_MAX_PAYLOAD_BYTES;
        }
        return max(1024, min(5242880, $n));
    }
}
