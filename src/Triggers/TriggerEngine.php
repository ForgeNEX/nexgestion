<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Triggers;

use App\Modulos\GestorModulos;
use PDO;

final class TriggerEngine
{
    /** @var array<int, bool> */
    private static array $registeredManagers = [];
    /** @var array<string, bool> */
    private static array $tableExistsCache = [];
    /** @var array<string, bool> */
    private array $columnExistsCache = [];

    public function __construct(private PDO $pdo) {}

    private function ensureCoreHelpersLoaded(): void
    {
        if (function_exists('core_notify') && function_exists('app_webhook') && function_exists('app_queue')) {
            return;
        }
        $helpersPath = dirname(__DIR__, 2) . '/helpers.php';
        if (is_file($helpersPath)) {
            require_once $helpersPath;
        }
    }

    public static function registerHooks(GestorModulos $manager, PDO $pdo): void
    {
        $managerId = spl_object_id($manager);
        if (isset(self::$registeredManagers[$managerId])) {
            return;
        }
        self::$registeredManagers[$managerId] = true;

        $engine = new self($pdo);

        $manager->add_hook('after_client_create', static function (mixed $clientData) use ($engine): void {
            $context = is_array($clientData) ? $clientData : [];
            $engine->evaluate('after_client_create', $context);
        }, 50);

        $manager->add_hook('on_prospect_converted', static function (mixed $prospectData, mixed $clientData) use ($engine): void {
            $prospect = is_array($prospectData) ? $prospectData : [];
            $client = is_array($clientData) ? $clientData : [];

            $context = [
                'prospect' => $prospect,
                'client' => $client,
                'prospect_id' => (int) ($prospect['id'] ?? 0),
                'client_id' => (int) ($client['id'] ?? 0),
                'prospect_name' => (string) ($prospect['name'] ?? ''),
                'client_name' => (string) ($client['name'] ?? ''),
            ];

            $engine->evaluate('on_prospect_converted', $context);
        }, 50);

        $manager->add_hook('on_task_completed', static function (mixed $taskData) use ($engine): void {
            $context = is_array($taskData) ? $taskData : [];
            $engine->evaluate('on_task_completed', $context);
        }, 50);

        $manager->add_hook('after_task_create', static function (mixed $taskData) use ($engine): void {
            $context = is_array($taskData) ? $taskData : [];
            $engine->evaluate('after_task_create', $context);
        }, 50);

        $manager->add_hook('after_note_create', static function (mixed $noteData) use ($engine): void {
            $context = is_array($noteData) ? $noteData : [];
            $engine->evaluate('after_note_create', $context);
        }, 50);

        $manager->add_hook('after_client_note_create', static function (mixed $noteData) use ($engine): void {
            $context = is_array($noteData) ? $noteData : [];
            $engine->evaluate('after_client_note_create', $context);
        }, 50);
    }

    public function evaluate(string $event, array $contextData, array $runtime = []): void
    {
        $event = strtolower(trim($event));
        if ($event === '') {
            return;
        }
        $executionId = trim((string) ($runtime['execution_id'] ?? ''));
        if ($executionId === '') {
            $executionId = bin2hex(random_bytes(8));
        }
        $depth = max(0, (int) ($runtime['depth'] ?? 0));
        $maxDepth = max(1, (int) ($runtime['max_depth'] ?? ((int) ($_ENV['TRIGGER_CHAIN_MAX_DEPTH'] ?? 5))));
        if ($depth >= $maxDepth) {
            $this->traceRun($executionId, $event, 0, 0, 'skipped', 'max_depth_reached', $depth, $contextData);
            return;
        }
        $maxEventHits = max(1, (int) ($runtime['max_event_hits'] ?? ((int) ($_ENV['TRIGGER_CHAIN_MAX_EVENT_HITS'] ?? 2))));
        $eventHits = isset($runtime['event_hits']) && is_array($runtime['event_hits']) ? $runtime['event_hits'] : [];
        $currentEventHits = (int) ($eventHits[$event] ?? 0);
        if ($currentEventHits >= $maxEventHits) {
            $this->traceRun($executionId, $event, 0, 0, 'skipped', 'max_event_hits_reached', $depth, $contextData);
            return;
        }
        $eventHits[$event] = $currentEventHits + 1;
        $executedKeys = isset($runtime['executed_keys']) && is_array($runtime['executed_keys']) ? $runtime['executed_keys'] : [];
        $maxActions = max(1, (int) ($runtime['max_actions'] ?? ((int) ($_ENV['TRIGGER_CHAIN_MAX_ACTIONS'] ?? 30))));
        if (count($executedKeys) >= $maxActions) {
            $this->traceRun($executionId, $event, 0, 0, 'skipped', 'max_actions_reached', $depth, $contextData);
            return;
        }
        $contextData['event'] = $event;

        try {
            $stmt = $this->pdo->prepare("
                SELECT id, name, event, condition_json, action, action_params_json, updated_at
                FROM core_triggers
                WHERE is_active = 1
                  AND event = :event
                ORDER BY priority ASC, id ASC
            ");
            $stmt->execute([':event' => $event]);
            $triggers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return;
        }

        foreach ($triggers as $trigger) {
            $triggerId = (int) ($trigger['id'] ?? 0);
            try {
                if (!$this->matchesCondition((string) ($trigger['condition_json'] ?? ''), $contextData)) {
                    continue;
                }

                $action = strtolower(trim((string) ($trigger['action'] ?? '')));
                if ($action === '') {
                    continue;
                }

                $entityFingerprint = $this->buildEntityFingerprint($contextData);
                $dedupeKey = $event . '|' . $triggerId . '|' . $action . '|' . $entityFingerprint;
                if (isset($executedKeys[$dedupeKey])) {
                    $this->traceRun($executionId, $event, $triggerId, $action, 'skipped', 'duplicate_dedup_key', $depth, $contextData);
                    continue;
                }
                $executedKeys[$dedupeKey] = true;
                $params = $this->decodeJsonObject((string) ($trigger['action_params_json'] ?? ''));
                $nextRuntime = $runtime;
                $nextRuntime['execution_id'] = $executionId;
                $nextRuntime['max_depth'] = $maxDepth;
                $nextRuntime['max_event_hits'] = $maxEventHits;
                $nextRuntime['event_hits'] = $eventHits;
                $nextRuntime['executed_keys'] = $executedKeys;
                $nextRuntime['max_actions'] = $maxActions;
                $result = $this->executeAction($action, $params, $contextData, $trigger, $nextRuntime);
                $this->traceRun(
                    $executionId,
                    $event,
                    $triggerId,
                    $action,
                    (string) ($result['status'] ?? 'executed'),
                    isset($result['message']) ? (string) $result['message'] : null,
                    $depth,
                    $contextData
                );
            } catch (\Throwable $e) {
                $this->traceRun($executionId, $event, $triggerId, (string) ($trigger['action'] ?? ''), 'failed', $e->getMessage(), $depth, $contextData);
                error_log('[TriggerEngine] Error in trigger #' . $triggerId . ': ' . $e->getMessage());
            }
        }
    }

    private function matchesCondition(string $rawCondition, array $contextData): bool
    {
        $condition = $this->decodeJsonObject($rawCondition);
        if ($condition === []) {
            return true;
        }

        $field = trim((string) ($condition['field'] ?? ''));
        if ($field !== '') {
            $operator = strtolower(trim((string) ($condition['operator'] ?? 'eq')));
            $actual = $this->contextValue($contextData, $field);
            $expected = $condition['value'] ?? null;
            return $this->compareValues($actual, $expected, $operator);
        }

        foreach ($condition as $key => $expected) {
            if (!is_scalar($expected) && $expected !== null) {
                continue;
            }
            $actual = $this->contextValue($contextData, (string) $key);
            if ((string) $actual !== (string) $expected) {
                return false;
            }
        }

        return true;
    }

    private function compareValues(mixed $actual, mixed $expected, string $operator): bool
    {
        $normalized = match ($operator) {
            '=', '==' => 'eq',
            '!=', '<>', 'not_eq' => 'ne',
            '>', 'gt' => 'gt',
            '>=', 'gte' => 'gte',
            '<', 'lt' => 'lt',
            '<=', 'lte' => 'lte',
            'contains', 'contiene' => 'contains',
            'empty', 'vacio', 'vacío', 'is_empty' => 'empty',
            'not_empty', 'no_vacio', 'no_vacío', 'is_not_empty' => 'not_empty',
            default => 'eq',
        };

        if ($normalized === 'empty') {
            return $this->isEmptyValue($actual);
        }
        if ($normalized === 'not_empty') {
            return !$this->isEmptyValue($actual);
        }

        if (in_array($normalized, ['gt', 'gte', 'lt', 'lte'], true)) {
            $left = $this->toComparableNumber($actual);
            $right = $this->toComparableNumber($expected);
            if ($left === null || $right === null) {
                $leftText = mb_strtolower(trim((string) $actual), 'UTF-8');
                $rightText = mb_strtolower(trim((string) $expected), 'UTF-8');
                return match ($normalized) {
                    'gt' => $leftText > $rightText,
                    'gte' => $leftText >= $rightText,
                    'lt' => $leftText < $rightText,
                    'lte' => $leftText <= $rightText,
                    default => false,
                };
            }
            return match ($normalized) {
                'gt' => $left > $right,
                'gte' => $left >= $right,
                'lt' => $left < $right,
                'lte' => $left <= $right,
                default => false,
            };
        }

        if ($normalized === 'contains') {
            $left = mb_strtolower((string) $actual, 'UTF-8');
            $right = mb_strtolower((string) $expected, 'UTF-8');
            if ($right === '') {
                return false;
            }
            return mb_strpos($left, $right, 0, 'UTF-8') !== false;
        }

        if ($normalized === 'ne') {
            return (string) $actual !== (string) $expected;
        }

        return (string) $actual === (string) $expected;
    }

    /** @return array{status:string,message?:string} */
    public function executeScheduledStep(array $payload): array
    {
        $action = strtolower(trim((string) ($payload['scheduled_action'] ?? '')));
        if ($action === '') {
            return $this->actionNoop('missing_scheduled_action');
        }

        $triggerId = max(0, (int) ($payload['trigger_id'] ?? 0));
        $expectedUpdatedAt = trim((string) ($payload['trigger_updated_at'] ?? ''));
        $contextData = isset($payload['context_data']) && is_array($payload['context_data']) ? $payload['context_data'] : [];
        $runtime = isset($payload['runtime']) && is_array($payload['runtime']) ? $payload['runtime'] : [];
        $params = isset($payload['scheduled_params']) && is_array($payload['scheduled_params']) ? $payload['scheduled_params'] : [];
        $depth = max(0, (int) ($runtime['depth'] ?? 0));
        $executionId = trim((string) ($runtime['execution_id'] ?? ''));
        if ($executionId === '') {
            $executionId = bin2hex(random_bytes(8));
            $runtime['execution_id'] = $executionId;
        }

        $trigger = [];
        if ($triggerId > 0) {
            $stmt = $this->pdo->prepare('SELECT id, name, event, is_active, updated_at FROM core_triggers WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $triggerId]);
            $trigger = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $isActive = (int) ($trigger['is_active'] ?? 0) === 1;
            $currentUpdatedAt = trim((string) ($trigger['updated_at'] ?? ''));
            if (!$isActive || ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $currentUpdatedAt !== $expectedUpdatedAt)) {
                $this->traceRun(
                    $executionId,
                    strtolower(trim((string) ($contextData['event'] ?? ($trigger['event'] ?? 'scheduled')))),
                    $triggerId,
                    $action,
                    'skipped',
                    'trigger_inactive_or_changed',
                    $depth,
                    $contextData
                );
                return $this->actionNoop('trigger_inactive_or_changed');
            }
        }

        $contextData = $this->refreshScheduledContext($contextData, $params);
        if (!$this->scheduledStepShouldRun($params, $contextData)) {
            $this->traceRun(
                $executionId,
                strtolower(trim((string) ($contextData['event'] ?? ($trigger['event'] ?? 'scheduled')))),
                $triggerId,
                $action,
                'skipped',
                'scheduled_step_state_mismatch',
                $depth,
                $contextData
            );
            return $this->actionNoop('scheduled_step_state_mismatch');
        }

        $result = $this->executeAction($action, $params, $contextData, $trigger, $runtime);
        $this->traceRun(
            $executionId,
            strtolower(trim((string) ($contextData['event'] ?? ($trigger['event'] ?? 'scheduled')))),
            $triggerId,
            $action,
            (string) ($result['status'] ?? 'executed'),
            isset($result['message']) ? (string) $result['message'] : 'scheduled_step_executed',
            $depth,
            $contextData
        );

        return $result;
    }

    private function isEmptyValue(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === '';
        }
        if (is_array($value)) {
            return $value === [];
        }
        return false;
    }

