<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/tareas.php - Gestión de tareas (lista + kanban + etiquetas + asignaciones)

/** @var PDO $pdo */
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../actions/tareas/_task_utils.php';

if (!function_exists('tareas_view_table_exists')) {
    function tareas_view_table_exists(PDO $pdo, string $table): bool
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
        $stmt->execute([':name' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}

if (!function_exists('tareas_view_column_exists')) {
    function tareas_view_column_exists(PDO $pdo, string $table, string $column): bool
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->query("PRAGMA table_info(" . $table . ")");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                if ((string) ($row['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name");
        $stmt->execute([
            ':table_name' => $table,
            ':column_name' => $column,
        ]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}

if (!function_exists('tareas_view_load_entity_options')) {
    function tareas_view_load_entity_options(PDO $pdo, string $table, int $limit = 800): array
    {
        $safeTable = $table === 'clients' ? 'clients' : 'prospects';
        $columns = ['id', 'name', 'email'];
        if (tareas_view_column_exists($pdo, $safeTable, 'phone')) {
            $columns[] = 'phone';
        } else {
            $columns[] = 'NULL AS phone';
        }
        $stmt = $pdo->query('SELECT ' . implode(', ', $columns) . ' FROM ' . $safeTable . ' ORDER BY name ASC LIMIT ' . max(1, $limit));
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }
}

if (!function_exists('tareas_view_lookup_aliases')) {
    function tareas_view_lookup_aliases(int $id, array $row, string $label): array
    {
        $aliases = [$label, '#' . $id, (string) $id];
        foreach (['name', 'email', 'phone'] as $field) {
            $value = trim((string) ($row[$field] ?? ''));
            if ($value !== '') {
                $aliases[] = $value;
            }
        }

        $normalized = [];
        foreach ($aliases as $alias) {
            $key = mb_strtolower(trim((string) $alias), 'UTF-8');
            if ($key === '') {
                continue;
            }
            $normalized[$key] = $id;
        }
        return $normalized;
    }
}

if (!function_exists('tareas_view_fetch_basic_tasks')) {
    function tareas_view_fetch_basic_tasks(PDO $pdo, int $limit = 100): array
    {
        $safeLimit = max(1, $limit);
        $hasProspects = tareas_view_table_exists($pdo, 'prospects');
        $hasClients = tareas_view_table_exists($pdo, 'clients');
        $hasTaskKind = tareas_view_column_exists($pdo, 'tasks', 'task_kind');
        $hasStartAt = tareas_view_column_exists($pdo, 'tasks', 'start_at');
        $hasDueAt = tareas_view_column_exists($pdo, 'tasks', 'due_at');
        $hasReminderPolicy = tareas_view_column_exists($pdo, 'tasks', 'reminder_policy');
        $hasReminderWindows = tareas_view_column_exists($pdo, 'tasks', 'reminder_windows');
        $hasReminderTargets = tareas_view_column_exists($pdo, 'tasks', 'reminder_targets');
        $hasProspectId = tareas_view_column_exists($pdo, 'tasks', 'prospect_id');
        $hasClientId = tareas_view_column_exists($pdo, 'tasks', 'client_id');
        $hasRelatedProspectName = tareas_view_column_exists($pdo, 'tasks', 'related_prospect_name');
        $hasRelatedClientName = tareas_view_column_exists($pdo, 'tasks', 'related_client_name');
        $hasMediaId = tareas_view_column_exists($pdo, 'tasks', 'media_id');
        $hasCategoryId = tareas_view_column_exists($pdo, 'tasks', 'category_id');
        $hasStepId = tareas_view_column_exists($pdo, 'tasks', 'step_id');
        $hasCreatedBy = tareas_view_column_exists($pdo, 'tasks', 'created_by_user_id');
        $hasUpdatedAt = tareas_view_column_exists($pdo, 'tasks', 'updated_at');
        $hasUsers = tareas_view_table_exists($pdo, 'users');
        $canJoinCreator = $hasCreatedBy
            && $hasUsers
            && tareas_view_column_exists($pdo, 'users', 'name');
        $hasCreatorEmail = $canJoinCreator && tareas_view_column_exists($pdo, 'users', 'email');
        $hasCreatorAvatarStyle = $canJoinCreator && tareas_view_column_exists($pdo, 'users', 'avatar_style');
        $hasCreatorAvatarSeed = $canJoinCreator && tareas_view_column_exists($pdo, 'users', 'avatar_seed');

        $prospectNameSelect = $hasProspects ? 'p.name AS prospect_name' : 'NULL AS prospect_name';
        $prospectClientSelect = $hasProspects && tareas_view_column_exists($pdo, 'prospects', 'client_id') ? 'p.client_id AS prospect_client_id' : 'NULL AS prospect_client_id';
        $clientNameSelect = $hasClients ? 'c.name AS client_name' : 'NULL AS client_name';
        $prospectJoin = $hasProspects && $hasProspectId ? 'LEFT JOIN prospects p ON p.id = t.prospect_id' : '';
        $clientJoin = $hasClients && $hasClientId ? 'LEFT JOIN clients c ON c.id = t.client_id' : '';
        $creatorJoin = $canJoinCreator ? 'LEFT JOIN users creator_user ON creator_user.id = t.created_by_user_id' : '';
        $updatedAtOrder = $hasUpdatedAt ? 'COALESCE(t.updated_at, t.created_at)' : 't.created_at';

        $sql = "
            SELECT
                t.id,
                t.title,
                " . ($hasTaskKind ? 't.task_kind' : "'standard' AS task_kind") . ",
                COALESCE(t.description, '') AS description,
                CASE
                    WHEN t.status = 'pendiente' THEN 'por_hacer'
                    WHEN t.status = 'completada' THEN 'realizada'
                    ELSE COALESCE(NULLIF(TRIM(t.status), ''), 'por_hacer')
                END AS status,
                COALESCE(NULLIF(TRIM(t.priority), ''), 'media') AS priority,
                " . ($hasStartAt ? 't.start_at' : 'NULL AS start_at') . ",
                " . ($hasDueAt ? 't.due_at' : 'NULL AS due_at') . ",
                " . ($hasReminderPolicy ? 't.reminder_policy' : "'inherit' AS reminder_policy") . ",
                " . ($hasReminderWindows ? 't.reminder_windows' : 'NULL AS reminder_windows') . ",
                " . ($hasReminderTargets ? 't.reminder_targets' : 'NULL AS reminder_targets') . ",
                " . ($hasProspectId ? 't.prospect_id' : 'NULL AS prospect_id') . ",
                " . ($hasClientId ? 't.client_id' : 'NULL AS client_id') . ",
                " . ($hasRelatedProspectName ? 't.related_prospect_name' : 'NULL AS related_prospect_name') . ",
                " . ($hasRelatedClientName ? 't.related_client_name' : 'NULL AS related_client_name') . ",
                " . ($hasMediaId ? 't.media_id' : 'NULL AS media_id') . ",
                " . ($hasCategoryId ? 't.category_id' : 'NULL AS category_id') . ",
                " . ($hasStepId ? 't.step_id' : 'NULL AS step_id') . ",
                " . ($hasCreatedBy ? 't.created_by_user_id' : 'NULL AS created_by_user_id') . ",
                {$prospectNameSelect},
                {$prospectClientSelect},
                {$clientNameSelect},
                " . ($canJoinCreator ? 'creator_user.name AS creator_name' : 'NULL AS creator_name') . ",
                " . ($hasCreatorEmail ? 'creator_user.email AS creator_email' : 'NULL AS creator_email') . ",
                " . ($hasCreatorAvatarStyle ? 'creator_user.avatar_style AS creator_avatar_style' : 'NULL AS creator_avatar_style') . ",
                " . ($hasCreatorAvatarSeed ? 'creator_user.avatar_seed AS creator_avatar_seed' : 'NULL AS creator_avatar_seed') . ",
                NULL AS category_name,
                t.created_at,
                " . ($hasUpdatedAt ? 't.updated_at' : 'NULL AS updated_at') . "
            FROM tasks t
            {$prospectJoin}
            {$clientJoin}
            {$creatorJoin}
            ORDER BY {$updatedAtOrder} DESC, t.id DESC
            LIMIT {$safeLimit}
        ";

        $stmt = $pdo->query($sql);
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }
}

if (!function_exists('tareas_view_fetch_minimal_tasks')) {
    function tareas_view_fetch_minimal_tasks(PDO $pdo, int $limit = 100): array
    {
        $safeLimit = max(1, $limit);
        $columns = [];
        $columns[] = 'id';
        $columns[] = 'title';
        $columns[] = "COALESCE(NULLIF(TRIM(description), ''), '') AS description";
        $columns[] = "CASE
                WHEN status = 'pendiente' THEN 'por_hacer'
                WHEN status = 'completada' THEN 'realizada'
                ELSE COALESCE(NULLIF(TRIM(status), ''), 'por_hacer')
            END AS status";
        $columns[] = "COALESCE(NULLIF(TRIM(priority), ''), 'media') AS priority";
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'task_kind') ? 'task_kind' : "'standard' AS task_kind";
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'start_at') ? 'start_at' : 'NULL AS start_at';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'due_at') ? 'due_at' : 'NULL AS due_at';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'reminder_policy') ? 'reminder_policy' : "'inherit' AS reminder_policy";
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'reminder_windows') ? 'reminder_windows' : 'NULL AS reminder_windows';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'reminder_targets') ? 'reminder_targets' : 'NULL AS reminder_targets';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'prospect_id') ? 'prospect_id' : 'NULL AS prospect_id';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'client_id') ? 'client_id' : 'NULL AS client_id';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'related_prospect_name') ? 'related_prospect_name' : 'NULL AS related_prospect_name';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'related_client_name') ? 'related_client_name' : 'NULL AS related_client_name';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'media_id') ? 'media_id' : 'NULL AS media_id';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'category_id') ? 'category_id' : 'NULL AS category_id';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'step_id') ? 'step_id' : 'NULL AS step_id';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'created_by_user_id') ? 'created_by_user_id' : 'NULL AS created_by_user_id';
        $columns[] = 'NULL AS prospect_name';
        $columns[] = 'NULL AS prospect_client_id';
        $columns[] = 'NULL AS client_name';
        $columns[] = 'NULL AS creator_name';
        $columns[] = 'NULL AS creator_email';
        $columns[] = 'NULL AS creator_avatar_style';
        $columns[] = 'NULL AS creator_avatar_seed';
        $columns[] = 'NULL AS category_name';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'created_at') ? 'created_at' : 'CURRENT_TIMESTAMP AS created_at';
        $columns[] = tareas_view_column_exists($pdo, 'tasks', 'updated_at') ? 'updated_at' : 'NULL AS updated_at';

        $orderBy = tareas_view_column_exists($pdo, 'tasks', 'updated_at')
            ? 'COALESCE(updated_at, created_at) DESC, id DESC'
            : (tareas_view_column_exists($pdo, 'tasks', 'created_at') ? 'created_at DESC, id DESC' : 'id DESC');

        $sql = 'SELECT ' . implode(",\n                ", $columns) . "\n            FROM tasks\n            ORDER BY {$orderBy}\n            LIMIT {$safeLimit}";
        $stmt = $pdo->query($sql);
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }
}

if (!function_exists('tareas_view_fetch_task_by_id')) {
    function tareas_view_fetch_task_by_id(PDO $pdo, int $taskId): ?array
    {
        if ($taskId <= 0) {
            return null;
        }

        $rows = tareas_view_fetch_basic_tasks($pdo, 500);
        foreach ($rows as $row) {
            if ((int) ($row['id'] ?? 0) === $taskId) {
                return $row;
            }
        }

        return null;
    }
}

if (!function_exists('tareas_view_save_filters_state')) {
    function tareas_view_save_filters_state(PDO $pdo, int $userId, array $state): void
    {
        if ($userId <= 0) {
            return;
        }
        $settingValue = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($settingValue === false) {
            return;
        }
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = 'INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at) VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(user_id, setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = CURRENT_TIMESTAMP';
        } else {
            $sql = 'INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at) VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP';
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':setting_key' => 'tasks_view_filters_v1',
            ':setting_value' => $settingValue,
        ]);
    }
}

$defaultStatusMeta = [
    'por_hacer' => [
        'label' => 'Por Hacer',
        'chip' => ui_badge_state_classes('tarea', 'por_hacer', 'soft', 'sm'),
        'column' => 'border-transparent bg-indigo-500/5',
        'header' => 'bg-indigo-500 text-white',
        'count' => 'bg-white/20 text-white',
    ],
    'en_progreso' => [
        'label' => 'En Progreso',
        'chip' => ui_badge_state_classes('tarea', 'en_progreso', 'soft', 'sm'),
        'column' => 'border-transparent bg-fuchsia-500/5',
        'header' => 'bg-fuchsia-500 text-white',
        'count' => 'bg-white/20 text-white',
    ],
    'review' => [
        'label' => 'Review',
        'chip' => ui_badge_state_classes('tarea', 'review', 'soft', 'sm'),
        'column' => 'border-transparent bg-amber-500/5',
        'header' => 'bg-amber-400 text-amber-950',
        'count' => 'bg-amber-950/10 text-amber-950',
    ],
    'realizada' => [
        'label' => 'Realizada',
        'chip' => ui_badge_state_classes('tarea', 'realizada', 'soft', 'sm'),
        'column' => 'border-transparent bg-emerald-500/5',
        'header' => 'bg-emerald-500 text-white',
        'count' => 'bg-white/20 text-white',
    ],
];
$statusMeta = $defaultStatusMeta;
$action_ok = null;
$action_error = null;
if (isset($task_action_result) && is_array($task_action_result)) {
    $action_ok = $task_action_result['ok'] ?? false;
    $action_error = $task_action_result['error'] ?? null;
}

$modoParam = strtolower(trim((string) ($_GET['modo'] ?? 'lista')));
$openModalFromRoute = false;
if ($modoParam === 'formulario') {
    $modoParam = 'lista';
    $openModalFromRoute = true;
}
$openCreateParam = ((string) ($_GET['open_create'] ?? '0')) === '1';
if ($openCreateParam) {
    $openModalFromRoute = true;
}
$modo = in_array($modoParam, ['lista', 'kanban', 'plan'], true) ? $modoParam : 'lista';
$openTaskIdFromRoute = (int) ($_GET['task_id'] ?? 0);
$taskRouteWantsBaseView = $openTaskIdFromRoute > 0 || $openModalFromRoute || $openCreateParam;
$currentTaskUserId = (int) ($_SESSION['user_id'] ?? 0);
$canViewTaskClientHoverCards = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'clientes.ver', $current_group_id);
$canViewTaskProspectHoverCards = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'prospectos.ver', $current_group_id);
$canViewTaskUserHoverCards = isset($gestor_modulos, $current_group_id)
    && (
        $gestor_modulos->tienePermiso('crm_core', 'configuracion_usuarios.ver', $current_group_id)
        || $gestor_modulos->tienePermiso('crm_core', 'usuarios.ver', $current_group_id)
    );

$hasTaskCategories = tareas_view_table_exists($pdo, 'task_categories');
$hasTaskSteps = tareas_view_table_exists($pdo, 'task_steps');
$hasTaskCategoryId = tareas_view_column_exists($pdo, 'tasks', 'category_id');
$hasTaskStepId = tareas_view_column_exists($pdo, 'tasks', 'step_id');
$canConfigureFlow = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'tareas.configurar_flujo', $current_group_id);
$canExportTasks = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'tareas.exportar', $current_group_id);
$canImportTasks = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'tareas.importar', $current_group_id);
$canBulkUpdateTasks = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'tareas.editar', $current_group_id);
$tasksTableColumnCount = $canBulkUpdateTasks ? 10 : 9;

$savedTaskViewSetting = [];
if ($currentTaskUserId > 0) {
    try {
        $savedStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $savedStmt->execute([
            ':user_id' => $currentTaskUserId,
            ':setting_key' => 'tasks_view_filters_v1',
        ]);
        $savedRaw = (string) ($savedStmt->fetchColumn() ?: '');
        if ($savedRaw !== '') {
            $savedDecoded = json_decode($savedRaw, true);
            if (is_array($savedDecoded)) {
                $savedTaskViewSetting = $savedDecoded;
            }
        }
    } catch (Throwable $e) {
        $savedTaskViewSetting = [];
    }
}

