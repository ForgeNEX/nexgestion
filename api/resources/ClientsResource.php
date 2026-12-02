<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Api\Resources;

use App\Api\{Auth, Response};
use App\Application\Service\ClientService;
use App\Application\Service\ContactCreationService;
use App\Modulos\GestorModulos;
use App\Triggers\TriggerEngine;
use App\Webhook\WebhookDispatcher;
use PDO;
use Throwable;

class ClientsResource
{
    private ?ClientService $service = null;
    private ?GestorModulos $hookManager = null;
    private bool $hookManagerResolved = false;

    public function __construct(
        private PDO   $pdo,
        private array $apiKey
    ) {}

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'clients:read');

        $page  = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        $search = trim($_GET['q'] ?? '');
        $stage  = trim($_GET['stage'] ?? '');
        $type   = trim($_GET['type'] ?? '');

        $where  = ['1=1'];
        $params = [];

        if ($search !== '') {
            $where[]            = '(name LIKE :q OR email LIKE :q OR phone LIKE :q)';
            $params[':q']       = '%' . $search . '%';
        }
        if ($stage !== '') {
            $where[]            = 'lifecycle_stage = :stage';
            $params[':stage']   = $stage;
        }
        if ($type !== '') {
            $where[]            = 'client_type = :type';
            $params[':type']    = $type;
        }

        $whereClause = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM clients WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $params[':limit']  = $limit;
        $params[':offset'] = $offset;
        $listStmt = $this->pdo->prepare("
            SELECT id, name, client_type, lifecycle_stage, email, phone,
                   city, province, created_at
            FROM clients
            WHERE {$whereClause}
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $listStmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
        $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            if ($k !== ':limit' && $k !== ':offset') {
                $listStmt->bindValue($k, $v);
            }
        }
        $listStmt->execute();
        $items = $listStmt->fetchAll(PDO::FETCH_ASSOC);

        $payload = ['ok' => true, 'data' => $items, 'count' => count($items), 'total' => $total,
                    'page' => $page, 'pages' => (int) ceil($total / $limit)];
        Response::json($payload);
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:read');
        $result = $this->service()->fetchClientDetail($id);
        $this->respondServiceResult($result, 'Cliente', false);
    }

    public function tagsCatalog(): never
    {
        Auth::requireScope($this->apiKey, 'clients:read');
        $stmt = $this->pdo->query('SELECT id, name, color FROM client_tags ORDER BY name ASC');
        $items = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        Response::ok($items, 'Etiquetas de cliente');
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $this->respondCreation(
            (new ContactCreationService($this->pdo))->createClient($this->jsonBody()),
            'Cliente creado',
        );
    }

    public function update(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');

        $stmt = $this->pdo->prepare("SELECT id FROM clients WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetchColumn()) {
            Response::notFound('Cliente');
        }

        $body = $this->jsonBody();

        $allowed = ['name', 'client_type', 'lifecycle_stage', 'email', 'phone',
                    'address', 'zip_code', 'city', 'province', 'dni',
                    'lead_source', 'lead_notes', 'lead_status'];

        $sets = [];
        $data = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $body)) {
                $sets[]    = "{$f} = :{$f}";
                $data[$f]  = $body[$f] !== '' ? $body[$f] : null;
            }
        }

        if (empty($sets)) {
            Response::validation('Error de validación', [['field' => '*', 'message' => 'No se enviaron campos a actualizar']]);
        }

        $data[':id'] = $id;
        $this->pdo->prepare("UPDATE clients SET " . implode(', ', $sets) . " WHERE id = :id")
            ->execute($data);

        $row = $this->fetchClient($id);

        app_webhook()->fire('client.updated', $row);

        Response::ok($row, 'Cliente actualizado');
    }

    public function addNote(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $body = $this->jsonBody();
        $note = trim((string) ($body['note'] ?? ''));
        $mediaId = (int) ($body['media_id'] ?? 0);
        $result = $this->service()->addNote($id, $note, (int) ($this->apiKey['user_id'] ?? 0), $mediaId);
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function addInteraction(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $result = $this->service()->addInteraction($id, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function assignTag(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $body = $this->jsonBody();
        $resolved = $this->resolveClientTagPayload($body);
        $tagId = (int) ($resolved['tag_id'] ?? 0);
        $newTagName = trim((string) ($resolved['new_tag_name'] ?? ''));
        $newTagColor = trim((string) ($resolved['new_tag_color'] ?? '#3B82F6'));
        $result = $this->service()->assignTag($id, $tagId, $newTagName, $newTagColor);
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function unassignTag(int $id, int $tagId): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $result = $this->service()->unassignTag($id, $tagId);
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function assignStaff(int $id, int $userId): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $body = $this->jsonBody();
        $roleLabel = trim((string) ($body['role_label'] ?? ''));
        $result = $this->service()->assignStaff($id, $userId, $roleLabel, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function unassignStaff(int $id, int $userId): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $result = $this->service()->unassignStaff($id, $userId);
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function updatePortal(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $body = $this->jsonBody();
        $enabled = filter_var($body['enabled'] ?? false, FILTER_VALIDATE_BOOL);
        $result = $this->service()->togglePortal($id, $enabled);
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function sendPortalReset(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $result = $this->service()->sendPortalResetEmail($id);
        $this->respondServiceResult($result, 'Cliente', true);
    }

    public function interactionToTask(int $id): never
    {
        Auth::requireScope($this->apiKey, 'clients:write');
        $body = $this->jsonBody();
        $interactionId = (int) ($body['interaction_id'] ?? 0);
        $result = $this->service()->interactionToTask($id, $interactionId, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Cliente', true);
    }

    private function fetchClient(int $id): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM clients WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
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

    private function resolveClientTagPayload(array $body): array
    {
        $tagId = max(0, (int) ($body['tag_id'] ?? 0));
        $newTagName = trim((string) ($body['new_tag_name'] ?? ''));
        $newTagColor = trim((string) ($body['new_tag_color'] ?? $body['color'] ?? '#3B82F6'));

        foreach (['tag', 'label', 'name', 'tag_name'] as $alias) {
            if (!array_key_exists($alias, $body)) {
                continue;
            }
            $value = $body[$alias];
            if (is_numeric($value) && $tagId <= 0) {
                $tagId = max(0, (int) $value);
                continue;
            }
            $text = trim((string) $value);
            if ($text !== '' && $newTagName === '') {
                $newTagName = $text;
            }
        }

        foreach (['tags', 'labels'] as $listKey) {
            $value = $body[$listKey] ?? null;
            if (!is_array($value) || $value === []) {
                continue;
            }
            $first = reset($value);
            if (is_numeric($first) && $tagId <= 0) {
                $tagId = max(0, (int) $first);
                continue;
            }
            $text = trim((string) $first);
            if ($text !== '' && $newTagName === '') {
                $newTagName = $text;
            }
        }

        return [
            'tag_id' => $tagId,
            'new_tag_name' => $newTagName,
            'new_tag_color' => $newTagColor,
        ];
    }

    private function service(): ClientService
    {
        if ($this->service === null) {
            $this->service = new ClientService($this->pdo);
        }
        return $this->service;
    }

    private function respondServiceResult(array $result, string $resource, bool $allowValidation): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? ($resource . ' no disponible'));
            if ($status === 404) {
                Response::notFound($resource);
            }
            if ($allowValidation && $status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        Response::ok($result['data'] ?? null, (string) ($result['message'] ?? 'OK'));
    }

    /** @param array<string,mixed> $result */
    private function respondCreation(array $result, string $message): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $error = (string) ($result['error'] ?? 'No se pudo crear el cliente.');
            if ($status === 422) {
                Response::validation('Error de validación', [['field' => '*', 'message' => $error]]);
            }
            Response::error($error, $status);
        }
        Response::created($result['data'] ?? [], $message);
    }

    private function resolveHookManager(): ?GestorModulos
    {
        if ($this->hookManagerResolved) {
            return $this->hookManager;
        }
        $this->hookManagerResolved = true;

        try {
            $this->hookManager = new GestorModulos($this->pdo, dirname(__DIR__, 2));
            TriggerEngine::registerHooks($this->hookManager, $this->pdo);
        } catch (\Throwable $e) {
            $this->hookManager = null;
        }

        return $this->hookManager;
    }

    private function normalizeCreatePayload(string $table, array $data): array
    {
        $columns = $this->tableColumns($table);
        if ($columns === []) {
            return $data;
        }

        $normalized = [];
        foreach ($data as $field => $value) {
            if (isset($columns[$field])) {
                $normalized[$field] = $value;
            }
        }

        foreach (['created_at', 'updated_at'] as $timestampField) {
            if (isset($columns[$timestampField]) && !array_key_exists($timestampField, $normalized)) {
                $normalized[$timestampField] = date('Y-m-d H:i:s');
            }
        }

        return $normalized;
    }

    private function tableColumns(string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $columns = [];

        try {
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("PRAGMA table_info({$table})");
                foreach ($stmt?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $name = (string) ($row['name'] ?? '');
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            } else {
                $stmt = $this->pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
                $stmt->execute([':table' => $table]);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $name) {
                    $name = (string) $name;
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('clients resource tableColumns error: ' . $e->getMessage());
        }

        return $cache[$table] = $columns;
    }

    private function recordExistsByField(string $table, string $field, string $value): bool
    {
        $value = trim($value);
        if ($value === '' || !isset($this->tableColumns($table)[$field])) {
            return false;
        }

        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE LOWER({$field}) = LOWER(:value) LIMIT 1");
        $stmt->execute([':value' => $value]);
        return (bool) $stmt->fetchColumn();
    }

    private function handleCreateException(Throwable $e, string $resource): never
    {
        $message = $e->getMessage();
        error_log($resource . ' create api error: ' . $message);
        $normalized = strtolower($message);

        if (str_contains($normalized, 'duplicate') || str_contains($normalized, 'unique')) {
            Response::error('Ya existe un registro con uno de los identificadores únicos enviados.', 409);
        }
        if (str_contains($normalized, 'unknown column') || str_contains($normalized, 'has no column named')) {
            Response::error('La instalación no tiene todavía todas las columnas esperadas para esta operación.', 500);
        }
        if (str_contains($normalized, 'cannot be null') || str_contains($normalized, 'not null')) {
            Response::validation('Error de validación', [['field' => '*', 'message' => 'Faltan campos requeridos por la base de datos para crear el registro.']]);
        }

        Response::error('No se pudo crear el ' . $resource . '.', 500);
    }
}
