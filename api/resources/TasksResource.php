<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Application\Service\TaskService;
use PDO;

require_once __DIR__ . '/../../actions/tareas/_task_utils.php';

class TasksResource
{
    private ?TaskService $service = null;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'tasks:read');

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        $search = trim((string) ($_GET['q'] ?? ''));
        $status = tareas_normalizar_estado((string) ($_GET['status'] ?? ''), '');
        $priority = strtolower(trim((string) ($_GET['priority'] ?? '')));
        $clientId = (int) ($_GET['client_id'] ?? 0);
        $prospectId = (int) ($_GET['prospect_id'] ?? 0);
        $assigneeId = (int) ($_GET['assignee_id'] ?? 0);
        $dueFrom = $this->normalizeDateBoundary((string) ($_GET['due_from'] ?? ''), false);
        $dueTo = $this->normalizeDateBoundary((string) ($_GET['due_to'] ?? ''), true);

        $where = ['1=1'];
        $params = [];

        if ($search !== '') {
            $where[] = '(t.title LIKE :q OR t.description LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }
        if ($status !== '') {
            $where[] = 't.status = :status';
            $params[':status'] = $status;
        }
        if (in_array($priority, ['baja', 'media', 'alta'], true)) {
            $where[] = 't.priority = :priority';
            $params[':priority'] = $priority;
        }
        if ($clientId > 0) {
            $where[] = 't.client_id = :client_id';
            $params[':client_id'] = $clientId;
        }
        if ($prospectId > 0) {
            $where[] = 't.prospect_id = :prospect_id';
            $params[':prospect_id'] = $prospectId;
        }
        if ($assigneeId > 0) {
            if (!tareas_table_exists($this->pdo, 'task_assignments')) {
                Response::validation('Error de validación', [['field' => 'assignee_id', 'message' => 'La instalación actual no soporta asignaciones de tareas.']]);
            }
            $where[] = 'EXISTS (SELECT 1 FROM task_assignments ta WHERE ta.task_id = t.id AND ta.user_id = :assignee_id)';
            $params[':assignee_id'] = $assigneeId;
        }
        if ($dueFrom !== null) {
            $where[] = 't.due_at >= :due_from';
            $params[':due_from'] = $dueFrom;
        }
        if ($dueTo !== null) {
            $where[] = 't.due_at <= :due_to';
            $params[':due_to'] = $dueTo;
        }

        $whereClause = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM tasks t WHERE {$whereClause}");
        foreach ($params as $key => $value) {
            $countStmt->bindValue($key, $value);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $hasCategories = tareas_table_exists($this->pdo, 'task_categories');
        $hasSteps = tareas_table_exists($this->pdo, 'task_steps');
        $sql = "
            SELECT
                t.id, t.title, t.description, t.status, t.priority, t.start_at, t.due_at,
                t.prospect_id, t.client_id, t.category_id, t.step_id, t.media_id, t.created_by_user_id,
                t.created_at, t.updated_at,
                " . (tareas_column_exists($this->pdo, 'tasks', 'task_kind') ? 't.task_kind' : "'standard' AS task_kind") . ",
                " . (tareas_column_exists($this->pdo, 'tasks', 'reminder_policy') ? 't.reminder_policy' : "NULL AS reminder_policy") . ",
                " . (tareas_column_exists($this->pdo, 'tasks', 'reminder_windows') ? 't.reminder_windows' : "NULL AS reminder_windows") . ",
                " . (tareas_column_exists($this->pdo, 'tasks', 'reminder_targets') ? 't.reminder_targets' : "NULL AS reminder_targets") . ",
                c.name AS client_name,
                p.name AS prospect_name,
                " . ($hasCategories ? 'tc.name' : 'NULL') . " AS category_name,
                " . ($hasSteps ? 'ts.slug' : 'NULL') . " AS step_slug,
                " . ($hasSteps ? 'ts.name' : 'NULL') . " AS step_name
            FROM tasks t
            LEFT JOIN clients c ON c.id = t.client_id
            LEFT JOIN prospects p ON p.id = t.prospect_id
            " . ($hasCategories ? 'LEFT JOIN task_categories tc ON tc.id = t.category_id' : '') . "
            " . ($hasSteps ? 'LEFT JOIN task_steps ts ON ts.id = t.step_id' : '') . "
            WHERE {$whereClause}
            ORDER BY COALESCE(t.due_at, t.start_at, t.created_at) DESC, t.id DESC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($items as &$item) {
            $taskId = (int) ($item['id'] ?? 0);
            $item['assignees'] = $this->fetchTaskAssignees($taskId);
            $item['labels'] = $this->fetchTaskLabels($taskId);
        }
        unset($item);

        Response::json([
            'ok' => true,
            'data' => $items,
            'count' => count($items),
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil($total / $limit),
        ]);
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:read');

        $row = $this->fetchTask($id);
        if ($row === []) {
            Response::notFound('Tarea');
        }

        $row['assignees'] = $this->fetchTaskAssignees($id);
        $row['labels'] = $this->fetchTaskLabels($id);
        $row['subtasks'] = tareas_subtasks_stats($this->pdo, $id);

        Response::ok($row);
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');

        $body = $this->jsonBody();
        $result = $this->service()->create($body, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            $message = (string) ($result['error'] ?? 'No se pudo crear la tarea.');
            if ((int) ($result['status'] ?? 500) === 422) {
                Response::validation('Error de validación', [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, 500);
        }

        $taskId = (int) (($result['data']['task_id'] ?? 0));
        Response::created($this->fetchTask($taskId), 'Tarea creada');
    }

    public function update(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');

        if (!tareas_entity_exists($this->pdo, 'tasks', $id)) {
            Response::notFound('Tarea');
        }
        $actorUserId = (int) ($this->apiKey['user_id'] ?? 0);
        $memberError = tareas_requerir_miembro_operativo($this->pdo, $id, $actorUserId);
        if ($memberError !== null) {
            Response::error($memberError, 403);
        }

        $body = $this->jsonBody();
        $current = $this->fetchTask($id);
        if ($current === []) {
            Response::notFound('Tarea');
        }
        $previousAssigneeIds = CoreWebhookService::taskAssigneeIds($this->pdo, $id);

        $title = trim((string) ($body['title'] ?? ($current['title'] ?? '')));
        if ($title === '') {
            Response::validation('Error de validación', [['field' => 'title', 'message' => 'El campo title es obligatorio']]);
        }

        $description = trim((string) ($body['description'] ?? ($current['description'] ?? '')));
        $status = tareas_normalizar_estado((string) ($body['status'] ?? ($current['status'] ?? 'por_hacer')));
        $priority = tareas_valor_en_lista(strtolower(trim((string) ($body['priority'] ?? ($current['priority'] ?? 'media')))), ['baja', 'media', 'alta'], 'media');
        $startAt = array_key_exists('start_at', $body) ? tareas_parse_datetime((string) ($body['start_at'] ?? '')) : ($current['start_at'] ?: null);
        $dueAt = array_key_exists('due_at', $body) ? tareas_parse_datetime((string) ($body['due_at'] ?? '')) : ($current['due_at'] ?: null);
        $prospectId = array_key_exists('prospect_id', $body) ? (int) ($body['prospect_id'] ?? 0) : (int) ($current['prospect_id'] ?? 0);
        $clientId = array_key_exists('client_id', $body) ? (int) ($body['client_id'] ?? 0) : (int) ($current['client_id'] ?? 0);
        $relatedProspectName = array_key_exists('related_prospect_name', $body)
            ? trim((string) ($body['related_prospect_name'] ?? ''))
            : trim((string) ($current['related_prospect_name'] ?? ''));
        $relatedClientName = array_key_exists('related_client_name', $body)
            ? trim((string) ($body['related_client_name'] ?? ''))
            : trim((string) ($current['related_client_name'] ?? ''));
        $categoryId = array_key_exists('category_id', $body) ? (int) ($body['category_id'] ?? 0) : (int) ($current['category_id'] ?? 0);
        $mediaId = array_key_exists('media_id', $body) ? (int) ($body['media_id'] ?? 0) : (int) ($current['media_id'] ?? 0);
        $taskKind = tareas_normalizar_tipo((string) ($body['task_kind'] ?? ($current['task_kind'] ?? 'standard')));
        $reminderPolicy = tareas_normalizar_recordatorio_politica((string) ($body['reminder_policy'] ?? ($current['reminder_policy'] ?? 'inherit')));
        $reminderWindows = array_key_exists('reminder_windows', $body)
            ? tareas_normalizar_recordatorio_ventanas($body['reminder_windows'] ?? '')
            : ((string) ($current['reminder_windows'] ?? '') !== '' ? (string) $current['reminder_windows'] : null);
        $reminderTargets = array_key_exists('reminder_targets', $body)
            ? tareas_normalizar_recordatorio_destinatarios($body['reminder_targets'] ?? [])
            : ((string) ($current['reminder_targets'] ?? '') !== '' ? (string) $current['reminder_targets'] : null);
        $labelIds = array_key_exists('label_ids', $body) ? tareas_parse_int_list($body['label_ids'] ?? []) : null;
        $assigneeIds = array_key_exists('assignee_ids', $body) ? tareas_parse_int_list($body['assignee_ids'] ?? []) : null;
        $newLabelNames = array_key_exists('new_labels', $body) ? tareas_extraer_nuevas_etiquetas((string) ($body['new_labels'] ?? '')) : [];

        tareas_resolver_relaciones_manual($this->pdo, $prospectId, $clientId, $relatedProspectName, $relatedClientName);
        $relationError = tareas_validar_relaciones($this->pdo, $prospectId, $clientId);
        if ($relationError !== null) {
            Response::validation('Error de validación', [['field' => 'relation', 'message' => $relationError]]);
        }
        if ($categoryId > 0 && !tareas_entity_exists($this->pdo, 'task_categories', $categoryId)) {
            Response::validation('Error de validación', [['field' => 'category_id', 'message' => 'La categoría seleccionada no existe.']]);
        }
        if (is_array($assigneeIds)) {
            $userError = tareas_validar_usuarios($this->pdo, $assigneeIds);
            if ($userError !== null) {
                Response::validation('Error de validación', [['field' => 'assignee_ids', 'message' => $userError]]);
            }
        }

        $stepId = tareas_resolver_step_id_por_status($this->pdo, $status);
        if ($stepId <= 0) {
            Response::validation('Error de validación', [['field' => 'status', 'message' => 'No hay pasos de tareas configurados.']]);
        }

        try {
            $this->pdo->beginTransaction();

            $setParts = [
                'title = :title',
                'description = :description',
                'status = :status',
                'priority = :priority',
                'start_at = :start_at',
                'due_at = :due_at',
                'prospect_id = :prospect_id',
                'client_id = :client_id',
                'category_id = :category_id',
                'step_id = :step_id',
                'media_id = :media_id',
                'updated_at = CURRENT_TIMESTAMP',
            ];
            $params = [
                ':id' => $id,
                ':title' => $title,
                ':description' => $description !== '' ? $description : null,
                ':status' => $status,
                ':priority' => $priority,
                ':start_at' => $startAt,
                ':due_at' => $dueAt,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':category_id' => $categoryId > 0 ? $categoryId : null,
                ':step_id' => $stepId,
                ':media_id' => $mediaId > 0 ? $mediaId : null,
            ];

            if (tareas_column_exists($this->pdo, 'tasks', 'task_kind')) {
                $setParts[] = 'task_kind = :task_kind';
                $params[':task_kind'] = $taskKind;
            }
            if (tareas_column_exists($this->pdo, 'tasks', 'reminder_policy')) {
                $setParts[] = 'reminder_policy = :reminder_policy';
                $params[':reminder_policy'] = $reminderPolicy;
            }
            if (tareas_column_exists($this->pdo, 'tasks', 'reminder_windows')) {
                $setParts[] = 'reminder_windows = :reminder_windows';
                $params[':reminder_windows'] = $reminderPolicy === 'custom' ? $reminderWindows : null;
            }
            if (tareas_column_exists($this->pdo, 'tasks', 'reminder_targets')) {
                $setParts[] = 'reminder_targets = :reminder_targets';
                $params[':reminder_targets'] = $reminderPolicy === 'none' ? null : $reminderTargets;
            }
            if (tareas_column_exists($this->pdo, 'tasks', 'related_prospect_name')) {
                $setParts[] = 'related_prospect_name = :related_prospect_name';
                $params[':related_prospect_name'] = $prospectId > 0 ? null : ($relatedProspectName !== '' ? $relatedProspectName : null);
            }
            if (tareas_column_exists($this->pdo, 'tasks', 'related_client_name')) {
                $setParts[] = 'related_client_name = :related_client_name';
                $params[':related_client_name'] = $clientId > 0 ? null : ($relatedClientName !== '' ? $relatedClientName : null);
            }

            $stmt = $this->pdo->prepare('UPDATE tasks SET ' . implode(', ', $setParts) . ' WHERE id = :id');
            $stmt->execute($params);

            if (is_array($labelIds)) {
                tareas_sync_etiquetas($this->pdo, $id, $labelIds, $newLabelNames);
            }
            if (is_array($assigneeIds)) {
                tareas_sync_asignados($this->pdo, $id, $assigneeIds);
            }
            tareas_sync_project_status($this->pdo, $id);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Response::error('No se pudo actualizar la tarea', 500);
        }

        $updatedRow = $this->fetchTask($id);
        CoreWebhookService::fireTaskEvent($this->pdo, 'task.updated', $id, [
            'actor_user_id' => (int) ($this->apiKey['user_id'] ?? 0) > 0 ? (int) ($this->apiKey['user_id'] ?? 0) : null,
        ]);
        if (is_array($assigneeIds) && $assigneeIds !== $previousAssigneeIds) {
            CoreWebhookService::fireTaskEvent($this->pdo, 'task.assigned', $id, [
                'actor_user_id' => (int) ($this->apiKey['user_id'] ?? 0) > 0 ? (int) ($this->apiKey['user_id'] ?? 0) : null,
                'previous_assignee_ids' => $previousAssigneeIds,
                'assignee_ids' => array_values($assigneeIds),
            ]);
        }

        Response::ok($updatedRow, 'Tarea actualizada');
    }

    public function complete(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $checked = !array_key_exists('checked', $body) || in_array((string) $body['checked'], ['1', 'true', 'on', 'yes'], true);
        $result = $this->service()->updateStatus(
            $id,
            $checked ? 'realizada' : 'por_hacer',
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function subtasks(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:read');
        $result = $this->service()->fetchSubtasks($id);
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function createSubtask(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        $result = $this->service()->createSubtask($id, $title, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function updateSubtask(int $id, int $subtaskId): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $isDone = array_key_exists('checked', $body)
            ? filter_var($body['checked'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
            : null;
        $title = array_key_exists('title', $body) ? (string) ($body['title'] ?? '') : null;
        $result = $this->service()->updateSubtask($id, $subtaskId, $isDone, $title, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function deleteSubtask(int $id, int $subtaskId): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $result = $this->service()->deleteSubtask($id, $subtaskId, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function threadMessages(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:read');
        $result = $this->service()->fetchThreadMessages($id, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function postThreadMessage(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $message = trim((string) ($body['message'] ?? ''));
        $result = $this->service()->postThreadMessage($id, (int) ($this->apiKey['user_id'] ?? 0), $message);
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function createLabel(): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $result = $this->service()->createLabel((string) ($body['name'] ?? ''), (string) ($body['color'] ?? ''));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function createCategory(): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $result = $this->service()->createCategory((string) ($body['name'] ?? ''));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function updateDueDate(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $result = $this->service()->updateDueDate($id, isset($body['due_at']) ? (string) $body['due_at'] : null, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    public function updateStatus(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        $body = $this->jsonBody();
        $result = $this->service()->updateStatus($id, (string) ($body['status'] ?? ''), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Tarea', true);
    }

    private function fetchTask(int $id): array
    {
        $hasCategories = tareas_table_exists($this->pdo, 'task_categories');
        $hasSteps = tareas_table_exists($this->pdo, 'task_steps');
        $sql = "
            SELECT
                t.*,
                c.name AS client_name,
                p.name AS prospect_name,
                " . ($hasCategories ? 'tc.name' : 'NULL') . " AS category_name,
                " . ($hasSteps ? 'ts.slug' : 'NULL') . " AS step_slug,
                " . ($hasSteps ? 'ts.name' : 'NULL') . " AS step_name
            FROM tasks t
            LEFT JOIN clients c ON c.id = t.client_id
            LEFT JOIN prospects p ON p.id = t.prospect_id
            " . ($hasCategories ? 'LEFT JOIN task_categories tc ON tc.id = t.category_id' : '') . "
            " . ($hasSteps ? 'LEFT JOIN task_steps ts ON ts.id = t.step_id' : '') . "
            WHERE t.id = :id
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchTaskLabels(int $taskId): array
    {
        if (!tareas_table_exists($this->pdo, 'task_label_assignments') || !tareas_table_exists($this->pdo, 'task_labels')) {
            return [];
        }
        $stmt = $this->pdo->prepare("
            SELECT tl.id, tl.name, tl.color
            FROM task_label_assignments tla
            INNER JOIN task_labels tl ON tl.id = tla.label_id
            WHERE tla.task_id = :task_id
            ORDER BY tl.name ASC
        ");
        $stmt->execute([':task_id' => $taskId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchTaskAssignees(int $taskId): array
    {
        if (!tareas_table_exists($this->pdo, 'task_assignments')) {
            return [];
        }
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.name, u.email
            FROM task_assignments ta
            INNER JOIN users u ON u.id = ta.user_id
            WHERE ta.task_id = :task_id
            ORDER BY u.name ASC
        ");
        $stmt->execute([':task_id' => $taskId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function normalizeDateBoundary(string $raw, bool $endOfDay): ?string
    {
        $normalized = tareas_parse_datetime($raw);
        if ($normalized === null) {
            return null;
        }
        if (strlen(trim($raw)) === 10) {
            return substr($normalized, 0, 10) . ($endOfDay ? ' 23:59:59' : ' 00:00:00');
        }
        return $normalized;
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ($_POST ?: []);
    }

    private function service(): TaskService
    {
        if ($this->service === null) {
            $this->service = new TaskService($this->pdo);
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

}
