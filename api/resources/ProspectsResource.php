<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Api\Resources;

use App\Api\{Auth, Response};
use App\Application\Service\ProspectService;
use App\Application\Service\ContactCreationService;
use PDO;
use Throwable;

class ProspectsResource
{
    private ?ProspectService $service = null;

    public function __construct(
        private PDO   $pdo,
        private array $apiKey
    ) {}

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'prospects:read');

        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        $search = trim($_GET['q']      ?? '');
        $status = trim($_GET['status'] ?? '');
        $source = trim($_GET['source'] ?? '');

        $where  = ['1=1'];
        $params = [];

        if ($search !== '') {
            $where[]        = '(name LIKE :q OR email LIKE :q OR phone LIKE :q)';
            $params[':q']   = '%' . $search . '%';
        }
        if ($status !== '') {
            $where[]           = 'status = :status';
            $params[':status'] = $status;
        }
        if ($source !== '') {
            $where[]           = 'source = :source';
            $params[':source'] = $source;
        }

        $whereClause = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM prospects WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $listStmt = $this->pdo->prepare("
            SELECT id, name, prospect_type, status, source, email, phone,
                   city, province, created_at, converted_at
            FROM prospects
            WHERE {$whereClause}
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $listStmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
        $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            $listStmt->bindValue($k, $v);
        }
        $listStmt->execute();
        $items = $listStmt->fetchAll(PDO::FETCH_ASSOC);

        Response::json([
            'ok'    => true,
            'data'  => $items,
            'count' => count($items),
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $limit),
        ]);
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'prospects:read');
        $result = $this->service()->fetchProspectDetail($id);
        $this->respondServiceResult($result, 'Prospecto', false);
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');
        $this->respondCreation(
            (new ContactCreationService($this->pdo))->createProspect($this->jsonBody()),
            'Prospecto creado',
        );
    }

    public function update(int $id): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');

        $stmt = $this->pdo->prepare("SELECT id FROM prospects WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetchColumn()) {
            Response::notFound('Prospecto');
        }

        $body    = $this->jsonBody();
        $allowed = ['name', 'prospect_type', 'status', 'source', 'email', 'phone',
                    'address', 'zip_code', 'city', 'province', 'dni', 'notes'];

        $sets = [];
        $data = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $body)) {
                $sets[]   = "{$f} = :{$f}";
                $data[$f] = $body[$f] !== '' ? $body[$f] : null;
            }
        }

        if (empty($sets)) {
            Response::validation('Error de validación', [['field' => '*', 'message' => 'No se enviaron campos a actualizar']]);
        }

        $data[':id'] = $id;
        $this->pdo->prepare("UPDATE prospects SET " . implode(', ', $sets) . " WHERE id = :id")
            ->execute($data);

        $row = $this->fetchProspect($id);

        app_webhook()->fire('prospect.updated', $row);

        Response::ok($row, 'Prospecto actualizado');
    }

    public function convert(int $id): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');
        $result = $this->service()->convert($id, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Prospecto', true);
    }

    public function addInteraction(int $id): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');
        $result = $this->service()->addInteraction($id, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Prospecto', true);
    }

    public function assignLabel(int $id): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');
        $body = $this->jsonBody();
        $labelId = (int) ($body['label_id'] ?? 0);
        $result = $this->service()->assignLabel($id, $labelId);
        $this->respondServiceResult($result, 'Prospecto', true);
    }

    public function unassignLabel(int $id, int $labelId): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');
        $result = $this->service()->unassignLabel($id, $labelId);
        $this->respondServiceResult($result, 'Prospecto', true);
    }

    public function updateFollowup(int $id): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');
        $body = $this->jsonBody();
        $status = trim((string) ($body['status'] ?? $body['followup_status'] ?? ''));
        $result = $this->service()->updateFollowupStatus($id, $status);
        $this->respondServiceResult($result, 'Prospecto', true);
    }

    public function interactionToTask(int $id): never
    {
        Auth::requireScope($this->apiKey, 'prospects:write');
        $body = $this->jsonBody();
        $interactionId = (int) ($body['interaction_id'] ?? 0);
        $result = $this->service()->interactionToTask($id, $interactionId, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Prospecto', true);
    }

    private function fetchProspect(int $id): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM prospects WHERE id = :id LIMIT 1");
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

    private function service(): ProspectService
    {
        if ($this->service === null) {
            $this->service = new ProspectService($this->pdo);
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
            $error = (string) ($result['error'] ?? 'No se pudo crear el prospecto.');
            if ($status === 422) {
                Response::validation('Error de validación', [['field' => '*', 'message' => $error]]);
            }
            Response::error($error, $status);
        }
        Response::created($result['data'] ?? [], $message);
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
            error_log('prospects resource tableColumns error: ' . $e->getMessage());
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
