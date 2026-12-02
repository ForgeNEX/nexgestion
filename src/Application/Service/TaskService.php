<?php
declare(strict_types=1);

namespace App\Application\Service;

use App\Webhook\CoreWebhookService;
use App\Modulos\GestorModulos;
use App\Triggers\TriggerEngine;
use PDO;
use Throwable;

require_once __DIR__ . '/../../../actions/tareas/_task_utils.php';
require_once __DIR__ . '/../../../helpers.php';

class TaskService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Creates a task through the single business path shared by the web UI,
     * REST API and agent actions.  Transport adapters must pass only the
     * documented payload fields to keep this contract explicit.
     *
     * @param array<string,mixed> $payload
     * @return array{ok:bool,status:int,message?:string,error?:string,data?:array<string,mixed>}
     */
    public function create(array $payload, int $actorUserId = 0, ?string $actorName = null): array
    {
        $unsupported = array_values(array_diff(array_keys($payload), self::createInputFields()));
        if ($unsupported !== []) {
            return $this->error('Campos no admitidos al crear una tarea: ' . implode(', ', $unsupported) . '. Usa due_at para la fecha de vencimiento.', 422);
        }

        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            return $this->error('El título de la tarea es obligatorio.', 422);
        }

        $description = trim((string) ($payload['description'] ?? ''));
        $status = tareas_normalizar_estado((string) ($payload['status'] ?? 'por_hacer'));
        $priority = tareas_valor_en_lista(strtolower(trim((string) ($payload['priority'] ?? 'media'))), ['baja', 'media', 'alta'], 'media');
        $startAt = tareas_parse_datetime((string) ($payload['start_at'] ?? ''));
        $dueAt = tareas_parse_datetime((string) ($payload['due_at'] ?? ''));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $sourceType = strtolower(trim((string) ($payload['source_type'] ?? '')));
        $sourceType = preg_replace('/[^a-z0-9_:-]+/', '_', $sourceType) ?: '';
        $sourceType = mb_substr($sourceType, 0, 40, 'UTF-8');
        $sourceId = max(0, (int) ($payload['source_id'] ?? 0));
        $relatedProspectName = trim((string) ($payload['related_prospect_name'] ?? ''));
        $relatedClientName = trim((string) ($payload['related_client_name'] ?? ''));
        $categoryId = max(0, (int) ($payload['category_id'] ?? 0));
        $mediaId = max(0, (int) ($payload['media_id'] ?? 0));
        $taskKind = tareas_normalizar_tipo((string) ($payload['task_kind'] ?? 'standard'));
        $reminderPolicy = tareas_normalizar_recordatorio_politica((string) ($payload['reminder_policy'] ?? 'inherit'));
        $reminderWindows = tareas_normalizar_recordatorio_ventanas($payload['reminder_windows'] ?? '');
        $reminderTargets = tareas_normalizar_recordatorio_destinatarios($payload['reminder_targets'] ?? []);
        $labelIds = tareas_parse_int_list($payload['label_ids'] ?? []);
        $assigneeIds = tareas_parse_int_list($payload['assignee_ids'] ?? []);
        $groupIds = tareas_parse_int_list($payload['group_ids'] ?? []);
        $newLabelNames = tareas_extraer_nuevas_etiquetas((string) ($payload['new_labels'] ?? ''));

        tareas_resolver_relaciones_manual($this->pdo, $prospectId, $clientId, $relatedProspectName, $relatedClientName);
        $relationError = tareas_validar_relaciones($this->pdo, $prospectId, $clientId);
        if ($relationError !== null) {
            return $this->error($relationError, 422);
        }
        $userError = tareas_validar_usuarios($this->pdo, $assigneeIds);
        if ($userError !== null) {
            return $this->error($userError, 422);
        }
        $groupError = tareas_validar_grupos($this->pdo, $groupIds);
        if ($groupError !== null) {
            return $this->error($groupError, 422);
        }
        if ($categoryId > 0 && !tareas_entity_exists($this->pdo, 'task_categories', $categoryId)) {
            return $this->error('La categoría seleccionada no existe.', 422);
        }
        $stepId = tareas_resolver_step_id_por_status($this->pdo, $status);
        if ($stepId <= 0) {
            return $this->error('No hay pasos de tareas configurados.', 422);
        }

        try {
            $this->pdo->beginTransaction();
            $columns = ['title', 'description', 'status', 'priority', 'start_at', 'due_at', 'prospect_id', 'client_id', 'category_id', 'step_id', 'media_id', 'created_by_user_id'];
            $values = [':title', ':description', ':status', ':priority', ':start_at', ':due_at', ':prospect_id', ':client_id', ':category_id', ':step_id', ':media_id', ':created_by_user_id'];
            $params = [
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
                ':created_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
            ];
            foreach ([
                'task_kind' => $taskKind,
                'reminder_policy' => $reminderPolicy,
                'reminder_windows' => $reminderPolicy === 'custom' ? $reminderWindows : null,
                'reminder_targets' => $reminderPolicy === 'none' ? null : $reminderTargets,
                'related_prospect_name' => $prospectId > 0 ? null : ($relatedProspectName !== '' ? $relatedProspectName : null),
                'related_client_name' => $clientId > 0 ? null : ($relatedClientName !== '' ? $relatedClientName : null),
            ] as $column => $value) {
                if (tareas_column_exists($this->pdo, 'tasks', $column)) {
                    $columns[] = $column;
                    $values[] = ':' . $column;
                    $params[':' . $column] = $value;
                }
            }

            if ($sourceType !== '' && $sourceId > 0) {
                foreach (['source_type' => $sourceType, 'source_id' => $sourceId] as $column => $value) {
                    if (tareas_column_exists($this->pdo, 'tasks', $column)) {
                        $columns[] = $column;
                        $values[] = ':' . $column;
                        $params[':' . $column] = $value;
                    }
                }
            }

            $stmt = $this->pdo->prepare('INSERT INTO tasks (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
            $stmt->execute($params);
            $taskId = (int) $this->pdo->lastInsertId();
            if ($taskId <= 0) {
                throw new \RuntimeException('No se pudo determinar el ID de la tarea creada.');
            }
            tareas_sync_etiquetas($this->pdo, $taskId, $labelIds, $newLabelNames);
            $effectiveMemberIds = tareas_sync_miembros($this->pdo, $taskId, $assigneeIds, $groupIds);
            tareas_sync_project_status($this->pdo, $taskId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('task create error: ' . $e->getMessage());
            return $this->error('No se pudo crear la tarea.', 500);
        }

        $actorName = trim((string) $actorName);
        if ($actorName === '') {
            $actorName = $this->actorName($actorUserId);
        }
        tareas_push_notificaciones(
            $this->pdo,
            $effectiveMemberIds,
            'task_created',
            'Nueva tarea asignada',
            $actorName . ' creó la tarea "' . mb_substr($title, 0, 100, 'UTF-8') . '"',
            'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . $taskId,
            $taskId,
            $actorUserId,
            'urgent'
        );

        $hookPayload = [
            'id' => $taskId,
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'priority' => $priority,
            'start_at' => $startAt,
            'due_at' => $dueAt,
            'prospect_id' => $prospectId > 0 ? $prospectId : null,
            'client_id' => $clientId > 0 ? $clientId : null,
            'source_type' => $sourceType !== '' ? $sourceType : null,
            'source_id' => $sourceId > 0 ? $sourceId : null,
            'created_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
        ];
        $this->dispatchCreateHooks($hookPayload, $taskId, $actorUserId, $effectiveMemberIds, $groupIds);

        return $this->success([
            'task_id' => $taskId,
            'status' => $status,
            'priority' => $priority,
            'step_id' => $stepId,
            'client_id' => $clientId > 0 ? $clientId : null,
            'prospect_id' => $prospectId > 0 ? $prospectId : null,
            'assignee_ids' => array_values($effectiveMemberIds),
            'group_ids' => array_values($groupIds),
        ], 'Tarea creada');
    }

    /** @return list<string> */
    public static function createInputFields(): array
    {
        return [
            'title', 'description', 'status', 'priority', 'start_at', 'due_at',
            'prospect_id', 'client_id', 'related_prospect_name', 'related_client_name',
            'category_id', 'media_id', 'task_kind', 'reminder_policy', 'reminder_windows',
            'reminder_targets', 'label_ids', 'assignee_ids', 'group_ids', 'new_labels',
            'source_type', 'source_id',
        ];
    }

    public function fetchSubtasks(int $taskId): array
    {
        if ($taskId <= 0) {
            return $this->error('ID de tarea no válido.', 422);
        }
        if (!tareas_entity_exists($this->pdo, 'tasks', $taskId)) {
            return $this->error('La tarea no existe.', 404);
        }
        if (!tareas_table_exists($this->pdo, 'task_subtasks')) {
            return $this->success(['subtasks' => [], 'stats' => ['total' => 0, 'done' => 0, 'percent' => 0]]);
        }

        $stmt = $this->pdo->prepare('
            SELECT id, task_id, title, is_done, sort_order, created_at, updated_at
            FROM task_subtasks
            WHERE task_id = :task_id
            ORDER BY sort_order ASC, id ASC
        ');
        $stmt->execute([':task_id' => $taskId]);

        return $this->success([
            'subtasks' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'stats' => tareas_subtasks_stats($this->pdo, $taskId),
        ]);
    }

    public function createSubtask(int $taskId, string $title, int $actorUserId = 0): array
    {
        $title = trim($title);
        if ($taskId <= 0) {
            return $this->error('ID de tarea no válido.', 422);
        }
        if ($title === '') {
            return $this->error('La subtarea necesita título.', 422);
        }
        if (!tareas_entity_exists($this->pdo, 'tasks', $taskId)) {
            return $this->error('La tarea no existe.', 404);
        }
        $memberError = tareas_requerir_miembro_operativo($this->pdo, $taskId, $actorUserId);
        if ($memberError !== null) {
            return $this->error($memberError, 403);
        }
        if (!tareas_table_exists($this->pdo, 'task_subtasks')) {
            return $this->error('Subtareas no disponibles en este entorno.', 422);
        }
        if (mb_strlen($title, 'UTF-8') > 255) {
            $title = mb_substr($title, 0, 255, 'UTF-8');
        }

        try {
            $this->pdo->beginTransaction();
            $nextStmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM task_subtasks WHERE task_id = :task_id');
            $nextStmt->execute([':task_id' => $taskId]);
            $next = (int) ($nextStmt->fetchColumn() ?: 1);

            $insert = $this->pdo->prepare('
                INSERT INTO task_subtasks (task_id, title, is_done, sort_order, created_at, updated_at)
                VALUES (:task_id, :title, 0, :sort_order, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ');
            $insert->execute([
                ':task_id' => $taskId,
                ':title' => $title,
                ':sort_order' => $next,
            ]);
            $subtaskId = (int) $this->pdo->lastInsertId();
            tareas_sync_project_status($this->pdo, $taskId);
            $this->pdo->commit();

            return $this->success([
                'subtask_id' => $subtaskId,
                'task_id' => $taskId,
                'subtasks' => $this->fetchSubtasks($taskId)['data']['subtasks'] ?? [],
                'stats' => tareas_subtasks_stats($this->pdo, $taskId),
            ], 'Subtarea creada');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('subtask create error: ' . $e->getMessage());
            return $this->error('No se pudo crear la subtarea.', 500);
        }
    }

    public function updateSubtask(int $taskId, int $subtaskId, ?bool $isDone = null, ?string $title = null, int $actorUserId = 0): array
    {
        if ($taskId <= 0 || $subtaskId <= 0) {
            return $this->error('ID de subtarea no válido.', 422);
        }
        if (!tareas_table_exists($this->pdo, 'task_subtasks')) {
            return $this->error('Subtareas no disponibles en este entorno.', 422);
        }

        $find = $this->pdo->prepare('SELECT id, task_id, title FROM task_subtasks WHERE id = :id LIMIT 1');
        $find->execute([':id' => $subtaskId]);
        $row = $find->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row || (int) ($row['task_id'] ?? 0) !== $taskId) {
            return $this->error('La subtarea no existe.', 404);
        }
        $memberError = tareas_requerir_miembro_operativo($this->pdo, $taskId, $actorUserId);
        if ($memberError !== null) {
            return $this->error($memberError, 403);
        }

        $set = [];
        $params = [':id' => $subtaskId];
        if ($isDone !== null) {
            $set[] = 'is_done = :is_done';
            $params[':is_done'] = $isDone ? 1 : 0;
        }
        if ($title !== null) {
            $title = trim($title);
            if ($title === '') {
                return $this->error('La subtarea necesita título.', 422);
            }
            if (mb_strlen($title, 'UTF-8') > 255) {
                $title = mb_substr($title, 0, 255, 'UTF-8');
            }
            $set[] = 'title = :title';
            $params[':title'] = $title;
        }
        if ($set === []) {
            return $this->error('No se enviaron cambios para la subtarea.', 422);
        }

        try {
            $this->pdo->beginTransaction();
            $sql = 'UPDATE task_subtasks SET ' . implode(', ', $set) . ', updated_at = CURRENT_TIMESTAMP WHERE id = :id';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            tareas_sync_project_status($this->pdo, $taskId);
            $this->pdo->commit();

            return $this->success([
                'task_id' => $taskId,
                'subtasks' => $this->fetchSubtasks($taskId)['data']['subtasks'] ?? [],
                'stats' => tareas_subtasks_stats($this->pdo, $taskId),
            ], 'Subtarea actualizada');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('subtask update error: ' . $e->getMessage());
            return $this->error('No se pudo actualizar la subtarea.', 500);
        }
    }

    public function deleteSubtask(int $taskId, int $subtaskId, int $actorUserId = 0): array
    {
        if ($taskId <= 0 || $subtaskId <= 0) {
            return $this->error('ID de subtarea no válido.', 422);
        }
        if (!tareas_table_exists($this->pdo, 'task_subtasks')) {
            return $this->error('Subtareas no disponibles en este entorno.', 422);
        }

        try {
            $stmtFind = $this->pdo->prepare('SELECT task_id FROM task_subtasks WHERE id = :id LIMIT 1');
            $stmtFind->execute([':id' => $subtaskId]);
            $resolvedTaskId = (int) ($stmtFind->fetchColumn() ?: 0);
            if ($resolvedTaskId !== $taskId) {
                return $this->error('La subtarea no existe.', 404);
            }
            $memberError = tareas_requerir_miembro_operativo($this->pdo, $taskId, $actorUserId);
            if ($memberError !== null) {
                return $this->error($memberError, 403);
            }

            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('DELETE FROM task_subtasks WHERE id = :id');
            $stmt->execute([':id' => $subtaskId]);
            tareas_sync_project_status($this->pdo, $taskId);
            $this->pdo->commit();

            return $this->success([
                'task_id' => $taskId,
                'subtasks' => $this->fetchSubtasks($taskId)['data']['subtasks'] ?? [],
                'stats' => tareas_subtasks_stats($this->pdo, $taskId),
            ], 'Subtarea eliminada');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('subtask delete error: ' . $e->getMessage());
            return $this->error('No se pudo eliminar la subtarea.', 500);
        }
    }

    public function fetchThreadMessages(int $taskId, int $currentUserId = 0): array
    {
        if ($taskId <= 0) {
            return $this->error('ID de tarea no válido.', 422);
        }
        if (!tareas_entity_exists($this->pdo, 'tasks', $taskId)) {
            return $this->error('La tarea ya no existe.', 404);
        }
        if (!tareas_table_exists($this->pdo, 'task_thread_messages')) {
            return $this->success(['messages' => [], 'task_status' => null]);
        }

        try {
            $stmtTask = $this->pdo->prepare('SELECT status FROM tasks WHERE id = :id LIMIT 1');
            $stmtTask->execute([':id' => $taskId]);
            $taskStatus = (string) ($stmtTask->fetchColumn() ?: '');

            $stmt = $this->pdo->prepare('
                SELECT
                    tm.id,
                    tm.task_id,
                    tm.user_id,
                    tm.message,
                    tm.created_at,
                    u.name AS user_name,
                    u.email AS user_email,
                    u.avatar_style,
                    u.avatar_seed
                FROM task_thread_messages tm
                LEFT JOIN users u ON u.id = tm.user_id
                WHERE tm.task_id = :task_id
                ORDER BY tm.created_at ASC, tm.id ASC
                LIMIT 200
            ');
            $stmt->execute([':task_id' => $taskId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $messages = [];
            foreach ($rows as $row) {
                $userName = trim((string) ($row['user_name'] ?? 'Usuario'));
                $userEmail = (string) ($row['user_email'] ?? '');
                $avatarStyle = (string) ($row['avatar_style'] ?? '');
                $avatarSeed = (string) ($row['avatar_seed'] ?? '');
                $avatarKey = $userEmail !== '' ? $userEmail : $userName;
                $avatarChoice = function_exists('user_avatar_choice')
                    ? user_avatar_choice($avatarStyle, $avatarSeed, $avatarKey)
                    : ['style' => 'initials', 'seed' => $avatarKey];
                $avatarUrl = function_exists('user_avatar_url')
                    ? user_avatar_url((string) ($avatarChoice['style'] ?? 'initials'), (string) ($avatarChoice['seed'] ?? $avatarKey), 40)
                    : '';
                $createdAt = (string) ($row['created_at'] ?? '');
                $createdTs = strtotime($createdAt);

                $messages[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'task_id' => (int) ($row['task_id'] ?? 0),
                    'user_id' => (int) ($row['user_id'] ?? 0),
                    'user_name' => $userName !== '' ? $userName : 'Usuario',
                    'message' => (string) ($row['message'] ?? ''),
                    'created_at' => $createdAt,
                    'created_label' => $createdTs !== false ? date('d/m H:i', $createdTs) : '',
                    'avatar_url' => $avatarUrl,
                    'is_me' => ((int) ($row['user_id'] ?? 0)) === $currentUserId,
                ];
            }

            return $this->success([
                'messages' => $messages,
                'task_status' => $taskStatus !== '' ? $taskStatus : null,
            ]);
        } catch (Throwable $e) {
            error_log('Error al obtener hilo de tarea: ' . $e->getMessage());
            return $this->error('No se pudo cargar el hilo de la tarea.', 500);
        }
    }

    public function postThreadMessage(int $taskId, int $userId, string $message): array
    {
        $message = trim($message);
        if ($userId <= 0) {
            return $this->error('Sesión no válida.', 422);
        }
        if ($taskId <= 0) {
            return $this->error('ID de tarea no válido.', 422);
        }
        if (!tareas_entity_exists($this->pdo, 'tasks', $taskId)) {
            return $this->error('La tarea ya no existe.', 404);
        }
        $memberError = tareas_requerir_miembro_operativo($this->pdo, $taskId, $userId);
        if ($memberError !== null) {
            return $this->error($memberError, 403);
        }
        if (!tareas_table_exists($this->pdo, 'task_thread_messages')) {
            return $this->error('El hilo de tareas no está disponible en este entorno.', 422);
        }
        if ($message === '') {
            return $this->error('Escribe un mensaje antes de enviar.', 422);
        }
        if (mb_strlen($message, 'UTF-8') > 1200) {
            $message = mb_substr($message, 0, 1200, 'UTF-8');
        }

        try {
            $this->pdo->beginTransaction();

            $stmtInsert = $this->pdo->prepare('
                INSERT INTO task_thread_messages (task_id, user_id, message, created_at)
                VALUES (:task_id, :user_id, :message, CURRENT_TIMESTAMP)
            ');
            $stmtInsert->execute([
                ':task_id' => $taskId,
                ':user_id' => $userId,
                ':message' => $message,
            ]);

            $stmtTask = $this->pdo->prepare('SELECT title FROM tasks WHERE id = :id LIMIT 1');
            $stmtTask->execute([':id' => $taskId]);
            $taskTitle = trim((string) ($stmtTask->fetchColumn() ?: 'Tarea'));

            $relatedUsers = tareas_recopilar_usuarios_relacionados($this->pdo, $taskId);
            $stmtActor = $this->pdo->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
            $stmtActor->execute([':id' => $userId]);
            $actorName = trim((string) ($stmtActor->fetchColumn() ?: 'Equipo'));

            $preview = trim((string) preg_replace('/\s+/u', ' ', $message));
            if ($preview === '') {
                $preview = 'Nuevo mensaje en la tarea.';
            }

            tareas_push_notificaciones(
                $this->pdo,
                $relatedUsers,
                'task_thread',
                'Nuevo mensaje en tarea',
                $actorName . ' comentó en "' . mb_substr($taskTitle, 0, 80, 'UTF-8') . '": ' . mb_substr($preview, 0, 120, 'UTF-8'),
                'router.php?view=tareas&task_id=' . $taskId,
                $taskId,
                $userId
            );

            $this->pdo->commit();
            return $this->success([
                'task_id' => $taskId,
                'messages' => $this->fetchThreadMessages($taskId, $userId)['data']['messages'] ?? [],
            ], 'Mensaje publicado');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Error al publicar mensaje de tarea: ' . $e->getMessage());
            return $this->error('No se pudo publicar el mensaje.', 500);
        }
    }

    public function createLabel(string $name, string $color = ''): array
    {
        $name = trim($name);
        $color = strtoupper(trim($color));
        if ($name === '') {
            return $this->error('El nombre de la etiqueta es obligatorio.', 422);
        }
        if (mb_strlen($name, 'UTF-8') > 80) {
            $name = mb_substr($name, 0, 80, 'UTF-8');
        }
        if ($color === '') {
            $color = '#2563EB';
        }
        if (!preg_match('/^#[0-9A-F]{6}$/', $color)) {
            return $this->error('El color de la etiqueta no es válido. Usa formato #RRGGBB.', 422);
        }

        try {
            $stmtExists = $this->pdo->prepare('SELECT id FROM task_labels WHERE LOWER(name) = LOWER(:name) LIMIT 1');
            $stmtExists->execute([':name' => $name]);
            if ((int) ($stmtExists->fetchColumn() ?: 0) > 0) {
                return $this->error('Ya existe una etiqueta con ese nombre.', 422);
            }

            $stmt = $this->pdo->prepare('INSERT INTO task_labels (name, color) VALUES (:name, :color)');
            $stmt->execute([
                ':name' => $name,
                ':color' => $color,
            ]);

            return $this->success([
                'label_id' => (int) $this->pdo->lastInsertId(),
                'name' => $name,
                'color' => $color,
            ], 'Etiqueta creada');
        } catch (Throwable $e) {
            error_log('Error al crear etiqueta de tarea: ' . $e->getMessage());
            return $this->error('No se pudo crear la etiqueta.', 500);
        }
    }

    public function createCategory(string $name): array
    {
        $name = trim($name);
        if ($name === '') {
            return $this->error('El nombre de la categoría es obligatorio.', 422);
        }
        if (mb_strlen($name, 'UTF-8') > 80) {
            $name = mb_substr($name, 0, 80, 'UTF-8');
        }

        try {
            $dup = $this->pdo->prepare('SELECT id FROM task_categories WHERE LOWER(name) = LOWER(:name) LIMIT 1');
            $dup->execute([':name' => $name]);
            if ((int) ($dup->fetchColumn() ?: 0) > 0) {
                return $this->error('Ya existe una categoría con ese nombre.', 422);
            }

            $nextOrder = (int) ($this->pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM task_categories')->fetchColumn() ?: 1);
            $stmt = $this->pdo->prepare('
                INSERT INTO task_categories (name, sort_order, is_active, created_at, updated_at)
                VALUES (:name, :sort_order, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ');
            $stmt->execute([
                ':name' => $name,
                ':sort_order' => $nextOrder,
            ]);

            return $this->success([
                'category_id' => (int) $this->pdo->lastInsertId(),
                'name' => $name,
            ], 'Categoría creada');
        } catch (Throwable $e) {
            error_log('Error al crear categoría de tarea: ' . $e->getMessage());
            return $this->error('No se pudo crear la categoría.', 500);
        }
    }

    public function updateDueDate(int $taskId, ?string $dueAtRaw, int $actorUserId = 0): array
    {
        if ($taskId <= 0) {
            return $this->error('ID de tarea no válido.', 422);
        }
        $dueAt = tareas_parse_datetime($dueAtRaw);
        if ($dueAt === null) {
            return $this->error('La fecha de cumplimiento no es válida.', 422);
        }

        try {
            $taskStmt = $this->pdo->prepare('SELECT title FROM tasks WHERE id = :id LIMIT 1');
            $taskStmt->execute([':id' => $taskId]);
            $taskTitle = trim((string) ($taskStmt->fetchColumn() ?: ''));
            if ($taskTitle === '') {
                return $this->error('No se encontró la tarea indicada.', 404);
            }
            $memberError = tareas_requerir_miembro_operativo($this->pdo, $taskId, $actorUserId);
            if ($memberError !== null) {
                return $this->error($memberError, 403);
            }

            $stmt = $this->pdo->prepare('
                UPDATE tasks
                SET due_at = :due_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $stmt->execute([
                ':id' => $taskId,
                ':due_at' => $dueAt,
            ]);

            $stmtActor = $this->pdo->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
            $stmtActor->execute([':id' => $actorUserId]);
            $actorName = trim((string) ($stmtActor->fetchColumn() ?: 'Equipo'));

            tareas_push_notificaciones(
                $this->pdo,
                tareas_recopilar_usuarios_relacionados($this->pdo, $taskId),
                'task_due_date',
                'Fecha de tarea actualizada',
                $actorName . ' reprogramó "' . mb_substr($taskTitle, 0, 100, 'UTF-8') . '" para ' . $dueAt,
                'router.php?view=tareas&task_id=' . $taskId,
                $taskId,
                $actorUserId
            );
            CoreWebhookService::fireTaskEvent($this->pdo, 'task.updated', $taskId, [
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'due_at' => $dueAt,
            ]);

            return $this->success([
                'task_id' => $taskId,
                'due_at' => $dueAt,
            ], 'Fecha actualizada');
        } catch (Throwable $e) {
            error_log('Error al reasignar fecha de tarea: ' . $e->getMessage());
            return $this->error('No se pudo reasignar la fecha de la tarea.', 500);
        }
    }

    public function updateStatus(int $taskId, string $statusRaw, int $actorUserId = 0): array
    {
        if ($taskId <= 0) {
            return $this->error('ID de tarea no válido.', 422);
        }
        $status = tareas_normalizar_estado($statusRaw, '');
        if ($status === '' || trim($statusRaw) === '') {
            return $this->error('Estado de tarea no válido.', 422);
        }

        try {
            $taskKindSelect = tareas_column_exists($this->pdo, 'tasks', 'task_kind') ? 'task_kind' : "'standard' AS task_kind";
            $stmtCurrent = $this->pdo->prepare('SELECT title, status, ' . $taskKindSelect . ' FROM tasks WHERE id = :id LIMIT 1');
            $stmtCurrent->execute([':id' => $taskId]);
            $current = $stmtCurrent->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$current) {
                return $this->error('No se encontró la tarea indicada.', 404);
            }
            $memberError = tareas_requerir_miembro_operativo($this->pdo, $taskId, $actorUserId);
            if ($memberError !== null) {
                return $this->error($memberError, 403);
            }

            $previousStatus = tareas_normalizar_estado((string) ($current['status'] ?? ''), 'por_hacer');
            $taskKind = tareas_normalizar_tipo((string) ($current['task_kind'] ?? 'standard'));
            if ($taskKind === 'project' && $status === 'realizada') {
                $stats = tareas_subtasks_stats($this->pdo, $taskId);
                if ($stats['total'] <= 0 || $stats['done'] < $stats['total']) {
                    return $this->error('Completa primero todas las subtareas del proyecto.', 422);
                }
            }

            $taskTitle = trim((string) ($current['title'] ?? 'Tarea'));
            $stepId = tareas_resolver_step_id_por_status($this->pdo, $status);
            $stmt = $this->pdo->prepare('
                UPDATE tasks
                SET status = :status,
                    step_id = :step_id,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $stmt->execute([
                ':status' => $status,
                ':step_id' => $stepId > 0 ? $stepId : null,
                ':id' => $taskId,
            ]);

            if ($status === 'realizada' && $previousStatus !== 'realizada') {
                $stmtActor = $this->pdo->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
                $stmtActor->execute([':id' => $actorUserId]);
                $actorName = trim((string) ($stmtActor->fetchColumn() ?: 'Equipo'));
                tareas_push_notificaciones(
                    $this->pdo,
                    tareas_recopilar_usuarios_relacionados($this->pdo, $taskId),
                    'task_completed',
                    'Tarea completada',
                    $actorName . ' marcó como completada: ' . mb_substr($taskTitle, 0, 120, 'UTF-8'),
                    'router.php?view=tareas&task_id=' . $taskId,
                    $taskId,
                    $actorUserId
                );
                CoreWebhookService::fireTaskEvent($this->pdo, 'task.completed', $taskId, [
                    'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                    'previous_status' => $previousStatus,
                    'status' => $status,
                ]);
            } else {
                CoreWebhookService::fireTaskEvent($this->pdo, 'task.updated', $taskId, [
                    'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                    'previous_status' => $previousStatus,
                    'status' => $status,
                ]);
            }

            return $this->success([
                'task_id' => $taskId,
                'status' => $status,
                'step_id' => $stepId > 0 ? $stepId : null,
            ], 'Estado actualizado');
        } catch (Throwable $e) {
            error_log('Error al mover tarea en kanban: ' . $e->getMessage());
            return $this->error('No se pudo actualizar el estado de la tarea.', 500);
        }
    }

    /** @param list<int> $taskIds */
    public function updateStatusBulk(array $taskIds, string $statusRaw, int $actorUserId = 0): array
    {
        $taskIds = array_values(array_unique(array_filter(array_map(
            static fn(mixed $taskId): int => (int) $taskId,
            $taskIds
        ), static fn(int $taskId): bool => $taskId > 0)));
        if ($taskIds === []) {
            return $this->error('Selecciona al menos una tarea.', 422);
        }

        $status = tareas_normalizar_estado($statusRaw, '');
        if ($status === '' || trim($statusRaw) === '') {
            return $this->error('Estado de tarea no válido.', 422);
        }

        try {
            $taskKindSelect = tareas_column_exists($this->pdo, 'tasks', 'task_kind')
                ? 'task_kind'
                : "'standard' AS task_kind";
            $statement = $this->pdo->prepare('SELECT id, ' . $taskKindSelect . ' FROM tasks WHERE id = :id LIMIT 1');
            foreach ($taskIds as $taskId) {
                $statement->execute([':id' => $taskId]);
                $task = $statement->fetch(PDO::FETCH_ASSOC) ?: null;
                if (!$task) {
                    return $this->error('No se encontró una de las tareas seleccionadas.', 404);
                }
                $memberError = tareas_requerir_miembro_operativo($this->pdo, $taskId, $actorUserId);
                if ($memberError !== null) {
                    return $this->error($memberError, 403);
                }
                if (tareas_normalizar_tipo((string) ($task['task_kind'] ?? 'standard')) === 'project' && $status === 'realizada') {
                    $stats = tareas_subtasks_stats($this->pdo, $taskId);
                    if ($stats['total'] <= 0 || $stats['done'] < $stats['total']) {
                        return $this->error('Completa primero todas las subtareas de los proyectos seleccionados.', 422);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Error al validar actualización masiva de tareas: ' . $e->getMessage());
            return $this->error('No se pudo validar la selección de tareas.', 500);
        }

        foreach ($taskIds as $taskId) {
            $result = $this->updateStatus($taskId, $status, $actorUserId);
            if (!($result['ok'] ?? false)) {
                return $this->error((string) ($result['error'] ?? 'No se pudo actualizar una de las tareas seleccionadas.'), (int) ($result['status'] ?? 500));
            }
        }

        return $this->success([
            'task_ids' => $taskIds,
            'updated' => count($taskIds),
            'status' => $status,
        ], count($taskIds) . ' tareas actualizadas.');
    }

    /** @param array<string,mixed> $payload @param list<int> $assigneeIds @param list<int> $groupIds */
    private function dispatchCreateHooks(array $payload, int $taskId, int $actorUserId, array $assigneeIds, array $groupIds): void
    {
        try {
            $manager = new GestorModulos($this->pdo, dirname(__DIR__, 3));
            TriggerEngine::registerHooks($manager, $this->pdo);
            $manager->do_hook('after_task_create', $payload);
        } catch (Throwable $e) {
            error_log('task create module hook error: ' . $e->getMessage());
        }

        CoreWebhookService::fireTaskEvent($this->pdo, 'task.created', $taskId, [
            'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
        ]);
        if ($assigneeIds !== []) {
            CoreWebhookService::fireTaskEvent($this->pdo, 'task.assigned', $taskId, [
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'previous_assignee_ids' => [],
                'assignee_ids' => array_values($assigneeIds),
                'group_ids' => array_values($groupIds),
            ]);
        }
    }

    private function actorName(int $actorUserId): string
    {
        if ($actorUserId > 0 && tareas_table_exists($this->pdo, 'users')) {
            try {
                $stmt = $this->pdo->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $actorUserId]);
                $name = trim((string) ($stmt->fetchColumn() ?: ''));
                if ($name !== '') {
                    return $name;
                }
            } catch (Throwable) {
                // The notification can safely fall back to the generic actor label.
            }
        }
        return 'Equipo';
    }

    private function success(array $data, string $message = 'OK'): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message, 'data' => $data];
    }

    private function error(string $message, int $status): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message];
    }
}
