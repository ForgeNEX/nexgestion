<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/notas.php - Hub 360 de notas (lista, cuadrícula, categorías)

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
require_once __DIR__ . '/../actions/notas/_note_utils.php';
if (!function_exists('notas_view_table_exists')) {
    function notas_view_table_exists(PDO $pdo, string $table): bool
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

if (!function_exists('notas_view_preview')) {
    function notas_view_preview(string $content, int $limit = 260): string
    {
        $plain = trim(strip_tags($content));
        $normalized = trim(preg_replace('/\s+/u', ' ', $plain) ?? '');
        if (mb_strlen($normalized, 'UTF-8') <= $limit) {
            return $normalized;
        }
        return mb_substr($normalized, 0, $limit, 'UTF-8') . '...';
    }
}

if (!function_exists('notas_view_origin_meta')) {
    function notas_view_origin_meta(string $itemType, string $sourceType = ''): array
    {
        if ($itemType === 'task') {
            return ['key' => 'tareas', 'label' => 'Tareas', 'chip' => ui_badge_classes('info', 'soft', 'sm')];
        }
        if ($itemType === 'client_note') {
            return ['key' => 'clientes', 'label' => 'Clientes', 'chip' => ui_badge_classes('success', 'soft', 'sm')];
        }
        if ($itemType === 'prospect_note') {
            return ['key' => 'prospectos', 'label' => 'Prospectos', 'chip' => ui_badge_classes('info', 'soft', 'sm')];
        }
        if ($sourceType === 'external') {
            return ['key' => 'externo', 'label' => 'Externo', 'chip' => ui_badge_classes('special', 'soft', 'sm')];
        }
        return ['key' => 'notas', 'label' => 'Notas', 'chip' => ui_badge_classes('warning', 'soft', 'sm')];
    }
}

if (!function_exists('notas_view_category_color')) {
    function notas_view_category_color(string $category, array $categoryColors = []): string
    {
        $raw = trim($category);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $raw) === 1) {
            return strtoupper($raw);
        }
        $key = mb_strtolower($raw, 'UTF-8');
        $managedColor = strtoupper(trim((string) ($categoryColors[$key] ?? '')));
        return preg_match('/^#[0-9A-F]{6}$/', $managedColor) === 1 ? $managedColor : '';
    }
}

if (!function_exists('notas_view_category_palette')) {
    function notas_view_category_palette(string $category, array $categoryColors = []): array
    {
        $resolvedColor = notas_view_category_color($category, $categoryColors);
        if ($resolvedColor !== '') {
            return ['card' => '', 'dot' => '', 'style' => 'background-color:' . $resolvedColor . ';border-color:' . $resolvedColor . ';'];
        }
        $palettes = [
            ['card' => 'bg-violet-100 border-violet-200', 'dot' => 'bg-violet-400'],
            ['card' => 'bg-sky-100 border-sky-200', 'dot' => 'bg-sky-400'],
            ['card' => 'bg-emerald-100 border-emerald-200', 'dot' => 'bg-emerald-400'],
            ['card' => 'bg-amber-100 border-amber-200', 'dot' => 'bg-amber-400'],
            ['card' => 'bg-rose-100 border-rose-200', 'dot' => 'bg-rose-400'],
            ['card' => 'bg-cyan-100 border-cyan-200', 'dot' => 'bg-cyan-400'],
        ];
        $key = mb_strtolower(trim($category), 'UTF-8');
        $index = abs((int) crc32($key)) % count($palettes);
        $palette = $palettes[$index];
        $palette['style'] = '';
        return $palette;
    }
}

if (!function_exists('notas_view_is_dark_color')) {
    function notas_view_is_dark_color(string $value): bool
    {
        $hex = trim($value);
        if (preg_match('/^#([0-9a-fA-F]{6})$/', $hex, $m) !== 1) {
            return false;
        }
        $rgb = $m[1];
        $r = hexdec(substr($rgb, 0, 2));
        $g = hexdec(substr($rgb, 2, 2));
        $b = hexdec(substr($rgb, 4, 2));
        $luminance = (0.299 * $r) + (0.587 * $g) + (0.114 * $b);
        return $luminance < 150;
    }
}

if (!function_exists('notas_view_category_label')) {
    function notas_view_category_label(string $value): string
    {
        $raw = trim($value);
        if ($raw === '') {
            return 'Sin categoría';
        }
        if (strcasecmp($raw, 'general') === 0) {
            return 'Sin categoría';
        }
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $raw) === 1) {
            return 'Sin categoría';
        }
        return $raw;
    }
}

if (!function_exists('notas_view_assignees_label')) {
    /** @param array<int, array{id?:int,name?:string}> $assignees */
    function notas_view_assignees_label(array $assignees): string
    {
        $names = array_values(array_filter(array_map(
            static fn(array $assignee): string => trim((string) ($assignee['name'] ?? '')),
            $assignees
        )));
        return implode(', ', $names);
    }
}

$action_ok = null;
$action_error = null;
if (isset($notes_action_result) && is_array($notes_action_result)) {
    $action_ok = (bool) ($notes_action_result['ok'] ?? false);
    $action_error = (string) ($notes_action_result['error'] ?? '');
}
$canExportManualNotes = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'notas.exportar', $current_group_id);
$canImportManualNotes = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'notas.importar', $current_group_id);
$canEditNotesLayout = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'notas.layout_editar', $current_group_id);

// MD4-300: Notas deja de tener un dashboard dedicado (`modo=panel`,
// `notes_dashboard`, 8 grupos GridStack). `modo=panel`, un `modo` vacío o
// cualquier otro valor son aliases compatibles que resuelven a la vista
// operativa preferida del usuario, persistida en la cookie
// `crm_notas_view_mode` (con `lista` por defecto). `modo=cuadricula` conserva
// su propia rama: es un modo operativo real —una cuadrícula de tarjetas con
// su propio GridStack de disposición—, no un dashboard.
$preferredOperationalModeParam = strtolower(trim((string) ($_GET['modo'] ?? ($_COOKIE['crm_notas_view_mode'] ?? 'lista'))));
$preferredOperationalMode = in_array($preferredOperationalModeParam, ['cuadricula', 'lista'], true) ? $preferredOperationalModeParam : 'lista';