$tasksGridViewDefaults = [
    'sort' => 'id_desc',
    'columns' => [
        'id' => true,
        'titulo' => true,
        'inicio' => true,
        'limite' => true,
        'proceso' => true,
        'relacion' => true,
        'asignado' => true,
        'estado' => true,
        'acciones' => true,
    ],
];
$tasksGridView = $tasksGridViewDefaults;
if ($currentTaskUserId > 0) {
    try {
        $gridStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $gridStmt->execute([
            ':user_id' => $currentTaskUserId,
            ':setting_key' => 'tasks_grid_view_v1',
        ]);
        $gridRaw = (string) ($gridStmt->fetchColumn() ?: '');
        if ($gridRaw !== '') {
            $decoded = json_decode($gridRaw, true);
            if (is_array($decoded)) {
                $sort = strtolower(trim((string) ($decoded['sort'] ?? '')));
                if (in_array($sort, ['id_desc', 'due_asc', 'priority_desc', 'status_asc'], true)) {
                    $tasksGridView['sort'] = $sort;
                }
                $cols = isset($decoded['columns']) && is_array($decoded['columns']) ? $decoded['columns'] : [];
                foreach (array_keys($tasksGridViewDefaults['columns']) as $colKey) {
                    if (array_key_exists($colKey, $cols)) {
                        $tasksGridView['columns'][$colKey] = (bool) $cols[$colKey];
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $tasksGridView = $tasksGridViewDefaults;
    }
}

$search = trim((string) ($_GET['search'] ?? ($savedTaskViewSetting['search'] ?? '')));
$taskSortOptions = [
    'id_desc' => 'ID desc',
    'due_asc' => 'Límite asc',
    'priority_desc' => 'Prioridad',
    'status_asc' => 'Estado',
];
$taskSort = strtolower(trim((string) ($_GET['sort'] ?? ($tasksGridView['sort'] ?? 'id_desc'))));
if (!array_key_exists($taskSort, $taskSortOptions)) {
    $taskSort = 'id_desc';
}
$listPerPage = (int) ($_GET['per_page'] ?? 100);
if (!in_array($listPerPage, [50, 100, 200], true)) {
    $listPerPage = 100;
}

$resetTaskView = ((string) ($_GET['reset_view'] ?? '')) === '1';
if ($resetTaskView && $currentTaskUserId > 0) {
    try {
        $resetStmt = $pdo->prepare('
            DELETE FROM user_settings
            WHERE user_id = :user_id
              AND (setting_key = :filters_key OR setting_key = :grid_key)
        ');
        $resetStmt->execute([
            ':user_id' => $currentTaskUserId,
            ':filters_key' => 'tasks_view_filters_v1',
            ':grid_key' => 'tasks_grid_view_v1',
        ]);
        $savedTaskViewSetting = [];
    } catch (Throwable $e) {
    }
}
if ($resetTaskView) {
    $savedTaskViewSetting = [];
    $search = '';
}
$listCursor = trim((string) ($_GET['cursor'] ?? ''));
$listCursorDir = strtolower(trim((string) ($_GET['cursor_dir'] ?? 'next')));
if (!in_array($listCursorDir, ['next', 'prev'], true)) {
    $listCursorDir = 'next';
}
$listCursorMode = ($modo === 'lista' && $listCursor !== '');
$listCursorCreatedAt = '';
$listCursorId = 0;
$listCursorStatus = 0;
if ($listCursorMode) {
    $decodedCursor = base64_decode(strtr($listCursor, '-_', '+/'), true);
    if (!is_string($decodedCursor) || strpos($decodedCursor, '|') === false) {
        $listCursorMode = false;
    } else {
        $parts = explode('|', $decodedCursor, 3);
        if (count($parts) === 3) {
            $listCursorStatus = (int) $parts[0];
            $listCursorCreatedAt = $parts[1];
            $listCursorIdRaw = $parts[2];
        } else {
            $listCursorStatus = 0;
            $listCursorCreatedAt = $parts[0];
            $listCursorIdRaw = $parts[1] ?? '0';
        }
        $listCursorId = (int) $listCursorIdRaw;
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $listCursorCreatedAt) || $listCursorId <= 0) {
            $listCursorMode = false;
        }
    }
}
$statusFilterRaw = strtolower(trim((string) ($_GET['status'] ?? ($savedTaskViewSetting['status'] ?? ''))));
$statusFilter = $statusFilterRaw;
if ($statusFilter === 'pendiente') {
    $statusFilter = 'por_hacer';
} elseif ($statusFilter === 'completada') {
    $statusFilter = 'realizada';
}
if (!in_array($statusFilter, array_merge([''], array_keys($statusMeta)), true)) {
    $statusFilter = '';
}

$startDateFilter = trim((string) ($_GET['start_date'] ?? ($savedTaskViewSetting['start_date'] ?? '')));
if ($startDateFilter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDateFilter)) {
    $startDateFilter = '';
}

$dueDateFilter = trim((string) ($_GET['due_date'] ?? ($savedTaskViewSetting['due_date'] ?? '')));
if ($dueDateFilter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDateFilter)) {
    $dueDateFilter = '';
}

$dashboardPreset = strtolower(trim((string) ($_GET['dashboard_preset'] ?? '')));
if (!in_array($dashboardPreset, ['', 'overdue'], true)) {
    $dashboardPreset = '';
}

$labelFilter = (int) ($_GET['label_id'] ?? ($savedTaskViewSetting['label_id'] ?? 0));
$assigneeFilter = (int) ($_GET['assignee_id'] ?? ($savedTaskViewSetting['assignee_id'] ?? 0));
$categoryFilter = (int) ($_GET['category_id'] ?? ($savedTaskViewSetting['category_id'] ?? 0));
$prospectFilter = max(0, (int) ($_GET['prospect_id'] ?? 0));
$taskFilterInputKeys = ['search', 'status', 'start_date', 'due_date', 'dashboard_preset', 'label_id', 'assignee_id', 'category_id', 'prospect_id', 'cursor', 'cursor_dir'];
$hasExplicitTaskFilterInput = false;
foreach ($taskFilterInputKeys as $taskFilterInputKey) {
    if (array_key_exists($taskFilterInputKey, $_GET)) {
        $hasExplicitTaskFilterInput = true;
        break;
    }
}
$hasMeaningfulTaskFilterInput = false;
if (
    $search !== ''
    || $statusFilter !== ''
    || $startDateFilter !== ''
    || $dueDateFilter !== ''
    || $dashboardPreset !== ''
    || $labelFilter > 0
    || $assigneeFilter > 0
    || $categoryFilter > 0
    || $prospectFilter > 0
    || $listCursor !== ''
) {
    $hasMeaningfulTaskFilterInput = true;
}
if (!$hasExplicitTaskFilterInput) {
    // Entrar al módulo sin query explícita debe abrir siempre la vista base,
    // no rehidratar filtros ocultos desde user_settings.
    $savedTaskViewSetting = [];
    $search = '';
    $statusFilter = '';
    $startDateFilter = '';
    $dueDateFilter = '';
    $dashboardPreset = '';
    $labelFilter = 0;
    $assigneeFilter = 0;
    $categoryFilter = 0;
    $listCursor = '';
    $listCursorMode = false;
    $listCursorDir = 'next';
    $listCursorCreatedAt = '';
    $listCursorId = 0;
    $listCursorStatus = 0;
}

$taskCategories = [];
$taskSteps = [];
if ($hasTaskCategories) {
    $catStmt = $pdo->query('SELECT id, name, sort_order, is_active FROM task_categories ORDER BY is_active DESC, sort_order ASC, name ASC');
    $taskCategories = $catStmt ? $catStmt->fetchAll(PDO::FETCH_ASSOC) : [];
}
if ($hasTaskSteps) {
    $stepStmt = $pdo->query('SELECT id, slug, name, sort_order, is_active FROM task_steps ORDER BY is_active DESC, sort_order ASC, id ASC');
    $taskSteps = $stepStmt ? $stepStmt->fetchAll(PDO::FETCH_ASSOC) : [];
}
if ($taskSteps !== []) {
    $statusMeta = [];
    // El color de la COLUMNA del kanban sigue rotando (es cromo de tablero, no
    // insignia). El chip de estado, en cambio, sale de la escala semantica por
    // slug: un paso a medida que no coincide con ninguno cae a neutro, que es
    // una respuesta legitima y no un hueco por rellenar.
    $stepPalette = [
        ['column' => 'border-transparent bg-indigo-500/5', 'header' => 'bg-indigo-500 text-white', 'count' => 'bg-white/20 text-white'],
        ['column' => 'border-transparent bg-fuchsia-500/5', 'header' => 'bg-fuchsia-500 text-white', 'count' => 'bg-white/20 text-white'],
        ['column' => 'border-transparent bg-amber-500/5', 'header' => 'bg-amber-400 text-amber-950', 'count' => 'bg-amber-950/10 text-amber-950'],
        ['column' => 'border-transparent bg-emerald-500/5', 'header' => 'bg-emerald-500 text-white', 'count' => 'bg-white/20 text-white'],
        ['column' => 'border-transparent bg-blue-500/5', 'header' => 'bg-blue-500 text-white', 'count' => 'bg-white/20 text-white'],
    ];
    $activeCount = 0;
    foreach ($taskSteps as $idx => $step) {
        if ((int) ($step['is_active'] ?? 0) !== 1) {
            continue;
        }
        $slug = trim((string) ($step['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }
        $palette = $stepPalette[$activeCount % count($stepPalette)];
        $statusMeta[$slug] = [
            'label' => (string) ($step['name'] ?? $slug),
            'chip' => ui_badge_state_classes('tarea', $slug, 'soft', 'sm'),
            'column' => $palette['column'],
            'header' => $palette['header'],
            'count' => $palette['count'],
        ];
        $activeCount++;
    }
    if ($statusMeta === []) {
        $statusMeta = $defaultStatusMeta;
    }
}
if ($categoryFilter > 0 && $hasTaskCategories) {
    $categoryExists = false;
    foreach ($taskCategories as $categoryRow) {
        if ((int) ($categoryRow['id'] ?? 0) === $categoryFilter) {
            $categoryExists = true;
            break;
        }
    }
    if (!$categoryExists) {
        $categoryFilter = 0;
    }
}

if ($currentTaskUserId > 0) {
    try {
        tareas_view_save_filters_state($pdo, $currentTaskUserId, [
            'modo' => $modo,
            'search' => $search,
            'status' => $statusFilter,
            'start_date' => $startDateFilter,
            'due_date' => $dueDateFilter,
            'label_id' => $labelFilter,
            'assignee_id' => $assigneeFilter,
            'category_id' => $categoryFilter,
        ]);
    } catch (Throwable $e) {
    }
}

$filtersQuery = http_build_query([
    'view' => 'tareas',
    'modo' => $modo,
    'search' => $search,
    'status' => $statusFilter,
    'start_date' => $startDateFilter,
    'due_date' => $dueDateFilter,
    'label_id' => $labelFilter > 0 ? $labelFilter : '',
    'assignee_id' => $assigneeFilter > 0 ? $assigneeFilter : '',
    'category_id' => $categoryFilter > 0 ? $categoryFilter : '',
    'prospect_id' => $prospectFilter > 0 ? $prospectFilter : '',
]);
$labelsModalOpen = ((string) ($_GET['labels_modal'] ?? '')) === '1';
$labelManagerQuery = http_build_query([
    'view' => 'tareas',
    'modo' => $modo,
    'search' => $search,
    'status' => $statusFilter,
    'start_date' => $startDateFilter,
    'due_date' => $dueDateFilter,
    'label_id' => $labelFilter > 0 ? $labelFilter : '',
    'assignee_id' => $assigneeFilter > 0 ? $assigneeFilter : '',
    'category_id' => $categoryFilter > 0 ? $categoryFilter : '',
    'prospect_id' => $prospectFilter > 0 ? $prospectFilter : '',
    'labels_modal' => '1',
]);

$tasks = [];
$taskIds = [];
$tasksByStatus = [
];
foreach (array_keys($statusMeta) as $dynamicStatusKey) {
    $tasksByStatus[$dynamicStatusKey] = [];
}
$allLabels = [];
$allUsers = [];
$allGroups = [];
$taskGroupMemberIds = [];
$labelsByTask = [];
$assigneesByTask = [];
$groupsByTask = [];
$subtaskStatsByTask = [];
$threadMessageCountsByTask = [];
$taskProspectOptions = [];
$taskClientOptions = [];

$hasTaskLabelsCatalog = tareas_view_table_exists($pdo, 'task_labels');
$hasTaskLabelAssignments = tareas_view_table_exists($pdo, 'task_label_assignments');
$hasTaskLabels = $hasTaskLabelsCatalog;
$hasTaskAssignments = tareas_view_table_exists($pdo, 'task_assignments');
$hasTaskThreadMessages = tareas_view_table_exists($pdo, 'task_thread_messages');
$hasTaskGroupAssignments = tareas_view_table_exists($pdo, 'task_group_assignments');
$hasClientStaffAssignments = tareas_view_table_exists($pdo, 'client_staff_assignments');
$hasTaskStartAt = tareas_view_column_exists($pdo, 'tasks', 'start_at');
$hasTaskDueAt = tareas_view_column_exists($pdo, 'tasks', 'due_at');
$hasTaskProspectId = tareas_view_column_exists($pdo, 'tasks', 'prospect_id');
$hasTaskClientId = tareas_view_column_exists($pdo, 'tasks', 'client_id');
$hasTaskMediaId = tareas_view_column_exists($pdo, 'tasks', 'media_id');
$hasTaskCreatedBy = tareas_view_column_exists($pdo, 'tasks', 'created_by_user_id');
$hasTaskKind = tareas_view_column_exists($pdo, 'tasks', 'task_kind');
$hasTaskReminderPolicy = tareas_view_column_exists($pdo, 'tasks', 'reminder_policy');
$hasTaskReminderWindows = tareas_view_column_exists($pdo, 'tasks', 'reminder_windows');
$hasTaskReminderTargets = tareas_view_column_exists($pdo, 'tasks', 'reminder_targets');
$hasTaskSubtasks = tareas_view_table_exists($pdo, 'task_subtasks');
$hasTaskRelatedProspectName = tareas_view_column_exists($pdo, 'tasks', 'related_prospect_name');
$hasTaskRelatedClientName = tareas_view_column_exists($pdo, 'tasks', 'related_client_name');
$hasUserAvatarStyle = tareas_view_column_exists($pdo, 'users', 'avatar_style');
$hasUserAvatarSeed = tareas_view_column_exists($pdo, 'users', 'avatar_seed');
$debugMode = ((string) ($_GET['debug'] ?? '')) === '1';
$hasVisibleTaskFilters = $search !== ''
    || $statusFilter !== ''
    || $startDateFilter !== ''
    || $dueDateFilter !== ''
    || $dashboardPreset !== ''
    || $labelFilter > 0
    || $assigneeFilter > 0
    || $categoryFilter > 0;
$hasVisibleTaskFilters = $hasVisibleTaskFilters || $prospectFilter > 0;
$hasActiveTaskFilters = $hasVisibleTaskFilters || $listCursor !== '';
$tareasDiag = [
    'debug_mode' => $debugMode,
    'driver' => (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
    'schema' => [
        'task_labels' => $hasTaskLabels,
        'task_label_assignments' => $hasTaskLabelAssignments,
        'task_assignments' => $hasTaskAssignments,
        'client_staff_assignments' => $hasClientStaffAssignments,
        'tasks_start_at' => $hasTaskStartAt,
        'users_avatar_style' => $hasUserAvatarStyle,
        'users_avatar_seed' => $hasUserAvatarSeed,
    ],
    'filters' => [
        'modo' => $modo,
        'search' => $search,
        'status' => $statusFilter,
        'start_date' => $startDateFilter,
        'due_date' => $dueDateFilter,
        'label_id' => $labelFilter,
        'assignee_id' => $assigneeFilter,
        'category_id' => $categoryFilter,
        'prospect_id' => $prospectFilter,
        'has_active_filters' => $hasActiveTaskFilters,
        'has_visible_filters' => $hasVisibleTaskFilters,
        'has_cursor' => $listCursor !== '',
        'has_explicit_filter_input' => $hasExplicitTaskFilterInput,
        'has_meaningful_filter_input' => $hasMeaningfulTaskFilterInput,
    ],
    'counts' => [
        'tasks' => 0,
        'task_ids' => 0,
        'labels_catalog' => 0,
        'users_catalog' => 0,
        'prospects_catalog' => 0,
        'clients_catalog' => 0,
        'raw_tasks_total' => 0,
    ],
    'errors' => [],
    'fallback' => null,
];

try {
    $shouldUseBasicBaseQuery = !$hasActiveTaskFilters && $modo === 'lista' && $taskSort === 'id_desc';
    if ($shouldUseBasicBaseQuery) {
        $tasks = tareas_view_fetch_basic_tasks($pdo, max(1, $listPerPage));
        if ($tasks === []) {
            $tasks = tareas_view_fetch_minimal_tasks($pdo, max(1, $listPerPage));
            if ($tasks !== []) {
                $tareasDiag['fallback'] = 'minimal_query_primary_base_view';
            }
        } else {
            $tareasDiag['fallback'] = 'basic_query_primary_base_view';
        }
    } else {
    $taskStartAtSelect = $hasTaskStartAt ? 't.start_at' : 'NULL AS start_at';
    $taskKindSelect = $hasTaskKind ? 't.task_kind' : "'standard' AS task_kind";
    $taskReminderPolicySelect = $hasTaskReminderPolicy ? 't.reminder_policy' : "'inherit' AS reminder_policy";
    $taskReminderWindowsSelect = $hasTaskReminderWindows ? 't.reminder_windows' : 'NULL AS reminder_windows';
    $taskReminderTargetsSelect = $hasTaskReminderTargets ? 't.reminder_targets' : 'NULL AS reminder_targets';
    $taskUserAvatarStyleSelect = $hasUserAvatarStyle ? 'u.avatar_style AS creator_avatar_style' : 'NULL AS creator_avatar_style';
    $taskUserAvatarSeedSelect = $hasUserAvatarSeed ? 'u.avatar_seed AS creator_avatar_seed' : 'NULL AS creator_avatar_seed';
    $taskCategoryNameSelect = $hasTaskCategories ? 'tc.name AS category_name' : 'NULL AS category_name';
    $taskCategoryJoin = $hasTaskCategories ? 'LEFT JOIN task_categories tc ON tc.id = t.category_id' : '';
    $taskStartDateWhere = $hasTaskStartAt ? "AND (:start_date_empty = '' OR DATE(t.start_at) = :start_date_value)" : '';
    $taskDueAtSelect = $hasTaskDueAt ? 't.due_at' : 'NULL AS due_at';
    $taskDueDateWhere = $hasTaskDueAt ? 'AND (:due_date_empty = \'\' OR DATE(t.due_at) = :due_date_value)' : '';
    $taskProspectIdSelect = $hasTaskProspectId ? 't.prospect_id' : 'NULL AS prospect_id';
    $taskClientIdSelect = $hasTaskClientId ? 't.client_id' : 'NULL AS client_id';
    $taskMediaIdSelect = $hasTaskMediaId ? 't.media_id' : 'NULL AS media_id';
    $taskCreatedBySelect = $hasTaskCreatedBy ? 't.created_by_user_id' : 'NULL AS created_by_user_id';
    $taskProspectJoin = $hasTaskProspectId ? 'LEFT JOIN prospects p ON p.id = t.prospect_id' : '';
    $taskClientJoin = $hasTaskClientId ? 'LEFT JOIN clients c ON c.id = t.client_id' : '';
    $taskUserJoin = $hasTaskCreatedBy ? 'LEFT JOIN users u ON u.id = t.created_by_user_id' : '';
    $dashboardPresetWhere = $hasTaskDueAt ? "
          AND (
                :dashboard_preset_empty = ''
                OR (
                    :dashboard_preset_value = 'overdue'
                    AND t.due_at IS NOT NULL
                    AND DATE(t.due_at) < CURRENT_DATE
                    AND (
                        CASE
                            WHEN t.status = 'pendiente' THEN 'por_hacer'
                            WHEN t.status = 'completada' THEN 'realizada'
                            ELSE COALESCE(t.status, 'por_hacer')
                        END
                    ) <> 'realizada'
                )
            )
    " : '';
    $taskLabelFilterWhere = ($hasTaskLabelsCatalog && $hasTaskLabelAssignments) ? "
          AND (:label_filter_root = 0 OR EXISTS (
                SELECT 1
                FROM task_label_assignments tla_filter
                WHERE tla_filter.task_id = t.id AND tla_filter.label_id = :label_filter_value
          ))
    " : '';
    $taskAssigneeCascadeFilter = ($hasClientStaffAssignments && ($hasTaskClientId || $hasTaskProspectId)) ? "OR EXISTS (
                    SELECT 1
                    FROM client_staff_assignments csa_filter
                    " . ($hasTaskProspectId ? 'LEFT JOIN prospects p_filter ON p_filter.id = t.prospect_id' : '') . "
                    WHERE csa_filter.user_id = :assignee_filter_staff
                      AND csa_filter.client_id = COALESCE(" . ($hasTaskClientId ? 't.client_id' : 'NULL') . ", " . ($hasTaskProspectId ? 'p_filter.client_id' : 'NULL') . ")
                )" : '';
    $taskAssigneeFilterWhere = ($hasTaskAssignments || $taskAssigneeCascadeFilter !== '') ? "
          AND (
                :assignee_filter_root = 0
                " . ($hasTaskAssignments ? "OR EXISTS (
                    SELECT 1
                    FROM task_assignments ta_filter
                    WHERE ta_filter.task_id = t.id AND ta_filter.user_id = :assignee_filter_task
                )" : '') . "
                {$taskAssigneeCascadeFilter}
          )
    " : '';
    $taskProspectFilterWhere = $hasTaskProspectId
        ? 'AND (:prospect_filter_root = 0 OR t.prospect_id = :prospect_filter_value)'
        : '';

    $taskSql = "
        SELECT
            t.id,
            t.title,
            {$taskKindSelect},
            t.description,
            CASE
                WHEN t.status = 'pendiente' THEN 'por_hacer'
                WHEN t.status = 'completada' THEN 'realizada'
                ELSE COALESCE(t.status, 'por_hacer')
            END AS status,
            t.priority,
            {$taskStartAtSelect},
            t.due_at,
            {$taskReminderPolicySelect},
            {$taskReminderWindowsSelect},
            {$taskReminderTargetsSelect},
            {$taskProspectIdSelect},
            {$taskClientIdSelect},
            " . ($hasTaskRelatedProspectName ? 't.related_prospect_name' : 'NULL AS related_prospect_name') . ",
            " . ($hasTaskRelatedClientName ? 't.related_client_name' : 'NULL AS related_client_name') . ",
            {$taskMediaIdSelect},
            " . ($hasTaskCategoryId ? 't.category_id' : 'NULL AS category_id') . ",
            " . ($hasTaskStepId ? 't.step_id' : 'NULL AS step_id') . ",
            {$taskCreatedBySelect},
            " . ($hasTaskProspectId ? 'p.name AS prospect_name' : 'NULL AS prospect_name') . ",
            " . ($hasTaskProspectId ? 'p.client_id AS prospect_client_id' : 'NULL AS prospect_client_id') . ",
            " . ($hasTaskClientId ? 'c.name AS client_name' : 'NULL AS client_name') . ",
            " . ($hasTaskCreatedBy ? 'u.name AS creator_name' : 'NULL AS creator_name') . ",
            " . ($hasTaskCreatedBy ? 'u.email AS creator_email' : 'NULL AS creator_email') . ",
            {$taskUserAvatarStyleSelect},
            {$taskUserAvatarSeedSelect},
            {$taskCategoryNameSelect}
        FROM tasks t
        {$taskProspectJoin}
        {$taskClientJoin}
        {$taskUserJoin}
        {$taskCategoryJoin}
        WHERE (
            :search = ''
            OR t.title LIKE :search_like_title
            OR COALESCE(t.description, '') LIKE :search_like_description
        )
          AND (:status_filter_empty = '' OR (
                CASE
                    WHEN t.status = 'pendiente' THEN 'por_hacer'
                    WHEN t.status = 'completada' THEN 'realizada'
                    ELSE COALESCE(t.status, 'por_hacer')
                END
            ) = :status_filter_value)
          {$taskDueDateWhere}
          {$dashboardPresetWhere}
          {$taskStartDateWhere}
          " . ($hasTaskCategoryId ? 'AND (:category_filter_root = 0 OR t.category_id = :category_filter_value)' : '') . "
          {$taskLabelFilterWhere}
          {$taskAssigneeFilterWhere}
          {$taskProspectFilterWhere}
    ";
    if ($modo === 'lista') {
        $listLimitRows = max(1, (int) ($listCursorMode ? ($listPerPage + 1) : $listPerPage));
        $statusCase = "(CASE WHEN t.status IN ('completada', 'realizada') THEN 1 ELSE 0 END)";
        if ($listCursorMode) {
            $taskSql .= $listCursorDir === 'prev'
                ? " AND ({$statusCase} < :list_cursor_status_lt OR ({$statusCase} = :list_cursor_status_eq1 AND t.created_at > :list_cursor_created_at_gt) OR ({$statusCase} = :list_cursor_status_eq2 AND t.created_at = :list_cursor_created_at_eq AND t.id > :list_cursor_id_gt))"
                : " AND ({$statusCase} > :list_cursor_status_gt OR ({$statusCase} = :list_cursor_status_eq1 AND t.created_at < :list_cursor_created_at_lt) OR ({$statusCase} = :list_cursor_status_eq2 AND t.created_at = :list_cursor_created_at_eq AND t.id < :list_cursor_id_lt))";
            $taskSql .= " ORDER BY {$statusCase} " . ($listCursorDir === 'prev' ? 'DESC' : 'ASC') . ", t.created_at " . ($listCursorDir === 'prev' ? 'ASC' : 'DESC') . ", t.id " . ($listCursorDir === 'prev' ? 'ASC' : 'DESC');
            $taskSql .= " LIMIT " . $listLimitRows;
        } else {
            $listOrderBy = match ($taskSort) {
                'due_asc' => ($hasTaskDueAt ? 'CASE WHEN t.due_at IS NULL THEN 1 ELSE 0 END ASC, t.due_at ASC, t.id DESC' : 't.id DESC'),
                'priority_desc' => "CASE t.priority WHEN 'alta' THEN 3 WHEN 'media' THEN 2 ELSE 1 END DESC, t.id DESC",
                'status_asc' => "(CASE WHEN t.status = 'pendiente' THEN 'por_hacer' WHEN t.status = 'completada' THEN 'realizada' ELSE COALESCE(t.status, 'por_hacer') END) ASC, t.id DESC",
                default => "{$statusCase} ASC, t.created_at DESC, t.id DESC",
            };
            $taskSql .= " ORDER BY {$listOrderBy} LIMIT " . $listLimitRows;
        }
    } else {
        $taskSql .= "
        ORDER BY
            CASE
                WHEN (CASE WHEN t.status = 'pendiente' THEN 'por_hacer' WHEN t.status = 'completada' THEN 'realizada' ELSE COALESCE(t.status, 'por_hacer') END) = 'por_hacer' THEN 0
                WHEN (CASE WHEN t.status = 'pendiente' THEN 'por_hacer' WHEN t.status = 'completada' THEN 'realizada' ELSE COALESCE(t.status, 'por_hacer') END) = 'en_progreso' THEN 1
                WHEN (CASE WHEN t.status = 'pendiente' THEN 'por_hacer' WHEN t.status = 'completada' THEN 'realizada' ELSE COALESCE(t.status, 'por_hacer') END) = 'review' THEN 2
                ELSE 3
            END ASC,
            " . ($hasTaskDueAt ? 'CASE WHEN t.due_at IS NULL THEN 1 ELSE 0 END ASC, t.due_at ASC,' : '') . "
            t.id DESC
        ";
    }
    $taskStmt = $pdo->prepare($taskSql);
    $taskParams = [
        ':search' => $search,
        ':search_like_title' => '%' . $search . '%',
        ':search_like_description' => '%' . $search . '%',
        ':status_filter_empty' => $statusFilter,
        ':status_filter_value' => $statusFilter,
        ':due_date_empty' => $dueDateFilter,
        ':due_date_value' => $dueDateFilter,
        ':dashboard_preset_empty' => $dashboardPreset,
        ':dashboard_preset_value' => $dashboardPreset,
    ];
    if ($hasTaskProspectId) {
        $taskParams[':prospect_filter_root'] = $prospectFilter;
        $taskParams[':prospect_filter_value'] = $prospectFilter;
    }
    if ($hasTaskStartAt) {
        $taskParams[':start_date_empty'] = $startDateFilter;
        $taskParams[':start_date_value'] = $startDateFilter;
    }
    if ($hasTaskLabelsCatalog) {
        $taskParams[':label_filter_root'] = $labelFilter;
        $taskParams[':label_filter_value'] = $labelFilter;
    }
    if ($hasTaskCategoryId) {
        $taskParams[':category_filter_root'] = $categoryFilter;
        $taskParams[':category_filter_value'] = $categoryFilter;
    }
    if ($hasTaskAssignments || $taskAssigneeCascadeFilter !== '') {
        $taskParams[':assignee_filter_root'] = $assigneeFilter;
        if ($hasTaskAssignments) {
            $taskParams[':assignee_filter_task'] = $assigneeFilter;
        }
        if ($taskAssigneeCascadeFilter !== '') {
            $taskParams[':assignee_filter_staff'] = $assigneeFilter;
        }
    }
    if ($modo === 'lista' && $listCursorMode) {
        if ($listCursorDir === 'prev') {
            $taskParams[':list_cursor_status_lt'] = $listCursorStatus;
            $taskParams[':list_cursor_status_eq1'] = $listCursorStatus;
            $taskParams[':list_cursor_status_eq2'] = $listCursorStatus;
            $taskParams[':list_cursor_created_at_gt'] = $listCursorCreatedAt;
            $taskParams[':list_cursor_created_at_eq'] = $listCursorCreatedAt;
            $taskParams[':list_cursor_id_gt'] = $listCursorId;
        } else {
            $taskParams[':list_cursor_status_gt'] = $listCursorStatus;
            $taskParams[':list_cursor_status_eq1'] = $listCursorStatus;
            $taskParams[':list_cursor_status_eq2'] = $listCursorStatus;
            $taskParams[':list_cursor_created_at_lt'] = $listCursorCreatedAt;
            $taskParams[':list_cursor_created_at_eq'] = $listCursorCreatedAt;
            $taskParams[':list_cursor_id_lt'] = $listCursorId;
        }
    }
    $taskStmt->execute($taskParams);
    $tasks = $taskStmt->fetchAll(PDO::FETCH_ASSOC);
    if ($modo === 'lista' && $listCursorMode && empty($tasks)) {
        // Si el cursor quedó obsoleto, volvemos a la vista base y permitimos fallback real.
        $listCursorMode = false;
        $listCursor = '';
        $listCursorDir = 'next';
        $listCursorCreatedAt = '';
        $listCursorId = 0;
        $listCursorStatus = 0;
        $hasActiveTaskFilters = $hasVisibleTaskFilters;
        if (!$hasVisibleTaskFilters) {
            $tasks = tareas_view_fetch_basic_tasks($pdo, max(1, $listPerPage));
            if ($tasks === []) {
                $tasks = tareas_view_fetch_minimal_tasks($pdo, max(1, $listPerPage));
                $tareasDiag['fallback'] = 'minimal_query_after_stale_cursor';
            } else {
                $tareasDiag['fallback'] = 'basic_query_after_stale_cursor';
            }
        }
    }
    $listCursorHasMore = false;
    if ($modo === 'lista' && $listCursorMode) {
        if (count($tasks) > $listPerPage) {
            $listCursorHasMore = true;
            array_pop($tasks);
        }
        if ($listCursorDir === 'prev') {
            $tasks = array_reverse($tasks);
        }
    }
    if ($tasks === [] && !$hasVisibleTaskFilters) {
        $rawTasksTotal = 0;
        try {
            $rawTasksTotal = (int) ($pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() ?: 0);
        } catch (Throwable $rawCountError) {
            $tareasDiag['errors'][] = 'raw_count: ' . $rawCountError->getMessage();
        }
        $tareasDiag['counts']['raw_tasks_total'] = $rawTasksTotal;
        if ($rawTasksTotal > 0) {
            $tasks = tareas_view_fetch_basic_tasks($pdo, max(1, $listPerPage));
            if ($tasks === []) {
                $tasks = tareas_view_fetch_minimal_tasks($pdo, max(1, $listPerPage));
                $tareasDiag['fallback'] = 'minimal_query_on_empty_base_view';
            } else {
                $tareasDiag['fallback'] = 'basic_query_on_empty_base_view';
            }
        }
    } elseif ($tasks === [] && $taskRouteWantsBaseView) {
        $rawTasksTotal = 0;
        try {
            $rawTasksTotal = (int) ($pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() ?: 0);
        } catch (Throwable $rawCountError) {
            $tareasDiag['errors'][] = 'raw_count_route_context: ' . $rawCountError->getMessage();
        }
        $tareasDiag['counts']['raw_tasks_total'] = max((int) ($tareasDiag['counts']['raw_tasks_total'] ?? 0), $rawTasksTotal);
        if ($rawTasksTotal > 0) {
            $search = '';
            $statusFilter = '';
            $startDateFilter = '';
            $dueDateFilter = '';
            $dashboardPreset = '';
            $labelFilter = 0;
            $assigneeFilter = 0;
            $categoryFilter = 0;
            $listCursor = '';
            $listCursorMode = false;
            $listCursorDir = 'next';
            $listCursorCreatedAt = '';
            $listCursorId = 0;
            $listCursorStatus = 0;
            $hasVisibleTaskFilters = false;
            $hasActiveTaskFilters = false;
            $savedTaskViewSetting = [];
            if ($currentTaskUserId > 0) {
                try {
                    tareas_view_save_filters_state($pdo, $currentTaskUserId, [
                        'modo' => $modo,
                        'search' => '',
                        'status' => '',
                        'start_date' => '',
                        'due_date' => '',
                        'label_id' => 0,
                        'assignee_id' => 0,
                        'category_id' => 0,
                    ]);
                } catch (Throwable $saveResetError) {
                    $tareasDiag['errors'][] = 'save_reset_route_context: ' . $saveResetError->getMessage();
                }
            }
            $filtersQuery = http_build_query([
                'view' => 'tareas',
                'modo' => $modo,
                'search' => '',
                'status' => '',
                'start_date' => '',
                'due_date' => '',
                'label_id' => '',
                'assignee_id' => '',
                'category_id' => '',
            ]);
            $labelManagerQuery = http_build_query([
                'view' => 'tareas',
                'modo' => $modo,
                'search' => '',
                'status' => '',
                'start_date' => '',
                'due_date' => '',
                'label_id' => '',
                'assignee_id' => '',
                'category_id' => '',
                'labels_modal' => '1',
            ]);
            $tasks = tareas_view_fetch_basic_tasks($pdo, max(1, $listPerPage));
            if ($tasks === []) {
                $tasks = tareas_view_fetch_minimal_tasks($pdo, max(1, $listPerPage));
                $tareasDiag['fallback'] = 'minimal_query_after_route_context_reset';
            } else {
                $tareasDiag['fallback'] = 'base_query_after_route_context_reset';
            }
        }
    } elseif ($tasks === [] && !$hasMeaningfulTaskFilterInput) {
        $rawTasksTotal = 0;
        try {
            $rawTasksTotal = (int) ($pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() ?: 0);
        } catch (Throwable $rawCountError) {
            $tareasDiag['errors'][] = 'raw_count_stale_filters: ' . $rawCountError->getMessage();
        }
        $tareasDiag['counts']['raw_tasks_total'] = max((int) ($tareasDiag['counts']['raw_tasks_total'] ?? 0), $rawTasksTotal);
        if ($rawTasksTotal > 0) {
            $search = '';
            $statusFilter = '';
            $startDateFilter = '';
            $dueDateFilter = '';
            $dashboardPreset = '';
            $labelFilter = 0;
            $assigneeFilter = 0;
            $categoryFilter = 0;
            $listCursor = '';
            $listCursorMode = false;
            $listCursorDir = 'next';
            $hasVisibleTaskFilters = false;
            $hasActiveTaskFilters = false;
            $savedTaskViewSetting = [];
            if ($currentTaskUserId > 0) {
                try {
                    tareas_view_save_filters_state($pdo, $currentTaskUserId, [
                        'modo' => $modo,
                        'search' => '',
                        'status' => '',
                        'start_date' => '',
                        'due_date' => '',
                        'label_id' => 0,
                        'assignee_id' => 0,
                        'category_id' => 0,
                    ]);
                } catch (Throwable $saveResetError) {
                    $tareasDiag['errors'][] = 'save_reset_filters: ' . $saveResetError->getMessage();
                }
            }
            $filtersQuery = http_build_query([
                'view' => 'tareas',
                'modo' => $modo,
                'search' => '',
                'status' => '',
                'start_date' => '',
                'due_date' => '',
                'label_id' => '',
                'assignee_id' => '',
                'category_id' => '',
            ]);
            $labelManagerQuery = http_build_query([
                'view' => 'tareas',
                'modo' => $modo,
                'search' => '',
                'status' => '',
                'start_date' => '',
                'due_date' => '',
                'label_id' => '',
                'assignee_id' => '',
                'category_id' => '',
                'labels_modal' => '1',
            ]);
            $tasks = tareas_view_fetch_basic_tasks($pdo, max(1, $listPerPage));
            if ($tasks === []) {
                $tasks = tareas_view_fetch_minimal_tasks($pdo, max(1, $listPerPage));
                $tareasDiag['fallback'] = 'minimal_query_after_hidden_filter_reset';
            } else {
                $tareasDiag['fallback'] = 'reset_hidden_saved_filters_to_base_view';
            }
        }
    }
    }
    if ($openTaskIdFromRoute > 0) {
        $hasOpenTaskInDataset = false;
        foreach ($tasks as $taskRow) {
            if ((int) ($taskRow['id'] ?? 0) === $openTaskIdFromRoute) {
                $hasOpenTaskInDataset = true;
                break;
            }
        }
        if (!$hasOpenTaskInDataset) {
            $forcedTask = tareas_view_fetch_task_by_id($pdo, $openTaskIdFromRoute);
            if (is_array($forcedTask)) {
                array_unshift($tasks, $forcedTask);
                $tareasDiag['fallback'] = $tareasDiag['fallback'] ?: 'forced_task_by_route';
            }
        }
    }
    $tareasDiag['counts']['tasks'] = count($tasks);

    foreach ($tasks as $taskRow) {
        $taskId = (int) ($taskRow['id'] ?? 0);
        if ($taskId > 0) {
            $taskIds[] = $taskId;
        }
    }
    $tareasDiag['counts']['task_ids'] = count($taskIds);

    if ($hasTaskLabels) {
        $labelsStmt = $pdo->query('SELECT id, name, color FROM task_labels ORDER BY name ASC');
        $allLabels = $labelsStmt ? $labelsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } else {
        $allLabels = [];
    }
    $tareasDiag['counts']['labels_catalog'] = count($allLabels);

    $usersAvatarStyleSelect = $hasUserAvatarStyle ? 'avatar_style' : 'NULL AS avatar_style';
    $usersAvatarSeedSelect = $hasUserAvatarSeed ? 'avatar_seed' : 'NULL AS avatar_seed';
    $usersStmt = $pdo->query('SELECT id, name, email, group_id, ' . $usersAvatarStyleSelect . ', ' . $usersAvatarSeedSelect . ' FROM users ORDER BY name ASC');
    $allUsers = $usersStmt ? $usersStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $taskGroupMemberIds = [];
    foreach ($allUsers as $taskUser) {
        $groupId = (int) ($taskUser['group_id'] ?? 0);
        $userId = (int) ($taskUser['id'] ?? 0);
        if ($groupId > 0 && $userId > 0) {
            $taskGroupMemberIds[$groupId][] = $userId;
        }
    }
    $tareasDiag['counts']['users_catalog'] = count($allUsers);

    if (tareas_view_table_exists($pdo, 'groups')) {
        $groupsStmt = $pdo->query('SELECT g.id, g.name, COUNT(u.id) AS member_count FROM groups g LEFT JOIN users u ON u.group_id = g.id GROUP BY g.id, g.name ORDER BY g.name ASC');
        $allGroups = $groupsStmt ? $groupsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $allGroups = array_values(array_filter($allGroups, static function (array $group): bool {
            $groupName = strtolower(trim((string) ($group['name'] ?? '')));
            return !in_array($groupName, ['cliente', 'clientes'], true);
        }));
    }

    $taskProspectOptions = tareas_view_load_entity_options($pdo, 'prospects');
    $taskClientOptions = tareas_view_load_entity_options($pdo, 'clients');
    $tareasDiag['counts']['prospects_catalog'] = count($taskProspectOptions);
    $tareasDiag['counts']['clients_catalog'] = count($taskClientOptions);

    if ($taskIds !== []) {
        $taskPlaceholders = [];
        $taskParams = [];
        foreach ($taskIds as $idx => $taskId) {
            $key = ':tid' . $idx;
            $taskPlaceholders[] = $key;
            $taskParams[$key] = $taskId;
        }

        if ($hasTaskLabelsCatalog && $hasTaskLabelAssignments) {
            $sqlLabelsByTask = '
                SELECT tla.task_id, tl.id AS label_id, tl.name, tl.color
                FROM task_label_assignments tla
                INNER JOIN task_labels tl ON tl.id = tla.label_id
                WHERE tla.task_id IN (' . implode(', ', $taskPlaceholders) . ')
                ORDER BY tl.name ASC
            ';
            $labelsTaskStmt = $pdo->prepare($sqlLabelsByTask);
            $labelsTaskStmt->execute($taskParams);
            foreach ($labelsTaskStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taskId = (int) ($row['task_id'] ?? 0);
                if ($taskId <= 0) {
                    continue;
                }
                if (!isset($labelsByTask[$taskId])) {
                    $labelsByTask[$taskId] = [];
                }
                $labelsByTask[$taskId][] = $row;
            }
        }

        if ($hasTaskAssignments) {
            $taskAssignAvatarStyleSelect = $hasUserAvatarStyle ? 'u.avatar_style' : 'NULL AS avatar_style';
            $taskAssignAvatarSeedSelect = $hasUserAvatarSeed ? 'u.avatar_seed' : 'NULL AS avatar_seed';
            $sqlDirectAssignees = '
                SELECT ta.task_id, ta.assignment_source, u.id AS user_id, u.name, u.email, ' . $taskAssignAvatarStyleSelect . ', ' . $taskAssignAvatarSeedSelect . '
                FROM task_assignments ta
                INNER JOIN users u ON u.id = ta.user_id
                WHERE ta.task_id IN (' . implode(', ', $taskPlaceholders) . ')
                ORDER BY u.name ASC
            ';
            $directStmt = $pdo->prepare($sqlDirectAssignees);
            $directStmt->execute($taskParams);

            foreach ($directStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taskId = (int) ($row['task_id'] ?? 0);
                $userId = (int) ($row['user_id'] ?? 0);
                if ($taskId <= 0 || $userId <= 0) {
                    continue;
                }
                if (!isset($assigneesByTask[$taskId])) {
                    $assigneesByTask[$taskId] = [];
                }
                $assigneesByTask[$taskId][$userId] = [
                    'user_id' => $userId,
                    'name' => (string) ($row['name'] ?? 'Usuario'),
                    'email' => (string) ($row['email'] ?? ''),
                    'avatar_style' => (string) ($row['avatar_style'] ?? ''),
                    'avatar_seed' => (string) ($row['avatar_seed'] ?? ''),
                    'source' => 'directo',
                ];
            }
        }

        if ($hasClientStaffAssignments && ($hasTaskClientId || $hasTaskProspectId)) {
            $taskCascadeAvatarStyleSelect = $hasUserAvatarStyle ? 'u.avatar_style' : 'NULL AS avatar_style';
            $taskCascadeAvatarSeedSelect = $hasUserAvatarSeed ? 'u.avatar_seed' : 'NULL AS avatar_seed';
            $sqlCascadeAssignees = '
                SELECT t.id AS task_id, u.id AS user_id, u.name, u.email, ' . $taskCascadeAvatarStyleSelect . ', ' . $taskCascadeAvatarSeedSelect . '
                FROM tasks t
                ' . ($hasTaskProspectId ? 'LEFT JOIN prospects p ON p.id = t.prospect_id' : '') . '
                INNER JOIN client_staff_assignments csa ON csa.client_id = COALESCE(' . ($hasTaskClientId ? 't.client_id' : 'NULL') . ', ' . ($hasTaskProspectId ? 'p.client_id' : 'NULL') . ')
                INNER JOIN users u ON u.id = csa.user_id
                WHERE t.id IN (' . implode(', ', $taskPlaceholders) . ')
                ORDER BY u.name ASC
            ';
            $cascadeStmt = $pdo->prepare($sqlCascadeAssignees);
            $cascadeStmt->execute($taskParams);

            foreach ($cascadeStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taskId = (int) ($row['task_id'] ?? 0);
                $userId = (int) ($row['user_id'] ?? 0);
                if ($taskId <= 0 || $userId <= 0) {
                    continue;
                }
                if (!isset($assigneesByTask[$taskId])) {
                    $assigneesByTask[$taskId] = [];
                }
                if (isset($assigneesByTask[$taskId][$userId])) {
                    continue;
                }
                $assigneesByTask[$taskId][$userId] = [
                    'user_id' => $userId,
                    'name' => (string) ($row['name'] ?? 'Usuario'),
                    'email' => (string) ($row['email'] ?? ''),
                    'avatar_style' => (string) ($row['avatar_style'] ?? ''),
                    'avatar_seed' => (string) ($row['avatar_seed'] ?? ''),
                    'source' => 'cascada',
                ];
            }
        }

        if ($hasTaskSubtasks) {
            $sqlSubtaskStats = '
                SELECT
                    ts.task_id,
                    COUNT(*) AS total,
                    SUM(CASE WHEN ts.is_done = 1 THEN 1 ELSE 0 END) AS done
                FROM task_subtasks ts
                WHERE ts.task_id IN (' . implode(', ', $taskPlaceholders) . ')
                GROUP BY ts.task_id
            ';
            $statsStmt = $pdo->prepare($sqlSubtaskStats);
            $statsStmt->execute($taskParams);
            foreach ($statsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taskId = (int) ($row['task_id'] ?? 0);
                if ($taskId <= 0) {
                    continue;
                }
                $total = max(0, (int) ($row['total'] ?? 0));
                $done = max(0, (int) ($row['done'] ?? 0));
                if ($done > $total) {
                    $done = $total;
                }
                $subtaskStatsByTask[$taskId] = [
                    'total' => $total,
                    'done' => $done,
                    'percent' => $total > 0 ? (int) floor(($done * 100) / $total) : 0,
                ];
            }
        }
    }
} catch (PDOException $e) {
    error_log('Error al listar tareas v2: ' . $e->getMessage());
    $tareasDiag['errors'][] = 'main_query: ' . $e->getMessage();
    try {
        $tasks = tareas_view_fetch_basic_tasks($pdo, max(1, $listPerPage));
        if ($tasks === []) {
            $tasks = tareas_view_fetch_minimal_tasks($pdo, max(1, $listPerPage));
            $tareasDiag['fallback'] = 'minimal_query_after_exception';
        } else {
            $tareasDiag['fallback'] = 'basic_query_after_exception';
        }

        if ($hasTaskThreadMessages) {
            $threadCountsStmt = $pdo->prepare('SELECT task_id, COUNT(*) AS message_count FROM task_thread_messages WHERE task_id IN (' . implode(', ', $taskPlaceholders) . ') GROUP BY task_id');
            $threadCountsStmt->execute($taskParams);
            foreach ($threadCountsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taskId = (int) ($row['task_id'] ?? 0);
                if ($taskId > 0) {
                    $threadMessageCountsByTask[$taskId] = max(0, (int) ($row['message_count'] ?? 0));
                }
            }
        }
        $tareasDiag['counts']['raw_tasks_total'] = (int) ($pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() ?: 0);
        $tareasDiag['counts']['tasks'] = count($tasks);
    } catch (Throwable $fallbackError) {
        $tareasDiag['errors'][] = 'fallback_query: ' . $fallbackError->getMessage();
    }
}

// La hidratación de asignados debe ejecutarse también cuando la consulta rica
// de tareas haya usado un fallback. Antes, una sesión con fallback veía la
// tarea sin sus responsables aunque la asignación estuviese en base de datos.
if ($tasks !== [] && $hasTaskAssignments) {
    try {
        $visibleTaskIds = array_values(array_unique(array_filter(array_map(
            static fn(array $task): int => (int) ($task['id'] ?? 0),
            $tasks
        ), static fn(int $taskId): bool => $taskId > 0)));

        if ($visibleTaskIds !== []) {
            $placeholders = [];
            $params = [];
            foreach ($visibleTaskIds as $idx => $taskId) {
                $key = ':assignee_task_' . $idx;
                $placeholders[] = $key;
                $params[$key] = $taskId;
            }
            $avatarStyleSelect = $hasUserAvatarStyle ? 'u.avatar_style' : 'NULL AS avatar_style';
            $avatarSeedSelect = $hasUserAvatarSeed ? 'u.avatar_seed' : 'NULL AS avatar_seed';
            $stmt = $pdo->prepare('
                SELECT ta.task_id, ta.assignment_source, u.id AS user_id, u.name, u.email, ' . $avatarStyleSelect . ', ' . $avatarSeedSelect . '
                FROM task_assignments ta
                INNER JOIN users u ON u.id = ta.user_id
                WHERE ta.task_id IN (' . implode(', ', $placeholders) . ')
                ORDER BY u.name ASC
            ');
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taskId = (int) ($row['task_id'] ?? 0);
                $userId = (int) ($row['user_id'] ?? 0);
                if ($taskId <= 0 || $userId <= 0) {
                    continue;
                }
                if (!isset($assigneesByTask[$taskId])) {
                    $assigneesByTask[$taskId] = [];
                }
                $assigneesByTask[$taskId][$userId] = [
                    'user_id' => $userId,
                    'name' => (string) ($row['name'] ?? 'Usuario'),
                    'email' => (string) ($row['email'] ?? ''),
                    'avatar_style' => (string) ($row['avatar_style'] ?? ''),
                    'avatar_seed' => (string) ($row['avatar_seed'] ?? ''),
                    'source' => (string) ($row['assignment_source'] ?? 'manual') === 'group' ? 'grupo' : 'directo',
                ];
            }
        }

        if ($hasTaskGroupAssignments) {
            $groupsByTaskStmt = $pdo->prepare('SELECT tga.task_id, g.id AS group_id, g.name FROM task_group_assignments tga INNER JOIN groups g ON g.id = tga.group_id WHERE tga.task_id IN (' . implode(', ', $taskPlaceholders) . ') ORDER BY g.name ASC');
            $groupsByTaskStmt->execute($taskParams);
            foreach ($groupsByTaskStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taskId = (int) ($row['task_id'] ?? 0);
                if ($taskId > 0) {
                    $groupsByTask[$taskId][] = $row;
                }
            }
        }
    } catch (Throwable $assigneeHydrationError) {
        $tareasDiag['errors'][] = 'assignee_hydration: ' . $assigneeHydrationError->getMessage();
        error_log('Error al hidratar asignados de tareas: ' . $assigneeHydrationError->getMessage());
    }
}

// La lista puede venir de una consulta de compatibilidad; el conteo se hace
// sobre las tareas que realmente se van a renderizar.
if ($tasks !== [] && $hasTaskThreadMessages) {
    try {
        $visibleThreadTaskIds = array_values(array_unique(array_filter(array_map(
            static fn(array $task): int => (int) ($task['id'] ?? 0),
            $tasks
        ), static fn(int $taskId): bool => $taskId > 0)));
        if ($visibleThreadTaskIds !== []) {
            $threadPlaceholders = [];
            $threadParams = [];
            foreach ($visibleThreadTaskIds as $idx => $taskId) {
                $key = ':thread_task_' . $idx;
                $threadPlaceholders[] = $key;
                $threadParams[$key] = $taskId;
            }
            $threadCountStmt = $pdo->prepare('SELECT task_id, COUNT(*) AS message_count FROM task_thread_messages WHERE task_id IN (' . implode(', ', $threadPlaceholders) . ') GROUP BY task_id');
            $threadCountStmt->execute($threadParams);
            foreach ($threadCountStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $threadMessageCountsByTask[(int) ($row['task_id'] ?? 0)] = max(0, (int) ($row['message_count'] ?? 0));
            }
        }
    } catch (Throwable $threadCountError) {
        $tareasDiag['errors'][] = 'thread_count: ' . $threadCountError->getMessage();
    }
}

$rawTasksDetected = (int) ($tareasDiag['counts']['raw_tasks_total'] ?? 0);
$showTasksHydrationWarning = $modo === 'lista'
    && empty($tasks)
    && $rawTasksDetected > 0;
$tasksHydrationWarningMessage = 'Hay tareas registradas pero esta vista no ha podido hidratarlas correctamente.';
$tasksHydrationSample = [];
if ($showTasksHydrationWarning && $hasVisibleTaskFilters) {
    $tasksHydrationWarningMessage = 'Hay tareas registradas, pero los filtros o el estado guardado han dejado la lista vacía.';
}
if ($showTasksHydrationWarning) {
    try {
        $tasksHydrationSample = array_slice(tareas_view_fetch_basic_tasks($pdo, 5), 0, 5);
    } catch (Throwable $sampleError) {
        $tareasDiag['errors'][] = 'sample_query: ' . $sampleError->getMessage();
        $tasksHydrationSample = [];
    }
}

if ($tasks !== [] && ($taskProspectOptions === [] || $taskClientOptions === [])) {
    try {
        if ($taskProspectOptions === []) {
            $taskProspectOptions = tareas_view_load_entity_options($pdo, 'prospects');
        }
        if ($taskClientOptions === []) {
            $taskClientOptions = tareas_view_load_entity_options($pdo, 'clients');
        }
    } catch (PDOException $e) {
        error_log('Error al cargar opciones lead/cliente de tareas: ' . $e->getMessage());
        $tareasDiag['errors'][] = 'options_query: ' . $e->getMessage();
    }
}

foreach ($tasks as $idx => $task) {
    $taskId = (int) ($task['id'] ?? 0);
    $status = (string) ($task['status'] ?? 'por_hacer');
    if (!isset($statusMeta[$status])) {
        $status = (string) (array_key_first($statusMeta) ?? 'por_hacer');
    }

    $taskLabels = $labelsByTask[$taskId] ?? [];
    $taskGroups = $groupsByTask[$taskId] ?? [];
    $assigneesRaw = $assigneesByTask[$taskId] ?? [];
    $assignees = [];
    foreach ($assigneesRaw as $assignee) {
        $avatarChoice = user_avatar_choice(
            (string) ($assignee['avatar_style'] ?? ''),
            (string) ($assignee['avatar_seed'] ?? ''),
            (string) (($assignee['email'] ?? '') !== '' ? ($assignee['email'] ?? '') : ($assignee['name'] ?? 'usuario'))
        );
        $assignee['avatar_url'] = user_avatar_url($avatarChoice['style'], $avatarChoice['seed'], 40);
        $assignees[] = $assignee;
    }

    $task['status'] = $status;
    $taskKind = $hasTaskKind ? strtolower(trim((string) ($task['task_kind'] ?? 'standard'))) : 'standard';
    if (!in_array($taskKind, ['standard', 'project'], true)) {
        $taskKind = 'standard';
    }
    $stats = $subtaskStatsByTask[$taskId] ?? ['total' => 0, 'done' => 0, 'percent' => 0];
    $task['task_kind'] = $taskKind;
    $task['subtasks_total'] = (int) ($stats['total'] ?? 0);
    $task['subtasks_done'] = (int) ($stats['done'] ?? 0);
    $task['progress_percent'] = (int) ($stats['percent'] ?? 0);
    $task['thread_message_count'] = (int) ($threadMessageCountsByTask[$taskId] ?? 0);
    $task['labels'] = $taskLabels;
    $task['assignees'] = $assignees;
    $task['groups'] = $taskGroups;
    $task['label_ids'] = array_values(array_map(static fn(array $row): int => (int) ($row['label_id'] ?? 0), $taskLabels));
    $task['assignee_ids'] = array_values(array_map(static fn(array $row): int => (int) ($row['user_id'] ?? 0), $assignees));
    // Los grupos solo expanden usuarios al guardar. Al editar se muestran
    // todos los responsables efectivos para que la siguiente edición nunca
    // descarte miembros seleccionados desde un grupo.
    $task['manual_assignee_ids'] = $task['assignee_ids'];
    $task['group_ids'] = [];
    $task['can_operate'] = tareas_usuario_puede_operar($pdo, $taskId, $currentTaskUserId);

    $tasks[$idx] = $task;
    $tasksByStatus[$status][] = $task;
}

$statusCounters = [];
foreach ($statusMeta as $statusKey => $meta) {
    $statusCounters[$statusKey] = count($tasksByStatus[$statusKey] ?? []);
}

$currentTaskUserName = trim((string) ($_SESSION['user_name'] ?? 'Tú'));
$currentTaskUserAvatarUrl = '';
foreach ($allUsers as $user) {
    if ((int) ($user['id'] ?? 0) !== $currentTaskUserId) {
        continue;
    }
    $avatarChoice = user_avatar_choice(
        (string) ($user['avatar_style'] ?? ''),
        (string) ($user['avatar_seed'] ?? ''),
        (string) (($user['email'] ?? '') !== '' ? ($user['email'] ?? '') : ($user['name'] ?? 'usuario'))
    );
    $currentTaskUserAvatarUrl = user_avatar_url($avatarChoice['style'], $avatarChoice['seed'], 40);
    if ($currentTaskUserName === '' && trim((string) ($user['name'] ?? '')) !== '') {
        $currentTaskUserName = trim((string) ($user['name'] ?? 'Tú'));
    }
    break;
}
if ($currentTaskUserAvatarUrl === '') {
    $avatarChoice = user_avatar_choice('', '', $currentTaskUserName !== '' ? $currentTaskUserName : 'usuario');
    $currentTaskUserAvatarUrl = user_avatar_url($avatarChoice['style'], $avatarChoice['seed'], 40);
}
if ($currentTaskUserName === '') {
    $currentTaskUserName = 'Tú';
}

$taskProspectById = [];
$taskProspectByLabel = [];
foreach ($taskProspectOptions as $row) {
    $id = (int) ($row['id'] ?? 0);
    if ($id <= 0) {
        continue;
    }
    $name = trim((string) ($row['name'] ?? ''));
    $email = trim((string) ($row['email'] ?? ''));
    $label = '#' . $id . ' · ' . $name . ($email !== '' ? (' · ' . $email) : '');
    $taskProspectById[(string) $id] = $label;
    $taskProspectByLabel[mb_strtolower($label, 'UTF-8')] = $id;
    $phone = trim((string) ($row['phone'] ?? ''));
    if ($phone !== '') {
        $label = '#' . $id . ' · ' . $name
            . ($email !== '' ? (' · ' . $email) : '')
            . ' · ' . $phone;
        $taskProspectById[(string) $id] = $label;
    }
    $taskProspectByLabel += tareas_view_lookup_aliases($id, $row, $label);
}

$taskClientById = [];
$taskClientByLabel = [];
foreach ($taskClientOptions as $row) {
    $id = (int) ($row['id'] ?? 0);
    if ($id <= 0) {
        continue;
    }
    $name = trim((string) ($row['name'] ?? ''));
    $email = trim((string) ($row['email'] ?? ''));
    $label = '#' . $id . ' · ' . $name . ($email !== '' ? (' · ' . $email) : '');
    $taskClientById[(string) $id] = $label;
    $taskClientByLabel[mb_strtolower($label, 'UTF-8')] = $id;
    $phone = trim((string) ($row['phone'] ?? ''));
    if ($phone !== '') {
        $label = '#' . $id . ' · ' . $name
            . ($email !== '' ? (' · ' . $email) : '')
            . ' · ' . $phone;
        $taskClientById[(string) $id] = $label;
    }
    $taskClientByLabel += tareas_view_lookup_aliases($id, $row, $label);
}

$kanbanDropUrl = 'router.php?view=tareas&action=update_status';
$taskThreadMessagesUrl = 'router.php?view=tareas&action=thread_messages';
$taskThreadPostUrl = 'router.php?' . $filtersQuery . '&action=thread_post';
$taskReloadUrl = 'router.php?' . $filtersQuery;
$showDiag = $debugMode;
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($showDiag): ?>
        <details class="bg-neutral border border-secondary/20 rounded-md px-4 py-3">
            <summary class="cursor-pointer label-mono text-[10px] text-primary">Diagnostico tareas</summary>
            <pre class="mt-3 text-[10px] leading-5 text-secondary overflow-auto"><?php echo s((string) json_encode($tareasDiag, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre>
        </details>
    <?php endif; ?>

    <?php $tasksIsHtmxRequest = strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true'; ?>
    <?php if (!$tasksIsHtmxRequest && ($action_ok === true || $action_error)): ?>
        <script>
        (function () {
            if (!window.CorePines) return;
            <?php if ($action_ok === true): ?>
            window.CorePines.toast({ type: 'success', message: 'Operacion ejecutada correctamente.' });
            <?php else: ?>
            window.CorePines.toast({ type: 'error', message: <?php echo json_encode((string) $action_error, JSON_UNESCAPED_UNICODE); ?> });
            <?php endif; ?>
        })();
        </script>
    <?php endif; ?>

    <section>
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canExportTasks || $canImportTasks): ?>
                <details class="relative">
                    <summary class="list-none bg-neutral px-4 h-9 rounded-md label-mono text-[10px] text-primary border border-secondary/20 hover:text-tertiary hover:border-tertiary/30 transition-all active:scale-95 cursor-pointer whitespace-nowrap inline-flex items-center">Datos</summary>
                    <div class="absolute right-0 z-20 mt-2 min-w-[280px] max-w-[92vw] bg-surface border border-secondary/20 rounded-md p-3 shadow-lg space-y-3">
                        <?php if ($canExportTasks): ?>
                            <a
                                href="router.php?view=tareas&action=dataport_export&entity=tasks&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($statusFilter); ?>"
                                class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full text-center"
                                title="Exportar CSV"
                            >Exportar CSV</a>
                        <?php endif; ?>
                        <?php if ($canImportTasks): ?>
                            <form
                                hx-post="router.php?view=tareas&action=dataport_import&entity=tasks"
                                hx-encoding="multipart/form-data"
                                hx-target="#import-status"
                                hx-swap="innerHTML"
                                class="space-y-2"
                            >
                                <button
                                    type="button"
                                    data-tasks-import-open="1"
                                    class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full"
                                    title="Importar CSV"
                                >Importar CSV</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>
            <div data-tasks-mode-switcher="hero" class="ui-selectable-track inline-flex items-center rounded-md border border-secondary/20 p-1">
                <button
                    hx-get="router.php?<?php echo s(http_build_query(['view' => 'tareas', 'modo' => 'lista', 'search' => $search, 'status' => $statusFilter, 'start_date' => $startDateFilter, 'due_date' => $dueDateFilter, 'label_id' => $labelFilter > 0 ? $labelFilter : '', 'assignee_id' => $assigneeFilter > 0 ? $assigneeFilter : '', 'category_id' => $categoryFilter > 0 ? $categoryFilter : '', 'prospect_id' => $prospectFilter > 0 ? $prospectFilter : ''])); ?>"
                    hx-target="#main-content"
                    <?php echo ui_selected_attribute($modo === 'lista', 'pressed'); ?>
                    class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-xs text-sm font-display"
                >Lista</button>
                <button
                    hx-get="router.php?<?php echo s(http_build_query(['view' => 'tareas', 'modo' => 'kanban', 'search' => $search, 'status' => $statusFilter, 'start_date' => $startDateFilter, 'due_date' => $dueDateFilter, 'label_id' => $labelFilter > 0 ? $labelFilter : '', 'assignee_id' => $assigneeFilter > 0 ? $assigneeFilter : '', 'category_id' => $categoryFilter > 0 ? $categoryFilter : '', 'prospect_id' => $prospectFilter > 0 ? $prospectFilter : ''])); ?>"
                    hx-target="#main-content"
                    <?php echo ui_selected_attribute($modo === 'kanban', 'pressed'); ?>
                    class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-xs text-sm font-display"
                >Kanban</button>
                <button
                    hx-get="router.php?<?php echo s(http_build_query(['view' => 'tareas', 'modo' => 'plan', 'search' => $search, 'status' => $statusFilter, 'start_date' => $startDateFilter, 'due_date' => $dueDateFilter, 'label_id' => $labelFilter > 0 ? $labelFilter : '', 'assignee_id' => $assigneeFilter > 0 ? $assigneeFilter : '', 'category_id' => $categoryFilter > 0 ? $categoryFilter : '', 'prospect_id' => $prospectFilter > 0 ? $prospectFilter : ''])); ?>"
                    hx-target="#main-content"
                    <?php echo ui_selected_attribute($modo === 'plan', 'pressed'); ?>
                    class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-xs text-sm font-display"
                >Plan</button>
            </div>
            <?php if ($modo !== 'lista'): ?>
                <button id="task-open-labels" type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Etiquetas</button>
            <?php endif; ?>
            <?php if ($canConfigureFlow): ?>
                <button id="task-open-flow" type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Flujo</button>
            <?php endif; ?>
            <button
                hx-get="router.php?view=calendario"
                hx-target="#main-content"
                class="<?php echo ui_button_classes('secondary', 'md'); ?>"
            >Calendario</button>
            <button type="button" id="task-open-create" class="<?php echo ui_button_classes('primary', 'md'); ?> self-start sm:self-auto">Añadir</button>
        </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'tareas';
        $moduleHeroTitle = 'Tareas';
        $moduleHeroDescription = 'Ejecución operativa y control del trabajo activo.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>
    <?php if ($modo === 'lista'):
        // ---------------------------------------------------------------
        // MD4-300: mini dashboard de área. Tareas volvió como vista suelta
        // (commit 0e13ba3) y no tenía inventario en el plan original. Los
        // cuatro bloques reutilizan exactamente los destinos filtrados reales
        // que ya usa el submenú de la topbar (`WorkspaceMenuCatalog::coreSubmenus()`
        // → `tareas`): `assignee_id` (Mis tareas), `dashboard_preset=overdue`
        // (Vencidas) y `due_date` (Para hoy). No se inventa ningún filtro
        // nuevo. Los tres primeros muestran conteos globales —el mismo criterio
        // fijo que esos accesos directos, no el subconjunto que la lista tenga
        // filtrado en este momento—; sólo «Total» no lleva filtro propio.
        // ---------------------------------------------------------------
        $tareasMiniTotal = 0;
        $tareasMiniOverdue = 0;
        $tareasMiniDueToday = 0;
        $tareasMiniMine = 0;
        try {
            $tareasMiniTotalStmt = $pdo->query('SELECT COUNT(*) FROM tasks');
            $tareasMiniTotal = (int) ($tareasMiniTotalStmt ? $tareasMiniTotalStmt->fetchColumn() : 0);
        } catch (Throwable $e) {
            $tareasMiniTotal = 0;
        }
        if ($hasTaskDueAt) {
            try {
                $tareasMiniOverdueStmt = $pdo->query("
                    SELECT COUNT(*) FROM tasks t
                    WHERE t.due_at IS NOT NULL
                      AND DATE(t.due_at) < CURRENT_DATE
                      AND (
                            CASE
                                WHEN t.status = 'pendiente' THEN 'por_hacer'
                                WHEN t.status = 'completada' THEN 'realizada'
                                ELSE COALESCE(t.status, 'por_hacer')
                            END
                      ) <> 'realizada'
                ");
                $tareasMiniOverdue = (int) ($tareasMiniOverdueStmt ? $tareasMiniOverdueStmt->fetchColumn() : 0);
            } catch (Throwable $e) {
                $tareasMiniOverdue = 0;
            }
            try {
                $tareasMiniDueTodayStmt = $pdo->query('SELECT COUNT(*) FROM tasks t WHERE t.due_at IS NOT NULL AND DATE(t.due_at) = CURRENT_DATE');
                $tareasMiniDueToday = (int) ($tareasMiniDueTodayStmt ? $tareasMiniDueTodayStmt->fetchColumn() : 0);
            } catch (Throwable $e) {
                $tareasMiniDueToday = 0;
            }
        }
        if ($currentTaskUserId > 0 && $hasTaskAssignments) {
            try {
                $tareasMiniMineStmt = $pdo->prepare('SELECT COUNT(DISTINCT ta.task_id) FROM task_assignments ta WHERE ta.user_id = :uid');
                $tareasMiniMineStmt->execute([':uid' => $currentTaskUserId]);
                $tareasMiniMine = (int) ($tareasMiniMineStmt->fetchColumn() ?: 0);
            } catch (Throwable $e) {
                $tareasMiniMine = 0;
            }
        }
        $tareasMiniCard = static function (string $id, string $label, int $value, string $tone, array $ownParams) use ($currentTaskUserId): array {
            $params = array_merge(['view' => 'tareas', 'modo' => 'lista'], $ownParams);
            $query = http_build_query($params);

            return [
                'id' => $id,
                'label' => $label,
                'value' => number_format($value, 0, ',', '.'),
                'tone' => $tone,
                'href' => 'admin.php?' . $query,
                'hx' => [
                    'get' => 'router.php?' . $query,
                    'target' => '#main-content',
                    'pushUrl' => 'admin.php?' . $query,
                ],
            ];
        };
        $tareasMiniCatalog = [
            // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
            // el tono de un bloque dejaba de significar nada porque se repartia por
            // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
            // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
            // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
            // lista no es una direccion ni una alarma: queda neutro.
            // Se conserva "Vencidas": mas que cero es siempre peor, nunca mejor. Es el mismo
            // umbral que usa "Tareas vencidas" en el Dashboard global.
            'total' => ['label' => 'Total', 'card' => $tareasMiniCard('total', 'Total', $tareasMiniTotal, 'neutral', [])],
            'vencidas' => ['label' => 'Vencidas', 'card' => $tareasMiniCard('vencidas', 'Vencidas', $tareasMiniOverdue, $tareasMiniOverdue > 0 ? 'danger' : 'neutral', ['dashboard_preset' => 'overdue'])],
            'para_hoy' => ['label' => 'Para hoy', 'card' => $tareasMiniCard('para_hoy', 'Para hoy', $tareasMiniDueToday, 'neutral', ['due_date' => date('Y-m-d')])],
            'mis_tareas' => ['label' => 'Mis tareas', 'card' => $tareasMiniCard('mis_tareas', 'Mis tareas', $tareasMiniMine, 'neutral', $currentTaskUserId > 0 ? ['assignee_id' => (string) $currentTaskUserId] : [])],
        ];
        $tareasMiniDefaults = ['total', 'vencidas', 'para_hoy', 'mis_tareas'];
        $coreMiniDashboard = [
            'container_id' => 'tasks-mini-dashboard',
            'scope' => 'tasks_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Tareas',
            'catalog' => $tareasMiniCatalog,
            'default_ids' => $tareasMiniDefaults,
            'pdo' => $pdo,
            'user_id' => $currentTaskUserId,
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    endif; ?>

    <div id="import-status" class="mb-4"></div>

    <?php // core-list-v1-chrome: non-list-modes ?>
    <?php if ($modo !== 'lista'): ?>
    <?php
        /*
         * GRUPOS DE FILTRO DECLARADOS.
         *
         * LOS CUATRO SON DESPLEGABLES POR LA REGLA, y los cuatro por el mismo
         * motivo: su conjunto de opciones VIENE DE DATOS y puede crecer -los
         * estados son configurables por tenant (`task_statuses`), y etiquetas,
         * asignados y categorias salen de sus tablas-.
         *
         * ETIQUETA NO USA LA FORMA `labels`, Y ESO SE DECIDE POR LO QUE
         * ESCRIBE, NO POR COMO SE LLAMA. La forma `labels` es una lista
         * NAVEGACIONAL: cada fila lleva su URL. Aqui `label_id` es un CAMPO
         * del panel `#tasks-filters`, y el buscador, las dos fechas y los
         * otros tres desplegables lo recogen con `hx-include="#tasks-filters"`.
         * Convertirlo en una lista de enlaces sacaria su valor del `hx-include`
         * y los demas controles dejarian de filtrar por etiqueta. Es un campo,
         * y su forma es el desplegable.
         *
         * Todos conservan `name`, `hx-get`, `hx-trigger`, `hx-target` y
         * `hx-include` exactamente como estaban.
         */
        /* core-table-filter-groups:tareas:inicio */
        $tasksFilterFieldAttributes = static function (array $extra = []): array {
            return array_merge([
                'data-core-select' => true,
                'hx-get' => 'router.php?view=tareas',
                'hx-trigger' => 'change',
                'hx-target' => '#main-content',
                'hx-include' => '#tasks-filters',
            ], $extra);
        };

        $tasksStatusOptions = [['value' => '', 'label' => 'Todos los estados', 'selected' => $statusFilter === '']];
        foreach ($statusMeta as $statusKey => $meta) {
            $tasksStatusOptions[] = [
                'value' => (string) $statusKey,
                'label' => (string) ($meta['label'] ?? $statusKey),
                'selected' => $statusFilter === $statusKey,
            ];
        }

        $tasksLabelOptions = [['value' => '0', 'label' => 'Todas las etiquetas', 'selected' => false]];
        foreach ($allLabels as $label) {
            $labelId = (int) ($label['id'] ?? 0);
            $tasksLabelOptions[] = [
                'value' => (string) $labelId,
                'label' => (string) ($label['name'] ?? 'Etiqueta'),
                'selected' => $labelFilter === $labelId,
            ];
        }

        $tasksAssigneeOptions = [['value' => '0', 'label' => 'Todos los asignados', 'selected' => false]];
        foreach ($allUsers as $user) {
            $userId = (int) ($user['id'] ?? 0);
            $tasksAssigneeOptions[] = [
                'value' => (string) $userId,
                'label' => (string) ($user['name'] ?? 'Usuario'),
                'selected' => $assigneeFilter === $userId,
            ];
        }

        $tasksCategoryOptions = [['value' => '0', 'label' => 'Todas las categorías', 'selected' => false]];
        foreach ($taskCategories as $category) {
            if ((int) ($category['is_active'] ?? 0) !== 1) {
                continue;
            }
            $catId = (int) ($category['id'] ?? 0);
            $tasksCategoryOptions[] = [
                'value' => (string) $catId,
                'label' => (string) ($category['name'] ?? 'Categoría'),
                'selected' => $categoryFilter === $catId,
            ];
        }

        $tableFilterGroups = [
            [
                'label' => 'Estado',
                'parameter' => 'status',
                'open' => true,
                'options' => $tasksStatusOptions,
                'field' => [
                    'name' => 'status',
                    'class' => ui_field_classes('select', 'md', 'auto'),
                    'attributes' => $tasksFilterFieldAttributes([
                        'data-core-select-search' => 'false',
                        'data-core-select-placeholder' => 'Estado',
                    ]),
                ],
            ],
            [
                'label' => 'Etiqueta',
                'parameter' => 'label_id',
                'open' => true,
                'options' => $tasksLabelOptions,
                'field' => [
                    'name' => 'label_id',
                    'class' => ui_field_classes('select', 'md', 'auto'),
                    'attributes' => $tasksFilterFieldAttributes(['data-core-select-placeholder' => 'Etiqueta']),
                ],
            ],
            [
                'label' => 'Asignado',
                'parameter' => 'assignee_id',
                'open' => true,
                'options' => $tasksAssigneeOptions,
                'field' => [
                    'name' => 'assignee_id',
                    'class' => ui_field_classes('select', 'md', 'auto'),
                    'attributes' => $tasksFilterFieldAttributes(['data-core-select-placeholder' => 'Asignado']),
                ],
            ],
            [
                'label' => 'Categoría',
                'parameter' => 'category_id',
                'open' => true,
                'options' => $tasksCategoryOptions,
                'field' => [
                    'name' => 'category_id',
                    'class' => ui_field_classes('select', 'md', 'auto'),
                    'attributes' => $tasksFilterFieldAttributes(['data-core-select-placeholder' => 'Categoría']),
                ],
            ],
        ];
        /* core-table-filter-groups:tareas:fin */
    ?>
    <?php ob_start(); ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-2">
        <input type="hidden" name="modo" value="<?php echo s($modo); ?>">
        <input
            type="text"
            name="search"
            placeholder="Buscar por título, proceso o relación..."
            value="<?php echo s($search); ?>"
            class="md:col-span-2 xl:col-span-2 <?php echo ui_field_classes('text', 'md', 'auto'); ?>"
            hx-get="router.php?view=tareas"
            hx-trigger="keyup changed delay:350ms"
            hx-target="#main-content"
            hx-include="#tasks-filters"
        >



        <input
            type="text"
            data-core-datepicker
            data-core-datepicker-placeholder="Fecha inicio"
            data-core-datepicker-alt-format="d/m/Y"
            data-core-datepicker-value-format="Y-m-d"
            name="start_date"
            value="<?php echo s($startDateFilter); ?>"
            title="Fecha inicio"
            class="<?php echo ui_field_classes('text', 'md', 'auto'); ?>"
            hx-get="router.php?view=tareas"
            hx-trigger="change"
            hx-target="#main-content"
            hx-include="#tasks-filters"
        >

        <input
            type="text"
            data-core-datepicker
            data-core-datepicker-placeholder="Fecha límite"
            data-core-datepicker-alt-format="d/m/Y"
            data-core-datepicker-value-format="Y-m-d"
            name="due_date"
            value="<?php echo s($dueDateFilter); ?>"
            title="Fecha limite"
            class="<?php echo ui_field_classes('text', 'md', 'auto'); ?>"
            hx-get="router.php?view=tareas"
            hx-trigger="change"
            hx-target="#main-content"
            hx-include="#tasks-filters"
        >

        <button
            hx-get="router.php?view=tareas&modo=<?php echo s($modo); ?>&search=&status=&start_date=&due_date=&label_id=0&assignee_id=0&category_id=0&cursor=&cursor_dir=next"
            hx-target="#main-content"
            class="<?php echo ui_button_classes('secondary', 'md'); ?>"
        >Limpiar filtros</button>
        <button
            hx-get="router.php?view=tareas&modo=lista&reset_view=1&search=&status=&start_date=&due_date=&label_id=0&assignee_id=0&category_id=0&cursor=&cursor_dir=next"
            hx-target="#main-content"
            class="<?php echo ui_button_classes('secondary', 'md'); ?>"
        >Restablecer vista</button>



        </div>
    <?php
        // SALIDA DE ESCAPE: el buscador, las dos fechas y los dos botones no
        // son conjuntos de opciones. Siguen dentro de `#tasks-filters`, que es
        // lo que exige el `hx-include` de todos los controles del panel.
        $tableFiltersContentHtml = trim((string) ob_get_clean());
    ?>
    <?php
        $tableFiltersId = 'tasks-filters';
        $tableFiltersClass = 'hidden w-full min-w-0 overflow-x-hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        $tableFiltersAttributes = [
            'data-core-list-panel' => 'filters',
            'data-core-list-panel-preferences' => 'crm_tasks_filters_expanded_v1',
        ];
        ob_start();
        include __DIR__ . '/partials/core_table_filters_panel.php';
        $coreListSurfaceFiltersHtml = trim((string) ob_get_clean());
    ?>
    <?php endif; ?>

    <?php if ($modo === 'lista'): ?>
        <?php ob_start(); ?>
        <?php if (empty($tasks)): ?>
                            <tr>
                                <td colspan="<?php echo $tasksTableColumnCount; ?>" class="px-6 py-12 text-center">
                                    <div class="max-w-xl mx-auto space-y-3">
                                        <p class="label-mono text-[10px] text-secondary">Sin tareas para los filtros actuales.</p>
                                        <?php if ($showTasksHydrationWarning): ?>
                                            <div class="rounded-xl border border-amber-500/20 bg-amber-500/5 px-4 py-4 text-left">
                                                <p class="font-display font-bold text-amber-700 text-sm">Vista inconsistente detectada</p>
                                                <p class="mt-1 text-sm text-secondary"><?php echo s($tasksHydrationWarningMessage); ?></p>
                                                <p class="mt-2 label-mono text-[10px] text-secondary">Tareas detectadas en bruto: <?php echo $rawTasksDetected; ?></p>
                                                <?php if ($tasksHydrationSample !== []): ?>
                                                    <div class="mt-3 rounded-lg border border-secondary/10 bg-white/60 px-3 py-3">
                                                        <p class="label-mono text-[10px] text-secondary mb-2">Muestra bruta detectada</p>
                                                        <div class="space-y-1.5">
                                                            <?php foreach ($tasksHydrationSample as $sampleTask): ?>
                                                                <?php
                                                                $sampleId = (int) ($sampleTask['id'] ?? 0);
                                                                $sampleTitle = trim((string) ($sampleTask['title'] ?? 'Sin título'));
                                                                $sampleStatus = trim((string) ($sampleTask['status'] ?? 'por_hacer'));
                                                                ?>
                                                                <div class="flex items-center justify-between gap-3 text-sm">
                                                                    <span class="text-primary truncate">#<?php echo $sampleId; ?> · <?php echo s($sampleTitle !== '' ? $sampleTitle : 'Sin título'); ?></span>
                                                                    <span class="label-mono text-[10px] text-secondary whitespace-nowrap"><?php echo s($sampleStatus); ?></span>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                                <div class="mt-3 flex flex-wrap gap-2">
                                                    <button
                                                        type="button"
                                                        hx-get="router.php?view=tareas&modo=lista&reset_view=1&search=&status=&start_date=&due_date=&label_id=0&assignee_id=0&category_id=0&cursor=&cursor_dir=next"
                                                        hx-target="#main-content"
                                                        hx-push-url="admin.php?view=tareas&modo=lista&reset_view=1"
                                                        class="<?php echo ui_button_classes('primary', 'sm'); ?>"
                                                    >Restablecer vista</button>
                                                    <?php if ($debugMode): ?>
                                                        <span class="px-3 py-2 rounded-lg label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">fallback=<?php echo s((string) ($tareasDiag['fallback'] ?? 'none')); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
        <?php else: ?>
            <?php foreach ($tasks as $task): ?>
                                <?php
                                $taskId = (int) ($task['id'] ?? 0);
                                $status = (string) ($task['status'] ?? 'por_hacer');
                                $priority = (string) ($task['priority'] ?? 'media');
                                $statusChip = $statusMeta[$status]['chip'] ?? ui_badge_classes('neutral', 'soft', 'sm');
                                $taskLabels = $task['labels'] ?? [];
                                $taskAssignees = $task['assignees'] ?? [];
                                $taskKind = (string) ($task['task_kind'] ?? 'standard');
                                $isProjectTask = $taskKind === 'project';
                                $subtasksTotal = (int) ($task['subtasks_total'] ?? 0);
                                $subtasksDone = (int) ($task['subtasks_done'] ?? 0);
                                $progressPercent = (int) ($task['progress_percent'] ?? 0);
                                $threadMessageCount = (int) ($task['thread_message_count'] ?? 0);
                                $startAt = (string) ($task['start_at'] ?? '');
                                $dueAt = (string) ($task['due_at'] ?? '');
                                $reminderPolicy = (string) ($task['reminder_policy'] ?? 'inherit');
                                $reminderWindows = (string) ($task['reminder_windows'] ?? '');
                                $reminderTargets = (string) ($task['reminder_targets'] ?? '');
                                $startAtInput = $startAt !== '' ? date('Y-m-d\TH:i', strtotime($startAt)) : '';
                                $dueAtInput = $dueAt !== '' ? date('Y-m-d\TH:i', strtotime($dueAt)) : '';
                                $taskLabelNames = array_values(array_filter(array_map(static fn(array $label): string => trim((string) ($label['name'] ?? '')), $taskLabels)));
                                $taskAssigneeNames = array_values(array_filter(array_map(static fn(array $assignee): string => trim((string) ($assignee['name'] ?? '')), $taskAssignees)));
                                $taskAssigneeDetail = array_values(array_map(static fn(array $assignee): array => [
                                    'id' => (int) ($assignee['user_id'] ?? 0),
                                    'name' => trim((string) ($assignee['name'] ?? 'Usuario')),
                                    'avatar_url' => (string) ($assignee['avatar_url'] ?? ''),
                                    'source' => (string) ($assignee['source'] ?? ''),
                                ], $taskAssignees));
                                $taskAssigneeDetailJson = json_encode($taskAssigneeDetail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
                                $relatedText = 'General';
                                $relatedUrl = '';
                                $relatedEntityType = '';
                                $relatedEntityId = 0;
                                $canHoverRelatedEntity = false;
                                if (!empty($task['prospect_id'])) {
                                    $relatedText = 'Lead: ' . (string) ($task['prospect_name'] ?? '');
                                    $relatedUrl = 'router.php?view=prospectos&modo=detalle&id=' . (int) ($task['prospect_id'] ?? 0);
                                    $relatedEntityType = 'prospect';
                                    $relatedEntityId = (int) ($task['prospect_id'] ?? 0);
                                    $canHoverRelatedEntity = $canViewTaskProspectHoverCards;
                                } elseif (!empty($task['client_id'])) {
                                    $relatedText = 'Cliente: ' . (string) ($task['client_name'] ?? '');
                                    $relatedUrl = 'router.php?view=clientes&modo=detalle&id=' . (int) ($task['client_id'] ?? 0);
                                    $relatedEntityType = 'client';
                                    $relatedEntityId = (int) ($task['client_id'] ?? 0);
                                    $canHoverRelatedEntity = $canViewTaskClientHoverCards;
                                } elseif (trim((string) ($task['related_prospect_name'] ?? '')) !== '') {
                                    $relatedText = 'Lead manual: ' . trim((string) ($task['related_prospect_name'] ?? ''));
                                } elseif (trim((string) ($task['related_client_name'] ?? '')) !== '') {
                                    $relatedText = 'Cliente manual: ' . trim((string) ($task['related_client_name'] ?? ''));
                                }
                                ?>
                                <?php
                                $prioritySort = $priority === 'alta' ? 3 : ($priority === 'media' ? 2 : 1);
                                $taskLabelIdsCsv = implode(',', array_map('intval', $task['label_ids'] ?? []));
                                ?>
                                <tr
                                    class="group hover:bg-neutral/30 transition-all duration-200"
                                    data-core-list-row="<?php echo $taskId; ?>"
                                    data-task-context="1"
                                    data-sort-id="<?php echo (int) $taskId; ?>"
                                    data-sort-due="<?php echo s((string) $dueAt); ?>"
                                    data-sort-priority="<?php echo $prioritySort; ?>"
                                    data-sort-status="<?php echo s($status); ?>"
                                    data-task-label-ids="<?php echo s($taskLabelIdsCsv); ?>"
                                >
                                    <?php if ($canBulkUpdateTasks): ?>
                                    <td data-core-list-column="seleccion" class="px-4 py-3 align-top">
                                        <?php if (!empty($task['can_operate'])): ?>
                                        <input
                                            type="checkbox"
                                            data-core-list-bulk-select
                                            class="<?php echo ui_field_classes('choice'); ?>"
                                            value="<?php echo $taskId; ?>"
                                            aria-label="Seleccionar tarea <?php echo $taskId; ?>"
                                        >
                                        <?php endif; ?>
                                    </td>
                                    <?php endif; ?>
                                    <td data-grid-col="id" data-core-list-column="id" class="px-4 py-3 text-secondary <?php echo !empty($tasksGridView['columns']['id']) ? '' : 'hidden'; ?>"><span data-core-list-cell="identifier"><?php echo $taskId; ?></span></td>
                                    <td data-grid-col="titulo" data-core-list-column="titulo" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['titulo']) ? '' : 'hidden'; ?>">
                                        <div class="flex items-center gap-2">
                                            <p data-core-list-cell="primary" class="text-primary"><?php echo s((string) ($task['title'] ?? '')); ?></p>
                                            <?php if ($threadMessageCount > 0): ?>
                                                <span class="gap-1 <?php echo ui_badge_classes('info', 'soft', 'xs', true); ?>" title="<?php echo $threadMessageCount; ?> mensajes en la conversación">
                                                    <svg aria-hidden="true" class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 3.866-4.03 7-9 7a9.77 9.77 0 01-4.255-.949L3 19l1.425-3.563A6.86 6.86 0 013 12c0-3.866 4.03-7 9-7s9 3.134 9 7z" /></svg>
                                                    <?php echo $threadMessageCount; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($isProjectTask): ?>
                                            <span class="mt-1 <?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Proyecto</span>
                                        <?php endif; ?>
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            <?php foreach (array_slice($taskLabels, 0, 3) as $label): ?>
                                                <?php echo ui_render_label_dot((string) ($label['name'] ?? 'Etiqueta'), (string) ($label['color'] ?? ''), 'xs', '#2563EB'); ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                    <td data-grid-col="inicio" data-core-list-column="inicio" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['inicio']) ? '' : 'hidden'; ?>"><?php if ($startAt !== ''): $startAtTs = strtotime($startAt); ?><div data-core-list-cell="meta" data-core-list-cell-variant="datetime"><p data-core-list-cell="primary"><?php echo s(date('d/m/Y', $startAtTs)); ?></p><p data-core-list-cell="secondary"><?php echo s(date('H:i', $startAtTs)); ?></p></div><?php else: ?><span data-core-list-cell="identifier">-</span><?php endif; ?></td>
                                    <td data-grid-col="limite" data-core-list-column="limite" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['limite']) ? '' : 'hidden'; ?>"><?php if ($dueAt !== ''): $dueAtTs = strtotime($dueAt); ?><div data-core-list-cell="meta" data-core-list-cell-variant="datetime"><p data-core-list-cell="primary"><?php echo s(date('d/m/Y', $dueAtTs)); ?></p><p data-core-list-cell="secondary"><?php echo s(date('H:i', $dueAtTs)); ?></p></div><?php else: ?><span data-core-list-cell="identifier">-</span><?php endif; ?></td>
                                    <td data-grid-col="proceso" data-core-list-column="proceso" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['proceso']) ? '' : 'hidden'; ?>">
                                        <?php if ($isProjectTask): ?>
                                            <div class="w-full max-w-[180px]">
                                                <div class="h-2 rounded-full bg-neutral/60 overflow-hidden">
                                                    <div class="h-full bg-emerald-500" style="width: <?php echo (int) max(0, min(100, $progressPercent)); ?>%;"></div>
                                                </div>
                                                <p class="mt-1 label-mono text-[9px] text-secondary"><?php echo (int) $subtasksDone; ?>/<?php echo (int) $subtasksTotal; ?> subtareas · <?php echo (int) $progressPercent; ?>%</p>
                                            </div>
                                        <?php else: ?>
                                            <span class="<?php echo ui_badge_state_classes('prioridad', $priority, 'dot', 'sm'); ?>">
                                                <?php echo s(ucfirst($priority)); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-grid-col="relacion" data-core-list-column="relacion" class="px-4 py-3 label-mono text-[10px] text-secondary <?php echo !empty($tasksGridView['columns']['relacion']) ? '' : 'hidden'; ?>">
                                        <?php if ($relatedUrl !== ''): ?>
                                            <button
                                                type="button"
                                                hx-get="<?php echo s($relatedUrl); ?>"
                                                hx-target="#main-content"
                                                class="underline decoration-dotted hover:text-primary transition-all"
                                                title="Abrir ficha relacionada"
                                                <?php if ($canHoverRelatedEntity): ?>
                                                data-core-hover-card="1"
                                                data-hover-entity-type="<?php echo s($relatedEntityType); ?>"
                                                data-hover-entity-id="<?php echo (int) $relatedEntityId; ?>"
                                                <?php endif; ?>
                                            ><?php echo s($relatedText); ?></button>
                                        <?php else: ?>
                                            <?php echo s($relatedText); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td data-grid-col="asignado" data-core-list-column="asignado" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['asignado']) ? '' : 'hidden'; ?>">
                                        <?php if (empty($taskAssignees)): ?>
                                            <span class="label-mono text-[9px] text-secondary">Sin asignar</span>
                                        <?php else: ?>
                                            <div class="flex items-center -space-x-2">
                                                <?php foreach (array_slice($taskAssignees, 0, 4) as $assignee): ?>
                                                    <img
                                                        src="<?php echo s((string) ($assignee['avatar_url'] ?? '')); ?>"
                                                        alt="<?php echo s((string) ($assignee['name'] ?? 'Usuario')); ?>"
                                                        title="<?php echo s((string) ($assignee['name'] ?? 'Usuario')); ?><?php echo (string) (($assignee['source'] ?? '') === 'cascada' ? ' (cascada)' : ''); ?>"
                                                        class="w-7 h-7 rounded-xs border border-surface object-cover bg-surface"
                                                        <?php if ($canViewTaskUserHoverCards): ?>
                                                        data-core-hover-card="1"
                                                        data-hover-entity-type="user"
                                                        data-hover-entity-id="<?php echo (int) ($assignee['user_id'] ?? 0); ?>"
                                                        <?php endif; ?>
                                                    >
                                                <?php endforeach; ?>
                                                <?php if (count($taskAssignees) > 4): ?>
                                                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-xs bg-neutral border border-secondary/20 label-mono text-[9px] text-secondary">+<?php echo count($taskAssignees) - 4; ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-grid-col="estado" data-core-list-column="estado" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['estado']) ? '' : 'hidden'; ?>">
                                        <select
                                            name="status"
                                            hx-post="router.php?view=tareas&action=update_status"
                                            hx-vals='{"id": "<?php echo $taskId; ?>"}'
                                            hx-target="#main-content"
                                            hx-trigger="change"
                                            class="appearance-none cursor-pointer outline-hidden <?php echo s($statusChip); ?>"
                                            title="Cambiar estado"
                                        >
                                            <?php foreach ($statusMeta as $stKey => $stMeta): ?>
                                                <option value="<?php echo s($stKey); ?>" <?php echo $status === $stKey ? 'selected' : ''; ?> class="bg-neutral text-primary">
                                                    <?php echo s($stMeta['label'] ?? 'Estado'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td data-grid-col="acciones" data-core-list-column="acciones" class="px-4 py-3 text-right <?php echo !empty($tasksGridView['columns']['acciones']) ? '' : 'hidden'; ?>">
                                        <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                            <button
                                                type="button"
                                                data-task-labels-btn="1"
                                                data-task-id="<?php echo $taskId; ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Etiquetas"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.53 0 1.039.211 1.414.586l7 7a2 2 0 010 2.828l-5.586 5.586a2 2 0 01-2.828 0l-7-7A2 2 0 014 10V5a2 2 0 012-2h1z"></path></svg>
                                            </button>
                                            <button type="button" data-task-media-open="<?php echo $taskId; ?>" data-task-media-id="<?php echo (int) ($task['media_id'] ?? 0); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Archivos de la tarea">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4h6l2 2h8v14H4z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 9h16"></path></svg>
                                            </button>
                                            <button
                                                type="button"
                                                data-task-action="edit"
                                                data-id="<?php echo $taskId; ?>"
                                                data-title="<?php echo s((string) ($task['title'] ?? '')); ?>"
                                                data-description="<?php echo s((string) ($task['description'] ?? '')); ?>"
                                                data-status="<?php echo s($status); ?>"
                                                data-priority="<?php echo s($priority); ?>"
                                                data-start-at="<?php echo s($startAtInput); ?>"
                                                data-due-at="<?php echo s($dueAtInput); ?>"
                                                data-reminder-policy="<?php echo s($reminderPolicy); ?>"
                                                data-reminder-windows="<?php echo s($reminderWindows); ?>"
                                                data-reminder-targets="<?php echo s($reminderTargets); ?>"
                                                data-prospect-id="<?php echo (int) ($task['prospect_id'] ?? 0); ?>"
                                                data-client-id="<?php echo (int) ($task['client_id'] ?? 0); ?>"
                                                data-related-prospect-name="<?php echo s((string) ($task['related_prospect_name'] ?? '')); ?>"
                                                data-related-client-name="<?php echo s((string) ($task['related_client_name'] ?? '')); ?>"
                                                data-category-id="<?php echo (int) ($task['category_id'] ?? 0); ?>"
                                                data-task-kind="<?php echo s($taskKind); ?>"
                                                data-media-id="<?php echo (int) ($task['media_id'] ?? 0); ?>"
                                                data-label-ids="<?php echo s(implode(',', array_map('intval', $task['label_ids'] ?? []))); ?>"
                                                data-assignee-ids="<?php echo s(implode(',', array_map('intval', $task['manual_assignee_ids'] ?? []))); ?>"
                                                data-group-ids="<?php echo s(implode(',', array_map('intval', $task['group_ids'] ?? []))); ?>"
                                                data-can-operate="<?php echo !empty($task['can_operate']) ? '1' : '0'; ?>"
                                                data-label-names="<?php echo s(implode('|', $taskLabelNames)); ?>"
                                                data-assignee-names="<?php echo s(implode('|', $taskAssigneeNames)); ?>"
                                                data-assignees-json="<?php echo s($taskAssigneeDetailJson); ?>"
                                                data-creator-name="<?php echo s((string) ($task['creator_name'] ?? '')); ?>"
                                                data-prospect-name="<?php echo s((string) ($task['prospect_name'] ?? '')); ?>"
                                                data-client-name="<?php echo s((string) ($task['client_name'] ?? '')); ?>"
                                                data-subtasks-total="<?php echo (int) $subtasksTotal; ?>"
                                                data-subtasks-done="<?php echo (int) $subtasksDone; ?>"
                                                data-progress-percent="<?php echo (int) $progressPercent; ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Editar"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                            </button>
                                            <form hx-post="router.php?<?php echo s($filtersQuery); ?>&action=delete" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:queue all" hx-confirm="¿Eliminar esta tarea?" class="inline">
                                                <input type="hidden" name="id" value="<?php echo $taskId; ?>">
                                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
        <?php
        $tasksCursorPrev = '';
        $tasksCursorNext = '';
        $hasTasksPrevCursor = false;
        $hasTasksNextCursor = false;
        if (!empty($tasks)) {
            $firstTask = $tasks[0];
            $lastTask = $tasks[count($tasks) - 1];
            $firstRaw = ((in_array((string)($firstTask['status'] ?? ''), ['completada', 'realizada'])) ? 1 : 0) . '|' . ((string) ($firstTask['created_at'] ?? '')) . '|' . (int) ($firstTask['id'] ?? 0);
            $lastRaw = ((in_array((string)($lastTask['status'] ?? ''), ['completada', 'realizada'])) ? 1 : 0) . '|' . ((string) ($lastTask['created_at'] ?? '')) . '|' . (int) ($lastTask['id'] ?? 0);
            $tasksCursorPrev = rtrim(strtr(base64_encode($firstRaw), '+/', '-_'), '=');
            $tasksCursorNext = rtrim(strtr(base64_encode($lastRaw), '+/', '-_'), '=');
            if ($listCursorMode) {
                if ($listCursorDir === 'next') {
                    $hasTasksNextCursor = $listCursorHasMore ?? false;
                    $hasTasksPrevCursor = true;
                } else {
                    $hasTasksPrevCursor = $listCursorHasMore ?? false;
                    $hasTasksNextCursor = true;
                }
            } else {
                $hasTasksPrevCursor = false;
                $hasTasksNextCursor = count($tasks) >= $listPerPage;
            }
        }
        ?>
        <?php
            $taskLabelFilterOptions = [];
            foreach ($allLabels as $label) {
                $taskLabelId = (int) ($label['id'] ?? 0);
                if ($taskLabelId > 0) {
                    $taskLabelFilterOptions[(string) $taskLabelId] = (string) ($label['name'] ?? 'Etiqueta');
                }
            }
            $taskAssigneeFilterOptions = [];
            foreach ($allUsers as $user) {
                $taskUserId = (int) ($user['id'] ?? 0);
                if ($taskUserId > 0) {
                    $taskAssigneeFilterOptions[(string) $taskUserId] = (string) ($user['name'] ?? 'Usuario');
                }
            }
            $taskCategoryFilterOptions = [];
            foreach ($taskCategories as $category) {
                $taskCategoryId = (int) ($category['id'] ?? 0);
                if ($taskCategoryId > 0 && (int) ($category['is_active'] ?? 0) === 1) {
                    $taskCategoryFilterOptions[(string) $taskCategoryId] = (string) ($category['name'] ?? 'Categoría');
                }
            }
            $taskStatusFilterOptions = [];
            foreach ($statusMeta as $taskStatusKey => $taskStatus) {
                $taskStatusFilterOptions[(string) $taskStatusKey] = (string) ($taskStatus['label'] ?? 'Estado');
            }
            $taskColumns = [
                ...( $canBulkUpdateTasks ? [new ListColumn('seleccion', 'Selección', static fn(array $row): string => '', true, 'center', '', '', false)] : []),
                new ListColumn('id', 'ID', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['id'] ?? true), sortValues: ['desc' => 'id_desc']),
                new ListColumn('titulo', 'Título', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['titulo'] ?? true)),
                new ListColumn('inicio', 'Fecha inicio', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['inicio'] ?? true)),
                new ListColumn('limite', 'Fecha límite', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['limite'] ?? true), sortValues: ['asc' => 'due_asc']),
                new ListColumn('proceso', 'Proceso', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['proceso'] ?? true)),
                new ListColumn('relacion', 'Relacionado con', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['relacion'] ?? true)),
                new ListColumn('asignado', 'Asignado a', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['asignado'] ?? true)),
                new ListColumn('estado', 'Estado', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['estado'] ?? true), sortValues: ['asc' => 'status_asc']),
                new ListColumn('acciones', 'Acciones', static fn(array $row): string => '', (bool) ($tasksGridView['columns']['acciones'] ?? true), 'right'),
            ];
            $coreListDefinition = new ListDefinition(
                'tareas',
                'Tareas',
                $taskColumns,
                [
                    new ListFilter('status', 'Estado', 'select', $taskStatusFilterOptions),
                    new ListFilter('start_date', 'Fecha inicio', 'date'),
                    new ListFilter('due_date', 'Fecha límite', 'date'),
                    new ListFilter('label_id', 'Etiqueta', 'select', $taskLabelFilterOptions),
                    new ListFilter('assignee_id', 'Asignado', 'select', $taskAssigneeFilterOptions),
                    new ListFilter('category_id', 'Categoría', 'select', $taskCategoryFilterOptions),
                ],
                search: ListSearch::server('search', 'Buscar por título, proceso o relación...', ['title', 'description', 'prospect.name', 'client.name'], 350),
                sort: new ListSort($taskSortOptions, 'id_desc'),
                pagination: ListPagination::cursor([50, 100, 200], 100),
                navigation: new ListNavigation('router.php?view=tareas&modo=lista', 'admin.php?view=tareas&modo=lista'),
                surface: new ListSurface('tareas', 'tasks-grid-columns-v2', contractVersion: 'v2')
            );
            $coreListState = new ListState(
                search: $search,
                filters: [
                    'status' => $statusFilter,
                    'start_date' => $startDateFilter,
                    'due_date' => $dueDateFilter,
                    'label_id' => $labelFilter > 0 ? (string) $labelFilter : '',
                    'assignee_id' => $assigneeFilter > 0 ? (string) $assigneeFilter : '',
                    'category_id' => $categoryFilter > 0 ? (string) $categoryFilter : '',
                ],
                sort: $taskSort,
                perPage: $listPerPage,
                cursor: $listCursorMode ? $listCursor : '',
                cursorDirection: $listCursorDir
            );
            $coreListResult = new ListResult(
                $tasks,
                max(count($tasks), count($tasks) + ($hasTasksNextCursor ? 1 : 0)),
                'Sin tareas para los filtros actuales.',
                $hasTasksNextCursor,
                $hasTasksNextCursor ? $tasksCursorNext : '',
                $hasTasksPrevCursor ? $tasksCursorPrev : ''
            );
            ob_start();
        ?>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Estado</span><select name="status" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="">Todos los estados</option><?php foreach ($statusMeta as $statusKey => $meta): ?><option value="<?php echo s($statusKey); ?>" <?php echo $statusFilter === $statusKey ? 'selected' : ''; ?>><?php echo s((string) ($meta['label'] ?? 'Estado')); ?></option><?php endforeach; ?></select></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Fecha inicio</span><input class="<?php echo ui_field_classes('text'); ?> mt-1" type="text" name="start_date" value="<?php echo s($startDateFilter); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Fecha inicio" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" ></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Fecha límite</span><input class="<?php echo ui_field_classes('text'); ?> mt-1" type="text" name="due_date" value="<?php echo s($dueDateFilter); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Fecha límite" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" ></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Etiqueta</span><select name="label_id" data-core-select class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="">Todas las etiquetas</option><?php foreach ($allLabels as $label): $taskLabelId = (int) ($label['id'] ?? 0); ?><option value="<?php echo $taskLabelId; ?>" <?php echo $labelFilter === $taskLabelId ? 'selected' : ''; ?>><?php echo s((string) ($label['name'] ?? 'Etiqueta')); ?></option><?php endforeach; ?></select></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Asignado</span><select name="assignee_id" data-core-select class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="">Todos los asignados</option><?php foreach ($allUsers as $user): $taskUserId = (int) ($user['id'] ?? 0); ?><option value="<?php echo $taskUserId; ?>" <?php echo $assigneeFilter === $taskUserId ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option><?php endforeach; ?></select></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Categoría</span><select name="category_id" data-core-select class="mt-1 <?php echo ui_field_classes('select'); ?>"><option value="">Todas las categorías</option><?php foreach ($taskCategories as $category): if ((int) ($category['is_active'] ?? 0) !== 1) continue; $taskCategoryId = (int) ($category['id'] ?? 0); ?><option value="<?php echo $taskCategoryId; ?>" <?php echo $categoryFilter === $taskCategoryId ? 'selected' : ''; ?>><?php echo s((string) ($category['name'] ?? 'Categoría')); ?></option><?php endforeach; ?></select></label>
        <?php
            $coreListFilterControlsHtml = trim((string) ob_get_clean());
            ob_start();
            if ($canBulkUpdateTasks):
        ?>
            <label class="inline-flex h-10 items-center gap-2 rounded-md border border-secondary/20 bg-surface px-3 label-mono text-[10px] text-primary">
                <input type="checkbox" data-core-list-bulk-select-all class="<?php echo ui_field_classes('choice'); ?>">
                Seleccionar página
            </label>
        <?php
            endif;
            $coreListModeNavHtml = trim((string) ob_get_clean());
            ob_start();
            if ($canBulkUpdateTasks):
        ?>
            <section data-core-list-bulk-bar class="hidden rounded-2xl border border-secondary/15 bg-surface p-4">
                <form data-tasks-bulk-status-form="1" class="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
                    <div>
                        <p class="label-mono text-[10px] text-secondary uppercase">Acciones masivas</p>
                        <p class="mt-1 text-sm text-primary"><span data-core-list-bulk-count>0</span> tareas seleccionadas</p>
                    </div>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <label class="block min-w-[220px]">
                            <span class="label-mono text-[10px] text-secondary uppercase">Cambiar estado a</span>
                            <select name="status" required class="mt-2 <?php echo ui_field_classes('select'); ?>">
                                <option value="">Selecciona un estado</option>
                                <?php foreach ($statusMeta as $statusKey => $meta): ?>
                                    <option value="<?php echo s($statusKey); ?>"><?php echo s((string) ($meta['label'] ?? 'Estado')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Aplicar cambios</button>
                    </div>
                </form>
            </section>
        <?php
            endif;
            $coreListFeedbackHtml = trim((string) ob_get_clean());
            $coreListUtilityActionsHtml = '<button type="button" data-task-labels-open="1" class="' . ui_button_classes('secondary', 'md') . '">Etiquetas</button>';
            // CRMUI-040: 9 columnas (incl. avatares y estado editable); tras compactar id/fecha-hora el
            // ancho mínimo de confort baja a 880px y ya no crece a 1200px en pantallas grandes.
            $coreListTableClass = 'w-full min-w-[880px] text-left border-collapse';
            $coreListTableBodyAttributes = ['id' => 'tasks-grid-body', 'data-auto-animate' => '1'];
            $coreListSurfaceExtraAttributes = [
                'data-core-list-bulk-total' => (string) count($tasks),
                'data-tasks-bulk-status-url' => 'router.php?view=tareas&action=bulk_update_status&ajax=1',
                'data-tasks-bulk-reload-url' => 'router.php?' . $filtersQuery,
                'data-tasks-bulk-reload-push-url' => 'admin.php?' . $filtersQuery,
            ];
            include __DIR__ . '/partials/core_list_complete.php';
        ?>
    <?php elseif ($modo === 'plan'): ?>
        <?php
        $timelineStartTs = null;
        $timelineEndTs = null;
        foreach ($tasks as $task) {
            $startRaw = trim((string) ($task['start_at'] ?? ''));
            $dueRaw = trim((string) ($task['due_at'] ?? ''));
            $startTs = $startRaw !== '' ? strtotime($startRaw) : false;
            $dueTs = $dueRaw !== '' ? strtotime($dueRaw) : false;
            if ($startTs === false && $dueTs === false) {
                continue;
            }
            if ($startTs === false) {
                $startTs = $dueTs;
            }
            if ($dueTs === false) {
                $dueTs = $startTs;
            }
            if ($startTs > $dueTs) {
                [$startTs, $dueTs] = [$dueTs, $startTs];
            }
            if ($timelineStartTs === null || $startTs < $timelineStartTs) {
                $timelineStartTs = $startTs;
            }
            if ($timelineEndTs === null || $dueTs > $timelineEndTs) {
                $timelineEndTs = $dueTs;
            }
        }
        if ($timelineStartTs === null || $timelineEndTs === null) {
            $timelineStartTs = strtotime(date('Y-m-d 00:00:00'));
            $timelineEndTs = strtotime('+14 days', $timelineStartTs);
        }
        $timelineStartTs = strtotime('-1 day', $timelineStartTs);
        $timelineEndTs = strtotime('+1 day', $timelineEndTs);
        $totalSpan = max(1, $timelineEndTs - $timelineStartTs);
        ?>
        <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto min-w-0">
            <div class="min-w-[840px] lg:min-w-[960px]">
                <div class="grid grid-cols-[280px_1fr] lg:grid-cols-[360px_1fr] border-b border-secondary/10">
                    <div class="px-4 py-3 label-mono text-[10px] text-secondary">Tarea</div>
                    <div class="px-4 py-3">
                        <div class="grid grid-cols-7 gap-2">
                            <?php for ($d = 0; $d <= 6; $d++): ?>
                                <?php
                                $tickTs = $timelineStartTs + (int) floor(($d / 6) * $totalSpan);
                                ?>
                                <div class="label-mono text-[10px] text-secondary"><?php echo s(date('d/m', $tickTs)); ?></div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
                <?php if (empty($tasks)): ?>
                    <div class="px-6 py-10 label-mono text-[10px] text-secondary text-center">Sin tareas para mostrar en la vista plan.</div>
                <?php else: ?>
                    <?php foreach ($tasks as $task): ?>
                        <?php
                        $startRaw = trim((string) ($task['start_at'] ?? ''));
                        $dueRaw = trim((string) ($task['due_at'] ?? ''));
                        $startTs = $startRaw !== '' ? strtotime($startRaw) : false;
                        $dueTs = $dueRaw !== '' ? strtotime($dueRaw) : false;
                        if ($startTs === false && $dueTs === false) {
                            $startTs = strtotime((string) ($task['created_at'] ?? 'now')) ?: time();
                            $dueTs = $startTs;
                        } elseif ($startTs === false) {
                            $startTs = $dueTs;
                        } elseif ($dueTs === false) {
                            $dueTs = $startTs;
                        }
                        if ($startTs > $dueTs) {
                            [$startTs, $dueTs] = [$dueTs, $startTs];
                        }
                        $leftPct = (($startTs - $timelineStartTs) / $totalSpan) * 100;
                        $widthPct = max(1.2, (($dueTs - $startTs) / $totalSpan) * 100);
                        $leftPct = max(0, min(98, $leftPct));
                        $widthPct = max(1.2, min(100 - $leftPct, $widthPct));
                        $statusKey = (string) ($task['status'] ?? 'por_hacer');
                        $barClass = 'bg-amber-500';
                        $columnClass = (string) ($statusMeta[$statusKey]['column'] ?? '');
                        if (str_contains($columnClass, 'blue')) {
                            $barClass = 'bg-blue-500';
                        } elseif (str_contains($columnClass, 'fuchsia')) {
                            $barClass = 'bg-fuchsia-500';
                        } elseif (str_contains($columnClass, 'emerald')) {
                            $barClass = 'bg-emerald-500';
                        }
                        ?>
                        <div class="grid grid-cols-[280px_1fr] lg:grid-cols-[360px_1fr] border-b border-secondary/10">
                            <div class="px-4 py-3">
                                <p class="font-semibold text-primary"><?php echo s((string) ($task['title'] ?? '')); ?></p>
                                <p class="label-mono text-[9px] text-secondary">
                                    Inicio: <?php echo $startRaw !== '' ? s(date('d/m/Y', (int) $startTs)) : '-'; ?> ·
                                    Limite: <?php echo $dueRaw !== '' ? s(date('d/m/Y', (int) $dueTs)) : '-'; ?>
                                </p>
                            </div>
                            <div class="px-4 py-3">
                                <div class="relative h-8 rounded-md bg-neutral/40 border border-secondary/10 group">
                                    <div class="absolute top-1/2 -translate-y-1/2 h-3 rounded-xs <?php echo s($barClass); ?>" style="left: <?php echo s(number_format($leftPct, 3, '.', '')); ?>%; width: <?php echo s(number_format($widthPct, 3, '.', '')); ?>%;"></div>
                                    <div class="hidden group-hover:block absolute -top-24 left-1/2 -translate-x-1/2 z-20 w-max max-w-[320px] px-3 py-2 rounded-md bg-primary text-white text-[10px] label-mono shadow-lg pointer-events-none">
                                        <p class="font-semibold"><?php echo s((string) ($task['title'] ?? 'Tarea')); ?></p>
                                        <p>Estado: <?php echo s((string) ($statusMeta[$statusKey]['label'] ?? ucfirst($statusKey))); ?></p>
                                        <p>Inicio: <?php echo s(date('d/m/Y H:i', (int) $startTs)); ?></p>
                                        <p>Limite: <?php echo s(date('d/m/Y H:i', (int) $dueTs)); ?></p>
                                        <p>Duracion: <?php echo s((string) max(1, (int) ceil(((int) $dueTs - (int) $startTs) / 86400))); ?> dia(s)</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 xl:grid-cols-4 gap-4" id="kanban-board">
            <?php foreach ($statusMeta as $statusKey => $meta): ?>
                <section class="rounded-lg border <?php echo s((string) ($meta['column'] ?? 'border-secondary/20 bg-surface')); ?> p-3 min-h-[360px]" data-kanban-column="1" data-status="<?php echo s($statusKey); ?>">
                    <header class="flex items-center justify-between mb-4 px-3 py-2 rounded-md <?php echo s($meta['header'] ?? ''); ?> shadow-xs">
                        <h3 class="font-display font-semibold text-sm"><?php echo s($meta['label']); ?></h3>
                        <span class="inline-flex px-2 py-0.5 rounded-xs label-mono text-[10px] <?php echo s($meta['count'] ?? 'bg-white/20'); ?>"><?php echo (int) ($statusCounters[$statusKey] ?? 0); ?></span>
                    </header>
                    <div class="space-y-3">
                        <?php foreach ($tasksByStatus[$statusKey] as $task): ?>
                            <?php
                            $taskId = (int) ($task['id'] ?? 0);
                            $priority = (string) ($task['priority'] ?? 'media');
                            $taskAssignees = $task['assignees'] ?? [];
                            $taskLabels = $task['labels'] ?? [];
                            $taskKind = (string) ($task['task_kind'] ?? 'standard');
                            $isProjectTask = $taskKind === 'project';
                            $subtasksTotal = (int) ($task['subtasks_total'] ?? 0);
                            $subtasksDone = (int) ($task['subtasks_done'] ?? 0);
                            $progressPercent = (int) ($task['progress_percent'] ?? 0);
                            $threadMessageCount = (int) ($task['thread_message_count'] ?? 0);
                            $startAt = (string) ($task['start_at'] ?? '');
                            $dueAt = (string) ($task['due_at'] ?? '');
                            $reminderPolicy = (string) ($task['reminder_policy'] ?? 'inherit');
                            $reminderWindows = (string) ($task['reminder_windows'] ?? '');
                            $reminderTargets = (string) ($task['reminder_targets'] ?? '');
                            $startAtInput = $startAt !== '' ? date('Y-m-d\TH:i', strtotime($startAt)) : '';
                            $dueAtInput = $dueAt !== '' ? date('Y-m-d\TH:i', strtotime($dueAt)) : '';
                            $taskLabelNames = array_values(array_filter(array_map(static fn(array $label): string => trim((string) ($label['name'] ?? '')), $taskLabels)));
                            $taskAssigneeNames = array_values(array_filter(array_map(static fn(array $assignee): string => trim((string) ($assignee['name'] ?? '')), $taskAssignees)));
                            $taskAssigneeDetail = array_values(array_map(static fn(array $assignee): array => [
                                'id' => (int) ($assignee['user_id'] ?? 0),
                                'name' => trim((string) ($assignee['name'] ?? 'Usuario')),
                                'avatar_url' => (string) ($assignee['avatar_url'] ?? ''),
                                'source' => (string) ($assignee['source'] ?? ''),
                            ], $taskAssignees));
                            $taskAssigneeDetailJson = json_encode($taskAssigneeDetail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
                            ?>
                            <article
                                draggable="true"
                                data-kanban-card="1"
                                data-task-context="1"
                                data-task-id="<?php echo $taskId; ?>"
                                data-task-status="<?php echo s((string) ($task['status'] ?? 'por_hacer')); ?>"
                                class="rounded-md border border-secondary/20 bg-surface shadow-xs p-3 space-y-2 cursor-grab active:cursor-grabbing hover:border-secondary/40 transition-colors"
                            >
                                <?php
                                $meses_es = ['Jan'=>'Ene', 'Feb'=>'Feb', 'Mar'=>'Mar', 'Apr'=>'Abr', 'May'=>'May', 'Jun'=>'Jun', 'Jul'=>'Jul', 'Aug'=>'Ago', 'Sep'=>'Sep', 'Oct'=>'Oct', 'Nov'=>'Nov', 'Dec'=>'Dic'];
                                $priorityColor = 'text-secondary/70';
                                if (strtolower($priority) === 'alta') $priorityColor = 'text-red-500';
                                elseif (strtolower($priority) === 'media') $priorityColor = 'text-amber-500';
                                elseif (strtolower($priority) === 'baja') $priorityColor = 'text-blue-500';
                                ?>
                                <div class="flex items-start justify-between gap-2 mb-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <?php if ($startAt !== ''): ?>
                                            <?php $startDateText = strtr(date('j M', strtotime($startAt)), $meses_es); ?>
                                            <div class="flex items-center gap-1 label-mono text-[9px] text-secondary/70 bg-secondary/5 px-1.5 py-0.5 rounded-xs" title="Fecha de inicio">
                                                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                <span><?php echo s($startDateText); ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($isProjectTask): ?>
                                            <span class="<?php echo ui_badge_classes('info', 'soft', 'xs'); ?>">Proyecto</span>
                                        <?php endif; ?>
                                        <?php if ($threadMessageCount > 0): ?>
                                            <span class="shrink-0 gap-1 <?php echo ui_badge_classes('info', 'soft', 'xs'); ?>" title="<?php echo $threadMessageCount; ?> mensajes">
                                                <svg aria-hidden="true" class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 3.866-4.03 7-9 7a9.77 9.77 0 01-4.255-.949L3 19l1.425-3.563A6.86 6.86 0 013 12c0-3.866 4.03-7 9-7s9 3.134 9 7z" /></svg>
                                                <?php echo $threadMessageCount; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <button
                                        type="button"
                                        data-task-action="edit"
                                        data-id="<?php echo $taskId; ?>"
                                        data-title="<?php echo s((string) ($task['title'] ?? '')); ?>"
                                        data-description="<?php echo s((string) ($task['description'] ?? '')); ?>"
                                        data-status="<?php echo s((string) ($task['status'] ?? 'por_hacer')); ?>"
                                        data-priority="<?php echo s($priority); ?>"
                                        data-start-at="<?php echo s($startAtInput); ?>"
                                        data-due-at="<?php echo s($dueAtInput); ?>"
                                        data-reminder-policy="<?php echo s($reminderPolicy); ?>"
                                        data-reminder-windows="<?php echo s($reminderWindows); ?>"
                                        data-reminder-targets="<?php echo s($reminderTargets); ?>"
                                        data-prospect-id="<?php echo (int) ($task['prospect_id'] ?? 0); ?>"
                                        data-client-id="<?php echo (int) ($task['client_id'] ?? 0); ?>"
                                        data-related-prospect-name="<?php echo s((string) ($task['related_prospect_name'] ?? '')); ?>"
                                        data-related-client-name="<?php echo s((string) ($task['related_client_name'] ?? '')); ?>"
                                        data-category-id="<?php echo (int) ($task['category_id'] ?? 0); ?>"
                                        data-task-kind="<?php echo s($taskKind); ?>"
                                        data-media-id="<?php echo (int) ($task['media_id'] ?? 0); ?>"
                                        data-label-ids="<?php echo s(implode(',', array_map('intval', $task['label_ids'] ?? []))); ?>"
                                        data-assignee-ids="<?php echo s(implode(',', array_map('intval', $task['manual_assignee_ids'] ?? []))); ?>"
                                        data-group-ids="<?php echo s(implode(',', array_map('intval', $task['group_ids'] ?? []))); ?>"
                                        data-can-operate="<?php echo !empty($task['can_operate']) ? '1' : '0'; ?>"
                                        data-label-names="<?php echo s(implode('|', $taskLabelNames)); ?>"
                                        data-assignee-names="<?php echo s(implode('|', $taskAssigneeNames)); ?>"
                                        data-assignees-json="<?php echo s($taskAssigneeDetailJson); ?>"
                                        data-creator-name="<?php echo s((string) ($task['creator_name'] ?? '')); ?>"
                                        data-prospect-name="<?php echo s((string) ($task['prospect_name'] ?? '')); ?>"
                                        data-client-name="<?php echo s((string) ($task['client_name'] ?? '')); ?>"
                                        data-subtasks-total="<?php echo (int) $subtasksTotal; ?>"
                                        data-subtasks-done="<?php echo (int) $subtasksDone; ?>"
                                        data-progress-percent="<?php echo (int) $progressPercent; ?>"
                                        class="<?php echo ui_button_classes('ghost', 'sm', true); ?>"
                                        title="Editar"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                    </button>
                                </div>
                                <p class="text-sm font-semibold text-primary leading-snug"><?php echo s((string) ($task['title'] ?? '')); ?></p>

                                <?php if (!empty($taskLabels)): ?>
                                    <div class="flex flex-wrap gap-1">
                                        <?php foreach (array_slice($taskLabels, 0, 2) as $label): ?>
                                            <?php echo ui_render_label_dot((string) ($label['name'] ?? 'Etiqueta'), (string) ($label['color'] ?? ''), 'xs', '#2563EB'); ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="flex items-center flex-wrap gap-x-3 gap-y-1 pt-1">
                                    <div class="flex items-center gap-1 label-mono text-[9px] text-secondary/70" title="ID">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                        <span><?php echo $taskId; ?></span>
                                    </div>
                                    <div class="flex items-center gap-1 label-mono text-[9px] <?php echo s($priorityColor); ?>" title="Prioridad">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9"></path></svg>
                                        <span class="capitalize"><?php echo s($priority); ?></span>
                                    </div>
                                    <?php if ($dueAt !== ''): ?>
                                        <?php 
                                            $dueDateText = strtr(date('j M', strtotime($dueAt)), $meses_es);
                                            $isOverdue = strtotime($dueAt) < time();
                                            $dueColor = $isOverdue ? 'text-red-500 font-medium' : 'text-emerald-600';
                                        ?>
                                        <div class="flex items-center gap-1 label-mono text-[9px] <?php echo $dueColor; ?>" title="Límite">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                            <span><?php echo s($dueDateText); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isProjectTask): ?>
                                    <div class="space-y-1">
                                        <div class="h-1.5 rounded-full bg-neutral/60 overflow-hidden">
                                            <div class="h-full bg-emerald-500" style="width: <?php echo (int) max(0, min(100, $progressPercent)); ?>%;"></div>
                                        </div>
                                        <p class="label-mono text-[9px] text-secondary"><?php echo (int) $subtasksDone; ?>/<?php echo (int) $subtasksTotal; ?> subtareas</p>
                                    </div>
                                <?php endif; ?>
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center -space-x-2">
                                        <?php foreach (array_slice($taskAssignees, 0, 3) as $assignee): ?>
                                            <img
                                                src="<?php echo s((string) ($assignee['avatar_url'] ?? '')); ?>"
                                                alt="<?php echo s((string) ($assignee['name'] ?? 'Usuario')); ?>"
                                                title="<?php echo s((string) ($assignee['name'] ?? 'Usuario')); ?><?php echo (string) (($assignee['source'] ?? '') === 'cascada' ? ' (cascada)' : ''); ?>"
                                                class="w-6 h-6 rounded-xs border border-surface object-cover bg-surface"
                                                <?php if ($canViewTaskUserHoverCards): ?>
                                                data-core-hover-card="1"
                                                data-hover-entity-type="user"
                                                data-hover-entity-id="<?php echo (int) ($assignee['user_id'] ?? 0); ?>"
                                                <?php endif; ?>
                                            >
                                        <?php endforeach; ?>
                                    </div>
                                    <form hx-post="router.php?<?php echo s($filtersQuery); ?>&action=delete" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:queue all" hx-confirm="¿Eliminar esta tarea?" class="inline">
                                        <input type="hidden" name="id" value="<?php echo $taskId; ?>">
                                        <button type="submit" class="<?php echo ui_button_classes('ghost', 'sm', true); ?>" title="Eliminar">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7"></path></svg>
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </section>
</div>

<datalist id="task-prospect-suggestions">
    <?php foreach ($taskProspectById as $prospectLabel): ?>
        <option value="<?php echo s((string) $prospectLabel); ?>"></option>
    <?php endforeach; ?>
</datalist>
<datalist id="task-client-suggestions">
    <?php foreach ($taskClientById as $clientLabel): ?>
        <option value="<?php echo s((string) $clientLabel); ?>"></option>
    <?php endforeach; ?>
</datalist>
<input id="task-media-quick-id" type="hidden" value="">
<script id="task-lookup-data" type="application/json"><?php
    echo (string) json_encode([
        'prospect_by_id' => $taskProspectById,
        'prospect_by_label' => $taskProspectByLabel,
        'client_by_id' => $taskClientById,
        'client_by_label' => $taskClientByLabel,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?></script>

<div id="task-modal" class="hidden fixed inset-0 z-[80]">
    <div id="task-modal-backdrop" class="absolute inset-0 bg-primary/45"></div>
    <div id="task-modal-shell" class="relative h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div id="task-modal-card" class="w-full max-w-none sm:max-w-5xl h-[100dvh] sm:h-auto sm:max-h-[92vh] rounded-none sm:rounded-lg border border-secondary/20 bg-surface shadow-xl overflow-y-auto">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                <h3 id="task-modal-title" class="text-xl font-display font-bold tracking-tight text-primary uppercase">Nueva tarea</h3>
                <button type="button" id="task-modal-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <div id="task-view-panel" class="hidden p-6 space-y-5">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="rounded-md border border-secondary/20 bg-neutral/20 px-4 py-3">
                        <p class="label-mono text-[9px] text-secondary uppercase">Tarea</p>
                        <p id="task-view-title" class="text-base font-semibold text-primary mt-1">-</p>
                        <p id="task-view-description" class="text-xs text-secondary mt-1 whitespace-pre-wrap break-words">Sin descripción.</p>
                    </div>
                    <div class="rounded-md border border-secondary/20 bg-neutral/20 px-4 py-3">
                        <p class="label-mono text-[9px] text-secondary uppercase">Estado y prioridad</p>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <span id="task-view-status" class="<?php echo ui_badge_classes('neutral', 'dot', 'sm'); ?>">-</span>
                            <span id="task-view-priority" class="<?php echo ui_badge_classes('neutral', 'dot', 'sm'); ?>">-</span>
                        </div>
                        <p id="task-view-created-by" class="label-mono text-[9px] text-secondary mt-2">Creada por: -</p>
                    </div>
                    <div class="rounded-md border border-secondary/20 bg-neutral/20 px-4 py-3">
                        <p class="label-mono text-[9px] text-secondary uppercase">Fechas</p>
                        <p id="task-view-start" class="text-xs text-primary mt-2">Inicio: -</p>
                        <p id="task-view-due" class="text-xs text-primary mt-1">Límite: -</p>
                    </div>
                    <div class="rounded-md border border-secondary/20 bg-neutral/20 px-4 py-3">
                        <p class="label-mono text-[9px] text-secondary uppercase">Relación</p>
                        <p id="task-view-related" class="text-xs text-primary mt-2">General</p>
                        <button
                            type="button"
                            id="task-view-related-open"
                            class="hidden mt-2 <?php echo ui_button_classes('secondary', 'sm'); ?>"
                        >Abrir ficha</button>
                        <div id="task-view-labels" class="mt-2 flex flex-wrap gap-1"></div>
                    </div>
                </div>

                <div class="rounded-md border border-secondary/20 bg-neutral/20 px-4 py-3">
                    <p class="label-mono text-[9px] text-secondary uppercase mb-2">Miembros</p>
                    <div id="task-view-assignees" class="flex flex-wrap gap-2"></div>
                </div>

                <div id="task-view-subtasks-panel" class="hidden rounded-md border border-secondary/20 bg-neutral/20 px-4 py-3 space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <p class="label-mono text-[9px] text-secondary uppercase">Subtareas del proyecto</p>
                        <span id="task-view-progress" class="label-mono text-[10px] text-secondary">0%</span>
                    </div>
                    <div class="h-2 rounded-full bg-surface overflow-hidden">
                        <div id="task-view-progress-bar" class="h-full bg-emerald-500" style="width:0%"></div>
                    </div>
                    <form id="task-subtask-form" class="grid grid-cols-[1fr_auto] gap-2">
                        <input id="task-subtask-title" type="text" maxlength="255" placeholder="Añadir subtarea..." class="<?php echo ui_field_classes('text'); ?>">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Añadir</button>
                    </form>
                    <div id="task-view-subtasks-list" data-auto-animate="1" class="space-y-2"></div>
                </div>

                <div class="rounded-md border border-secondary/20 bg-neutral/20 px-4 py-3 space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <p class="label-mono text-[9px] text-secondary uppercase">Conversación</p>
                        <button type="button" id="task-view-complete" class="px-3 py-2 rounded-md bg-emerald-600 text-white label-mono text-[10px] uppercase tracking-tight hover:bg-emerald-700 transition-colors">Completar ahora</button>
                    </div>
                    <div id="task-thread-list" class="max-h-[220px] overflow-y-auto space-y-2 pr-1"></div>
                    <form id="task-thread-form" class="grid grid-cols-[40px_1fr] sm:grid-cols-[40px_1fr_auto] gap-2 items-end">
                        <img src="<?php echo s($currentTaskUserAvatarUrl); ?>" alt="<?php echo s($currentTaskUserName); ?>" class="w-10 h-10 rounded-xs border border-secondary/20 object-cover bg-surface">
                        <textarea id="task-thread-message" rows="2" maxlength="1200" placeholder="Escribe un mensaje para el equipo..." class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                        <div class="col-span-2 sm:col-span-1 flex flex-col sm:flex-row gap-2">
                            <button type="submit" id="task-thread-send" class="<?php echo ui_button_classes('primary', 'md'); ?> crm-mobile-fill">Enviar</button>
                        </div>
                    </form>
                </div>
            </div>

            <form id="task-modal-form" data-task-endpoint="router.php?<?php echo s($filtersQuery); ?>&action=create" class="p-4 sm:p-6 grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-3">
                <input type="hidden" name="id" id="task-id">
                <input type="hidden" name="category_id" id="task-category-id" value="0">

                <div class="md:col-span-2">
                    <label class="<?php echo ui_field_label_classes(); ?>">Titulo</label>
                    <input id="task-title" type="text" name="title" required class="<?php echo ui_field_classes('text'); ?>">
                </div>

                <div class="md:col-span-2">
                    <div class="flex crm-mobile-row items-center justify-between gap-2">
                        <label class="<?php echo ui_field_label_classes(); ?>">Descripcion</label>
                    </div>
                    <div id="task-description-editor" class="<?php echo ui_field_classes('textarea'); ?> min-h-[6.5rem]"></div>
                    <input id="task-description" type="hidden" name="description" value="">
                    <input id="task-description-json" type="hidden" value="">
                    <textarea id="task-description-fallback" rows="4" class="hidden mt-2 <?php echo ui_field_classes('textarea'); ?>" placeholder="Describe la tarea..."></textarea>
                </div>

                <div class="md:col-span-2">
                    <label class="<?php echo ui_field_label_classes(); ?>">Medios (opcional)</label>
                    <input id="task-media-id" type="hidden" name="media_id">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="task-media-pick" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Gestionar archivos</button>
                        <button type="button" id="task-media-clear" class="hidden <?php echo ui_button_classes('secondary', 'sm'); ?>">Quitar vínculo</button>
                        <span id="task-media-selected" class="text-xs text-secondary">Guarda primero la tarea para adjuntar archivos.</span>
                    </div>
                </div>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Tipo</label>
                    <select id="task-kind" name="task_kind" data-core-select data-core-select-placeholder="Tipo de tarea" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="standard">Tarea</option>
                        <option value="project">Proyecto</option>
                    </select>
                </div>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Estado</label>
                    <select id="task-status" name="status" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($statusMeta as $statusKey => $meta): ?>
                            <option value="<?php echo s($statusKey); ?>"><?php echo s($meta['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Prioridad</label>
                    <select id="task-priority" name="priority" data-core-select data-core-select-placeholder="Prioridad" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="baja">Baja</option>
                        <option value="media" selected>Media</option>
                        <option value="alta">Alta</option>
                    </select>
                </div>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Fecha inicio</label>
                    <input id="task-start-at" type="text" name="start_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Inicio" class="<?php echo ui_field_classes('text'); ?>">
                </div>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Fecha limite</label>
                    <input id="task-due-at" type="text" name="due_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="+1h,+1d,+7d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Vence" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <?php if ($hasTaskReminderPolicy): ?>
                    <div>
                        <label class="<?php echo ui_field_label_classes(); ?>">Recordatorios</label>
                        <select id="task-reminder-policy" name="reminder_policy" data-core-select data-core-select-placeholder="Recordatorios" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="inherit">Global del tenant</option>
                            <option value="custom">Personalizado</option>
                            <option value="none">Sin recordatorios</option>
                        </select>
                    </div>
                <?php endif; ?>
                <?php if ($hasTaskReminderWindows): ?>
                    <div id="task-reminder-windows-wrap">
                        <label class="<?php echo ui_field_label_classes(); ?>">Ventanas</label>
                        <input id="task-reminder-windows" type="text" name="reminder_windows" placeholder="1d,1h,30m" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                <?php endif; ?>
                <?php if ($hasTaskReminderTargets): ?>
                    <div class="md:col-span-2" id="task-reminder-targets-wrap">
                        <label class="<?php echo ui_field_label_classes(); ?>">Destinatarios del recordatorio</label>
                        <input id="task-reminder-targets-search" type="text" placeholder="Buscar y añadir destinatarios..." class="mb-2 <?php echo ui_field_classes('text'); ?>">
                        <select id="task-reminder-targets" name="reminder_targets[]" multiple class="hidden <?php echo ui_field_classes('select'); ?>">
                            <option value="assignees">Asignados</option>
                            <option value="creator">Creador</option>
                            <option value="client_staff">Staff del cliente</option>
                        </select>
                    </div>
                <?php endif; ?>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Lead (opcional)</label>
                    <input id="task-prospect-id" type="hidden" name="prospect_id">
                    <input id="task-related-prospect-name" type="hidden" name="related_prospect_name">
                    <input id="task-prospect-search" type="text" list="task-prospect-suggestions" autocomplete="off" placeholder="Buscar o escribir lead..." class="<?php echo ui_field_classes('text'); ?>">
                    <p class="<?php echo ui_field_help_classes(); ?>">Sugiere leads reales al escribir, pero también acepta uno manual si aún no existe.</p>
                </div>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Cliente (opcional)</label>
                    <input id="task-client-id" type="hidden" name="client_id">
                    <input id="task-related-client-name" type="hidden" name="related_client_name">
                    <input id="task-client-search" type="text" list="task-client-suggestions" autocomplete="off" placeholder="Buscar o escribir cliente..." class="<?php echo ui_field_classes('text'); ?>">
                    <p class="<?php echo ui_field_help_classes(); ?>">Puedes vincular un cliente existente o dejar un nombre manual para resolverlo después.</p>
                </div>
                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Etiquetas existentes</label>
                    <input id="task-label-search" type="text" placeholder="Buscar y añadir etiquetas..." class="mb-2 <?php echo ui_field_classes('text'); ?>">
                    <select id="task-label-ids" name="label_ids[]" multiple class="hidden <?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($allLabels as $label): ?>
                            <option value="<?php echo (int) ($label['id'] ?? 0); ?>"><?php echo s((string) ($label['name'] ?? 'Etiqueta')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="task-open-labels-from-task" class="mt-2 label-mono text-[10px] text-tertiary hover:underline">Gestionar etiquetas y colores</button>
                </div>

                <div>
                    <label class="<?php echo ui_field_label_classes(); ?>">Staff asignado (directo)</label>
                    <input id="task-assignee-search" type="text" placeholder="Buscar y añadir staff..." class="mb-2 <?php echo ui_field_classes('text'); ?>">
                    <select id="task-assignee-ids" name="assignee_ids[]" multiple class="hidden <?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($allUsers as $user): ?>
                            <option value="<?php echo (int) ($user['id'] ?? 0); ?>"><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($allGroups !== []): ?>
                    <div>
                        <label class="<?php echo ui_field_label_classes(); ?>">Grupos asignados</label>
                        <select id="task-group-ids" name="group_ids[]" multiple size="4" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($allGroups as $group): ?>
                                <option value="<?php echo (int) ($group['id'] ?? 0); ?>"><?php echo s((string) ($group['name'] ?? 'Grupo') . ' · ' . (int) ($group['member_count'] ?? 0) . ' miembros'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="<?php echo ui_field_help_classes(); ?>">Al guardar, el grupo se expande a su staff. La tarea queda asignada a cada persona, no al grupo.</p>
                    </div>
                <?php endif; ?>

                <input id="task-new-labels" type="hidden" name="new_labels" value="">

                <div class="md:col-span-2 flex flex-col-reverse sm:flex-row justify-end gap-3 pt-2">
                    <button type="button" id="task-modal-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Cancelar</button>
                    <button type="submit" id="task-submit-button" class="<?php echo ui_button_classes('primary', 'md'); ?> crm-mobile-fill">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="tasks-import-modal" class="hidden fixed inset-0 z-[82]">
    <div id="tasks-import-backdrop" class="absolute inset-0 bg-primary/45"></div>
    <div class="relative h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="w-full max-w-2xl rounded-none sm:rounded-lg border border-secondary/20 bg-surface shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                <h3 class="text-xl font-display font-bold tracking-tight text-primary uppercase">Importar tareas CSV</h3>
                <button type="button" id="tasks-import-close" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cerrar</button>
            </div>
            <form
                hx-post="router.php?view=tareas&action=dataport_import&entity=tasks"
                hx-encoding="multipart/form-data"
                hx-target="#import-status"
                hx-swap="innerHTML"
                hx-on::after-request="document.getElementById('tasks-import-modal')?.classList.add('hidden')"
                class="p-6 space-y-4"
            >
                <input id="tasks-dataport-file" type="file" name="file" accept=".csv,text/csv" required data-core-filepond data-core-filepond-allow-image-preview="false" data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="16MB" data-core-filepond-label-idle="Arrastra el CSV de tareas o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" data-core-filepond-expected-types="Solo CSV" class="<?php echo ui_field_classes('file'); ?>">
                <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
                    <input type="checkbox" name="dry_run" value="1" class="<?php echo ui_field_classes('choice', 'md', 'auto'); ?>">
                    Simular
                </label>
                <div class="flex items-center justify-end gap-2">
                    <button type="button" id="tasks-import-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Importar CSV</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="task-labels-modal" class="<?php echo $labelsModalOpen ? '' : 'hidden '; ?>fixed inset-0 z-[80]">
    <div data-task-labels-close="1" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
    <div class="relative h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="w-full max-w-none sm:max-w-5xl h-[100dvh] sm:h-auto sm:max-h-[92vh] rounded-none sm:rounded-lg border border-secondary/20 bg-surface shadow-xl overflow-y-auto">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                <h3 class="text-xl font-display font-bold tracking-tight text-primary uppercase">Gestionar etiquetas</h3>
                <button type="button" data-task-labels-close="1" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <div class="p-6 space-y-6">
                <form hx-post="router.php?<?php echo s($labelManagerQuery); ?>&action=create_label" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-[1fr_140px_auto] gap-3 items-end">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Nueva etiqueta</label>
                        <input type="text" name="name" required maxlength="80" placeholder="Nombre de etiqueta" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Color</label>
                        <input type="color" name="color" value="#2563EB" class="h-[46px] <?php echo ui_field_classes('color'); ?>">
                    </div>
                    <button type="submit" class="h-[46px] px-4 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Crear</button>
                </form>

                <div class="space-y-3 max-h-[50vh] overflow-auto pr-1">
                    <?php if (empty($allLabels)): ?>
                        <p class="label-mono text-[10px] text-secondary">No hay etiquetas creadas.</p>
                    <?php else: ?>
                        <?php foreach ($allLabels as $label): ?>
                            <?php
                            $labelId = (int) ($label['id'] ?? 0);
                            $labelName = (string) ($label['name'] ?? 'Etiqueta');
                            $labelColor = strtoupper((string) ($label['color'] ?? '#2563EB'));
                            if (!preg_match('/^#[0-9A-F]{6}$/', $labelColor)) {
                                $labelColor = '#2563EB';
                            }
                            ?>
                            <div class="rounded-md border border-secondary/20 bg-neutral/20 px-3 py-3 grid grid-cols-1 lg:grid-cols-[1fr_auto] gap-3">
                                <form hx-post="router.php?<?php echo s($labelManagerQuery); ?>&action=update_label" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-[auto_1fr_140px_auto] gap-2 items-center">
                                    <input type="hidden" name="id" value="<?php echo $labelId; ?>">
                                    <span class="<?php echo ui_label_dot_classes('sm'); ?> rounded-xs justify-center px-2 py-1" style="<?php echo s(ui_label_dot_style($labelColor)); ?>"><?php echo s($labelName); ?></span>
                                    <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="name" value="<?php echo s($labelName); ?>" required maxlength="80" >
                                    <input class="<?php echo ui_field_classes('color'); ?> h-[40px]" type="color" name="color" value="<?php echo s($labelColor); ?>" >
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Guardar</button>
                                </form>
                                <form hx-post="router.php?<?php echo s($labelManagerQuery); ?>&action=delete_label" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar etiqueta y desasignarla de todas las tareas?" class="flex justify-end">
                                    <input type="hidden" name="id" value="<?php echo $labelId; ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>">Eliminar</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($canConfigureFlow): ?>
<div id="task-flow-modal" class="hidden fixed inset-0 z-[80]">
    <div data-task-flow-close="1" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
    <div class="relative h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="w-full max-w-none sm:max-w-6xl h-[100dvh] sm:h-auto sm:max-h-[92vh] rounded-none sm:rounded-lg border border-secondary/20 bg-surface shadow-xl overflow-y-auto">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                <h3 class="text-xl font-display font-bold tracking-tight text-primary uppercase">Configurar flujo</h3>
                <button type="button" data-task-flow-close="1" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">X</button>
            </div>
            <div class="p-6 grid grid-cols-1 xl:grid-cols-2 gap-6">
                <section class="space-y-3">
                    <h4 class="font-display font-bold text-primary uppercase text-sm">Categorías globales</h4>
                    <form hx-post="router.php?<?php echo s($labelManagerQuery); ?>&action=create_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 sm:grid-cols-[1fr_auto] gap-2">
                        <input type="text" name="name" required maxlength="80" placeholder="Nueva categoría" class="<?php echo ui_field_classes('text'); ?>">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Crear</button>
                    </form>
                    <div class="space-y-2 max-h-[45vh] overflow-auto pr-1">
                        <?php foreach ($taskCategories as $category): ?>
                            <form hx-post="router.php?<?php echo s($labelManagerQuery); ?>&action=update_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-[1fr_90px_90px_auto_auto] gap-2 items-center">
                                <input type="hidden" name="id" value="<?php echo (int) ($category['id'] ?? 0); ?>">
                                <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="name" value="<?php echo s((string) ($category['name'] ?? '')); ?>" required maxlength="80" >
                                <input class="<?php echo ui_field_classes('text'); ?>" type="number" min="0" name="sort_order" value="<?php echo (int) ($category['sort_order'] ?? 0); ?>" >
                                <select name="is_active" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="1" <?php echo (int) ($category['is_active'] ?? 1) === 1 ? 'selected' : ''; ?>>Activa</option>
                                    <option value="0" <?php echo (int) ($category['is_active'] ?? 1) === 0 ? 'selected' : ''; ?>>Oculta</option>
                                </select>
                                <button type="submit" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Guardar</button>
                                <button hx-post="router.php?<?php echo s($labelManagerQuery); ?>&action=delete_category" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar categoría?" name="id" value="<?php echo (int) ($category['id'] ?? 0); ?>" type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <h4 class="font-display font-bold text-primary uppercase text-sm">Pasos globales</h4>
                        <div class="flex items-center gap-2">
                            <button type="button" id="task-step-add" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Añadir paso</button>
                            <button type="submit" form="task-steps-flow-form" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Guardar flujo</button>
                        </div>
                    </div>
                    <form hx-post="router.php?<?php echo s($labelManagerQuery); ?>&action=save_steps_bulk" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3" id="task-steps-flow-form">
                        <input type="hidden" name="steps_json" id="task-steps-flow-json" value="">
                        <div id="task-steps-flow-list" class="space-y-2 max-h-[45vh] overflow-auto pr-1">
                            <?php foreach ($taskSteps as $step): ?>
                                <div class="rounded-md border border-secondary/20 bg-neutral/20 px-3 py-3 grid grid-cols-1 lg:grid-cols-12 gap-2 items-center" data-task-step-item="1" draggable="true">
                                    <input type="hidden" data-step-id="1" value="<?php echo (int) ($step['id'] ?? 0); ?>">
                                    <input type="hidden" data-step-slug="1" value="<?php echo s((string) ($step['slug'] ?? '')); ?>">
                                    <input type="hidden" data-step-active="1" value="1">
                                    <div class="lg:col-span-1 text-secondary cursor-move select-none">⋮⋮</div>
                                    <div class="lg:col-span-10">
                                        <input class="<?php echo ui_field_classes('text'); ?>" type="text" data-step-name="1" value="<?php echo s((string) ($step['name'] ?? '')); ?>" required maxlength="80" placeholder="Nombre paso" >
                                    </div>
                                    <div class="lg:col-span-1 text-right">
                                        <button type="button" data-step-remove="1" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Quitar</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/partials/media_picker_modal.php'; ?>

<script>
(() => {
    if (typeof window.__tasksViewCleanup === 'function') {
        try { window.__tasksViewCleanup(); } catch (_) {}
    }
    const globalListenerController = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const globalListenerOptions = globalListenerController ? { signal: globalListenerController.signal } : undefined;
    const modalNodes = Array.from(document.querySelectorAll('#task-modal'));
    const modal = modalNodes.length > 0 ? modalNodes[modalNodes.length - 1] : null;
    const form = modal instanceof HTMLElement ? modal.querySelector('#task-modal-form') : null;
    if (!modal || !form) return;
    const defaultTaskAssigneeId = <?php echo (int) $currentTaskUserId; ?>;
    const ensureSingleton = (id, keepNode) => {
        const nodes = Array.from(document.querySelectorAll(`#${id}`));
        nodes.forEach((node) => {
            if (node !== keepNode) {
                node.remove();
            }
        });
    };
    ensureSingleton('task-modal', modal);
    if (modal.parentElement !== document.body) {
        document.body.appendChild(modal);
    }
    const labelsModalRoot = document.getElementById('task-labels-modal');
    if (labelsModalRoot) {
        ensureSingleton('task-labels-modal', labelsModalRoot);
    }
    if (labelsModalRoot && labelsModalRoot.parentElement !== document.body) {
        document.body.appendChild(labelsModalRoot);
    }
    const flowModalRoot = document.getElementById('task-flow-modal');
    if (flowModalRoot) {
        ensureSingleton('task-flow-modal', flowModalRoot);
    }
    if (flowModalRoot && flowModalRoot.parentElement !== document.body) {
        document.body.appendChild(flowModalRoot);
    }

    const modalTitle = document.getElementById('task-modal-title');
    const modalShell = document.getElementById('task-modal-shell');
    const modalCard = document.getElementById('task-modal-card');
    const openCreateBtn = document.getElementById('task-open-create');
    const labelsModal = document.getElementById('task-labels-modal');
    const flowModal = document.getElementById('task-flow-modal');
    const labelsOpenBtn = document.getElementById('task-open-labels');
    const flowOpenBtn = document.getElementById('task-open-flow');
    const labelsOpenFromTaskBtn = document.getElementById('task-open-labels-from-task');
    const submitButton = document.getElementById('task-submit-button');
    const viewPanel = document.getElementById('task-view-panel');
    const threadList = document.getElementById('task-thread-list');
    const threadForm = document.getElementById('task-thread-form');
    const threadMessage = document.getElementById('task-thread-message');
    const threadSend = document.getElementById('task-thread-send');
    const quickCompleteBtn = document.getElementById('task-view-complete');
    const subtaskPanel = document.getElementById('task-view-subtasks-panel');
    const subtaskForm = document.getElementById('task-subtask-form');
    const subtaskTitle = document.getElementById('task-subtask-title');
    const subtaskList = document.getElementById('task-view-subtasks-list');
    const relatedOpenBtn = document.getElementById('task-view-related-open');
    const mediaPickBtn = document.getElementById('task-media-pick');
    const mediaClearBtn = document.getElementById('task-media-clear');
    const mediaSelectedLabel = document.getElementById('task-media-selected');
    const quickMediaInput = document.getElementById('task-media-quick-id');
    const viewFields = {
        title: document.getElementById('task-view-title'),
        description: document.getElementById('task-view-description'),
        status: document.getElementById('task-view-status'),
        priority: document.getElementById('task-view-priority'),
        createdBy: document.getElementById('task-view-created-by'),
        start: document.getElementById('task-view-start'),
        due: document.getElementById('task-view-due'),
        related: document.getElementById('task-view-related'),
        assignees: document.getElementById('task-view-assignees'),
        labels: document.getElementById('task-view-labels'),
        progress: document.getElementById('task-view-progress'),
        progressBar: document.getElementById('task-view-progress-bar'),
    };
    const fields = {
        id: document.getElementById('task-id'),
        title: document.getElementById('task-title'),
        taskKind: document.getElementById('task-kind'),
        description: document.getElementById('task-description'),
        status: document.getElementById('task-status'),
        priority: document.getElementById('task-priority'),
        startAt: document.getElementById('task-start-at'),
        dueAt: document.getElementById('task-due-at'),
        reminderPolicy: document.getElementById('task-reminder-policy'),
        reminderWindows: document.getElementById('task-reminder-windows'),
        reminderTargets: document.getElementById('task-reminder-targets'),
        mediaId: document.getElementById('task-media-id'),
        prospectId: document.getElementById('task-prospect-id'),
        clientId: document.getElementById('task-client-id'),
        relatedProspectName: document.getElementById('task-related-prospect-name'),
        relatedClientName: document.getElementById('task-related-client-name'),
        categoryId: document.getElementById('task-category-id'),
        prospectSearch: document.getElementById('task-prospect-search'),
        clientSearch: document.getElementById('task-client-search'),
        labelIds: document.getElementById('task-label-ids'),
        assigneeIds: document.getElementById('task-assignee-ids'),
        groupIds: document.getElementById('task-group-ids'),
        newLabels: document.getElementById('task-new-labels'),
    };
    const descriptionEditorHolder = document.getElementById('task-description-editor');
    const descriptionFallback = document.getElementById('task-description-fallback');
    const formSubmitButton = document.getElementById('task-submit-button');
    let allowTaskFormSubmit = false;
    let taskEditorInstance = null;
    let taskEditorRenderSeq = 0;
    let assigneeTagify = null;
    let labelsTagify = null;
    let reminderTargetsTagify = null;
    let taskSelectedMediaMeta = null;
    let quickMediaTaskId = 0;
    const updateTaskMediaLabel = () => {
        if (!mediaSelectedLabel) return;
        const taskId = Math.max(0, parseInt(String(fields.id?.value || '0'), 10) || 0);
        const mediaId = Math.max(0, parseInt(String(fields.mediaId?.value || '0'), 10) || 0);
        if (mediaPickBtn) {
            mediaPickBtn.disabled = taskId <= 0;
            mediaPickBtn.classList.toggle('opacity-50', taskId <= 0);
            mediaPickBtn.classList.toggle('cursor-not-allowed', taskId <= 0);
        }
        if (mediaClearBtn) {
            mediaClearBtn.classList.toggle('hidden', mediaId <= 0 || taskId <= 0);
        }
        if (taskId <= 0) {
            mediaSelectedLabel.textContent = 'Guarda primero la tarea para adjuntar archivos en su carpeta propia.';
            return;
        }
        if (mediaId <= 0) {
            mediaSelectedLabel.textContent = 'Sin archivo principal vinculado. Puedes gestionar todos los archivos de esta tarea.';
            return;
        }
        const displayName = String(taskSelectedMediaMeta?.original_name || taskSelectedMediaMeta?.name || '').trim();
        mediaSelectedLabel.textContent = displayName !== ''
            ? `Medio seleccionado: ${displayName}`
            : 'Medio seleccionado.';
    };

    const lookupScript = document.getElementById('task-lookup-data');
    const prospectSuggestions = document.getElementById('task-prospect-suggestions');
    const clientSuggestions = document.getElementById('task-client-suggestions');
    let taskLookup = { prospect_by_id: {}, prospect_by_label: {}, client_by_id: {}, client_by_label: {} };
    if (lookupScript && lookupScript.textContent) {
        try {
            const parsed = JSON.parse(lookupScript.textContent);
            if (parsed && typeof parsed === 'object') {
                taskLookup = Object.assign(taskLookup, parsed);
            }
        } catch (error) {
            taskLookup = { prospect_by_id: {}, prospect_by_label: {}, client_by_id: {}, client_by_label: {} };
        }
    }
    const normalizeLookupKey = (value) => String(value || '').trim().toLocaleLowerCase('es-ES');
    const upsertEntityLookupItem = (entityType, item) => {
        if (!item || typeof item !== 'object') return;
        const id = parseInt(String(item.id || '0'), 10);
        if (id <= 0) return;
        const label = String(item.label || '').trim();
        if (label === '') return;
        const targetById = entityType === 'prospect' ? taskLookup.prospect_by_id : taskLookup.client_by_id;
        const targetByLabel = entityType === 'prospect' ? taskLookup.prospect_by_label : taskLookup.client_by_label;
        targetById[String(id)] = label;
        targetByLabel[normalizeLookupKey(label)] = id;
        for (const alias of [item.name, item.email, item.phone, `#${id}`, String(id)]) {
            const key = normalizeLookupKey(alias);
            if (key !== '') {
                targetByLabel[key] = id;
            }
        }
    };
    const renderEntitySuggestions = (entityType, items) => {
        const datalist = entityType === 'prospect' ? prospectSuggestions : clientSuggestions;
        if (!datalist) return;
        datalist.innerHTML = '';
        if (!Array.isArray(items)) return;
        items.forEach((item) => {
            upsertEntityLookupItem(entityType, item);
            const label = String(item?.label || '').trim();
            if (label === '') return;
            const option = document.createElement('option');
            option.value = label;
            datalist.appendChild(option);
        });
    };
    let entityLookupAbort = { prospect: null, client: null };
    const fetchEntitySuggestions = async (entityType, rawValue) => {
        const value = String(rawValue || '').trim();
        const datalist = entityType === 'prospect' ? prospectSuggestions : clientSuggestions;
        try {
            if (entityLookupAbort[entityType] && typeof entityLookupAbort[entityType].abort === 'function') {
                entityLookupAbort[entityType].abort();
            }
            const controller = new AbortController();
            entityLookupAbort[entityType] = controller;
            const url = `router.php?view=tareas&action=entity_lookup&entity=${encodeURIComponent(entityType)}&q=${encodeURIComponent(value)}&limit=12`;
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) return;
            const payload = await response.json();
            if (!payload || payload.ok !== true || !Array.isArray(payload.items)) return;
            renderEntitySuggestions(entityType, payload.items);
            if (datalist && datalist.children.length === 0) {
                const option = document.createElement('option');
                option.value = value;
                datalist.appendChild(option);
            }
        } catch (error) {
            if (!(error instanceof DOMException) || error.name !== 'AbortError') {
                console.warn('No se pudieron cargar sugerencias de tareas.', error);
            }
        }
    };
    const debounce = (fn, wait = 220) => {
        let timer = null;
        return (...args) => {
            if (timer) window.clearTimeout(timer);
            timer = window.setTimeout(() => fn(...args), wait);
        };
    };
    const debouncedProspectLookup = debounce((value) => fetchEntitySuggestions('prospect', value), 180);
    const debouncedClientLookup = debounce((value) => fetchEntitySuggestions('client', value), 180);
    const resolveIdFromSearch = (raw, byLabelMap) => {
        const value = String(raw || '').trim();
        if (value === '') return '';
        const exact = byLabelMap[normalizeLookupKey(value)];
        if (exact) return String(exact);
        const byHash = value.match(/^#?\s*(\d+)\b/u);
        if (byHash && byHash[1]) return String(parseInt(byHash[1], 10));
        const needle = normalizeLookupKey(value);
        for (const [label, id] of Object.entries(byLabelMap || {})) {
            if (label.includes(needle)) {
                return String(id);
            }
        }
        return '';
    };
    const syncProspectIdFromSearch = () => {
        const raw = fields.prospectSearch.value || '';
        if (raw.trim() === '') {
            fields.prospectId.value = '';
            if (fields.relatedProspectName) fields.relatedProspectName.value = '';
            return;
        }
        const resolvedId = resolveIdFromSearch(raw, taskLookup.prospect_by_label);
        fields.prospectId.value = resolvedId;
        if (fields.relatedProspectName) {
            fields.relatedProspectName.value = resolvedId === '' ? raw.trim() : '';
        }
    };
    const syncClientIdFromSearch = () => {
        const raw = fields.clientSearch.value || '';
        if (raw.trim() === '') {
            fields.clientId.value = '';
            if (fields.relatedClientName) fields.relatedClientName.value = '';
            return;
        }
        const resolvedId = resolveIdFromSearch(raw, taskLookup.client_by_label);
        fields.clientId.value = resolvedId;
        if (fields.relatedClientName) {
            fields.relatedClientName.value = resolvedId === '' ? raw.trim() : '';
        }
    };
    const defaultCreateAction = <?php echo json_encode('router.php?' . $filtersQuery . '&action=create&ajax=1', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const defaultCreateFormAction = <?php echo json_encode('router.php?' . $filtersQuery . '&action=create', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const defaultUpdateAction = <?php echo json_encode('router.php?' . $filtersQuery . '&action=update', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const taskGroupMemberIds = <?php echo json_encode($taskGroupMemberIds, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const threadMessagesUrl = <?php echo json_encode($taskThreadMessagesUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const threadPostUrl = <?php echo json_encode($taskThreadPostUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const subtaskListUrl = <?php echo json_encode('router.php?view=tareas&action=subtasks', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const subtaskCreateUrl = <?php echo json_encode('router.php?view=tareas&action=subtask_create', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const subtaskToggleUrl = <?php echo json_encode('router.php?view=tareas&action=subtask_toggle', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const subtaskDeleteUrl = <?php echo json_encode('router.php?view=tareas&action=subtask_delete', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const kanbanDropUrl = <?php echo json_encode($kanbanDropUrl . '&ajax=1', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const kanbanReloadUrl = <?php echo json_encode($taskReloadUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    let currentViewTaskId = 0;
    let currentTaskCanOperate = false;
    const reminderWindowsWrap = document.getElementById('task-reminder-windows-wrap');
    const reminderTargetsWrap = document.getElementById('task-reminder-targets-wrap');

    const syncReminderFields = () => {
        const policy = String(fields.reminderPolicy?.value || 'inherit').trim();
        if (reminderWindowsWrap) {
            reminderWindowsWrap.classList.toggle('hidden', policy !== 'custom');
        }
        if (reminderTargetsWrap) {
            reminderTargetsWrap.classList.toggle('hidden', policy === 'none');
        }
        if (fields.reminderWindows) {
            fields.reminderWindows.disabled = policy !== 'custom';
            if (policy !== 'custom') {
                fields.reminderWindows.value = '';
            }
        }
        if (fields.reminderTargets) {
            fields.reminderTargets.disabled = policy === 'none';
            if (policy === 'none') {
                clearMulti(fields.reminderTargets);
            }
        }
    };

    const setFormDisabled = (readOnly) => {
        [
            fields.title,
            fields.taskKind,
            fields.description,
            fields.status,
            fields.priority,
            fields.startAt,
            fields.dueAt,
            fields.reminderPolicy,
            fields.reminderWindows,
            fields.reminderTargets,
            fields.prospectSearch,
            fields.clientSearch,
            fields.categoryId,
            fields.labelIds,
            fields.assigneeIds,
            fields.groupIds,
            fields.newLabels,
        ].forEach((el) => {
            if (el) {
                el.disabled = readOnly;
            }
        });
        if (submitButton) {
            submitButton.classList.toggle('hidden', readOnly);
        }
        if (labelsOpenFromTaskBtn) {
            labelsOpenFromTaskBtn.classList.toggle('hidden', readOnly);
        }
    };
    const showViewMode = () => {
        modalShell?.classList.remove('p-0');
        modalShell?.classList.add('flex', 'items-center', 'justify-center', 'p-4');
        modalCard?.classList.remove('w-full', 'h-full', 'md:border', 'md:border-secondary/20', 'overflow-y-auto');
        modalCard?.classList.add('w-full', 'max-w-4xl', 'max-h-[92vh]', 'rounded-lg', 'border', 'border-secondary/20', 'shadow-xl', 'overflow-y-auto');
        form.classList.add('hidden');
        viewPanel?.classList.remove('hidden');
        setFormDisabled(true);
    };
    const showFormModeFull = () => {
        modalShell?.classList.remove('flex', 'items-center', 'justify-center', 'p-4');
        modalShell?.classList.add('p-0');
        modalCard?.classList.remove('max-w-4xl', 'max-h-[92vh]', 'rounded-lg', 'border', 'border-secondary/20');
        modalCard?.classList.add('w-full', 'h-full', 'md:border', 'md:border-secondary/20', 'shadow-xl', 'overflow-y-auto');
        viewPanel?.classList.add('hidden');
        form.classList.remove('hidden');
        setFormDisabled(false);
    };
    const showFormModeFloating = () => {
        modalShell?.classList.remove('p-0');
        modalShell?.classList.add('flex', 'items-center', 'justify-center', 'p-4');
        modalCard?.classList.remove('w-full', 'h-full', 'md:border', 'md:border-secondary/20');
        modalCard?.classList.add('w-full', 'max-w-5xl', 'max-h-[92vh]', 'rounded-lg', 'border', 'border-secondary/20', 'shadow-xl', 'overflow-y-auto');
        viewPanel?.classList.add('hidden');
        form.classList.remove('hidden');
        setFormDisabled(false);
    };

    const syncOverlayBodyState = () => {
        const ids = [
            'note-modal',
            'note-preview-modal',
            'core-media-picker-modal',
            'task-modal',
            'task-labels-modal',
            'task-flow-modal',
            'spotlight-modal',
            'launchpad-overlay'
        ];
        const hasOpen = ids.some((id) => {
            const node = document.getElementById(id);
            return node instanceof HTMLElement && !node.hidden && !node.classList.contains('hidden');
        });
        document.body.classList.toggle('crm-overlay-active', hasOpen);
    };
    const openModal = () => {
        modal.classList.remove('hidden');
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(modal));
        }
        syncOverlayBodyState();
    };
    const closeModal = () => {
        modal.classList.add('hidden');
        currentViewTaskId = 0;
        syncOverlayBodyState();
    };
    const openLabelsModal = () => {
        labelsModal?.classList.remove('hidden');
        syncOverlayBodyState();
    };
    const closeLabelsModal = () => {
        labelsModal?.classList.add('hidden');
        syncOverlayBodyState();
    };
    const openFlowModal = () => {
        flowModal?.classList.remove('hidden');
        syncOverlayBodyState();
    };
    const closeFlowModal = () => {
        flowModal?.classList.add('hidden');
        syncOverlayBodyState();
    };

    const taskStepsForm = document.getElementById('task-steps-flow-form');
    const taskStepsList = document.getElementById('task-steps-flow-list');
    const taskStepsJson = document.getElementById('task-steps-flow-json');
    const taskStepAddBtn = document.getElementById('task-step-add');
    let draggingStepItem = null;
    const taskStepSlug = (value) => String(value || '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9_]+/g, '_')
        .replace(/^_+|_+$/g, '');
    const bindStepItem = (item) => {
        if (!item) return;
        item.setAttribute('draggable', 'true');
        item.addEventListener('dragstart', () => {
            draggingStepItem = item;
            item.classList.add('opacity-70');
        });
        item.addEventListener('dragend', () => {
            item.classList.remove('opacity-70');
            draggingStepItem = null;
        });
        item.querySelector('[data-step-remove="1"]')?.addEventListener('click', () => item.remove());
    };
    taskStepsList?.querySelectorAll('[data-task-step-item="1"]').forEach(bindStepItem);
    taskStepsList?.addEventListener('dragover', (event) => {
        event.preventDefault();
        if (!draggingStepItem || !taskStepsList) return;
        const items = Array.from(taskStepsList.querySelectorAll('[data-task-step-item="1"]')).filter((el) => el !== draggingStepItem);
        const next = items.find((el) => {
            const rect = el.getBoundingClientRect();
            return event.clientY < rect.top + (rect.height / 2);
        });
        if (next) {
            taskStepsList.insertBefore(draggingStepItem, next);
        } else {
            taskStepsList.appendChild(draggingStepItem);
        }
    });
    taskStepAddBtn?.addEventListener('click', () => {
        if (!taskStepsList) return;
        const wrap = document.createElement('div');
        wrap.className = 'rounded-md border border-secondary/20 bg-neutral/20 px-3 py-3 grid grid-cols-1 lg:grid-cols-12 gap-2 items-center';
        wrap.setAttribute('data-task-step-item', '1');
        wrap.innerHTML = `
            <input type="hidden" data-step-id="1" value="0">
            <input type="hidden" data-step-slug="1" value="">
            <input type="hidden" data-step-active="1" value="1">
            <div class="lg:col-span-1 text-secondary cursor-move select-none">⋮⋮</div>
            <div class="lg:col-span-10"><input type="text" data-step-name="1" value="" required maxlength="80" placeholder="Nombre paso" class="<?php echo ui_field_classes('text'); ?>"></div>
            <div class="lg:col-span-1 text-right"><button type="button" data-step-remove="1" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Quitar</button></div>
        `;
        taskStepsList.appendChild(wrap);
        bindStepItem(wrap);
    });
    taskStepsForm?.addEventListener('submit', () => {
        if (!taskStepsList || !taskStepsJson) return;
        const rows = [];
        taskStepsList.querySelectorAll('[data-task-step-item="1"]').forEach((item) => {
            const id = parseInt(String(item.querySelector('[data-step-id="1"]')?.value || '0'), 10) || 0;
            const name = String(item.querySelector('[data-step-name="1"]')?.value || '').trim();
            const slugInput = item.querySelector('[data-step-slug="1"]');
            let slug = taskStepSlug(String(slugInput?.value || ''));
            if (!slug && name) {
                slug = taskStepSlug(name);
            }
            const isActive = 1;
            if (slugInput) slugInput.value = slug;
            if (!name || !slug) return;
            rows.push({ id, name, slug, is_active: isActive });
        });
        taskStepsJson.value = JSON.stringify(rows);
    });

    const clearMulti = (selectEl) => {
        if (!selectEl) return;
        Array.from(selectEl.options).forEach((option) => {
            option.selected = false;
        });
    };
    const buildSelectWhitelist = (selectEl) => {
        if (!selectEl) return [];
        return Array.from(selectEl.options || []).map((option) => ({
            value: String(option.textContent || option.label || option.value || '').trim(),
            id: String(option.value || ''),
        })).filter((item) => item.value !== '');
    };
    const setSelectValues = (selectEl, values, single = false) => {
        if (!selectEl) return;
        const wanted = new Set((Array.isArray(values) ? values : [values]).map((v) => String(v || '')).filter(Boolean));
        if (single) {
            const first = Array.from(wanted)[0] || '';
            selectEl.value = first;
            return;
        }
        Array.from(selectEl.options).forEach((option) => {
            option.selected = wanted.has(String(option.value || ''));
        });
    };
    const getSelectedValues = (selectEl) => {
        if (!selectEl) return [];
        return Array.from(selectEl.selectedOptions || []).map((option) => String(option.value || '')).filter(Boolean);
    };
    const bindTagifySelect = (inputEl, selectEl, options = {}) => {
        if (!inputEl || !selectEl || typeof window.Tagify !== 'function') return null;
        if (inputEl._taskTagifyInstance) return inputEl._taskTagifyInstance;
        const single = !!options.single;
        const whitelist = buildSelectWhitelist(selectEl);
        const instance = new window.Tagify(inputEl, {
            enforceWhitelist: true,
            whitelist,
            maxTags: single ? 1 : 100,
            dropdown: { enabled: 0, maxItems: 20, closeOnSelect: single, fuzzySearch: true },
        });
        const syncFromSelect = () => {
            const selected = getSelectedValues(selectEl);
            const tags = selected.map((id) => {
                const hit = whitelist.find((w) => String(w.id || '') === String(id));
                return { value: hit ? String(hit.value || id) : String(id), id: String(id) };
            });
            instance.removeAllTags();
            if (tags.length > 0) instance.addTags(tags);
        };
        const syncToSelect = () => {
            const values = (instance.value || []).map((item) => {
                const explicitId = String(item.id || '').trim();
                if (explicitId !== '') return explicitId;
                const byLabel = whitelist.find((w) => String(w.value || '') === String(item.value || ''));
                return byLabel ? String(byLabel.id || '') : '';
            }).filter(Boolean);
            setSelectValues(selectEl, values, single);
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
        };
        inputEl._taskTagifySyncFromSelect = syncFromSelect;
        instance.on('add', syncToSelect);
        instance.on('remove', syncToSelect);
        syncFromSelect();
        inputEl._taskTagifyInstance = instance;
        return instance;
    };
    const syncSelectToTagify = (selectEl, instance) => {
        if (!selectEl || !instance) return;
        const tags = getSelectedValues(selectEl).map((id) => {
            const base = (instance.settings.whitelist || []).find((item) => String(item.id || '') === String(id));
            return { value: base ? String(base.value || id) : String(id), id: String(id) };
        });
        instance.removeAllTags();
        if (tags.length > 0) instance.addTags(tags);
    };
    const selectedTaskGroupIds = () => {
        if (!fields.groupIds) return [];
        const coreValue = window.CoreSelect && typeof window.CoreSelect.getValue === 'function'
            ? window.CoreSelect.getValue(fields.groupIds)
            : [];
        let values = Array.isArray(coreValue) ? coreValue : String(coreValue || '').split(',');
        if (values.length === 0) values = getSelectedValues(fields.groupIds);
        return Array.from(new Set(values.map((value) => String(value || '').trim()).filter(Boolean)));
    };
    const expandTaskGroupsToDirectAssignees = () => {
        const assigneeIds = new Set(getSelectedValues(fields.assigneeIds));
        selectedTaskGroupIds().forEach((groupId) => {
            (taskGroupMemberIds[String(groupId)] || []).forEach((userId) => assigneeIds.add(String(userId)));
        });
        setSelectValues(fields.assigneeIds, Array.from(assigneeIds));
        syncSelectToTagify(fields.assigneeIds, assigneeTagify);
        return Array.from(assigneeIds);
    };

    const setMultiValues = (selectEl, rawCsv) => {
        clearMulti(selectEl);
        if (!selectEl) return;
        const values = String(rawCsv || '').split(',').map((value) => value.trim()).filter(Boolean);
        if (values.length === 0) return;
        const valueSet = new Set(values);
        Array.from(selectEl.options).forEach((option) => {
            option.selected = valueSet.has(String(option.value));
        });
    };
    const renderTaskEditor = async (plainText) => {
        const holder = descriptionEditorHolder;
        if (!holder || !fields.description) return;
        const seq = ++taskEditorRenderSeq;
        if (taskEditorInstance && typeof taskEditorInstance.destroy === 'function') {
            try { await taskEditorInstance.destroy(); } catch (_) {}
        }
        taskEditorInstance = null;
        holder.innerHTML = '';
        holder.classList.remove('hidden');
        holder.style.display = '';
        if (descriptionFallback) {
            descriptionFallback.classList.add('hidden');
            descriptionFallback.style.display = 'none';
        }
        try {
            const instance = await window.CoreRichEditor.createEditor({
                holder,
                initialHtml: String(plainText || ''),
                initialJson: '',
                onChange: () => {
                    if (!taskEditorInstance || !window.CoreRichEditor) return;
                    window.CoreRichEditor.syncHidden(taskEditorInstance, fields.description, document.getElementById('task-description-json')).catch(() => {});
                }
            });
            if (seq !== taskEditorRenderSeq) return;
            taskEditorInstance = instance;
            await window.CoreRichEditor.syncHidden(taskEditorInstance, fields.description, document.getElementById('task-description-json'));
        } catch (_) {
            if (seq !== taskEditorRenderSeq) return;
            holder.innerHTML = '';
            holder.classList.add('hidden');
            holder.style.display = 'none';
            if (descriptionFallback) {
                descriptionFallback.classList.remove('hidden');
                descriptionFallback.style.display = '';
                descriptionFallback.value = String(plainText || '').trim();
                fields.description.value = descriptionFallback.value;
            }
        }
    };
    const initEnhancedTaskSelectors = () => {
        if (typeof window.Tagify !== 'function') return;
        assigneeTagify = bindTagifySelect(document.getElementById('task-assignee-search'), fields.assigneeIds, { single: false }) || assigneeTagify;
        labelsTagify = bindTagifySelect(document.getElementById('task-label-search'), fields.labelIds, { single: false }) || labelsTagify;
        reminderTargetsTagify = bindTagifySelect(document.getElementById('task-reminder-targets-search'), fields.reminderTargets, { single: false }) || reminderTargetsTagify;
    };
    fields.groupIds?.addEventListener('change', () => {
        expandTaskGroupsToDirectAssignees();
    });

    const setTaskDatepickerValue = (field, value) => {
        if (!(field instanceof HTMLInputElement)) return;
        if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
            window.CoreDatepicker.setValue(field, value, false);
            return;
        }
        const nextValue = String(value || '').trim();
        field.value = nextValue;
        const picker = field._coreDatepickerInstance;
        if (!picker) return;
        if (nextValue === '' && typeof picker.clear === 'function') {
            picker.clear();
        } else if (nextValue !== '' && typeof picker.setDate === 'function') {
            picker.setDate(nextValue, false);
        }
    };

    const resetForm = async () => {
        fields.id.value = '';
        fields.title.value = '';
        if (fields.taskKind) fields.taskKind.value = 'standard';
        fields.description.value = '';
        fields.status.value = 'por_hacer';
        fields.priority.value = 'media';
        setTaskDatepickerValue(fields.startAt, '');
        setTaskDatepickerValue(fields.dueAt, '');
        if (fields.reminderPolicy) fields.reminderPolicy.value = 'inherit';
        if (fields.reminderWindows) fields.reminderWindows.value = '';
        clearMulti(fields.reminderTargets);
        fields.mediaId.value = '';
        fields.prospectId.value = '';
        fields.clientId.value = '';
        if (fields.relatedProspectName) fields.relatedProspectName.value = '';
        if (fields.relatedClientName) fields.relatedClientName.value = '';
        if (fields.categoryId) fields.categoryId.value = '0';
        fields.prospectSearch.value = '';
        fields.clientSearch.value = '';
        clearMulti(fields.labelIds);
        clearMulti(fields.assigneeIds);
        if (defaultTaskAssigneeId > 0 && fields.assigneeIds) {
            const creatorOption = fields.assigneeIds.querySelector(`option[value="${String(defaultTaskAssigneeId)}"]`);
            if (creatorOption) {
                creatorOption.selected = true;
            }
        }
        clearMulti(fields.groupIds);
        fields.newLabels.value = '';
        if (descriptionFallback) {
            descriptionFallback.value = '';
        }
        updateTaskMediaLabel();
        syncReminderFields();
        form.setAttribute('data-task-endpoint', defaultCreateFormAction);
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            await window.CoreSelect.mount(form);
        }
        initEnhancedTaskSelectors();
        syncSelectToTagify(fields.assigneeIds, assigneeTagify);
        syncSelectToTagify(fields.labelIds, labelsTagify);
        syncSelectToTagify(fields.reminderTargets, reminderTargetsTagify);
        await renderTaskEditor('');
        showFormModeFull();
    };

    const formatDate = (raw, fallback = '-') => {
        const value = String(raw || '').trim();
        if (!value) return fallback;
        const normalized = value.replace('T', ' ');
        const date = new Date(normalized);
        if (Number.isNaN(date.getTime())) return fallback;
        return date.toLocaleString('es-ES', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };
    const escapeHtml = (value) => String(value || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    const taskDescriptionText = (rawValue) => {
        const source = String(rawValue || '').trim();
        if (source === '') return '';

        const template = document.createElement('template');
        template.innerHTML = source;
        template.content.querySelectorAll('script, style, iframe, object, embed').forEach((node) => node.remove());
        template.content.querySelectorAll('br').forEach((node) => node.replaceWith(document.createTextNode('\n')));
        template.content.querySelectorAll('p, h1, h2, h3, h4, h5, h6, blockquote, li').forEach((node) => {
            node.appendChild(document.createTextNode('\n'));
        });

        return String(template.content.textContent || '')
            .replace(/\u00a0/g, ' ')
            .replace(/[ \t]+\n/g, '\n')
            .replace(/\n{3,}/g, '\n\n')
            .trim();
    };
    const getStatusLabel = (statusValue) => {
        const wanted = String(statusValue || '');
        const option = Array.from(fields.status?.options || []).find((item) => String(item.value || '') === wanted);
        return option ? String(option.textContent || option.label || option.value || '-').trim() : String(statusValue || '-');
    };
    const getPriorityLabel = (priorityValue) => {
        const wanted = String(priorityValue || '');
        const option = Array.from(fields.priority?.options || []).find((item) => String(item.value || '') === wanted);
        return option ? String(option.textContent || option.label || option.value || '-').trim() : String(priorityValue || '-');
    };
    const renderAssignees = (assignees) => {
        if (!viewFields.assignees) return;
        const clean = (Array.isArray(assignees) ? assignees : [])
            .map((assignee) => typeof assignee === 'string'
                ? { name: String(assignee || '').trim(), avatar_url: '', source: '' }
                : {
                    name: String((assignee && assignee.name) || '').trim(),
                    avatar_url: String((assignee && assignee.avatar_url) || '').trim(),
                    source: String((assignee && assignee.source) || '').trim(),
                })
            .filter((assignee) => assignee.name !== '');
        if (clean.length === 0) {
            viewFields.assignees.innerHTML = '<span class="label-mono text-[9px] text-secondary">Sin miembros asignados.</span>';
            return;
        }
        viewFields.assignees.innerHTML = clean.map((assignee) => {
            const avatar = assignee.avatar_url !== ''
                ? `<img src="${escapeHtml(assignee.avatar_url)}" alt="" class="w-6 h-6 rounded-xs object-cover border border-secondary/20 bg-neutral">`
                : '<span class="w-6 h-6 rounded-xs bg-neutral border border-secondary/20"></span>';
            const source = assignee.source === 'cascada' ? ' <span class="text-secondary">· cliente</span>' : '';
            return `<span class="inline-flex items-center gap-2 px-2 py-1 rounded-xs label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">${avatar}<span>${escapeHtml(assignee.name)}${source}</span></span>`;
        }).join('');
    };
    const renderLabels = (names) => {
        if (!viewFields.labels) return;
        const clean = names.map((name) => String(name || '').trim()).filter(Boolean);
        if (clean.length === 0) {
            viewFields.labels.innerHTML = '<span class="label-mono text-[9px] text-secondary">Sin etiquetas.</span>';
            return;
        }
        viewFields.labels.innerHTML = clean.map((name) => `<span class="inline-flex px-2 py-0.5 rounded-xs label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">${escapeHtml(name)}</span>`).join('');
    };
    const updateProjectProgress = (done, total) => {
        const safeTotal = Math.max(0, parseInt(String(total || '0'), 10) || 0);
        const safeDone = Math.max(0, Math.min(safeTotal, parseInt(String(done || '0'), 10) || 0));
        const percent = safeTotal > 0 ? Math.floor((safeDone * 100) / safeTotal) : 0;
        if (viewFields.progress) viewFields.progress.textContent = `${safeDone}/${safeTotal} · ${percent}%`;
        if (viewFields.progressBar) viewFields.progressBar.style.width = `${Math.max(0, Math.min(100, percent))}%`;
        if (quickCompleteBtn && subtaskPanel && !subtaskPanel.classList.contains('hidden')) {
            const canComplete = safeTotal > 0 && safeDone >= safeTotal;
            quickCompleteBtn.disabled = !canComplete;
            quickCompleteBtn.classList.toggle('opacity-60', !canComplete);
            quickCompleteBtn.textContent = canComplete ? 'Completar proyecto' : 'Completa subtareas';
        }
    };
    const renderSubtasks = (taskId, items, stats) => {
        if (!subtaskList) return;
        if (!Array.isArray(items) || items.length === 0) {
            subtaskList.innerHTML = '<p class="label-mono text-[9px] text-secondary">Sin subtareas todavía.</p>';
            updateProjectProgress(stats?.done || 0, stats?.total || 0);
            return;
        }
        subtaskList.innerHTML = items.map((item) => {
            const done = Boolean(item.is_done);
            return `
                <div class="flex items-center gap-2 rounded-md border border-secondary/20 bg-surface px-3 py-2">
                    <input type="checkbox" data-subtask-toggle="1" data-subtask-id="${Number(item.id || 0)}" ${done ? 'checked' : ''} class="<?php echo ui_field_classes('choice', 'md', 'auto'); ?>">
                    <span class="text-sm ${done ? 'line-through text-secondary' : 'text-primary'}">${escapeHtml(item.title || '')}</span>
                    <button type="button" data-subtask-delete="1" data-subtask-id="${Number(item.id || 0)}" class="<?php echo ui_button_classes('danger', 'sm', true); ?> ml-auto">X</button>
                </div>
            `;
        }).join('');
        updateProjectProgress(stats?.done || 0, stats?.total || 0);

        subtaskList.querySelectorAll('[data-subtask-toggle="1"]').forEach((checkbox) => {
            checkbox.addEventListener('change', async () => {
                const subtaskId = parseInt(String(checkbox.getAttribute('data-subtask-id') || '0'), 10) || 0;
                if (!subtaskId) return;
                const payload = new URLSearchParams();
                payload.set('subtask_id', String(subtaskId));
                payload.set('checked', checkbox.checked ? '1' : '0');
                const response = await fetch(subtaskToggleUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
                    body: payload.toString(),
                });
                const result = await response.json();
                if (!result || result.ok !== true) {
                    checkbox.checked = !checkbox.checked;
                    if (window.CorePines) {
                        window.CorePines.toast({ type: 'error', message: (result && result.error) ? result.error : 'No se pudo actualizar la subtarea.' });
                    } else {
                        window.crmNotify ? window.crmNotify((result && result.error) ? result.error : 'No se pudo actualizar la subtarea.', 'error') : null;
                    }
                    return;
                }
                await loadSubtasks(taskId);
            });
        });
        subtaskList.querySelectorAll('[data-subtask-delete="1"]').forEach((button) => {
            button.addEventListener('click', async () => {
                const subtaskId = parseInt(String(button.getAttribute('data-subtask-id') || '0'), 10) || 0;
                if (!subtaskId) return;
                const payload = new URLSearchParams();
                payload.set('subtask_id', String(subtaskId));
                const response = await fetch(subtaskDeleteUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
                    body: payload.toString(),
                });
                const result = await response.json();
                if (!result || result.ok !== true) {
                    if (window.CorePines) {
                        window.CorePines.toast({ type: 'error', message: (result && result.error) ? result.error : 'No se pudo eliminar la subtarea.' });
                    } else {
                        window.crmNotify ? window.crmNotify((result && result.error) ? result.error : 'No se pudo eliminar la subtarea.', 'error') : null;
                    }
                    return;
                }
                await loadSubtasks(taskId);
            });
        });
    };
    const loadSubtasks = async (taskId) => {
        if (!taskId || !subtaskList) return;
        subtaskList.innerHTML = '<p class="label-mono text-[9px] text-secondary">Cargando subtareas...</p>';
        try {
            const response = await fetch(`${subtaskListUrl}&task_id=${encodeURIComponent(String(taskId))}`, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json();
            if (!payload || payload.ok !== true) {
                throw new Error(payload && payload.error ? payload.error : 'No se pudieron cargar subtareas.');
            }
            renderSubtasks(taskId, Array.isArray(payload.items) ? payload.items : [], payload.stats || {});
        } catch (error) {
            subtaskList.innerHTML = `<p class="label-mono text-[9px] text-red-700">${escapeHtml(error.message || 'No se pudieron cargar subtareas.')}</p>`;
        }
    };
    const fillTaskFromButton = async (button) => {
        fields.id.value = button.dataset.id || '';
        fields.title.value = button.dataset.title || '';
        if (fields.taskKind) fields.taskKind.value = button.dataset.taskKind || 'standard';
        fields.description.value = button.dataset.description || '';
        fields.status.value = button.dataset.status || 'por_hacer';
        fields.priority.value = button.dataset.priority || 'media';
        setTaskDatepickerValue(fields.startAt, button.dataset.startAt || '');
        setTaskDatepickerValue(fields.dueAt, button.dataset.dueAt || '');
        if (fields.reminderPolicy) fields.reminderPolicy.value = button.dataset.reminderPolicy || 'inherit';
        if (fields.reminderWindows) fields.reminderWindows.value = button.dataset.reminderWindows || '';
        fields.mediaId.value = button.dataset.mediaId || '';
        fields.prospectId.value = button.dataset.prospectId || '';
        fields.clientId.value = button.dataset.clientId || '';
        if (fields.relatedProspectName) fields.relatedProspectName.value = button.dataset.relatedProspectName || '';
        if (fields.relatedClientName) fields.relatedClientName.value = button.dataset.relatedClientName || '';
        if (fields.categoryId) fields.categoryId.value = button.dataset.categoryId || '0';
        if (fields.prospectId.value && taskLookup.prospect_by_id[String(fields.prospectId.value)]) {
            fields.prospectSearch.value = taskLookup.prospect_by_id[String(fields.prospectId.value)];
        } else if (fields.relatedProspectName?.value) {
            fields.prospectSearch.value = fields.relatedProspectName.value;
        } else {
            fields.prospectSearch.value = '';
        }
        if (fields.clientId.value && taskLookup.client_by_id[String(fields.clientId.value)]) {
            fields.clientSearch.value = taskLookup.client_by_id[String(fields.clientId.value)];
        } else if (fields.relatedClientName?.value) {
            fields.clientSearch.value = fields.relatedClientName.value;
        } else {
            fields.clientSearch.value = '';
        }
        setMultiValues(fields.labelIds, button.dataset.labelIds || '');
        setMultiValues(fields.assigneeIds, button.dataset.assigneeIds || '');
        setMultiValues(fields.groupIds, button.dataset.groupIds || '');
        setMultiValues(fields.reminderTargets, button.dataset.reminderTargets || '');
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            await window.CoreSelect.mount(form);
        }
        if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
            window.CoreSelect.sync(form);
        }
        syncSelectToTagify(fields.assigneeIds, assigneeTagify);
        syncSelectToTagify(fields.labelIds, labelsTagify);
        syncSelectToTagify(fields.reminderTargets, reminderTargetsTagify);
        await renderTaskEditor(fields.description.value || '');
        syncReminderFields();
        updateTaskMediaLabel();
    };
    const renderThreadMessages = (messages) => {
        if (!threadList) return;
        if (!Array.isArray(messages) || messages.length === 0) {
            threadList.innerHTML = '<p class="label-mono text-[9px] text-secondary">Sin mensajes todavía. Sé el primero en comentar.</p>';
            return;
        }
        threadList.innerHTML = messages.map((message) => {
            const mine = Boolean(message.is_me);
            const alignClass = mine ? 'justify-end' : 'justify-start';
            const bubbleClass = mine
                ? 'bg-tertiary text-white border-tertiary/50'
                : 'bg-surface text-primary border-secondary/20';
            const nameLabel = mine ? 'Tú' : escapeHtml(message.user_name || 'Usuario');
            return `
                <div class="flex ${alignClass}">
                    <div class="max-w-[88%] flex items-start gap-2 ${mine ? 'flex-row-reverse' : ''}">
                        <img src="${escapeHtml(message.avatar_url || '')}" alt="${escapeHtml(message.user_name || 'Usuario')}" class="w-7 h-7 rounded-xs border border-secondary/20 object-cover bg-surface">
                        <div class="rounded-md border px-3 py-2 ${bubbleClass}">
                            <p class="label-mono text-[9px] ${mine ? 'text-white/80' : 'text-secondary'}">${nameLabel} · ${escapeHtml(message.created_label || '')}</p>
                            <p class="text-xs mt-1 whitespace-pre-wrap break-words">${escapeHtml(message.message || '')}</p>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
        threadList.scrollTop = threadList.scrollHeight;
    };
    const loadThreadMessages = async (taskId) => {
        if (!taskId || !threadList) return;
        threadList.innerHTML = '<p class="label-mono text-[9px] text-secondary">Cargando conversación...</p>';
        try {
            const response = await fetch(`${threadMessagesUrl}&task_id=${encodeURIComponent(String(taskId))}`, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json();
            if (!payload || payload.ok !== true) {
                throw new Error(payload && payload.error ? payload.error : 'No se pudo cargar el hilo.');
            }
            renderThreadMessages(Array.isArray(payload.messages) ? payload.messages : []);
            if (quickCompleteBtn) {
                const isDone = String(payload.task_status || '') === 'realizada';
                quickCompleteBtn.disabled = isDone || !currentTaskCanOperate;
                quickCompleteBtn.classList.toggle('opacity-60', isDone || !currentTaskCanOperate);
                quickCompleteBtn.textContent = !currentTaskCanOperate ? 'Solo lectura' : (isDone ? 'Ya completada' : 'Completar ahora');
            }
        } catch (error) {
            threadList.innerHTML = `<p class="label-mono text-[9px] text-red-700">${escapeHtml(error.message || 'No se pudo cargar el hilo.')}</p>`;
        }
    };
    const refreshTasksView = () => {
        const ts = Date.now();
        const reloadUrl = `${kanbanReloadUrl}${kanbanReloadUrl.includes('?') ? '&' : '?'}_ts=${ts}`;
        let pushUrl = `admin.php?view=tareas&modo=<?php echo s($modo); ?>&reset_view=1&_ts=${ts}`;
        try {
            const current = new URL(window.location.href);
            current.searchParams.set('_ts', String(ts));
            if (!current.searchParams.get('view')) {
                current.searchParams.set('view', 'tareas');
            }
            if (!current.searchParams.get('modo')) {
                current.searchParams.set('modo', '<?php echo s($modo); ?>');
            }
            pushUrl = `${current.pathname}${current.search}`;
        } catch (_) {}
        if (typeof window.crmRequestMainContentRefresh === 'function') {
            window.crmRequestMainContentRefresh({
                routerUrl: reloadUrl,
                adminFallbackUrl: pushUrl,
            });
            return;
        }
        if (window.htmx) {
            window.htmx.ajax('GET', reloadUrl, {
                target: '#main-content',
                swap: 'innerHTML',
                pushUrl,
            });
            return;
        }
        window.location.href = pushUrl;
    };
    const labelsCatalog = <?php echo json_encode(array_values(array_map(static fn(array $label): array => ['id' => (int) ($label['id'] ?? 0), 'name' => (string) ($label['name'] ?? ''), 'color' => (string) ($label['color'] ?? '#2563EB')], $allLabels)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const showTaskToast = (type, message) => {
        if (window.CorePines) {
            window.CorePines.toast({ type, message });
            return;
        }
        window.crmNotify ? window.crmNotify(message, type === 'error' ? 'error' : 'success') : null;
    };
    const postTaskLabelAction = async (action, payload) => {
        const fd = new FormData();
        Object.keys(payload || {}).forEach((key) => fd.append(key, String(payload[key] ?? '')));
        const response = await fetch(`router.php?view=tareas&action=${encodeURIComponent(action)}&ajax=1`, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const result = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!result || result.ok !== true) {
            throw new Error(result?.error || 'Operación fallida');
        }
        return result;
    };
    const getTaskRowById = (taskId) => document.querySelector(`tr[data-sort-id="${taskId}"]`);
    const getAssignedLabelIdsByTask = (taskId) => {
        const row = getTaskRowById(taskId);
        if (!row) return [];
        return String(row.getAttribute('data-task-label-ids') || '')
            .split(',')
            .map((v) => parseInt(v, 10))
            .filter((v) => Number.isFinite(v) && v > 0);
    };
    const normalizeTaskLabelColor = (value) => {
        const color = String(value || '').trim();
        return /^#[0-9a-fA-F]{6}$/.test(color) ? color : '#2563EB';
    };
    const resolveTaskContextButtons = (root) => {
        if (!(root instanceof HTMLElement)) return { viewButton: null, editButton: null, labelsButton: null, deleteForm: null };
        const viewButton = root.querySelector('[data-task-action="edit"]');
        const editButton = root.querySelector('[data-task-action="edit"]');
        const labelsButton = root.querySelector('[data-task-labels-btn="1"]');
        const deleteForm = root.querySelector('form[hx-post*="action=delete"]');
        return {
            viewButton: viewButton instanceof HTMLElement ? viewButton : null,
            editButton: editButton instanceof HTMLElement ? editButton : null,
            labelsButton: labelsButton instanceof HTMLElement ? labelsButton : null,
            deleteForm: deleteForm instanceof HTMLFormElement ? deleteForm : null,
        };
    };
    const openTaskContextMenu = (root, x, y) => {
        if (!(root instanceof HTMLElement) || !window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        const { viewButton, editButton, labelsButton, deleteForm } = resolveTaskContextButtons(root);
        const items = [];
        if (viewButton instanceof HTMLElement) {
            items.push({ label: 'Ver', onClick: () => { void openView(viewButton); } });
        }
        if (editButton instanceof HTMLElement) {
            items.push({ label: 'Editar', onClick: () => { void openEdit(editButton); } });
        }
        if (labelsButton instanceof HTMLElement) {
            items.push({ label: 'Etiquetas', onClick: () => labelsButton.click() });
        }
        items.push({ separator: true });
        [
            ['status_por_hacer', 'Por hacer'],
            ['status_en_progreso', 'En progreso'],
            ['status_review', 'Review'],
            ['status_realizada', 'Realizada'],
        ].forEach(([action, label]) => {
            items.push({
                label,
                onClick: async () => {
                    try {
                        await contextUpdateTaskStatus(root, action.replace('status_', ''));
                        showTaskToast('success', 'Estado actualizado.');
                        refreshTasksView();
                    } catch (error) {
                        showTaskToast('error', error?.message || 'No se pudo completar la acción.');
                    }
                },
            });
        });
        items.push({ separator: true });
        items.push({
            label: 'Clonar',
            onClick: async () => {
                try {
                    await contextCloneTask(root);
                    showTaskToast('success', 'Tarea clonada.');
                    refreshTasksView();
                } catch (error) {
                    showTaskToast('error', error?.message || 'No se pudo completar la acción.');
                }
            },
        });
        if (deleteForm instanceof HTMLFormElement) {
            items.push({
                label: 'Borrar',
                danger: true,
                onClick: async () => {
                    if (!window.confirm('¿Eliminar esta tarea?')) return;
                    try {
                        await contextDeleteTask(root);
                        showTaskToast('success', 'Tarea eliminada.');
                        refreshTasksView();
                    } catch (error) {
                        showTaskToast('error', error?.message || 'No se pudo completar la acción.');
                    }
                },
            });
        }
        window.CorePines.openContextMenu({ x, y, items });
    };
    const contextCloneTask = async (root) => {
        const { editButton } = resolveTaskContextButtons(root);
        if (!(editButton instanceof HTMLElement)) return;
        const body = new URLSearchParams();
        body.set('title', `${String(editButton.dataset.title || 'Tarea').trim()} (copia)`);
        body.set('description', String(editButton.dataset.description || ''));
        body.set('status', String(editButton.dataset.status || 'por_hacer'));
        body.set('priority', String(editButton.dataset.priority || 'media'));
        body.set('start_at', String(editButton.dataset.startAt || ''));
        body.set('due_at', String(editButton.dataset.dueAt || ''));
        body.set('reminder_policy', String(editButton.dataset.reminderPolicy || 'inherit'));
        body.set('reminder_windows', String(editButton.dataset.reminderWindows || ''));
        body.set('reminder_targets', String(editButton.dataset.reminderTargets || ''));
        body.set('prospect_id', String(editButton.dataset.prospectId || '0'));
        body.set('client_id', String(editButton.dataset.clientId || '0'));
        body.set('related_prospect_name', String(editButton.dataset.relatedProspectName || ''));
        body.set('related_client_name', String(editButton.dataset.relatedClientName || ''));
        body.set('category_id', String(editButton.dataset.categoryId || '0'));
        body.set('task_kind', String(editButton.dataset.taskKind || 'standard'));
        body.set('media_id', String(editButton.dataset.mediaId || '0'));
        body.set('new_labels', '');
        String(editButton.dataset.labelIds || '').split(',').map((v) => v.trim()).filter(Boolean).forEach((id) => body.append('label_ids[]', id));
        String(editButton.dataset.assigneeIds || '').split(',').map((v) => v.trim()).filter(Boolean).forEach((id) => body.append('assignee_ids[]', id));
        String(editButton.dataset.groupIds || '').split(',').map((v) => v.trim()).filter(Boolean).forEach((id) => body.append('group_ids[]', id));
        const response = await fetch(defaultCreateAction, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        document.body.dispatchEvent(new Event('sidebarActualizado'));
    };
    const contextDeleteTask = async (root) => {
        const { deleteForm } = resolveTaskContextButtons(root);
        if (!(deleteForm instanceof HTMLFormElement)) return;
        const baseEndpoint = String(deleteForm.getAttribute('hx-post') || '').trim();
        const endpoint = baseEndpoint === '' ? '' : `${baseEndpoint}${baseEndpoint.includes('?') ? '&' : '?'}ajax=1`;
        if (endpoint === '') return;
        const idInput = deleteForm.querySelector('input[name="id"]');
        const taskId = parseInt(String(idInput instanceof HTMLInputElement ? idInput.value : root.getAttribute('data-task-id') || root.getAttribute('data-sort-id') || '0'), 10) || 0;
        if (taskId <= 0) return;
        const body = new URLSearchParams();
        body.set('id', String(taskId));
        const response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        document.body.dispatchEvent(new Event('sidebarActualizado'));
    };
    const contextUpdateTaskStatus = async (root, status) => {
        const { editButton } = resolveTaskContextButtons(root);
        const taskId = parseInt(String((editButton instanceof HTMLElement ? editButton.dataset.id : '') || root.getAttribute('data-task-id') || root.getAttribute('data-sort-id') || '0'), 10) || 0;
        if (taskId <= 0) return;
        const payload = new URLSearchParams();
        payload.set('id', String(taskId));
        payload.set('status', String(status || 'por_hacer'));
        const response = await fetch(kanbanDropUrl, {
            method: 'POST',
            body: payload.toString(),
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const result = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!result || result.ok !== true) {
            throw new Error(result?.error || 'No se pudo cambiar estado.');
        }
        document.body.dispatchEvent(new Event('sidebarActualizado'));
    };
    const openTaskLabelsPicker = (button) => {
        if (!(button instanceof HTMLElement) || !window.CorePines || typeof window.CorePines.openAssignmentPicker !== 'function') return;
        const taskId = parseInt(String(button.getAttribute('data-task-id') || '0'), 10);
        if (!Number.isFinite(taskId) || taskId <= 0) return;
        const assigned = new Set(getAssignedLabelIdsByTask(taskId));
        const items = labelsCatalog.map((label) => {
            const labelId = Number(label.id || 0);
            return {
                id: labelId,
                label: String(label.name || 'Etiqueta'),
                color: normalizeTaskLabelColor(label.color),
                selected: assigned.has(labelId),
            };
        }).filter((item) => item.id > 0);
        window.CorePines.openAssignmentPicker({
            anchor: button,
            title: 'Etiquetas de la tarea',
            emptyMessage: 'No hay etiquetas disponibles.',
            closeOnToggle: false,
            items,
            onToggle: async (item, shouldAssign) => {
                const labelId = Number(item && item.id ? item.id : 0);
                if (labelId <= 0) return;
                try {
                    if (shouldAssign) {
                        await postTaskLabelAction('assign_label', { task_id: taskId, label_id: labelId });
                    } else {
                        await postTaskLabelAction('unassign_label', { task_id: taskId, label_id: labelId });
                    }
                    refreshTasksView();
                } catch (error) {
                    showTaskToast('error', error?.message || 'No se pudo actualizar la etiqueta.');
                    throw error;
                }
            },
        });
    };
    const fillViewPanel = (button) => {
        const title = String(button.dataset.title || '').trim();
        const description = String(button.dataset.description || '').trim();
        const descriptionText = taskDescriptionText(description);
        const creatorName = String(button.dataset.creatorName || '').trim();
        const prospectName = String(button.dataset.prospectName || '').trim();
        const clientName = String(button.dataset.clientName || '').trim();
        const labelNames = String(button.dataset.labelNames || '').split('|').map((value) => value.trim()).filter(Boolean);
        const assigneeNames = String(button.dataset.assigneeNames || '').split('|').map((value) => value.trim()).filter(Boolean);
        let assignees = assigneeNames;
        try {
            const parsedAssignees = JSON.parse(String(button.dataset.assigneesJson || '[]'));
            if (Array.isArray(parsedAssignees)) assignees = parsedAssignees;
        } catch (_) {
            // Compatibilidad con botones renderizados antes del detalle enriquecido.
        }
        const statusValue = String(button.dataset.status || 'por_hacer').trim();
        const priorityValue = String(button.dataset.priority || 'media').trim();
        const taskKind = String(button.dataset.taskKind || 'standard').trim();
        const isProject = taskKind === 'project';
        const subtasksDone = parseInt(String(button.dataset.subtasksDone || '0'), 10) || 0;
        const subtasksTotal = parseInt(String(button.dataset.subtasksTotal || '0'), 10) || 0;
        if (viewFields.title) viewFields.title.textContent = title || 'Tarea';
        if (viewFields.description) viewFields.description.textContent = descriptionText || 'Sin descripción.';
        if (viewFields.status) viewFields.status.textContent = getStatusLabel(statusValue);
        if (viewFields.priority) viewFields.priority.textContent = getPriorityLabel(priorityValue);
        if (viewFields.createdBy) viewFields.createdBy.textContent = `Creada por: ${creatorName || 'No registrado'}`;
        if (viewFields.start) viewFields.start.textContent = `Inicio: ${formatDate(button.dataset.startAt || '', '-')}`;
        if (viewFields.due) viewFields.due.textContent = `Límite: ${formatDate(button.dataset.dueAt || '', '-')}`;
        let relatedLabel = 'General';
        let relatedUrl = '';
        if (prospectName !== '') {
            relatedLabel = `Lead: ${prospectName}`;
            const prospectId = parseInt(String(button.dataset.prospectId || '0'), 10) || 0;
            if (prospectId > 0) relatedUrl = `router.php?view=prospectos&modo=detalle&id=${prospectId}`;
        } else if (clientName !== '') {
            relatedLabel = `Cliente: ${clientName}`;
            const clientId = parseInt(String(button.dataset.clientId || '0'), 10) || 0;
            if (clientId > 0) relatedUrl = `router.php?view=clientes&modo=detalle&id=${clientId}`;
        }
        if (viewFields.related) viewFields.related.textContent = relatedLabel;
        if (relatedOpenBtn) {
            if (relatedUrl !== '') {
                relatedOpenBtn.classList.remove('hidden');
                relatedOpenBtn.onclick = () => {
                    const prospectId = parseInt(String(button.dataset.prospectId || '0'), 10) || 0;
                    const clientId = parseInt(String(button.dataset.clientId || '0'), 10) || 0;
                    if (prospectId > 0 && typeof window.crmOpenEntityDetail === 'function') {
                        window.crmOpenEntityDetail('prospect', prospectId);
                    } else if (clientId > 0 && typeof window.crmOpenEntityDetail === 'function') {
                        window.crmOpenEntityDetail('client', clientId);
                    } else if (window.htmx) {
                        window.htmx.ajax('GET', relatedUrl, { target: '#main-content', swap: 'innerHTML' });
                    } else {
                        if (typeof window.crmOpenView === 'function') {
                            window.crmOpenView(relatedUrl, { target: '#main-content', swap: 'innerHTML' });
                        } else {
                            window.location.href = relatedUrl.replace('router.php?', 'admin.php?');
                        }
                    }
                    closeModal();
                };
            } else {
                relatedOpenBtn.classList.add('hidden');
                relatedOpenBtn.onclick = null;
            }
        }
        renderAssignees(assignees);
        renderLabels(labelNames);
        if (subtaskPanel) {
            subtaskPanel.classList.toggle('hidden', !isProject);
        }
        updateProjectProgress(subtasksDone, subtasksTotal);
    };
    fields.reminderPolicy?.addEventListener('change', syncReminderFields);
    syncReminderFields();
    const completeCurrentTask = async () => {
        const taskId = parseInt(fields.id.value || '0', 10);
        if (!taskId || !quickCompleteBtn || !currentTaskCanOperate) return;
        quickCompleteBtn.disabled = true;
        try {
            const payload = new URLSearchParams();
            payload.set('id', String(taskId));
            payload.set('status', 'realizada');
            const response = await fetch(kanbanDropUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'HX-Request': 'true',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload.toString(),
            });
            const okHeader = (response.headers.get('X-Task-Status-Ok') || '').trim();
            if (okHeader !== '1') {
                const errHeader = decodeURIComponent((response.headers.get('X-Task-Status-Error') || '').trim());
                throw new Error(errHeader || 'No se pudo completar la tarea.');
            }
            if (viewFields.status) viewFields.status.textContent = 'Realizadas';
            await loadThreadMessages(taskId);
            closeModal();
            refreshTasksView();
        } catch (error) {
            quickCompleteBtn.disabled = false;
            if (window.CorePines) {
                window.CorePines.toast({ type: 'error', message: error.message || 'No se pudo completar la tarea.' });
            } else {
                window.crmNotify ? window.crmNotify(error.message || 'No se pudo completar la tarea.', 'error') : null;
            }
        }
    };

    let openCreateInFlight = false;
    const openCreate = async () => {
        if (openCreateInFlight) {
            return;
        }
        openCreateInFlight = true;
        try {
            await resetForm();
            modalTitle.textContent = 'Nueva tarea';
            showFormModeFloating();
            openModal();
        } finally {
            openCreateInFlight = false;
        }
    };

    const openEdit = async (button) => {
        if (String(button.dataset.canOperate || '0') !== '1') {
            await openView(button);
            return;
        }
        await resetForm();
        modalTitle.textContent = 'Editar tarea';
        await fillTaskFromButton(button);

        form.setAttribute('data-task-endpoint', defaultUpdateAction);
        showFormModeFloating();
        openModal();
    };

    const openView = async (button) => {
        await resetForm();
        modalTitle.textContent = 'Detalle de tarea';
        await fillTaskFromButton(button);
        fillViewPanel(button);
        form.setAttribute('data-task-endpoint', defaultUpdateAction);
        showViewMode();
        currentViewTaskId = parseInt(fields.id.value || '0', 10) || 0;
        currentTaskCanOperate = String(button.dataset.canOperate || '0') === '1';
        if (threadMessage) threadMessage.disabled = !currentTaskCanOperate;
        if (threadSend) threadSend.disabled = !currentTaskCanOperate;
        if (quickCompleteBtn) quickCompleteBtn.disabled = !currentTaskCanOperate;
        if (currentViewTaskId > 0) {
            loadThreadMessages(currentViewTaskId);
            if (String(fields.taskKind?.value || 'standard') === 'project') {
                loadSubtasks(currentViewTaskId);
            } else if (subtaskList) {
                subtaskList.innerHTML = '';
            }
        }
        openModal();
    };

    openCreateBtn?.addEventListener('click', () => { void openCreate(); });
    labelsOpenBtn?.addEventListener('click', openLabelsModal);
    document.querySelectorAll('[data-task-labels-open]').forEach((button) => {
        button.addEventListener('click', openLabelsModal);
    });
    flowOpenBtn?.addEventListener('click', openFlowModal);
    labelsOpenFromTaskBtn?.addEventListener('click', () => {
        closeModal();
        openLabelsModal();
    });
    document.querySelectorAll('[data-task-labels-close="1"]').forEach((button) => {
        button.addEventListener('click', closeLabelsModal);
    });
    document.querySelectorAll('[data-task-flow-close="1"]').forEach((button) => {
        button.addEventListener('click', closeFlowModal);
    });
    document.querySelectorAll('[data-task-labels-btn="1"]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            openTaskLabelsPicker(button);
        });
    });
    document.getElementById('task-modal-close')?.addEventListener('click', closeModal);
    document.getElementById('task-modal-cancel')?.addEventListener('click', closeModal);
    const tasksImportModal = document.getElementById('tasks-import-modal');
    const openTasksImportModal = () => {
        if (!(tasksImportModal instanceof HTMLElement)) return;
        tasksImportModal.classList.remove('hidden');
        if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreFilePond.mount(tasksImportModal));
        }
    };
    const closeTasksImportModal = () => {
        if (tasksImportModal instanceof HTMLElement) tasksImportModal.classList.add('hidden');
    };
    document.querySelectorAll('[data-tasks-import-open="1"]').forEach((button) => button.addEventListener('click', openTasksImportModal));
    document.getElementById('tasks-import-close')?.addEventListener('click', closeTasksImportModal);
    document.getElementById('tasks-import-cancel')?.addEventListener('click', closeTasksImportModal);
    fields.prospectSearch?.addEventListener('input', () => {
        syncProspectIdFromSearch();
        debouncedProspectLookup(fields.prospectSearch?.value || '');
    });
    fields.prospectSearch?.addEventListener('focus', () => {
        if (prospectSuggestions && prospectSuggestions.children.length === 0) {
            debouncedProspectLookup(fields.prospectSearch?.value || '');
        }
    });
    fields.prospectSearch?.addEventListener('change', syncProspectIdFromSearch);
    fields.prospectSearch?.addEventListener('blur', syncProspectIdFromSearch);
    fields.clientSearch?.addEventListener('input', () => {
        syncClientIdFromSearch();
        debouncedClientLookup(fields.clientSearch?.value || '');
    });
    fields.clientSearch?.addEventListener('focus', () => {
        if (clientSuggestions && clientSuggestions.children.length === 0) {
            debouncedClientLookup(fields.clientSearch?.value || '');
        }
    });
    fields.clientSearch?.addEventListener('change', syncClientIdFromSearch);
    fields.clientSearch?.addEventListener('blur', syncClientIdFromSearch);
    fields.mediaId?.addEventListener('input', updateTaskMediaLabel);
    fields.mediaId?.addEventListener('change', updateTaskMediaLabel);
    mediaPickBtn?.addEventListener('click', () => {
        const taskId = Math.max(0, parseInt(String(fields.id?.value || '0'), 10) || 0);
        if (taskId <= 0) return;
        document.body.classList.add('crm-overlay-active');
        window.dispatchEvent(new CustomEvent('core:media-picker:open', {
            detail: {
                targetInputId: 'task-media-id',
                targetLabel: 'Archivos de la tarea #' + taskId,
                entityType: 'task',
                entityId: taskId,
                lockContext: true,
                selectedId: Math.max(0, parseInt(String(fields.mediaId?.value || '0'), 10) || 0),
            },
        }));
    });
    mediaClearBtn?.addEventListener('click', () => {
        if (!fields.mediaId) return;
        fields.mediaId.value = '';
        taskSelectedMediaMeta = null;
        updateTaskMediaLabel();
    });
    const handleTaskMediaPickerSelected = async (event) => {
        const targetInputId = String(event?.detail?.targetInputId || '');
        if (targetInputId === 'task-media-id') {
            taskSelectedMediaMeta = event?.detail?.mediaMeta || null;
            updateTaskMediaLabel();
            return;
        }
        if (targetInputId !== 'task-media-quick-id' || quickMediaTaskId <= 0) return;
        const mediaId = Math.max(0, parseInt(String(event?.detail?.mediaId || quickMediaInput?.value || '0'), 10) || 0);
        if (mediaId <= 0) return;
        try {
            const body = new URLSearchParams({ id: String(quickMediaTaskId), media_id: String(mediaId) });
            const response = await fetch('router.php?view=tareas&action=update_media&ajax=1', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
                body: body.toString(),
                credentials: 'same-origin',
            });
            const payload = await response.json();
            if (!response.ok || !payload || payload.ok !== true) throw new Error(payload?.error || 'No se pudo vincular el archivo.');
            showTaskToast('success', 'Archivo vinculado a la tarea.');
            refreshTasksView();
        } catch (error) {
            showTaskToast('error', error?.message || 'No se pudo vincular el archivo a la tarea.');
        } finally {
            quickMediaTaskId = 0;
        }
    };
    window.addEventListener('core:media-picker:selected', handleTaskMediaPickerSelected, globalListenerOptions);
    document.addEventListener('click', (event) => {
        const opener = event.target instanceof Element ? event.target.closest('[data-task-media-open]') : null;
        if (!(opener instanceof HTMLElement)) return;
        const taskId = Math.max(0, parseInt(String(opener.dataset.taskMediaOpen || '0'), 10) || 0);
        if (taskId <= 0 || typeof window.coreOpenMediaPicker !== 'function') return;
        quickMediaTaskId = taskId;
        if (quickMediaInput) quickMediaInput.value = String(Math.max(0, parseInt(String(opener.dataset.taskMediaId || '0'), 10) || 0));
        window.coreOpenMediaPicker({
            targetInputId: 'task-media-quick-id',
            targetLabel: 'Archivos de la tarea #' + taskId,
            entityType: 'task',
            entityId: taskId,
            lockContext: true,
        });
    }, globalListenerOptions);
    quickCompleteBtn?.addEventListener('click', completeCurrentTask);
    subtaskForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const taskId = currentViewTaskId > 0 ? currentViewTaskId : (parseInt(fields.id.value || '0', 10) || 0);
        if (!taskId || !subtaskTitle) return;
        const title = String(subtaskTitle.value || '').trim();
        if (!title) {
            subtaskTitle.focus();
            return;
        }
        const payload = new URLSearchParams();
        payload.set('task_id', String(taskId));
        payload.set('title', title);
        const response = await fetch(subtaskCreateUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: payload.toString(),
        });
        const result = await response.json();
        if (!result || result.ok !== true) {
            if (window.CorePines) {
                window.CorePines.toast({ type: 'error', message: (result && result.error) ? result.error : 'No se pudo crear la subtarea.' });
            } else {
                window.crmNotify ? window.crmNotify((result && result.error) ? result.error : 'No se pudo crear la subtarea.', 'error') : null;
            }
            return;
        }
        subtaskTitle.value = '';
        await loadSubtasks(taskId);
    });
    threadForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!threadMessage || !threadSend) return;
        const taskId = currentViewTaskId > 0 ? currentViewTaskId : (parseInt(fields.id.value || '0', 10) || 0);
        if (!taskId) {
            return;
        }
        const message = String(threadMessage.value || '').trim();
        if (!message) {
            threadMessage.focus();
            return;
        }
        threadSend.disabled = true;
        try {
            const payload = new URLSearchParams();
            payload.set('task_id', String(taskId));
            payload.set('message', message);
            const response = await fetch(threadPostUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload.toString(),
            });
            const result = await response.json();
            if (!result || result.ok !== true) {
                throw new Error(result && result.error ? result.error : 'No se pudo enviar el mensaje.');
            }
            threadMessage.value = '';
            await loadThreadMessages(taskId);
        } catch (error) {
            if (window.CorePines) {
                window.CorePines.toast({ type: 'error', message: error.message || 'No se pudo enviar el mensaje.' });
            } else {
                window.crmNotify ? window.crmNotify(error.message || 'No se pudo enviar el mensaje.', 'error') : null;
            }
        } finally {
            threadSend.disabled = false;
        }
    });
    form.addEventListener('click', (event) => {
        const btn = event.target instanceof HTMLElement ? event.target.closest('button') : null;
        if (!(btn instanceof HTMLButtonElement)) return;
        if (btn.id !== 'task-submit-button' && !btn.hasAttribute('type')) {
            btn.setAttribute('type', 'button');
        }
    }, true);
    formSubmitButton?.addEventListener('click', () => {
        allowTaskFormSubmit = true;
    }, true);
    form.addEventListener('submit', async (event) => {
        if (!allowTaskFormSubmit) {
            event.preventDefault();
            return;
        }
        allowTaskFormSubmit = false;
        const submitter = event.submitter;
        if (submitter instanceof HTMLElement && submitter.id !== 'task-submit-button') {
            event.preventDefault();
            return;
        }
        if (submitter instanceof HTMLElement && descriptionEditorHolder && descriptionEditorHolder.contains(submitter)) {
            event.preventDefault();
            return;
        }
        event.preventDefault();
        if (taskEditorInstance && window.CoreRichEditor) {
            await window.CoreRichEditor.syncHidden(taskEditorInstance, fields.description, document.getElementById('task-description-json')).catch(() => {});
        }
        syncProspectIdFromSearch();
        syncClientIdFromSearch();
        const baseEndpoint = String(form.getAttribute('data-task-endpoint') || '').trim();
        if (baseEndpoint === '') {
            showTaskToast('error', 'No se pudo resolver la ruta de guardado de la tarea.');
            return;
        }
        const ajaxEndpoint = `${baseEndpoint}${baseEndpoint.includes('?') ? '&' : '?'}ajax=1`;
        const directAssigneeIds = expandTaskGroupsToDirectAssignees();
        const formData = new FormData(form);
        // El grupo se conserva como entrada de respaldo para el servidor y
        // todos sus miembros se fuerzan además como staff directo.
        formData.delete('assignee_ids[]');
        directAssigneeIds.forEach((userId) => formData.append('assignee_ids[]', userId));
        const submitButtonEl = submitButton instanceof HTMLButtonElement ? submitButton : null;
        const previousSubmitHtml = submitButtonEl ? submitButtonEl.innerHTML : '';
        if (submitButtonEl) {
            submitButtonEl.disabled = true;
            submitButtonEl.classList.add('opacity-60', 'pointer-events-none');
            submitButtonEl.innerHTML = 'Guardando...';
        }
        try {
            const response = await fetch(ajaxEndpoint, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida del servidor.' }));
            if (!response.ok || !result || result.ok !== true) {
                throw new Error(result?.error || `HTTP ${response.status}`);
            }
            closeModal();
            showTaskToast('success', fields.id?.value ? 'Tarea actualizada.' : 'Tarea creada.');
            document.body.dispatchEvent(new Event('sidebarActualizado'));
            refreshTasksView();
        } catch (error) {
            showTaskToast('error', error?.message || 'No se pudo guardar la tarea.');
        } finally {
            if (submitButtonEl) {
                submitButtonEl.disabled = false;
                submitButtonEl.classList.remove('opacity-60', 'pointer-events-none');
                submitButtonEl.innerHTML = previousSubmitHtml;
            }
        }
    });
    descriptionFallback?.addEventListener('input', () => {
        fields.description.value = String(descriptionFallback.value || '').trim();
    });
    document.querySelectorAll('[data-task-action="edit"]').forEach((button) => {
        button.addEventListener('click', () => { void openEdit(button); });
    });

    const shouldIgnoreTaskRowClick = (target) => {
        if (!target) return false;
        return !!target.closest('button, a, form, input, select, textarea, label, [data-task-action]');
    };

    const taskRows = Array.from(document.querySelectorAll('tbody tr.group'));
    taskRows.forEach((row) => {
        row.classList.add('cursor-pointer');
        row.addEventListener('contextmenu', (event) => {
            event.preventDefault();
            event.stopPropagation();
            openTaskContextMenu(row, event.clientX, event.clientY);
        });
        row.addEventListener('click', (event) => {
            if (shouldIgnoreTaskRowClick(event.target)) {
                return;
            }
            const editButton = row.querySelector('[data-task-action="edit"]');
            if (!editButton) {
                return;
            }
            void openView(editButton);
        });
    });

    const taskCards = Array.from(document.querySelectorAll('[data-kanban-card="1"]'));
    taskCards.forEach((card) => {
        card.addEventListener('contextmenu', (event) => {
            event.preventDefault();
            event.stopPropagation();
            openTaskContextMenu(card, event.clientX, event.clientY);
        });
        card.addEventListener('click', (event) => {
            if (shouldIgnoreTaskRowClick(event.target)) {
                return;
            }
            const editButton = card.querySelector('[data-task-action="edit"]');
            if (!editButton) {
                return;
            }
            void openView(editButton);
        });
    });
    const labelsOpenFromRoute = <?php echo $labelsModalOpen ? 'true' : 'false'; ?>;
    if (labelsOpenFromRoute) {
        openLabelsModal();
    }
    const openTaskIdFromRoute = <?php echo (int) $openTaskIdFromRoute; ?>;
    if (openTaskIdFromRoute > 0) {
        const candidate = document.querySelector(`[data-task-action="edit"][data-id="${openTaskIdFromRoute}"]`);
        if (candidate) {
            void openView(candidate);
        }
    }

    const kanbanCards = Array.from(document.querySelectorAll('[data-kanban-card="1"]'));
    const kanbanColumns = Array.from(document.querySelectorAll('[data-kanban-column="1"]'));

    const dragActiveClass = ['opacity-70'];
    const columnActiveClass = ['ring-2', 'ring-tertiary/40'];
    const cardDraggingClass = ['border-tertiary/50', 'bg-tertiary/5'];
    let draggingCard = null;
    let dragGhost = null;
    let dragOrigin = null;
    let persistInFlight = false;
    const placeholder = document.createElement('div');
    placeholder.className = 'h-16 rounded-md border-2 border-dashed border-tertiary/40 bg-tertiary/5';

    const getColumnBody = (column) => column.querySelector('.space-y-3');
    const removePlaceholder = () => {
        if (placeholder.parentNode) {
            placeholder.parentNode.removeChild(placeholder);
        }
    };
    const cleanupDragVisual = () => {
        kanbanColumns.forEach((column) => column.classList.remove(...columnActiveClass));
        removePlaceholder();
        if (dragGhost && dragGhost.parentNode) {
            dragGhost.parentNode.removeChild(dragGhost);
        }
        dragGhost = null;
    };
    const rollbackDragMove = () => {
        if (!draggingCard || !dragOrigin || !dragOrigin.parent) return;
        const parent = dragOrigin.parent;
        const next = dragOrigin.nextSibling;
        if (next && next.parentNode === parent) {
            parent.insertBefore(draggingCard, next);
        } else {
            parent.appendChild(draggingCard);
        }
        draggingCard.dataset.taskStatus = dragOrigin.status;
        updateKanbanCounters();
    };
    const persistTaskStatus = async (taskId, status) => {
        if (!taskId || !status || persistInFlight) {
            return { ok: false, error: 'Solicitud inválida.' };
        }
        persistInFlight = true;
        try {
            const payload = new URLSearchParams();
            payload.set('id', String(taskId));
            payload.set('status', String(status));
            const response = await fetch(kanbanDropUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'HX-Request': 'true',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload.toString(),
            });
            const okHeader = (response.headers.get('X-Task-Status-Ok') || '').trim();
            const rawError = (response.headers.get('X-Task-Status-Error') || '').trim();
            const error = rawError ? decodeURIComponent(rawError) : '';
            if (okHeader === '1') {
                return { ok: true, error: '' };
            }
            if (okHeader === '0') {
                return { ok: false, error: error || 'No se pudo guardar el estado.' };
            }
            const bodyText = await response.text();
            let derivedError = '';
            if (bodyText.includes('No tienes permisos')) {
                derivedError = 'No tienes permisos para editar tareas.';
            } else if (bodyText.includes('ID de tarea no válido')) {
                derivedError = 'ID de tarea no válido.';
            } else if (bodyText.includes('Estado de tarea no válido')) {
                derivedError = 'Estado de tarea no válido.';
            }
            return { ok: false, error: derivedError || 'El servidor no confirmó el guardado del estado.' };
        } catch (error) {
            return { ok: false, error: 'Error de red al guardar el estado.' };
        } finally {
            persistInFlight = false;
        }
    };
    const updateKanbanCounters = () => {
        kanbanColumns.forEach((column) => {
            const body = getColumnBody(column);
            const headerCount = column.querySelector('header span');
            if (!body || !headerCount) return;
            const count = body.querySelectorAll('[data-kanban-card="1"]').length;
            headerCount.textContent = String(count);
        });
    };
    const placePlaceholder = (column, clientY) => {
        const body = getColumnBody(column);
        if (!body) return;
        const cards = Array.from(body.querySelectorAll('[data-kanban-card="1"]')).filter((card) => card !== draggingCard);
        let inserted = false;
        for (const card of cards) {
            const rect = card.getBoundingClientRect();
            const midpoint = rect.top + rect.height / 2;
            if (clientY < midpoint) {
                body.insertBefore(placeholder, card);
                inserted = true;
                break;
            }
        }
        if (!inserted) {
            body.appendChild(placeholder);
        }
    };
    const parseTransferPayload = (event) => {
        let taskId = '';
        let sourceStatus = '';
        if (!event.dataTransfer) return { taskId, sourceStatus };
        const plain = (event.dataTransfer.getData('text/plain') || '').trim();
        if (plain !== '') {
            try {
                const parsed = JSON.parse(plain);
                taskId = String(parsed.task_id || '').trim();
                sourceStatus = String(parsed.task_status || '').trim();
            } catch (error) {
                taskId = '';
            }
        }
        if (!taskId) {
            taskId = (event.dataTransfer.getData('text/task-id') || '').trim();
            sourceStatus = (event.dataTransfer.getData('text/task-status') || '').trim();
        }
        return { taskId, sourceStatus };
    };

    if (kanbanCards.length > 0 && kanbanColumns.length > 0) {
        kanbanCards.forEach((card) => {
            card.setAttribute('draggable', 'true');
            card.addEventListener('dragstart', (event) => {
            const taskId = (card.dataset.taskId || '').trim();
            const sourceStatus = (card.dataset.taskStatus || '').trim();
            if (!taskId || !event.dataTransfer) {
                event.preventDefault();
                return;
            }

            draggingCard = card;
            dragOrigin = {
                parent: card.parentNode,
                nextSibling: card.nextSibling,
                status: sourceStatus,
            };
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.dropEffect = 'move';
            event.dataTransfer.setData('text/task-id', taskId);
            event.dataTransfer.setData('text/task-status', sourceStatus);
            event.dataTransfer.setData('text/plain', JSON.stringify({
                task_id: taskId,
                task_status: sourceStatus,
            }));

            dragGhost = card.cloneNode(true);
            dragGhost.style.position = 'fixed';
            dragGhost.style.top = '-9999px';
            dragGhost.style.left = '-9999px';
            dragGhost.style.width = `${card.offsetWidth}px`;
            dragGhost.style.pointerEvents = 'none';
            dragGhost.style.opacity = '0.95';
            dragGhost.style.zIndex = '9999';
            document.body.appendChild(dragGhost);
            event.dataTransfer.setDragImage(dragGhost, 24, 16);

            card.classList.add(...dragActiveClass);
            card.classList.add(...cardDraggingClass);
        });

            card.addEventListener('dragend', () => {
            if (draggingCard) {
                draggingCard.classList.remove(...dragActiveClass);
                draggingCard.classList.remove(...cardDraggingClass);
            }
            draggingCard = null;
            dragOrigin = null;
            cleanupDragVisual();
            });
        });

        kanbanColumns.forEach((column) => {
            const body = getColumnBody(column);
            if (!body) return;

            column.addEventListener('dragover', (event) => {
            event.preventDefault();
            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'move';
            }
            column.classList.add(...columnActiveClass);
            placePlaceholder(column, event.clientY);
        });

            column.addEventListener('dragleave', (event) => {
            const related = event.relatedTarget;
            if (related && column.contains(related)) return;
            column.classList.remove(...columnActiveClass);
        });

            column.addEventListener('drop', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const status = (column.dataset.status || '').trim();
            if (!status) {
                cleanupDragVisual();
                return;
            }

            let taskId = draggingCard ? String(draggingCard.dataset.taskId || '').trim() : '';
            let sourceStatus = draggingCard ? String(draggingCard.dataset.taskStatus || '').trim() : '';
            if (!taskId) {
                const parsed = parseTransferPayload(event);
                taskId = parsed.taskId;
                sourceStatus = parsed.sourceStatus;
            }
            if (!taskId) {
                cleanupDragVisual();
                return;
            }

            if (draggingCard && sourceStatus !== status) {
                if (placeholder.parentNode === body) {
                    body.insertBefore(draggingCard, placeholder);
                } else {
                    body.appendChild(draggingCard);
                }
                draggingCard.dataset.taskStatus = status;
                updateKanbanCounters();
            }

            cleanupDragVisual();

            if (sourceStatus === status) {
                return;
            }

            persistTaskStatus(taskId, status).then((result) => {
                if (result.ok) {
                    refreshTasksView();
                    return;
                }
                rollbackDragMove();
                if (result.error) {
                    if (window.CorePines) {
                        window.CorePines.toast({ type: 'error', message: result.error });
                    } else {
                        window.crmNotify ? window.crmNotify(result.error, 'error') : null;
                    }
                }
            });
            });
        });
    }
    initEnhancedTaskSelectors();
    const autoOpenCreateFromRoute = <?php echo $openModalFromRoute ? 'true' : 'false'; ?>;
    if (autoOpenCreateFromRoute) {
        void openCreate();
    }
    const pendingQuickCreate = window.__crmQuickCreateIntent || null;
    if (pendingQuickCreate && String(pendingQuickCreate.entity || '').trim().toLowerCase() === 'tarea') {
        window.__crmQuickCreateIntent = null;
        if (modal instanceof HTMLElement && modal.classList.contains('hidden')) {
            void openCreate();
        }
    }
    const handleTaskQuickCreate = (event) => {
        const entity = String(event?.detail?.entity || '').trim().toLowerCase();
        if (entity !== 'tarea' && entity !== 'task') {
            return;
        }
        if (modal instanceof HTMLElement && !modal.classList.contains('hidden')) {
            return;
        }
        void openCreate();
    };
    window.addEventListener('crm:quick-create', handleTaskQuickCreate, globalListenerOptions);
    updateTaskMediaLabel();
    window.__tasksViewCleanup = () => {
        if (globalListenerController) {
            try { globalListenerController.abort(); } catch (_) {}
        }
        ['prospect', 'client'].forEach((entityType) => {
            const controller = entityLookupAbort[entityType];
            if (controller && typeof controller.abort === 'function') {
                try { controller.abort(); } catch (_) {}
            }
        });
        [modal, labelsModalRoot, flowModalRoot].forEach((node) => {
            if (node instanceof HTMLElement) {
                node.remove();
            }
        });
    };
})();
</script>
<script data-fragment-script="tasks-bulk-status-v1">
(() => {
    const root = document.querySelector('[data-core-list="tareas"]');
    if (!(root instanceof HTMLElement) || root.dataset.tasksBulkStatusMounted === '1') {
        return;
    }
    const form = root.querySelector('[data-tasks-bulk-status-form]');
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    root.dataset.tasksBulkStatusMounted = '1';

    const notify = (type, message) => {
        if (window.CorePines && typeof window.CorePines.toast === 'function') {
            window.CorePines.toast({ type, message });
            return;
        }
        if (typeof window.crmNotify === 'function') {
            window.crmNotify(message, type === 'error' ? 'error' : 'success');
        }
    };
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const selection = window.CoreList && typeof window.CoreList.getBulkSelection === 'function'
            ? window.CoreList.getBulkSelection(root)
            : { ids: [] };
        const taskIds = Array.isArray(selection.ids) ? selection.ids : [];
        const status = String(new FormData(form).get('status') || '').trim();
        if (taskIds.length === 0) {
            notify('error', 'Selecciona al menos una tarea.');
            return;
        }
        if (status === '') {
            notify('error', 'Selecciona el nuevo estado.');
            return;
        }

        const submit = form.querySelector('button[type="submit"]');
        if (submit instanceof HTMLButtonElement) {
            submit.disabled = true;
        }
        try {
            const body = new FormData();
            body.append('status', status);
            taskIds.forEach((taskId) => body.append('task_ids[]', String(taskId)));
            const response = await fetch(root.dataset.tasksBulkStatusUrl || '', {
                method: 'POST',
                body,
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok || !payload.ok) {
                throw new Error(String(payload.error || 'No se pudieron actualizar las tareas seleccionadas.'));
            }
            notify('success', String(payload.message || 'Tareas actualizadas.'));
            if (window.CoreList && typeof window.CoreList.clearBulkSelection === 'function') {
                window.CoreList.clearBulkSelection(root);
            }
            const routerUrl = root.dataset.tasksBulkReloadUrl || 'router.php?view=tareas&modo=lista';
            const pushUrl = root.dataset.tasksBulkReloadPushUrl || 'admin.php?view=tareas&modo=lista';
            if (typeof window.crmRequestMainContentRefresh === 'function') {
                window.crmRequestMainContentRefresh({ routerUrl, adminFallbackUrl: pushUrl });
            } else if (window.htmx) {
                window.htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML', pushUrl });
            } else {
                window.location.href = pushUrl;
            }
        } catch (error) {
            notify('error', error instanceof Error ? error.message : 'No se pudieron actualizar las tareas seleccionadas.');
        } finally {
            if (submit instanceof HTMLButtonElement) {
                submit.disabled = false;
            }
        }
    });
})();
</script>