    private function toComparableNumber(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            return (float) $raw;
        }
        return null;
    }

    /** @return array{status:string,message?:string} */
    private function executeAction(string $action, array $params, array $contextData, array $trigger, array $runtime = []): array
    {
        if ($action === 'create_task') {
            return $this->actionCreateTask($params, $contextData);
        }

        if ($action === 'escalate_task') {
            return $this->actionEscalateTask($params, $contextData);
        }

        if ($action === 'send_notification') {
            return $this->actionSendNotification($params, $contextData);
        }

        if ($action === 'send_push_notification') {
            return $this->actionSendPushNotification($params, $contextData);
        }

        if ($action === 'fire_webhook') {
            return $this->actionFireWebhook($params, $contextData, $trigger);
        }

        if ($action === 'update_client_stage') {
            return $this->actionUpdateClientStage($params, $contextData);
        }

        if ($action === 'assign_client_tag') {
            return $this->actionAssignClientTag($params, $contextData);
        }

        if ($action === 'create_client_note') {
            return $this->actionCreateClientNote($params, $contextData, $trigger);
        }

        if ($action === 'emit_event') {
            return $this->actionEmitEvent($params, $contextData, $trigger, $runtime);
        }

        if ($action === 'refresh_client_health') {
            return $this->actionRefreshClientHealth($params, $contextData);
        }

        if ($action === 'ticket_set_status') {
            return $this->actionTicketSetStatus($params, $contextData);
        }

        if ($action === 'prospect_set_status') {
            return $this->actionProspectSetStatus($params, $contextData);
        }

        if ($action === 'email_send_smtp') {
            return $this->actionEmailSendSmtp($params, $contextData);
        }

        if ($action === 'run_escalation') {
            return $this->actionRunEscalation($params, $contextData, $trigger, $runtime);
        }

        return $this->actionNoop('unsupported_action');
    }

    /** @return array{status:string,message?:string} */
    private function actionCreateTask(array $params, array $contextData): array
    {
        $title = $this->renderTemplate((string) ($params['title'] ?? ''), $contextData);
        if ($title === '') {
            $title = 'Tarea automática';
        }

        $description = $this->renderTemplate((string) ($params['description'] ?? ''), $contextData);
        $status = strtolower(trim((string) ($params['status'] ?? 'por_hacer')));
        if (!in_array($status, ['por_hacer', 'en_progreso', 'review', 'realizada'], true)) {
            $status = 'por_hacer';
        }

        $priority = strtolower(trim((string) ($params['priority'] ?? 'media')));
        if (!in_array($priority, ['baja', 'media', 'alta'], true)) {
            $priority = 'media';
        }

        $startAt = $this->normalizeDateTime((string) ($params['start_at'] ?? ''));
        $dueAt = $this->normalizeDateTime((string) ($params['due_at'] ?? ''));

        $clientId = $this->resolveIntParam($params, $contextData, 'client_id', ['client_id', 'client.id', 'id']);
        $prospectId = $this->resolveIntParam($params, $contextData, 'prospect_id', ['prospect_id', 'prospect.id']);
        $createdByUserId = $this->resolveIntParam($params, $contextData, 'created_by_user_id', ['created_by_user_id', 'user_id']);

        // Los pasos diferidos se procesan con semántica at-least-once: un job
        // puede reintentarse o existir más de una vez tras una carrera de
        // cron. Las automatizaciones que declaran source_type/source_id son
        // idempotentes y no vuelven a materializar la misma tarea.
        $sourceType = strtolower(trim($this->renderTemplate((string) ($params['source_type'] ?? ''), $contextData)));
        $sourceType = trim((string) preg_replace('/[^a-z0-9_:-]+/', '_', $sourceType), '_');
        $sourceType = mb_substr($sourceType, 0, 40, 'UTF-8');
        $sourceId = $this->resolveIntParam($params, $contextData, 'source_id', ['source_id']);

        $event = strtolower(trim((string) ($contextData['event'] ?? '')));
        $taskId = max(0, (int) ($contextData['task_id'] ?? $contextData['task']['id'] ?? 0));
        if ($sourceType === '' || $sourceId <= 0) {
            [$derivedSourceType, $derivedSourceId] = $this->deriveTaskAutomationSource($event, $contextData, $taskId);
            if ($sourceType === '' && $derivedSourceType !== '') {
                $sourceType = $derivedSourceType;
            }
            if ($sourceId <= 0 && $derivedSourceId > 0) {
                $sourceId = $derivedSourceId;
            }
        }

        $existingTaskPolicy = strtolower(trim($this->renderTemplate((string) ($params['existing_task_policy'] ?? 'ignore'), $contextData)));
        if (!in_array($existingTaskPolicy, ['ignore', 'escalate'], true)) {
            $existingTaskPolicy = 'ignore';
        }
        $escalationKey = $this->resolveAutomationEscalationKey($params, $contextData, $event, $sourceType, $sourceId);

        $hasSourceColumns = $this->columnExists('tasks', 'source_type') && $this->columnExists('tasks', 'source_id');
        if ($sourceType !== '' && $sourceId > 0 && $hasSourceColumns) {
            $existing = $this->pdo->prepare('
                SELECT id, status, priority, due_at' . ($this->columnExists('tasks', 'automation_last_escalation_key') ? ', automation_last_escalation_key' : '') . '
                FROM tasks
                WHERE source_type = :source_type
                  AND source_id = :source_id
                ORDER BY CASE WHEN LOWER(COALESCE(status, \'\')) IN (\'realizada\', \'completada\') THEN 1 ELSE 0 END, id ASC
                LIMIT 1
            ');
            $existing->execute([
                ':source_type' => $sourceType,
                ':source_id' => $sourceId,
            ]);
            $existingTask = $existing->fetch(PDO::FETCH_ASSOC) ?: null;
            if (is_array($existingTask) && (int) ($existingTask['id'] ?? 0) > 0) {
                if ($existingTaskPolicy === 'escalate' && !$this->isCompletedTaskStatus((string) ($existingTask['status'] ?? ''))) {
                    return $this->escalateExistingTask($existingTask, $params, $contextData, $escalationKey);
                }
                return $this->actionNoop($this->isCompletedTaskStatus((string) ($existingTask['status'] ?? '')) ? 'task_already_completed' : 'task_already_created');
            }
        }

        // Evita que jobs antiguos ya encolados vuelvan a crear una tarea de
        // escalado que nació antes de source_type/source_id. La condición se
        // limita al evento de vencimiento y a la misma carga concreta.
        if ($event === 'task.overdue' && $taskId > 0) {
            $legacy = $this->pdo->prepare('
                SELECT id
                FROM tasks
                WHERE title = ?
                  AND COALESCE(description, \'\') = ?
                  AND COALESCE(client_id, 0) = ?
                  AND COALESCE(prospect_id, 0) = ?
                ORDER BY id ASC
                LIMIT 1
            ');
            $legacy->bindValue(1, $title, PDO::PARAM_STR);
            $legacy->bindValue(2, $description, PDO::PARAM_STR);
            $legacy->bindValue(3, $clientId, PDO::PARAM_INT);
            $legacy->bindValue(4, $prospectId, PDO::PARAM_INT);
            $legacy->execute();
            if ((int) ($legacy->fetchColumn() ?: 0) > 0) {
                return $this->actionNoop('legacy_task_already_created');
            }
        }

        // El worker de cola es at-least-once. Este registro con clave única
        // convierte la identidad lógica anterior en una reserva atómica antes
        // del INSERT de la tarea, cubriendo carreras entre workers y cron.
        $dispatchTransaction = false;
        if ($sourceType !== '' && $sourceId > 0 && $this->tableExists('automation_task_dispatches')) {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $dispatchTransaction = true;
            }
            if ($driver === 'sqlite') {
                $dispatch = $this->pdo->prepare('INSERT OR IGNORE INTO automation_task_dispatches (source_type, source_id) VALUES (:source_type, :source_id)');
            } else {
                $dispatch = $this->pdo->prepare('INSERT IGNORE INTO automation_task_dispatches (source_type, source_id) VALUES (:source_type, :source_id)');
            }
            $dispatch->execute([
                ':source_type' => $sourceType,
                ':source_id' => $sourceId,
            ]);
            if ($dispatch->rowCount() === 0) {
                if ($dispatchTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
                return $this->actionNoop('task_already_created');
            }
        }

        $columns = [
            'title', 'description', 'status', 'priority', 'start_at', 'due_at', 'prospect_id', 'client_id', 'created_by_user_id'
        ];
        $values = [
            ':title', ':description', ':status', ':priority', ':start_at', ':due_at', ':prospect_id', ':client_id', ':created_by_user_id'
        ];
        $insertParams = [
            ':title' => mb_substr($title, 0, 190, 'UTF-8'),
            ':description' => $description !== '' ? $description : null,
            ':status' => $status,
            ':priority' => $priority,
            ':start_at' => $startAt,
            ':due_at' => $dueAt,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':created_by_user_id' => $createdByUserId > 0 ? $createdByUserId : null,
        ];
        if ($sourceType !== '' && $sourceId > 0 && $hasSourceColumns) {
            $columns[] = 'source_type';
            $values[] = ':source_type';
            $insertParams[':source_type'] = $sourceType;
            $columns[] = 'source_id';
            $values[] = ':source_id';
            $insertParams[':source_id'] = $sourceId;
        }

        try {
            $stmt = $this->pdo->prepare('INSERT INTO tasks (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
            $stmt->execute($insertParams);
            if ($dispatchTransaction && $this->pdo->inTransaction()) {
                $taskId = (int) $this->pdo->lastInsertId();
                $updateDispatch = $this->pdo->prepare('UPDATE automation_task_dispatches SET task_id = :task_id WHERE source_type = :source_type AND source_id = :source_id');
                $updateDispatch->execute([
                    ':task_id' => $taskId > 0 ? $taskId : null,
                    ':source_type' => $sourceType,
                    ':source_id' => $sourceId,
                ]);
                $this->pdo->commit();
            }
        } catch (\PDOException $e) {
            if ($dispatchTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Dos workers pueden pasar la comprobación simultáneamente en
            // instalaciones que añadan una unicidad de origen; tratar el
            // conflicto como duplicado evita ruido al reintentar el job.
            if ($sourceType !== '' && $sourceId > 0 && in_array((string) $e->getCode(), ['23000', '19'], true)) {
                return $this->actionNoop('task_already_created');
            }
            throw $e;
        }
        return $this->actionApplied('task_created');
    }

    /** @return array{status:string,message?:string} */
    private function actionEscalateTask(array $params, array $contextData): array
    {
        $taskId = $this->resolveIntParam($params, $contextData, 'task_id', ['task_id', 'task.id', 'id']);
        if ($taskId <= 0) {
            return $this->actionNoop('missing_task_id');
        }

        $lastKeyColumn = $this->columnExists('tasks', 'automation_last_escalation_key')
            ? ', automation_last_escalation_key'
            : '';
        $stmt = $this->pdo->prepare('SELECT id, status, priority, due_at' . $lastKeyColumn . ' FROM tasks WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($task)) {
            return $this->actionNoop('task_not_found');
        }

        $event = strtolower(trim((string) ($contextData['event'] ?? 'task.overdue')));
        $key = $this->resolveAutomationEscalationKey($params, $contextData, $event, 'automation_task_overdue', $taskId);
        return $this->escalateExistingTask($task, $params, $contextData, $key);
    }

    /** @return array{status:string,message?:string} */
    private function escalateExistingTask(array $task, array $params, array $contextData, string $escalationKey): array
    {
        $taskId = (int) ($task['id'] ?? 0);
        if ($taskId <= 0) {
            return $this->actionNoop('task_not_found');
        }
        if ($this->isCompletedTaskStatus((string) ($task['status'] ?? ''))) {
            return $this->actionNoop('task_already_completed');
        }

        $hasLastKey = $this->columnExists('tasks', 'automation_last_escalation_key');
        if ($hasLastKey && $escalationKey !== '' && (string) ($task['automation_last_escalation_key'] ?? '') === $escalationKey) {
            return $this->actionNoop('task_escalation_already_applied');
        }

        $currentPriority = strtolower(trim((string) ($task['priority'] ?? 'media')));
        $requestedPriority = strtolower(trim($this->renderTemplate((string) ($params['priority'] ?? 'media'), $contextData)));
        if (!in_array($requestedPriority, ['baja', 'media', 'alta'], true)) {
            $requestedPriority = 'media';
        }
        $priority = $this->maxTaskPriority($currentPriority, $requestedPriority);

        $dueAt = null;
        $event = strtolower(trim((string) ($contextData['event'] ?? '')));
        if ($event !== 'task.overdue') {
            $dueAtRaw = trim($this->renderTemplate((string) ($params['due_at'] ?? ''), $contextData));
            if ($dueAtRaw !== '') {
                $dueAt = $this->normalizeDateTime($dueAtRaw);
            }
            $dueMinutes = $this->resolveIntParam($params, $contextData, 'escalation_due_minutes', ['escalation_due_minutes', 'followup_due_minutes']);
            if ($dueAt === null && $dueMinutes > 0) {
                $dueAt = date('Y-m-d H:i:s', time() + ($dueMinutes * 60));
            }
        }

        $sets = ['priority = :priority', 'updated_at = CURRENT_TIMESTAMP'];
        $bind = [':priority' => $priority, ':id' => $taskId];
        if ($dueAt !== null && $this->columnExists('tasks', 'due_at')) {
            $sets[] = 'due_at = :due_at';
            $bind[':due_at'] = $dueAt;
        }
        if ($hasLastKey) {
            $sets[] = 'automation_last_escalation_key = :escalation_key';
            $bind[':escalation_key'] = $escalationKey !== '' ? $escalationKey : null;
        }

        $where = 'id = :id AND LOWER(COALESCE(status, \'\')) NOT IN (\'realizada\', \'completada\')';
        if ($hasLastKey) {
            $where .= ' AND COALESCE(automation_last_escalation_key, \'\') <> COALESCE(:previous_key, \'\')';
            $bind[':previous_key'] = $escalationKey;
        }
        $stmt = $this->pdo->prepare('UPDATE tasks SET ' . implode(', ', $sets) . ' WHERE ' . $where);
        $stmt->execute($bind);
        if ($stmt->rowCount() === 0) {
            return $this->actionNoop('task_escalation_already_applied');
        }

        $this->notifyTaskEscalation($taskId, $priority, $dueAt, $contextData);
        return $this->actionApplied('task_escalated');
    }

    private function notifyTaskEscalation(int $taskId, string $priority, ?string $dueAt, array $contextData): void
    {
        $this->ensureCoreHelpersLoaded();
        $taskUtils = dirname(__DIR__, 2) . '/actions/tareas/_task_utils.php';
        if (is_file($taskUtils)) {
            require_once $taskUtils;
        }
        if (!function_exists('tareas_recopilar_usuarios_relacionados') || !function_exists('tareas_push_notificaciones')) {
            return;
        }

        $title = trim((string) ($contextData['title'] ?? 'Tarea automática'));
        $detail = 'La tarea se ha escalado a prioridad ' . $priority . ($dueAt !== null ? ' y se ha reprogramado para ' . $dueAt . '.' : '.');
        try {
            tareas_push_notificaciones(
                $this->pdo,
                tareas_recopilar_usuarios_relacionados($this->pdo, $taskId),
                'task_escalated',
                'Seguimiento escalado',
                ($title !== '' ? $title . '. ' : '') . $detail,
                'router.php?view=tareas&task_id=' . $taskId,
                $taskId,
                0,
                'in_app'
            );
        } catch (\Throwable $e) {
            error_log('[TriggerEngine] No se pudo notificar el escalado de tarea #' . $taskId . ': ' . $e->getMessage());
        }
    }

    private function isCompletedTaskStatus(string $status): bool
    {
        return in_array(strtolower(trim($status)), ['realizada', 'completada'], true);
    }

    private function isTerminalTaskStatus(string $status): bool
    {
        return in_array(strtolower(trim($status)), ['realizada', 'completada', 'cancelada', 'cancelled', 'archived'], true);
    }

    private function maxTaskPriority(string $current, string $requested): string
    {
        $rank = ['baja' => 1, 'media' => 2, 'alta' => 3];
        $current = isset($rank[$current]) ? $current : 'media';
        $requested = isset($rank[$requested]) ? $requested : 'media';
        return ($rank[$requested] ?? 2) > ($rank[$current] ?? 2) ? $requested : $current;
    }

    private function resolveAutomationEscalationKey(array $params, array $contextData, string $event, string $sourceType, int $sourceId): string
    {
        $explicit = trim($this->renderTemplate((string) ($params['escalation_key'] ?? ''), $contextData));
        if ($explicit !== '') {
            return mb_substr($explicit, 0, 120, 'UTF-8');
        }
        $eventId = max(0, (int) ($contextData['event_id'] ?? 0));
        $attentionKey = trim((string) ($contextData['attention_key'] ?? ''));
        if ($attentionKey !== '') {
            return 'attention:' . mb_substr($attentionKey, 0, 100, 'UTF-8');
        }
        if ($eventId > 0) {
            return 'event:' . $eventId;
        }
        if (in_array($event, ['on_client_inactivity_risk', 'on_prospect_inactivity_risk'], true)) {
            $days = max(0, (int) ($contextData['days_inactive'] ?? 0));
            return $event . ':' . ($sourceId > 0 ? $sourceId : 0) . ':bucket:' . max(1, intdiv($days, 15));
        }
        return mb_substr($event . ':' . $sourceType . ':' . $sourceId . ':' . date('Y-m-d'), 0, 120, 'UTF-8');
    }

    /** @return array{0:string,1:int} */
    private function deriveTaskAutomationSource(string $event, array $contextData, int $taskId): array
    {
        if ($event === 'task.overdue' && $taskId > 0) {
            return ['automation_task_overdue', $taskId];
        }

        $ticketId = max(0, (int) ($contextData['ticket_id'] ?? $contextData['ticket']['id'] ?? 0));
        if ($event === 'ticket.created' && $ticketId > 0) {
            return ['automation_ticket_followup', $ticketId];
        }
        if (in_array($event, ['ticket.customer_replied', 'ticket.staff_replied'], true) && $ticketId > 0) {
            return ['automation_ticket_followup', $ticketId];
        }

        if (in_array($event, ['on_client_inactivity_risk', 'on_prospect_inactivity_risk', 'prospect.inactive_72h'], true)) {
            $entityId = max(0, (int) ($contextData['entity_id'] ?? $contextData['client_id'] ?? $contextData['prospect_id'] ?? 0));
            if ($entityId > 0) {
                return [
                    $event === 'on_client_inactivity_risk' ? 'automation_client_inactivity' : 'automation_prospect_inactivity',
                    $entityId,
                ];
            }
        }

        return ['', 0];
    }

    /** @return array{status:string,message?:string} */
    private function actionSendNotification(array $params, array $contextData): array
    {
        $this->ensureCoreHelpersLoaded();
        if (!function_exists('core_notify')) {
            return $this->actionNoop('core_notify_unavailable');
        }

        $message = $this->renderTemplate((string) ($params['message'] ?? ''), $contextData);
        if ($message === '') {
            $message = 'Evento automático: ' . (string) ($contextData['event'] ?? 'trigger');
        }

        $type = strtolower(trim((string) ($params['type'] ?? 'info')));
        if (!in_array($type, ['info', 'warning', 'success', 'error'], true)) {
            $type = 'info';
        }
        $delivery = strtolower(trim((string) ($params['delivery'] ?? 'in_app')));
        if (!in_array($delivery, ['in_app', 'urgent'], true)) {
            $delivery = 'in_app';
        }

        $href = $this->renderTemplate((string) ($params['href'] ?? ''), $contextData);
        if ($href === '') {
            $href = null;
        }

        $userId = $this->resolveIntParam($params, $contextData, 'user_id', ['user_id', 'assigned_user_id', 'created_by_user_id']);
        $idempotencyKey = trim($this->renderTemplate((string) ($params['idempotency_key'] ?? ''), $contextData));
        if ($idempotencyKey === '') {
            $eventId = max(0, (int) ($contextData['event_id'] ?? 0));
            if ($eventId > 0) {
                $idempotencyKey = $this->buildActionIdempotencyKey('notification', $contextData, $userId, $message);
            }
        }
        $meta = [
            'source' => (string) ($contextData['event'] ?? 'trigger'),
            'trigger_id' => (int) ($contextData['trigger_id'] ?? 0),
            'skip_push' => !empty($params['skip_push']),
            'delivery' => $delivery,
        ];
        if ($idempotencyKey !== '') {
            $meta['idempotency_key'] = mb_substr($idempotencyKey, 0, 190, 'UTF-8');
        }
        $attentionKey = trim($this->renderTemplate((string) ($params['attention_key'] ?? ($contextData['attention_key'] ?? '')), $contextData));
        if ($attentionKey !== '' && function_exists('app_notify_attention')) {
            $meta['attention_entity_type'] = (string) ($contextData['attention_entity_type'] ?? '');
            $meta['attention_entity_id'] = (int) ($contextData['attention_entity_id'] ?? 0);
            app_notify_attention($userId > 0 ? $userId : null, $attentionKey, $type, $message, $href, $meta);
        } else {
            core_notify($userId > 0 ? $userId : null, $message, $type, $href, $meta);
        }
        return $this->actionApplied('notification_sent');
    }

    /** @return array{status:string,message?:string} */
    private function actionSendPushNotification(array $params, array $contextData): array
    {
        $this->ensureCoreHelpersLoaded();
        if (!function_exists('app_queue')) {
            return $this->actionNoop('app_queue_unavailable');
        }

        $userId = $this->resolveIntParam($params, $contextData, 'user_id', ['user_id', 'assigned_user_id', 'created_by_user_id']);
        if ($userId <= 0) {
            return $this->actionNoop('missing_user_id');
        }

        $body = trim($this->renderTemplate((string) ($params['body'] ?? $params['message'] ?? ''), $contextData));
        if ($body === '') {
            return $this->actionNoop('missing_push_body');
        }
        $title = trim($this->renderTemplate((string) ($params['title'] ?? 'Alerta CRM'), $contextData));
        $href = trim($this->renderTemplate((string) ($params['href'] ?? ''), $contextData));
        $type = strtolower(trim((string) ($params['type'] ?? 'info')));
        if (!in_array($type, ['info', 'warning', 'success', 'error'], true)) {
            $type = 'info';
        }

        $pushKey = $this->buildActionIdempotencyKey('push', $contextData, $userId, $body);
        app_queue()->dispatch(\App\Jobs\SendDirectWebPushJob::class, [
            'user_id' => $userId,
            'title' => $title !== '' ? $title : 'Notificación CRM',
            'body' => $body,
            'href' => $href !== '' ? $href : 'router.php?view=dashboard',
            'type' => $type,
            'tag' => 'trigger-push-' . $userId,
        ], 0, 'default', 3, $pushKey . ':web');

        // El navegador conserva su canal Web Push y la app nativa recibe el
        // mismo evento por FCM, siempre de forma asíncrona.
        app_queue()->dispatch(\App\Jobs\SendDirectFcmPushJob::class, [
            'user_id' => $userId,
            'audience' => 'staff',
            'title' => $title !== '' ? $title : 'Notificación CRM',
            'body' => $body,
            'href' => $href !== '' ? $href : 'router.php?view=dashboard',
            'type' => $type,
            'data' => [
                'event' => (string) ($contextData['event'] ?? 'trigger'),
                'entity_type' => (string) ($contextData['entity_type'] ?? ''),
                'entity_id' => (string) ($contextData['entity_id'] ?? ''),
            ],
        ], 0, 'default', 3, $pushKey . ':fcm');

        return $this->actionApplied('push_queued');
    }

    /** @return array{status:string,message?:string} */
    private function actionFireWebhook(array $params, array $contextData, array $trigger): array
    {
        $this->ensureCoreHelpersLoaded();
        if (!function_exists('app_webhook')) {
            return $this->actionNoop('app_webhook_unavailable');
        }

        $event = strtolower(trim((string) ($params['event'] ?? '')));
        if ($event === '') {
            $event = 'trigger.' . strtolower(trim((string) ($trigger['event'] ?? 'custom')));
        }

        $payload = [
            'trigger' => [
                'id' => (int) ($trigger['id'] ?? 0),
                'name' => (string) ($trigger['name'] ?? ''),
                'event' => (string) ($trigger['event'] ?? ''),
                'action' => (string) ($trigger['action'] ?? ''),
            ],
            'context' => $contextData,
        ];

        app_webhook()->fire($event, $payload);
        return $this->actionApplied('webhook_fired');
    }

    /** @return array{status:string,message?:string} */
    private function actionUpdateClientStage(array $params, array $contextData): array
    {
        $clientId = $this->resolveIntParam($params, $contextData, 'client_id', ['client_id', 'client.id', 'id', 'task.client_id', 'note.client_id']);
        if ($clientId <= 0) {
            return $this->actionNoop('missing_client_id');
        }
        $stageRaw = (string) ($params['lifecycle_stage'] ?? $params['stage'] ?? '');
        $stage = strtolower(trim($this->renderTemplate($stageRaw, $contextData)));
        if ($stage === '') {
            return $this->actionNoop('missing_lifecycle_stage');
        }
        $stmt = $this->pdo->prepare('UPDATE clients SET lifecycle_stage = :stage WHERE id = :id LIMIT 1');
        $stmt->execute([':stage' => $stage, ':id' => $clientId]);
        return $stmt->rowCount() > 0 ? $this->actionApplied('client_stage_updated') : $this->actionNoop('client_stage_unchanged');
    }

    /** @return array{status:string,message?:string} */
    private function actionAssignClientTag(array $params, array $contextData): array
    {
        $clientId = $this->resolveIntParam($params, $contextData, 'client_id', ['client_id', 'client.id', 'id', 'task.client_id', 'note.client_id']);
        if ($clientId <= 0) {
            return $this->actionNoop('missing_client_id');
        }

        $tagId = max(0, (int) ($params['tag_id'] ?? 0));
        $tagName = trim($this->renderTemplate((string) ($params['tag_name'] ?? ''), $contextData));

        if ($tagId <= 0 && $tagName !== '') {
            $existing = $this->pdo->prepare('SELECT id FROM client_tags WHERE LOWER(name) = LOWER(:name) LIMIT 1');
            $existing->execute([':name' => $tagName]);
            $foundId = (int) ($existing->fetchColumn() ?: 0);
            if ($foundId > 0) {
                $tagId = $foundId;
            } else {
                $insertTag = $this->pdo->prepare('INSERT INTO client_tags (name, color) VALUES (:name, :color)');
                $insertTag->execute([
                    ':name' => $tagName,
                    ':color' => (string) ($params['tag_color'] ?? '#3B82F6'),
                ]);
                $tagId = (int) $this->pdo->lastInsertId();
            }
        }

        if ($tagId <= 0) {
            return $this->actionNoop('missing_tag_reference');
        }

        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO client_tag_assignments (client_id, tag_id) VALUES (:client_id, :tag_id)');
        } else {
            $stmt = $this->pdo->prepare('INSERT INTO client_tag_assignments (client_id, tag_id) VALUES (:client_id, :tag_id) ON DUPLICATE KEY UPDATE id = id');
        }
        $stmt->execute([':client_id' => $clientId, ':tag_id' => $tagId]);
        return $this->actionApplied('client_tag_assigned');
    }

    /** @return array{status:string,message?:string} */
    private function actionCreateClientNote(array $params, array $contextData, array $trigger = []): array
    {
        $clientId = $this->resolveIntParam($params, $contextData, 'client_id', ['client_id', 'client.id', 'id', 'task.client_id', 'note.client_id']);
        if ($clientId <= 0) {
            return $this->actionNoop('missing_client_id');
        }
        $contentRaw = (string) ($params['note'] ?? $params['content'] ?? '');
        $content = trim($this->renderTemplate($contentRaw, $contextData));
        if ($content === '') {
            $content = 'Nota automática.';
        }
        $userId = $this->resolveIntParam($params, $contextData, 'user_id', ['created_by_user_id', 'user_id']);
        $automationKey = trim($this->renderTemplate((string) ($params['automation_key'] ?? ''), $contextData));
        $eventId = max(0, (int) ($contextData['event_id'] ?? 0));
        if ($automationKey === '' && $eventId > 0) {
            $automationKey = 'trigger_client_note:' . hash('sha256', implode('|', [
                (string) ($contextData['event'] ?? 'trigger'),
                (string) ($trigger['id'] ?? $contextData['trigger_id'] ?? 0),
                (string) $eventId,
                (string) $clientId,
            ]));
        }

        $columns = ['client_id', 'user_id', 'note', 'media_id'];
        $values = [':client_id', ':user_id', ':note', 'NULL'];
        $paramsToBind = [
            ':client_id' => $clientId,
            ':user_id' => $userId > 0 ? $userId : null,
            ':note' => $content,
        ];
        if ($automationKey !== '' && $this->columnExists('client_notes', 'automation_key')) {
            $find = $this->pdo->prepare('SELECT id FROM client_notes WHERE automation_key = :automation_key LIMIT 1');
            $find->execute([':automation_key' => mb_substr($automationKey, 0, 190, 'UTF-8')]);
            $existingId = (int) ($find->fetchColumn() ?: 0);
            if ($existingId > 0) {
                return $this->actionNoop('client_note_already_exists');
            }
            $columns[] = 'automation_key';
            $values[] = ':automation_key';
            $paramsToBind[':automation_key'] = mb_substr($automationKey, 0, 190, 'UTF-8');
        }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO client_notes (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
            $stmt->execute($paramsToBind);
        } catch (\Throwable $e) {
            if ($automationKey !== '' && $this->columnExists('client_notes', 'automation_key')) {
                return $this->actionNoop('client_note_already_exists');
            }
            throw $e;
        }
        return $this->actionApplied('client_note_created');
    }

    /** @return array{status:string,message?:string} */
    private function actionEmitEvent(array $params, array $contextData, array $trigger, array $runtime): array
    {
        $nextEvent = strtolower(trim($this->renderTemplate((string) ($params['event'] ?? ''), $contextData)));
        if ($nextEvent === '') {
            return $this->actionNoop('missing_next_event');
        }
        $currentEvent = strtolower(trim((string) ($contextData['event'] ?? '')));
        if ($nextEvent === $currentEvent) {
            return $this->actionNoop('same_event');
        }

        $depth = max(0, (int) ($runtime['depth'] ?? 0));
        $maxDepth = max(1, (int) ($runtime['max_depth'] ?? 5));
        if ($depth >= $maxDepth) {
            return $this->actionNoop('max_depth_reached');
        }

        $chain = isset($runtime['chain']) && is_array($runtime['chain']) ? $runtime['chain'] : [];
        $chainKey = $currentEvent . '->' . $nextEvent;
        if (isset($chain[$chainKey])) {
            $this->traceRun((string) ($runtime['execution_id'] ?? ''), $currentEvent, (int) ($trigger['id'] ?? 0), 'emit_event', 'skipped', 'duplicate_chain_edge', $depth, $contextData);
            return $this->actionNoop('duplicate_chain_edge');
        }
        $chain[$chainKey] = true;
        $pathEvents = isset($runtime['path_events']) && is_array($runtime['path_events']) ? $runtime['path_events'] : [];
        if ($pathEvents === []) {
            $pathEvents[$currentEvent] = true;
        }
        if (isset($pathEvents[$nextEvent])) {
            $this->traceRun((string) ($runtime['execution_id'] ?? ''), $currentEvent, (int) ($trigger['id'] ?? 0), 'emit_event', 'skipped', 'cycle_detected_runtime', $depth, $contextData);
            return $this->actionNoop('cycle_detected_runtime');
        }
        $pathEvents[$nextEvent] = true;

        $nextContext = $contextData;
        $nextContext['parent_event'] = $currentEvent;
        $nextContext['trigger_id'] = (int) ($trigger['id'] ?? 0);
        $nextContext['trigger_name'] = (string) ($trigger['name'] ?? '');

        $nextRuntime = $runtime;
        $nextRuntime['depth'] = $depth + 1;
        $nextRuntime['max_depth'] = $maxDepth;
        $nextRuntime['chain'] = $chain;
        $nextRuntime['path_events'] = $pathEvents;
        $this->evaluate($nextEvent, $nextContext, $nextRuntime);
        return $this->actionApplied('event_emitted:' . $nextEvent);
    }

    /** @return array{status:string,message?:string} */
    private function actionRefreshClientHealth(array $params, array $contextData): array
    {
        $clientId = $this->resolveIntParam($params, $contextData, 'client_id', ['client_id', 'client.id', 'task.client_id', 'note.client_id']);
        if ($clientId <= 0) {
            return $this->actionNoop('missing_client_id');
        }
        try {
            if (!class_exists(\App\Insights\HealthService::class)) {
                require_once dirname(__DIR__) . '/Insights/HealthService.php';
            }
            $service = new \App\Insights\HealthService($this->pdo);
            $service->refreshClient($clientId);
            return $this->actionApplied('client_health_refreshed');
        } catch (\Throwable) {
            return $this->actionNoop('health_refresh_skipped');
        }
    }

    /** @return array{status:string,message?:string} */
    private function actionTicketSetStatus(array $params, array $contextData): array
    {
        $ticketId = $this->resolveIntParam($params, $contextData, 'ticket_id', ['ticket_id', 'ticket.id', 'id']);
        if ($ticketId <= 0) {
            return $this->actionNoop('missing_ticket_id');
        }
        $status = strtolower(trim($this->renderTemplate((string) ($params['status'] ?? 'answered_staff'), $contextData)));
        if (!in_array($status, ['open', 'answered_customer', 'answered_staff', 'closed'], true)) {
            return $this->actionNoop('invalid_ticket_status');
        }
        $stmt = $this->pdo->prepare('UPDATE mod_tickets SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id LIMIT 1');
        $stmt->execute([':status' => $status, ':id' => $ticketId]);
        return $stmt->rowCount() > 0 ? $this->actionApplied('ticket_status_updated') : $this->actionNoop('ticket_status_unchanged');
    }

    /** @return array{status:string,message?:string} */
    private function actionProspectSetStatus(array $params, array $contextData): array
    {
        $prospectId = $this->resolveIntParam($params, $contextData, 'prospect_id', ['prospect_id', 'prospect.id']);
        if ($prospectId <= 0) {
            return $this->actionNoop('missing_prospect_id');
        }
        $status = strtolower(trim($this->renderTemplate((string) ($params['status'] ?? ''), $contextData)));
        $status = preg_replace('/[^a-z0-9_]+/', '_', $status ?? '');
        $status = trim((string) $status, '_');
        if ($status === '') {
            return $this->actionNoop('invalid_prospect_status');
        }
        $stmt = $this->pdo->prepare("UPDATE prospects SET status = :status WHERE id = :id AND status <> 'convertido' LIMIT 1");
        $stmt->execute([':status' => $status, ':id' => $prospectId]);
        return $stmt->rowCount() > 0 ? $this->actionApplied('prospect_status_updated') : $this->actionNoop('prospect_status_unchanged');
    }

    /** @return array{status:string,message?:string} */
    private function actionEmailSendSmtp(array $params, array $contextData): array
    {
        if (!function_exists('smtp_mailer_transactional_send')) {
            require_once dirname(__DIR__) . '/Mail/smtp_mailer.php';
        }
        if (!function_exists('system_mail_render')) {
            require_once dirname(__DIR__) . '/Mail/system_mail_template.php';
        }
        if (!function_exists('smtp_mailer_transactional_send')) {
            return $this->actionNoop('smtp_mailer_unavailable');
        }

        $to = trim($this->renderTemplate((string) ($params['to'] ?? ''), $contextData));
        $subject = trim($this->renderTemplate((string) ($params['subject'] ?? ''), $contextData));
        $body = trim($this->renderTemplate((string) ($params['body'] ?? ''), $contextData));
        if ($to === '' || $subject === '' || $body === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->actionNoop('invalid_email_payload');
        }
        $html = system_mail_render($this->pdo, [
            'eyebrow' => 'Automatización',
            'title' => $subject,
            'lead' => 'Se ha ejecutado una automatización del CRM.',
            'accent' => '#475569',
            'accent_soft' => '#f8fafc',
            'sections' => [[
                'title' => 'Contenido',
                'content_html' => '<div style="white-space:pre-wrap;">' . system_mail_escape($body) . '</div>',
            ]],
        ]);
        smtp_mailer_transactional_send($this->pdo, $to, $subject, $body, $html, null);
        return $this->actionApplied('smtp_email_sent');
    }

    /** @return array{status:string,message?:string} */
    private function actionRunEscalation(array $params, array $contextData, array $trigger, array $runtime): array
    {
        $steps = $this->normalizeEscalationSteps($params['steps'] ?? []);
        if ($steps === []) {
            return $this->actionNoop('missing_escalation_steps');
        }

        $this->ensureCoreHelpersLoaded();
        $executionId = trim((string) ($runtime['execution_id'] ?? ''));
        if ($executionId === '') {
            $executionId = bin2hex(random_bytes(8));
            $runtime['execution_id'] = $executionId;
        }
        $depth = max(0, (int) ($runtime['depth'] ?? 0));
        $triggerId = (int) ($trigger['id'] ?? 0);
        $triggerUpdatedAt = trim((string) ($trigger['updated_at'] ?? ''));
        $eventName = strtolower(trim((string) ($contextData['event'] ?? ($trigger['event'] ?? 'trigger'))));

        $executed = 0;
        $scheduled = 0;
        foreach ($steps as $index => $step) {
            $stepAction = (string) ($step['action'] ?? '');
            $stepParams = is_array($step['params'] ?? null) ? $step['params'] : [];
            $delaySeconds = max(0, (int) ($step['delay_seconds'] ?? 0));
            $messagePrefix = 'escalation_step_' . ($index + 1);

            if ($delaySeconds > 0) {
                if (!function_exists('app_queue')) {
                    $this->traceRun($executionId, $eventName, $triggerId, $stepAction, 'failed', 'app_queue_unavailable', $depth, $contextData);
                    continue;
                }
                app_queue()->dispatch(\App\Jobs\TriggerEscalationStepJob::class, [
                    'trigger_id' => $triggerId,
                    'trigger_updated_at' => $triggerUpdatedAt,
                    'scheduled_action' => $stepAction,
                    'scheduled_params' => $stepParams,
                    'context_data' => $contextData,
                    'runtime' => $runtime + ['depth' => $depth],
                ], $delaySeconds, 'default', 3, $this->buildActionIdempotencyKey(
                    'escalation:' . $triggerId . ':' . $index . ':' . $stepAction,
                    $contextData,
                    0,
                    json_encode($stepParams, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''
                ));
                $scheduled++;
                $this->traceRun($executionId, $eventName, $triggerId, $stepAction, 'scheduled', $messagePrefix . '_delay=' . $delaySeconds, $depth, $contextData);
                continue;
            }

            $stepResult = $this->executeAction($stepAction, $stepParams, $contextData, $trigger, $runtime);
            $executed++;
            $this->traceRun(
                $executionId,
                $eventName,
                $triggerId,
                $stepAction,
                (string) ($stepResult['status'] ?? 'executed'),
                isset($stepResult['message']) ? (string) $stepResult['message'] : $messagePrefix,
                $depth,
                $contextData
            );
        }

        return $this->actionApplied('escalation_executed=' . $executed . ';scheduled=' . $scheduled);
    }

    /** @return array{status:string,message?:string} */
    private function actionApplied(?string $message = null): array
    {
        return $message !== null && $message !== ''
            ? ['status' => 'executed', 'message' => $message]
            : ['status' => 'executed'];
    }

    /** @return array{status:string,message?:string} */
    private function actionNoop(string $message): array
    {
        return ['status' => 'no_op', 'message' => $message];
    }

    private function buildActionIdempotencyKey(string $scope, array $contextData, int $userId = 0, string $variant = ''): string
    {
        $event = strtolower(trim((string) ($contextData['event'] ?? 'trigger')));
        $eventId = max(0, (int) ($contextData['event_id'] ?? 0));
        $messageId = max(0, (int) ($contextData['ticket_message_id'] ?? $contextData['message_id'] ?? 0));
        $entity = $this->buildEntityFingerprint($contextData);
        $attentionKey = trim((string) ($contextData['attention_key'] ?? ''));
        $eventIdentity = $attentionKey !== '' ? 'attention:' . $attentionKey : 'event:' . $eventId;
        return 'trigger:' . hash('sha256', implode('|', [$scope, $event, $eventIdentity, $messageId, $entity, $userId, $variant]));
    }

    private function decodeJsonObject(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<int, array{action:string, params:array<string,mixed>, delay_seconds:int}> */
    private function normalizeEscalationSteps(mixed $rawSteps): array
    {
        if (!is_array($rawSteps)) {
            return [];
        }

        $steps = [];
        foreach ($rawSteps as $rawStep) {
            if (!is_array($rawStep)) {
                continue;
            }
            $action = strtolower(trim((string) ($rawStep['action'] ?? '')));
            if ($action === '' || $action === 'run_escalation') {
                continue;
            }
            $params = isset($rawStep['params']) && is_array($rawStep['params']) ? $rawStep['params'] : [];
            $delaySeconds = max(
                0,
                (int) ($rawStep['delay_seconds'] ?? 0),
                max(0, (int) ($rawStep['delay_minutes'] ?? 0)) * 60
            );
            $steps[] = [
                'action' => $action,
                'params' => $params,
                'delay_seconds' => $delaySeconds,
            ];
        }

        return $steps;
    }

    private function refreshScheduledContext(array $contextData, array $params): array
    {
        $refreshEntity = strtolower(trim((string) ($params['_refresh_entity'] ?? $params['refresh_entity'] ?? '')));
        $event = strtolower(trim((string) ($contextData['event'] ?? '')));
        if ($refreshEntity === '' && str_starts_with($event, 'task.')) {
            $refreshEntity = 'task';
        }

        if ($refreshEntity === 'task') {
            $taskId = max(0, (int) ($contextData['task_id'] ?? $contextData['task']['id'] ?? 0));
            if ($taskId <= 0) {
                return $contextData;
            }
            $taskContext = $this->fetchTaskContext($taskId);
            if ($taskContext === null) {
                return ['task_missing' => true] + $contextData;
            }
            return $taskContext + $contextData;
        }

        if ($refreshEntity !== 'ticket') {
            return $contextData;
        }

        $ticketId = max(0, (int) ($contextData['ticket_id'] ?? $contextData['ticket']['id'] ?? 0));
        if ($ticketId <= 0) {
            return $contextData;
        }

        $ticketContext = $this->fetchTicketContext($ticketId);
        if ($ticketContext === null) {
            return $contextData;
        }

        return $ticketContext + $contextData;
    }

    private function scheduledStepShouldRun(array $params, array $contextData): bool
    {
        $allowTerminalTask = filter_var(
            $params['_allow_terminal_task'] ?? $params['allow_terminal_task'] ?? false,
            FILTER_VALIDATE_BOOL
        );
        if (!$allowTerminalTask && ($contextData['task_missing'] ?? false) === true) {
            return false;
        }
        $currentTaskStatus = strtolower(trim((string) ($contextData['task_status'] ?? $contextData['task']['status'] ?? '')));
        if ($currentTaskStatus !== '') {
            if (!$allowTerminalTask && $this->isTerminalTaskStatus($currentTaskStatus)) {
                return false;
            }
            $onlyIfTaskStatuses = $this->normalizeExpectedList($params['_only_if_task_status_in'] ?? $params['only_if_task_status_in'] ?? null);
            if ($onlyIfTaskStatuses !== [] && !in_array($currentTaskStatus, $onlyIfTaskStatuses, true)) {
                return false;
            }
            $skipIfTaskStatuses = $this->normalizeExpectedList($params['_skip_if_task_status_in'] ?? $params['skip_if_task_status_in'] ?? null);
            if ($skipIfTaskStatuses !== [] && in_array($currentTaskStatus, $skipIfTaskStatuses, true)) {
                return false;
            }
        }

        $currentTicketStatus = strtolower(trim((string) ($contextData['ticket_status'] ?? $contextData['ticket']['status'] ?? '')));
        if ($currentTicketStatus !== '') {
            $onlyIfStatuses = $this->normalizeExpectedList($params['_only_if_ticket_status_in'] ?? $params['only_if_ticket_status_in'] ?? null);
            if ($onlyIfStatuses !== [] && !in_array($currentTicketStatus, $onlyIfStatuses, true)) {
                return false;
            }

            $skipIfStatuses = $this->normalizeExpectedList($params['_skip_if_ticket_status_in'] ?? $params['skip_if_ticket_status_in'] ?? null);
            if ($skipIfStatuses !== [] && in_array($currentTicketStatus, $skipIfStatuses, true)) {
                return false;
            }
        }

        return true;
    }

    private function fetchTaskContext(int $taskId): ?array
    {
        if ($taskId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id, title, description, status, priority, start_at, due_at, prospect_id, client_id, created_by_user_id, updated_at FROM tasks WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($task)) {
            return null;
        }
        return [
            'task_id' => (int) ($task['id'] ?? 0),
            'title' => trim((string) ($task['title'] ?? '')),
            'task_status' => trim((string) ($task['status'] ?? '')),
            'status' => trim((string) ($task['status'] ?? '')),
            'priority' => trim((string) ($task['priority'] ?? '')),
            'due_at' => trim((string) ($task['due_at'] ?? '')),
            'client_id' => (int) ($task['client_id'] ?? 0),
            'prospect_id' => (int) ($task['prospect_id'] ?? 0),
            'created_by_user_id' => (int) ($task['created_by_user_id'] ?? 0),
            'task' => $task,
        ];
    }

    /** @return list<string> */
    private function normalizeExpectedList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = [$raw];
        }
        if (!is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $normalized = strtolower(trim((string) $value));
            if ($normalized === '') {
                continue;
            }
            $items[] = $normalized;
        }

        return array_values(array_unique($items));
    }

    private function fetchTicketContext(int $ticketId): ?array
    {
        if ($ticketId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                t.id,
                t.client_id,
                t.created_by_user_id,
                t.subject,
                t.status,
                t.department,
                t.priority,
                t.source,
                t.guest_name,
                t.guest_email,
                t.updated_at,
                c.name AS client_name,
                c.email AS client_email
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $ticketId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($ticket)) {
            return null;
        }

        $clientName = trim((string) ($ticket['client_name'] ?? ''));
        $guestName = trim((string) ($ticket['guest_name'] ?? ''));
        $clientEmail = trim((string) ($ticket['client_email'] ?? ''));
        $guestEmail = trim((string) ($ticket['guest_email'] ?? ''));
        $ticketStatus = trim((string) ($ticket['status'] ?? ''));
        $ticketPriority = trim((string) ($ticket['priority'] ?? ''));
        $ticketDepartment = trim((string) ($ticket['department'] ?? ''));
        $ticketSource = trim((string) ($ticket['source'] ?? ''));
        $ticketSubject = trim((string) ($ticket['subject'] ?? ''));

        return [
            'ticket_id' => (int) ($ticket['id'] ?? 0),
            'client_id' => (int) ($ticket['client_id'] ?? 0),
            'created_by_user_id' => (int) ($ticket['created_by_user_id'] ?? 0),
            'ticket_subject' => $ticketSubject,
            'ticket_status' => $ticketStatus,
            'ticket_priority' => $ticketPriority,
            'priority' => $ticketPriority,
            'ticket_department' => $ticketDepartment,
            'ticket_source' => $ticketSource,
            'ticket_client_name' => $clientName !== '' ? $clientName : ($guestName !== '' ? $guestName : 'Cliente'),
            'ticket_client_email' => $clientEmail !== '' ? $clientEmail : $guestEmail,
            'guest_name' => $guestName,
            'guest_email' => $guestEmail,
            'ticket_updated_at' => trim((string) ($ticket['updated_at'] ?? '')),
            'ticket' => [
                'id' => (int) ($ticket['id'] ?? 0),
                'subject' => $ticketSubject,
                'status' => $ticketStatus,
                'priority' => $ticketPriority,
                'department' => $ticketDepartment,
                'source' => $ticketSource,
                'client_id' => (int) ($ticket['client_id'] ?? 0),
                'created_by_user_id' => (int) ($ticket['created_by_user_id'] ?? 0),
                'client_name' => $clientName,
                'client_email' => $clientEmail,
                'guest_name' => $guestName,
                'guest_email' => $guestEmail,
                'updated_at' => trim((string) ($ticket['updated_at'] ?? '')),
            ],
        ];
    }

    private function contextValue(array $contextData, string $path): mixed
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }

        if (array_key_exists($path, $contextData)) {
            return $contextData[$path];
        }

        $parts = explode('.', $path);
        $cursor = $contextData;
        foreach ($parts as $part) {
            if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
                return null;
            }
            $cursor = $cursor[$part];
        }

        return $cursor;
    }

    private function resolveIntParam(array $params, array $contextData, string $paramKey, array $fallbackKeys): int
    {
        if (isset($params[$paramKey]) && is_scalar($params[$paramKey])) {
            $raw = (string) $params[$paramKey];
            $rendered = $this->renderTemplate($raw, $contextData);
            $candidate = $rendered !== '' ? $rendered : $raw;
            return max(0, (int) $candidate);
        }

        foreach ($fallbackKeys as $fallbackKey) {
            $value = $this->contextValue($contextData, $fallbackKey);
            if (is_scalar($value)) {
                $resolved = (int) $value;
                if ($resolved > 0) {
                    return $resolved;
                }
            }
        }

        return 0;
    }

    private function renderTemplate(string $template, array $contextData): string
    {
        $template = trim($template);
        if ($template === '') {
            return '';
        }

        return (string) preg_replace_callback('/\{([a-zA-Z0-9_.]+)\}/', function (array $m) use ($contextData): string {
            $value = $this->contextValue($contextData, (string) ($m[1] ?? ''));
            if (!is_scalar($value) && $value !== null) {
                return '';
            }
            return trim((string) $value);
        }, $template);
    }

    private function normalizeDateTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        try {
            $date = new \DateTime($raw);
            return $date->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function buildEntityFingerprint(array $contextData): string
    {
        $keys = ['task_id', 'ticket_id', 'client_id', 'prospect_id', 'event_id', 'id'];
        $parts = [];
        foreach ($keys as $k) {
            $v = $contextData[$k] ?? null;
            if (is_scalar($v) && (int) $v > 0) {
                $parts[] = $k . ':' . (int) $v;
            }
        }
        if ($parts === []) {
            return 'none';
        }
        return implode('|', $parts);
    }

    private function traceRun(string $executionId, string $event, int $triggerId, string $action, string $status, ?string $message, int $depth, array $contextData): void
    {
        if (!$this->tableExists('core_trigger_runs')) {
            return;
        }
        $safeContext = [
            'task_id' => (int) ($contextData['task_id'] ?? 0),
            'ticket_id' => (int) ($contextData['ticket_id'] ?? 0),
            'client_id' => (int) ($contextData['client_id'] ?? 0),
            'prospect_id' => (int) ($contextData['prospect_id'] ?? 0),
            'event_id' => (int) ($contextData['event_id'] ?? 0),
            'parent_event' => (string) ($contextData['parent_event'] ?? ''),
        ];
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO core_trigger_runs
                (execution_id, event_name, trigger_id, action_name, status, message, depth, context_json, created_at)
                VALUES
                (:execution_id, :event_name, :trigger_id, :action_name, :status, :message, :depth, :context_json, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                ':execution_id' => $executionId,
                ':event_name' => $event,
                ':trigger_id' => $triggerId > 0 ? $triggerId : null,
                ':action_name' => $action !== '' ? $action : null,
                ':status' => $status,
                ':message' => $message !== null ? mb_substr($message, 0, 500, 'UTF-8') : null,
                ':depth' => $depth,
                ':context_json' => json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        } catch (\Throwable) {
        }
    }

    private function tableExists(string $table): bool
    {
        $table = strtolower(trim($table));
        if ($table === '') {
            return false;
        }
        if (array_key_exists($table, self::$tableExistsCache)) {
            return self::$tableExistsCache[$table];
        }
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $stmt->execute([':name' => $table]);
                return self::$tableExistsCache[$table] = (bool) $stmt->fetchColumn();
            }
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
            $stmt->execute([':name' => $table]);
            return self::$tableExistsCache[$table] = ((int) $stmt->fetchColumn()) > 0;
        } catch (\Throwable) {
            return self::$tableExistsCache[$table] = false;
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        $cacheKey = strtolower(trim($table)) . '.' . strtolower(trim($column));
        if (array_key_exists($cacheKey, $this->columnExistsCache)) {
            return $this->columnExistsCache[$cacheKey];
        }
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $safeTable = str_replace('`', '', $table);
                $stmt = $this->pdo->query('PRAGMA table_info(`' . $safeTable . '`)');
                foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                    if (strtolower((string) ($row['name'] ?? '')) === strtolower($column)) {
                        return $this->columnExistsCache[$cacheKey] = true;
                    }
                }
                return $this->columnExistsCache[$cacheKey] = false;
            }
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*)
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                  AND table_name = :table_name
                  AND column_name = :column_name
            ');
            $stmt->execute([':table_name' => $table, ':column_name' => $column]);
            return $this->columnExistsCache[$cacheKey] = ((int) $stmt->fetchColumn()) > 0;
        } catch (\Throwable) {
            return $this->columnExistsCache[$cacheKey] = false;
        }
    }
}