$savedNotesViewSetting = [];
if (isset($current_user_id) && (int) $current_user_id > 0) {
    try {
        $savedStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $savedStmt->execute([
            ':user_id' => (int) $current_user_id,
            ':setting_key' => 'notes_view_filters_v1',
        ]);
        $savedRaw = (string) ($savedStmt->fetchColumn() ?: '');
        if ($savedRaw !== '') {
            $savedDecoded = json_decode($savedRaw, true);
            if (is_array($savedDecoded)) {
                $savedNotesViewSetting = $savedDecoded;
            }
        }
    } catch (Throwable $e) {
        $savedNotesViewSetting = [];
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$categoryFilter = trim((string) ($_GET['category'] ?? ''));
$tagFilter = trim((string) ($_GET['tag'] ?? ''));
$originFilter = strtolower(trim((string) ($_GET['origin'] ?? 'notas')));
if (!in_array($originFilter, ['', 'notas', 'tareas', 'clientes', 'prospectos', 'externo'], true)) {
    $originFilter = 'notas';
}
$sourceScope = 'manual';
$clientFilter = (int) ($_GET['client_id'] ?? 0);
$prospectFilter = (int) ($_GET['prospect_id'] ?? 0);
$assigneeFilter = (int) ($_GET['assignee_id'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, [10, 25, 50, 100], true)) {
    $perPage = 25;
}
$cursor = trim((string) ($_GET['cursor'] ?? ''));
$cursorDir = strtolower(trim((string) ($_GET['cursor_dir'] ?? 'next')));
if (!in_array($cursorDir, ['next', 'prev'], true)) {
    $cursorDir = 'next';
}
$notesSortOptions = [
    'created_desc' => 'Recientes',
    'title_asc' => 'Título A-Z',
    'origin_asc' => 'Origen',
    'category_asc' => 'Categoría',
];
$notesSort = strtolower(trim((string) ($_GET['sort'] ?? 'created_desc')));
if (!array_key_exists($notesSort, $notesSortOptions)) {
    $notesSort = 'created_desc';
}
$notesGridViewDefaults = [
    'sort' => 'created_desc',
    'columns' => [
        'fecha' => true,
        'titulo' => true,
        'categoria' => true,
        'vinculo' => true,
        'acciones' => true,
    ],
];
$notesGridView = $notesGridViewDefaults;
$notesStickyLayout = [];
if (isset($current_user_id) && (int) $current_user_id > 0) {
    try {
        $gridStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $gridStmt->execute([
            ':user_id' => (int) $current_user_id,
            ':setting_key' => 'notes_grid_view_v1',
        ]);
        $gridRaw = (string) ($gridStmt->fetchColumn() ?: '');
        if ($gridRaw !== '') {
            $decoded = json_decode($gridRaw, true);
            if (is_array($decoded)) {
                $sort = strtolower(trim((string) ($decoded['sort'] ?? '')));
                if (in_array($sort, ['created_desc', 'title_asc', 'origin_asc', 'category_asc'], true)) {
                    $notesGridView['sort'] = $sort;
                }
                $cols = isset($decoded['columns']) && is_array($decoded['columns']) ? $decoded['columns'] : [];
                foreach (array_keys($notesGridViewDefaults['columns']) as $colKey) {
                    if (array_key_exists($colKey, $cols)) {
                        $notesGridView['columns'][$colKey] = (bool) $cols[$colKey];
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $notesGridView = $notesGridViewDefaults;
    }
    try {
        $layoutStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $layoutStmt->execute([
            ':user_id' => (int) $current_user_id,
            ':setting_key' => 'ui_layout_notes_sticky_v1',
        ]);
        $layoutRaw = (string) ($layoutStmt->fetchColumn() ?: '');
        if ($layoutRaw !== '') {
            $layoutDecoded = json_decode($layoutRaw, true);
            if (is_array($layoutDecoded)) {
                $notesStickyLayout = $layoutDecoded;
            }
        }
    } catch (Throwable $e) {
        $notesStickyLayout = [];
    }
}
$openCreateParam = ((string) ($_GET['open_create'] ?? ($_GET['crear'] ?? '0'))) === '1';
$noteCategoryModalOpen = ((string) ($_GET['category_modal'] ?? '0')) === '1';
$focusNoteId = (int) ($_GET['focus_note'] ?? 0);

// `modo=panel` ya no tiene rama propia: se resuelve como cualquier otro alias
// a través de `$preferredOperationalMode` (cookie o `lista` por defecto).
$mode = $preferredOperationalMode;

if (isset($current_user_id) && (int) $current_user_id > 0) {
    try {
        $settingValue = json_encode([
            'source_scope' => $sourceScope,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($settingValue !== false) {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $saveStmt = $pdo->prepare('INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at) VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(user_id, setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = CURRENT_TIMESTAMP');
            } else {
                $saveStmt = $pdo->prepare('INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at) VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP');
            }
            $saveStmt->execute([
                ':user_id' => (int) $current_user_id,
                ':setting_key' => 'notes_view_filters_v1',
                ':setting_value' => $settingValue,
            ]);
        }
    } catch (Throwable $e) {
        // noop
    }
}

$filtersQuery = http_build_query([
    'view' => 'notas',
    'modo' => $mode,
    'search' => $search,
    'category' => $categoryFilter,
    'tag' => $tagFilter,
    'origin' => $originFilter,
    'source_scope' => $sourceScope,
    'client_id' => $clientFilter > 0 ? $clientFilter : '',
    'prospect_id' => $prospectFilter > 0 ? $prospectFilter : '',
    'assignee_id' => $assigneeFilter > 0 ? $assigneeFilter : '',
    'focus_note' => $focusNoteId > 0 ? $focusNoteId : '',
    'page' => $page,
    'per_page' => $perPage,
]);

$coreNotesExists = notas_view_table_exists($pdo, 'core_notes');
$coreNoteAssignmentsExists = notas_view_table_exists($pdo, 'core_note_assignments');
$taskAssignmentsExists = notas_view_table_exists($pdo, 'task_assignments');
$clientNotesExists = notas_view_table_exists($pdo, 'client_notes');
$fetchCap = max(300, $perPage * 20);

$includeCore = $focusNoteId > 0
    || (in_array($originFilter, ['', 'notas', 'externo'], true) && in_array($sourceScope, ['manual', 'all', 'automatic'], true));
$includeTasks = in_array($originFilter, ['', 'tareas'], true) && in_array($sourceScope, ['automatic', 'all'], true);
$includeClientNotes = in_array($originFilter, ['', 'clientes'], true) && in_array($sourceScope, ['automatic', 'all'], true);
$includeProspectNotes = in_array($originFilter, ['', 'prospectos'], true) && in_array($sourceScope, ['automatic', 'all'], true);
if ($tagFilter !== '') {
    // Las etiquetas se almacenan solo en core_notes.
    $includeTasks = false;
    $includeClientNotes = false;
    $includeProspectNotes = false;
}

$userOptions = [];
$clientOptions = [];
$prospectOptions = [];
$taskOptions = [];
$items = [];
$categoryCatalog = [];

try {
    $usersStmt = $pdo->query('SELECT id, name, email FROM users ORDER BY name ASC');
    $userOptions = $usersStmt ? $usersStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $clientsStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1200');
    $clientOptions = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $prospectsStmt = $pdo->query('SELECT id, name FROM prospects ORDER BY name ASC LIMIT 1200');
    $prospectOptions = $prospectsStmt ? $prospectsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $tasksStmt = $pdo->query("SELECT id, title FROM tasks WHERE COALESCE(title, '') <> '' ORDER BY updated_at DESC, id DESC LIMIT 1200");
    $taskOptions = $tasksStmt ? $tasksStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $userOptions = [];
    $clientOptions = [];
    $prospectOptions = [];
    $taskOptions = [];
}

$managedNoteCategories = [];
try {
    $managedNoteCategories = notas_listar_categorias($pdo, false);
} catch (Throwable $e) {
    $managedNoteCategories = [];
}

if ($coreNotesExists && $includeCore) {
    try {
        $sqlCore = "
            SELECT
                n.id,
                n.title,
                n.content,
                n.content_json,
                n.category,
                n.source_type,
                n.source_module,
                n.source_ref,
                n.is_editable,
                n.client_id,
                n.prospect_id,
                n.task_id,
                n.media_id,
                n.created_at,
                n.updated_at,
                u.name AS creator_name,
                t.title AS task_title,
                c.name AS client_name,
                p.name AS prospect_name
            FROM core_notes n
            LEFT JOIN users u ON u.id = n.created_by_user_id
            LEFT JOIN tasks t ON t.id = n.task_id
            LEFT JOIN clients c ON c.id = n.client_id
            LEFT JOIN prospects p ON p.id = n.prospect_id
            WHERE 1=1
        ";
        $coreParams = [];
        if ($focusNoteId > 0) {
            $sqlCore .= " AND n.id = :focus_note_id";
            $coreParams[':focus_note_id'] = $focusNoteId;
        } else {
            if ($clientFilter > 0) {
                $sqlCore .= " AND n.client_id = :client_id";
                $coreParams[':client_id'] = $clientFilter;
            }
            if ($prospectFilter > 0) {
                $sqlCore .= " AND n.prospect_id = :prospect_id";
                $coreParams[':prospect_id'] = $prospectFilter;
            }
            if ($search !== '') {
                $sqlCore .= " AND (
                    n.title LIKE :core_search_title
                    OR n.content LIKE :core_search_content
                    OR n.category LIKE :core_search_category
                    OR c.name LIKE :core_search_client
                    OR p.name LIKE :core_search_prospect
                )";
                $coreSearch = '%' . $search . '%';
                $coreParams[':core_search_title'] = $coreSearch;
                $coreParams[':core_search_content'] = $coreSearch;
                $coreParams[':core_search_category'] = $coreSearch;
                $coreParams[':core_search_client'] = $coreSearch;
                $coreParams[':core_search_prospect'] = $coreSearch;
            }
        }
        $sqlCore .= " ORDER BY n.created_at DESC LIMIT {$fetchCap}";
        $coreStmt = $pdo->prepare($sqlCore);
        $coreStmt->execute($coreParams);
        $coreRows = $coreStmt->fetchAll(PDO::FETCH_ASSOC);

        $coreAssigneesMap = [];
        if ($coreNoteAssignmentsExists && !empty($coreRows)) {
            $ids = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $coreRows);
            $ids = array_values(array_filter($ids, static fn (int $v): bool => $v > 0));
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $assStmt = $pdo->prepare("
                    SELECT cna.note_id, cna.user_id, u.name
                    FROM core_note_assignments cna
                    INNER JOIN users u ON u.id = cna.user_id
                    WHERE cna.note_id IN ($placeholders)
                    ORDER BY u.name ASC
                ");
                $assStmt->execute($ids);
                foreach ($assStmt->fetchAll(PDO::FETCH_ASSOC) as $assRow) {
                    $noteId = (int) ($assRow['note_id'] ?? 0);
                    if ($noteId <= 0) {
                        continue;
                    }
                    if (!isset($coreAssigneesMap[$noteId])) {
                        $coreAssigneesMap[$noteId] = [];
                    }
                    $coreAssigneesMap[$noteId][] = [
                        'id' => (int) ($assRow['user_id'] ?? 0),
                        'name' => (string) ($assRow['name'] ?? 'Usuario'),
                    ];
                }
            }
        }

        foreach ($coreRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $origin = notas_view_origin_meta('core', (string) ($row['source_type'] ?? 'manual'));
            $category = trim((string) ($row['category'] ?? 'General'));
            if ($category === '') {
                $category = 'General';
            }
            $items[] = [
                'item_type' => 'core',
                'item_id' => $id,
                'title' => (string) ($row['title'] ?? 'Nota'),
                'content' => (string) ($row['content'] ?? ''),
                'content_json' => (string) ($row['content_json'] ?? ''),
                'category' => $category,
                'origin_key' => $origin['key'],
                'origin_label' => $origin['label'],
                'origin_chip' => $origin['chip'],
                'is_editable' => ((int) ($row['is_editable'] ?? 0) === 1),
                'is_deletable' => true,
                'client_id' => (int) ($row['client_id'] ?? 0),
                'prospect_id' => (int) ($row['prospect_id'] ?? 0),
                'task_id' => (int) ($row['task_id'] ?? 0),
                'media_id' => (int) ($row['media_id'] ?? 0),
                'task_title' => (string) ($row['task_title'] ?? ''),
                'client_name' => (string) ($row['client_name'] ?? ''),
                'prospect_name' => (string) ($row['prospect_name'] ?? ''),
                'creator_name' => (string) ($row['creator_name'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
                'assignees' => $coreAssigneesMap[$id] ?? [],
                'source_module' => (string) ($row['source_module'] ?? ''),
                'source_ref' => (string) ($row['source_ref'] ?? ''),
                'source_type' => (string) ($row['source_type'] ?? 'manual'),
                'is_manual' => (string) ($row['source_type'] ?? 'manual') === 'manual',
            ];
            $categoryCatalog[$category] = true;
        }
    } catch (Throwable $e) {
        // noop
    }
}

if ($includeTasks) {
try {
    $taskSql = "
        SELECT
            t.id,
            t.title,
            t.description,
            t.client_id,
            t.prospect_id,
            t.media_id,
            t.created_at,
            t.updated_at,
            c.name AS client_name,
            p.name AS prospect_name
        FROM tasks t
        LEFT JOIN clients c ON c.id = t.client_id
        LEFT JOIN prospects p ON p.id = t.prospect_id
        WHERE COALESCE(t.description, '') <> ''
    ";
    $taskParams = [];
    if ($clientFilter > 0) {
        $taskSql .= " AND t.client_id = :client_id";
        $taskParams[':client_id'] = $clientFilter;
    }
    if ($prospectFilter > 0) {
        $taskSql .= " AND t.prospect_id = :prospect_id";
        $taskParams[':prospect_id'] = $prospectFilter;
    }
    if ($search !== '') {
        $taskSql .= " AND (
            t.title LIKE :task_search_title
            OR t.description LIKE :task_search_description
            OR c.name LIKE :task_search_client
            OR p.name LIKE :task_search_prospect
        )";
        $taskSearch = '%' . $search . '%';
        $taskParams[':task_search_title'] = $taskSearch;
        $taskParams[':task_search_description'] = $taskSearch;
        $taskParams[':task_search_client'] = $taskSearch;
        $taskParams[':task_search_prospect'] = $taskSearch;
    }
    $taskSql .= " ORDER BY t.created_at DESC LIMIT {$fetchCap}";
    $taskStmt = $pdo->prepare($taskSql);
    $taskStmt->execute($taskParams);
    $taskRows = $taskStmt->fetchAll(PDO::FETCH_ASSOC);
    $taskAssigneesMap = [];
    if ($taskAssignmentsExists && !empty($taskRows)) {
        $taskIds = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $taskRows);
        $taskIds = array_values(array_filter($taskIds, static fn (int $v): bool => $v > 0));
        if (!empty($taskIds)) {
            $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
            $taskAssStmt = $pdo->prepare("
                SELECT ta.task_id, ta.user_id, u.name
                FROM task_assignments ta
                INNER JOIN users u ON u.id = ta.user_id
                WHERE ta.task_id IN ($placeholders)
                ORDER BY u.name ASC
            ");
            $taskAssStmt->execute($taskIds);
            foreach ($taskAssStmt->fetchAll(PDO::FETCH_ASSOC) as $assRow) {
                $taskId = (int) ($assRow['task_id'] ?? 0);
                if ($taskId <= 0) {
                    continue;
                }
                if (!isset($taskAssigneesMap[$taskId])) {
                    $taskAssigneesMap[$taskId] = [];
                }
                $taskAssigneesMap[$taskId][] = [
                    'id' => (int) ($assRow['user_id'] ?? 0),
                    'name' => (string) ($assRow['name'] ?? 'Usuario'),
                ];
            }
        }
    }

    foreach ($taskRows as $taskRow) {
        $taskId = (int) ($taskRow['id'] ?? 0);
        if ($taskId <= 0) {
            continue;
        }
        $origin = notas_view_origin_meta('task');
        $items[] = [
            'item_type' => 'task',
            'item_id' => $taskId,
            'title' => (string) ($taskRow['title'] ?? 'Tarea'),
            'content' => (string) ($taskRow['description'] ?? ''),
            'category' => 'Tareas',
            'origin_key' => $origin['key'],
            'origin_label' => $origin['label'],
            'origin_chip' => $origin['chip'],
            'is_editable' => true,
            'is_deletable' => false,
            'client_id' => (int) ($taskRow['client_id'] ?? 0),
            'prospect_id' => (int) ($taskRow['prospect_id'] ?? 0),
            'task_id' => $taskId,
            'media_id' => (int) ($taskRow['media_id'] ?? 0),
            'task_title' => (string) ($taskRow['title'] ?? ''),
            'client_name' => (string) ($taskRow['client_name'] ?? ''),
            'prospect_name' => (string) ($taskRow['prospect_name'] ?? ''),
            'creator_name' => '',
            'created_at' => (string) ($taskRow['created_at'] ?? ''),
            'updated_at' => (string) ($taskRow['updated_at'] ?? ''),
            'assignees' => $taskAssigneesMap[$taskId] ?? [],
            'source_module' => '',
            'source_ref' => '',
            'source_type' => 'automatic',
            'is_manual' => false,
        ];
        $categoryCatalog['Tareas'] = true;
    }
} catch (Throwable $e) {
    // noop
}
}

if ($clientNotesExists && $includeClientNotes) {
    try {
        $clientNoteSql = "
            SELECT
                cn.id,
                cn.client_id,
                cn.user_id,
                cn.note,
                cn.media_id,
                cn.created_at,
                c.name AS client_name,
                u.name AS creator_name
            FROM client_notes cn
            INNER JOIN clients c ON c.id = cn.client_id
            LEFT JOIN users u ON u.id = cn.user_id
            WHERE 1=1
        ";
        $clientNoteParams = [];
        if ($clientFilter > 0) {
            $clientNoteSql .= " AND cn.client_id = :client_id";
            $clientNoteParams[':client_id'] = $clientFilter;
        }
        if ($search !== '') {
            $clientNoteSql .= " AND (cn.note LIKE :client_note_search_content OR c.name LIKE :client_note_search_client)";
            $clientNoteSearch = '%' . $search . '%';
            $clientNoteParams[':client_note_search_content'] = $clientNoteSearch;
            $clientNoteParams[':client_note_search_client'] = $clientNoteSearch;
        }
        $clientNoteSql .= " ORDER BY cn.created_at DESC LIMIT {$fetchCap}";
        $clientNoteStmt = $pdo->prepare($clientNoteSql);
        $clientNoteStmt->execute($clientNoteParams);
        $clientNoteRows = $clientNoteStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($clientNoteRows as $row) {
            $noteId = (int) ($row['id'] ?? 0);
            if ($noteId <= 0) {
                continue;
            }
            $origin = notas_view_origin_meta('client_note');
            $assignees = [];
            $creatorId = (int) ($row['user_id'] ?? 0);
            if ($creatorId > 0) {
                $assignees[] = ['id' => $creatorId, 'name' => (string) ($row['creator_name'] ?? 'Usuario')];
            }
            $items[] = [
                'item_type' => 'client_note',
                'item_id' => $noteId,
                'title' => 'Nota cliente',
                'content' => (string) ($row['note'] ?? ''),
                'category' => 'Clientes',
                'origin_key' => $origin['key'],
                'origin_label' => $origin['label'],
                'origin_chip' => $origin['chip'],
                'is_editable' => true,
                'is_deletable' => false,
                'client_id' => (int) ($row['client_id'] ?? 0),
                'prospect_id' => 0,
                'task_id' => 0,
                'media_id' => (int) ($row['media_id'] ?? 0),
                'task_title' => '',
                'client_name' => (string) ($row['client_name'] ?? ''),
                'prospect_name' => '',
                'creator_name' => (string) ($row['creator_name'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['created_at'] ?? ''),
                'assignees' => $assignees,
                'source_module' => '',
                'source_ref' => '',
                'source_type' => 'automatic',
                'is_manual' => false,
            ];
            $categoryCatalog['Clientes'] = true;
        }
    } catch (Throwable $e) {
        // noop
    }
}

$coreMediaLinksMap = [];
$mediaPreviewMap = [];
$coreTagsMap = [];
if ($coreNotesExists && notas_view_table_exists($pdo, 'core_note_media_links')) {
    try {
        $coreIds = [];
        foreach ($items as $item) {
            if ((string) ($item['item_type'] ?? '') === 'core') {
                $noteId = (int) ($item['item_id'] ?? 0);
                if ($noteId > 0) {
                    $coreIds[] = $noteId;
                }
            }
        }
        $coreIds = array_values(array_unique($coreIds));
        if (!empty($coreIds)) {
            $placeholders = implode(',', array_fill(0, count($coreIds), '?'));
            $stmtLinks = $pdo->prepare("SELECT note_id, media_id FROM core_note_media_links WHERE note_id IN ($placeholders)");
            $stmtLinks->execute($coreIds);
            $allMediaIds = [];
            foreach ($stmtLinks->fetchAll(PDO::FETCH_ASSOC) as $linkRow) {
                $noteId = (int) ($linkRow['note_id'] ?? 0);
                $mediaId = (int) ($linkRow['media_id'] ?? 0);
                if ($noteId <= 0 || $mediaId <= 0) {
                    continue;
                }
                if (!isset($coreMediaLinksMap[$noteId])) {
                    $coreMediaLinksMap[$noteId] = [];
                }
                $coreMediaLinksMap[$noteId][] = $mediaId;
                $allMediaIds[$mediaId] = $mediaId;
            }
            if (!empty($allMediaIds)) {
                $mediaIds = array_values($allMediaIds);
                $mediaPlaceholders = implode(',', array_fill(0, count($mediaIds), '?'));
                $stmtMedia = $pdo->prepare("SELECT id, original_name, mime_type, path, thumbnail_path FROM core_media WHERE id IN ($mediaPlaceholders)");
                $stmtMedia->execute($mediaIds);
                foreach ($stmtMedia->fetchAll(PDO::FETCH_ASSOC) as $mRow) {
                    $mid = (int) ($mRow['id'] ?? 0);
                    if ($mid <= 0) {
                        continue;
                    }
                    $mediaPreviewMap[$mid] = [
                        'id' => $mid,
                        'name' => (string) ($mRow['original_name'] ?? ('Archivo #' . $mid)),
                        'mime' => (string) ($mRow['mime_type'] ?? ''),
                        'path' => (string) ($mRow['path'] ?? ''),
                        'thumbnail' => (string) (($mRow['thumbnail_path'] ?? '') !== '' ? $mRow['thumbnail_path'] : ($mRow['path'] ?? '')),
                    ];
                }
            }
        }
    } catch (Throwable $e) {
        $coreMediaLinksMap = [];
        $mediaPreviewMap = [];
    }
}

if ($coreNotesExists && notas_view_table_exists($pdo, 'core_note_tags')) {
    try {
        $coreIds = [];
        foreach ($items as $item) {
            if ((string) ($item['item_type'] ?? '') === 'core') {
                $noteId = (int) ($item['item_id'] ?? 0);
                if ($noteId > 0) {
                    $coreIds[] = $noteId;
                }
            }
        }
        $coreIds = array_values(array_unique($coreIds));
        if (!empty($coreIds)) {
            $placeholders = implode(',', array_fill(0, count($coreIds), '?'));
            $stmtTags = $pdo->prepare("SELECT note_id, tag FROM core_note_tags WHERE note_id IN ($placeholders) ORDER BY tag ASC");
            $stmtTags->execute($coreIds);
            foreach ($stmtTags->fetchAll(PDO::FETCH_ASSOC) as $tagRow) {
                $noteId = (int) ($tagRow['note_id'] ?? 0);
                $tag = trim((string) ($tagRow['tag'] ?? ''));
                if ($noteId <= 0 || $tag === '') {
                    continue;
                }
                if (!isset($coreTagsMap[$noteId])) {
                    $coreTagsMap[$noteId] = [];
                }
                $coreTagsMap[$noteId][] = $tag;
            }
        }
    } catch (Throwable $e) {
        $coreTagsMap = [];
    }
}

foreach ($items as &$itemRef) {
    $itemMediaIds = [];
    $singleMediaId = (int) ($itemRef['media_id'] ?? 0);
    if ($singleMediaId > 0) {
        $itemMediaIds[] = $singleMediaId;
    }
    if ((string) ($itemRef['item_type'] ?? '') === 'core') {
        $noteId = (int) ($itemRef['item_id'] ?? 0);
        if ($noteId > 0 && isset($coreMediaLinksMap[$noteId]) && is_array($coreMediaLinksMap[$noteId])) {
            $itemMediaIds = array_merge($itemMediaIds, $coreMediaLinksMap[$noteId]);
        }
        $itemRef['tags'] = $noteId > 0 && isset($coreTagsMap[$noteId]) ? array_values(array_unique($coreTagsMap[$noteId])) : [];
    } else {
        $itemRef['tags'] = [];
    }
    $itemMediaIds = array_values(array_unique(array_filter(array_map('intval', $itemMediaIds), static fn (int $v): bool => $v > 0)));
    $itemRef['media_ids'] = $itemMediaIds;
}
unset($itemRef);

if ($includeProspectNotes) {
try {
    $prospectNoteSql = "
        SELECT
            p.id,
            p.name AS prospect_name,
            p.client_id,
            p.notes,
            p.created_at,
            c.name AS client_name
        FROM prospects p
        LEFT JOIN clients c ON c.id = p.client_id
        WHERE COALESCE(p.notes, '') <> ''
    ";
    $prospectNoteParams = [];
    if ($clientFilter > 0) {
        $prospectNoteSql .= " AND p.client_id = :client_id";
        $prospectNoteParams[':client_id'] = $clientFilter;
    }
    if ($prospectFilter > 0) {
        $prospectNoteSql .= " AND p.id = :prospect_id";
        $prospectNoteParams[':prospect_id'] = $prospectFilter;
    }
    if ($search !== '') {
        $prospectNoteSql .= " AND (p.notes LIKE :prospect_note_search_content OR p.name LIKE :prospect_note_search_prospect OR c.name LIKE :prospect_note_search_client)";
        $prospectNoteSearch = '%' . $search . '%';
        $prospectNoteParams[':prospect_note_search_content'] = $prospectNoteSearch;
        $prospectNoteParams[':prospect_note_search_prospect'] = $prospectNoteSearch;
        $prospectNoteParams[':prospect_note_search_client'] = $prospectNoteSearch;
    }
    $prospectNoteSql .= " ORDER BY p.created_at DESC LIMIT {$fetchCap}";
    $prospectNoteStmt = $pdo->prepare($prospectNoteSql);
    $prospectNoteStmt->execute($prospectNoteParams);
    $prospectNoteRows = $prospectNoteStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($prospectNoteRows as $row) {
        $prospectId = (int) ($row['id'] ?? 0);
        if ($prospectId <= 0) {
            continue;
        }
        $origin = notas_view_origin_meta('prospect_note');
        $items[] = [
            'item_type' => 'prospect_note',
            'item_id' => $prospectId,
            'title' => 'Nota prospecto',
            'content' => (string) ($row['notes'] ?? ''),
            'category' => 'Prospectos',
            'origin_key' => $origin['key'],
            'origin_label' => $origin['label'],
            'origin_chip' => $origin['chip'],
            'is_editable' => true,
            'is_deletable' => false,
            'client_id' => (int) ($row['client_id'] ?? 0),
            'prospect_id' => $prospectId,
            'task_id' => 0,
            'media_id' => 0,
            'task_title' => '',
            'client_name' => (string) ($row['client_name'] ?? ''),
            'prospect_name' => (string) ($row['prospect_name'] ?? ''),
            'creator_name' => '',
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['created_at'] ?? ''),
            'assignees' => [],
            'source_module' => '',
            'source_ref' => '',
            'source_type' => 'automatic',
            'is_manual' => false,
        ];
        $categoryCatalog['Prospectos'] = true;
    }
} catch (Throwable $e) {
    // noop
}
}

$items = array_values(array_filter($items, static function (array $item) use ($search, $categoryFilter, $tagFilter, $originFilter, $sourceScope, $clientFilter, $prospectFilter, $assigneeFilter, $focusNoteId): bool {
    if (
        $focusNoteId > 0
        && (string) ($item['item_type'] ?? '') === 'core'
        && (int) ($item['item_id'] ?? 0) === $focusNoteId
    ) {
        return true;
    }
    $isManual = (bool) ($item['is_manual'] ?? false);
    if ($sourceScope === 'manual' && !$isManual) {
        return false;
    }
    if ($sourceScope === 'automatic' && $isManual) {
        return false;
    }
    if ($categoryFilter !== '' && strcasecmp((string) ($item['category'] ?? ''), $categoryFilter) !== 0) {
        return false;
    }
    if ($originFilter !== '' && (string) ($item['origin_key'] ?? '') !== $originFilter) {
        return false;
    }
    if ($tagFilter !== '') {
        $needleTag = mb_strtolower($tagFilter, 'UTF-8');
        $tags = array_map(static fn ($t): string => mb_strtolower((string) $t, 'UTF-8'), (array) ($item['tags'] ?? []));
        if (!in_array($needleTag, $tags, true)) {
            return false;
        }
    }
    if ($clientFilter > 0 && (int) ($item['client_id'] ?? 0) !== $clientFilter) {
        return false;
    }
    if ($prospectFilter > 0 && (int) ($item['prospect_id'] ?? 0) !== $prospectFilter) {
        return false;
    }
    if ($assigneeFilter > 0) {
        $assignees = is_array($item['assignees'] ?? null) ? $item['assignees'] : [];
        $match = false;
        foreach ($assignees as $assignee) {
            if ((int) ($assignee['id'] ?? 0) === $assigneeFilter) {
                $match = true;
                break;
            }
        }
        if (!$match) {
            return false;
        }
    }
    if ($search !== '') {
        $needle = mb_strtolower($search, 'UTF-8');
        $haystack = mb_strtolower(
            implode(' ', [
                (string) ($item['title'] ?? ''),
                (string) ($item['content'] ?? ''),
                (string) ($item['category'] ?? ''),
                (string) ($item['client_name'] ?? ''),
                (string) ($item['prospect_name'] ?? ''),
            ]),
            'UTF-8'
        );
        if (mb_strpos($haystack, $needle, 0, 'UTF-8') === false) {
            return false;
        }
    }
    return true;
}));

usort($items, static function (array $a, array $b) use ($notesSort): int {
    if ($notesSort === 'title_asc') {
        return strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    }
    if ($notesSort === 'origin_asc') {
        $originComparison = strcasecmp((string) ($a['origin_label'] ?? ''), (string) ($b['origin_label'] ?? ''));
        return $originComparison !== 0
            ? $originComparison
            : strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    }
    if ($notesSort === 'category_asc') {
        $categoryComparison = strcasecmp(
            notas_view_category_label((string) ($a['category'] ?? '')),
            notas_view_category_label((string) ($b['category'] ?? ''))
        );
        return $categoryComparison !== 0
            ? $categoryComparison
            : strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    }
    $aManual = (bool) ($a['is_manual'] ?? false);
    $bManual = (bool) ($b['is_manual'] ?? false);
    if ($aManual !== $bManual) {
        return $aManual ? -1 : 1;
    }
    $aDate = strtotime((string) ($a['created_at'] ?? '')) ?: 0;
    $bDate = strtotime((string) ($b['created_at'] ?? '')) ?: 0;
    if ($aDate === $bDate) {
        return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    }
    return $bDate <=> $aDate;
});

$dashboardItems = $items;
$notesDashboardTotal = count($dashboardItems);
$notesDashboardManual = 0;
$notesDashboardAutomatic = 0;
$notesDashboardLinked = 0;
$notesDashboardAssigned = 0;
$notesDashboardByCategory = [];
foreach ($dashboardItems as $item) {
    $isManual = (bool) ($item['is_manual'] ?? false);
    if ($isManual) {
        $notesDashboardManual++;
    } else {
        $notesDashboardAutomatic++;
    }
    if ((int) ($item['client_id'] ?? 0) > 0 || (int) ($item['prospect_id'] ?? 0) > 0 || (int) ($item['task_id'] ?? 0) > 0) {
        $notesDashboardLinked++;
    }
    if (!empty($item['assignees']) && is_array($item['assignees'])) {
        $notesDashboardAssigned++;
    }
    $categoryLabel = notas_view_category_label((string) ($item['category'] ?? 'General'));
    if (!isset($notesDashboardByCategory[$categoryLabel])) {
        $notesDashboardByCategory[$categoryLabel] = 0;
    }
    $notesDashboardByCategory[$categoryLabel]++;
}
$notesDashboardCategoryTotal = count($notesDashboardByCategory);

$totalItems = count($items);
$totalPages = max(1, (int) ceil($totalItems / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$cursorMode = $cursor !== '';
if ($cursorMode) {
    $decodedCursor = base64_decode(strtr($cursor, '-_', '+/'), true);
    $cursorCreatedAt = '';
    $cursorItemType = '';
    $cursorItemId = 0;
    if (!is_string($decodedCursor) || substr_count($decodedCursor, '|') < 2) {
        $cursorMode = false;
    } else {
        [$cursorCreatedAt, $cursorItemType, $cursorItemIdRaw] = explode('|', $decodedCursor, 3);
        $cursorItemId = (int) $cursorItemIdRaw;
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $cursorCreatedAt) || $cursorItemId <= 0) {
            $cursorMode = false;
        }
    }
}
if ($cursorMode) {
    $startIndex = null;
    foreach ($items as $idx => $it) {
        if (
            (string) ($it['created_at'] ?? '') === $cursorCreatedAt &&
            (string) ($it['item_type'] ?? '') === $cursorItemType &&
            (int) ($it['item_id'] ?? 0) === $cursorItemId
        ) {
            $startIndex = $idx;
            break;
        }
    }
    if ($cursorDir === 'next') {
        $sliceStart = ($startIndex === null) ? 0 : ($startIndex + 1);
        $items = array_slice($items, $sliceStart, $perPage);
    } else {
        $sliceEnd = ($startIndex === null) ? count($items) : max(0, $startIndex);
        $sliceStart = max(0, $sliceEnd - $perPage);
        $items = array_slice($items, $sliceStart, $sliceEnd - $sliceStart);
    }
} else {
    $offset = ($page - 1) * $perPage;
    $items = array_slice($items, $offset, $perPage);
}

$categories = array_keys($categoryCatalog);
sort($categories, SORT_NATURAL | SORT_FLAG_CASE);
$managedCategoryOptions = [];
$managedCategoryColorByName = [];
foreach ($managedNoteCategories as $managedCategory) {
    $managedName = trim((string) ($managedCategory['name'] ?? ''));
    if ($managedName === '') {
        continue;
    }
    $managedCategoryOptions[] = [
        'id' => (int) ($managedCategory['id'] ?? 0),
        'name' => $managedName,
        'label' => notas_view_category_label($managedName),
        'color' => notas_color_normalizado((string) ($managedCategory['color'] ?? '#F59E0B')),
        'sort_order' => (int) ($managedCategory['sort_order'] ?? 0),
        'is_active' => (int) ($managedCategory['is_active'] ?? 1),
    ];
    $managedColor = notas_color_normalizado((string) ($managedCategory['color'] ?? '#F59E0B'));
    $managedCategoryColorByName[mb_strtolower($managedName, 'UTF-8')] = $managedColor;
    $managedCategoryColorByName[mb_strtolower(notas_view_category_label($managedName), 'UTF-8')] = $managedColor;
}
$categoryMenuItems = [];
$categoryMenuSeen = [];
foreach ($categories as $categoryName) {
    $rawCategoryName = trim((string) $categoryName);
    if ($rawCategoryName === '') {
        $rawCategoryName = 'General';
    }
    $labelCategoryName = notas_view_category_label($rawCategoryName);
    $labelKey = mb_strtolower($labelCategoryName, 'UTF-8');
    if (isset($categoryMenuSeen[$labelKey])) {
        continue;
    }
    $categoryMenuSeen[$labelKey] = true;
    $categoryMenuItems[] = [
        'raw' => $rawCategoryName,
        'label' => $labelCategoryName,
    ];
}
foreach ($managedCategoryOptions as $managedCategoryOption) {
    $rawCategoryName = trim((string) ($managedCategoryOption['name'] ?? ''));
    if ($rawCategoryName === '') {
        continue;
    }
    $labelCategoryName = notas_view_category_label($rawCategoryName);
    $labelKey = mb_strtolower($labelCategoryName, 'UTF-8');
    if (isset($categoryMenuSeen[$labelKey])) {
        continue;
    }
    $categoryMenuSeen[$labelKey] = true;
    $categoryMenuItems[] = [
        'raw' => $rawCategoryName,
        'label' => $labelCategoryName,
    ];
}

$itemsByCategory = [];
foreach ($items as $item) {
    $cat = notas_view_category_label((string) ($item['category'] ?? 'General'));
    if (!isset($itemsByCategory[$cat])) {
        $itemsByCategory[$cat] = [];
    }
    $itemsByCategory[$cat][] = $item;
}
krsort($itemsByCategory, SORT_NATURAL);

$noteCategoryBuckets = [];
foreach ($items as $item) {
    if ((string) ($item['item_type'] ?? '') !== 'core') {
        continue;
    }
    $rawCategory = trim((string) ($item['category'] ?? 'General'));
    if ($rawCategory === '') {
        $rawCategory = 'General';
    }
    if (!isset($noteCategoryBuckets[$rawCategory])) {
        $noteCategoryBuckets[$rawCategory] = [
            'label' => notas_view_category_label($rawCategory),
            'count' => 0,
            'note_ids' => [],
        ];
    }
    $noteCategoryBuckets[$rawCategory]['count']++;
    $noteCategoryBuckets[$rawCategory]['note_ids'][] = (int) ($item['item_id'] ?? 0);
}
uasort($noteCategoryBuckets, static function (array $a, array $b): int {
    return strcasecmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
});

$createUrl = 'router.php?' . $filtersQuery . '&action=create';
$updateUrl = 'router.php?' . $filtersQuery . '&action=update';
$deleteUrl = 'router.php?' . $filtersQuery . '&action=delete';
$noteThreadMessagesUrl = 'router.php?view=notas&action=thread_messages';
$noteThreadPostUrl = 'router.php?' . $filtersQuery . '&action=thread_post';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-5">
    <?php ob_start(); ?>
        <div class="ui-selectable-track inline-flex h-10 items-center gap-1 rounded-md p-1 align-middle">
            <button type="button" data-notes-view-mode="lista" hx-get="router.php?view=notas&modo=lista" hx-target="#main-content" <?php echo ui_selected_attribute($mode === 'lista', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-8 items-center justify-center rounded-md px-4 font-display text-sm uppercase tracking-tight">Lista</button>
            <button type="button" data-notes-view-mode="cuadricula" hx-get="router.php?view=notas&modo=cuadricula" hx-target="#main-content" <?php echo ui_selected_attribute($mode === 'cuadricula', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-8 items-center justify-center rounded-md px-4 font-display text-sm uppercase tracking-tight">Cuadrícula</button>
        </div>
        <button type="button" data-note-category-manage-open="1" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Categorías</button>
        <button type="button" data-note-action="create" class="<?php echo ui_button_classes('primary', 'md'); ?>">Nueva nota</button>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'notas';
        $moduleHeroTitle = 'Notas';
        $moduleHeroDescription = 'Repositorio operativo para seguimiento y contexto del CRM.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>
    <style>
        .notes-card{border-radius:1rem;border:1px solid color-mix(in srgb,var(--color-secondary) 22%,transparent);background:var(--color-surface);color:var(--color-primary);box-shadow:var(--ds-component-card-shadow,var(--shadow-sm,0 10px 30px rgba(12,18,28,.06)))}
        #notes-sticky-grid .grid-stack-item-content{-ms-overflow-style:none;scrollbar-width:none}
        #notes-sticky-grid .grid-stack-item-content::-webkit-scrollbar{display:none}
    </style>
    <?php
        // ---------------------------------------------------------------
        // MD4-300: mini dashboard de área. `modo=panel` retira su dashboard
        // GridStack de 8 grupos; estos cinco bloques resumen el mismo universo
        // (`$dashboardItems`, ya filtrado) sin inventar un filtro que la lista
        // no soporte: los cinco enlazan a `modo=lista` conservando el contexto
        // de búsqueda/vínculo activo, igual que hacían los KPI del panel.
        // ---------------------------------------------------------------
        $notesMiniContextParams = ['view' => 'notas', 'modo' => 'lista'];
        if ($search !== '') {
            $notesMiniContextParams['search'] = $search;
        }
        if ($categoryFilter !== '') {
            $notesMiniContextParams['category'] = $categoryFilter;
        }
        if ($tagFilter !== '') {
            $notesMiniContextParams['tag'] = $tagFilter;
        }
        if ($originFilter !== '' && $originFilter !== 'notas') {
            $notesMiniContextParams['origin'] = $originFilter;
        }
        if ($clientFilter > 0) {
            $notesMiniContextParams['client_id'] = (string) $clientFilter;
        }
        if ($prospectFilter > 0) {
            $notesMiniContextParams['prospect_id'] = (string) $prospectFilter;
        }
        if ($assigneeFilter > 0) {
            $notesMiniContextParams['assignee_id'] = (string) $assigneeFilter;
        }
        $notesMiniContextQuery = http_build_query($notesMiniContextParams);
        $notesMiniCard = static function (string $id, string $label, int $value, string $tone) use ($notesMiniContextQuery): array {
            return [
                'id' => $id,
                'label' => $label,
                'value' => number_format($value, 0, ',', '.'),
                'tone' => $tone,
                'href' => 'admin.php?' . $notesMiniContextQuery,
                'hx' => [
                    'get' => 'router.php?' . $notesMiniContextQuery,
                    'target' => '#main-content',
                    'pushUrl' => 'admin.php?' . $notesMiniContextQuery,
                ],
            ];
        };
        $notesMiniCatalog = [
            // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
            // el tono de un bloque dejaba de significar nada porque se repartia por
            // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
            // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
            // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
            // lista no es una direccion ni una alarma: queda neutro.
            'visibles' => ['label' => 'Visibles', 'card' => $notesMiniCard('visibles', 'Visibles', $notesDashboardTotal, 'neutral')],
            'manuales' => ['label' => 'Manuales', 'card' => $notesMiniCard('manuales', 'Manuales', $notesDashboardManual, 'neutral')],
            'automaticas' => ['label' => 'Automáticas', 'card' => $notesMiniCard('automaticas', 'Automáticas', $notesDashboardAutomatic, 'neutral')],
            'vinculadas' => ['label' => 'Vinculadas', 'card' => $notesMiniCard('vinculadas', 'Vinculadas', $notesDashboardLinked, 'neutral')],
            'categorias' => ['label' => 'Categorías', 'card' => $notesMiniCard('categorias', 'Categorías', $notesDashboardCategoryTotal, 'neutral')],
            'asignacion' => ['label' => 'Asignación', 'card' => $notesMiniCard('asignacion', 'Asignación', $notesDashboardAssigned, 'neutral')],
        ];
        $notesMiniDefaults = ['visibles', 'manuales', 'automaticas', 'vinculadas'];
        // MD4-300: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="notas"]`, porque el compositor
        // CoreList gobierna su propio interior. `scope` estrena identidad
        // (`notes_mini`) en vez de reutilizar `notes_dashboard`: esa scope
        // guardaba geometria GridStack de ocho widgets que ya no existen.
        $coreMiniDashboard = [
            'container_id' => 'notes-mini-dashboard',
            'scope' => 'notes_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Notas',
            'catalog' => $notesMiniCatalog,
            'default_ids' => $notesMiniDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user_id ?? 0),
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    ?>
    <?php
        $coreListSurfaceModeNavHtml = '';
        $coreListSurfaceToolbarHtml = '';
        $coreListSurfaceFiltersHtml = '';
        $coreListSurfaceColumnsHtml = '';
        $coreListSurfaceFeedbackHtml = '';
        $coreListSurfaceDataHtml = '';
        $coreListSurfaceFooterHtml = '';
    ?>
    <?php if ($mode === 'lista'): ?>
        <?php
            $notesCursorPrevious = '';
            $notesCursorNext = '';
            if ($items !== []) {
                $firstItem = $items[0];
                $lastItem = $items[count($items) - 1];
                $firstRaw = ((string) ($firstItem['created_at'] ?? '')) . '|' . (string) ($firstItem['item_type'] ?? 'core') . '|' . (int) ($firstItem['item_id'] ?? 0);
                $lastRaw = ((string) ($lastItem['created_at'] ?? '')) . '|' . (string) ($lastItem['item_type'] ?? 'core') . '|' . (int) ($lastItem['item_id'] ?? 0);
                if ($cursorMode) {
                    $notesCursorPrevious = rtrim(strtr(base64_encode($firstRaw), '+/', '-_'), '=');
                }
                if ($cursorMode ? count($items) >= $perPage : $page < $totalPages) {
                    $notesCursorNext = rtrim(strtr(base64_encode($lastRaw), '+/', '-_'), '=');
                }
            }

            $notesSelect = static function (string $name, string $label, array $options, string $selected, string $placeholder): string {
                $html = '<label class="block min-w-0"><span class="label-mono mb-2 block text-[10px] text-secondary">' . s($label) . '</span>'
                    . '<select name="' . s($name) . '" data-core-select data-core-select-placeholder="' . s($label) . '" class="' . ui_field_classes('select') . '">'
                    . '<option value="">' . s($placeholder) . '</option>';
                foreach ($options as $value => $optionLabel) {
                    $value = (string) $value;
                    $html .= '<option value="' . s($value) . '"' . ($selected === $value ? ' selected' : '') . '>' . s((string) $optionLabel) . '</option>';
                }
                return $html . '</select></label>';
            };
            $notesCategoryOptions = [];
            foreach ($categoryMenuItems as $categoryMenuItem) {
                $notesCategoryOptions[(string) ($categoryMenuItem['raw'] ?? '')] = (string) ($categoryMenuItem['label'] ?? 'Sin categoría');
            }
            $notesAssigneeOptions = [];
            foreach ($userOptions as $user) {
                $notesAssigneeOptions[(string) ((int) ($user['id'] ?? 0))] = (string) ($user['name'] ?? 'Usuario');
            }
            $notesClientOptions = [];
            foreach ($clientOptions as $client) {
                $notesClientOptions[(string) ((int) ($client['id'] ?? 0))] = (string) ($client['name'] ?? 'Cliente');
            }
            $notesProspectOptions = [];
            foreach ($prospectOptions as $prospect) {
                $notesProspectOptions[(string) ((int) ($prospect['id'] ?? 0))] = (string) ($prospect['name'] ?? 'Prospecto');
            }

            $coreListDefinition = new ListDefinition(
                'notas',
                'Notas',
                [
                    new ListColumn('fecha', 'Fecha de creación', static fn(array $item): string => '<span class="label-mono text-[10px] text-secondary">' . s((string) ($item['created_at'] ?? '')) . '</span>', sortValues: ['desc' => 'created_desc']),
                    new ListColumn('titulo', 'Título', static function (array $item): string {
                        $categoryPalette = notas_view_category_palette((string) ($item['category'] ?? 'General'));
                        return '<button type="button" data-note-action="view" data-item-id="' . (int) ($item['item_id'] ?? 0) . '" data-item-type="' . s((string) ($item['item_type'] ?? 'core')) . '" data-title="' . s((string) ($item['title'] ?? '')) . '" data-content="' . s((string) ($item['content'] ?? '')) . '" data-content-json="' . s((string) ($item['content_json'] ?? '')) . '" data-category-raw="' . s((string) ($item['category'] ?? 'General')) . '" data-created-at="' . s((string) ($item['created_at'] ?? '')) . '" data-origin-label="' . s((string) ($item['origin_label'] ?? 'Notas')) . '" data-media-ids="' . s(implode(',', array_map('intval', $item['media_ids'] ?? []))) . '" data-assignee-names="' . s(notas_view_assignees_label((array) ($item['assignees'] ?? []))) . '" class="flex items-center gap-2 text-left font-semibold text-primary hover:text-tertiary"><span class="inline-block h-3 w-3 rounded-full ' . s((string) ($categoryPalette['dot'] ?? 'bg-secondary')) . '"></span>' . s((string) ($item['title'] ?? 'Nota')) . '</button><p class="mt-1 text-sm text-secondary">' . s(notas_view_preview((string) ($item['content'] ?? ''), 150)) . '</p>';
                    }, sortValues: ['asc' => 'title_asc']),
                    new ListColumn('categoria', 'Categoría', static fn(array $item): string => '<span class="rounded-md border border-secondary/20 bg-surface px-2 py-1 label-mono text-[9px] text-secondary">' . s(notas_view_category_label((string) ($item['category'] ?? 'General'))) . '</span>', sortValues: ['asc' => 'category_asc']),
                    new ListColumn('vinculo', 'Vínculo', static function (array $item): string {
                        $related = [];
                        if ((int) ($item['client_id'] ?? 0) > 0) $related[] = 'Cliente: ' . (string) ($item['client_name'] ?? ('#' . (int) $item['client_id']));
                        if ((int) ($item['prospect_id'] ?? 0) > 0) $related[] = 'Prospecto: ' . (string) ($item['prospect_name'] ?? ('#' . (int) $item['prospect_id']));
                        if ((int) ($item['task_id'] ?? 0) > 0) $related[] = 'Tarea: ' . (string) ($item['task_title'] ?? ('#' . (int) $item['task_id']));
                        return '<p class="label-mono text-[9px] text-secondary">' . s((string) ($item['origin_label'] ?? 'Notas')) . '</p><p class="mt-1 label-mono text-[9px] text-secondary">' . s(implode(' · ', $related ?: ['Sin relación directa'])) . '</p>';
                    }, sortValues: ['asc' => 'origin_asc']),
                    new ListColumn('acciones', 'Acciones', static function (array $item) use ($deleteUrl): string {
                        $itemId = (int) ($item['item_id'] ?? 0);
                        $itemType = (string) ($item['item_type'] ?? 'core');
                        $assigneeIds = implode(',', array_map(static fn(array $assignee): string => (string) ((int) ($assignee['id'] ?? 0)), (array) ($item['assignees'] ?? [])));
                        $html = '<div class="flex items-center justify-end gap-2">';
                        if ($itemType === 'core') {
                            $html .= '<button type="button" data-core-media-picker-open="1" data-core-media-entity-type="note" data-core-media-entity-id="' . $itemId . '" data-core-media-target-label="Archivos de la nota #' . $itemId . '" class="' . ui_button_classes('secondary', 'sm', true) . '" title="Medios" aria-label="Abrir medios de la nota"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21.44 11.05 12.25 20.24a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 115.66 5.66l-9.2 9.19a2 2 0 11-2.83-2.83l8.49-8.48"/></svg></button>';
                        }
                        $html .= '<button type="button" data-note-action="edit" data-editable="' . (!empty($item['is_editable']) ? '1' : '0') . '" data-item-id="' . $itemId . '" data-item-type="' . s($itemType) . '" data-title="' . s((string) ($item['title'] ?? '')) . '" data-content="' . s((string) ($item['content'] ?? '')) . '" data-content-json="' . s((string) ($item['content_json'] ?? '')) . '" data-category="' . s((string) ($item['category'] ?? 'General')) . '" data-client-id="' . (int) ($item['client_id'] ?? 0) . '" data-prospect-id="' . (int) ($item['prospect_id'] ?? 0) . '" data-task-id="' . (int) ($item['task_id'] ?? 0) . '" data-media-id="' . (int) ($item['media_id'] ?? 0) . '" data-media-ids="' . s(implode(',', array_map('intval', $item['media_ids'] ?? []))) . '" data-assignee-ids="' . s($assigneeIds) . '" class="' . ui_button_classes('secondary', 'sm', true) . '" title="Editar" aria-label="Editar"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 00-2-2v-5M16.5 3.5a2.121 2.121 0 113 3L12 14l-4 1 1-4 7.5-7.5z"/></svg></button>';
                        if ($itemType === 'core' && !empty($item['is_deletable'])) {
                            $html .= '<form hx-post="' . s($deleteUrl) . '" hx-target="#main-content" onsubmit="return confirm(\'¿Eliminar esta nota?\');"><input type="hidden" name="id" value="' . $itemId . '"><button type="submit" class="' . ui_button_classes('danger', 'sm', true) . '" title="Eliminar" aria-label="Eliminar"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3m-7 0h8"/></svg></button></form>';
                        }
                        return $html . '</div>';
                    }, align: 'right'),
                ],
                [
                    new ListFilter('category', 'Categoría', 'select', $notesCategoryOptions),
                    new ListFilter('tag', 'Etiqueta', 'text'),
                    new ListFilter('origin', 'Origen', 'select', ['notas' => 'Notas', 'tareas' => 'Tareas', 'clientes' => 'Clientes', 'prospectos' => 'Prospectos', 'externo' => 'Externo']),
                    new ListFilter('assignee_id', 'Asignado', 'select', $notesAssigneeOptions),
                    new ListFilter('client_id', 'Cliente', 'select', $notesClientOptions),
                    new ListFilter('prospect_id', 'Prospecto', 'select', $notesProspectOptions),
                ],
                surface: new ListSurface('notas', 'notes-grid-columns-v2', contractVersion: 'v2'),
                search: ListSearch::server('search', 'Buscar título, contenido, categoría o relación...', ['title', 'content', 'category', 'client.name', 'prospect.name'], 350),
                sort: new ListSort($notesSortOptions, 'created_desc'),
                pagination: ListPagination::cursor([10, 25, 50, 100], 25),
                navigation: new ListNavigation('router.php?view=notas&modo=lista', 'admin.php?view=notas&modo=lista')
            );
            $coreListState = new ListState(
                search: $search,
                filters: ['category' => $categoryFilter, 'tag' => $tagFilter, 'origin' => $originFilter, 'assignee_id' => $assigneeFilter > 0 ? (string) $assigneeFilter : '', 'client_id' => $clientFilter > 0 ? (string) $clientFilter : '', 'prospect_id' => $prospectFilter > 0 ? (string) $prospectFilter : ''],
                sort: $notesSort,
                perPage: $perPage,
                cursor: $cursor,
                cursorDirection: $cursorDir
            );
            $coreListResult = new ListResult($items, $totalItems, 'No hay notas para los filtros actuales.', $notesCursorNext !== '', $notesCursorNext, $notesCursorPrevious);
            if ($items !== []) {
                ob_start();
                include __DIR__ . '/partials/notas/core_list_rows.php';
                $coreListRowsHtml = (string) ob_get_clean();
            }
            $coreListFilterControlsHtml = '<div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">'
                . $notesSelect('category', 'Categoría', $notesCategoryOptions, $categoryFilter, 'Todas las categorías')
                . '<label class="block min-w-0"><span class="label-mono mb-2 block text-[10px] text-secondary">Etiqueta</span><input type="text" name="tag" value="' . s($tagFilter) . '" placeholder="Etiqueta" class="' . ui_field_classes('text') . '"></label>'
                . $notesSelect('origin', 'Origen', ['notas' => 'Notas', 'tareas' => 'Tareas', 'clientes' => 'Clientes', 'prospectos' => 'Prospectos', 'externo' => 'Externo'], $originFilter, 'Todos los orígenes')
                . $notesSelect('assignee_id', 'Asignado', $notesAssigneeOptions, $assigneeFilter > 0 ? (string) $assigneeFilter : '', 'Todos los asignados')
                . $notesSelect('client_id', 'Cliente', $notesClientOptions, $clientFilter > 0 ? (string) $clientFilter : '', 'Todos los clientes')
                . $notesSelect('prospect_id', 'Prospecto', $notesProspectOptions, $prospectFilter > 0 ? (string) $prospectFilter : '', 'Todos los prospectos')
                . '</div>';
            // CRMUI-040: sin min-w fijo; celdas compuestas (fecha/hora, título/descripción) caben en 1280px sin scroll forzado.
            $coreListTableClass = 'w-full text-left border-collapse';
            $coreListTableBodyAttributes = ['id' => 'notes-grid-body', 'data-auto-animate' => '1'];
            include __DIR__ . '/partials/core_list_complete.php';
        ?>
    <?php endif; ?>
    <?php // core-list-v1-chrome: non-list-modes ?>
    <?php if ($mode !== 'lista'): ?>
        <?php $notesIsHtmxRequest = strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true'; ?>
        <?php if (!$notesIsHtmxRequest && ($action_ok === true || ($action_error !== null && $action_error !== ''))): ?>
            <script>
            (function () {
                if (!window.CorePines) return;
                <?php if ($action_ok === true): ?>
                window.CorePines.toast({ type: 'success', message: 'Operación completada correctamente.' });
                <?php else: ?>
                window.CorePines.toast({ type: 'error', message: <?php echo json_encode((string) $action_error, JSON_UNESCAPED_UNICODE); ?> });
                <?php endif; ?>
            })();
            </script>
        <?php endif; ?>

        <?php ob_start(); ?>
        <form id="notes-filters-form" hx-get="router.php" hx-target="#main-content" class="space-y-3">
            <input type="hidden" name="view" value="notas">
            <input type="hidden" name="modo" value="<?php echo s($mode); ?>">
            <input type="hidden" name="page" value="1">
            <input type="hidden" name="per_page" value="<?php echo (int) $perPage; ?>">
            <input type="hidden" name="category" value="<?php echo s($categoryFilter); ?>">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3">
                <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="tag" value="<?php echo s($tagFilter); ?>" placeholder="Etiqueta">
                <select name="origin" data-core-select data-core-select-placeholder="Origen" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Origen: todos</option>
                    <option value="notas" <?php echo $originFilter === 'notas' ? 'selected' : ''; ?>>Notas</option>
                    <option value="tareas" <?php echo $originFilter === 'tareas' ? 'selected' : ''; ?>>Tareas</option>
                    <option value="clientes" <?php echo $originFilter === 'clientes' ? 'selected' : ''; ?>>Clientes</option>
                    <option value="prospectos" <?php echo $originFilter === 'prospectos' ? 'selected' : ''; ?>>Prospectos</option>
                    <option value="externo" <?php echo $originFilter === 'externo' ? 'selected' : ''; ?>>Externo</option>
                </select>
                <select name="assignee_id" data-core-select data-core-select-placeholder="Asignado a" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="0">Asignado: todos</option>
                    <?php foreach ($userOptions as $user): ?>
                        <?php $uid = (int) ($user['id'] ?? 0); ?>
                        <option value="<?php echo $uid; ?>" <?php echo $assigneeFilter === $uid ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="client_id" data-core-select data-core-select-placeholder="Cliente" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="0">Cliente: todos</option>
                    <?php foreach ($clientOptions as $client): ?>
                        <?php $cid = (int) ($client['id'] ?? 0); ?>
                        <option value="<?php echo $cid; ?>" <?php echo $clientFilter === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="prospect_id" data-core-select data-core-select-placeholder="Prospecto" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="0">Prospecto: todos</option>
                    <?php foreach ($prospectOptions as $prospect): ?>
                        <?php $pid = (int) ($prospect['id'] ?? 0); ?>
                        <option value="<?php echo $pid; ?>" <?php echo $prospectFilter === $pid ? 'selected' : ''; ?>><?php echo s((string) ($prospect['name'] ?? 'Prospecto')); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="flex items-center gap-2">
                    <select name="per_page" data-core-select data-core-select-search="false" data-core-select-placeholder="Paginación" class="min-w-[120px] <?php echo ui_field_classes('select'); ?>">
                        <?php foreach ([10, 25, 50, 100] as $pp): ?>
                            <option value="<?php echo $pp; ?>" <?php echo $perPage === $pp ? 'selected' : ''; ?>><?php echo $pp; ?>/pág</option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Aplicar filtros</button>
                </div>
            </div>
        </form>
        <?php $notesFiltersFormHtml = trim((string) ob_get_clean()); ?>
        <?php $coreListSurfaceFiltersHtml = ''; ?>
        <?php $coreListSurfaceModeNavHtml = ''; ?>
        <?php
            $notesCategoryFilterQuery = [
                'view' => 'notas',
                'modo' => $mode,
                'search' => $search,
                'tag' => $tagFilter,
                'origin' => $originFilter,
                'source_scope' => $sourceScope,
                'client_id' => $clientFilter,
                'prospect_id' => $prospectFilter,
                'assignee_id' => $assigneeFilter,
                'per_page' => $perPage,
                'page' => 1,
                'cursor' => '',
                'cursor_dir' => 'next',
            ];
            /* core-table-filter-groups:notas:inicio */
            /*
             * CATEGORIA SE QUEDA EN CHIPS, Y NO POR ARITMETICA.
             *
             * Por la regla de las tres formas este grupo tendria que ser un
             * desplegable: `$categoryMenuItems` viene de datos -las categorias
             * de las notas mas las gestionadas- y puede crecer.
             *
             * No lo es por COMPORTAMIENTO. Este grupo es NAVEGACIONAL: cada
             * opcion lleva su URL completa con TRECE parametros, y tres de
             * ellos -`source_scope`, `cursor` y `cursor_dir`- no existen en
             * ningun campo de `#notes-filters-form`; ademas la URL reinicia
             * `page` a 1 y `cursor` a vacio en cada cambio. Un desplegable es
             * un CAMPO: no puede llevar una URL por opcion, asi que
             * convertirlo obligaria a perder esos tres parametros o a dejar de
             * reiniciar el cursor. Eso es dano funcional, no un cambio de
             * forma.
             *
             * Queda declarado aqui, no forzado.
             */
            $notesCategoryGroupOptions = [];
            $allCategoryQuery = $notesCategoryFilterQuery;
            $allCategoryQuery['category'] = '';
            $notesCategoryGroupOptions[] = [
                'value' => '',
                'label' => 'Todas',
                'selected' => $categoryFilter === '',
                'element' => 'button',
                'attributes' => [
                    'type' => 'button',
                    'hx-get' => 'router.php?' . http_build_query($allCategoryQuery),
                    'hx-target' => '#main-content',
                ],
            ];
            foreach ($categoryMenuItems as $categoryMenuItem) {
                $scopeKey = (string) ($categoryMenuItem['raw'] ?? 'General');
                $scopeQuery = $notesCategoryFilterQuery;
                $scopeQuery['category'] = $scopeKey;
                $notesCategoryGroupOptions[] = [
                    'value' => $scopeKey,
                    'label' => (string) ($categoryMenuItem['label'] ?? 'Sin categoría'),
                    'selected' => strcasecmp($categoryFilter, $scopeKey) === 0,
                    'element' => 'button',
                    'attributes' => [
                        'type' => 'button',
                        'hx-get' => 'router.php?' . http_build_query($scopeQuery),
                        'hx-target' => '#main-content',
                    ],
                ];
            }
            $tableFilterGroups = [
                [
                    'label' => 'Categoría',
                    'parameter' => 'category',
                    'shape' => 'chips',
                    'options' => $notesCategoryGroupOptions,
                    'option_class' => 'px-2 py-1 rounded-md border label-mono text-[9px]',
                ],
            ];
            /* core-table-filter-groups:notas:fin */
            // SALIDA DE ESCAPE: el formulario de notas no es un conjunto de
            // opciones -lleva un buscador de etiqueta, cinco desplegables de
            // catalogo, la paginacion y su propio boton de aplicar- y ademas
            // transporta el estado oculto de la vista.
            $tableFiltersPopoverContentHtml = '';
        ?>
        <?php
            $tableFiltersPopoverContentHtml .= $notesFiltersFormHtml;
            $tableFiltersWrapId = 'notes-grid-filter-wrap';
            $tableFiltersButtonId = 'notes-grid-filter';
            $tableFiltersPopoverId = 'notes-filters-grid';
            $tableFiltersButtonLabel = 'Filtros';
            $tableFiltersPopoverWidthClass = 'w-[520px] max-w-[calc(100vw-2rem)]';
            $tableFiltersCoreListPanel = 'filters';
            ob_start();
            include __DIR__ . '/partials/core_table_filters_popover.php';
            $notesFiltersPopoverHtml = trim((string) ob_get_clean());
        ?>

        <?php ob_start(); ?>
        <div id="notes-dataport-results" class="empty:hidden px-5 pt-4"></div>
        <div id="notes-bulk-panel" class="hidden px-5 py-4 border-b border-secondary/10 bg-neutral/20">
            <div class="flex flex-col xl:flex-row xl:items-end gap-3">
                <div class="label-mono text-[10px] text-secondary">Seleccionadas: <span id="notes-bulk-selected-count">0</span> (solo notas principales)</div>
                <form
                    hx-post="router.php?<?php echo s($filtersQuery); ?>&action=bulk_assign_category"
                    hx-target="#main-content"
                    class="flex flex-col sm:flex-row gap-2 items-start sm:items-center"
                >
                    <input type="hidden" name="note_ids" id="notes-bulk-ids-category">
                    <input type="text" name="category" placeholder="Categoría masiva" class="sm:w-[200px] <?php echo ui_field_classes('text', 'md', 'auto'); ?>">
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Aplicar categoría</button>
                </form>
                <form
                    hx-post="router.php?<?php echo s($filtersQuery); ?>&action=bulk_delete"
                    hx-target="#main-content"
                    onsubmit="return confirm('¿Eliminar las notas principales seleccionadas?')"
                    class="flex gap-2 items-center"
                >
                    <input type="hidden" name="note_ids" id="notes-bulk-ids-delete">
                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar seleccionadas</button>
                </form>
            </div>
        </div>
        <?php $coreListSurfaceFeedbackHtml = trim((string) ob_get_clean()); ?>

        <?php if ($mode === 'lista'): ?>
            <?php ob_start(); ?>
                <?php echo $notesFiltersPopoverHtml; ?>
                <select id="notes-grid-sort" data-core-select data-core-select-search="false" data-core-select-placeholder="Orden" class="crm-mobile-fill text-primary <?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                    <option value="created_desc" <?php echo ($notesGridView['sort'] ?? 'created_desc') === 'created_desc' ? 'selected' : ''; ?>>Orden: recientes</option>
                    <option value="title_asc" <?php echo ($notesGridView['sort'] ?? 'created_desc') === 'title_asc' ? 'selected' : ''; ?>>Orden: título A-Z</option>
                    <option value="origin_asc" <?php echo ($notesGridView['sort'] ?? 'created_desc') === 'origin_asc' ? 'selected' : ''; ?>>Orden: origen</option>
                    <option value="category_asc" <?php echo ($notesGridView['sort'] ?? 'created_desc') === 'category_asc' ? 'selected' : ''; ?>>Orden: categoría</option>
                </select>
                <button type="button" id="notes-grid-columns" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Columnas</button>
            <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
            <?php
                $tableToolbarId = 'notes-table-toolbar';
                $tableToolbarClass = 'min-w-0';
                $tableToolbarAttributes = ['data-core-list-toolbar' => 'notas'];
                ob_start();
                include __DIR__ . '/partials/core_table_toolbar.php';
                $coreListSurfaceToolbarHtml = trim((string) ob_get_clean());
            ?>
            <?php ob_start(); ?>
                <div class="flex flex-wrap gap-3">
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="fecha" <?php echo !empty($notesGridView['columns']['fecha']) ? 'checked' : ''; ?>> Fecha</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="titulo" <?php echo !empty($notesGridView['columns']['titulo']) ? 'checked' : ''; ?>> Título</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="categoria" <?php echo !empty($notesGridView['columns']['categoria']) ? 'checked' : ''; ?>> Categoría</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="vinculo" <?php echo !empty($notesGridView['columns']['vinculo']) ? 'checked' : ''; ?>> Vínculo</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="acciones" <?php echo !empty($notesGridView['columns']['acciones']) ? 'checked' : ''; ?>> Acciones</label>
                </div>
            <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
            <?php
                $tableColumnsId = 'notes-columns-panel';
                $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
                $tableColumnsAttributes = ['data-core-list-panel' => 'columns'];
                ob_start();
                include __DIR__ . '/partials/core_table_columns_panel.php';
                $coreListSurfaceColumnsHtml = trim((string) ob_get_clean());
            ?>
        <?php else: ?>
            <?php ob_start(); ?>
                <?php echo $notesFiltersPopoverHtml; ?>
            <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
            <?php
                $tableToolbarId = 'notes-grid-toolbar';
                $tableToolbarClass = 'min-w-0';
                $tableToolbarAttributes = ['data-core-list-toolbar' => 'notas'];
                ob_start();
                include __DIR__ . '/partials/core_table_toolbar.php';
                $coreListSurfaceToolbarHtml = trim((string) ob_get_clean());
            ?>
        <?php endif; ?>

        <?php ob_start(); ?>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <?php if ($mode === 'lista'): ?>
            <div class="min-w-0 overflow-x-auto">
                <table class="min-w-[980px] lg:min-w-full text-left">
                    <thead class="bg-neutral/50 border-b border-secondary/10">
                        <tr>
                            <th data-grid-col="selector" class="notes-advanced-col hidden px-4 py-3">
                                <input type="checkbox" id="notes-bulk-select-all" class="<?php echo ui_field_classes('choice'); ?>">
                            </th>
                            <th data-grid-col="fecha" class="px-5 py-3 label-mono text-secondary">Fecha de creación</th>
                            <th data-grid-col="titulo" class="px-5 py-3 label-mono text-secondary">Título</th>
                            <th data-grid-col="categoria" class="px-5 py-3 label-mono text-secondary">Categoría</th>
                            <th data-grid-col="vinculo" class="px-5 py-3 label-mono text-secondary">Vínculo</th>
                            <th data-grid-col="acciones" class="px-5 py-3 text-right label-mono text-secondary">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="notes-grid-body" class="divide-y divide-secondary/10">
                        <?php if (empty($items)): ?>
                            <tr><td colspan="6" class="px-5 py-12 text-center label-mono text-[10px] text-secondary">No hay notas para los filtros actuales.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $item): ?>
                                <?php
                                $itemId = (int) ($item['item_id'] ?? 0);
                                $itemType = (string) ($item['item_type'] ?? 'core');
                                $assigneeIdsCsv = implode(',', array_map(static fn (array $a): string => (string) ((int) ($a['id'] ?? 0)), (array) ($item['assignees'] ?? [])));
                                $catPalette = notas_view_category_palette((string) ($item['category'] ?? 'General'), $managedCategoryColorByName);
                                $relatedParts = [];
                                if ((int) ($item['task_id'] ?? 0) > 0) {
                                    $taskLabel = trim((string) ($item['task_title'] ?? ''));
                                    if ($taskLabel === '') {
                                        $taskLabel = '#' . (int) ($item['task_id'] ?? 0);
                                    }
                                    $relatedParts[] = 'Tarea: ' . $taskLabel;
                                }
                                if ((int) ($item['client_id'] ?? 0) > 0) {
                                    $relatedParts[] = 'Cliente: ' . ((string) ($item['client_name'] ?? ('#' . (int) ($item['client_id'] ?? 0))));
                                }
                                if ((int) ($item['prospect_id'] ?? 0) > 0) {
                                    $relatedParts[] = 'Prospecto: ' . ((string) ($item['prospect_name'] ?? ('#' . (int) ($item['prospect_id'] ?? 0))));
                                }
                                if (empty($relatedParts)) {
                                    $relatedParts[] = 'Sin relación directa';
                                }
                                $relatedSummary = implode(' · ', $relatedParts);
                                $tooltipLines = $relatedParts;
                                $sourceModule = trim((string) ($item['source_module'] ?? ''));
                                $sourceRef = trim((string) ($item['source_ref'] ?? ''));
                                if ($sourceModule !== '' || $sourceRef !== '') {
                                    $tooltipLines[] = 'Módulo: ' . ($sourceModule !== '' ? $sourceModule : '-');
                                    $tooltipLines[] = 'Referencia: ' . ($sourceRef !== '' ? $sourceRef : '-');
                                }
                                $tooltipText = implode("\n", $tooltipLines);
                                ?>
                                <tr id="note-anchor-<?php echo $itemId; ?>" data-note-anchor-id="<?php echo $itemId; ?>" data-note-context="1" data-note-id="<?php echo $itemId; ?>" data-note-type="<?php echo s($itemType); ?>" data-note-deletable="<?php echo (!empty($item['is_deletable']) && $itemType === 'core') ? '1' : '0'; ?>" class="group hover:bg-neutral/20 transition-all <?php echo !empty($item['is_manual']) ? '' : 'bg-neutral/10'; ?>"
                                    data-sort-created="<?php echo s((string) ($item['created_at'] ?? '')); ?>"
                                    data-sort-title="<?php echo s(mb_strtolower((string) ($item['title'] ?? ''), 'UTF-8')); ?>"
                                    data-sort-origin="<?php echo s(mb_strtolower((string) ($item['origin_label'] ?? ''), 'UTF-8')); ?>"
                                    data-sort-category="<?php echo s(mb_strtolower(notas_view_category_label((string) ($item['category'] ?? '')), 'UTF-8')); ?>"
                                >
                                    <td data-grid-col="selector" class="notes-advanced-col hidden px-4 py-3 align-top">
                                        <?php if ($itemType === 'core'): ?>
                                            <input type="checkbox" class="notes-bulk-checkbox <?php echo ui_field_classes('choice'); ?>" value="<?php echo $itemId; ?>">
                                        <?php endif; ?>
                                    </td>
                                    <td data-grid-col="fecha" class="px-5 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($item['created_at'] ?? '')); ?></td>
                                    <td data-grid-col="titulo" class="px-5 py-3">
                                        <button
                                            type="button"
                                            data-note-title-preview="1"
                                            class="font-semibold text-primary flex items-center gap-2 text-left rounded-xs cursor-pointer hover:text-tertiary transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"
                                            aria-haspopup="dialog"
                                            title="Abrir vista previa"
                                        >
                                            <span class="inline-block w-3 h-3 rounded-full <?php echo s((string) ($catPalette['dot'] ?? 'bg-secondary')); ?>"></span>
                                            <?php echo s((string) ($item['title'] ?? 'Nota')); ?>
                                        </button>
                                        <p class="text-secondary text-sm"><?php echo s(notas_view_preview((string) ($item['content'] ?? ''), 150)); ?></p>
                                        <?php $noteAssigneesLabel = notas_view_assignees_label((array) ($item['assignees'] ?? [])); ?>
                                        <?php if ($noteAssigneesLabel !== ''): ?>
                                            <p class="mt-1 label-mono text-[9px] text-secondary">Asignados: <?php echo s($noteAssigneesLabel); ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td data-grid-col="categoria" class="px-5 py-3">
                                        <span class="px-2 py-1 rounded-md label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s(notas_view_category_label((string) ($item['category'] ?? 'General'))); ?></span>
                                    </td>
                                    <td data-grid-col="vinculo" class="px-5 py-3">
                                        <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?></p>
                                        <div class="mt-1 flex items-center gap-2">
                                            <span class="label-mono text-[9px] text-secondary truncate max-w-[260px]"><?php echo s($relatedSummary); ?></span>
                                            <span class="relative inline-flex items-center">
                                                <span class="peer w-4 h-4 rounded-full border border-secondary/30 bg-white/70 text-secondary text-[10px] inline-flex items-center justify-center cursor-help">i</span>
                                                <span class="pointer-events-none absolute left-1/2 -translate-x-1/2 bottom-[130%] opacity-0 peer-hover:opacity-100 transition-opacity duration-150 whitespace-pre-line w-[260px] rounded-md border border-secondary/20 bg-surface px-3 py-2 text-[10px] text-secondary shadow-xl z-20"><?php echo s($tooltipText); ?></span>
                                            </span>
                                        </div>
                                        <div class="mt-2 flex flex-wrap gap-2">
                                            <?php if ((int) ($item['client_id'] ?? 0) > 0): ?>
                                                <button
                                                    type="button"
                                                    hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) ($item['client_id'] ?? 0); ?>"
                                                    hx-target="#main-content"
                                                    class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                                                    data-core-hover-card="1"
                                                    data-hover-entity-type="client"
                                                    data-hover-entity-id="<?php echo (int) ($item['client_id'] ?? 0); ?>"
                                                >Cliente</button>
                                            <?php endif; ?>
                                            <?php if ((int) ($item['prospect_id'] ?? 0) > 0): ?>
                                                <button
                                                    type="button"
                                                    hx-get="router.php?view=prospectos&modo=detalle&id=<?php echo (int) ($item['prospect_id'] ?? 0); ?>"
                                                    hx-target="#main-content"
                                                    class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                                                    data-core-hover-card="1"
                                                    data-hover-entity-type="prospect"
                                                    data-hover-entity-id="<?php echo (int) ($item['prospect_id'] ?? 0); ?>"
                                                >Prospecto</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-grid-col="acciones" class="px-5 py-3">
                                        <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                            <?php if ($itemType === 'core'): ?>
                                                <button
                                                    type="button"
                                                    data-core-media-picker-open="1"
                                                    data-core-media-entity-type="note"
                                                    data-core-media-entity-id="<?php echo $itemId; ?>"
                                                    data-core-media-target-label="Archivos de la nota #<?php echo $itemId; ?>"
                                                    class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                    title="Medios"
                                                    aria-label="Abrir medios de la nota"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21.44 11.05 12.25 20.24a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 115.66 5.66l-9.2 9.19a2 2 0 11-2.83-2.83l8.49-8.48"></path></svg>
                                                </button>
                                            <?php endif; ?>
                                            <button
                                                type="button"
                                                data-note-action="view"
                                                data-item-id="<?php echo $itemId; ?>"
                                                data-item-type="<?php echo s($itemType); ?>"
                                                data-title="<?php echo s((string) ($item['title'] ?? '')); ?>"
                                                data-content="<?php echo s((string) ($item['content'] ?? '')); ?>"
                                                data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>"
                                                data-category="<?php echo s(notas_view_category_label((string) ($item['category'] ?? 'General'))); ?>"
                                                data-category-raw="<?php echo s((string) ($item['category'] ?? 'General')); ?>"
                                                data-created-at="<?php echo s((string) ($item['created_at'] ?? '')); ?>"
                                                data-origin-label="<?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?>"
                                                data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>"
                                                data-assignee-names="<?php echo s(notas_view_assignees_label((array) ($item['assignees'] ?? []))); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Vista previa"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.27 2.943 9.542 7-1.273 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                            </button>
                                            <button
                                                type="button"
                                                data-note-action="edit"
                                                data-editable="<?php echo (!empty($item['is_editable']) ? '1' : '0'); ?>"
                                                data-item-id="<?php echo $itemId; ?>"
                                                data-item-type="<?php echo s($itemType); ?>"
                                                data-title="<?php echo s((string) ($item['title'] ?? '')); ?>"
                                                data-content="<?php echo s((string) ($item['content'] ?? '')); ?>"
                                                data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>"
                                                data-category="<?php echo s((string) ($item['category'] ?? 'General')); ?>"
                                                data-client-id="<?php echo (int) ($item['client_id'] ?? 0); ?>"
                                                data-prospect-id="<?php echo (int) ($item['prospect_id'] ?? 0); ?>"
                                                data-task-id="<?php echo (int) ($item['task_id'] ?? 0); ?>"
                                                data-media-id="<?php echo (int) ($item['media_id'] ?? 0); ?>"
                                                data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>"
                                                data-assignee-ids="<?php echo s($assigneeIdsCsv); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Editar"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5M16.5 3.5a2.121 2.121 0 113 3L12 14l-4 1 1-4 7.5-7.5z"></path></svg>
                                            </button>
                                            <?php if (!empty($item['is_deletable']) && $itemType === 'core'): ?>
                                                <form hx-post="<?php echo s($deleteUrl); ?>" hx-target="#main-content" onsubmit="return confirm('¿Eliminar esta nota?');">
                                                    <input type="hidden" name="id" value="<?php echo $itemId; ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3m-7 0h8"></path></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($mode === 'cuadricula'): ?>
            <div class="p-5">
            <div id="notes-sticky-grid" class="grid-stack">
                <?php if (empty($items)): ?>
                    <div class="rounded-md border border-secondary/15 bg-neutral/30 px-4 py-10 text-center label-mono text-[10px] text-secondary">No hay notas para los filtros actuales.</div>
                <?php else: ?>
                    <?php foreach ($items as $idx => $item): ?>
                        <?php
                        $itemId = (int) ($item['item_id'] ?? 0);
                        $itemType = (string) ($item['item_type'] ?? 'core');
                        $assigneeIdsCsv = implode(',', array_map(static fn (array $a): string => (string) ((int) ($a['id'] ?? 0)), (array) ($item['assignees'] ?? [])));
                        $categoryColor = notas_view_category_color((string) ($item['category'] ?? 'General'), $managedCategoryColorByName);
                        $catPalette = notas_view_category_palette((string) ($item['category'] ?? 'General'), $managedCategoryColorByName);
                        $relatedParts = [];
                        if ((int) ($item['task_id'] ?? 0) > 0) {
                            $taskLabel = trim((string) ($item['task_title'] ?? ''));
                            if ($taskLabel === '') {
                                $taskLabel = '#' . (int) ($item['task_id'] ?? 0);
                            }
                            $relatedParts[] = 'Tarea: ' . $taskLabel;
                        }
                        if ((int) ($item['client_id'] ?? 0) > 0) {
                            $relatedParts[] = 'Cliente: ' . ((string) ($item['client_name'] ?? ('#' . (int) ($item['client_id'] ?? 0))));
                        }
                        if ((int) ($item['prospect_id'] ?? 0) > 0) {
                            $relatedParts[] = 'Prospecto: ' . ((string) ($item['prospect_name'] ?? ('#' . (int) ($item['prospect_id'] ?? 0))));
                        }
                        if (empty($relatedParts)) {
                            $relatedParts[] = 'Sin relación directa';
                        }
                        $relatedSummary = implode(' · ', $relatedParts);
                        $tooltipLines = $relatedParts;
                        $sourceModule = trim((string) ($item['source_module'] ?? ''));
                        $sourceRef = trim((string) ($item['source_ref'] ?? ''));
                        if ($sourceModule !== '' || $sourceRef !== '') {
                            $tooltipLines[] = 'Módulo: ' . ($sourceModule !== '' ? $sourceModule : '-');
                            $tooltipLines[] = 'Referencia: ' . ($sourceRef !== '' ? $sourceRef : '-');
                        }
                        $tooltipText = implode("\n", $tooltipLines);
                        $stickyTiltClasses = ['-rotate-[0.8deg]', 'rotate-[0.6deg]', '-rotate-[0.4deg]', 'rotate-[0.9deg]'];
                        $stickyTiltClass = $stickyTiltClasses[$itemId % count($stickyTiltClasses)];
                        $isDarkSticky = notas_view_is_dark_color($categoryColor);
                        $titleClass = $isDarkSticky ? 'text-white' : 'text-primary';
                        $metaClass = $isDarkSticky ? 'text-white/80' : 'text-secondary';
                        $chipSurfaceClass = $isDarkSticky ? 'border-white/30 bg-white/15 text-white' : 'border-secondary/20 bg-white/70 text-secondary';
                        $quickBtnClass = $isDarkSticky ? 'border-white/35 bg-white/15 text-white hover:bg-white/25' : 'border-secondary/20 bg-white/70 text-secondary hover:text-primary';
                        $stickyKey = (string) $itemType . ':' . (string) $itemId;
                        $stickyNode = is_array($notesStickyLayout[$stickyKey] ?? null) ? (array) $notesStickyLayout[$stickyKey] : [];
                        $stickyX = max(0, (int) ($stickyNode['x'] ?? (((int) $idx % 4) * 3)));
                        $stickyY = max(0, (int) ($stickyNode['y'] ?? (intdiv((int) $idx, 4) * 4)));
                        $stickyW = max(2, min(12, (int) ($stickyNode['w'] ?? 3)));
                        $stickyH = max(3, min(12, (int) ($stickyNode['h'] ?? 4)));
                        ?>
                        <div
                            class="grid-stack-item"
                            gs-id="<?php echo s($stickyKey); ?>"
                            gs-x="<?php echo (int) $stickyX; ?>"
                            gs-y="<?php echo (int) $stickyY; ?>"
                            gs-w="<?php echo (int) $stickyW; ?>"
                            gs-h="<?php echo (int) $stickyH; ?>"
                        >
                        <div class="grid-stack-item-content">
                        <article id="note-anchor-<?php echo $itemId; ?>" data-note-anchor-id="<?php echo $itemId; ?>" data-note-context="1" data-note-id="<?php echo $itemId; ?>" data-note-type="<?php echo s($itemType); ?>" data-note-deletable="<?php echo (!empty($item['is_deletable']) && $itemType === 'core') ? '1' : '0'; ?>" style="<?php echo s((string) ($catPalette['style'] ?? '')); ?>" class="group h-full p-4 rounded-md border shadow-[0_8px_18px_rgba(0,0,0,0.08)] <?php echo s((string) ($catPalette['card'] ?? 'bg-neutral/30 border-secondary/15')); ?> <?php echo s($stickyTiltClass); ?> <?php echo !empty($item['is_manual']) ? '' : 'opacity-80'; ?>">
                            <div class="mx-auto -mt-1 mb-2 w-10 h-1.5 rounded-full bg-white/80 border border-secondary/15"></div>
                            <div class="flex items-start justify-between gap-2 mb-2">
                                <h3 class="font-bold <?php echo s($titleClass); ?> text-2xl leading-[1.05] tracking-tight"><?php echo s((string) ($item['title'] ?? 'Nota')); ?></h3>
                                <button
                                    type="button"
                                    data-note-action="view"
                                    data-item-id="<?php echo $itemId; ?>"
                                    data-item-type="<?php echo s($itemType); ?>"
                                    data-title="<?php echo s((string) ($item['title'] ?? '')); ?>"
                                    data-content="<?php echo s((string) ($item['content'] ?? '')); ?>"
                                    data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>"
                                    data-category="<?php echo s(notas_view_category_label((string) ($item['category'] ?? 'General'))); ?>"
                                    data-category-raw="<?php echo s((string) ($item['category'] ?? 'General')); ?>"
                                    data-created-at="<?php echo s((string) ($item['created_at'] ?? '')); ?>"
                                    data-origin-label="<?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?>"
                                    data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>"
                                    data-assignee-names="<?php echo s(notas_view_assignees_label((array) ($item['assignees'] ?? []))); ?>"
                                    class="<?php echo ui_button_classes('secondary', 'sm', true); ?> opacity-0 group-hover:opacity-100 group-focus-within:opacity-100"
                                    title="Vista previa"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.27 2.943 9.542 7-1.273 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                </button>
                                <button
                                    type="button"
                                    data-note-action="edit"
                                    data-editable="<?php echo (!empty($item['is_editable']) ? '1' : '0'); ?>"
                                    data-item-id="<?php echo $itemId; ?>"
                                    data-item-type="<?php echo s($itemType); ?>"
                                    data-title="<?php echo s((string) ($item['title'] ?? '')); ?>"
                                    data-content="<?php echo s((string) ($item['content'] ?? '')); ?>"
                                    data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>"
                                    data-category="<?php echo s((string) ($item['category'] ?? 'General')); ?>"
                                    data-client-id="<?php echo (int) ($item['client_id'] ?? 0); ?>"
                                    data-prospect-id="<?php echo (int) ($item['prospect_id'] ?? 0); ?>"
                                    data-task-id="<?php echo (int) ($item['task_id'] ?? 0); ?>"
                                    data-media-id="<?php echo (int) ($item['media_id'] ?? 0); ?>"
                                    data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>"
                                    data-assignee-ids="<?php echo s($assigneeIdsCsv); ?>"
                                    class="<?php echo ui_button_classes('secondary', 'sm', true); ?> opacity-0 group-hover:opacity-100 group-focus-within:opacity-100"
                                    title="Editar"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5M16.5 3.5a2.121 2.121 0 113 3L12 14l-4 1 1-4 7.5-7.5z"></path></svg>
                                </button>
                                <?php if (!empty($item['is_deletable']) && $itemType === 'core'): ?>
                                    <form hx-post="<?php echo s($deleteUrl); ?>" hx-target="#main-content" onsubmit="return confirm('¿Eliminar esta nota?');">
                                        <input type="hidden" name="id" value="<?php echo $itemId; ?>">
                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?> opacity-0 group-hover:opacity-100 group-focus-within:opacity-100" title="Eliminar">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3m-7 0h8"></path></svg>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <p class="label-mono text-[10px] <?php echo s($metaClass); ?> mb-3"><?php echo s((string) ($item['created_at'] ?? '')); ?></p>
                            <p class="<?php echo s($metaClass); ?> mb-3"><?php echo s(notas_view_preview((string) ($item['content'] ?? ''), 280)); ?></p>
                            <?php $noteAssigneesLabel = notas_view_assignees_label((array) ($item['assignees'] ?? [])); ?>
                            <?php if ($noteAssigneesLabel !== ''): ?>
                                <p class="label-mono text-[9px] <?php echo s($metaClass); ?> mb-3">Asignados: <?php echo s($noteAssigneesLabel); ?></p>
                            <?php endif; ?>
                            <div class="mb-3 flex items-center gap-2">
                                <span class="label-mono text-[9px] <?php echo s($metaClass); ?> truncate max-w-[85%]"><?php echo s($relatedSummary); ?></span>
                                <span class="relative inline-flex items-center">
                                    <span class="peer w-4 h-4 rounded-full border border-secondary/30 bg-white/70 text-secondary text-[10px] inline-flex items-center justify-center cursor-help">i</span>
                                    <span class="pointer-events-none absolute left-1/2 -translate-x-1/2 bottom-[130%] opacity-0 peer-hover:opacity-100 transition-opacity duration-150 whitespace-pre-line w-[260px] rounded-md border border-secondary/20 bg-surface px-3 py-2 text-[10px] text-secondary shadow-xl z-20"><?php echo s($tooltipText); ?></span>
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-2 opacity-0 group-hover:opacity-100 group-focus-within:opacity-100 transition-opacity">
                                <span class="<?php echo s((string) ($item['origin_chip'] ?? ui_badge_classes('neutral', 'soft', 'sm'))); ?>"><?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?></span>
                                <span class="px-2 py-0.5 rounded-md border <?php echo s($chipSurfaceClass); ?> label-mono text-[9px]"><?php echo s(notas_view_category_label((string) ($item['category'] ?? 'General'))); ?></span>
                            </div>
                            <?php if ($itemType === 'core' && !empty($item['is_manual'])): ?>
                                <div class="mt-3 flex flex-wrap gap-1.5 opacity-0 group-hover:opacity-100 group-focus-within:opacity-100 transition-opacity">
                                    <button
                                        type="button"
                                        data-note-action="edit"
                                        data-editable="<?php echo (!empty($item['is_editable']) ? '1' : '0'); ?>"
                                        data-item-id="<?php echo $itemId; ?>"
                                        data-item-type="<?php echo s($itemType); ?>"
                                        data-title="<?php echo s((string) ($item['title'] ?? '')); ?>"
                                        data-content="<?php echo s((string) ($item['content'] ?? '')); ?>"
                                        data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>"
                                        data-category="<?php echo s((string) ($item['category'] ?? 'General')); ?>"
                                        data-client-id="<?php echo (int) ($item['client_id'] ?? 0); ?>"
                                        data-prospect-id="<?php echo (int) ($item['prospect_id'] ?? 0); ?>"
                                        data-task-id="<?php echo (int) ($item['task_id'] ?? 0); ?>"
                                        data-media-id="<?php echo (int) ($item['media_id'] ?? 0); ?>"
                                        data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>"
                                        data-assignee-ids="<?php echo s($assigneeIdsCsv); ?>"
                                        class="px-2 py-1 rounded border label-mono text-[9px] transition-all <?php echo s($quickBtnClass); ?>"
                                    >Opciones</button>
                                </div>
                            <?php endif; ?>
                        </article>
                        </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            </div>
        <?php else: ?>
            <div class="p-5 space-y-5">
                <?php if (empty($itemsByCategory)): ?>
                    <div class="rounded-md border border-secondary/15 bg-neutral/30 px-4 py-10 text-center label-mono text-[10px] text-secondary">No hay categorías para los filtros actuales.</div>
                <?php else: ?>
                    <?php foreach ($itemsByCategory as $categoryName => $rows): ?>
                        <?php $sectionPalette = notas_view_category_palette((string) $categoryName, $managedCategoryColorByName); ?>
                        <section style="<?php echo s((string) ($sectionPalette['style'] ?? '')); ?>" class="rounded-md border overflow-hidden <?php echo s((string) ($sectionPalette['card'] ?? 'bg-neutral/30 border-secondary/15')); ?>">
                            <header class="px-4 py-3 bg-white/50 border-b border-secondary/10 flex items-center justify-between">
                                <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s($categoryName); ?></h3>
                                <span class="label-mono text-[10px] text-secondary"><?php echo (int) count($rows); ?> notas</span>
                            </header>
                            <div class="p-4 grid grid-cols-1 lg:grid-cols-2 gap-3">
                                <?php foreach ($rows as $item): ?>
                                    <?php
                                    $itemId = (int) ($item['item_id'] ?? 0);
                                    $itemType = (string) ($item['item_type'] ?? 'core');
                                    $assigneeIdsCsv = implode(',', array_map(static fn (array $a): string => (string) ((int) ($a['id'] ?? 0)), (array) ($item['assignees'] ?? [])));
                                    ?>
                                    <article id="note-anchor-<?php echo $itemId; ?>" data-note-anchor-id="<?php echo $itemId; ?>" data-note-context="1" data-note-id="<?php echo $itemId; ?>" data-note-type="<?php echo s($itemType); ?>" data-note-deletable="<?php echo (!empty($item['is_deletable']) && $itemType === 'core') ? '1' : '0'; ?>" class="rounded-md border border-secondary/10 bg-white/70 p-3 <?php echo !empty($item['is_manual']) ? '' : 'opacity-80'; ?>">
                                        <div class="flex items-start justify-between gap-2 mb-1">
                                            <h4 class="font-semibold text-primary"><?php echo s((string) ($item['title'] ?? 'Nota')); ?></h4>
                                            <button
                                                type="button"
                                                data-note-action="view"
                                                data-item-id="<?php echo $itemId; ?>"
                                                data-item-type="<?php echo s($itemType); ?>"
                                                data-title="<?php echo s((string) ($item['title'] ?? '')); ?>"
                                                data-content="<?php echo s((string) ($item['content'] ?? '')); ?>"
                                                data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>"
                                                data-category="<?php echo s(notas_view_category_label((string) ($item['category'] ?? 'General'))); ?>"
                                                data-category-raw="<?php echo s((string) ($item['category'] ?? 'General')); ?>"
                                                data-created-at="<?php echo s((string) ($item['created_at'] ?? '')); ?>"
                                                data-origin-label="<?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?>"
                                                data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>"
                                                data-assignee-names="<?php echo s(notas_view_assignees_label((array) ($item['assignees'] ?? []))); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Vista previa"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.27 2.943 9.542 7-1.273 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                            </button>
                                            <button
                                                type="button"
                                                data-note-action="edit"
                                                data-editable="<?php echo (!empty($item['is_editable']) ? '1' : '0'); ?>"
                                                data-item-id="<?php echo $itemId; ?>"
                                                data-item-type="<?php echo s($itemType); ?>"
                                                data-title="<?php echo s((string) ($item['title'] ?? '')); ?>"
                                                data-content="<?php echo s((string) ($item['content'] ?? '')); ?>"
                                                data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>"
                                                data-category="<?php echo s((string) ($item['category'] ?? 'General')); ?>"
                                                data-client-id="<?php echo (int) ($item['client_id'] ?? 0); ?>"
                                                data-prospect-id="<?php echo (int) ($item['prospect_id'] ?? 0); ?>"
                                                data-task-id="<?php echo (int) ($item['task_id'] ?? 0); ?>"
                                                data-media-id="<?php echo (int) ($item['media_id'] ?? 0); ?>"
                                                data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>"
                                                data-assignee-ids="<?php echo s($assigneeIdsCsv); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Editar"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5M16.5 3.5a2.121 2.121 0 113 3L12 14l-4 1 1-4 7.5-7.5z"></path></svg>
                                            </button>
                                            <?php if (!empty($item['is_deletable']) && $itemType === 'core'): ?>
                                                <form hx-post="<?php echo s($deleteUrl); ?>" hx-target="#main-content" onsubmit="return confirm('¿Eliminar esta nota?');">
                                                    <input type="hidden" name="id" value="<?php echo $itemId; ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3m-7 0h8"></path></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-secondary text-sm mb-2"><?php echo s(notas_view_preview((string) ($item['content'] ?? ''), 190)); ?></p>
                                        <?php $noteAssigneesLabel = notas_view_assignees_label((array) ($item['assignees'] ?? [])); ?>
                                        <?php if ($noteAssigneesLabel !== ''): ?>
                                            <p class="label-mono text-[9px] text-secondary mb-2">Asignados: <?php echo s($noteAssigneesLabel); ?></p>
                                        <?php endif; ?>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="<?php echo s((string) ($item['origin_chip'] ?? ui_badge_classes('neutral', 'soft', 'sm'))); ?>"><?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?></span>
                                            <span class="label-mono text-[9px] text-secondary"><?php echo s((string) ($item['created_at'] ?? '')); ?></span>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        </section>
        <?php $coreListSurfaceDataHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
    <?php
    $notesCursorPrev = '';
    $notesCursorNext = '';
    $hasNotesPrevCursor = false;
    $hasNotesNextCursor = false;
    if (!empty($items)) {
        $firstItem = $items[0];
        $lastItem = $items[count($items) - 1];
        $firstRaw = ((string) ($firstItem['created_at'] ?? '')) . '|' . (string) ($firstItem['item_type'] ?? 'core') . '|' . (int) ($firstItem['item_id'] ?? 0);
        $lastRaw = ((string) ($lastItem['created_at'] ?? '')) . '|' . (string) ($lastItem['item_type'] ?? 'core') . '|' . (int) ($lastItem['item_id'] ?? 0);
        $notesCursorPrev = rtrim(strtr(base64_encode($firstRaw), '+/', '-_'), '=');
        $notesCursorNext = rtrim(strtr(base64_encode($lastRaw), '+/', '-_'), '=');
        if ($cursorMode) {
            $hasNotesPrevCursor = true;
            $hasNotesNextCursor = count($items) >= $perPage;
        } else {
            $hasNotesPrevCursor = false;
            $hasNotesNextCursor = ($page < $totalPages);
        }
    }
    ?>
    <div class="mt-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <p class="label-mono text-[10px] text-secondary">Mostrando <?php echo (int) count($items); ?> de <?php echo (int) $totalItems; ?> notas · <?php echo $cursorMode ? 'Modo cursor' : ('Página ' . (int) $page . ' de ' . (int) $totalPages); ?></p>
        <div class="flex items-center gap-2">
            <?php $prevPage = max(1, $page - 1); $nextPage = min($totalPages, $page + 1); ?>
            <label class="label-mono text-[10px] text-secondary">Por página</label>
            <select
                class="text-primary <?php echo ui_field_classes('select', 'md', 'auto'); ?>"
                hx-get="router.php?<?php echo s(http_build_query(['view' => 'notas', 'modo' => $mode, 'search' => $search, 'category' => $categoryFilter, 'tag' => $tagFilter, 'origin' => $originFilter, 'source_scope' => $sourceScope, 'client_id' => $clientFilter, 'prospect_id' => $prospectFilter, 'assignee_id' => $assigneeFilter])); ?>"
                hx-trigger="change"
                hx-target="#main-content"
                name="per_page"
                hx-vals='{"page":"1","cursor":"","cursor_dir":"next"}'
            >
                <option value="10" <?php echo $perPage === 10 ? 'selected' : ''; ?>>10</option>
                <option value="25" <?php echo $perPage === 25 ? 'selected' : ''; ?>>25</option>
                <option value="50" <?php echo $perPage === 50 ? 'selected' : ''; ?>>50</option>
                <option value="100" <?php echo $perPage === 100 ? 'selected' : ''; ?>>100</option>
            </select>
            <button <?php echo ($cursorMode ? !$hasNotesPrevCursor : $page <= 1) ? 'disabled' : ''; ?> hx-get="router.php?<?php echo s(http_build_query(['view' => 'notas', 'modo' => $mode, 'search' => $search, 'category' => $categoryFilter, 'tag' => $tagFilter, 'origin' => $originFilter, 'source_scope' => $sourceScope, 'client_id' => $clientFilter, 'prospect_id' => $prospectFilter, 'assignee_id' => $assigneeFilter, 'per_page' => $perPage, 'page' => $cursorMode ? 1 : $prevPage, 'cursor' => $cursorMode ? $notesCursorPrev : '', 'cursor_dir' => $cursorMode ? 'prev' : 'next'])); ?>" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] <?php echo ($cursorMode ? !$hasNotesPrevCursor : $page <= 1) ? 'opacity-50 cursor-not-allowed' : 'text-secondary hover:text-primary'; ?>">Anterior</button>
            <button <?php echo ($cursorMode ? !$hasNotesNextCursor : $page >= $totalPages) ? 'disabled' : ''; ?> hx-get="router.php?<?php echo s(http_build_query(['view' => 'notas', 'modo' => $mode, 'search' => $search, 'category' => $categoryFilter, 'tag' => $tagFilter, 'origin' => $originFilter, 'source_scope' => $sourceScope, 'client_id' => $clientFilter, 'prospect_id' => $prospectFilter, 'assignee_id' => $assigneeFilter, 'per_page' => $perPage, 'page' => $cursorMode ? 1 : $nextPage, 'cursor' => $notesCursorNext, 'cursor_dir' => 'next'])); ?>" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] <?php echo ($cursorMode ? !$hasNotesNextCursor : $page >= $totalPages) ? 'opacity-50 cursor-not-allowed' : 'text-secondary hover:text-primary'; ?>">Siguiente</button>
        </div>
    </div>
    <?php $coreListSurfaceFooterHtml = trim((string) ob_get_clean()); ?>
    <?php
        $coreListSurfaceId = 'notes-core-list-surface';
        $coreListSurfaceAttributes = [
            'data-core-list' => 'notas',
            'data-core-list-contract' => 'v1',
        ];
        $coreListSurfaceDataMode = $mode === 'lista' ? 'table' : 'collection';
        include __DIR__ . '/partials/core_list_surface.php';
    ?>
    <?php endif; ?>

</div>

<div id="note-category-modal" class="<?php echo $noteCategoryModalOpen ? '' : 'hidden '; ?>fixed inset-0 z-[90]">
    <div data-note-category-manage-close="1" class="absolute inset-0 bg-black/35"></div>
    <div class="relative h-full flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="w-full max-w-none sm:max-w-4xl h-[100dvh] sm:h-auto sm:max-h-[90vh] overflow-hidden rounded-none sm:rounded-lg border border-secondary/20 bg-surface shadow-xl flex flex-col">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between gap-3">
                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Gestionar categorías</h3>
                    <p class="label-mono text-[10px] text-secondary mt-1">El catálogo define las categorías disponibles para crear y editar notas.</p>
                </div>
                <button type="button" data-note-category-manage-close="1" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div class="p-6 overflow-y-auto space-y-6">
                <form hx-post="router.php?<?php echo s($filtersQuery); ?>&category_modal=1&action=create_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_140px_auto] gap-3 items-end">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Nueva categoría</label>
                        <input type="text" name="name" maxlength="120" required placeholder="Nombre de la categoría" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Color</label>
                        <input type="color" name="color" value="#F59E0B" class="h-[46px] <?php echo ui_field_classes('color'); ?>">
                    </div>
                    <button type="submit" class="h-[46px] px-4 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Crear</button>
                </form>
                <?php if (empty($managedCategoryOptions)): ?>
                    <div class="rounded-md border border-secondary/15 bg-neutral/30 px-4 py-10 text-center label-mono text-[10px] text-secondary">Todavía no hay categorías definidas.</div>
                <?php else: ?>
                    <div class="space-y-3 max-h-[52vh] overflow-y-auto pr-1">
                        <?php foreach ($managedCategoryOptions as $managedCategory): ?>
                            <?php
                            $managedName = (string) ($managedCategory['name'] ?? 'General');
                            $managedColor = (string) ($managedCategory['color'] ?? '#F59E0B');
                            $bucket = $noteCategoryBuckets[$managedName] ?? null;
                            ?>
                            <article class="rounded-md border border-secondary/15 bg-neutral/20 p-4 grid grid-cols-1 xl:grid-cols-[1fr_auto] gap-3">
                                <form hx-post="router.php?<?php echo s($filtersQuery); ?>&category_modal=1&action=update_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-[auto_minmax(0,1fr)_140px_110px_120px_auto] gap-2 items-center">
                                    <input type="hidden" name="id" value="<?php echo (int) ($managedCategory['id'] ?? 0); ?>">
                                    <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] justify-center <?php echo ui_badge_skin_classes('neutral'); ?>" style="background-color: <?php echo s($managedColor); ?>1A; color: <?php echo s($managedColor); ?>; border: 1px solid <?php echo s($managedColor); ?>66;"><?php echo s((string) ($managedCategory['label'] ?? 'Sin categoría')); ?></span>
                                    <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="name" value="<?php echo s($managedName); ?>" required maxlength="120">
                                    <input class="<?php echo ui_field_classes('color'); ?> h-[40px]" type="color" name="color" value="<?php echo s($managedColor); ?>">
                                    <input class="<?php echo ui_field_classes('text'); ?>" type="number" min="0" name="sort_order" value="<?php echo (int) ($managedCategory['sort_order'] ?? 0); ?>">
                                    <select name="is_active" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo (int) ($managedCategory['is_active'] ?? 1) === 1 ? 'selected' : ''; ?>>Activa</option>
                                        <option value="0" <?php echo (int) ($managedCategory['is_active'] ?? 1) === 0 ? 'selected' : ''; ?>>Oculta</option>
                                    </select>
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Guardar</button>
                                </form>
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <span class="label-mono text-[10px] text-secondary"><?php echo (int) (($bucket['count'] ?? 0)); ?> notas</span>
                                    <button type="button" hx-get="router.php?<?php echo s(http_build_query(['view' => 'notas', 'modo' => $mode, 'search' => $search, 'category' => $managedName, 'per_page' => $perPage, 'page' => 1, 'category_modal' => 1])); ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Ver</button>
                                    <?php if (strcasecmp($managedName, 'General') !== 0): ?>
                                        <form hx-post="router.php?<?php echo s($filtersQuery); ?>&category_modal=1&action=delete_category" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar categoría y mover sus notas a Sin categoría?">
                                            <input type="hidden" name="id" value="<?php echo (int) ($managedCategory['id'] ?? 0); ?>">
                                            <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>">Eliminar</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div id="note-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div id="note-modal-backdrop" data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="note-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" data-modal-panel="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h3 id="note-modal-title" class="core-pines-modal__title">Nueva nota</h3>
                    <p class="core-pines-modal__description">Registra contexto, responsables y contenido en una nota compartida.</p>
                </div>
                <button type="button" id="note-modal-close" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar nota">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </header>
            <form id="note-modal-form" hx-post="<?php echo s($createUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                <input type="hidden" id="note-item-type" name="item_type" value="core">
                <input type="hidden" id="note-item-id" name="item_id" value="">
                <div class="core-pines-modal__body grid-cols-1 md:grid-cols-2">

                <div class="core-pines-modal__field md:col-span-2">
                    <label for="note-title">Título</label>
                    <input id="note-title" type="text" name="title" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                </div>

                <div id="note-core-only" class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="core-pines-modal__field">
                        <label for="note-category">Categoría</label>
                        <select id="note-category" name="category" required data-core-select data-core-select-search="false" data-core-select-placeholder="Categoría" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                            <option value="" selected disabled>Selecciona categoría</option>
                            <?php foreach ($managedCategoryOptions as $managedCategory): ?>
                                <option value="<?php echo s((string) ($managedCategory['name'] ?? 'General')); ?>"><?php echo s((string) ($managedCategory['label'] ?? 'Sin categoría')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="note-assignee-search">Usuario(s) asignado(s)</label>
                        <input id="note-assignee-search" type="text" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" placeholder="Buscar y añadir usuarios...">
                        <select id="note-assignee-ids" name="assignee_ids[]" multiple class="hidden">
                            <?php foreach ($userOptions as $user): ?>
                                <option value="<?php echo (int) ($user['id'] ?? 0); ?>"><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <details class="md:col-span-2 rounded-md border border-secondary/15 bg-neutral/30">
                        <summary class="px-3 py-2 cursor-pointer label-mono text-[10px] text-secondary uppercase tracking-wide">Opciones avanzadas</summary>
                        <div class="p-3 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="core-pines-modal__field">
                                <label for="note-client-search">Cliente</label>
                                <input id="note-client-search" type="text" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" placeholder="Buscar cliente...">
                                <select id="note-client-id" name="client_id" class="hidden">
                                    <option value="0">Sin cliente</option>
                                    <?php foreach ($clientOptions as $client): ?>
                                        <option value="<?php echo (int) ($client['id'] ?? 0); ?>"><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="core-pines-modal__field">
                                <label for="note-prospect-search">Prospecto</label>
                                <input id="note-prospect-search" type="text" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" placeholder="Buscar prospecto...">
                                <select id="note-prospect-id" name="prospect_id" class="hidden">
                                    <option value="0">Sin prospecto</option>
                                    <?php foreach ($prospectOptions as $prospect): ?>
                                        <option value="<?php echo (int) ($prospect['id'] ?? 0); ?>"><?php echo s((string) ($prospect['name'] ?? 'Prospecto')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="core-pines-modal__field">
                                <label for="note-task-search">Tarea relacionada (opcional)</label>
                                <input id="note-task-search" type="text" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" placeholder="Buscar tarea...">
                                <select id="note-task-id" name="task_id" class="hidden">
                                    <option value="0">Sin tarea relacionada</option>
                                    <?php foreach ($taskOptions as $task): ?>
                                        <option value="<?php echo (int) ($task['id'] ?? 0); ?>"><?php echo s((string) ($task['title'] ?? ('Tarea #' . (int) ($task['id'] ?? 0)))); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="core-pines-modal__field">
                                <label for="note-media-pick">Medios (opcional)</label>
                                <input id="note-media-id" type="hidden" name="media_id">
                                <div class="grid grid-cols-[auto] gap-2 justify-start">
                                    <button type="button" id="note-media-pick" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Medios</button>
                                </div>
                                <input id="note-media-ids" type="hidden" name="media_ids" value="">
                                <p id="note-media-selected" class="mt-2 label-mono text-[9px] text-secondary">Sin medios seleccionados.</p>
                                <p id="note-media-selected-list" class="mt-1 label-mono text-[9px] text-secondary"></p>
                            </div>
                        </div>
                    </details>
                </div>

                <div id="note-sticky-surface" class="core-pines-modal__field core-pines-modal__editor-field md:col-span-2">
                    <div class="flex crm-mobile-row items-center justify-between gap-2">
                        <label for="note-content-editor">Contenido</label>
                    </div>
                    <div id="note-content-editor" class="core-pines-modal__editor"></div>
                    <input type="hidden" id="note-content" name="content" value="">
                    <input type="hidden" id="note-content-json" name="content_json" value="">
                    <textarea id="note-content-fallback" rows="7" class="core-pines-modal__input hidden <?php echo ui_field_classes('textarea'); ?>" placeholder="Escribe la nota..."></textarea>
                </div>
                </div>

                <footer class="core-pines-modal__footer">
                    <button type="button" id="note-modal-cancel" class="core-pines-modal__secondary-action crm-mobile-fill <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" id="note-submit-button" class="core-pines-modal__primary-action crm-mobile-fill <?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                </footer>
            </form>
        </section>
    </div>
</div>

<div id="note-preview-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="note-preview-title" tabindex="-1" data-core-pines-modal-dialog="1" data-modal-panel="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div class="min-w-0">
                    <p class="core-pines-modal__eyebrow">Notas · Vista previa</p>
                    <h3 id="note-preview-title" class="core-pines-modal__title text-balance">Vista previa nota</h3>
                    <p class="core-pines-modal__description text-pretty">Contenido, adjuntos y conversación vinculada.</p>
                </div>
                <button type="button" id="note-preview-close" data-core-pines-modal-close="1" aria-label="Cerrar vista previa de nota" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </header>
            <div class="core-pines-modal__body grid-cols-1 min-w-0 overflow-y-auto overscroll-contain">
                <div class="flex items-center gap-2 flex-wrap">
                    <span id="note-preview-origin" class="px-2 py-0.5 rounded-md label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Notas</span>
                    <span id="note-preview-created" class="label-mono text-[9px] text-secondary"></span>
                </div>
                <div id="note-preview-assignees" class="label-mono text-[10px] text-secondary"></div>
                <div id="note-preview-content" class="whitespace-pre-wrap break-words [overflow-wrap:anywhere] text-sm text-primary max-h-[280px] overflow-y-auto overflow-x-hidden pr-2"></div>
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">Adjuntos</p>
                    <div id="note-preview-media" class="grid grid-cols-2 md:grid-cols-4 gap-2"></div>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <p class="label-mono text-[10px] text-secondary">Chat del grupo</p>
                        <button type="button" id="note-preview-open-edit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Ver completa / editar</button>
                    </div>
                    <div id="note-thread-list" class="max-h-[180px] overflow-y-auto space-y-2 border border-secondary/10 rounded-md p-3 bg-neutral/20"></div>
                    <form id="note-thread-form" class="mt-2 grid grid-cols-1 sm:grid-cols-[1fr_auto] gap-2">
                        <textarea id="note-thread-message" rows="2" maxlength="1200" placeholder="Escribe un mensaje..." class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                        <button type="submit" id="note-thread-send" class="<?php echo ui_button_classes('primary', 'sm'); ?> crm-mobile-fill">Enviar</button>
                    </form>
                </div>
            </div>
        </section>
    </div>
</div>

<?php include __DIR__ . '/partials/media_picker_modal.php'; ?>

<script>
(() => {
    const focusNoteId = <?php echo (int) $focusNoteId; ?>;
    if (focusNoteId > 0) {
        window.requestAnimationFrame(() => {
            const anchor = document.querySelector(`#note-anchor-${focusNoteId}[data-note-anchor-id="${focusNoteId}"]`);
            if (anchor instanceof HTMLElement) {
                anchor.scrollIntoView({ behavior: 'auto', block: 'center' });
            }
        });
    }
})();

(() => {
    const mainContentRoot = document.getElementById('main-content');
    const modal = (mainContentRoot instanceof HTMLElement ? mainContentRoot.querySelector('#note-modal') : null)
        || document.getElementById('note-modal');
    const form = modal instanceof HTMLElement ? modal.querySelector('#note-modal-form') : null;
    const categoryModal = (mainContentRoot instanceof HTMLElement ? mainContentRoot.querySelector('#note-category-modal') : null)
        || document.getElementById('note-category-modal');
    if (!modal || !form) return;
    const ensureSingleton = (id, keepNode) => {
        const nodes = Array.from(document.querySelectorAll(`#${id}`));
        nodes.forEach((node) => {
            if (node !== keepNode) {
                node.remove();
            }
        });
    };
    ensureSingleton('note-modal', modal);
    const previewModalRoot = (mainContentRoot instanceof HTMLElement ? mainContentRoot.querySelector('#note-preview-modal') : null)
        || document.getElementById('note-preview-modal');
    if (previewModalRoot) {
        ensureSingleton('note-preview-modal', previewModalRoot);
    }
    if (categoryModal) {
        ensureSingleton('note-category-modal', categoryModal);
    }
    if (categoryModal && categoryModal.parentElement !== document.body) {
        document.body.appendChild(categoryModal);
    }

    const fields = {
        itemType: form.querySelector('[name="item_type"]'),
        itemId: form.querySelector('[name="item_id"]'),
        title: form.querySelector('[name="title"]'),
        category: form.querySelector('[name="category"]'),
        content: form.querySelector('[name="content"]'),
        contentJson: form.querySelector('[name="content_json"]'),
        clientId: form.querySelector('[name="client_id"]'),
        prospectId: form.querySelector('[name="prospect_id"]'),
        taskId: form.querySelector('[name="task_id"]'),
        mediaId: form.querySelector('[name="media_id"]'),
        mediaIds: form.querySelector('[name="media_ids"]'),
        assigneeIds: form.querySelector('[name="assignee_ids[]"]')
    };
    const getSelectValue = (field) => {
        if (window.CoreSelect && typeof window.CoreSelect.getValue === 'function') {
            return window.CoreSelect.getValue(field);
        }
        return field?.value ?? '';
    };
    const setSelectValue = (field, value) => {
        if (!field) return;
        if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
            window.CoreSelect.setValue(field, value);
            return;
        }
        field.value = value == null ? '' : String(value);
    };
    const editorHolder = document.getElementById('note-content-editor');
    const fallbackTextarea = document.getElementById('note-content-fallback');
    const assigneeSearch = document.getElementById('note-assignee-search');
    const clientSearch = document.getElementById('note-client-search');
    const prospectSearch = document.getElementById('note-prospect-search');
    const taskSearch = document.getElementById('note-task-search');
    const categoryColorInput = document.getElementById('note-category-color');
    let assigneeTagify = null;
    let clientTagify = null;
    let prospectTagify = null;
    let taskTagify = null;
    let noteEditorInstance = null;
    let editorRenderSeq = 0;
    const modalTitle = document.getElementById('note-modal-title');
    const coreOnly = document.getElementById('note-core-only');
    const submitButton = document.getElementById('note-submit-button');
    const mediaPickBtn = document.getElementById('note-media-pick');
    const mediaClearBtn = document.getElementById('note-media-clear');
    const mediaSelectedLabel = document.getElementById('note-media-selected');
    const mediaSelectedList = document.getElementById('note-media-selected-list');
    const advancedToggleButton = document.getElementById('notes-advanced-toggle');
    const bulkPanel = document.getElementById('notes-bulk-panel');
    const bulkCols = document.querySelectorAll('.notes-advanced-col');
    const bulkCheckboxes = Array.from(document.querySelectorAll('.notes-bulk-checkbox'));
    const bulkSelectAll = document.getElementById('notes-bulk-select-all');
    const bulkSelectedCount = document.getElementById('notes-bulk-selected-count');
    const bulkIdsCategory = document.getElementById('notes-bulk-ids-category');
    const bulkIdsDelete = document.getElementById('notes-bulk-ids-delete');
    const gridFilterBtn = document.getElementById('notes-grid-filter');
    const gridSortSelect = document.getElementById('notes-grid-sort');
    const gridColumnsBtn = document.getElementById('notes-grid-columns');
    const gridColumnsPanel = document.getElementById('notes-columns-panel');
    const gridBody = document.getElementById('notes-grid-body');
    const gridColToggles = Array.from(document.querySelectorAll('#notes-columns-panel [data-col-toggle]'));
    const filtersGrid = document.getElementById('notes-filters-grid');
    const gridViewSettingKey = 'notes_grid_view_v1';
    const stickyLayoutSettingKey = 'ui_layout_notes_sticky_v1';
    const notesMode = <?php echo json_encode($mode, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const notesViewModeStorageKey = 'crm.notas.view_mode.v1';
    let savedNotesViewMode = '';
    try {
        savedNotesViewMode = String(window.localStorage.getItem(notesViewModeStorageKey) || '').trim();
    } catch (_) {
        savedNotesViewMode = '';
    }
    if (!['lista', 'cuadricula'].includes(savedNotesViewMode)) {
        savedNotesViewMode = '';
    }
    document.querySelectorAll('[data-notes-view-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            const selectedMode = String(button.getAttribute('data-notes-view-mode') || '').trim();
            if (!['lista', 'cuadricula'].includes(selectedMode)) return;
            try {
                window.localStorage.setItem(notesViewModeStorageKey, selectedMode);
            } catch (_) {
            }
            document.cookie = `crm_notas_view_mode=${encodeURIComponent(selectedMode)}; path=/; max-age=31536000; SameSite=Lax`;
        });
    });
    const canEditNotesLayout = <?php echo $canEditNotesLayout ? 'true' : 'false'; ?>;
    const stickyLayoutSeed = <?php echo json_encode($notesStickyLayout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?> || {};
    let gridPrefSaveTimer = null;
    const updateUrl = <?php echo json_encode($updateUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const createUrl = <?php echo json_encode($createUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const deleteUrl = <?php echo json_encode($deleteUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const notesReloadUrl = <?php echo json_encode('router.php?' . $filtersQuery, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const noteThreadMessagesUrl = <?php echo json_encode($noteThreadMessagesUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const noteThreadPostUrl = <?php echo json_encode($noteThreadPostUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const mediaPreviewMap = <?php echo json_encode($mediaPreviewMap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const defaultClientId = <?php echo (int) $clientFilter; ?>;
    const defaultProspectId = <?php echo (int) $prospectFilter; ?>;
    const defaultAssigneeId = <?php echo (int) $assigneeFilter; ?>;
    const autoOpenCreate = <?php echo $openCreateParam ? 'true' : 'false'; ?>;
    const parseMediaIds = (raw) => String(raw || '')
        .split(',')
        .map((v) => parseInt(v.trim(), 10))
        .filter((v) => Number.isInteger(v) && v > 0);
    const sanitizeHtml = (unsafeHtml) => {
        const template = document.createElement('template');
        template.innerHTML = String(unsafeHtml || '');
        template.content.querySelectorAll('script,iframe,object,embed,link,style').forEach((el) => el.remove());
        template.content.querySelectorAll('*').forEach((el) => {
            Array.from(el.attributes).forEach((attr) => {
                const n = attr.name.toLowerCase();
                const v = String(attr.value || '').toLowerCase();
                if (n.startsWith('on') || v.includes('javascript:')) {
                    el.removeAttribute(attr.name);
                }
            });
        });
        return template.innerHTML;
    };

    let noteSelectedMediaMeta = null;
    const updateNoteMediaLabel = () => {
        if (!mediaSelectedLabel || !fields.mediaId) return;
        const mediaId = Math.max(0, parseInt(String(fields.mediaId.value || '0'), 10) || 0);
        const ids = parseMediaIds(fields.mediaIds?.value || '');
        if (mediaId <= 0) {
            mediaSelectedLabel.textContent = 'Sin medios seleccionados.';
        } else {
            const mediaName = String(noteSelectedMediaMeta?.original_name || noteSelectedMediaMeta?.name || '').trim();
            mediaSelectedLabel.textContent = mediaName !== '' ? `Medio seleccionado: ${mediaName}` : 'Medio seleccionado.';
        }
        if (mediaSelectedList) {
            mediaSelectedList.textContent = ids.length > 0 ? `Adjuntos vinculados: ${ids.length}` : '';
        }
    };

    const clearGlobalBackdrops = () => {
        const mediaPicker = document.getElementById('core-media-picker-modal');
        if (mediaPicker instanceof HTMLElement) {
            if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
                window.CorePines.closeModal(mediaPicker);
            } else {
                mediaPicker.hidden = true;
                mediaPicker.classList.remove('is-open');
                mediaPicker.setAttribute('aria-hidden', 'true');
            }
        }
        document.getElementById('launchpad-overlay')?.classList.add('hidden');
        document.getElementById('spotlight-modal')?.classList.add('hidden');
    };
    const syncOverlayBodyState = () => {
        const ids = [
            'note-modal',
            'note-category-modal',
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
    const closeModal = () => {
        clearGlobalBackdrops();
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal(modal);
        } else {
            modal.hidden = true;
            modal.classList.add('hidden');
        }
        syncOverlayBodyState();
    };
    const openModal = () => {
        clearGlobalBackdrops();
        categoryModal?.classList.add('hidden');
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal(modal, { initialFocus: '#note-title' });
        } else {
            modal.hidden = false;
            modal.classList.remove('hidden');
        }
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(modal));
        }
        syncOverlayBodyState();
    };
    const closeCategoryModal = () => {
        categoryModal?.classList.add('hidden');
        syncOverlayBodyState();
    };
    const openCategoryModal = () => {
        clearGlobalBackdrops();
        closeModal();
        categoryModal?.classList.remove('hidden');
        syncOverlayBodyState();
    };
    let advancedMode = false;
    let currentContextRoot = null;
    const showToast = (message, tone) => {
        if (window.NexToast && typeof window.NexToast.show === 'function') {
            window.NexToast.show({ message: String(message || ''), tone: tone || 'info' });
        }
    };
    const reloadNotesView = () => {
        const target = document.getElementById('main-content');
        if (window.htmx && target) {
            window.htmx.ajax('GET', notesReloadUrl, { target: '#main-content', swap: 'innerHTML' });
            return;
        }
        if (typeof window.crmReloadMainContent === 'function') {
            window.crmReloadMainContent(notesReloadUrl, 'admin.php?view=notas');
            return;
        }
        window.location.reload();
    };
    const resolveContextButtons = (root) => {
        if (!(root instanceof HTMLElement)) return { viewButton: null, editButton: null };
        const viewButton = root.querySelector('[data-note-action="view"]');
        const editButton = root.querySelector('[data-note-action="edit"]');
        return {
            viewButton: viewButton instanceof HTMLElement ? viewButton : null,
            editButton: editButton instanceof HTMLElement ? editButton : null
        };
    };
    const handleNotesContextAction = async (root, action) => {
        if (!(root instanceof HTMLElement)) return;
        const { viewButton, editButton } = resolveContextButtons(root);
        try {
            if (action === 'view' && viewButton instanceof HTMLElement) {
                viewButton.click();
                return;
            }
            if (action === 'edit' && editButton instanceof HTMLElement) {
                editButton.click();
                return;
            }
            if (action === 'clone') {
                await contextCloneNote(root);
                showToast('Nota clonada.', 'success');
                reloadNotesView();
                return;
            }
            if (action === 'delete') {
                if (!window.confirm('¿Eliminar esta nota?')) return;
                await contextDeleteNote(root);
                showToast('Nota eliminada.', 'success');
                reloadNotesView();
            }
        } catch (_) {
            showToast('No se pudo completar la acción.', 'error');
        }
    };
    const openNotesContextMenu = (root, x, y) => {
        if (!(root instanceof HTMLElement) || !window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        currentContextRoot = root;
        const { viewButton, editButton } = resolveContextButtons(root);
        const deletable = String(root.getAttribute('data-note-deletable') || '0') === '1';
        window.CorePines.openContextMenu({
            x,
            y,
            items: [
                { label: 'Ver', disabled: !(viewButton instanceof HTMLElement), onClick: () => handleNotesContextAction(root, 'view') },
                { label: 'Editar', disabled: !(editButton instanceof HTMLElement), onClick: () => handleNotesContextAction(root, 'edit') },
                { label: 'Clonar', onClick: () => handleNotesContextAction(root, 'clone') },
                { label: 'Borrar', disabled: !deletable, danger: true, onClick: () => handleNotesContextAction(root, 'delete') },
            ],
        });
    };
    const contextCloneNote = async (root) => {
        const { editButton } = resolveContextButtons(root);
        if (!(editButton instanceof HTMLElement)) return;
        const sourceTitle = String(editButton.dataset.title || '').trim();
        const cloneTitle = sourceTitle !== '' ? `${sourceTitle} (copia)` : 'Nota (copia)';
        const body = new URLSearchParams();
        body.set('item_type', 'core');
        body.set('title', cloneTitle);
        body.set('category', String(editButton.dataset.category || 'General'));
        body.set('content', String(editButton.dataset.content || ''));
        body.set('content_json', String(editButton.dataset.contentJson || ''));
        body.set('client_id', String(editButton.dataset.clientId || '0'));
        body.set('prospect_id', String(editButton.dataset.prospectId || '0'));
        body.set('task_id', String(editButton.dataset.taskId || '0'));
        body.set('media_id', String(editButton.dataset.mediaId || '0'));
        body.set('media_ids', String(editButton.dataset.mediaIds || ''));
        const assignees = String(editButton.dataset.assigneeIds || '').split(',').map((v) => v.trim()).filter((v) => v !== '');
        assignees.forEach((id) => body.append('assignee_ids[]', id));
        const response = await fetch(createUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin'
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
    };
    const contextDeleteNote = async (root) => {
        const noteId = parseInt(String(root?.getAttribute('data-note-id') || '0'), 10) || 0;
        if (noteId <= 0) return;
        const body = new URLSearchParams();
        body.set('id', String(noteId));
        const response = await fetch(deleteUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin'
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
    };

    const syncBulkSelection = () => {
        const selectedIds = bulkCheckboxes.filter((checkbox) => checkbox.checked).map((checkbox) => String(checkbox.value));
        const csv = selectedIds.join(',');
        if (bulkIdsCategory) bulkIdsCategory.value = csv;
        if (bulkIdsDelete) bulkIdsDelete.value = csv;
        if (bulkSelectedCount) bulkSelectedCount.textContent = String(selectedIds.length);
        if (bulkSelectAll) {
            bulkSelectAll.checked = bulkCheckboxes.length > 0 && selectedIds.length === bulkCheckboxes.length;
        }
    };

    const setAdvancedMode = (enabled) => {
        advancedMode = enabled;
        bulkCols.forEach((col) => col.classList.toggle('hidden', !enabled));
        if (bulkPanel) bulkPanel.classList.toggle('hidden', !enabled);
        if (filtersGrid) filtersGrid.classList.toggle('hidden', !enabled);
        if (!enabled) {
            gridColumnsPanel?.classList.add('hidden');
        }
        if (advancedToggleButton) {
            // El estado es el atributo; la piel la pone `.ui-selectable--toggle`.
            advancedToggleButton.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            advancedToggleButton.textContent = enabled ? 'Ocultar avanzado' : 'Mostrar avanzado';
        }
        if (!enabled) {
            bulkCheckboxes.forEach((checkbox) => {
                checkbox.checked = false;
            });
            if (bulkSelectAll) bulkSelectAll.checked = false;
        }
        syncBulkSelection();
    };

    const clearMulti = (selectEl) => {
        if (!selectEl) return;
        Array.from(selectEl.options).forEach((option) => {
            option.selected = false;
        });
    };
    const syncSelectToTagify = (selectEl, tagifyInstance, singleMode) => {
        if (!selectEl || !tagifyInstance) return;
        const selected = Array.from(selectEl.options)
            .filter((o) => o.selected && String(o.value || '').trim() !== '' && String(o.value) !== '0')
            .map((o) => ({ value: String(o.text || o.value || '').trim(), id: String(o.value) }));
        tagifyInstance.removeAllTags();
        if (selected.length > 0) {
            tagifyInstance.addTags(singleMode ? [selected[0]] : selected);
        }
    };
    const syncTagifyToSelect = (tagifyInstance, selectEl, singleMode) => {
        if (!tagifyInstance || !selectEl) return;
        const values = (tagifyInstance.value || [])
            .map((t) => String((t && t.id) || '').trim())
            .filter((v) => v !== '');
        Array.from(selectEl.options).forEach((option) => {
            option.selected = values.includes(String(option.value));
        });
        if (singleMode && values.length === 0) {
            const emptyOption = selectEl.querySelector('option[value="0"]');
            if (emptyOption) emptyOption.selected = true;
        }
    };
    const initEnhancedSelectors = () => {
        if (!window.CoreTagify) return;
        if (assigneeSearch && fields.assigneeIds && !assigneeTagify) {
            const whitelist = Array.from(fields.assigneeIds.options || [])
                .map((o) => ({ value: String(o.text || '').trim(), id: String(o.value || '').trim() }))
                .filter((x) => x.id !== '');
            assigneeTagify = window.CoreTagify.initInput(assigneeSearch, { maxTags: 30, whitelist: whitelist });
            assigneeTagify.settings.enforceWhitelist = true;
            assigneeTagify.settings.dropdown.enabled = 0;
            assigneeTagify.on('change', () => syncTagifyToSelect(assigneeTagify, fields.assigneeIds, false));
        }
        if (clientSearch && fields.clientId && !clientTagify) {
            const whitelist = Array.from(fields.clientId.options || [])
                .filter((o) => String(o.value) !== '0')
                .map((o) => ({ value: String(o.text || '').trim(), id: String(o.value || '').trim() }));
            clientTagify = window.CoreTagify.initInput(clientSearch, { maxTags: 1, whitelist: whitelist });
            clientTagify.settings.enforceWhitelist = true;
            clientTagify.settings.dropdown.enabled = 0;
            clientTagify.on('change', () => syncTagifyToSelect(clientTagify, fields.clientId, true));
        }
        if (prospectSearch && fields.prospectId && !prospectTagify) {
            const whitelist = Array.from(fields.prospectId.options || [])
                .filter((o) => String(o.value) !== '0')
                .map((o) => ({ value: String(o.text || '').trim(), id: String(o.value || '').trim() }));
            prospectTagify = window.CoreTagify.initInput(prospectSearch, { maxTags: 1, whitelist: whitelist });
            prospectTagify.settings.enforceWhitelist = true;
            prospectTagify.settings.dropdown.enabled = 0;
            prospectTagify.on('change', () => syncTagifyToSelect(prospectTagify, fields.prospectId, true));
        }
        if (taskSearch && fields.taskId && !taskTagify) {
            const whitelist = Array.from(fields.taskId.options || [])
                .filter((o) => String(o.value) !== '0')
                .map((o) => ({ value: String(o.text || '').trim(), id: String(o.value || '').trim() }));
            taskTagify = window.CoreTagify.initInput(taskSearch, { maxTags: 1, whitelist: whitelist });
            taskTagify.settings.enforceWhitelist = true;
            taskTagify.settings.dropdown.enabled = 0;
            taskTagify.on('change', () => syncTagifyToSelect(taskTagify, fields.taskId, true));
        }
        syncSelectToTagify(fields.assigneeIds, assigneeTagify, false);
        syncSelectToTagify(fields.clientId, clientTagify, true);
        syncSelectToTagify(fields.prospectId, prospectTagify, true);
        syncSelectToTagify(fields.taskId, taskTagify, true);
    };

    const applyStickyLook = () => {
        if (categoryColorInput) {
            categoryColorInput.value = String(getSelectValue(fields.category) || '');
        }
    };

    const renderEditor = async (plainText, jsonText) => {
        if (!editorHolder || !window.CoreRichEditor) return;
        const seq = ++editorRenderSeq;
        editorHolder.innerHTML = '';
        noteEditorInstance = null;
        editorHolder.classList.remove('hidden');
        editorHolder.style.display = '';
        if (fallbackTextarea) {
            fallbackTextarea.classList.add('hidden');
            fallbackTextarea.style.display = 'none';
        }
        
        let processedHtml = plainText || '';
        if (processedHtml && !processedHtml.includes('<p') && !processedHtml.includes('<h1') && !processedHtml.includes('<ul')) {
             processedHtml = processedHtml.split('\n').filter(l => l.trim() !== '').map(l => `<p>${l}</p>`).join('');
        }

        try {
            const instance = await window.CoreRichEditor.createEditor({
                holder: editorHolder,
                initialHtml: processedHtml,
                initialJson: jsonText || '',
                onChange: () => {
                    if (!noteEditorInstance || !window.CoreRichEditor) return;
                    window.CoreRichEditor.syncHidden(noteEditorInstance, fields.content, fields.contentJson).catch(() => {});
                }
            });
            if (seq !== editorRenderSeq) return;
            noteEditorInstance = instance;
            await window.CoreRichEditor.syncHidden(noteEditorInstance, fields.content, fields.contentJson);
            editorHolder.classList.remove('hidden');
            editorHolder.style.display = '';
            if (fallbackTextarea) {
                fallbackTextarea.classList.add('hidden');
                fallbackTextarea.style.display = 'none';
            }
        } catch (err) {
            if (seq !== editorRenderSeq) return;
            editorHolder.innerHTML = '';
            editorHolder.classList.add('hidden');
            editorHolder.style.display = 'none';
            if (fallbackTextarea) {
                fallbackTextarea.classList.remove('hidden');
                fallbackTextarea.style.display = '';
                fallbackTextarea.value = String(plainText || '').trim();
                fields.content.value = fallbackTextarea.value;
                if (fields.contentJson) fields.contentJson.value = '';
            }
        }
    };

    const setMultiValues = (selectEl, csv) => {
        clearMulti(selectEl);
        const values = String(csv || '').split(',').map((item) => item.trim()).filter((item) => item !== '');
        if (values.length === 0) return;
        const set = new Set(values);
        Array.from(selectEl.options).forEach((option) => {
            option.selected = set.has(String(option.value));
        });
    };

    const resetForm = async () => {
        fields.itemType.value = 'core';
        fields.itemId.value = '';
        fields.title.value = '';
        setSelectValue(fields.category, '');
        fields.content.value = '';
        if (fields.contentJson) fields.contentJson.value = '';
        fields.clientId.value = defaultClientId > 0 ? String(defaultClientId) : '0';
        fields.prospectId.value = defaultProspectId > 0 ? String(defaultProspectId) : '0';
        fields.taskId.value = '';
        fields.mediaId.value = '';
        fields.mediaIds.value = '';
        clearMulti(fields.assigneeIds);
        if (defaultAssigneeId > 0 && fields.assigneeIds) {
            const option = fields.assigneeIds.querySelector(`option[value="${String(defaultAssigneeId)}"]`);
            if (option) {
                option.selected = true;
            }
        }
        coreOnly.classList.remove('hidden');
        submitButton.classList.remove('hidden');
        updateNoteMediaLabel();
        applyStickyLook();
        initEnhancedSelectors();
        await renderEditor('', '');
    };

    const openCreate = async () => {
        await resetForm();
        modalTitle.textContent = 'Nueva nota';
        form.setAttribute('hx-post', createUrl);
        openModal();
    };

    const openEdit = async (button) => {
        await resetForm();
        const editable = button.dataset.editable === '1';
        fields.itemType.value = button.dataset.itemType || 'core';
        fields.itemId.value = button.dataset.itemId || '';
        fields.title.value = button.dataset.title || '';
        setSelectValue(fields.category, button.dataset.category || 'General');
        fields.content.value = button.dataset.content || '';
        if (fields.contentJson) fields.contentJson.value = button.dataset.contentJson || '';
        fields.clientId.value = button.dataset.clientId || '0';
        fields.prospectId.value = button.dataset.prospectId || '0';
        fields.taskId.value = button.dataset.taskId || '';
        fields.mediaId.value = button.dataset.mediaId || '';
        fields.mediaIds.value = button.dataset.mediaIds || '';
        setMultiValues(fields.assigneeIds, button.dataset.assigneeIds || '');
        initEnhancedSelectors();
        syncSelectToTagify(fields.assigneeIds, assigneeTagify, false);
        syncSelectToTagify(fields.clientId, clientTagify, true);
        syncSelectToTagify(fields.prospectId, prospectTagify, true);
        syncSelectToTagify(fields.taskId, taskTagify, true);
        await renderEditor(fields.content.value, fields.contentJson ? fields.contentJson.value : '');
        modalTitle.textContent = 'Editar nota';

        if (fields.itemType.value !== 'core') {
            coreOnly.classList.add('hidden');
        } else {
            coreOnly.classList.remove('hidden');
        }

        if (!editable) {
            submitButton.classList.add('hidden');
        } else {
            submitButton.classList.remove('hidden');
        }

        const curId = parseInt(fields.itemId?.value || '0', 10);
        if (curId > 0) {
            form.setAttribute('hx-post', updateUrl);
        } else {
            form.setAttribute('hx-post', createUrl);
        }

        updateNoteMediaLabel();
        applyStickyLook();
        openModal();
    };
    form.addEventListener('change', (event) => {
        if (event.target?.id === 'note-category') applyStickyLook();
    });
    categoryColorInput?.addEventListener('input', () => {
        if (!fields.category) return;
        const value = String(categoryColorInput.value || '').trim();
        if (/^#[0-9a-fA-F]{6}$/.test(value)) {
            setSelectValue(fields.category, value);
            applyStickyLook();
        }
    });

    form.addEventListener('htmx:configRequest', (evt) => {
        if (fields.itemType.value === 'core') {
            evt.detail.parameters.category = String(getSelectValue(fields.category) || '');
        }
        const curId = parseInt(fields.itemId?.value || '0', 10);
        if (curId > 0) {
            evt.detail.path = updateUrl;
        } else {
            evt.detail.path = createUrl;
        }
    });

    document.getElementById('note-modal-cancel')?.addEventListener('click', closeModal);
    document.querySelectorAll('[data-note-category-manage-open]').forEach((button) => {
        button.addEventListener('click', openCategoryModal);
    });
    document.querySelectorAll('[data-note-category-manage-close]').forEach((button) => {
        button.addEventListener('click', closeCategoryModal);
    });
    if (<?php echo $noteCategoryModalOpen ? 'true' : 'false'; ?>) {
        openCategoryModal();
    }

    document.querySelectorAll('[data-note-action="edit"]').forEach((button) => {
        button.addEventListener('click', () => { void openEdit(button); });
    });
    document.querySelectorAll('[data-note-action="create"]').forEach((button) => {
        button.addEventListener('click', () => { void openCreate(); });
    });
    fields.mediaId?.addEventListener('input', updateNoteMediaLabel);
    fields.mediaId?.addEventListener('change', updateNoteMediaLabel);
    mediaPickBtn?.addEventListener('click', () => {
        document.body.classList.add('crm-overlay-active');
        const clientId = Math.max(0, parseInt(String(fields.clientId?.value || '0'), 10) || 0);
        const prospectId = Math.max(0, parseInt(String(fields.prospectId?.value || '0'), 10) || 0);
        const taskId = Math.max(0, parseInt(String(fields.taskId?.value || '0'), 10) || 0);
        let entityType = '';
        let entityId = 0;
        if (taskId > 0) {
            entityType = 'task';
            entityId = taskId;
        } else if (clientId > 0) {
            entityType = 'client';
            entityId = clientId;
        } else if (prospectId > 0) {
            entityType = 'prospect';
            entityId = prospectId;
        }
        window.dispatchEvent(new CustomEvent('core:media-picker:open', {
            detail: {
                targetInputId: 'note-media-id',
                targetLabel: 'Nota',
                entityType,
                entityId,
                selectedId: Math.max(0, parseInt(String(fields.mediaId?.value || '0'), 10) || 0),
            },
        }));
    });
    window.addEventListener('core:media-picker:selected', (event) => {
        const targetInputId = String(event?.detail?.targetInputId || '');
        if (targetInputId !== 'note-media-id') return;
        noteSelectedMediaMeta = event?.detail?.mediaMeta || null;
        const mediaId = Math.max(0, parseInt(String(event?.detail?.mediaId || '0'), 10) || 0);
        if (mediaId <= 0) return;
        const currentIds = parseMediaIds(fields.mediaIds?.value || '');
        if (!currentIds.includes(mediaId)) currentIds.push(mediaId);
        if (fields.mediaIds) fields.mediaIds.value = currentIds.join(',');
        updateNoteMediaLabel();
    });
    mediaClearBtn?.addEventListener('click', () => {
        if (!fields.mediaId) return;
        fields.mediaId.value = '';
        if (fields.mediaIds) fields.mediaIds.value = '';
        noteSelectedMediaMeta = null;
        updateNoteMediaLabel();
    });
    document.querySelectorAll('[data-note-context="1"]').forEach((root) => {
        root.addEventListener('contextmenu', (event) => {
            event.preventDefault();
            event.stopPropagation();
            openNotesContextMenu(root, event.clientX, event.clientY);
        });
    });
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
    initEnhancedSelectors();

    form.addEventListener('click', (event) => {
        const btn = event.target instanceof HTMLElement ? event.target.closest('button') : null;
        if (!(btn instanceof HTMLButtonElement)) return;
        if (editorHolder && editorHolder.contains(btn) && !btn.hasAttribute('type')) {
            btn.setAttribute('type', 'button');
        }
    }, true);
    form.addEventListener('submit', (event) => {
        const submitter = event.submitter;
        if (submitter instanceof HTMLElement && editorHolder && editorHolder.contains(submitter)) {
            event.preventDefault();
            return;
        }
        if (!noteEditorInstance || !window.CoreRichEditor) return;
        window.CoreRichEditor.syncHidden(noteEditorInstance, fields.content, fields.contentJson).catch(() => {});
    });
    fallbackTextarea?.addEventListener('input', () => {
        fields.content.value = String(fallbackTextarea.value || '').trim();
        if (fields.contentJson) fields.contentJson.value = '';
    });

    
    applyStickyLook();
    if (autoOpenCreate) {
        void openCreate();
    }
    const isNoteModalOpen = () => modal instanceof HTMLElement
        && !modal.hidden
        && !modal.classList.contains('hidden');
    const pendingQuickCreate = window.__crmQuickCreateIntent || null;
    if (pendingQuickCreate && String(pendingQuickCreate.entity || '').trim().toLowerCase() === 'nota') {
        window.__crmQuickCreateIntent = null;
        if (!isNoteModalOpen()) {
            void openCreate();
        }
    }
    window.addEventListener('crm:quick-create', (event) => {
        const entity = String(event?.detail?.entity || '').trim().toLowerCase();
        if (entity !== 'nota' && entity !== 'note') {
            return;
        }
        if (isNoteModalOpen()) {
            return;
        }
        void openCreate();
    });


    const previewModal = document.getElementById('note-preview-modal');
    const previewPanel = previewModal?.querySelector('[data-modal-panel="1"]') || null;
    const previewTitle = document.getElementById('note-preview-title');
    const previewOrigin = document.getElementById('note-preview-origin');
    const previewCreated = document.getElementById('note-preview-created');
    const previewAssignees = document.getElementById('note-preview-assignees');
    const previewContent = document.getElementById('note-preview-content');
    const previewMedia = document.getElementById('note-preview-media');
    const previewOpenEdit = document.getElementById('note-preview-open-edit');
    const noteThreadList = document.getElementById('note-thread-list');
    const noteThreadForm = document.getElementById('note-thread-form');
    const noteThreadMessage = document.getElementById('note-thread-message');
    let currentPreviewButton = null;
    const previewDefaultPanelClass = previewPanel ? previewPanel.className : '';
    const escapeHtml = (value) => String(value || '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const isHexColor = (value) => /^#[0-9a-fA-F]{6}$/.test(String(value || '').trim());
    const normalizeBlocksPayload = (raw) => {
        const input = String(raw || '').trim();
        if (input === '') return [];
        try {
            const parsed = JSON.parse(input);
            if (Array.isArray(parsed)) return parsed;
            if (parsed && Array.isArray(parsed.blocks)) return parsed.blocks;
        } catch (_) {}
        return [];
    };
    const renderEditorBlocksHtml = (rawJson) => {
        const blocks = normalizeBlocksPayload(rawJson);
        if (blocks.length === 0) return '';
        return blocks.map((block) => {
            const type = String(block?.type || '').toLowerCase();
            const data = block?.data || {};
            if (type === 'header') {
                const levelRaw = parseInt(String(data.level || '2'), 10);
                const level = Number.isFinite(levelRaw) ? Math.min(4, Math.max(1, levelRaw)) : 2;
                const size = level === 1 ? '1.5rem' : (level === 2 ? '1.25rem' : (level === 3 ? '1.125rem' : '1rem'));
                return `<h${level} class="font-display font-bold text-primary" style="font-size:${size};line-height:1.2;">${sanitizeHtml(String(data.text || ''))}</h${level}>`;
            }
            if (type === 'list') {
                const style = String(data.style || 'unordered');
                const items = Array.isArray(data.items) ? data.items : [];
                const tag = style === 'ordered' ? 'ol' : 'ul';
                const cls = style === 'ordered' ? 'list-decimal pl-5' : 'list-disc pl-5';
                return `<${tag} class="${cls} space-y-1">${items.map((item) => `<li>${sanitizeHtml(String(item || ''))}</li>`).join('')}</${tag}>`;
            }
            if (type === 'checklist') {
                const items = Array.isArray(data.items) ? data.items : [];
                return `<div class="space-y-1">${items.map((item) => {
                    const checked = !!item?.checked;
                    const text = sanitizeHtml(String(item?.text || ''));
                    return `<div class="flex items-start gap-2"><input type="checkbox" disabled ${checked ? 'checked' : ''} class="mt-1 <?php echo ui_field_classes('choice'); ?>"><span class="${checked ? 'line-through opacity-70' : ''}">${text}</span></div>`;
                }).join('')}</div>`;
            }
            if (type === 'quote') {
                const text = sanitizeHtml(String(data.text || ''));
                const caption = sanitizeHtml(String(data.caption || ''));
                return `<blockquote class="border-l-4 border-secondary/30 pl-3 italic">${text}${caption ? `<footer class="mt-1 not-italic text-xs text-secondary">${caption}</footer>` : ''}</blockquote>`;
            }
            const text = sanitizeHtml(String(data.text || ''));
            return `<p>${text}</p>`;
        }).join('');
    };
    const applyPreviewStickyLook = (categoryRaw) => {
        if (!previewPanel) return;
        previewPanel.className = previewDefaultPanelClass;
        previewPanel.style.background = '';
        previewPanel.style.borderColor = '';
        if (isHexColor(categoryRaw)) {
            previewPanel.style.background = 'linear-gradient(180deg, rgba(255,255,255,0.95), rgba(255,255,255,0.88)), ' + String(categoryRaw).trim();
            previewPanel.style.borderColor = String(categoryRaw).trim();
        }
    };

    const closePreview = () => {
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal('note-preview-modal');
            return;
        }
        if (previewModal instanceof HTMLElement) {
            previewModal.hidden = true;
            previewModal.setAttribute('aria-hidden', 'true');
        }
    };
    const renderThread = (messages) => {
        if (!noteThreadList) return;
        const rows = Array.isArray(messages) ? messages : [];
        if (rows.length === 0) {
            noteThreadList.innerHTML = '<p class="label-mono text-[10px] text-secondary">Sin mensajes todavía.</p>';
            return;
        }
        noteThreadList.innerHTML = rows.map((row) => {
            const name = String(row.user_name || 'Usuario');
            const message = String(row.message || '');
            const created = String(row.created_at || '');
            return `<article class="rounded-md border border-secondary/10 bg-surface p-2"><p class="label-mono text-[9px] text-secondary">${name} · ${created}</p><p class="text-sm text-primary whitespace-pre-wrap">${message.replace(/[&<>]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]))}</p></article>`;
        }).join('');
    };
    const loadThread = async (noteId, itemType) => {
        if (!noteThreadList) return;
        if (itemType !== 'core') {
            noteThreadList.innerHTML = '<p class="label-mono text-[10px] text-secondary">Chat disponible solo para notas principales.</p>';
            return;
        }
        const response = await fetch(`${noteThreadMessagesUrl}&note_id=${encodeURIComponent(String(noteId))}`, { credentials: 'same-origin' });
        const payload = await response.json();
        if (!payload || payload.ok !== true) {
            renderThread([]);
            return;
        }
        renderThread(payload.messages || []);
    };

    noteThreadForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!currentPreviewButton) return;
        const noteId = parseInt(String(currentPreviewButton.dataset.itemId || '0'), 10) || 0;
        const itemType = String(currentPreviewButton.dataset.itemType || 'core');
        if (itemType !== 'core' || noteId <= 0 || !noteThreadMessage) return;
        const message = noteThreadMessage.value.trim();
        if (message === '') return;
        const formData = new FormData();
        formData.append('note_id', String(noteId));
        formData.append('message', message);
        const response = await fetch(noteThreadPostUrl, { method: 'POST', credentials: 'same-origin', body: formData });
        const payload = await response.json();
        if (payload && payload.ok) {
            noteThreadMessage.value = '';
            await loadThread(noteId, itemType);
        }
    });
    previewOpenEdit?.addEventListener('click', () => {
        if (!currentPreviewButton) return;
        closePreview();
        const noteId = parseInt(String(currentPreviewButton.dataset.itemId || '0'), 10) || 0;
        const itemType = String(currentPreviewButton.dataset.itemType || 'core');
        const selector = `[data-note-action="edit"][data-item-id="${String(noteId)}"][data-item-type="${itemType}"]`;
        const editButton = document.querySelector(selector);
        if (editButton instanceof HTMLElement) {
            editButton.click();
            return;
        }
    });

    document.querySelectorAll('[data-note-action="view"]').forEach((button) => {
        button.addEventListener('click', async () => {
            currentPreviewButton = button;
            if (previewTitle) previewTitle.textContent = button.dataset.title || 'Vista previa nota';
            if (previewOrigin) previewOrigin.textContent = button.dataset.originLabel || 'Notas';
            if (previewCreated) previewCreated.textContent = button.dataset.createdAt || '';
            if (previewAssignees) {
                const assignees = String(button.dataset.assigneeNames || '').trim();
                previewAssignees.textContent = assignees !== '' ? `Asignados: ${assignees}` : 'Sin personas asignadas.';
            }
            applyPreviewStickyLook(button.dataset.categoryRaw || '');
            if (previewContent) {
                const renderedHtml = renderEditorBlocksHtml(button.dataset.contentJson || '');
                previewContent.innerHTML = renderedHtml !== '' ? renderedHtml : sanitizeHtml(button.dataset.content || '');
            }
            if (previewMedia) {
                const ids = parseMediaIds(button.dataset.mediaIds || '');
                previewMedia.innerHTML = ids.length === 0
                    ? '<p class="label-mono text-[10px] text-secondary">Sin adjuntos.</p>'
                    : ids.map((id) => {
                        const media = mediaPreviewMap[String(id)] || mediaPreviewMap[id] || null;
                        if (!media) return `<span class="label-mono text-[9px] text-secondary">#${id}</span>`;
                        const thumb = String(media.thumbnail || '');
                        const path = String(media.path || '');
                        const name = String(media.name || ('Archivo #' + id));
                        if (/^image\//i.test(String(media.mime || '')) && thumb !== '') {
                            return `<a href="${path}" target="_blank" class="block rounded border border-secondary/15 overflow-hidden"><img src="${thumb}" alt="${name}" class="w-full h-24 object-cover"></a>`;
                        }
                        return `<a href="${path}" target="_blank" class="block px-2 py-2 rounded border border-secondary/15 label-mono text-[9px] text-secondary truncate">#${id} ${name}</a>`;
                    }).join('');
            }
            if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                window.CorePines.openModal('note-preview-modal', { initialFocus: '#note-preview-close' });
            } else if (previewModal instanceof HTMLElement) {
                previewModal.hidden = false;
                previewModal.setAttribute('aria-hidden', 'false');
            }
            const noteId = parseInt(String(button.dataset.itemId || '0'), 10) || 0;
            const itemType = String(button.dataset.itemType || 'core');
            await loadThread(noteId, itemType);
        });
    });

    advancedToggleButton?.addEventListener('click', () => {
        setAdvancedMode(!advancedMode);
    });
    bulkSelectAll?.addEventListener('change', () => {
        const checked = !!bulkSelectAll.checked;
        bulkCheckboxes.forEach((checkbox) => {
            checkbox.checked = checked;
        });
        syncBulkSelection();
    });
    bulkCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', syncBulkSelection);
    });
    setAdvancedMode(false);

    const saveGridPrefs = () => {
        if (!window.fetch || !gridSortSelect) return;
        const payload = {
            sort: String(gridSortSelect.value || 'created_desc'),
            columns: {}
        };
        gridColToggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!key) return;
            payload.columns[key] = !!checkbox.checked;
        });
        fetch('actions/usuarios/save_setting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json; charset=UTF-8' },
            body: JSON.stringify({ key: gridViewSettingKey, value: JSON.stringify(payload) })
        }).catch(() => {});
    };
    const queueSaveGridPrefs = () => {
        if (gridPrefSaveTimer) window.clearTimeout(gridPrefSaveTimer);
        gridPrefSaveTimer = window.setTimeout(saveGridPrefs, 180);
    };
    const applyGridColumns = () => {
        gridColToggles.forEach((checkbox) => {
            const col = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!col) return;
            document.querySelectorAll(`[data-grid-col="${col}"]`).forEach((node) => {
                node.classList.toggle('hidden', !checkbox.checked);
            });
        });
    };
    const getDateValue = (value) => {
        const ts = Date.parse(String(value || ''));
        return Number.isNaN(ts) ? 0 : ts;
    };
    const applyGridSort = () => {
        if (!gridBody || !gridSortSelect) return;
        const rows = Array.from(gridBody.querySelectorAll('tr[data-sort-created]'));
        const mode = String(gridSortSelect.value || 'created_desc');
        rows.sort((a, b) => {
            if (mode === 'title_asc') {
                return String(a.dataset.sortTitle || '').localeCompare(String(b.dataset.sortTitle || ''));
            }
            if (mode === 'origin_asc') {
                const byOrigin = String(a.dataset.sortOrigin || '').localeCompare(String(b.dataset.sortOrigin || ''));
                if (byOrigin !== 0) return byOrigin;
                return String(a.dataset.sortTitle || '').localeCompare(String(b.dataset.sortTitle || ''));
            }
            if (mode === 'category_asc') {
                const byCategory = String(a.dataset.sortCategory || '').localeCompare(String(b.dataset.sortCategory || ''));
                if (byCategory !== 0) return byCategory;
                return String(a.dataset.sortTitle || '').localeCompare(String(b.dataset.sortTitle || ''));
            }
            return getDateValue(String(b.dataset.sortCreated || '')) - getDateValue(String(a.dataset.sortCreated || ''));
        });
        rows.forEach((row) => gridBody.appendChild(row));
    };
    gridColumnsBtn?.addEventListener('click', () => {
        gridColumnsPanel?.classList.toggle('hidden');
    });
    gridSortSelect?.addEventListener('change', () => {
        applyGridSort();
        queueSaveGridPrefs();
    });
    gridColToggles.forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            applyGridColumns();
            queueSaveGridPrefs();
        });
    });
    applyGridColumns();
    applyGridSort();
    if (gridFilterBtn && filtersGrid instanceof HTMLElement) {
        gridFilterBtn.setAttribute('aria-expanded', filtersGrid.classList.contains('hidden') ? 'false' : 'true');
    }
    document.querySelectorAll('[data-note-title-preview="1"]').forEach((titleButton) => {
        titleButton.addEventListener('click', () => {
            const row = titleButton.closest('[data-note-context="1"]');
            const viewButton = row?.querySelector('[data-note-action="view"]');
            if (viewButton instanceof HTMLElement) {
                viewButton.click();
            }
        });
    });
    const focusedNoteId = <?php echo (int) $focusNoteId; ?>;
    if (focusedNoteId > 0) {
        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(() => {
                const focusedViewButton = document.querySelector(
                    `[data-note-action="view"][data-item-id="${focusedNoteId}"][data-item-type="core"]`
                );
                if (focusedViewButton instanceof HTMLElement) {
                    focusedViewButton.click();
                }
            });
        });
    }

    const initStickyGrid = () => {
        if (notesMode !== 'cuadricula') return;
        const gridEl = document.getElementById('notes-sticky-grid');
        if (!gridEl || !window.GridStack) return;
        const grid = window.GridStack.init({
            float: true,
            margin: 12,
            cellHeight: 96,
            column: 12,
            oneColumnMode: true,
            disableResize: true,
            disableDrag: !canEditNotesLayout
        }, gridEl);
        const seedEntries = Object.entries(stickyLayoutSeed);
        if (seedEntries.length > 0) {
            const nodes = seedEntries.map(([id, node]) => ({
                id: String(id || ''),
                x: Number(node && node.x || 0),
                y: Number(node && node.y || 0),
                w: Math.max(2, Math.min(12, Number(node && node.w || 3))),
                h: Math.max(3, Math.min(14, Number(node && node.h || 4)))
            }));
            try {
                grid.batchUpdate();
                nodes.forEach((n) => {
                    const escId = (window.CSS && typeof window.CSS.escape === 'function')
                        ? window.CSS.escape(String(n.id))
                        : String(n.id).replace(/"/g, '\\"');
                    const selector = `.grid-stack-item[gs-id="${escId}"]`;
                    const el = gridEl.querySelector(selector);
                    if (el) grid.update(el, n);
                });
            } catch (_) {
            } finally {
                grid.batchUpdate(false);
            }
        }
        let saveTimer = null;
        const saveStickyLayout = () => {
            const nodes = grid.save(false) || [];
            const payload = {};
            nodes.forEach((n) => {
                const id = String(n.id || '').trim();
                if (!id) return;
                payload[id] = {
                    x: Number(n.x || 0),
                    y: Number(n.y || 0),
                    w: Math.max(2, Math.min(12, Number(n.w || 3))),
                    h: Math.max(3, Math.min(14, Number(n.h || 4)))
                };
            });
            fetch('actions/usuarios/save_setting.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json; charset=UTF-8' },
                body: JSON.stringify({ key: stickyLayoutSettingKey, value: JSON.stringify(payload) })
            })
            .then(async (rsp) => {
                if (!rsp.ok) {
                    const txt = await rsp.text().catch(() => '');
                    console.warn('No se pudo guardar layout sticky', rsp.status, txt);
                }
            })
            .catch((err) => {
                console.warn('No se pudo guardar layout sticky', err);
            });
        };
        grid.on('dragstop', () => {
            if (saveTimer) window.clearTimeout(saveTimer);
            saveTimer = window.setTimeout(saveStickyLayout, 180);
        });
        gridEl.addEventListener('dblclick', (ev) => {
            if (!canEditNotesLayout) return;
            const target = ev.target;
            if (!(target instanceof HTMLElement)) return;
            if (target.closest('.grid-stack-item')) return;
            if (target.closest('.ui-resizable-handle, .gs-resize-handle')) return;
            ev.preventDefault();
            void openCreate();
        });
        if (canEditNotesLayout) {
            document.body.classList.add('notes-layout-editable');
        } else {
            document.body.classList.remove('notes-layout-editable');
        }
    };
    if (notesMode === 'cuadricula' && window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
        window.CRMAssetLoader.load('gridstack').then(initStickyGrid).catch((error) => {
            console.warn('No se pudo cargar GridStack para Notas', error);
        });
    } else {
        initStickyGrid();
    }

    updateNoteMediaLabel();
})();
</script>
