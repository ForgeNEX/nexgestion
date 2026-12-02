<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/prospectos.php - Gestión de prospectos (leads)

/** @var PDO $pdo */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../src/Audit/entity_snapshots.php';
require_once __DIR__ . '/../src/Integration/GoogleAdsLeads.php';
require_once __DIR__ . '/../src/CustomFields/CustomFieldService.php';

use App\CustomFields\CustomFieldService;

$action_ok = null;
$action_error = null;
if (isset($prospect_action_result) && is_array($prospect_action_result)) {
    $action_ok = $prospect_action_result['ok'] ?? false;
    $action_error = $prospect_action_result['error'] ?? null;
}

$modo_param = strtolower(trim((string) ($_GET['modo'] ?? '')));
// MD4-200: Prospectos deja de tener una vista de dashboard dedicada. Su vista
// operativa es la lista, de modo que `modo=panel`, un `modo` vacío o cualquier
// valor desconocido son aliases compatibles que aterrizan aquí sin perder el
// resto de la URL (`search`, `f_type`, `f_status`, `f_created_from`,
// `f_created_to`, `f_converted_from`, `f_converted_to`, `f_label`, `f_links`,
// `page`, `per_page`, `cursor` y `cursor_dir` se siguen leyendo más abajo).
// Los modos operativos propios del área —`detalle`, `formulario`,
// `seguimiento`, `ads_google` y `ads_google_config`— conservan su rama.
$prospectOperationalModes = ['lista', 'formulario', 'detalle', 'seguimiento', 'ads_google', 'ads_google_config'];
$modo = in_array($modo_param, $prospectOperationalModes, true) ? $modo_param : 'lista';

$search = trim((string) ($_GET['search'] ?? ''));
$filter_type = strtolower(trim((string) ($_GET['f_type'] ?? '')));
$filter_type = in_array($filter_type, ['persona', 'autonomo', 'empresa'], true) ? $filter_type : '';
$filter_status = strtolower(trim((string) ($_GET['f_status'] ?? '')));
$filter_status = in_array($filter_status, ['nuevo', 'contactado', 'calificado', 'descartado', 'convertido', 'active'], true) ? $filter_status : '';
$filter_created_from = trim((string) ($_GET['f_created_from'] ?? ''));
$filter_created_to = trim((string) ($_GET['f_created_to'] ?? ''));
$filter_converted_from = trim((string) ($_GET['f_converted_from'] ?? ''));
$filter_converted_to = trim((string) ($_GET['f_converted_to'] ?? ''));
foreach (['filter_created_from', 'filter_created_to', 'filter_converted_from', 'filter_converted_to'] as $prospectDateFilterKey) {
    $prospectDateFilterValue = (string) ${$prospectDateFilterKey};
    if ($prospectDateFilterValue !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/', $prospectDateFilterValue)) {
        ${$prospectDateFilterKey} = '';
    }
}
$filter_label_id = max(0, (int) ($_GET['f_label'] ?? 0));
$filter_links = strtolower(trim((string) ($_GET['f_links'] ?? '')));
$filter_links = in_array($filter_links, ['with', 'without'], true) ? $filter_links : '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 50);
if (!in_array($perPage, [25, 50, 100, 200], true)) {
    $perPage = 50;
}
$cursor = trim((string) ($_GET['cursor'] ?? ''));
$cursor_dir = strtolower(trim((string) ($_GET['cursor_dir'] ?? 'next')));
if (!in_array($cursor_dir, ['next', 'prev'], true)) {
    $cursor_dir = 'next';
}
$cursor_mode = $cursor !== '';
$cursor_created_at = '';
$cursor_id = 0;
if ($cursor_mode) {
    $decoded_cursor = base64_decode(strtr($cursor, '-_', '+/'), true);
    if (!is_string($decoded_cursor) || strpos($decoded_cursor, '|') === false) {
        $cursor_mode = false;
    } else {
        [$cursor_created_at, $cursor_id_raw] = explode('|', $decoded_cursor, 2);
        $cursor_id = (int) $cursor_id_raw;
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $cursor_created_at) || $cursor_id <= 0) {
            $cursor_mode = false;
        }
    }
}
$offset = $cursor_mode ? 0 : (($page - 1) * $perPage);

$list_context_params = [];
if ($search !== '') {
    $list_context_params['search'] = $search;
}
if ($filter_type !== '') {
    $list_context_params['f_type'] = $filter_type;
}
if ($filter_status !== '') {
    $list_context_params['f_status'] = $filter_status;
}
if ($filter_created_from !== '') {
    $list_context_params['f_created_from'] = $filter_created_from;
}
if ($filter_created_to !== '') {
    $list_context_params['f_created_to'] = $filter_created_to;
}
if ($filter_converted_from !== '') {
    $list_context_params['f_converted_from'] = $filter_converted_from;
}
if ($filter_converted_to !== '') {
    $list_context_params['f_converted_to'] = $filter_converted_to;
}
if ($filter_label_id > 0) {
    $list_context_params['f_label'] = (string) $filter_label_id;
}
if ($filter_links !== '') {
    $list_context_params['f_links'] = $filter_links;
}
$list_context_query = http_build_query($list_context_params);
$list_context_suffix = $list_context_query !== '' ? '&' . $list_context_query : '';

$gridViewDefaults = [
    'sort' => 'created_desc',
    'columns' => [
        'prospecto' => true,
        'contacto' => true,
        'origen' => true,
        'estado' => true,
        'acciones' => true,
    ],
    'filters' => [
        'hide_incomplete_persona' => false,
        'hide_incomplete_empresa' => false,
    ],
];
$gridView = $gridViewDefaults;
if (isset($current_user_id) && (int) $current_user_id > 0) {
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $stmt->execute([
            ':user_id' => (int) $current_user_id,
            ':setting_key' => 'prospects_grid_view_v1',
        ]);
        $raw = (string) $stmt->fetchColumn();
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $sort = strtolower(trim((string) ($decoded['sort'] ?? '')));
                if (in_array($sort, ['created_desc', 'name_asc', 'status_asc'], true)) {
                    $gridView['sort'] = $sort;
                }
                $cols = isset($decoded['columns']) && is_array($decoded['columns']) ? $decoded['columns'] : [];
                foreach (array_keys($gridViewDefaults['columns']) as $colKey) {
                    if (array_key_exists($colKey, $cols)) {
                        $gridView['columns'][$colKey] = (bool) $cols[$colKey];
                    }
                }
                $filters = isset($decoded['filters']) && is_array($decoded['filters']) ? $decoded['filters'] : [];
                foreach (array_keys($gridViewDefaults['filters']) as $filterKey) {
                    if (array_key_exists($filterKey, $filters)) {
                        $gridView['filters'][$filterKey] = (bool) $filters[$filterKey];
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $gridView = $gridViewDefaults;
    }
}

$prospects = [];
$prospectsTotal = 0;
$prospectsListError = null;
$available_labels = [];
$prospect_labels_map = [];
$prospect_client_links_map = [];
$prospect_client_link_rows_map = [];
$prospect_prospect_links_map = [];
$representative_options = [];
$form_client_options = [];
$form_prospect_options = [];
$prospect_custom_definitions = [];
$prospect_custom_groups = [];
$prospect_custom_values_map = [];
$db_driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
$supports_fulltext = $db_driver === 'mysql';
$search_tokens = array_values(array_filter(preg_split('/\s+/', trim($search)) ?: [], static function (string $token): bool {
    return mb_strlen(trim($token)) >= 2;
}));
$search_fulltext_query = empty($search_tokens) ? '' : ('+' . implode(' +', $search_tokens) . '*');

try {
    $searchClause = '';
    if ($search === '') {
        $searchClause = '1=1';
    } elseif ($supports_fulltext && $search_fulltext_query !== '') {
        $searchConditions = ['MATCH(p.name, p.phone) AGAINST(:search_ft IN BOOLEAN MODE)'];
        if (filter_var($search, FILTER_VALIDATE_EMAIL)) {
            $searchConditions[] = 'p.email = :search_email_exact';
        }
        if (preg_match('/^[A-Za-z0-9\\-]{5,30}$/', $search)) {
            $searchConditions[] = 'p.dni = :search_dni_exact';
        }
        $searchClause = '(' . implode(' OR ', $searchConditions) . ')';
    } else {
        $searchClause = '(
            LOWER(p.name) LIKE LOWER(:search_name)
            OR LOWER(p.email) LIKE LOWER(:search_email)
            OR LOWER(p.phone) LIKE LOWER(:search_phone)
            OR LOWER(p.dni) LIKE LOWER(:search_dni)
        )';
    }

    $whereSql = "
        WHERE ({$searchClause})
        AND (
            :type_empty = 1
            OR p.prospect_type = :type_value
        )
        AND (
            :status_empty = 1
            OR (:status_active = 1 AND p.status IN ('nuevo', 'contactado', 'calificado'))
            OR p.status = :status_value
        )
        AND (
            :created_from_empty = 1
            OR p.created_at >= :created_from_value
        )
        AND (
            :created_to_empty = 1
            OR p.created_at < :created_to_value
        )
        AND (
            :converted_from_empty = 1
            OR p.converted_at >= :converted_from_value
        )
        AND (
            :converted_to_empty = 1
            OR p.converted_at < :converted_to_value
        )
        AND (
            :label_empty = 1
            OR EXISTS (
                SELECT 1
                FROM prospect_label_assignments pla_filter
                WHERE pla_filter.prospect_id = p.id
                  AND pla_filter.label_id = :label_id
            )
        )
        AND (
            :links_empty = 1
            OR (
                :links_value_with = 'with'
                AND (
                    EXISTS (SELECT 1 FROM prospect_company_client_links pcl WHERE pcl.company_prospect_id = p.id)
                    OR EXISTS (SELECT 1 FROM prospect_company_prospect_links ppl WHERE ppl.company_prospect_id = p.id)
                )
            )
            OR (
                :links_value_without = 'without'
                AND NOT EXISTS (SELECT 1 FROM prospect_company_client_links pcl WHERE pcl.company_prospect_id = p.id)
                AND NOT EXISTS (SELECT 1 FROM prospect_company_prospect_links ppl WHERE ppl.company_prospect_id = p.id)
            )
        )
    ";
    $params = [
        ':type_empty' => $filter_type === '' ? 1 : 0,
        ':type_value' => $filter_type !== '' ? $filter_type : 'persona',
        ':status_empty' => $filter_status === '' ? 1 : 0,
        ':status_active' => $filter_status === 'active' ? 1 : 0,
        ':status_value' => $filter_status !== '' ? $filter_status : 'nuevo',
        ':created_from_empty' => $filter_created_from === '' ? 1 : 0,
        ':created_from_value' => $filter_created_from,
        ':created_to_empty' => $filter_created_to === '' ? 1 : 0,
        ':created_to_value' => $filter_created_to,
        ':converted_from_empty' => $filter_converted_from === '' ? 1 : 0,
        ':converted_from_value' => $filter_converted_from,
        ':converted_to_empty' => $filter_converted_to === '' ? 1 : 0,
        ':converted_to_value' => $filter_converted_to,
        ':label_empty' => $filter_label_id > 0 ? 0 : 1,
        ':label_id' => $filter_label_id,
        ':links_empty' => $filter_links === '' ? 1 : 0,
        ':links_value_with' => $filter_links,
        ':links_value_without' => $filter_links,
    ];
    if ($search !== '') {
        if ($supports_fulltext && $search_fulltext_query !== '') {
            $params[':search_ft'] = $search_fulltext_query;
            if (filter_var($search, FILTER_VALIDATE_EMAIL)) {
                $params[':search_email_exact'] = $search;
            }
            if (preg_match('/^[A-Za-z0-9\\-]{5,30}$/', $search)) {
                $params[':search_dni_exact'] = strtoupper($search);
            }
        } else {
            $params[':search_name'] = '%' . $search . '%';
            $params[':search_email'] = '%' . $search . '%';
            $params[':search_phone'] = '%' . $search . '%';
            $params[':search_dni'] = '%' . $search . '%';
        }
    }

    $countSql = "SELECT COUNT(*) FROM prospects p " . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $prospectsTotal = (int) ($countStmt->fetchColumn() ?: 0);

    $sql = "
        SELECT p.*
        FROM prospects p
        {$whereSql}
    ";
    if ($cursor_mode) {
        $sql .= $cursor_dir === 'prev'
            ? " AND (p.created_at > :cursor_created_at OR (p.created_at = :cursor_created_at AND p.id > :cursor_id))"
            : " AND (p.created_at < :cursor_created_at OR (p.created_at = :cursor_created_at AND p.id < :cursor_id))";
        $sql .= " ORDER BY p.created_at " . ($cursor_dir === 'prev' ? 'ASC' : 'DESC') . ", p.id " . ($cursor_dir === 'prev' ? 'ASC' : 'DESC');
        $sql .= " LIMIT :limit_rows";
    } else {
        $sql .= "
        ORDER BY
            CASE WHEN p.status = 'convertido' THEN 1 ELSE 0 END ASC,
            p.created_at DESC,
            p.id DESC
        LIMIT :limit_rows OFFSET :offset_rows
    ";
    }
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit_rows', $cursor_mode ? ($perPage + 1) : $perPage, PDO::PARAM_INT);
    if ($cursor_mode) {
        $stmt->bindValue(':cursor_created_at', $cursor_created_at);
        $stmt->bindValue(':cursor_id', $cursor_id, PDO::PARAM_INT);
    } else {
        $stmt->bindValue(':offset_rows', $offset, PDO::PARAM_INT);
    }
    $stmt->execute();
    $prospects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $cursor_has_more = false;
    if ($cursor_mode) {
        if (count($prospects) > $perPage) {
            $cursor_has_more = true;
            array_pop($prospects);
        }
        if ($cursor_dir === 'prev') {
            $prospects = array_reverse($prospects);
        }
    }
} catch (PDOException $e) {
    error_log('Error al listar prospectos: ' . $e->getMessage());
    $prospects = [];
    $prospectsTotal = 0;
    $prospectsListError = 'No se pudo cargar el listado de prospectos. Inténtalo de nuevo.';
}

try {
    $labelStmt = $pdo->query('SELECT id, name, color FROM prospect_labels ORDER BY name ASC');
    $available_labels = $labelStmt->fetchAll(PDO::FETCH_ASSOC);

    $assignmentStmt = $pdo->query("
        SELECT pla.id AS assignment_id, pla.prospect_id, pl.id AS label_id, pl.name, pl.color
        FROM prospect_label_assignments pla
        INNER JOIN prospect_labels pl ON pl.id = pla.label_id
        ORDER BY pl.name ASC
    ");
    $assignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($assignments as $row) {
        $prospectId = (int) ($row['prospect_id'] ?? 0);
        if ($prospectId <= 0) {
            continue;
        }
        if (!isset($prospect_labels_map[$prospectId])) {
            $prospect_labels_map[$prospectId] = [];
        }
        $prospect_labels_map[$prospectId][] = [
            'assignment_id' => (int) ($row['assignment_id'] ?? 0),
            'id' => (int) ($row['label_id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'color' => (string) ($row['color'] ?? '#3B82F6'),
        ];
    }
} catch (PDOException $e) {
    error_log('Error al cargar etiquetas de prospectos: ' . $e->getMessage());
    $available_labels = [];
    $prospect_labels_map = [];
}

try {
    $prospect_client_link_rows_map = [];
    $prospect_client_link_names_map = [];
    $clientLinkStmt = $pdo->query("
        SELECT pcl.company_prospect_id, pcl.client_id, c.name AS client_name
        FROM prospect_company_client_links pcl
        LEFT JOIN clients c ON c.id = pcl.client_id
        ORDER BY company_prospect_id ASC, client_id ASC
    ");
    $clientLinksRows = $clientLinkStmt ? $clientLinkStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($clientLinksRows as $row) {
        $prospectId = (int) ($row['company_prospect_id'] ?? 0);
        $clientId = (int) ($row['client_id'] ?? 0);
        $clientName = trim((string) ($row['client_name'] ?? ''));
        if ($prospectId <= 0 || $clientId <= 0) {
            continue;
        }
        if (!isset($prospect_client_links_map[$prospectId])) {
            $prospect_client_links_map[$prospectId] = [];
        }
        $prospect_client_links_map[$prospectId][] = $clientId;
        if ($clientName !== '') {
            if (!isset($prospect_client_link_rows_map[$prospectId])) {
                $prospect_client_link_rows_map[$prospectId] = [];
            }
            $prospect_client_link_rows_map[$prospectId][] = [
                'id' => $clientId,
                'name' => $clientName,
            ];
            if (!isset($prospect_client_link_names_map[$prospectId])) {
                $prospect_client_link_names_map[$prospectId] = [];
            }
            $prospect_client_link_names_map[$prospectId][] = $clientName;
        }
    }
} catch (PDOException $e) {
    error_log('Error al cargar enlaces cliente-prospecto: ' . $e->getMessage());
    $prospect_client_links_map = [];
    $prospect_client_link_rows_map = [];
    $prospect_client_link_names_map = [];
}

try {
    $prospectLinkStmt = $pdo->query("
        SELECT company_prospect_id, related_prospect_id
        FROM prospect_company_prospect_links
        ORDER BY company_prospect_id ASC, related_prospect_id ASC
    ");
    $prospectLinksRows = $prospectLinkStmt ? $prospectLinkStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($prospectLinksRows as $row) {
        $prospectId = (int) ($row['company_prospect_id'] ?? 0);
        $relatedId = (int) ($row['related_prospect_id'] ?? 0);
        if ($prospectId <= 0 || $relatedId <= 0) {
            continue;
        }
        if (!isset($prospect_prospect_links_map[$prospectId])) {
            $prospect_prospect_links_map[$prospectId] = [];
        }
        $prospect_prospect_links_map[$prospectId][] = $relatedId;
    }
} catch (PDOException $e) {
    error_log('Error al cargar enlaces prospecto-prospecto: ' . $e->getMessage());
    $prospect_prospect_links_map = [];
}

try {
    $clientOptionsStmt = $pdo->query("
        SELECT id, name, email, client_type
        FROM clients
        WHERE lifecycle_stage = 'cliente'
        ORDER BY name ASC
        LIMIT 400
    ");
    $form_client_options = $clientOptionsStmt ? $clientOptionsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $representative_options = array_values(array_filter(
        $form_client_options,
        static function (array $row): bool {
            $type = strtolower(trim((string) ($row['client_type'] ?? 'persona')));
            return in_array($type, ['persona', 'autonomo'], true);
        }
    ));
    if (empty($representative_options)) {
        $representative_options = $form_client_options;
    }

    $prospectOptionsStmt = $pdo->query("
        SELECT id, name, email, status
        FROM prospects
        ORDER BY name ASC
        LIMIT 400
    ");
    $form_prospect_options = $prospectOptionsStmt ? $prospectOptionsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $representative_options = [];
    $form_client_options = [];
    $form_prospect_options = [];
}

try {
    $prospect_custom_definitions = CustomFieldService::getDefinitionsForEntity($pdo, 'prospect', true);
    $prospect_custom_groups = CustomFieldService::groupBySection(
        $prospect_custom_definitions,
        CustomFieldService::getSections($pdo, 'prospect')
    );
    if (!empty($prospect_custom_definitions) && !empty($prospects)) {
        $prospectIdsForCustomFields = array_values(array_filter(array_map(
            static fn (array $row): int => (int) ($row['id'] ?? 0),
            $prospects
        ), static fn (int $id): bool => $id > 0));
        if (!empty($prospectIdsForCustomFields)) {
            $prospect_custom_values_map = CustomFieldService::restrictValuesMapToRenderedDefinitions(CustomFieldService::getValuesMapForEntityIds($pdo, 'prospect', $prospectIdsForCustomFields), $prospect_custom_definitions);
        }
    }
} catch (Throwable $e) {
    $prospect_custom_definitions = [];
    $prospect_custom_groups = [];
    $prospect_custom_values_map = [];
}

$labels_payload = array_values(array_map(static function (array $label): array {
    return [
        'id' => (int) ($label['id'] ?? 0),
        'name' => trim((string) ($label['name'] ?? '')),
        'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($label['color'] ?? '')) ? (string) $label['color'] : '#3B82F6',
    ];
}, $available_labels));

if ($modo === 'seguimiento') {
    $routeSettingKey = 'prospects_followup_routes_v1';
    $routeDefaults = [
        ['id' => 'nuevo', 'label' => 'Nuevo'],
        ['id' => 'contactado', 'label' => 'Contactado'],
        ['id' => 'calificado', 'label' => 'Calificado'],
        ['id' => 'descartado', 'label' => 'Descartado'],
    ];
    $routes = $routeDefaults;
    try {
        $routeStmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
        $routeStmt->execute([':key' => $routeSettingKey]);
        $routeRaw = $routeStmt->fetchColumn();
        if (is_string($routeRaw) && trim($routeRaw) !== '') {
            $decoded = json_decode($routeRaw, true);
            if (is_array($decoded) && !empty($decoded)) {
                $tmp = [];
                foreach ($decoded as $row) {
                    $id = strtolower(trim((string) ($row['id'] ?? '')));
                    $id = preg_replace('/[^a-z0-9_]+/', '_', $id);
                    $id = trim((string) $id, '_');
                    $label = trim((string) ($row['label'] ?? ''));
                    if ($id === '' || $label === '') {
                        continue;
                    }
                    $tmp[] = ['id' => $id, 'label' => $label];
                }
                if (!empty($tmp)) {
                    $routes = array_values($tmp);
                }
            }
        }
    } catch (Throwable $e) {
    }

    $ratingByProspect = [];
    try {
        $userId = isset($current_user_id) ? (int) $current_user_id : 0;
        if ($userId > 0) {
            $prefix = 'prospect_followup_rating_';
            $ratingStmt = $pdo->prepare('SELECT setting_key, setting_value FROM user_settings WHERE user_id = :user_id AND setting_key LIKE :prefix');
            $ratingStmt->execute([':user_id' => $userId, ':prefix' => $prefix . '%']);
            foreach ($ratingStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $key = (string) ($row['setting_key'] ?? '');
                if (strpos($key, $prefix) !== 0) {
                    continue;
                }
                $id = (int) substr($key, strlen($prefix));
                if ($id <= 0) {
                    continue;
                }
                $ratingByProspect[$id] = max(0, min(3, (int) ($row['setting_value'] ?? 0)));
            }
        }
    } catch (Throwable $e) {
    }

    $kanbanProspects = [];
    foreach ($prospects as $prospect) {
        if ((string) ($prospect['status'] ?? '') === 'convertido') {
            continue;
        }
        $status = strtolower(trim((string) ($prospect['status'] ?? 'nuevo')));
        if ($status === '' || !in_array($status, array_column($routes, 'id'), true)) {
            $status = (string) ($routes[0]['id'] ?? 'nuevo');
        }
        $prospect['status'] = $status;
        $kanbanProspects[] = $prospect;
    }

    $byStatus = [];
    foreach ($routes as $route) {
        $byStatus[$route['id']] = [];
    }
    foreach ($kanbanProspects as $prospect) {
        $byStatus[(string) ($prospect['status'] ?? $routes[0]['id'])][] = $prospect;
    }

    ?>
    <div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
        <?php if ($action_ok === true || $action_error): ?>
            <script>
            (function () {
                const type = <?php echo json_encode($action_error ? 'error' : 'success', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                const message = <?php echo json_encode((string) ($action_error ?: 'Operación ejecutada correctamente.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                if (window.CorePines && typeof window.CorePines.toast === 'function') {
                    window.CorePines.toast({ type, message });
                }
            })();
            </script>
        <?php endif; ?>
        <?php ob_start(); ?>
            <button
                hx-get="router.php?view=prospectos&modo=lista"
                hx-target="#main-content"
                class="<?php echo ui_button_classes('secondary', 'md'); ?>"
            >Ver listado</button>
            <button
                hx-get="router.php?view=prospectos&modo=ads_google"
                hx-target="#main-content"
                class="<?php echo ui_button_classes('secondary', 'md'); ?>"
            >Google Ads</button>
            <button
                type="button"
                data-followup-routes-open="1"
                class="<?php echo ui_button_classes('primary', 'md'); ?>"
            >Ajustar rutas</button>
        <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
        <?php
            $moduleHeroKey = 'prospectos';
            $moduleHeroTitle = 'Kanban de prospectos';
            $moduleHeroDescription = 'Pipeline visual por etapa para priorizar y mover oportunidades.';
            $moduleHeroOnCanvas = true;
            include __DIR__ . '/partials/module_hero.php';
        ?>

        <?php
        $stepPalette = [
            ['column' => 'border-transparent bg-indigo-500/5', 'header' => 'bg-indigo-500 text-white', 'count' => 'bg-white/20 text-white'],
            ['column' => 'border-transparent bg-fuchsia-500/5', 'header' => 'bg-fuchsia-500 text-white', 'count' => 'bg-white/20 text-white'],
            ['column' => 'border-transparent bg-amber-500/5', 'header' => 'bg-amber-400 text-amber-950', 'count' => 'bg-amber-950/10 text-amber-950'],
            ['column' => 'border-transparent bg-emerald-500/5', 'header' => 'bg-emerald-500 text-white', 'count' => 'bg-white/20 text-white'],
            ['column' => 'border-transparent bg-blue-500/5', 'header' => 'bg-blue-500 text-white', 'count' => 'bg-white/20 text-white'],
        ];
        $activeCount = 0;
        ?>
        <div class="grid grid-cols-1 xl:grid-cols-4 gap-4" id="prospects-followup-board">
            <?php foreach ($routes as $route): ?>
                <?php 
                    $statusId = (string) ($route['id'] ?? 'nuevo');
                    $palette = $stepPalette[$activeCount % count($stepPalette)];
                    $activeCount++;
                ?>
                <section class="rounded-lg border <?php echo s($palette['column']); ?> p-3 min-h-[360px]" data-prospect-kanban-column="1" data-status="<?php echo s($statusId); ?>">
                    <header class="flex items-center justify-between mb-4 px-3 py-2 rounded-md <?php echo s($palette['header']); ?> shadow-xs">
                        <h3 class="font-display font-semibold uppercase tracking-tight text-sm"><?php echo s((string) ($route['label'] ?? $statusId)); ?></h3>
                        <span class="inline-flex px-2 py-0.5 rounded-xs label-mono text-[10px] <?php echo s($palette['count']); ?>"><?php echo (int) count($byStatus[$statusId] ?? []); ?></span>
                    </header>
                    <div class="space-y-2 min-h-[280px]" data-prospect-kanban-body="1">
                        <?php foreach (($byStatus[$statusId] ?? []) as $prospect): ?>
                            <?php
                            $pid = (int) ($prospect['id'] ?? 0);
                            $name = trim((string) ($prospect['name'] ?? 'Prospecto'));
                            $initial = mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
                            $rating = (int) ($ratingByProspect[$pid] ?? 0);
                            ?>
                            <article class="rounded-md border border-secondary/20 bg-surface shadow-xs p-3 space-y-2 cursor-move transition-all duration-200 ease-out hover:border-secondary/40" draggable="true" data-prospect-kanban-card="1" data-prospect-id="<?php echo $pid; ?>" data-prospect-status="<?php echo s($statusId); ?>">
                                <div class="flex items-start justify-between gap-2 mb-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <div class="flex items-center gap-1 label-mono text-[9px] text-secondary/70 bg-secondary/5 px-1.5 py-0.5 rounded-xs" title="ID Prospecto">
                                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                            <span><?php echo $pid; ?></span>
                                        </div>
                                    </div>
                                    <button type="button" class="w-6 h-6 flex items-center justify-center rounded-md bg-tertiary/10 text-tertiary font-bold hover:bg-tertiary hover:text-white transition-colors focus-visible:ring-2 focus-visible:ring-tertiary/40" data-quick-activity-open="1" data-prospect-id="<?php echo $pid; ?>" data-prospect-name="<?php echo s($name); ?>" title="Programar actividad" aria-label="Programar actividad">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                    </button>
                                </div>
                                <button type="button" hx-get="router.php?view=prospecto_ficha&id=<?php echo $pid; ?>" hx-push-url="admin.php?view=prospecto_ficha&id=<?php echo $pid; ?>" hx-target="#main-content" hx-swap="innerHTML" class="block w-full text-left">
                                    <p class="font-display font-semibold text-primary leading-tight text-sm"><?php echo s($name); ?></p>
                                    <div class="flex items-center gap-1 label-mono text-[9px] text-secondary mt-1">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                        <span><?php echo s((string) ($prospect['email'] ?? ($prospect['phone'] ?? 'Sin contacto'))); ?></span>
                                    </div>
                                </button>
                                <div class="flex items-center justify-between pt-1">
                                    <div class="flex items-center gap-0.5" data-stars-root="1" data-pines-rating-group="1" data-rating-value="<?php echo $rating; ?>">
                                        <?php for ($i = 1; $i <= 3; $i++): ?>
                                            <button type="button" <?php echo ui_selected_attribute($rating >= $i, 'pressed'); ?> class="w-4 h-4 transition-colors" data-star-value="<?php echo $i; ?>" data-prospect-id="<?php echo $pid; ?>" title="Prioridad <?php echo $i; ?>">
                                                <svg viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4"><path d="m9.049 2.927 1.902 3.854 4.254.618-3.078 3.001.727 4.237L9.05 12.64l-3.804 1.997.727-4.237L2.895 7.399l4.254-.618L9.05 2.927Z"/></svg>
                                            </button>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </div>

    <div id="prospect-quick-activity-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="prospect-quick-activity-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Prospectos · Seguimiento</p>
                        <h3 id="prospect-quick-activity-modal-title" class="core-pines-modal__title">Programar actividad</h3>
                        <p class="core-pines-modal__description">Registra el resultado y el siguiente paso del seguimiento comercial.</p>
                    </div>
                    <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar programación de actividad" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">×</button>
                </header>
                <form hx-post="router.php?view=prospectos&modo=seguimiento&action=add_interaction" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                    <input type="hidden" id="quick-activity-prospect-id" name="prospect_id" value="">
                    <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="core-pines-modal__field min-w-0">
                            <label for="quick-activity-type">Tipo</label>
                            <select id="quick-activity-type" name="interaction_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <option value="email">Correo electrónico</option>
                                <option value="llamada">Llamada</option>
                                <option value="reunion">Reunión</option>
                                <option value="general">Por hacer</option>
                            </select>
                        </div>
                        <div class="core-pines-modal__field min-w-0">
                            <label for="quick-activity-outcome">Resultado</label>
                            <select id="quick-activity-outcome" name="outcome" data-core-select data-core-select-search="false" data-core-select-placeholder="Resultado" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <option value="pendiente">Pendiente</option>
                                <option value="contactado">Contactado</option>
                                <option value="positivo">Positivo</option>
                                <option value="neutral">Neutral</option>
                                <option value="negativo">Negativo</option>
                            </select>
                        </div>
                        <div class="core-pines-modal__field min-w-0 md:col-span-2">
                            <label for="quick-activity-summary">Resumen</label>
                            <input id="quick-activity-summary" type="text" name="summary" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="core-pines-modal__field min-w-0">
                            <label for="quick-activity-next-step">Siguiente paso</label>
                            <input id="quick-activity-next-step" type="text" name="next_step" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="core-pines-modal__field min-w-0">
                            <label for="quick-activity-next-step-at">Fecha de vencimiento</label>
                            <input id="quick-activity-next-step-at" type="text" name="next_step_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Próximo paso" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <div id="prospect-routes-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="prospect-routes-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Prospectos · Seguimiento</p>
                        <h3 id="prospect-routes-modal-title" class="core-pines-modal__title">Ajustar rutas del Kanban</h3>
                        <p class="core-pines-modal__description">Ordena los estados y ajusta sus etiquetas para el seguimiento comercial.</p>
                    </div>
                    <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar ajuste de rutas" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">×</button>
                </header>
                <form hx-post="router.php?view=prospectos&modo=seguimiento&action=save_followup_routes" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form" id="prospect-routes-form">
                    <input type="hidden" name="routes_json" id="prospect-routes-json" value="">
                    <div class="core-pines-modal__body space-y-3">
                        <p class="label-mono text-[10px] text-secondary">Arrastra para reordenar o usa los controles de cada ruta.</p>
                        <div id="prospect-routes-list" class="space-y-2 max-h-[360px] min-w-0 overflow-x-auto overflow-y-auto overscroll-contain pr-1">
                        <?php foreach ($routes as $r): ?>
                            <div class="rounded-md border border-secondary/20 bg-neutral/40 p-3 flex min-w-0 items-center gap-3" data-route-item="1" draggable="true">
                                <input type="hidden" value="<?php echo s((string) ($r['id'] ?? '')); ?>" data-route-id="1">
                                <span class="text-secondary cursor-move select-none shrink-0" aria-hidden="true">⋮⋮</span>
                                <div class="flex-1 min-w-0">
                                    <input type="text" value="<?php echo s((string) ($r['label'] ?? '')); ?>" data-route-label="1" aria-label="Nombre de la ruta" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div class="flex shrink-0 gap-1">
                                    <button type="button" data-route-move="up" aria-label="Subir ruta" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">↑</button>
                                    <button type="button" data-route-move="down" aria-label="Bajar ruta" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">↓</button>
                                    <button type="button" data-route-remove="1" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Quitar</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                        <div>
                            <button type="button" id="prospect-route-add" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Añadir estado</button>
                        </div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar rutas</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <script>
    (function () {
        const board = document.getElementById('prospects-followup-board');
        if (!board) return;
        const dropUrl = 'router.php?view=prospectos&modo=seguimiento&action=update_followup_status';
        const ratingUrl = 'router.php?view=prospectos&modo=seguimiento&action=save_followup_rating';
        let draggingCard = null;
        let dragGhost = null;
        let dropPlaceholder = null;

        const reload = () => window.htmx?.ajax('GET', 'router.php?view=prospectos&modo=seguimiento', '#main-content');

        const ensurePlaceholder = () => {
            if (dropPlaceholder) return dropPlaceholder;
            dropPlaceholder = document.createElement('div');
            dropPlaceholder.className = 'h-[94px] rounded-md border-2 border-dashed border-tertiary/60 bg-tertiary/5';
            dropPlaceholder.setAttribute('data-kanban-placeholder', '1');
            return dropPlaceholder;
        };

        const clearColumnHighlights = () => {
            board.querySelectorAll('[data-prospect-kanban-column="1"]').forEach((col) => {
                col.classList.remove('ring-2', 'ring-tertiary/35');
            });
        };

        const clearPlaceholder = () => {
            if (dropPlaceholder && dropPlaceholder.parentNode) {
                dropPlaceholder.parentNode.removeChild(dropPlaceholder);
            }
        };

        board.querySelectorAll('[data-prospect-kanban-card="1"]').forEach((card) => {
            card.addEventListener('dragstart', (e) => {
                draggingCard = card;
                card.classList.add('opacity-70', 'scale-[0.99]');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.dropEffect = 'move';
                }
                dragGhost = card.cloneNode(true);
                dragGhost.style.position = 'fixed';
                dragGhost.style.top = '-9999px';
                dragGhost.style.left = '-9999px';
                dragGhost.style.width = `${card.offsetWidth}px`;
                dragGhost.style.pointerEvents = 'none';
                dragGhost.style.opacity = '0.92';
                dragGhost.style.zIndex = '9999';
                document.body.appendChild(dragGhost);
                if (e.dataTransfer) {
                    e.dataTransfer.setDragImage(dragGhost, 24, 16);
                }
                e.dataTransfer?.setData('text/plain', String(card.dataset.prospectId || ''));
            });
            card.addEventListener('dragend', () => {
                card.classList.remove('opacity-70', 'scale-[0.99]');
                clearColumnHighlights();
                clearPlaceholder();
                if (dragGhost && dragGhost.parentNode) {
                    dragGhost.parentNode.removeChild(dragGhost);
                }
                dragGhost = null;
                draggingCard = null;
            });
        });

        board.querySelectorAll('[data-prospect-kanban-column="1"]').forEach((column) => {
            column.addEventListener('dragover', (e) => {
                e.preventDefault();
                if (!draggingCard) return;
                const body = column.querySelector('[data-prospect-kanban-body="1"]');
                if (!body) return;
                clearColumnHighlights();
                column.classList.add('ring-2', 'ring-tertiary/35');
                const placeholder = ensurePlaceholder();
                const afterElement = Array.from(body.querySelectorAll('[data-prospect-kanban-card="1"]'))
                    .filter((el) => el !== draggingCard)
                    .find((el) => {
                        const rect = el.getBoundingClientRect();
                        return e.clientY < rect.top + rect.height / 2;
                    });
                if (afterElement) {
                    body.insertBefore(placeholder, afterElement);
                } else {
                    body.appendChild(placeholder);
                }
            });
            column.addEventListener('dragleave', (e) => {
                const related = e.relatedTarget;
                if (related && column.contains(related)) return;
                column.classList.remove('ring-2', 'ring-tertiary/35');
            });
            column.addEventListener('drop', async (e) => {
                e.preventDefault();
                if (!draggingCard) return;
                const prospectId = String(draggingCard.dataset.prospectId || '').trim();
                const status = String(column.dataset.status || '').trim();
                if (!/^\d+$/.test(prospectId) || status === '') return;
                const body = column.querySelector('[data-prospect-kanban-body="1"]');
                if (body && dropPlaceholder && dropPlaceholder.parentNode === body) {
                    body.insertBefore(draggingCard, dropPlaceholder);
                } else if (body) {
                    body.appendChild(draggingCard);
                }
                draggingCard.classList.add('scale-[1.01]', 'shadow-md');
                window.setTimeout(() => {
                    draggingCard?.classList.remove('scale-[1.01]', 'shadow-md');
                }, 180);
                draggingCard.dataset.prospectStatus = status;
                const payload = new URLSearchParams();
                payload.set('id', prospectId);
                payload.set('status', status);
                const response = await fetch(dropUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: payload.toString() });
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.ok) {
                    if (window.CorePines) window.CorePines.toast({ type: 'error', message: 'No se pudo mover el prospecto.' });
                    reload();
                    return;
                }
                if (window.CorePines) window.CorePines.toast({ type: 'success', message: 'Estado actualizado.' });
                reload();
            });
        });

        board.querySelectorAll('[data-star-value]').forEach((starBtn) => {
            starBtn.addEventListener('click', async () => {
                const prospectId = String(starBtn.dataset.prospectId || '').trim();
                const rating = String(starBtn.dataset.starValue || '').trim();
                if (!/^\d+$/.test(prospectId) || !/^[1-3]$/.test(rating)) return;
                const payload = new URLSearchParams();
                payload.set('id', prospectId);
                payload.set('rating', rating);
                const response = await fetch(ratingUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: payload.toString() });
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.ok) {
                    if (window.CorePines) window.CorePines.toast({ type: 'error', message: 'No se pudo guardar la prioridad.' });
                    return;
                }
                const root = starBtn.closest('[data-pines-rating-group="1"]');
                if (window.CorePines && root) {
                    window.CorePines.setRatingGroup(root, parseInt(rating, 10));
                    window.CorePines.toast({ type: 'success', message: 'Prioridad actualizada.' });
                } else {
                    reload();
                }
            });
        });

        const quickModal = document.getElementById('prospect-quick-activity-modal');
        const quickIdInput = document.getElementById('quick-activity-prospect-id');
        const openQuick = (id) => {
            if (!quickModal || !quickIdInput) return;
            quickIdInput.value = id;
            if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                window.CorePines.openModal('prospect-quick-activity-modal', { initialFocus: '#quick-activity-summary' });
            }
        };

        board.querySelectorAll('[data-quick-activity-open="1"]').forEach((btn) => {
            btn.addEventListener('click', () => openQuick(String(btn.dataset.prospectId || '')));
        });

        const routesModal = document.getElementById('prospect-routes-modal');
        const routesForm = document.getElementById('prospect-routes-form');
        const routesList = document.getElementById('prospect-routes-list');
        const routesJsonInput = document.getElementById('prospect-routes-json');
        const addRouteBtn = document.getElementById('prospect-route-add');
        let draggingRoute = null;

        const routeNormalizeSlug = (value) => String(value || '')
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9_]+/g, '_')
            .replace(/^_+|_+$/g, '');

        const bindRouteItem = (item) => {
            item.setAttribute('draggable', 'true');
            item.addEventListener('dragstart', () => {
                draggingRoute = item;
                item.classList.add('opacity-70');
            });
            item.addEventListener('dragend', () => {
                item.classList.remove('opacity-70');
                draggingRoute = null;
            });
            const removeBtn = item.querySelector('[data-route-remove="1"]');
            removeBtn?.addEventListener('click', () => item.remove());
            item.querySelectorAll('[data-route-move]').forEach((button) => {
                button.addEventListener('click', () => {
                    if (!routesList) return;
                    const direction = button.dataset.routeMove;
                    const sibling = direction === 'up' ? item.previousElementSibling : item.nextElementSibling;
                    if (!(sibling instanceof HTMLElement) || !sibling.matches('[data-route-item="1"]')) return;
                    if (direction === 'up') {
                        routesList.insertBefore(item, sibling);
                    } else {
                        routesList.insertBefore(sibling, item);
                    }
                });
            });
        };

        routesList?.querySelectorAll('[data-route-item="1"]').forEach(bindRouteItem);
        routesList?.addEventListener('dragover', (e) => {
            e.preventDefault();
            if (!draggingRoute || !routesList) return;
            const items = Array.from(routesList.querySelectorAll('[data-route-item="1"]')).filter((el) => el !== draggingRoute);
            const next = items.find((el) => {
                const rect = el.getBoundingClientRect();
                return e.clientY < rect.top + rect.height / 2;
            });
            if (next) {
                routesList.insertBefore(draggingRoute, next);
            } else {
                routesList.appendChild(draggingRoute);
            }
        });

        addRouteBtn?.addEventListener('click', () => {
            if (!routesList) return;
            const wrap = document.createElement('div');
            wrap.className = 'rounded-md border border-secondary/20 bg-neutral/40 p-3 flex min-w-0 items-center gap-3';
            wrap.setAttribute('data-route-item', '1');
            wrap.innerHTML = `
                <span class="text-secondary cursor-move select-none shrink-0" aria-hidden="true">⋮⋮</span>
                <input type="hidden" value="" data-route-id="1">
                <div class="flex-1 min-w-0"><input type="text" value="" data-route-label="1" aria-label="Nombre de la ruta" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"></div>
                <div class="flex shrink-0 gap-1"><button type="button" data-route-move="up" aria-label="Subir ruta" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">↑</button><button type="button" data-route-move="down" aria-label="Bajar ruta" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">↓</button><button type="button" data-route-remove="1" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Quitar</button></div>
            `;
            routesList.appendChild(wrap);
            bindRouteItem(wrap);
        });

        const collectRoutesPayload = () => {
            if (!routesList || !routesJsonInput) return '[]';
            const rows = [];
            routesList.querySelectorAll('[data-route-item="1"]').forEach((item) => {
                const labelInput = item.querySelector('[data-route-label="1"]');
                const idInput = item.querySelector('[data-route-id="1"]');
                const label = String(labelInput?.value || '').trim();
                let id = routeNormalizeSlug(String(idInput?.value || ''));
                if (!id && label) {
                    id = routeNormalizeSlug(label);
                }
                if (idInput) idInput.value = id;
                if (!id || !label) return;
                rows.push({ id, label });
            });
            const payload = JSON.stringify(rows);
            routesJsonInput.value = payload;
            return payload;
        };

        routesForm?.addEventListener('submit', () => {
            collectRoutesPayload();
        });

        routesForm?.addEventListener('htmx:configRequest', (event) => {
            const payload = collectRoutesPayload();
            if (!event.detail || typeof event.detail !== 'object') return;
            if (!event.detail.parameters || typeof event.detail.parameters !== 'object') {
                event.detail.parameters = {};
            }
            event.detail.parameters.routes_json = payload;
        });

        document.querySelectorAll('[data-followup-routes-open="1"]').forEach((el) => {
            el.addEventListener('click', () => {
                if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                    window.CorePines.openModal('prospect-routes-modal', { initialFocus: '#prospect-route-add' });
                }
            });
        });
    })();
    </script>
    <?php
    return;
}

if ($modo === 'detalle') {
    $detail_id = max(0, (int) ($_GET['id'] ?? 0));
    if ($detail_id <= 0) {
        ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700">Prospecto inválido para la vista completa.</p>
        </div>
        <?php
        return;
    }

    $detail = null;
    $detail_tasks = [];
    $detail_task_summary = ['total' => 0, 'completadas' => 0, 'pendientes' => 0];
    $detail_email_campaigns = [];
    $detail_interactions = [];
    $detail_profile_activity_notes = [];
    $detail_profile_activity_interactions = [];
    $detail_profile_activity_items = [];
    $detail_ticket_summary = ['total' => 0, 'open' => 0, 'closed' => 0];
    $detail_tickets = [];
    $task_has_source_type = false;
    $task_has_source_id = false;
    $task_select_fields = 'id, title, description, status, priority, due_at, created_at';
    try {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $taskInfoStmt = $pdo->query('PRAGMA table_info(tasks)');
            $taskInfoRows = $taskInfoStmt ? ($taskInfoStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($taskInfoRows as $taskInfoRow) {
                $colName = strtolower(trim((string) ($taskInfoRow['name'] ?? '')));
                if ($colName === 'source_type') {
                    $task_has_source_type = true;
                } elseif ($colName === 'source_id') {
                    $task_has_source_id = true;
                }
            }
        } else {
            $colStmt = $pdo->query('SHOW COLUMNS FROM tasks');
            $colRows = $colStmt ? ($colStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($colRows as $colRow) {
                $colName = strtolower(trim((string) ($colRow['Field'] ?? '')));
                if ($colName === 'source_type') {
                    $task_has_source_type = true;
                } elseif ($colName === 'source_id') {
                    $task_has_source_id = true;
                }
            }
        }
    } catch (Throwable $e) {
        $task_has_source_type = false;
        $task_has_source_id = false;
    }
    if ($task_has_source_type) {
        $task_select_fields .= ', source_type';
    }
    if ($task_has_source_id) {
        $task_select_fields .= ', source_id';
    }
    try {
        $detail_stmt = $pdo->prepare('SELECT * FROM prospects WHERE id = :id LIMIT 1');
        $detail_stmt->execute([':id' => $detail_id]);
        $detail = $detail_stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($detail) {
            $converted_client_id = (int) ($detail['converted_client_id'] ?? 0);
            if ($converted_client_id > 0) {
                $task_summary_stmt = $pdo->prepare("
                    SELECT
                        COUNT(*) AS total,
                        SUM(CASE WHEN LOWER(COALESCE(status,'')) IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS completadas,
                        SUM(CASE WHEN LOWER(COALESCE(status,'')) NOT IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS pendientes
                    FROM tasks
                    WHERE prospect_id = :prospect_id OR client_id = :client_id
                ");
                $task_summary_stmt->execute([
                    ':prospect_id' => $detail_id,
                    ':client_id' => $converted_client_id,
                ]);
                $detail_task_summary = $task_summary_stmt->fetch(PDO::FETCH_ASSOC) ?: $detail_task_summary;

                $tasks_stmt = $pdo->prepare("
                    SELECT $task_select_fields
                    FROM tasks
                    WHERE prospect_id = :prospect_id OR client_id = :client_id
                    ORDER BY CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC, due_at ASC, created_at DESC
                    LIMIT 20
                ");
                $tasks_stmt->execute([
                    ':prospect_id' => $detail_id,
                    ':client_id' => $converted_client_id,
                ]);
                $detail_tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $task_summary_stmt = $pdo->prepare("
                    SELECT
                        COUNT(*) AS total,
                        SUM(CASE WHEN LOWER(COALESCE(status,'')) IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS completadas,
                        SUM(CASE WHEN LOWER(COALESCE(status,'')) NOT IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS pendientes
                    FROM tasks
                    WHERE prospect_id = :prospect_id
                ");
                $task_summary_stmt->execute([':prospect_id' => $detail_id]);
                $detail_task_summary = $task_summary_stmt->fetch(PDO::FETCH_ASSOC) ?: $detail_task_summary;

                $tasks_stmt = $pdo->prepare("
                    SELECT $task_select_fields
                    FROM tasks
                    WHERE prospect_id = :prospect_id
                    ORDER BY CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC, due_at ASC, created_at DESC
                    LIMIT 20
                ");
                $tasks_stmt->execute([':prospect_id' => $detail_id]);
                $detail_tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            $match_province = mb_strtolower(trim((string) ($detail['province'] ?? '')), 'UTF-8');
            $match_city = mb_strtolower(trim((string) ($detail['city'] ?? '')), 'UTF-8');
            if (($match_province === '' || $match_city === '') && $converted_client_id > 0) {
                $loc_stmt = $pdo->prepare('SELECT province, city FROM clients WHERE id = :id LIMIT 1');
                $loc_stmt->execute([':id' => $converted_client_id]);
                $client_loc = $loc_stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                if ($match_province === '') {
                    $match_province = mb_strtolower(trim((string) ($client_loc['province'] ?? '')), 'UTF-8');
                }
                if ($match_city === '') {
                    $match_city = mb_strtolower(trim((string) ($client_loc['city'] ?? '')), 'UTF-8');
                }
            }

            $campaign_stmt = $pdo->query("
                SELECT id, subject, filters, status, scheduled_at, created_at
                FROM email_campaigns
                ORDER BY created_at DESC
                LIMIT 200
            ");
            $all_campaigns = $campaign_stmt ? $campaign_stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($all_campaigns as $campaign_row) {
                $raw_filters = (string) ($campaign_row['filters'] ?? '');
                $decoded_filters = [];
                if ($raw_filters !== '') {
                    $decoded = json_decode($raw_filters, true);
                    if (is_array($decoded)) {
                        $decoded_filters = $decoded;
                    }
                }
                $filter_province = mb_strtolower(trim((string) ($decoded_filters['province'] ?? '')), 'UTF-8');
                $filter_city = mb_strtolower(trim((string) ($decoded_filters['city'] ?? '')), 'UTF-8');
                $matches_province = ($filter_province === '' || ($match_province !== '' && $match_province === $filter_province));
                $matches_city = ($filter_city === '' || ($match_city !== '' && $match_city === $filter_city));
                if (!$matches_province || !$matches_city) {
                    continue;
                }
                $detail_email_campaigns[] = $campaign_row;
            }
            $interactionsStmt = $pdo->prepare("
                SELECT ci.id, ci.interaction_type, ci.outcome, ci.summary, ci.next_step, ci.next_step_at, ci.source, ci.created_at, u.name AS user_name
                FROM crm_interactions ci
                LEFT JOIN users u ON u.id = ci.created_by_user_id
                WHERE ci.prospect_id = :prospect_id
                ORDER BY ci.created_at DESC
                LIMIT 25
            ");
            $interactionsStmt->execute([':prospect_id' => $detail_id]);
            $detail_interactions = $interactionsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $profileActivityService = new \App\Application\Service\ProfileActivityService($pdo);
            $detail_profile_activity_notes = $profileActivityService->fetchNotes(
                'prospect',
                $detail_id,
                (string) ($detail['notes'] ?? ''),
                25
            );
            $detail_profile_activity_interactions = $profileActivityService->fetchInteractions('prospect', $detail_id, 25);
            $detail_profile_activity_items = $profileActivityService->buildTimeline(
                $detail_profile_activity_notes,
                $detail_profile_activity_interactions,
                12
            );
            try {
                $ticketWhere = 'prospect_id = :prospect_id';
                $ticketParams = [':prospect_id' => $detail_id];
                if ($converted_client_id > 0) {
                    $ticketWhere = '(prospect_id = :prospect_id OR client_id = :client_id)';
                    $ticketParams[':client_id'] = $converted_client_id;
                }
                $ticketSummaryStmt = $pdo->prepare("
                    SELECT
                        COUNT(*) AS total,
                        SUM(CASE WHEN COALESCE(status, '') <> 'closed' THEN 1 ELSE 0 END) AS open_count,
                        SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_count
                    FROM mod_tickets
                    WHERE {$ticketWhere}
                ");
                $ticketSummaryStmt->execute($ticketParams);
                $ticketSummary = $ticketSummaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $detail_ticket_summary = [
                    'total' => (int) ($ticketSummary['total'] ?? 0),
                    'open' => (int) ($ticketSummary['open_count'] ?? 0),
                    'closed' => (int) ($ticketSummary['closed_count'] ?? 0),
                ];
            } catch (Throwable $ticketError) {
                $detail_ticket_summary = ['total' => 0, 'open' => 0, 'closed' => 0];
            }
            $detail_followups = array_values(array_filter($detail_interactions, static function (array $row): bool {
                return trim((string) ($row['next_step_at'] ?? '')) !== '';
            }));
            usort($detail_followups, static function (array $a, array $b): int {
                $ats = strtotime((string) ($a['next_step_at'] ?? ''));
                $bts = strtotime((string) ($b['next_step_at'] ?? ''));
                return ($ats ?: PHP_INT_MAX) <=> ($bts ?: PHP_INT_MAX);
            });
            $detail_followups = array_slice($detail_followups, 0, 8);
        }
    } catch (Throwable $e) {
        $detail = null;
    }

    if (!$detail) {
        ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700">No se encontró el prospecto solicitado.</p>
        </div>
        <?php
        return;
    }

    $detail_labels = $prospect_labels_map[$detail_id] ?? [];
    $detail_mounts = [];
    $detailDocumentsHasAny = false;
    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerMontajes')) {
        $detail_mounts = $gestor_modulos->obtenerMontajes('prospect.profile.panels', isset($current_group_id) ? (int) $current_group_id : null);
    }
    $detail_type_raw = strtolower(trim((string) ($detail['prospect_type'] ?? 'persona')));
    $detail_type = in_array($detail_type_raw, ['persona', 'autonomo', 'empresa'], true) ? $detail_type_raw : 'persona';
    if (!isset($detail_followups) || !is_array($detail_followups)) {
        $detail_followups = [];
    }
    $detail_status = strtolower((string) ($detail['status'] ?? 'nuevo'));
    $detail_status_text = ucfirst($detail_status);
    $detail_status_class = ui_badge_state_classes('prospecto', $detail_status, 'dot', 'sm');
    $prospectSnapshots = [];
    try {
        $prospectSnapshots = entity_snapshots_list($pdo, 'prospect', $detail_id, 8);
    } catch (Throwable $e) {
        $prospectSnapshots = [];
    }
    $prospect_profile_rating = 0;
    try {
        $ratingStmt = $pdo->prepare("SELECT rating FROM core_entity_ratings WHERE entity_type = 'prospect' AND entity_id = :entity_id LIMIT 1");
        $ratingStmt->execute([':entity_id' => $detail_id]);
        $prospect_profile_rating = max(0, min(5, (int) $ratingStmt->fetchColumn()));
    } catch (Throwable $e) {
        $prospect_profile_rating = 0;
    }
    /*
     * LOS VALORES DE LA FICHA, QUE HASTA AHORA NO SE LEIAN.
     *
     * El listado ya cargaba un MAPA de valores para precargar el modal
     * (`getValuesMapForEntityIds`), pero la ficha no leia ninguno: por eso el
     * perfil de prospecto era la unica de las cuatro superficies del piloto que
     * NO pintaba sus campos personalizados. Una consulta, la misma que hace la
     * ficha de cliente, y solo en la rama de detalle.
     */
    $prospect_detail_custom_values = [];
    try {
        $prospect_detail_custom_values = CustomFieldService::getEntityValues($pdo, 'prospect', $detail_id);
    } catch (Throwable $e) {
        $prospect_detail_custom_values = [];
    }
    try {
        $detailDocumentsGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
        if ($detailDocumentsGroupId > 0) {
            $proposalCountStmt = $pdo->prepare('SELECT COUNT(*) FROM core_proposals WHERE group_id = :gid AND prospect_id = :prospect_id');
            $proposalCountStmt->execute([':gid' => $detailDocumentsGroupId, ':prospect_id' => $detail_id]);
            $budgetCountStmt = $pdo->prepare('SELECT COUNT(*) FROM core_budgets WHERE group_id = :gid AND prospect_id = :prospect_id');
            $budgetCountStmt->execute([':gid' => $detailDocumentsGroupId, ':prospect_id' => $detail_id]);
        } else {
            $proposalCountStmt = $pdo->prepare('SELECT COUNT(*) FROM core_proposals WHERE prospect_id = :prospect_id');
            $proposalCountStmt->execute([':prospect_id' => $detail_id]);
            $budgetCountStmt = $pdo->prepare('SELECT COUNT(*) FROM core_budgets WHERE prospect_id = :prospect_id');
            $budgetCountStmt->execute([':prospect_id' => $detail_id]);
        }
        $detailDocumentsHasAny = ((int) $proposalCountStmt->fetchColumn() > 0) || ((int) $budgetCountStmt->fetchColumn() > 0);
        $prospectTaxId = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) ($detail['dni'] ?? ''))) ?? '');
        if (!$detailDocumentsHasAny && $prospectTaxId !== '') {
            $billingTableStmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
            if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $billingTableStmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :name");
            }
            $billingTableStmt->execute([':name' => 'billing_invoices']);
            $billingTableExists = ((int) $billingTableStmt->fetchColumn()) > 0;
            if ($billingTableExists) {
                $billingCountStmt = $pdo->prepare("SELECT COUNT(*) FROM billing_invoices WHERE UPPER(REPLACE(REPLACE(REPLACE(COALESCE(customer_tax_id, ''), ' ', ''), '-', ''), '.', '')) = :tax_id");
                $billingCountStmt->execute([':tax_id' => $prospectTaxId]);
                $detailDocumentsHasAny = ((int) $billingCountStmt->fetchColumn()) > 0;
            }
        }
    } catch (Throwable $e) {
        $detailDocumentsHasAny = false;
    }
    $prospect_tabs = [
        'vista_general' => 'Vista General',
        'tareas' => 'Tareas',
        'notas' => 'Notas',
        'interacciones' => 'Interacciones',
        'tickets' => 'Tickets',
        'correos' => 'Correos',
        'campanas_email' => 'Campañas Email',
    ];
    if ($detailDocumentsHasAny) {
        $prospect_tabs['documentos_comerciales'] = 'Presupuestos / Facturas';
    }
    foreach ($detail_mounts as $prospectMount) {
        if (!is_array($prospectMount)) {
            continue;
        }
        $prospectMountTabId = strtolower(trim((string) ($prospectMount['tab_id'] ?? $prospectMount['id'] ?? '')));
        if ($prospectMountTabId === '' || !preg_match('/^[a-z0-9_]+$/', $prospectMountTabId)) {
            continue;
        }
        if (!array_key_exists($prospectMountTabId, $prospect_tabs)) {
            $prospect_tabs[$prospectMountTabId] = trim((string) ($prospectMount['title'] ?? $prospectMountTabId));
        }
    }
    $prospect_tab_input = strtolower(trim((string) ($_GET['tab'] ?? 'vista_general')));
    $prospect_tab = array_key_exists($prospect_tab_input, $prospect_tabs) ? $prospect_tab_input : 'vista_general';
    $profile_page = max(1, (int) ($_GET['profile_page'] ?? 1));
    $profile_page_size = 8;
    $detail_email_campaigns_total = count($detail_email_campaigns);
    $detail_profile_activity_notes_total = count($detail_profile_activity_notes);
    $detail_profile_activity_interactions_total = count($detail_profile_activity_interactions);
    if ($prospect_tab === 'tareas') {
        $task_total_pages = max(1, (int) ceil(max(1, (int) ($detail_task_summary['total'] ?? 0)) / $profile_page_size));
        $profile_page = min($profile_page, $task_total_pages);
        $taskPageWhere = $converted_client_id > 0
            ? 'prospect_id = :prospect_id OR client_id = :client_id'
            : 'prospect_id = :prospect_id';
        $taskPageParams = [':prospect_id' => $detail_id];
        if ($converted_client_id > 0) {
            $taskPageParams[':client_id'] = $converted_client_id;
        }
        $tasksPageStmt = $pdo->prepare("
            SELECT $task_select_fields
            FROM tasks
            WHERE $taskPageWhere
            ORDER BY CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC, due_at ASC, created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($taskPageParams as $taskPageKey => $taskPageValue) {
            $tasksPageStmt->bindValue($taskPageKey, $taskPageValue, PDO::PARAM_INT);
        }
        $tasksPageStmt->bindValue(':limit', $profile_page_size, PDO::PARAM_INT);
        $tasksPageStmt->bindValue(':offset', ($profile_page - 1) * $profile_page_size, PDO::PARAM_INT);
        $tasksPageStmt->execute();
        $detail_tasks = $tasksPageStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } elseif ($prospect_tab === 'tickets') {
        $ticket_total_pages = max(1, (int) ceil(max(1, (int) ($detail_ticket_summary['total'] ?? 0)) / $profile_page_size));
        $profile_page = min($profile_page, $ticket_total_pages);
        $ticketPageWhere = $converted_client_id > 0
            ? '(t.prospect_id = :prospect_id OR t.client_id = :client_id)'
            : 't.prospect_id = :prospect_id';
        $ticketPageParams = [':prospect_id' => $detail_id];
        if ($converted_client_id > 0) {
            $ticketPageParams[':client_id'] = $converted_client_id;
        }
        try {
            $ticketPageStmt = $pdo->prepare("
                SELECT t.id, t.subject, t.status, t.created_at, t.updated_at,
                       t.client_id, t.prospect_id, t.guest_name, t.guest_email,
                       COALESCE(tm.message_count, 0) AS message_count
                FROM mod_tickets t
                LEFT JOIN (
                    SELECT ticket_id, COUNT(*) AS message_count
                    FROM mod_ticket_messages
                    GROUP BY ticket_id
                ) tm ON tm.ticket_id = t.id
                WHERE {$ticketPageWhere}
                ORDER BY t.updated_at DESC, t.id DESC
                LIMIT :limit OFFSET :offset
            ");
            foreach ($ticketPageParams as $ticketPageKey => $ticketPageValue) {
                $ticketPageStmt->bindValue($ticketPageKey, $ticketPageValue, PDO::PARAM_INT);
            }
            $ticketPageStmt->bindValue(':limit', $profile_page_size, PDO::PARAM_INT);
            $ticketPageStmt->bindValue(':offset', ($profile_page - 1) * $profile_page_size, PDO::PARAM_INT);
            $ticketPageStmt->execute();
            $detail_tickets = $ticketPageStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $ticketListError) {
            $detail_tickets = [];
        }
    } elseif ($prospect_tab === 'notas') {
        $detail_profile_activity_notes_total = $profileActivityService->countNotes('prospect', $detail_id, (string) ($detail['notes'] ?? ''));
        $profile_total_pages = max(1, (int) ceil(max(1, $detail_profile_activity_notes_total) / $profile_page_size));
        $profile_page = min($profile_page, $profile_total_pages);
        $detail_profile_activity_notes = $profileActivityService->fetchNotesPage('prospect', $detail_id, (string) ($detail['notes'] ?? ''), $profile_page, $profile_page_size);
    } elseif ($prospect_tab === 'interacciones') {
        $detail_profile_activity_interactions_total = $profileActivityService->countInteractions('prospect', $detail_id);
        $profile_total_pages = max(1, (int) ceil(max(1, $detail_profile_activity_interactions_total) / $profile_page_size));
        $profile_page = min($profile_page, $profile_total_pages);
        $detail_profile_activity_interactions = $profileActivityService->fetchInteractionsPage('prospect', $detail_id, $profile_page, $profile_page_size);
    } elseif ($prospect_tab === 'campanas_email') {
        $profile_total_pages = max(1, (int) ceil(max(1, $detail_email_campaigns_total) / $profile_page_size));
        $profile_page = min($profile_page, $profile_total_pages);
        $detail_email_campaigns = array_slice($detail_email_campaigns, ($profile_page - 1) * $profile_page_size, $profile_page_size);
    }
    require_once __DIR__ . '/../src/Layout/EntityProfileWidgetCatalog.php';
    require_once __DIR__ . '/../src/Layout/LayoutEngine.php';
    $layoutContainerId = 'prospect-profile-layout';
    $layoutEntityType = \App\Layout\EntityProfileWidgetCatalog::ENTITY_PROSPECT;
    $layoutItems = \App\Layout\EntityProfileWidgetCatalog::labelsFor($layoutEntityType);
    if (!$detailDocumentsHasAny) {
        unset($layoutItems['documents']);
    }
    // CRMUI-050: scope compartido `entity_profile` (scope_entity_id=0), igual
    // que la ficha de Cliente. Un prospecto es un cliente futuro: al
    // convertirlo, su ficha no debe cambiar de forma, asi que ambas fichas
    // comparten una sola composicion por usuario en vez de una por entidad.
    // La visibilidad se resuelve en servidor para que un bloque oculto no
    // parpadee tras un swap HTMX.
    $layoutDefaultVisibleIds = \App\Layout\EntityProfileWidgetCatalog::defaultVisibleIdsFor($layoutEntityType);
    $layoutDefaultVisibleIds = array_values(array_intersect($layoutDefaultVisibleIds, array_keys($layoutItems)));
    $layoutActiveIds = $layoutDefaultVisibleIds;
    if (isset($current_user_id) && (int) $current_user_id > 0) {
        try {
            $layoutActiveIds = (new \App\Layout\LayoutEngine($pdo))->resolveSelection(
                'entity_profile',
                0,
                (int) $current_user_id,
                isset($current_group_id) ? (int) $current_group_id : null,
                array_keys($layoutItems),
                $layoutDefaultVisibleIds,
                0,
                'desktop'
            );
        } catch (\Throwable $e) {
            // El catalogo y los valores por defecto siguen siendo un fallback valido.
        }
    }
    $layoutIsHidden = static function (string $id) use ($layoutActiveIds): string {
        return in_array($id, $layoutActiveIds, true) ? '' : ' hidden';
    };
    // CRMUI-051: la excepción de ancho de un widget vive en el catálogo
    // (EntityProfileWidgetCatalog::spanFor()), nunca improvisada en el
    // markup; la vista sólo traduce ese dato a data-ds-widget-span.
    $layoutSpanAttr = static function (string $id): string {
        $span = \App\Layout\EntityProfileWidgetCatalog::spanFor($id);
        return $span !== null ? ' data-ds-widget-span="' . s($span) . '"' : '';
    };
    $prospectCompleteness = 0;
    foreach (['name', 'email', 'phone', 'dni', 'source', 'address'] as $profileField) {
        if (trim((string) ($detail[$profileField] ?? '')) !== '') {
            $prospectCompleteness += 17;
        }
    }
    $prospectCompleteness = min(100, $prospectCompleteness);
    $prospectDays = [];
    $prospectActivityTrend = [];
    $prospectTrendMap = [];
    foreach ($detail_interactions as $interactionRow) {
        $key = substr((string) ($interactionRow['created_at'] ?? ''), 0, 10);
        if ($key !== '') $prospectTrendMap[$key] = (int) ($prospectTrendMap[$key] ?? 0) + 1;
    }
    $prospectCursor = new DateTimeImmutable('-29 days');
    for ($prospectDay = 0; $prospectDay < 30; $prospectDay++) {
        $prospectKey = $prospectCursor->format('Y-m-d');
        $prospectDays[] = $prospectCursor->format('d/m');
        $prospectActivityTrend[] = (int) ($prospectTrendMap[$prospectKey] ?? 0);
        $prospectCursor = $prospectCursor->modify('+1 day');
    }
    // CRMUI-051: bandera real (antes de fallbacks tipo max(1, ...)) para
    // decidir si el widget dibuja la gráfica o el estado vacío de una línea.
    $prospectPulseHasData = $prospectCompleteness > 0 || count($detail_interactions) > 0 || count($detail_followups) > 0;
    $prospectMixHasData = count($detail_email_campaigns) > 0 || count($detail_interactions) > 0 || count($detail_followups) > 0;
    $prospectTaskChartHasData = ((int) ($detail_task_summary['pendientes'] ?? 0) + (int) ($detail_task_summary['completadas'] ?? 0) + count($detail_followups)) > 0;
    $prospectContactHasData = trim((string) ($detail['email'] ?? '')) !== '' || trim((string) ($detail['phone'] ?? '')) !== '' || trim((string) ($detail['dni'] ?? '')) !== '' || trim((string) ($detail['address'] ?? '')) !== '';
    $prospectFollowupChartHasData = (count($detail_interactions) + count($detail_followups) + (int) ($detail_task_summary['pendientes'] ?? 0)) > 0;

    $prospectHealthChart = ['type' => 'radialBar', 'height' => 170, 'series' => [$prospectCompleteness, min(100, count($detail_interactions) * 20), min(100, count($detail_followups) * 25)], 'labels' => ['Ficha', 'Actividad', 'Seguimiento'], 'plotOptions' => ['radialBar' => ['hollow' => ['size' => '28%']]], 'colors' => ['ramp']];
    $prospectActivityChart = ['type' => 'area', 'height' => 170, 'series' => [['name' => 'Interacciones', 'data' => $prospectActivityTrend], ['name' => 'Tareas', 'data' => array_fill(0, 30, (int) ($detail_task_summary['pendientes'] ?? 0))]], 'categories' => $prospectDays, 'stroke' => ['curve' => 'smooth', 'width' => [3, 2]], 'fill' => ['opacity' => [0.28, 0.1]], 'dataLabels' => ['enabled' => false], 'colors' => ['accent', 'neutral']];
    $prospectPipelineChart = ['type' => 'donut', 'height' => 170, 'series' => [max(1, count($detail_email_campaigns)), max(1, count($detail_interactions)), max(1, count($detail_followups))], 'labels' => ['Campañas', 'Interacciones', 'Seguimientos'], 'legend' => ['position' => 'bottom'], 'dataLabels' => ['enabled' => false], 'colors' => ['ramp']];
    $prospectTaskChart = ['type' => 'radar', 'height' => 170, 'series' => [['name' => 'Tareas', 'data' => [(int) ($detail_task_summary['pendientes'] ?? 0), (int) ($detail_task_summary['completadas'] ?? 0), count($detail_followups)]]], 'labels' => ['Pendientes', 'Completadas', 'Seguimientos'], 'dataLabels' => ['enabled' => true], 'stroke' => ['width' => 2], 'fill' => ['opacity' => 0.2], 'colors' => ['accent']];
    $prospectContactChart = ['type' => 'donut', 'height' => 170, 'series' => [trim((string) ($detail['email'] ?? '')) !== '' ? 1 : 0, trim((string) ($detail['phone'] ?? '')) !== '' ? 1 : 0, trim((string) ($detail['dni'] ?? '')) !== '' ? 1 : 0, trim((string) ($detail['address'] ?? '')) !== '' ? 1 : 0], 'labels' => ['Correo', 'Teléfono', 'Identidad', 'Dirección'], 'legend' => ['position' => 'bottom'], 'dataLabels' => ['enabled' => false], 'colors' => ['ramp']];
    $prospectFollowupChart = ['type' => 'bar', 'height' => 170, 'series' => [['name' => 'Volumen', 'data' => [count($detail_interactions), count($detail_followups), (int) ($detail_task_summary['pendientes'] ?? 0)]]], 'categories' => ['Actividad', 'Seguimientos', 'Tareas'], 'plotOptions' => ['bar' => ['borderRadius' => 5]], 'dataLabels' => ['enabled' => false], 'colors' => ['accent']];
    $prospectCampaignStatus = ['scheduled' => 0, 'sent' => 0, 'other' => 0];
    foreach ($detail_email_campaigns as $campaignMetric) {
        $campaignMetricStatus = strtolower((string) ($campaignMetric['status'] ?? 'other'));
        if (!isset($prospectCampaignStatus[$campaignMetricStatus])) $campaignMetricStatus = 'other';
        $prospectCampaignStatus[$campaignMetricStatus]++;
    }
    $prospectCampaignChartHasData = array_sum($prospectCampaignStatus) > 0;
    $prospectCampaignChart =['type' => 'donut', 'height' => 170, 'series' => [max(1, $prospectCampaignStatus['scheduled']), max(1, $prospectCampaignStatus['sent']), max(1, $prospectCampaignStatus['other'])], 'labels' => ['Programadas', 'Enviadas', 'Resto'], 'legend' => ['position' => 'bottom'], 'dataLabels' => ['enabled' => false], 'colors' => ['ramp']];
    ?>
    <?php if (in_array($prospect_tab, ['tareas', 'campanas_email'], true)): ?>
        <?php include __DIR__ . '/partials/profile_collection_styles.php'; ?>
    <?php endif; ?>
    <div
        class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6"
    >
        <span hidden data-workspace-breadcrumb-label="<?php echo s((string) ($detail['name'] ?? 'Lead')); ?>"></span>
        <?php ob_start(); ?>
            <button type="button" id="prospect-open-interaction-modal" data-prospect-interaction-open="1" class="<?php echo ui_button_classes('primary', 'md'); ?>"><span class="text-base leading-none" aria-hidden="true">+</span> Registrar interacción</button>
            <button type="button" id="prospect-open-media" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Medios</button>
            <button hx-get="router.php?view=prospectos&modo=lista<?php echo $list_context_suffix; ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Volver a prospectos</button>
        <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
        <?php
            $moduleHeroKey = 'prospectos';
            $moduleHeroTitle = 'Ficha Integral';
            $moduleHeroDescription = 'Lead 360 · ' . (string) ($detail['name'] ?? 'Lead');
            $moduleHeroSectionClass = 'prospect-profile-hero';
            $moduleHeroOnCanvas = true;
            include __DIR__ . '/partials/module_hero.php';
            unset($moduleHeroActionsHtml, $moduleHeroKey, $moduleHeroTitle, $moduleHeroDescription, $moduleHeroSectionClass, $moduleHeroOnCanvas);
        ?>
        <button
            type="button"
            id="prospect-open-activity-slideover"
            data-activity-title="Actividad rápida · <?php echo s((string) ($detail['name'] ?? 'Prospecto')); ?>"
            data-activity-url="router.php?view=prospectos&action=activity_quick&prospect_id=<?php echo (int) $detail_id; ?>"
            data-activity-key="prospect"
            data-activity-id="<?php echo (int) $detail_id; ?>"
            onclick="if (window.crmOpenProspectActivityQuick) { window.crmOpenProspectActivityQuick(this); } else if (window.crmOpenActivityQuickFromButton) { window.crmOpenActivityQuickFromButton(this); }"
            class="hidden"
        >Actividad rápida</button>
        <section id="prospect-360-tabs" class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <?php
                /*
                 * PISTA HUNDIDA Y SELECCIONADA ELEVADA, el precedente de
                 * `views/notas.php`.
                 *
                 * Estas pestañas se migraron a la forma `chip`, que no marca el
                 * seleccionado con contraste suficiente cuando el marcado no
                 * aporta geometría: medido sobre el markup real, el activo pasó
                 * de `rgb(47,99,217)` con texto blanco y radio de 6px a
                 * `rgb(234,241,255)` con texto oscuro y sin radio, frente a un
                 * inactivo de `rgb(233,238,245)`. Cinco puntos de diferencia en
                 * un canal: dos grises indistinguibles donde antes había una
                 * pestaña azul sólida.
                 *
                 * La forma correcta aquí es `segment`, que existe justo para
                 * esto y sólo admite un seleccionado a la vez. La pista la pinta
                 * el CONTENEDOR y la geometría vive en el marcado -la primitiva
                 * no las declara-, así que ambas se escriben aquí copiando el
                 * patrón de Notas en vez de inventar otro.
                 */
            ?>
            <div class="ui-selectable-track inline-flex min-h-10 max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle">
                <?php foreach ($prospect_tabs as $prospect_tab_id => $prospect_tab_label): ?>
                    <?php $is_active_prospect_tab = $prospect_tab === $prospect_tab_id; ?>
                    <button
                        hx-get="router.php?view=prospecto_ficha&id=<?php echo (int) $detail_id; ?>&tab=<?php echo urlencode($prospect_tab_id); ?><?php echo $list_context_suffix; ?>"
                        hx-push-url="admin.php?view=prospecto_ficha&id=<?php echo (int) $detail_id; ?>&tab=<?php echo urlencode($prospect_tab_id); ?><?php echo $list_context_suffix; ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        <?php echo ui_selected_attribute($is_active_prospect_tab, 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-8 shrink-0 items-center justify-center rounded-md px-4 font-display text-sm uppercase tracking-tight transition-all"
                    ><?php echo s($prospect_tab_label); ?></button>
                <?php endforeach; ?>
            </div>
            <?php if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')): ?>
                <div id="prospect-360-tabs-hook" class="mt-3 flex items-center gap-2 overflow-x-auto no-scrollbar">
                    <?php $gestor_modulos->do_hook('prospect_360_tabs', $detail_id, $detail, $prospect_tab); ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="hidden" aria-hidden="true">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Historial de cambios</h3>
                <span class="label-mono text-[10px] text-secondary">Snapshots: <?php echo (int) count($prospectSnapshots); ?></span>
            </div>
            <?php if (empty($prospectSnapshots)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin snapshots todavía.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($prospectSnapshots as $snapshot): ?>
                        <?php $diffCount = is_array($snapshot['diff'] ?? null) ? count($snapshot['diff']) : 0; ?>
                        <article class="p-3 rounded-md border border-secondary/15 bg-neutral/30 flex flex-col md:flex-row md:items-center md:justify-between gap-2">
                            <p class="label-mono text-[10px] text-primary">
                                <?php echo s((string) ($snapshot['created_at'] ?? '')); ?>
                                · <?php echo s((string) ($snapshot['actor_label'] ?? 'sistema')); ?>
                                · cambios: <?php echo (int) $diffCount; ?>
                            </p>
                            <form
                                hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?><?php echo $list_context_suffix; ?>&action=revert_snapshot"
                                hx-target="#main-content"
                                hx-swap="innerHTML"
                                hx-confirm="¿Revertir este prospecto al estado de este snapshot?"
                            >
                                <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                                <input type="hidden" name="snapshot_id" value="<?php echo (int) ($snapshot['id'] ?? 0); ?>">
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Revertir</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($prospect_tab === 'vista_general'): ?>
        <style>
            #prospect-profile-shell { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 1fr); align-items: start; }
            #prospect-profile-sidebar { border-color: color-mix(in srgb, var(--color-tertiary) 34%, transparent); background: linear-gradient(155deg, color-mix(in srgb, var(--color-tertiary) 18%, var(--color-surface)) 0%, color-mix(in srgb, var(--color-tertiary) 6%, var(--color-surface)) 52%, var(--color-surface) 100%); box-shadow: inset 4px 0 0 var(--color-tertiary), 0 16px 38px -30px color-mix(in srgb, var(--color-primary) 38%, transparent); }
            #prospect-context-rail { display: none; min-width: 0; }
            @media (min-width: 1280px) {
                #prospect-profile-shell { grid-template-columns: 18rem minmax(0, 1fr) 2.75rem; transition: grid-template-columns .26s ease; }
                #prospect-profile-shell.is-context-open { grid-template-columns: 18rem minmax(0, 1fr) minmax(20rem, 25vw); }
                #prospect-context-rail { display: flex; position: sticky; top: 1rem; min-height: 34rem; overflow: hidden; border: 1px solid color-mix(in srgb, var(--color-tertiary) 24%, transparent); border-radius: var(--radius-lg, .5rem); background: var(--color-surface); box-shadow: 0 16px 38px -30px color-mix(in srgb, var(--color-primary) 38%, transparent); }
                #prospect-context-rail .prospect-context-tab { flex: 0 0 2.75rem; display: flex; writing-mode: vertical-rl; align-items: center; justify-content: center; border: 0; border-right: 1px solid color-mix(in srgb, var(--color-tertiary) 20%, transparent); background: color-mix(in srgb, var(--color-tertiary) 12%, var(--color-surface)); color: var(--color-tertiary); cursor: pointer; }
                #prospect-context-rail .prospect-context-panel { display: none; min-width: 0; flex: 1; max-height: calc(100vh - 7rem); overflow: auto; }
                #prospect-profile-shell.is-context-open #prospect-context-rail .prospect-context-panel { display: block; }
                #prospect-profile-shell.is-context-open #prospect-context-rail .prospect-context-tab { writing-mode: horizontal-tb; flex-basis: auto; width: 100%; min-height: 2.75rem; border-right: 0; border-bottom: 1px solid color-mix(in srgb, var(--color-tertiary) 20%, transparent); }
                #prospect-profile-shell.is-context-open #prospect-context-rail { display: block; }
            }
        </style>
        <div id="prospect-profile-shell">
        <aside id="prospect-profile-sidebar" class="rounded-lg border p-5 space-y-5 xl:sticky xl:top-4">
            <div class="flex items-start justify-between gap-3">
                <?php
                $commercialIdentityEntityType = 'prospect';
                $commercialIdentityRow = $detail;
                $commercialIdentitySize = 72;
                $commercialIdentityClass = 'h-14 w-14 shrink-0 rounded-lg border border-tertiary/25 object-cover bg-surface';
                $commercialIdentityAlt = 'Avatar de ' . (string) ($detail['name'] ?? 'prospecto');
                include __DIR__ . '/partials/commercial_identity_avatar.php';
                unset($commercialIdentityEntityType, $commercialIdentityRow, $commercialIdentitySize, $commercialIdentityClass, $commercialIdentityAlt);
                ?>
                <div class="min-w-0">
                    <p class="label-mono text-[10px] text-tertiary mb-2">PERFIL DE PROSPECTO</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight truncate"><?php echo s((string) ($detail['name'] ?? '')); ?></h3>
                </div>
                <span class="shrink-0 <?php echo ui_badge_classes($detail_type === 'empresa' ? 'indigo' : 'sky', 'soft', 'sm'); ?>"><?php echo $detail_type === 'empresa' ? 'EMPRESA' : ($detail_type === 'autonomo' ? 'AUTÓNOMO' : 'PERSONA'); ?></span>
            </div>
            <div class="flex items-center gap-1" data-pines-rating-group="1" data-rating-value="<?php echo (int) $prospect_profile_rating; ?>" data-rating-entity-type="prospect" data-rating-entity-id="<?php echo (int) $detail_id; ?>">
                <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" <?php echo ui_selected_attribute($prospect_profile_rating >= $i, 'pressed'); ?> class="w-5 h-5" data-star-value="<?php echo $i; ?>" title="Valoración <?php echo $i; ?>"><svg viewBox="0 0 20 20" fill="currentColor"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.176 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81H7.03a1 1 0 00.95-.69l1.07-3.292z"/></svg></button><?php endfor; ?>
            </div>
            <span class="<?php echo $detail_status_class; ?>"><?php echo s($detail_status_text); ?></span>
            <div class="space-y-3 border-y border-secondary/10 py-4 text-sm">
                <?php $prospectPhoneLink = preg_replace('/\D+/', '', (string) ($detail['phone'] ?? '')); ?>
                <p class="flex gap-3 text-primary"><span class="w-6 text-tertiary">◷</span><?php if ($prospectPhoneLink !== ''): ?><a href="https://wa.me/<?php echo s($prospectPhoneLink); ?>" target="_blank" rel="noopener" title="Abrir conversación de WhatsApp" class="hover:text-tertiary hover:underline"><?php echo s((string) $detail['phone']); ?></a><?php else: ?><span>Sin teléfono</span><?php endif; ?></p>
                <p class="flex gap-3 text-primary break-all"><span class="w-6 text-tertiary">@</span><?php if (trim((string) ($detail['email'] ?? '')) !== ''): ?><a href="mailto:<?php echo s((string) $detail['email']); ?>" title="Enviar correo" class="hover:text-tertiary hover:underline"><?php echo s((string) $detail['email']); ?></a><?php else: ?><span>Sin correo</span><?php endif; ?></p>
                <p class="flex gap-3 text-secondary"><span class="w-6 text-amber-600">#</span><?php if (trim((string) ($detail['dni'] ?? '')) !== ''): ?><button type="button" data-copy-prospect-id="<?php echo s((string) $detail['dni']); ?>" title="Copiar DNI / ID" class="text-left hover:text-tertiary hover:underline"><?php echo s((string) $detail['dni']); ?></button><?php else: ?><span>Sin DNI / ID</span><?php endif; ?></p>
            </div>
            <div><p class="label-mono text-[10px] text-secondary mb-2">ETIQUETAS</p><div class="flex flex-wrap gap-1"><?php if (empty($detail_labels)): ?><span class="label-mono text-[9px] text-secondary">Sin etiquetas.</span><?php else: foreach ($detail_labels as $detail_label): echo ui_render_label_dot((string) ($detail_label['name'] ?? ''), (string) ($detail_label['color'] ?? ''), 'sm'); endforeach; endif; ?></div></div>
            <div class="grid grid-cols-4 gap-2">
                <button type="button" id="prospect-sidebar-context" title="Datos adicionales" aria-label="Datos adicionales" class="h-10 rounded-md border border-secondary/20 text-tertiary">☰</button>
                <button type="button" id="prospect-sidebar-media" title="Medios" aria-label="Medios" class="<?php echo ui_button_classes('secondary', 'md'); ?>">◫</button>
                <button type="button" id="prospect-sidebar-edit" title="Editar prospecto" aria-label="Editar prospecto" hx-get="<?php echo s('router.php?view=prospectos&modo=lista&open_edit=' . (int) ($detail['id'] ?? 0) . $list_context_suffix); ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">✎</button>
                <?php if (($detail['status'] ?? '') !== 'convertido'): ?>
                    <form hx-post="<?php echo s('router.php?view=prospectos&action=convert' . $list_context_suffix); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Convertir este prospecto en cliente?">
                        <input type="hidden" name="id" value="<?php echo (int) ($detail['id'] ?? 0); ?>">
                        <button type="submit" title="Convertir a cliente" aria-label="Convertir a cliente" class="h-10 w-full rounded-md border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 hover:brightness-110 transition-all">
                            <svg class="w-4 h-4 mx-auto" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </aside>
        <!-- Cuerpo de la ficha: UN solo hijo de rejilla para la columna flexible.
             La rejilla declara tres columnas -barra lateral, cuerpo y carril de
             contexto-; sin este envoltorio la fila de herramientas ocupaba la
             columna del cuerpo y los widgets caian en la de 2.75rem. Mismo papel
             que `#client-profile-main` en views/partials/clientes/detalle.php. -->
        <div id="prospect-profile-main" class="min-w-0">
        <?php if (!empty($prospect_custom_groups)): ?>
            <?php
            /*
             * LOS CAMPOS DISENADOS EN LA ZONA, EN LA FICHA.
             *
             * Hasta aqui el prospecto era la unica de las cuatro superficies del
             * piloto que diseñaba campos y no los enseñaba fuera del modal: se
             * podian crear, rellenar y guardar, y despues no habia donde verlos.
             *
             * Va FUERA de `#prospect-profile-layout` a proposito, igual que en la
             * ficha de cliente: el catalogo de widgets (`EntityProfileWidgetCatalog`)
             * lo comparten las dos fichas bajo el mismo ambito `entity_profile`, asi
             * que dar de alta un widget nuevo cambiaria tambien la composicion
             * guardada de Clientes. Eso es otro lote.
             *
             * El renderizador es el mismo que usa la ficha de cliente: la seccion y
             * el orden salen de `groupBySection()`, no de este marcado.
             */
            $custom_field_profile_groups = $prospect_custom_groups;
            $custom_field_profile_values = $prospect_detail_custom_values;
            ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-5 mb-4">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Datos personalizados</h3>
                    <?php if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso') && $gestor_modulos->tienePermiso('crm_core', 'configuracion_campos.ver', isset($current_group_id) ? (int) $current_group_id : null)): ?>
                        <button
                            type="button"
                            hx-get="router.php?view=configuracion_campos&from=prospectos&entity_type=prospect"
                            hx-target="#main-content"
                            hx-push-url="admin.php?view=configuracion_campos&entity_type=prospect"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                        >Zona de campos</button>
                    <?php endif; ?>
                </div>
                <?php include __DIR__ . '/partials/custom_field_profile_values.php'; ?>
            </section>
        <?php endif; ?>
        <div class="flex items-center justify-end gap-2 -mb-1">
            <div class="flex" data-context-guide-slot></div>
            <?php include __DIR__ . '/partials/core_dashboard_grid_editor_unlimited.php'; ?>
        </div>
        <div id="prospect-profile-layout" data-ds-component="dashboard-layout" data-dashboard-layout-mode="selection" class="min-w-0">
        <div data-dashboard-layout-group="panel">
        <section data-layout-item="change_history" data-ds-surface="card" data-ds-widget-kind="list" data-ds-layout-profile="panel" class="min-w-0"<?php echo $layoutIsHidden('change_history'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Historial de cambios</p><p class="nxg-widget__meta">Snapshots: <?php echo (int) count($prospectSnapshots); ?></p></div>
            <?php if (empty($prospectSnapshots)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin snapshots todavía.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($prospectSnapshots as $snapshot): ?>
                        <?php $diffCount = is_array($snapshot['diff'] ?? null) ? count($snapshot['diff']) : 0; ?>
                        <article class="flex flex-col gap-2 rounded-md border border-secondary/15 bg-neutral/30 p-3 md:flex-row md:items-center md:justify-between"><p class="label-mono text-[10px] text-primary"><?php echo s((string) ($snapshot['created_at'] ?? '')); ?> · <?php echo s((string) ($snapshot['actor_label'] ?? 'sistema')); ?> · cambios: <?php echo (int) $diffCount; ?></p><form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?><?php echo $list_context_suffix; ?>&action=revert_snapshot" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Revertir este prospecto al estado de este snapshot?"><input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>"><input type="hidden" name="snapshot_id" value="<?php echo (int) ($snapshot['id'] ?? 0); ?>"><button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Revertir</button></form></article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
            $coreStateEmptyProspect = static function (string $message): void {
                $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => $message, 'class' => 'core-state--compact'];
                include __DIR__ . '/partials/core_state.php';
            };
        ?>
        <section data-layout-item="conversion_pulse" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('conversion_pulse'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Pulso de conversión</p><p class="nxg-widget__meta">FICHA: <?php echo (int) $prospectCompleteness; ?>%</p></div>
            <?php if ($prospectPulseHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($prospectHealthChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: $coreStateEmptyProspect('Sin datos suficientes para calcular el pulso de conversión.'); endif; ?>
        </section>
        <section data-layout-item="conversion_activity" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel"<?php echo $layoutSpanAttr('conversion_activity'); ?> class="min-w-0 space-y-3"<?php echo $layoutIsHidden('conversion_activity'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Actividad de captación</p><p class="nxg-widget__meta">ÚLTIMOS 30 DÍAS</p></div>
            <?php if (array_sum($prospectActivityTrend) === 0): ?>
                <?php $coreStateEmptyProspect('Sin actividad capturada en los últimos 30 días.'); ?>
            <?php else: ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($prospectActivityChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php endif; ?>
        </section>
        <section data-layout-item="conversion_mix" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('conversion_mix'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Mix comercial</p><p class="nxg-widget__meta">SEÑALES CRM</p></div>
            <?php if ($prospectMixHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($prospectPipelineChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: $coreStateEmptyProspect('Sin campañas, interacciones ni seguimientos para este prospecto.'); endif; ?>
        </section>
        <section data-layout-item="conversion_tasks" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('conversion_tasks'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Ritmo de seguimiento</p><p class="nxg-widget__meta">TAREAS Y ACCIONES</p></div>
            <?php if ($prospectTaskChartHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($prospectTaskChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: $coreStateEmptyProspect('Sin tareas ni seguimientos registrados para este prospecto.'); endif; ?>
        </section>
        <section data-layout-item="conversion_contact" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('conversion_contact'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Calidad de contacto</p><p class="nxg-widget__meta">DATOS VALIDABLES</p></div>
            <?php if ($prospectContactHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($prospectContactChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: $coreStateEmptyProspect('Sin datos de contacto registrados para este prospecto.'); endif; ?>
        </section>
        <section data-layout-item="conversion_followups" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('conversion_followups'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Carga comercial</p><p class="nxg-widget__meta">EN VIVO</p></div>
            <?php if ($prospectFollowupChartHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($prospectFollowupChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: $coreStateEmptyProspect('Sin carga comercial registrada para este prospecto.'); endif; ?>
        </section>
        <section data-layout-item="conversion_campaigns" data-ds-surface="card" data-ds-widget-kind="chart" data-ds-layout-profile="panel" class="min-w-0 space-y-3"<?php echo $layoutIsHidden('conversion_campaigns'); ?>>
            <div class="nxg-widget__head"><p class="nxg-widget__title">Impacto de campañas</p><p class="nxg-widget__meta">POR ESTADO</p></div>
            <?php if ($prospectCampaignChartHasData): ?>
                <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($prospectCampaignChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
            <?php else: $coreStateEmptyProspect('Sin campañas de email con estado registrado.'); endif; ?>
        </section>
        <?php if ($detailDocumentsHasAny): ?>
        <section data-layout-item="documents" data-ds-surface="card" data-ds-widget-kind="module" data-ds-layout-profile="panel"<?php echo $layoutSpanAttr('documents'); ?> class="min-w-0" style="border:0;background:transparent;box-shadow:none;padding:0;"<?php echo $layoutIsHidden('documents'); ?>>
            <?php
            $entityDocumentsEntityType = 'prospect';
            $entityDocumentsEntityId = (int) $detail_id;
            $entityDocumentsGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
            $entityDocumentsMailActionBase = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id;
            include __DIR__ . '/partials/entity_documents_panel.php';
            ?>
        </section>
        <?php endif; ?>
        </div>

        <!-- Soporte interno para las acciones del sidebar y Datos adicionales.
             Ya no forma parte de la cuadrícula del perfil para no duplicar la operativa. -->
        <div class="hidden" aria-hidden="true">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Registro de Interacciones</h3>
            <?php if (isset($prospect_action_result) && is_array($prospect_action_result) && (($prospect_action_result['result_type'] ?? '') === 'interaction_to_task')): ?>
                <?php if (($prospect_action_result['ok'] ?? false) === true): ?>
                    <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2">
                        <p class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($prospect_action_result['message'] ?? 'Interacción convertida en tarea.')); ?></p>
                    </div>
                <?php else: ?>
                    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2">
                        <p class="label-mono text-[10px] text-red-700"><?php echo s((string) ($prospect_action_result['error'] ?? 'No se pudo convertir la interacción en tarea.')); ?></p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <div class="xl:col-span-2 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-5 gap-2" id="prospect-interactions-filters">
                <select data-filter="type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Tipo: todos</option>
                    <option value="llamada">Llamada</option>
                    <option value="email">Email</option>
                    <option value="reunion">Reunión</option>
                    <option value="visita">Visita</option>
                    <option value="chat">Chat</option>
                    <option value="otro">Otro</option>
                </select>
                <select data-filter="outcome" data-core-select data-core-select-search="false" data-core-select-placeholder="Resultado" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Resultado: todos</option>
                    <option value="contactado">Contactado</option>
                    <option value="sin_respuesta">Sin respuesta</option>
                    <option value="positivo">Positivo</option>
                    <option value="neutral">Neutral</option>
                    <option value="negativo">Negativo</option>
                    <option value="pendiente">Pendiente</option>
                </select>
                <input data-filter="search" type="text" placeholder="Buscar en resumen..." class="<?php echo ui_field_classes('text'); ?>">
                <input data-filter="from" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                <input data-filter="to" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
            </div>
            <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
                <input type="checkbox" data-filter="pending" class="<?php echo ui_field_classes('choice'); ?>">
                Solo pendientes
            </label>
            <?php if (empty($detail_interactions)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin interacciones registradas.</p>
            <?php else: ?>
                <div class="space-y-2 max-h-[340px] overflow-auto pr-1" id="prospect-interactions-list">
                    <?php foreach ($detail_interactions as $row): ?>
                        <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40 space-y-2" data-interaction-item="1" data-type="<?php echo s((string) ($row['interaction_type'] ?? '')); ?>" data-outcome="<?php echo s((string) ($row['outcome'] ?? '')); ?>" data-search="<?php echo s(mb_strtolower((string) (($row['summary'] ?? '') . ' ' . ($row['next_step'] ?? '')), 'UTF-8')); ?>" data-date="<?php echo s(substr((string) ($row['created_at'] ?? ''), 0, 10)); ?>" data-pending="<?php echo ((string) ($row['outcome'] ?? '') === 'pendiente' || trim((string) ($row['next_step'] ?? '')) !== '') ? '1' : '0'; ?>">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>"><?php echo s((string) ($row['interaction_type'] ?? 'general')); ?></span>
                                    <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>"><?php echo s((string) ($row['outcome'] ?? 'pendiente')); ?></span>
                                </div>
                                <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=delete_interaction<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML">
                                    <input type="hidden" name="interaction_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                    <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Eliminar</button>
                                </form>
                            </div>
                            <p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) ($row['summary'] ?? '')); ?></p>
                            <?php if (trim((string) ($row['next_step'] ?? '')) !== ''): ?>
                                <p class="label-mono text-[9px] text-secondary">Siguiente paso: <?php echo s((string) ($row['next_step'] ?? '')); ?></p>
                            <?php endif; ?>
                            <p class="label-mono text-[9px] text-secondary">
                                <?php echo s((string) (($row['user_name'] ?? '') !== '' ? $row['user_name'] : 'Sistema')); ?>
                                · <?php echo s((string) ($row['created_at'] ?? '')); ?>
                                <?php if (!empty($row['next_step_at'])): ?>
                                    · Próxima fecha: <?php echo s((string) $row['next_step_at']); ?>
                                <?php endif; ?>
                            </p>
                            <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=interaction_to_task<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="interaction_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                                <button type="submit" class="px-3 py-1 rounded-md border border-tertiary/30 text-tertiary label-mono text-[9px] hover:bg-tertiary/10 transition-all">Convertir en tarea</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=add_interaction<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Tipo</label>
                    <select name="interaction_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="llamada">Llamada</option>
                        <option value="email">Email</option>
                        <option value="reunion">Reunión</option>
                        <option value="visita">Visita</option>
                        <option value="chat">Chat</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Resultado</label>
                    <select name="outcome" data-core-select data-core-select-search="false" data-core-select-placeholder="Resultado" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="contactado">Contactado</option>
                        <option value="sin_respuesta">Sin respuesta</option>
                        <option value="positivo">Positivo</option>
                        <option value="neutral">Neutral</option>
                        <option value="negativo">Negativo</option>
                        <option value="pendiente">Pendiente</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Resumen</label>
                    <textarea name="summary" rows="3" required placeholder="Detalle de la conversación..." class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Siguiente paso</label>
                    <input type="text" name="next_step" placeholder="Ej: enviar propuesta, volver a contactar..." class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Fecha siguiente paso (opcional)</label>
                    <input type="text" name="next_step_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Próximo paso" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Origen</label>
                    <select name="source" data-core-select data-core-select-search="false" data-core-select-placeholder="Origen" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="manual">Manual</option>
                        <option value="ai">IA</option>
                        <option value="sistema">Sistema</option>
                    </select>
                </div>
                <div class="md:col-span-2 flex justify-end">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar interacción</button>
                </div>
            </form>
            </div>
            <aside class="border border-secondary/15 rounded-md bg-neutral/30 p-3 space-y-3">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Próximos Seguimientos</h4>
                <?php if (empty($detail_followups)): ?>
                    <p class="label-mono text-[10px] text-secondary">No hay seguimientos con fecha.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($detail_followups as $fu): ?>
                            <?php
                            $ts = strtotime((string) ($fu['next_step_at'] ?? ''));
                            $now = time();
                            $dayDiff = $ts !== false ? floor(($ts - $now) / 86400) : 9999;
                            $chipClass = ui_badge_classes('info', 'soft', 'sm');
                            $chipLabel = 'Próximo';
                            if ($ts !== false && $ts < $now) {
                                $chipClass = ui_badge_classes('danger', 'soft', 'sm');
                                $chipLabel = 'Vencido';
                            } elseif ($dayDiff === 0.0) {
                                $chipClass = ui_badge_classes('warning', 'soft', 'sm');
                                $chipLabel = 'Hoy';
                            }
                            ?>
                            <article class="p-2 rounded-md border border-secondary/15 bg-surface/70 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="<?php echo s($chipClass); ?>"><?php echo s($chipLabel); ?></span>
                                    <span class="label-mono text-[9px] text-secondary"><?php echo s((string) ($fu['next_step_at'] ?? '')); ?></span>
                                </div>
                                <p class="text-xs text-primary"><?php echo s((string) ($fu['next_step'] ?? $fu['summary'] ?? 'Seguimiento')); ?></p>
                                <div class="flex flex-wrap gap-1">
                                    <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=complete_interaction_followup<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML">
                                        <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                        <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                                        <button type="submit" class="px-2 py-1 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[9px] hover:bg-emerald-500/10">Hecho</button>
                                    </form>
                                    <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=postpone_interaction<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML">
                                        <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                        <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                                        <input type="hidden" name="days" value="1">
                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">+1d</button>
                                    </form>
                                    <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=postpone_interaction<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML">
                                        <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                        <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                                        <input type="hidden" name="days" value="3">
                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">+3d</button>
                                    </form>
                                </div>
                                <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=interaction_to_task<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML">
                                    <input type="hidden" name="interaction_id" value="<?php echo (int) ($fu['id'] ?? 0); ?>">
                                    <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>">
                                    <button type="submit" class="px-2 py-1 rounded-md border border-tertiary/30 text-tertiary label-mono text-[9px] hover:bg-tertiary/10 transition-all">Pasar a tarea</button>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </aside>
            </div>
            <template id="prospect-activity-slideover-template">
                <div class="space-y-4">
                    <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
                        <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Notas comerciales</h4>
                        <p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) ($detail['notes'] ?: 'Sin notas registradas.')); ?></p>
                    </section>
                    <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
                        <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Últimas interacciones</h4>
                        <?php if (empty($detail_interactions)): ?>
                            <p class="label-mono text-[10px] text-secondary">Sin interacciones registradas.</p>
                        <?php else: ?>
                            <div class="space-y-2">
                                <?php foreach (array_slice($detail_interactions, 0, 6) as $row): ?>
                                    <article class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                                        <div class="flex items-center gap-1 mb-1">
                                            <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>"><?php echo s((string) ($row['interaction_type'] ?? 'general')); ?></span>
                                            <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>"><?php echo s((string) ($row['outcome'] ?? 'pendiente')); ?></span>
                                        </div>
                                        <p class="text-xs text-primary whitespace-pre-line"><?php echo s((string) ($row['summary'] ?? '')); ?></p>
                                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($row['created_at'] ?? '')); ?></p>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                    <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
                        <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Seguimiento pendiente</h4>
                        <?php if (empty($detail_followups)): ?>
                            <p class="label-mono text-[10px] text-secondary">No hay seguimientos con fecha.</p>
                        <?php else: ?>
                            <ul class="space-y-2">
                                <?php foreach (array_slice($detail_followups, 0, 6) as $fu): ?>
                                    <li class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                                        <p class="text-xs text-primary"><?php echo s((string) ($fu['next_step'] ?? $fu['summary'] ?? 'Seguimiento')); ?></p>
                                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($fu['next_step_at'] ?? '')); ?></p>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                    <div class="flex flex-wrap gap-2">
                        <button
                            hx-get="router.php?view=notas&modo=lista&prospect_id=<?php echo (int) ($detail['id'] ?? 0); ?>&crear=1"
                            hx-target="#main-content"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                        >Nueva nota</button>
                        <button
                            hx-get="router.php?view=notas&modo=lista&prospect_id=<?php echo (int) ($detail['id'] ?? 0); ?>"
                            hx-target="#main-content"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                        >Ver notas 360</button>
                    </div>
                </div>
            </template>
            <script>
            (() => {
                const root = document.getElementById('prospect-interactions-filters');
                const list = document.getElementById('prospect-interactions-list');
                if (!root || !list) return;
                const typeEl = root.querySelector('[data-filter="type"]');
                const outcomeEl = root.querySelector('[data-filter="outcome"]');
                const searchEl = root.querySelector('[data-filter="search"]');
                const fromEl = root.querySelector('[data-filter="from"]');
                const toEl = root.querySelector('[data-filter="to"]');
                const pendingEl = root.querySelector('[data-filter="pending"]');
                const items = Array.from(list.querySelectorAll('[data-interaction-item="1"]'));
                const apply = () => {
                    const t = String(typeEl?.value || '').trim().toLowerCase();
                    const o = String(outcomeEl?.value || '').trim().toLowerCase();
                    const q = String(searchEl?.value || '').trim().toLowerCase();
                    const from = String(fromEl?.value || '').trim();
                    const to = String(toEl?.value || '').trim();
                    const onlyPending = !!pendingEl?.checked;
                    items.forEach((it) => {
                        const itType = String(it.getAttribute('data-type') || '').toLowerCase();
                        const itOutcome = String(it.getAttribute('data-outcome') || '').toLowerCase();
                        const itSearch = String(it.getAttribute('data-search') || '').toLowerCase();
                        const itDate = String(it.getAttribute('data-date') || '').trim();
                        const itPending = String(it.getAttribute('data-pending') || '0') === '1';
                        const matchDateFrom = from === '' || (itDate !== '' && itDate >= from);
                        const matchDateTo = to === '' || (itDate !== '' && itDate <= to);
                        const matchPending = !onlyPending || itPending;
                        const visible = (t === '' || itType === t) && (o === '' || itOutcome === o) && (q === '' || itSearch.includes(q)) && matchDateFrom && matchDateTo && matchPending;
                        it.classList.toggle('hidden', !visible);
                    });
                };
                [typeEl, outcomeEl, searchEl, fromEl, toEl, pendingEl].forEach((el) => {
                    if (!el) return;
                    el.addEventListener('input', apply);
                    el.addEventListener('change', apply);
                });
                if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
                    window.requestAnimationFrame(() => window.CoreSelect.mount(root));
                }
                apply();
            })();
            (() => {
                const openMediaBtn = document.getElementById('prospect-open-media');
                if (!openMediaBtn) return;
                openMediaBtn.addEventListener('click', () => {
                    if (typeof window.coreOpenMediaPicker === 'function') {
                        window.coreOpenMediaPicker({
                            entityType: 'prospect',
                            entityId: <?php echo (int) $detail_id; ?>,
                            contextTitle: 'Prospecto #<?php echo (int) $detail_id; ?>',
                            targetInputId: '',
                            targetLabelId: ''
                        });
                        return;
                    }
                    window.crmNotify ? window.crmNotify('No se pudo abrir Medios en este momento.', 'error') : null;
                });
            })();
            (() => {
                const openBtn = document.getElementById('prospect-open-activity-slideover');
                const prospectId = <?php echo (int) $detail_id; ?>;
                const prospectName = <?php echo json_encode((string) ($detail['name'] ?? 'Prospecto'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                if (!openBtn) return;
                const loadQuickActivityHtml = async () => {
                    const rsp = await fetch('router.php?view=prospectos&action=activity_quick&prospect_id=' + encodeURIComponent(String(prospectId)), {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const html = await rsp.text();
                    if (!rsp.ok) throw new Error('No se pudo cargar la actividad rápida.');
                    return html;
                };
                const openQuickActivity = async () => {
                    if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function') return;
                    openBtn.disabled = true;
                    const prevLabel = openBtn.innerHTML;
                    openBtn.textContent = 'Cargando...';
                    window.CorePines.openSlideover({
                        title: 'Actividad rápida · ' + String(prospectName || 'Prospecto'),
                        html: '<div class="p-3 label-mono text-[10px] text-secondary">Cargando actividad...</div>'
                    });
                    try {
                        const slideoverRoot = document.getElementById('core-pines-slideover-root');
                        if (slideoverRoot instanceof HTMLElement) {
                            slideoverRoot.dataset.prospectActivityOpen = '1';
                            slideoverRoot.dataset.prospectActivityId = String(prospectId);
                        }
                        const html = await loadQuickActivityHtml();
                        const bodyNode = document.querySelector('#core-pines-slideover-root [data-core-pines-slideover-body="1"]');
                        if (bodyNode instanceof HTMLElement) {
                            bodyNode.innerHTML = html;
                            if (window.htmx && typeof window.htmx.process === 'function') {
                                window.htmx.process(bodyNode);
                            }
                        }
                    } catch (_) {
                        const bodyNode = document.querySelector('#core-pines-slideover-root [data-core-pines-slideover-body="1"]');
                        if (bodyNode instanceof HTMLElement) {
                            bodyNode.innerHTML = '<div class="rounded-md border border-red-500/30 bg-red-500/10 p-3"><p class="label-mono text-[10px] text-red-700">No se pudo cargar la actividad rápida.</p></div>';
                        }
                    } finally {
                        openBtn.innerHTML = prevLabel;
                        openBtn.disabled = false;
                    }
                };
                const refreshQuickActivityIfOpen = async () => {
                    const slideoverRoot = document.getElementById('core-pines-slideover-root');
                    if (!(slideoverRoot instanceof HTMLElement)) return;
                    if (slideoverRoot.classList.contains('hidden')) return;
                    if (slideoverRoot.dataset.prospectActivityOpen !== '1') return;
                    if (slideoverRoot.dataset.prospectActivityId !== String(prospectId)) return;
                    try {
                        const html = await loadQuickActivityHtml();
                        const bodyNode = slideoverRoot.querySelector('[data-core-pines-slideover-body="1"]');
                        if (bodyNode instanceof HTMLElement) {
                            bodyNode.innerHTML = html;
                            if (window.htmx && typeof window.htmx.process === 'function') {
                                window.htmx.process(bodyNode);
                            }
                        }
                    } catch (_) {}
                };
                window.crmOpenProspectActivityQuick = function () {
                    void openQuickActivity();
                };
                openBtn.addEventListener('click', () => { void openQuickActivity(); });
                if (!window.__prospectQuickActivityRefreshBound) {
                    window.__prospectQuickActivityRefreshBound = true;
                    document.body?.addEventListener('htmx:afterRequest', (event) => {
                        const detail = event?.detail || {};
                        const xhr = detail.xhr || null;
                        const ok = detail.successful !== false && xhr && xhr.status >= 200 && xhr.status < 300;
                        if (!ok) return;
                        const requestConfig = detail.requestConfig || {};
                        const path = String(requestConfig.path || '');
                        if (path.indexOf('view=prospectos') === -1) return;
                        const hotActions = [
                            'action=add_interaction',
                            'action=delete_interaction',
                            'action=interaction_to_task',
                            'action=complete_interaction_followup',
                            'action=postpone_interaction',
                            'action=update'
                        ];
                        if (!hotActions.some((token) => path.indexOf(token) !== -1)) return;
                        void refreshQuickActivityIfOpen();
                    });
                }
                
            })();
            </script>
        </div>

        </div>
        </div>
        <script data-fragment-script="prospect-profile-selection-v1">
        (() => {
            const id = 'prospect-profile-layout';
            const mount = () => window.CoreDashboardGrid.mountSelection({
                containerId: id,
                scope: 'entity_profile',
                scopeEntityId: 0,
                layoutVersion: 1,
                allowReplace: true,
                labels: <?php echo json_encode($layoutItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                defaultVisibleIds: <?php echo json_encode($layoutActiveIds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            });
            if (!document.getElementById(id)) return;
            window.CRMAssetLoader
                ? window.CRMAssetLoader.load('dashboardGrid').then(mount).catch((error) => {
                    console.error('[Prospect profile grid]', error);
                })
                : mount();
        })();
        </script>
        <aside id="prospect-context-rail" aria-label="Datos adicionales del prospecto">
            <button type="button" class="prospect-context-tab label-mono text-[10px] uppercase tracking-widest" aria-expanded="false">Datos adicionales</button>
            <div class="prospect-context-panel">
                <div class="flex items-center justify-end border-b border-secondary/10 px-3 py-2">
                    <button type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?> prospect-context-refresh">ACTUALIZAR</button>
                    <button type="button" class="prospect-context-close ml-2 text-secondary hover:text-primary" aria-label="Cerrar datos adicionales">×</button>
                </div>
                <div class="p-3" id="prospect-context-content" hx-get="router.php?view=prospectos&action=activity_quick&prospect_id=<?php echo (int) $detail_id; ?>" hx-trigger="load" hx-swap="innerHTML">
                    <p class="label-mono text-[10px] text-secondary">Cargando contexto...</p>
                </div>
            </div>
        </aside>
        </div>
        <?php endif; ?>
        <?php if ($prospect_tab !== 'vista_general'): ?>
            <?php if ($prospect_tab === 'tareas'): ?>
                <?php
                $profile_pagination_page = $profile_page;
                $profile_pagination_pages = max(1, (int) ceil(max(1, (int) ($detail_task_summary['total'] ?? 0)) / $profile_page_size));
                $profile_pagination_total = (int) ($detail_task_summary['total'] ?? 0);
                $profile_pagination_items = count($detail_tasks);
                $profile_pagination_per_page = $profile_page_size;
                $profile_pagination_label = 'tareas';
                $profile_pagination_base_url = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id . '&tab=tareas' . $list_context_suffix;
                ?>
                <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Tareas vinculadas</h3>
                        <span class="label-mono text-[10px] text-secondary">Total: <?php echo (int) ($detail_task_summary['total'] ?? 0); ?></span>
                    </div>
                    <div class="flex flex-wrap gap-2 mb-4">
                        <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Pendientes: <?php echo (int) ($detail_task_summary['pendientes'] ?? 0); ?></span>
                        <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Completadas: <?php echo (int) ($detail_task_summary['completadas'] ?? 0); ?></span>
                        <a href="router.php?view=tareas&modo=lista&prospect_id=<?php echo (int) $detail_id; ?>" hx-get="router.php?view=tareas&modo=lista&prospect_id=<?php echo (int) $detail_id; ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?> ml-auto">Abrir módulo Tareas →</a>
                    </div>
                    <?php if (empty($detail_tasks)): ?>
                        <p class="label-mono text-[10px] text-secondary">No hay tareas vinculadas a este prospecto.</p>
                    <?php else: ?>
                        <div class="space-y-2">
                            <?php foreach ($detail_tasks as $task): ?>
                                <?php
                                $taskStatus = strtolower((string) ($task['status'] ?? 'pendiente'));
                                $taskDone = in_array($taskStatus, ['completada', 'realizada'], true);
                                $taskDueAt = trim((string) ($task['due_at'] ?? ''));
                                $taskDueTs = $taskDueAt !== '' ? strtotime($taskDueAt) : false;
                                $taskIsOverdue = !$taskDone && $taskDueTs !== false && $taskDueTs < strtotime('today');
                                $taskIsToday = !$taskDone && $taskDueTs !== false && date('Y-m-d', $taskDueTs) === date('Y-m-d');
                                $taskColor = profile_collection_color('task', $taskIsToday ? 'hoy' : $taskStatus, $taskIsOverdue);
                                ?>
                                <article class="profile-collection-card rounded-md border p-3 pl-5" style="--profile-collection-color:<?php echo s($taskColor); ?>">
                                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                                        <div class="min-w-0">
                                            <p class="profile-collection-title text-sm font-semibold <?php echo $taskDone ? 'text-secondary line-through' : ''; ?>"><?php echo s((string) ($task['title'] ?? 'Tarea')); ?></p>
                                            <p class="label-mono text-[9px] text-secondary">Vence: <?php echo s($taskDueAt !== '' ? $taskDueAt : 'Sin fecha'); ?></p>
                                        </div>
                                        <span class="profile-collection-badge shrink-0 self-start rounded-md border px-2 py-0.5 label-mono text-[9px] md:self-center"><?php echo s((string) ($task['status'] ?? 'pendiente')); ?></span>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php include __DIR__ . '/partials/profile_pagination.php'; ?>
                    <?php unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url); ?>
                </section>
            <?php elseif ($prospect_tab === 'notas'): ?>
                <?php
                $profile_activity_as_tab = true;
                $profile_activity_mode = 'notes';
                $profile_activity_entity_type = 'prospect';
                $profile_activity_entity_id = (int) $detail_id;
                $profile_activity_entity_name = (string) ($detail['name'] ?? 'Lead');
                $profile_activity_notes = $detail_profile_activity_notes;
                $profile_activity_interactions = [];
                $profile_activity_items = $profileActivityService->buildTimeline($detail_profile_activity_notes, [], 25);
                $profile_activity_page = $profile_page;
                $profile_activity_page_size = $profile_page_size;
                $profile_activity_notes_total = $detail_profile_activity_notes_total;
                $profile_activity_interactions_total = 0;
                $profile_activity_pagination_url = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id . '&tab=notas' . $list_context_suffix;
                $profile_activity_note_url = 'router.php?view=notas&modo=lista&prospect_id=' . (int) $detail_id . '&crear=1';
                $profile_activity_interaction_target = '';
                include __DIR__ . '/partials/profile_activity_hub.php';
                unset($profile_activity_as_tab, $profile_activity_mode, $profile_activity_page, $profile_activity_page_size, $profile_activity_notes_total, $profile_activity_interactions_total, $profile_activity_pagination_url);
                ?>
            <?php elseif ($prospect_tab === 'interacciones'): ?>
                <?php
                $profile_activity_as_tab = true;
                $profile_activity_mode = 'interactions';
                $profile_activity_entity_type = 'prospect';
                $profile_activity_entity_id = (int) $detail_id;
                $profile_activity_entity_name = (string) ($detail['name'] ?? 'Lead');
                $profile_activity_notes = [];
                $profile_activity_interactions = $detail_profile_activity_interactions;
                $profile_activity_items = $profileActivityService->buildTimeline([], $detail_profile_activity_interactions, 25);
                $profile_activity_page = $profile_page;
                $profile_activity_page_size = $profile_page_size;
                $profile_activity_notes_total = 0;
                $profile_activity_interactions_total = $detail_profile_activity_interactions_total;
                $profile_activity_pagination_url = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id . '&tab=interacciones' . $list_context_suffix;
                $profile_activity_note_url = 'router.php?view=notas&modo=lista&prospect_id=' . (int) $detail_id . '&crear=1';
                $profile_activity_interaction_target = 'prospect-open-interaction-modal';
                include __DIR__ . '/partials/profile_activity_hub.php';
                unset($profile_activity_as_tab, $profile_activity_mode, $profile_activity_page, $profile_activity_page_size, $profile_activity_notes_total, $profile_activity_interactions_total, $profile_activity_pagination_url);
                ?>
            <?php elseif ($prospect_tab === 'tickets'): ?>
                <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div>
                            <p class="label-mono text-[10px] text-tertiary">SOPORTE</p>
                            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Tickets vinculados</h3>
                        </div>
                        <a href="router.php?view=tickets&modo=lista&prospect_id=<?php echo (int) $detail_id; ?><?php echo ((int) ($detail['converted_client_id'] ?? 0) > 0) ? '&client_id=' . (int) $detail['converted_client_id'] : ''; ?>" hx-get="router.php?view=tickets&modo=lista&prospect_id=<?php echo (int) $detail_id; ?><?php echo ((int) ($detail['converted_client_id'] ?? 0) > 0) ? '&client_id=' . (int) $detail['converted_client_id'] : ''; ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Abrir módulo Tickets →</a>
                    </div>
                    <?php if ($detail_tickets === []): ?>
                        <p class="label-mono text-[10px] text-secondary">No hay tickets vinculados a este prospecto.</p>
                    <?php else: ?>
                        <div class="divide-y divide-secondary/10 rounded-md border border-secondary/10">
                            <?php foreach ($detail_tickets as $ticket): ?>
                                <?php
                                $ticketStatus = strtolower(trim((string) ($ticket['status'] ?? 'closed')));
                                $ticketStatusText = [
                                    'open' => 'Nuevo',
                                    'answered_customer' => 'Respondió cliente',
                                    'answered_staff' => 'Respondido',
                                    'closed' => 'Cerrado',
                                ][$ticketStatus] ?? 'Cerrado';
                                $ticketStatusTone = [
                                    'open' => 'emerald',
                                    'answered_customer' => 'amber',
                                    'answered_staff' => 'indigo',
                                    'closed' => 'slate',
                                ][$ticketStatus] ?? 'slate';
                                $ticketUpdatedAt = trim((string) ($ticket['updated_at'] ?? $ticket['created_at'] ?? ''));
                                $ticketSubject = trim((string) ($ticket['subject'] ?? '')) ?: 'Sin asunto';
                                $ticketGuest = trim((string) ($ticket['guest_name'] ?? ''));
                                ?>
                                <article class="flex flex-col gap-3 px-4 py-4 md:flex-row md:items-center md:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="label-mono text-[9px] text-secondary">#<?php echo (int) ($ticket['id'] ?? 0); ?></span>
                                            <h4 class="min-w-0 break-words text-sm font-semibold text-primary"><?php echo s($ticketSubject); ?></h4>
                                        </div>
                                        <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 label-mono text-[9px] text-secondary">
                                            <?php if ($ticketUpdatedAt !== ''): ?><span>Actualizado: <?php echo s($ticketUpdatedAt); ?></span><?php endif; ?>
                                            <span><?php echo (int) ($ticket['message_count'] ?? 0); ?> mensajes</span>
                                            <?php if ($ticketGuest !== ''): ?><span>Remitente: <?php echo s($ticketGuest); ?></span><?php endif; ?>
                                        </p>
                                    </div>
                                    <span class="shrink-0 self-start <?php echo ui_badge_classes($ticketStatusTone, 'soft', 'sm'); ?> md:self-center"><?php echo s($ticketStatusText); ?></span>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <?php
                        $profile_pagination_page = $profile_page;
                        $profile_pagination_pages = $ticket_total_pages;
                        $profile_pagination_total = (int) ($detail_ticket_summary['total'] ?? 0);
                        $profile_pagination_items = count($detail_tickets);
                        $profile_pagination_per_page = $profile_page_size;
                        $profile_pagination_label = 'tickets';
                        $profile_pagination_base_url = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id . '&tab=tickets' . $list_context_suffix;
                        include __DIR__ . '/partials/profile_pagination.php';
                        unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url);
                        ?>
                    <?php endif; ?>
                </section>
            <?php elseif ($prospect_tab === 'correos'): ?>
                <?php
                $mailThreadsPanelEntityType = 'prospect';
                $mailThreadsPanelEntityId = (int) $detail_id;
                $mailThreadsPanelTitle = 'Correos del prospecto';
                $mailThreadsPanelDescription = 'Conversaciones enlazadas a este prospecto dentro del core operativo de correo.';
                $mailThreadsPanelActionBase = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id . '&tab=correos' . $list_context_suffix;
                $mailThreadsPanelLimit = 8;
                include __DIR__ . '/partials/entity_mail_threads_panel.php';
                ?>
            <?php elseif ($prospect_tab === 'campanas_email'): ?>
                <?php $campaign_pages = max(1, (int) ceil(max(1, $detail_email_campaigns_total) / $profile_page_size)); ?>
                <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                    <div class="flex items-center justify-between mb-4"><h3 class="font-display font-bold text-primary uppercase tracking-tight">Campañas Email</h3><span class="label-mono text-[10px] text-secondary">Coincidencia por filtros</span></div>
                    <p class="label-mono text-[9px] text-secondary mb-4">Campañas cuyos filtros de provincia/ciudad coinciden con este prospecto.</p>
                    <?php if (empty($detail_email_campaigns)): ?>
                        <p class="label-mono text-[10px] text-secondary">No hay campañas que incluyan a este prospecto por los filtros actuales.</p>
                    <?php else: ?>
                        <div class="space-y-2">
                            <?php foreach ($detail_email_campaigns as $campaign): ?>
                                <?php $campaign_status = strtolower((string) ($campaign['status'] ?? 'draft')); ?>
                                <?php $campaign_color = profile_collection_color('campaign', $campaign_status); ?>
                                <article class="profile-collection-card rounded-md border p-3 pl-5" style="--profile-collection-color:<?php echo s($campaign_color); ?>">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="profile-collection-title text-sm font-semibold"><?php echo s((string) ($campaign['subject'] ?? 'Campaña')); ?></p>
                                        <span class="profile-collection-badge shrink-0 rounded-md border px-2 py-0.5 label-mono text-[9px]"><?php echo s((string) ($campaign['status'] ?? 'draft')); ?></span>
                                    </div>
                                    <p class="label-mono text-[9px] text-secondary mt-1">Programada: <?php echo s((string) (($campaign['scheduled_at'] ?? '') !== '' ? $campaign['scheduled_at'] : 'No programada')); ?></p>
                                    <p class="label-mono text-[9px] text-secondary">Creada: <?php echo s((string) ($campaign['created_at'] ?? '')); ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <?php
                        $profile_pagination_page = $profile_page;
                        $profile_pagination_pages = $campaign_pages;
                        $profile_pagination_total = $detail_email_campaigns_total;
                        $profile_pagination_items = count($detail_email_campaigns);
                        $profile_pagination_per_page = $profile_page_size;
                        $profile_pagination_label = 'campañas';
                        $profile_pagination_base_url = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id . '&tab=campanas_email' . $list_context_suffix;
                        include __DIR__ . '/partials/profile_pagination.php';
                        unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url);
                        ?>
                    <?php endif; ?>
                </section>
            <?php elseif ($prospect_tab === 'documentos_comerciales' && $detailDocumentsHasAny): ?>
                <?php
                $entityDocumentsEntityType = 'prospect';
                $entityDocumentsEntityId = (int) $detail_id;
                $entityDocumentsGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
                $entityDocumentsMailActionBase = 'router.php?view=prospectos&modo=detalle&id=' . (int) $detail_id . '&tab=documentos_comerciales' . $list_context_suffix;
                include __DIR__ . '/partials/entity_documents_panel.php';
                ?>
            <?php elseif ($prospect_tab !== 'vista_general'): ?>
                <?php foreach ($detail_mounts as $mount): ?>
                    <?php
                    if (!is_array($mount)) continue;
                    $mountTabId = strtolower(trim((string) ($mount['tab_id'] ?? $mount['id'] ?? '')));
                    if ($mountTabId !== $prospect_tab) continue;
                    $module_mount = $mount;
                    $module_mount_point = 'prospect.profile.panels';
                    $module_mount_tab_id = $prospect_tab;
                    $module_mount_prospect_id = (int) $detail_id;
                    $module_mount_client_id = (int) ($detail['converted_client_id'] ?? 0);
                    $module_mount_target = '#main-content';
                    $module_mount_swap = 'innerHTML';
                    $module_mount_path = (string) ($mount['path'] ?? '');
                    if ($module_mount_path === '' || !is_file($module_mount_path)) continue;
                    include $module_mount_path;
                    ?>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>
        <dialog id="prospect-interaction-modal" class="w-[min(34rem,calc(100vw-2rem))] rounded-xl border border-secondary/20 bg-surface p-0 text-primary shadow-2xl backdrop:bg-primary/35">
            <form method="dialog" class="flex items-center justify-between border-b border-secondary/10 px-5 py-4"><div><p class="label-mono text-[10px] text-tertiary">NUEVA ACTIVIDAD</p><h3 class="font-display font-bold uppercase">Registrar interacción</h3></div><button class="text-xl text-secondary hover:text-primary" aria-label="Cerrar">×</button></form>
            <form hx-post="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $detail_id; ?>&action=add_interaction<?php echo $list_context_suffix; ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 gap-3 p-5">
                <input type="hidden" name="prospect_id" value="<?php echo (int) $detail_id; ?>"><input type="hidden" name="source" value="manual">
                <div class="grid grid-cols-2 gap-3"><select name="interaction_type" class="<?php echo ui_field_classes('select'); ?>"><option value="llamada">Llamada</option><option value="email">Email</option><option value="reunion">Reunión</option><option value="visita">Visita</option><option value="chat">Chat</option><option value="otro">Otro</option></select><select name="outcome" class="<?php echo ui_field_classes('select'); ?>"><option value="contactado">Contactado</option><option value="pendiente">Pendiente</option><option value="positivo">Positivo</option><option value="neutral">Neutral</option><option value="negativo">Negativo</option></select></div>
                <textarea name="summary" rows="4" required placeholder="Qué ha ocurrido..." class="<?php echo ui_field_classes('textarea'); ?>"></textarea><input name="next_step" placeholder="Siguiente paso (opcional)" class="<?php echo ui_field_classes('text'); ?>"><input name="next_step_at" type="datetime-local" class="<?php echo ui_field_classes('text'); ?>"><button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar interacción</button>
            </form>
        </dialog>
        <script>
        (() => {
            const shell = document.getElementById('prospect-profile-shell');
            const rail = document.getElementById('prospect-context-rail');
            const content = document.getElementById('prospect-context-content');
            const modal = document.getElementById('prospect-interaction-modal');
            const layout = document.getElementById('prospect-profile-layout');
            document.querySelectorAll('#prospect-open-interaction-modal, [data-prospect-interaction-open="1"]').forEach((button) => button.addEventListener('click', () => modal?.showModal?.()));
            if (!shell || !rail) return;
            const mountCharts = () => [0, 90, 240, 520].forEach((delay) => window.setTimeout(() => {
                if (window.CRMECharts?.autoMount && layout) window.CRMECharts.autoMount(layout);
                window.CRMECharts?.resizeAll?.();
            }, delay));
            layout?.addEventListener('crm:layout-ready', mountCharts, { once: true });
            mountCharts();
            const setContext = (open) => {
                shell.classList.toggle('is-context-open', open);
                rail.querySelector('.prospect-context-tab')?.setAttribute('aria-expanded', open ? 'true' : 'false');
                window.setTimeout(() => window.CRMECharts?.resizeAll?.(), 280);
            };
            rail.querySelector('.prospect-context-tab')?.addEventListener('click', () => setContext(!shell.classList.contains('is-context-open')));
            rail.querySelector('.prospect-context-close')?.addEventListener('click', () => setContext(false));
            rail.querySelector('.prospect-context-refresh')?.addEventListener('click', () => { if (content && window.htmx) window.htmx.trigger(content, 'load'); });
            document.getElementById('prospect-sidebar-context')?.addEventListener('click', () => setContext(!shell.classList.contains('is-context-open')));
            document.getElementById('prospect-sidebar-media')?.addEventListener('click', () => document.getElementById('prospect-open-media')?.click());
            document.querySelectorAll('[data-copy-prospect-id]').forEach((button) => button.addEventListener('click', async () => {
                const value = String(button.getAttribute('data-copy-prospect-id') || '');
                if (!value) return;
                try { await navigator.clipboard.writeText(value); window.crmNotify?.('DNI / ID copiado.', 'success'); } catch (_) { window.crmNotify?.('No se pudo copiar el DNI / ID.', 'error'); }
            }));
            document.body?.addEventListener('htmx:afterRequest', (event) => {
                const path = String(event?.detail?.requestConfig?.path || '');
                if (!path.includes('view=prospectos') || !path.includes('action=')) return;
                if (content && window.htmx) window.htmx.trigger(content, 'load');
            });
        })();
        </script>
        <?php if ($prospect_tab === 'vista_general' && !empty($detail_mounts)): ?>
            <?php foreach ($detail_mounts as $mount): ?>
                <?php
                if (!is_array($mount)) {
                    continue;
                }
                $module_mount = $mount;
                $module_mount_point = 'prospect.profile.panels';
                $module_mount_target = '#main-content';
                $module_mount_swap = 'innerHTML';
                $module_mount_prospect_id = (int) $detail_id;
                $module_mount_client_id = (int) ($detail['converted_client_id'] ?? 0);
                $module_mount_path = (string) ($mount['path'] ?? '');
                if ($module_mount_path === '' || !is_file($module_mount_path)) {
                    continue;
                }
                include $module_mount_path;
                ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php include __DIR__ . '/partials/media_picker_modal.php'; ?>
    <?php
    return;
}


$ads_google_new_key = is_array($prospect_action_result ?? null) ? (string) ($prospect_action_result['ads_google_new_key'] ?? '') : '';
$ads_google_flash = is_array($prospect_action_result ?? null) ? (string) ($prospect_action_result['ads_google_flash'] ?? '') : '';

if ($modo === 'ads_google' || $modo === 'ads_google_config') {
    prospect_ads_google_ensure_tables($pdo);

    $adsSourceFilter = (int) ($_GET['ads_source_id'] ?? 0);
    $adsStatusFilter = strtolower(trim((string) ($_GET['ads_status'] ?? '')));
    $adsAllowedStatus = ['pending', 'prospect_created', 'duplicate', 'discarded', 'error'];
    if (!in_array($adsStatusFilter, $adsAllowedStatus, true)) {
        $adsStatusFilter = '';
    }
    $editingSourceId = (int) ($_GET['open_source'] ?? 0);
    $adsSources = [];
    $adsEditingSource = null;
    $adsInbox = [];
    $adsKpis = ['sources' => 0, 'sources_active' => 0, 'received' => 0, 'pending' => 0, 'created' => 0, 'duplicates' => 0];

    try {
        $adsSourcesStmt = $pdo->query("SELECT * FROM core_ads_lead_sources WHERE provider = 'google_ads' ORDER BY is_active DESC, id DESC");
        $adsSources = $adsSourcesStmt ? ($adsSourcesStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($adsSources as $adsSourceRow) {
            if ((int) ($adsSourceRow['id'] ?? 0) === $editingSourceId) {
                $adsEditingSource = $adsSourceRow;
                break;
            }
        }

        $adsSummaryStmt = $pdo->query("
            SELECT
                (SELECT COUNT(*) FROM core_ads_lead_sources WHERE provider = 'google_ads') AS sources_total,
                (SELECT COUNT(*) FROM core_ads_lead_sources WHERE provider = 'google_ads' AND is_active = 1) AS sources_active,
                COUNT(*) AS leads_total,
                SUM(CASE WHEN inbox_status = 'pending' THEN 1 ELSE 0 END) AS leads_pending,
                SUM(CASE WHEN inbox_status = 'prospect_created' THEN 1 ELSE 0 END) AS leads_created,
                SUM(CASE WHEN inbox_status = 'duplicate' THEN 1 ELSE 0 END) AS leads_duplicate
            FROM core_ads_leads_inbox
            WHERE provider = 'google_ads'
        ");
        $adsSummary = $adsSummaryStmt ? (array) ($adsSummaryStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
        $adsKpis['sources'] = (int) ($adsSummary['sources_total'] ?? 0);
        $adsKpis['sources_active'] = (int) ($adsSummary['sources_active'] ?? 0);
        $adsKpis['received'] = (int) ($adsSummary['leads_total'] ?? 0);
        $adsKpis['pending'] = (int) ($adsSummary['leads_pending'] ?? 0);
        $adsKpis['created'] = (int) ($adsSummary['leads_created'] ?? 0);
        $adsKpis['duplicates'] = (int) ($adsSummary['leads_duplicate'] ?? 0);

        $adsWhere = ["l.provider = 'google_ads'"];
        $adsParams = [];
        if ($adsSourceFilter > 0) {
            $adsWhere[] = 'l.source_id = :source_id';
            $adsParams[':source_id'] = $adsSourceFilter;
        }
        if ($adsStatusFilter !== '') {
            $adsWhere[] = 'l.inbox_status = :status';
            $adsParams[':status'] = $adsStatusFilter;
        }
        $adsInboxSql = "
            SELECT l.*, s.name AS source_name, p.name AS prospect_name
            FROM core_ads_leads_inbox l
            LEFT JOIN core_ads_lead_sources s ON s.id = l.source_id
            LEFT JOIN prospects p ON p.id = l.prospect_id
            WHERE " . implode(' AND ', $adsWhere) . "
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT 120
        ";
        $adsInboxStmt = $pdo->prepare($adsInboxSql);
        $adsInboxStmt->execute($adsParams);
        $adsInbox = $adsInboxStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        error_log('Prospectos ads_google: ' . $e->getMessage());
    }
    ?>
    <div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" hx-history="false">
        <?php if ($action_error || $ads_google_flash !== '' || $action_ok === true): ?>
            <script>
            (function () {
                const type = <?php echo json_encode($action_error ? 'error' : 'success', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                const message = <?php echo json_encode((string) ($action_error ?: ($ads_google_flash !== '' ? $ads_google_flash : 'Operación ejecutada correctamente.')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                if (window.CorePines && typeof window.CorePines.toast === 'function') {
                    window.CorePines.toast({ type, message });
                }
            })();
            </script>
        <?php endif; ?>

        <?php if ($ads_google_new_key !== ''): ?>
            <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 p-4 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="label-mono text-[10px] text-amber-700">Clave webhook Google Ads</p>
                        <p class="text-sm text-primary mt-1">Cópiala ahora. Solo se muestra una vez.</p>
                    </div>
                    <button type="button" class="px-3 h-10 rounded-md border border-amber-500/30 label-mono text-[10px] text-amber-800" onclick="navigator.clipboard.writeText('<?php echo s($ads_google_new_key); ?>')">Copiar</button>
                </div>
                <code class="block w-full break-all rounded-md bg-surface px-3 py-3 text-xs text-primary border border-amber-500/20"><?php echo s($ads_google_new_key); ?></code>
            </div>
        <?php endif; ?>

        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <div class="flex items-center gap-3 min-w-0">
                    <span class="inline-block w-[3px] h-8 rounded-full bg-cyan-500"></span>
                    <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase truncate">Captación Google Ads</h2>
                </div>
                <p class="text-secondary text-base mt-2">Entrada directa de leads publicitarios al embudo de prospectos, con webhook simple, deduplicación y creación automática opcional.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button hx-get="router.php?view=prospectos&modo=lista" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Ver listado</button>
                <button hx-get="router.php?view=prospectos&modo=ads_google" hx-target="#main-content" class="<?php echo ui_button_classes('primary', 'md'); ?>">Google Ads</button>
            </div>
        </div>

        <section class="bg-surface border border-secondary/10 rounded-lg p-3 space-y-3 min-w-0">
            <?php
            /*
             * SELECCION UNICA entre los DOS modos del area de Google Ads.
             *
             * Todo este bloque solo se pinta cuando `$modo` es `ads_google` o
             * `ads_google_config` (ver mas arriba), asi que "Prospectos" no puede
             * estar activo NUNCA: es una puerta de salida del area, no una
             * pestana, y por eso se queda FUERA de la pista. Los otros dos si son
             * excluyentes entre si -mismo `modo`, dos valores-, y en `chip` se
             * separaban catorce puntos sumando canales; con pista y `segment`, 39.
             */
            ?>
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <button hx-get="router.php?view=prospectos&modo=lista" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Prospectos</button>
                <div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1">
                <button hx-get="router.php?view=prospectos&modo=ads_google" hx-target="#main-content" <?php echo ui_selected_attribute($modo === 'ads_google', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> px-4 h-9 rounded-md font-display transition-all uppercase text-sm tracking-tight whitespace-nowrap">Bandeja Google Ads</button>
                <button hx-get="router.php?view=prospectos&modo=ads_google_config" hx-target="#main-content" <?php echo ui_selected_attribute($modo === 'ads_google_config', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> px-4 h-9 rounded-md font-display transition-all uppercase text-sm tracking-tight whitespace-nowrap">Config. Google Ads</button>
                </div>
            </div>
        </section>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4">
            <section class="bg-surface border border-secondary/10 rounded-2xl p-5"><p class="label-mono text-[10px] text-secondary mb-2">Fuentes</p><p class="text-4xl font-display font-bold text-primary"><?php echo (int) $adsKpis['sources']; ?></p><p class="text-secondary text-sm mt-2"><?php echo (int) $adsKpis['sources_active']; ?> activas</p></section>
            <section class="bg-surface border border-secondary/10 rounded-2xl p-5"><p class="label-mono text-[10px] text-secondary mb-2">Leads recibidos</p><p class="text-4xl font-display font-bold text-primary"><?php echo (int) $adsKpis['received']; ?></p><p class="text-secondary text-sm mt-2">Histórico en bandeja</p></section>
            <section class="bg-surface border border-secondary/10 rounded-2xl p-5"><p class="label-mono text-[10px] text-secondary mb-2">Pendientes</p><p class="text-4xl font-display font-bold text-primary"><?php echo (int) $adsKpis['pending']; ?></p><p class="text-secondary text-sm mt-2">Sin convertir o revisar</p></section>
            <section class="bg-surface border border-secondary/10 rounded-2xl p-5"><p class="label-mono text-[10px] text-secondary mb-2">Prospectos creados</p><p class="text-4xl font-display font-bold text-primary"><?php echo (int) $adsKpis['created']; ?></p><p class="text-secondary text-sm mt-2">Auto o manual</p></section>
            <section class="bg-surface border border-secondary/10 rounded-2xl p-5"><p class="label-mono text-[10px] text-secondary mb-2">Duplicados</p><p class="text-4xl font-display font-bold text-primary"><?php echo (int) $adsKpis['duplicates']; ?></p><p class="text-secondary text-sm mt-2">Detectados por email/teléfono</p></section>
        </div>

        <?php if ($modo === 'ads_google_config'): ?>
        <div class="grid grid-cols-1 xl:grid-cols-[1.05fr_1.35fr] gap-6">
            <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-5">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="label-mono text-[10px] text-secondary mb-1">Configuración Google Ads</p>
                        <h3 class="text-xl font-display font-bold tracking-tight text-primary"><?php echo $adsEditingSource ? 'Editar fuente Google Ads' : 'Nueva fuente Google Ads'; ?></h3>
                    </div>
                    <div class="flex gap-2">
                        <button hx-get="router.php?view=prospectos&modo=ads_google" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Volver a bandeja</button>
                        <button hx-get="router.php?view=prospectos&modo=ads_google_config" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Reset</button>
                    </div>
                </div>
                <div class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 space-y-2">
                    <p class="label-mono text-[10px] text-secondary">URL para configurar en Google Ads</p>
                    <code class="block w-full break-all rounded-md bg-surface px-3 py-3 text-xs text-primary border border-secondary/10"><?php echo s(prospect_ads_google_webhook_url()); ?></code>
                    <p class="text-secondary text-sm">Configura esta URL en el formulario lead form webhook de Google. La verificación real la hacemos con la clave privada de la fuente.</p>
                </div>
                <form hx-post="router.php?view=prospectos&modo=ads_google_config&action=ads_google_source_save" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <input type="hidden" name="source_id" value="<?php echo (int) ($adsEditingSource['id'] ?? 0); ?>">
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Nombre interno</label>
                        <input type="text" name="name" required value="<?php echo s((string) ($adsEditingSource['name'] ?? '')); ?>" placeholder="Ej. Lead form Sevilla verano" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Form ID Google</label>
                        <input type="text" name="google_form_id" value="<?php echo s((string) ($adsEditingSource['google_form_id'] ?? '')); ?>" placeholder="Opcional, fija la fuente a un formulario" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Campaign ID Google</label>
                        <input type="text" name="google_campaign_id" value="<?php echo s((string) ($adsEditingSource['google_campaign_id'] ?? '')); ?>" placeholder="Opcional" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Estado inicial del prospecto</label>
                        <select name="default_prospect_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado inicial" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach (prospect_ads_google_allowed_prospect_statuses() as $adsProspectStatus): ?>
                                <option value="<?php echo s($adsProspectStatus); ?>" <?php echo (($adsEditingSource['default_prospect_status'] ?? 'nuevo') === $adsProspectStatus) ? 'selected' : ''; ?>><?php echo s(ucfirst($adsProspectStatus)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Etiquetas por defecto</label>
                        <input type="text" name="default_tags_text" value="<?php echo s((string) ($adsEditingSource['default_tags_text'] ?? '')); ?>" placeholder="Ej. Ads, Google, Captación fría" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Activa</label>
                        <select name="is_active" data-core-select data-core-select-search="false" data-core-select-placeholder="Activa" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="1" <?php echo ((int) ($adsEditingSource['is_active'] ?? 1) === 1) ? 'selected' : ''; ?>>Sí</option>
                            <option value="0" <?php echo ((int) ($adsEditingSource['is_active'] ?? 1) !== 1) ? 'selected' : ''; ?>>No</option>
                        </select>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Crear prospecto automáticamente</label>
                        <select name="auto_create" data-core-select data-core-select-search="false" data-core-select-placeholder="Auto crear" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="1" <?php echo ((int) ($adsEditingSource['auto_create'] ?? 1) === 1) ? 'selected' : ''; ?>>Sí</option>
                            <option value="0" <?php echo ((int) ($adsEditingSource['auto_create'] ?? 1) !== 1) ? 'selected' : ''; ?>>No, dejar en bandeja</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Notas</label>
                        <textarea name="notes" rows="3" placeholder="Observaciones internas de esta fuente" class="<?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) ($adsEditingSource['notes'] ?? '')); ?></textarea>
                    </div>
                    <div class="md:col-span-2 flex justify-end">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>"><?php echo $adsEditingSource ? 'Guardar fuente' : 'Crear fuente'; ?></button>
                    </div>
                </form>
            </section>

            <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-5">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="label-mono text-[10px] text-secondary mb-1">Fuentes Google Ads</p>
                        <h3 class="text-xl font-display font-bold tracking-tight text-primary">Claves y emparejamiento</h3>
                    </div>
                </div>
                <?php if (empty($adsSources)): ?>
                    <div class="rounded-lg border border-dashed border-secondary/20 bg-neutral/20 p-6 text-center">
                        <p class="text-primary font-display font-bold">Todavía no hay fuentes Google Ads</p>
                        <p class="text-secondary text-sm mt-2">Crea la primera fuente para obtener una clave privada y empezar a recibir leads directamente en el CRM.</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($adsSources as $adsSource): ?>
                            <article class="rounded-lg border border-secondary/10 bg-neutral/20 p-4 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                                <div class="space-y-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h4 class="font-display font-bold text-primary truncate"><?php echo s((string) ($adsSource['name'] ?? 'Fuente')); ?></h4>
                                        <span class="<?php echo ui_badge_classes(((int) ($adsSource['is_active'] ?? 0) === 1) ? 'emerald' : 'slate', 'soft', 'sm'); ?>"><?php echo ((int) ($adsSource['is_active'] ?? 0) === 1) ? 'Activa' : 'Inactiva'; ?></span>
                                        <span class="<?php echo ui_badge_classes(((int) ($adsSource['auto_create'] ?? 0) === 1) ? 'sky' : 'amber', 'soft', 'sm'); ?>"><?php echo ((int) ($adsSource['auto_create'] ?? 0) === 1) ? 'Auto prospecto' : 'Solo bandeja'; ?></span>
                                    </div>
                                    <p class="label-mono text-[10px] text-secondary">Key prefix: <?php echo s((string) ($adsSource['webhook_key_prefix'] ?? '-')); ?></p>
                                    <p class="text-secondary text-sm">Form ID: <?php echo s((string) (($adsSource['google_form_id'] ?? '') !== '' ? $adsSource['google_form_id'] : 'Cualquiera')); ?> · Campaign ID: <?php echo s((string) (($adsSource['google_campaign_id'] ?? '') !== '' ? $adsSource['google_campaign_id'] : 'Cualquiera')); ?></p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button hx-get="router.php?view=prospectos&modo=ads_google_config&open_source=<?php echo (int) ($adsSource['id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Editar</button>
                                    <form hx-post="router.php?view=prospectos&modo=ads_google_config&action=ads_google_source_rotate_key" hx-target="#main-content" hx-swap="innerHTML">
                                        <input type="hidden" name="source_id" value="<?php echo (int) ($adsSource['id'] ?? 0); ?>">
                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Regenerar clave</button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="rounded-lg border border-secondary/10 bg-neutral/20 p-4 space-y-3">
                    <p class="label-mono text-[10px] text-secondary">Guía rápida</p>
                    <ol class="space-y-2 text-sm text-secondary list-decimal pl-5">
                        <li>Crea una fuente Google Ads y copia la clave privada que se muestra una sola vez.</li>
                        <li>En Google Ads configura la URL webhook visible arriba y pega esa misma clave como `google_key`.</li>
                        <li>Usa el botón de prueba del formulario de Google y comprueba que el lead entra en la bandeja.</li>
                        <li>Si activas `Crear prospecto automáticamente`, el CRM lo intentará deduplicando por email y teléfono.</li>
                    </ol>
                </div>
            </section>
        </div>
        <?php else: ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-2">
                    <p class="label-mono text-[10px] text-secondary">Configuración aislada</p>
                    <h3 class="text-xl font-display font-bold tracking-tight text-primary">Gestión de fuentes y webhooks aparte de la bandeja</h3>
                    <p class="text-secondary text-sm max-w-3xl">Para no mezclar operación con configuración, las fuentes Google Ads, claves privadas, Form IDs y reglas de auto-creación viven en una vista separada.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button hx-get="router.php?view=prospectos&modo=ads_google_config" hx-target="#main-content" class="<?php echo ui_button_classes('primary', 'md'); ?>">Abrir configuración</button>
                </div>
            </div>
        </section>

        <div class="space-y-4">
            <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-4">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-1">Bandeja de entrada</p>
                    <h3 class="text-2xl font-display font-bold tracking-tight text-primary">Leads recibidos desde Google Ads</h3>
                </div>
                <div class="flex flex-wrap gap-3">
                    <form method="get" action="admin.php" class="flex flex-wrap gap-3">
                        <input type="hidden" name="view" value="prospectos">
                        <input type="hidden" name="modo" value="ads_google">
                        <select name="ads_source_id" data-core-select data-core-select-search="false" data-core-select-placeholder="Fuente" class="min-w-[220px] <?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                            <option value="0" <?php echo $adsSourceFilter <= 0 ? 'selected' : ''; ?>>Todas las fuentes</option>
                            <?php foreach ($adsSources as $adsSource): ?>
                                <option value="<?php echo (int) ($adsSource['id'] ?? 0); ?>" <?php echo $adsSourceFilter === (int) ($adsSource['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($adsSource['name'] ?? 'Fuente')); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="ads_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="min-w-[220px] <?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                            <option value="" <?php echo $adsStatusFilter === '' ? 'selected' : ''; ?>>Todos los estados</option>
                            <?php foreach ($adsAllowedStatus as $adsAllowedStatusValue): ?>
                                <option value="<?php echo s($adsAllowedStatusValue); ?>" <?php echo $adsStatusFilter === $adsAllowedStatusValue ? 'selected' : ''; ?>><?php echo s(str_replace('_', ' ', ucfirst($adsAllowedStatusValue))); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Aplicar</button>
                    </form>
                </div>
            </div>
            <div class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-neutral/40 border-b border-secondary/10">
                            <tr class="label-mono text-[10px] text-secondary uppercase tracking-[0.18em]">
                                <th class="px-6 py-4 text-left">Lead</th>
                                <th class="px-6 py-4 text-left">Fuente</th>
                                <th class="px-6 py-4 text-left">Contacto</th>
                                <th class="px-6 py-4 text-left">Origen Google</th>
                                <th class="px-6 py-4 text-left">Estado</th>
                                <th class="px-6 py-4 text-left">Recibido</th>
                                <th class="px-6 py-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-secondary/10">
                            <?php if (empty($adsInbox)): ?>
                                <tr><td colspan="7" class="px-6 py-16 text-center label-mono text-[10px] text-secondary">Todavía no han llegado leads de Google Ads.</td></tr>
                            <?php else: ?>
                                <?php foreach ($adsInbox as $adsLead): ?>
                                    <?php
                                    $adsLeadId = (int) ($adsLead['id'] ?? 0);
                                    $adsProspectId = (int) ($adsLead['prospect_id'] ?? 0);
                                    $adsStatus = (string) ($adsLead['inbox_status'] ?? 'pending');
                                    $adsStatusClass = ui_badge_classes('neutral', 'soft', 'sm');
                                    if ($adsStatus === 'prospect_created') { $adsStatusClass = ui_badge_classes('success', 'soft', 'sm'); }
                                    elseif ($adsStatus === 'duplicate') { $adsStatusClass = ui_badge_classes('warning', 'soft', 'sm'); }
                                    elseif ($adsStatus === 'error') { $adsStatusClass = ui_badge_classes('danger', 'soft', 'sm'); }
                                    elseif ($adsStatus === 'discarded') { $adsStatusClass = ui_badge_classes('neutral', 'soft', 'sm'); }
                                    $adsOpenProspectUrl = $adsProspectId > 0 ? 'router.php?view=prospectos&modo=detalle&id=' . $adsProspectId : '';
                                    $adsLeadDetail = [
                                        'leadId' => (string) ($adsLead['lead_external_id'] ?? ''),
                                        'sourceName' => (string) (($adsLead['source_name'] ?? '') !== '' ? $adsLead['source_name'] : 'Sin fuente'),
                                        'formId' => (string) ($adsLead['external_form_id'] ?? ''),
                                        'campaignId' => (string) ($adsLead['external_campaign_id'] ?? ''),
                                        'fullName' => (string) (($adsLead['full_name'] ?? '') !== '' ? $adsLead['full_name'] : 'Lead Google Ads'),
                                        'email' => (string) ($adsLead['email'] ?? ''),
                                        'phone' => (string) ($adsLead['phone'] ?? ''),
                                        'companyName' => (string) ($adsLead['company_name'] ?? ''),
                                        'jobTitle' => (string) ($adsLead['job_title'] ?? ''),
                                        'streetAddress' => (string) ($adsLead['street_address'] ?? ''),
                                        'city' => (string) ($adsLead['city'] ?? ''),
                                        'region' => (string) ($adsLead['region'] ?? ''),
                                        'postalCode' => (string) ($adsLead['postal_code'] ?? ''),
                                        'country' => (string) ($adsLead['country'] ?? ''),
                                        'leadStage' => (string) ($adsLead['lead_stage'] ?? ''),
                                        'leadSource' => (string) ($adsLead['lead_source'] ?? ''),
                                        'submitTime' => (string) ($adsLead['lead_submit_time'] ?? ''),
                                        'gclId' => (string) ($adsLead['gcl_id'] ?? ''),
                                        'isTest' => (int) ($adsLead['is_test'] ?? 0) === 1,
                                        'status' => $adsStatus,
                                        'errorMessage' => (string) ($adsLead['error_message'] ?? ''),
                                        'receivedAt' => (string) ($adsLead['created_at'] ?? ''),
                                        'prospectId' => $adsProspectId,
                                        'prospectName' => (string) ($adsLead['prospect_name'] ?? ''),
                                    ];
                                    ?>
                                    <tr class="hover:bg-neutral/20 transition-colors align-top">
                                        <td class="px-6 py-5">
                                            <div class="space-y-1">
                                                <p class="font-display font-bold text-primary"><?php echo s((string) (($adsLead['full_name'] ?? '') !== '' ? $adsLead['full_name'] : 'Lead Google Ads')); ?></p>
                                                <?php if (trim((string) ($adsLead['company_name'] ?? '')) !== ''): ?><p class="text-secondary"><?php echo s((string) $adsLead['company_name']); ?></p><?php endif; ?>
                                                <p class="label-mono text-[10px] text-secondary">Lead ID: <?php echo s((string) ($adsLead['lead_external_id'] ?? '')); ?></p>
                                            </div>
                                        </td>
                                        <td class="px-6 py-5">
                                            <div class="space-y-1">
                                                <p class="text-primary"><?php echo s((string) (($adsLead['source_name'] ?? '') !== '' ? $adsLead['source_name'] : 'Sin fuente')); ?></p>
                                                <p class="label-mono text-[10px] text-secondary">Form: <?php echo s((string) (($adsLead['external_form_id'] ?? '') !== '' ? $adsLead['external_form_id'] : '-')); ?></p>
                                                <p class="label-mono text-[10px] text-secondary">Campaign: <?php echo s((string) (($adsLead['external_campaign_id'] ?? '') !== '' ? $adsLead['external_campaign_id'] : '-')); ?></p>
                                            </div>
                                        </td>
                                        <td class="px-6 py-5">
                                            <div class="space-y-1">
                                                <p class="text-primary"><?php echo s((string) (($adsLead['email'] ?? '') !== '' ? $adsLead['email'] : 'Sin email')); ?></p>
                                                <p class="text-secondary"><?php echo s((string) (($adsLead['phone'] ?? '') !== '' ? $adsLead['phone'] : 'Sin teléfono')); ?></p>
                                                <?php if ($adsProspectId > 0): ?>
                                                    <button hx-get="<?php echo s($adsOpenProspectUrl); ?>" hx-target="#main-content" class="label-mono text-[10px] text-tertiary hover:underline">Abrir prospecto #<?php echo $adsProspectId; ?></button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-5">
                                            <div class="space-y-1">
                                                <p class="label-mono text-[10px] text-secondary">Stage: <?php echo s((string) (($adsLead['lead_stage'] ?? '') !== '' ? $adsLead['lead_stage'] : '-')); ?></p>
                                                <p class="label-mono text-[10px] text-secondary">Source: <?php echo s((string) (($adsLead['lead_source'] ?? '') !== '' ? $adsLead['lead_source'] : '-')); ?></p>
                                                <p class="label-mono text-[10px] text-secondary">Test: <?php echo ((int) ($adsLead['is_test'] ?? 0) === 1) ? 'Sí' : 'No'; ?></p>
                                            </div>
                                        </td>
                                        <td class="px-6 py-5">
                                            <span class="<?php echo $adsStatusClass; ?>"><?php echo s(str_replace('_', ' ', ucfirst($adsStatus))); ?></span>
                                            <?php if (trim((string) ($adsLead['error_message'] ?? '')) !== ''): ?>
                                                <p class="label-mono text-[10px] text-red-700 mt-2"><?php echo s((string) $adsLead['error_message']); ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-5">
                                            <div class="space-y-1">
                                                <p class="text-primary"><?php echo s((string) ($adsLead['created_at'] ?? '')); ?></p>
                                                <?php if (trim((string) ($adsLead['lead_submit_time'] ?? '')) !== ''): ?><p class="label-mono text-[10px] text-secondary">Submit: <?php echo s((string) $adsLead['lead_submit_time']); ?></p><?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-5">
                                            <div class="flex flex-wrap justify-end gap-2">
                                                <button type="button" data-ads-google-detail="<?php echo s((string) json_encode($adsLeadDetail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Detalle</button>
                                                <?php if ($adsProspectId <= 0 && !in_array($adsStatus, ['discarded'], true)): ?>
                                                    <form hx-post="router.php?view=prospectos&modo=ads_google&action=ads_google_create_prospect" hx-target="#main-content" hx-swap="innerHTML">
                                                        <input type="hidden" name="lead_id" value="<?php echo $adsLeadId; ?>">
                                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Crear prospecto</button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if (in_array($adsStatus, ['pending', 'error', 'duplicate'], true)): ?>
                                                    <form hx-post="router.php?view=prospectos&modo=ads_google&action=ads_google_reprocess" hx-target="#main-content" hx-swap="innerHTML">
                                                        <input type="hidden" name="lead_id" value="<?php echo $adsLeadId; ?>">
                                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Reprocesar</button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($adsStatus !== 'discarded'): ?>
                                                    <form hx-post="router.php?view=prospectos&modo=ads_google&action=ads_google_mark_discarded" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Descartar este lead publicitario?">
                                                        <input type="hidden" name="lead_id" value="<?php echo $adsLeadId; ?>">
                                                        <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>">Descartar</button>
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
            </div>
        </div>
        <?php endif; ?>
    </div>
    <script data-fragment-script="prospectos-ads-google-init-v1">
    (function () {
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.CoreSelect.mount(document);
        }
        const openDetail = (payload) => {
            if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function') {
                return;
            }
            const rows = [
                ['Lead ID', payload.leadId],
                ['Fuente', payload.sourceName],
                ['Form ID', payload.formId],
                ['Campaign ID', payload.campaignId],
                ['Email', payload.email],
                ['Teléfono', payload.phone],
                ['Empresa', payload.companyName],
                ['Cargo', payload.jobTitle],
                ['Dirección', payload.streetAddress],
                ['Ciudad', payload.city],
                ['Región', payload.region],
                ['CP', payload.postalCode],
                ['País', payload.country],
                ['Stage Google', payload.leadStage],
                ['Lead source', payload.leadSource],
                ['Submit', payload.submitTime],
                ['GCLID', payload.gclId],
                ['Test', payload.isTest ? 'Sí' : 'No'],
                ['Estado', payload.status],
                ['Recibido', payload.receivedAt],
            ].filter((row) => String(row[1] || '').trim() !== '');

            const content = `
                <div class="space-y-4">
                    <div>
                        <p class="label-mono text-[10px] text-secondary uppercase">Lead publicitario</p>
                        <h3 class="text-2xl font-display font-bold text-primary mt-1">${String(payload.fullName || 'Lead Google Ads')}</h3>
                        ${payload.prospectId > 0 ? `<p class="text-sm text-secondary mt-1">Prospecto enlazado: ${payload.prospectName ? payload.prospectName + ' · ' : ''}#${payload.prospectId}</p>` : ''}
                    </div>
                    <div class="grid grid-cols-1 gap-3">
                        ${rows.map(([label, value]) => `<div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-3"><p class="label-mono text-[10px] text-secondary">${label}</p><p class="text-sm text-primary mt-1 break-all">${String(value)}</p></div>`).join('')}
                    </div>
                    ${String(payload.errorMessage || '').trim() !== '' ? `<div class="rounded-md border border-red-500/20 bg-red-500/10 px-3 py-3"><p class="label-mono text-[10px] text-red-700">Error</p><p class="text-sm text-red-800 mt-1">${String(payload.errorMessage)}</p></div>` : ''}
                </div>
            `;
            window.CorePines.openSlideover({
                title: 'Detalle Google Ads',
                description: 'Datos normalizados del lead recibido por webhook.',
                content,
                size: 'lg',
            });
        };

        document.querySelectorAll('[data-ads-google-detail]').forEach((button) => {
            button.addEventListener('click', () => {
                try {
                    const payload = JSON.parse(String(button.getAttribute('data-ads-google-detail') || '{}'));
                    openDetail(payload);
                } catch (_) {}
            });
        });
    }());
    </script>
    <?php
    return;
}

$list_base_url = 'router.php?view=prospectos&modo=lista';
$form_base_url = 'router.php?view=prospectos&modo=lista&open_create=1';
$new_form_url = $form_base_url . $list_context_suffix;
$prospectFilterUrl = static function (array $overrides = [], bool $clearFilters = false) use ($list_base_url, $list_context_params): string {
    $params = $list_context_params;
    if ($clearFilters) {
        foreach (array_keys($params) as $key) {
            if (str_starts_with((string) $key, 'f_')) {
                unset($params[$key]);
            }
        }
    }
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '' || ($key === 'f_label' && (int) $value <= 0)) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = (string) $value;
    }
    $params['page'] = '1';
    $query = http_build_query($params);
    return $list_base_url . ($query !== '' ? '&' . $query : '');
};
$prospectShellUrl = static function (string $routerUrl): string {
    return str_starts_with($routerUrl, 'router.php?')
        ? 'admin.php?' . substr($routerUrl, strlen('router.php?'))
        : $routerUrl;
};
$totalPages = max(1, (int) ceil(($prospectsTotal > 0 ? $prospectsTotal : 1) / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$list_page_base_url = $list_base_url . $list_context_suffix;
$cursor_prev = '';
$cursor_next = '';
$has_prev_cursor = false;
$has_next_cursor = false;
if (!empty($prospects)) {
    $first_row = $prospects[0];
    $last_row = $prospects[count($prospects) - 1];
    $first_cursor_raw = ((string) ($first_row['created_at'] ?? '')) . '|' . (int) ($first_row['id'] ?? 0);
    $last_cursor_raw = ((string) ($last_row['created_at'] ?? '')) . '|' . (int) ($last_row['id'] ?? 0);
    $cursor_prev = rtrim(strtr(base64_encode($first_cursor_raw), '+/', '-_'), '=');
    $cursor_next = rtrim(strtr(base64_encode($last_cursor_raw), '+/', '-_'), '=');
    if ($cursor_mode) {
        if ($cursor_dir === 'next') {
            $has_next_cursor = $cursor_has_more ?? false;
            $has_prev_cursor = true;
        } else {
            $has_prev_cursor = $cursor_has_more ?? false;
            $has_next_cursor = true;
        }
    } else {
        $has_prev_cursor = false;
        $has_next_cursor = count($prospects) >= $perPage;
    }
}

// ---------------------------------------------------------------------------
// MD4-200: mini dashboard de área. Los contadores se agregan sobre el mismo
// `WHERE` que ya filtra la lista, así que cada bloque describe el conjunto
// visible y no una foto global desconectada del filtro activo. El dominio
// conserva consulta, formato y destino; el partial compartido sólo compone
// slots, editor y persistencia.
// ---------------------------------------------------------------------------
$prospectsMiniCounts = [
    'total' => (int) $prospectsTotal,
    'nuevos_7' => 0,
    'nuevos_30' => 0,
    'activos' => 0,
    'convertidos' => 0,
    'descartados' => 0,
];
$prospectsMiniSevenDaysFrom = date('Y-m-d 00:00:00', strtotime('-6 days'));
$prospectsMiniThirtyDaysFrom = date('Y-m-d 00:00:00', strtotime('-29 days'));
if (isset($whereSql) && isset($params) && is_array($params)) {
    try {
        $prospectsMiniStmt = $pdo->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN p.created_at >= :mini_created_from_7 THEN 1 ELSE 0 END) AS nuevos_7,
                SUM(CASE WHEN p.created_at >= :mini_created_from_30 THEN 1 ELSE 0 END) AS nuevos_30,
                SUM(CASE WHEN p.status IN ('nuevo', 'contactado', 'calificado') THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN p.status = 'convertido' THEN 1 ELSE 0 END) AS convertidos,
                SUM(CASE WHEN p.status = 'descartado' THEN 1 ELSE 0 END) AS descartados
            FROM prospects p
            {$whereSql}
        ");
        foreach ($params as $prospectsMiniParam => $prospectsMiniValue) {
            $prospectsMiniStmt->bindValue($prospectsMiniParam, $prospectsMiniValue);
        }
        $prospectsMiniStmt->bindValue(':mini_created_from_7', $prospectsMiniSevenDaysFrom);
        $prospectsMiniStmt->bindValue(':mini_created_from_30', $prospectsMiniThirtyDaysFrom);
        $prospectsMiniStmt->execute();
        $prospectsMiniRow = (array) ($prospectsMiniStmt->fetch(PDO::FETCH_ASSOC) ?: []);
        foreach (array_keys($prospectsMiniCounts) as $prospectsMiniKey) {
            $prospectsMiniCounts[$prospectsMiniKey] = (int) ($prospectsMiniRow[$prospectsMiniKey] ?? 0);
        }
    } catch (Throwable $e) {
        $prospectsMiniCounts['total'] = (int) $prospectsTotal;
    }
}
$prospectsMiniConversion = $prospectsMiniCounts['total'] > 0
    ? (int) round(($prospectsMiniCounts['convertidos'] / $prospectsMiniCounts['total']) * 100)
    : 0;
$prospectsMiniNumber = static fn (int $value): string => number_format($value, 0, ',', '.');
// Contexto que un bloque conserva al filtrar: cambiar de estado o de rango no
// puede perder la búsqueda, el tipo, la etiqueta, el rango de conversión ni el
// ámbito de vínculos que la lista ya tiene aplicados. Cada bloque sobrescribe
// únicamente su propio filtro y siempre vuelve a la primera página.
$prospectsMiniContext = array_merge(['view' => 'prospectos', 'modo' => 'lista'], $list_context_params);
// `href` conserva el fallback HTML y `hx.pushUrl` deja una URL compartible y
// compatible con Atrás/Adelante, igual que cualquier filtro de la lista.
$prospectsMiniCard = static function (string $id, string $label, string $value, string $tone, array $ownFilter, string $unit = '') use ($prospectsMiniContext): array {
    $query = http_build_query(array_merge($prospectsMiniContext, $ownFilter));

    return [
        'id' => $id,
        'label' => $label,
        'value' => $value,
        'unit' => $unit,
        'tone' => $tone,
        'href' => 'admin.php?' . $query,
        'hx' => [
            'get' => 'router.php?' . $query,
            'target' => '#main-content',
            'pushUrl' => 'admin.php?' . $query,
        ],
    ];
};
$prospectsMiniCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'total' => ['label' => 'Total leads', 'card' => $prospectsMiniCard('total', 'Total leads', $prospectsMiniNumber($prospectsMiniCounts['total']), 'neutral', [])],
    'nuevos_7' => ['label' => 'Nuevos 7 días', 'card' => $prospectsMiniCard('nuevos_7', 'Nuevos 7 días', $prospectsMiniNumber($prospectsMiniCounts['nuevos_7']), 'neutral', ['f_created_from' => $prospectsMiniSevenDaysFrom])],
    'activos' => ['label' => 'Activos', 'card' => $prospectsMiniCard('activos', 'Activos', $prospectsMiniNumber($prospectsMiniCounts['activos']), 'neutral', ['f_status' => 'active'])],
    'conversion' => ['label' => 'Conversión', 'card' => $prospectsMiniCard('conversion', 'Conversión', $prospectsMiniNumber($prospectsMiniConversion), 'neutral', ['f_status' => 'convertido'], '%')],
    'nuevos_30' => ['label' => 'Nuevos 30 días', 'card' => $prospectsMiniCard('nuevos_30', 'Nuevos 30 días', $prospectsMiniNumber($prospectsMiniCounts['nuevos_30']), 'neutral', ['f_created_from' => $prospectsMiniThirtyDaysFrom])],
    'descartados' => ['label' => 'Descartados', 'card' => $prospectsMiniCard('descartados', 'Descartados', $prospectsMiniNumber($prospectsMiniCounts['descartados']), 'neutral', ['f_status' => 'descartado'])],
];
// Cuatro slots iniciales según el inventario del plan: Total, nuevos 7 días,
// activos y conversión. «Nuevos 30 días» y «Descartados» quedan como
// alternativas seleccionables dentro del mismo catálogo.
$prospectsMiniDefaults = ['total', 'nuevos_7', 'activos', 'conversion'];
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 min-w-0">
    <?php if ($action_ok === true || $action_error): ?>
        <div
            hidden
            data-action-feedback="1"
            data-feedback-type="<?php echo $action_error ? 'error' : 'success'; ?>"
            data-feedback-message="<?php echo s((string) ($action_error ?: 'Operación ejecutada correctamente.')); ?>"
            data-prospect-save-ok="<?php echo $action_ok === true && in_array((string) ($action ?? ''), ['create', 'update'], true) ? '1' : '0'; ?>"
        ></div>
    <?php endif; ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative">
                <input
                    type="text"
                    id="prospect-filter-search"
                    name="search"
                    placeholder="Buscar por nombre, correo, teléfono o DNI..."
                    class="pr-9 w-full sm:w-52 lg:w-64 min-w-0 <?php echo ui_field_classes('text', 'md', 'auto'); ?>"
                    hx-get="<?php echo s($list_base_url); ?>"
                    hx-trigger="keyup changed delay:450ms"
                    hx-target="#main-content"
                    hx-include="#prospect-filter-state"
                    value="<?php echo s($search); ?>"
                >
                <div class="absolute right-3 top-1/2 -translate-y-1/2 text-secondary" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-6-6m2-5a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z"></path></svg>
                </div>
            </div>
            <button type="button" id="prospects-advanced-toggle" title="Vista avanzada" aria-pressed="false" class="<?php echo ui_button_classes('secondary', 'md', true); ?> <?php echo ui_selectable_classes('toggle'); ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v2m0 6v2a2 2 0 002 2h2m6-14h2a2 2 0 012 2v2m0 6v2a2 2 0 01-2 2h-2M9 12h6"></path></svg>
            </button>
            <a
                href="router.php?view=prospectos&action=dataport_export&entity=prospects&search=<?php echo urlencode($search); ?>&f_type=<?php echo urlencode($filter_type); ?>&f_status=<?php echo urlencode($filter_status); ?>"
                title="Exportar CSV"
                class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M8 12l4 4m0 0l4-4m-4 4V4"></path></svg>
            </a>
            <div class="inline-flex">
                <button
                    type="button"
                    title="Importar CSV"
                    data-prospects-import-open="1"
                    aria-label="Importar prospectos CSV"
                    class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
                >
                    <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                </button>
            </div>
            <button
                type="button"
                id="prospect-open-create"
                title="Nuevo prospecto"
                aria-label="Crear prospecto"
                class="<?php echo ui_button_classes('primary', 'md', true); ?>"
            >
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
            </button>
            <button
                type="button"
                data-prospects-tags-open
                title="Etiquetas"
                aria-label="Gestionar etiquetas de prospectos"
                class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
            ><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.53 0 1.039.211 1.414.586l7 7a2 2 0 010 2.828l-5.586 5.586a2 2 0 01-2.828 0l-7-7A2 2 0 014 10V5a2 2 0 012-2h1z"></path></svg></button>
            <?php if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso') && $gestor_modulos->tienePermiso('crm_core', 'configuracion_campos.ver', isset($current_group_id) ? (int) $current_group_id : null)): ?>
            <button
                type="button"
                title="Campos personalizados"
                aria-label="Campos personalizados de prospectos"
                hx-get="router.php?view=configuracion_campos&from=prospectos&entity_type=prospect"
                hx-target="#main-content"
                hx-push-url="admin.php?view=configuracion_campos&entity_type=prospect"
                class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
            ><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M7 12h10M10 17h4"></path></svg></button>
            <?php endif; ?>
            <button
                hx-get="router.php?view=prospectos&modo=ads_google"
                hx-target="#main-content"
                title="Google Ads"
                class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
            ><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M7 12h10M10 17h4"></path></svg></button>
        </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'prospectos';
        $moduleHeroTitle = 'Prospectos';
        $moduleHeroDescription = 'Gestión comercial y seguimiento operativo de oportunidades activas.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>
    <?php
        // MD4-200: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="prospectos"]`, porque ese
        // contenedor gobierna su propio interior y el compositor CoreList
        // prohíbe estructura del dominio dentro de él.
        //
        // `scope` estrena identidad (`prospects_mini`) en vez de reutilizar
        // `prospects_dashboard`: las filas que ese scope guarda en
        // `core_layouts` describen la geometría GridStack de trece widgets
        // (`kpi_resumen`, `estado_embudo`, …) que aquí ya no existen. Un scope
        // nuevo hace que ninguna cuenta arrastre coordenadas ni ids muertos y
        // deja intactas las filas antiguas por si hubiera que auditarlas.
        $coreMiniDashboard = [
            'container_id' => 'prospects-mini-dashboard',
            'scope' => 'prospects_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Prospectos',
            'catalog' => $prospectsMiniCatalog,
            'default_ids' => $prospectsMiniDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user_id ?? 0),
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    ?>
    <div class="min-w-0" data-core-list="prospectos" data-core-list-contract="v1" data-core-list-sort-mode="client" data-core-list-sort-preferences="prospects_grid_view_v1:sort" data-core-list-sort-parameter="sort">
    <?php
        $prospectActiveFilters = [];
        if ($filter_type !== '') {
            $prospectTypeLabels = ['persona' => 'Persona', 'autonomo' => 'Autónomo', 'empresa' => 'Empresa'];
            $prospectActiveFilters[] = [
                'label' => 'Tipo: ' . ($prospectTypeLabels[$filter_type] ?? ucfirst($filter_type)),
                'url' => $prospectFilterUrl(['f_type' => null]),
            ];
        }
        if ($filter_status !== '') {
            $prospectStatusLabels = [
                'nuevo' => 'Nuevo',
                'contactado' => 'Contactado',
                'calificado' => 'Calificado',
                'active' => 'Activos',
                'descartado' => 'Descartado',
                'convertido' => 'Convertido',
            ];
            $prospectActiveFilters[] = [
                'label' => 'Estado: ' . ($prospectStatusLabels[$filter_status] ?? ucfirst($filter_status)),
                'url' => $prospectFilterUrl(['f_status' => null]),
            ];
        }
        if ($filter_label_id > 0) {
            $prospectLabelName = 'Etiqueta #' . $filter_label_id;
            foreach ($available_labels as $availableLabel) {
                if ((int) ($availableLabel['id'] ?? 0) === $filter_label_id) {
                    $prospectLabelName = (string) ($availableLabel['name'] ?? $prospectLabelName);
                    break;
                }
            }
            $prospectActiveFilters[] = [
                'label' => 'Etiqueta: ' . $prospectLabelName,
                'url' => $prospectFilterUrl(['f_label' => null]),
            ];
        }
        if ($filter_links !== '') {
            $prospectActiveFilters[] = [
                'label' => 'Vínculos: ' . ($filter_links === 'with' ? 'Con vínculos' : 'Sin vínculos'),
                'url' => $prospectFilterUrl(['f_links' => null]),
            ];
        }
        if ($filter_created_from !== '' || $filter_created_to !== '') {
            $prospectActiveFilters[] = [
                'label' => 'Creación: ' . ($filter_created_from !== '' ? $filter_created_from : 'cualquiera') . ' → ' . ($filter_created_to !== '' ? $filter_created_to : 'cualquiera'),
                'url' => $prospectFilterUrl(['f_created_from' => null, 'f_created_to' => null]),
            ];
        }
        if ($filter_converted_from !== '' || $filter_converted_to !== '') {
            $prospectActiveFilters[] = [
                'label' => 'Conversión: ' . ($filter_converted_from !== '' ? $filter_converted_from : 'cualquiera') . ' → ' . ($filter_converted_to !== '' ? $filter_converted_to : 'cualquiera'),
                'url' => $prospectFilterUrl(['f_converted_from' => null, 'f_converted_to' => null]),
            ];
        }
    ?>
    <div id="prospect-filter-state" class="hidden" aria-hidden="true">
        <input type="hidden" id="prospect-filter-type" name="f_type" value="<?php echo s($filter_type); ?>">
        <input type="hidden" id="prospect-filter-status" name="f_status" value="<?php echo s($filter_status); ?>">
        <input type="hidden" id="prospect-filter-label" name="f_label" value="<?php echo (int) $filter_label_id; ?>">
        <input type="hidden" id="prospect-filter-links" name="f_links" value="<?php echo s($filter_links); ?>">
    </div>
    <?php if (!empty($prospectActiveFilters)): ?>
        <section class="mb-4 flex flex-wrap items-center gap-2" aria-label="Filtros activos">
            <span class="label-mono text-[9px] text-secondary">Filtros activos</span>
            <?php foreach ($prospectActiveFilters as $activeFilter): ?>
                <a
                    href="<?php echo s($prospectShellUrl((string) $activeFilter['url'])); ?>"
                    hx-get="<?php echo s((string) $activeFilter['url']); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    class="inline-flex items-center gap-1 rounded-md border border-tertiary/30 bg-tertiary/10 px-2 py-1 label-mono text-[9px] text-tertiary hover:bg-tertiary/15 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"
                >
                    <?php echo s((string) $activeFilter['label']); ?>
                    <span aria-hidden="true">×</span>
                    <span class="sr-only">Quitar filtro</span>
                </a>
            <?php endforeach; ?>
            <a
                href="<?php echo s($prospectShellUrl($prospectFilterUrl([], true))); ?>"
                hx-get="<?php echo s($prospectFilterUrl([], true)); ?>"
                hx-target="#main-content"
                hx-swap="innerHTML"
                class="label-mono text-[9px] text-secondary underline decoration-secondary/40 underline-offset-2 hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"
            >Limpiar filtros</a>
        </section>
    <?php endif; ?>
    <div id="import-status" role="status" aria-live="polite" class="mb-4"></div>

    <?php
        /*
         * GRUPOS DE FILTRO DECLARADOS, no un bloque de HTML.
         *
         * Los cuatro grupos escriben CUATRO parametros distintos (`f_type`,
         * `f_status`, `f_links`, `f_label`), asi que son COMBINABLES entre si;
         * dentro de cada grupo las opciones escriben el MISMO parametro con
         * valores distintos, y por eso cada grupo es de eleccion unica.
         *
         * Ni una URL cambia: `$prospectFilterUrl()` las sigue construyendo
         * igual y el parcial las emite literales.
         */
        /* core-table-filter-groups:prospectos:inicio */
        $prospectChipClass = 'px-2 py-1 rounded-md border focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40';
        $prospectRowClass = 'block w-full text-left focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40';
        $prospectFilterOption = static function (array $overrides, string $label, bool $selected, $value) use ($prospectFilterUrl, $prospectShellUrl): array {
            $optionUrl = $prospectFilterUrl($overrides);

            return [
                'value' => $value,
                'label' => $label,
                'selected' => $selected,
                'element' => 'a',
                'attributes' => [
                    'href' => $prospectShellUrl($optionUrl),
                    'hx-get' => $optionUrl,
                    'hx-target' => '#main-content',
                    'hx-swap' => 'innerHTML',
                ],
            ];
        };

        $prospectTypeGroupOptions = [];
        foreach ([
            ['value' => null, 'label' => 'Todos'],
            ['value' => 'persona', 'label' => 'Personas'],
            ['value' => 'autonomo', 'label' => 'Autónomos'],
            ['value' => 'empresa', 'label' => 'Empresas'],
        ] as $option) {
            $prospectTypeGroupOptions[] = $prospectFilterOption(
                ['f_type' => $option['value']],
                (string) $option['label'],
                $filter_type === (string) ($option['value'] ?? ''),
                $option['value']
            );
        }

        $prospectStatusGroupOptions = [];
        foreach ([
            ['value' => null, 'label' => 'Todos'],
            ['value' => 'nuevo', 'label' => 'Nuevo'],
            ['value' => 'contactado', 'label' => 'Contactado'],
            ['value' => 'calificado', 'label' => 'Calificado'],
            ['value' => 'active', 'label' => 'Activos'],
            ['value' => 'descartado', 'label' => 'Descartado'],
            ['value' => 'convertido', 'label' => 'Convertido'],
        ] as $option) {
            $prospectStatusGroupOptions[] = $prospectFilterOption(
                ['f_status' => $option['value']],
                (string) $option['label'],
                $filter_status === (string) ($option['value'] ?? ''),
                $option['value']
            );
        }

        $prospectLinksGroupOptions = [];
        foreach ([
            ['value' => null, 'label' => 'Todos'],
            ['value' => 'with', 'label' => 'Con vínculos'],
            ['value' => 'without', 'label' => 'Sin vínculos'],
        ] as $option) {
            $prospectLinksGroupOptions[] = $prospectFilterOption(
                ['f_links' => $option['value']],
                (string) $option['label'],
                $filter_links === (string) ($option['value'] ?? ''),
                $option['value']
            );
        }

        $prospectLabelGroupOptions = [
            $prospectFilterOption(['f_label' => null], 'Todas las etiquetas', $filter_label_id <= 0, null),
        ];
        foreach ($available_labels as $label) {
            $labelId = (int) ($label['id'] ?? 0);
            if ($labelId <= 0) {
                continue;
            }
            $prospectLabelGroupOptions[] = $prospectFilterOption(
                ['f_label' => $labelId],
                (string) ($label['name'] ?? ('Etiqueta #' . $labelId)),
                $filter_label_id === $labelId,
                $labelId
            );
        }

        $tableFilterGroups = [
            [
                'label' => 'Tipo de prospecto',
                'parameter' => 'f_type',
                'options' => $prospectTypeGroupOptions,
                'option_class' => $prospectChipClass,
            ],
            [
                // Seis estados reales mas la opcion neutra: cabe en chips.
                'label' => 'Estado',
                'parameter' => 'f_status',
                'options' => $prospectStatusGroupOptions,
                'option_class' => $prospectChipClass,
            ],
            [
                'label' => 'Vínculos',
                'parameter' => 'f_links',
                'options' => $prospectLinksGroupOptions,
                'option_class' => $prospectChipClass,
            ],
            [
                // Las etiquetas no son un conjunto acotado ni excluyente por
                // naturaleza: forma propia, lista desplazable. Se DECLARA; no
                // se deduce del nombre del parametro.
                'label' => 'Etiqueta',
                'parameter' => 'f_label',
                'shape' => 'labels',
                'open' => true,
                'options' => $prospectLabelGroupOptions,
                'container_class' => 'max-h-48 space-y-1 overflow-y-auto pr-1',
                'option_class' => $prospectRowClass,
            ],
        ];
        /* core-table-filter-groups:prospectos:fin */
        ob_start();
    ?>
        <a href="<?php echo s($prospectShellUrl($prospectFilterUrl([], true))); ?>" hx-get="<?php echo s($prospectFilterUrl([], true)); ?>" hx-target="#main-content" hx-swap="innerHTML" class="block border-t border-secondary/10 pt-3 label-mono text-[9px] text-secondary underline decoration-secondary/40 underline-offset-2 hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Limpiar filtros</a>
    <?php /* SALIDA DE ESCAPE: "Limpiar filtros" no es un grupo de opciones. */ ?>
    <?php $tableFiltersPopoverContentHtml = trim((string) ob_get_clean()); ?>

    <div id="prospects-bulk-panel" class="hidden mb-6 bg-surface border border-secondary/10 rounded-lg p-4">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Acciones masivas</p>
                <p class="label-mono text-[9px] text-primary">Seleccionados: <span id="prospects-bulk-selected-count">0</span></p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <form
                    hx-post="router.php?view=prospectos&modo=lista<?php echo $list_context_suffix; ?>&action=bulk_assign_label"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    class="flex flex-wrap items-end gap-2"
                >
                    <input type="hidden" name="prospect_ids" id="prospects-bulk-ids-assign" value="">
                    <select name="label_id" data-core-select data-core-select-placeholder="Etiqueta..." class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                        <option value="0">Etiqueta...</option>
                        <?php foreach ($available_labels as $label_bulk): ?>
                            <option value="<?php echo (int) ($label_bulk['id'] ?? 0); ?>"><?php echo s((string) ($label_bulk['name'] ?? 'Etiqueta')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Asignar etiqueta</button>
                </form>

                <form
                    hx-post="router.php?view=prospectos&modo=lista<?php echo $list_context_suffix; ?>&action=bulk_delete"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-confirm="¿Eliminar todos los prospectos seleccionados?"
                >
                    <input type="hidden" name="prospect_ids" id="prospects-bulk-ids-delete" value="">
                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar seleccionados</button>
                </form>
            </div>
        </div>
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-end gap-2 min-w-0">
        <button type="button" id="prospects-grid-refresh" class="<?php echo ui_button_classes('secondary', 'md', true); ?>" title="Refrescar">
            <svg class="w-4 h-4 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
        </button>
        <button
            type="button"
            hx-get="router.php?view=prospectos&modo=seguimiento"
            hx-target="#main-content"
                                hx-swap="innerHTML"
            hx-push-url="admin.php?view=prospectos&modo=seguimiento"
            class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill"
            title="Abrir seguimiento kanban"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h5v12H4zM10 6h5v7h-5zM16 6h4v9h-4z"></path></svg>
            <span>Seguimiento</span>
        </button>
        <?php
            $tableFiltersWrapId = 'prospects-grid-filter-wrap';
            $tableFiltersButtonId = 'prospects-grid-filter';
            $tableFiltersPopoverId = 'prospects-grid-filter-popover';
            $tableFiltersButtonLabel = 'Filtros' . (!empty($prospectActiveFilters) ? ' (' . count($prospectActiveFilters) . ')' : '');
            $tableFiltersPopoverWidthClass = 'w-[320px]';
            $tableFiltersCoreListPanel = 'filters';
            include __DIR__ . '/partials/core_table_filters_popover.php';
        ?>
        <select id="prospects-grid-sort" data-core-select data-core-select-search="false" data-core-select-placeholder="Orden" class="crm-mobile-fill <?php echo ui_field_classes('select', 'md', 'auto'); ?>">
            <option value="created_desc" <?php echo ($gridView['sort'] ?? 'created_desc') === 'created_desc' ? 'selected' : ''; ?>>Orden: recientes</option>
            <option value="name_asc" <?php echo ($gridView['sort'] ?? 'created_desc') === 'name_asc' ? 'selected' : ''; ?>>Orden: nombre A-Z</option>
            <option value="status_asc" <?php echo ($gridView['sort'] ?? 'created_desc') === 'status_asc' ? 'selected' : ''; ?>>Orden: estado</option>
        </select>
        <button type="button" id="prospects-grid-columns" data-core-list-toggle="columns" aria-expanded="false" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Columnas</button>
        <button type="button" id="prospects-reset-view" class="hidden crm-mobile-fill <?php echo ui_button_classes('secondary', 'md'); ?>">Restablecer vista</button>
    </div>
    <div id="prospects-active-tag-filters" class="hidden mb-4 bg-surface border border-secondary/10 rounded-md p-2"></div>
    <div id="prospects-tags-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="prospects-tags-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Prospectos · Organización</p>
                        <h3 id="prospects-tags-modal-title" class="core-pines-modal__title">Etiquetas de prospectos</h3>
                        <p class="core-pines-modal__description">Crea, actualiza o elimina las etiquetas que organizan el seguimiento comercial.</p>
                    </div>
                    <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar gestión de etiquetas" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">×</button>
                </header>
                <form id="prospects-tags-create-form" class="core-pines-modal__form">
                    <div class="core-pines-modal__body">
                        <div class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_120px] gap-3">
                            <div class="core-pines-modal__field min-w-0">
                                <label for="prospects-tags-create-name">Nombre</label>
                                <input id="prospects-tags-create-name" type="text" name="name" required autocomplete="off" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div class="core-pines-modal__field">
                                <label for="prospects-tags-create-color">Color</label>
                                <input id="prospects-tags-create-color" type="color" name="color" value="#3B82F6" class="core-pines-modal__input <?php echo ui_field_classes('color'); ?>">
                            </div>
                        </div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Crear etiqueta</button>
                    </footer>
                </form>
                <div class="core-pines-modal__body pt-0">
                    <h4 class="label-mono text-[10px] text-secondary">Etiquetas disponibles</h4>
                    <div id="prospects-tags-modal-list" data-auto-animate="1" class="min-w-0 max-h-72 overflow-x-auto overflow-y-auto overscroll-contain space-y-2"></div>
                </div>
            </section>
        </div>
    </div>
    <?php ob_start(); ?>
        <div class="flex flex-wrap gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-col-toggle="prospecto" data-core-list-column-toggle="prospecto" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($gridView['columns']['prospecto']) ? 'checked' : ''; ?>> Prospecto</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-col-toggle="contacto" data-core-list-column-toggle="contacto" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($gridView['columns']['contacto']) ? 'checked' : ''; ?>> Contacto</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-col-toggle="origen" data-core-list-column-toggle="origen" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($gridView['columns']['origen']) ? 'checked' : ''; ?>> Origen</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-col-toggle="estado" data-core-list-column-toggle="estado" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($gridView['columns']['estado']) ? 'checked' : ''; ?>> Estado</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-col-toggle="acciones" data-core-list-column-toggle="acciones" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($gridView['columns']['acciones']) ? 'checked' : ''; ?>> Acciones</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-grid-filter-toggle="hide_incomplete_persona" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($gridView['filters']['hide_incomplete_persona']) ? 'checked' : ''; ?>> Ocultar persona sin DNI</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-grid-filter-toggle="hide_incomplete_empresa" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($gridView['filters']['hide_incomplete_empresa']) ? 'checked' : ''; ?>> Ocultar empresa sin NIF</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'prospects-columns-panel';
        $tableColumnsClass = 'hidden mb-4 bg-surface border border-secondary/10 rounded-md p-3';
        $tableColumnsAttributes = ['data-core-list-panel' => 'columns'];
        include __DIR__ . '/partials/core_table_columns_panel.php';
    ?>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden min-w-0">
        <div class="overflow-x-auto">
            <table id="prospects-grid-table" class="w-full text-left border-separate [border-spacing:0_6px] min-w-[920px] lg:min-w-[1000px]">
                <thead>
                    <tr class="bg-neutral/50 border-b border-secondary/10">
                        <th class="bulk-advanced-col hidden px-4 py-4">
                            <input type="checkbox" id="prospects-bulk-select-all" class="<?php echo ui_field_classes('choice'); ?>">
                        </th>
                        <th data-grid-col="prospecto" data-core-list-column="prospecto" data-core-list-sort-column="prospecto" data-core-list-sort-asc-value="name_asc" data-core-list-sort-current="<?php echo s((string) ($gridView['sort'] ?? 'created_desc')); ?>" aria-sort="<?php echo ($gridView['sort'] ?? '') === 'name_asc' ? 'ascending' : 'none'; ?>" class="px-6 py-4 label-mono text-secondary <?php echo !empty($gridView['columns']['prospecto']) ? '' : 'hidden'; ?>"><button type="button" data-core-list-sort-trigger="1" class="inline-flex items-center gap-1.5 text-inherit transition-colors hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" aria-label="Ordenar por prospecto"><span>Prospecto</span><span aria-hidden="true" data-core-list-sort-indicator><?php echo ($gridView['sort'] ?? '') === 'name_asc' ? '↑' : '↕'; ?></span></button></th>
                        <th data-grid-col="contacto" data-core-list-column="contacto" class="px-6 py-4 label-mono text-secondary <?php echo !empty($gridView['columns']['contacto']) ? '' : 'hidden'; ?>">Contacto</th>
                        <th data-grid-col="origen" data-core-list-column="origen" class="px-6 py-4 label-mono text-secondary <?php echo !empty($gridView['columns']['origen']) ? '' : 'hidden'; ?>">Origen</th>
                        <th data-grid-col="estado" data-core-list-column="estado" data-core-list-sort-column="estado" data-core-list-sort-asc-value="status_asc" data-core-list-sort-current="<?php echo s((string) ($gridView['sort'] ?? 'created_desc')); ?>" aria-sort="<?php echo ($gridView['sort'] ?? '') === 'status_asc' ? 'ascending' : 'none'; ?>" class="px-6 py-4 label-mono text-secondary <?php echo !empty($gridView['columns']['estado']) ? '' : 'hidden'; ?>"><button type="button" data-core-list-sort-trigger="1" class="inline-flex items-center gap-1.5 text-inherit transition-colors hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" aria-label="Ordenar por estado"><span>Estado</span><span aria-hidden="true" data-core-list-sort-indicator><?php echo ($gridView['sort'] ?? '') === 'status_asc' ? '↑' : '↕'; ?></span></button></th>
                        <th data-grid-col="acciones" data-core-list-column="acciones" class="px-6 py-4 label-mono text-secondary text-right <?php echo !empty($gridView['columns']['acciones']) ? '' : 'hidden'; ?>">Acciones</th>
                    </tr>
                </thead>
                <tbody id="prospects-grid-body" data-auto-animate="1" class="divide-y divide-secondary/10">
                    <?php if ($prospectsListError !== null): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-16 text-center">
                                <?php
                                $coreState = [
                                    'kind' => 'error',
                                    'tone' => 'danger',
                                    'message' => $prospectsListError,
                                    'region' => 'table',
                                    'attributes' => ['data-prospects-list-error' => '1'],
                                ];
                                include __DIR__ . '/partials/core_state.php';
                                unset($coreState);
                                ?>
                            </td>
                        </tr>
                    <?php elseif (empty($prospects)): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-16 text-center">
                                <?php
                                $prospectsHasActiveFilters = $search !== '' || $filter_type !== '' || $filter_status !== '' || $filter_created_from !== '' || $filter_created_to !== '' || $filter_converted_from !== '' || $filter_converted_to !== '' || $filter_label_id > 0 || $filter_links !== '';
                                $coreState = [
                                    'kind' => $prospectsHasActiveFilters ? 'no_results' : 'empty',
                                    'tone' => 'neutral',
                                    'message' => $prospectsHasActiveFilters ? 'No se encontraron prospectos con los filtros actuales.' : 'Sin prospectos registrados.',
                                    'region' => 'table',
                                ];
                                include __DIR__ . '/partials/core_state.php';
                                unset($coreState, $prospectsHasActiveFilters);
                                ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($prospects as $prospect): ?>
                            <?php
                            $status = (string) ($prospect['status'] ?? 'nuevo');
                            $statusText = ucfirst($status);
                            $prospect_type_raw = strtolower(trim((string) ($prospect['prospect_type'] ?? 'persona')));
                            $prospect_type_row = in_array($prospect_type_raw, ['persona', 'autonomo', 'empresa'], true) ? $prospect_type_raw : 'persona';
                            $prospect_dni = trim((string) ($prospect['dni'] ?? ''));
                            $has_tax_id = $prospect_dni !== '';
                            $statusClass = ui_badge_state_classes('prospecto', $status, 'dot', 'sm');
                            ?>
                            <?php
                            $prospect_detail_url = 'router.php?view=prospecto_ficha&id=' . (int) ($prospect['id'] ?? 0) . $list_context_suffix;
                            $prospect_detail_push_url = 'admin.php?view=prospecto_ficha&id=' . (int) ($prospect['id'] ?? 0) . $list_context_suffix;
                            $rowLabels = $prospect_labels_map[(int) ($prospect['id'] ?? 0)] ?? [];
                            $rowRepresentatives = $prospect_client_link_rows_map[(int) ($prospect['id'] ?? 0)] ?? [];
                            $rowRepresentativeNames = $prospect_client_link_names_map[(int) ($prospect['id'] ?? 0)] ?? [];
                            ?>
                            <tr
                                class="group bg-surface hover:bg-neutral/20 transition-colors duration-150"
                                data-prospect-row="1"
                                data-prospect-id="<?php echo (int) ($prospect['id'] ?? 0); ?>"
                                data-sort-name="<?php echo s(mb_strtolower((string) ($prospect['name'] ?? ''), 'UTF-8')); ?>"
                                data-sort-status="<?php echo s($status); ?>"
                                data-sort-created="<?php echo s((string) ($prospect['created_at'] ?? '')); ?>"
                                data-prospect-type="<?php echo s($prospect_type_row); ?>"
                                data-has-tax-id="<?php echo $has_tax_id ? '1' : '0'; ?>"
                                data-prospect-tag-ids="<?php echo s(implode(',', array_values(array_filter(array_map(static fn (array $it): int => (int) ($it['id'] ?? 0), $rowLabels), static fn (int $v): bool => $v > 0)))); ?>"
                            >
                                <td class="bulk-advanced-col hidden px-4 py-4 align-top">
                                    <input type="checkbox" class="prospects-bulk-checkbox <?php echo ui_field_classes('choice'); ?>" value="<?php echo (int) ($prospect['id'] ?? 0); ?>">
                                </td>
                                <td data-grid-col="prospecto" data-core-list-column="prospecto" class="px-6 py-4 <?php echo !empty($gridView['columns']['prospecto']) ? '' : 'hidden'; ?>">
                                    <?php
                                    $commercialIdentityEntityType = 'prospect'; $commercialIdentityRow = $prospect; $commercialIdentitySize = 40; $commercialIdentityClass = 'h-8 w-8 shrink-0 align-middle mr-2'; $commercialIdentityAlt = '';
                                    include __DIR__ . '/partials/commercial_identity_avatar.php';
                                    unset($commercialIdentityEntityType, $commercialIdentityRow, $commercialIdentitySize, $commercialIdentityClass, $commercialIdentityAlt);
                                    ?>
                                    <button
                                        type="button"
                                        hx-get="<?php echo s($prospect_detail_url); ?>"
                                        hx-push-url="<?php echo s($prospect_detail_push_url); ?>"
                                        hx-target="#main-content"
                                        hx-swap="innerHTML"
                                        class="font-bold text-primary hover:text-tertiary transition-colors"
                                        data-core-hover-card="1"
                                        data-hover-entity-type="prospect"
                                        data-hover-entity-id="<?php echo (int) ($prospect['id'] ?? 0); ?>"
                                    ><?php echo s((string) ($prospect['name'] ?? '')); ?></button>
                                    <button
                                        type="button"
                                        class="label-mono text-[8px] <?php echo $prospect_type_row === 'empresa' ? 'text-indigo-700' : ($prospect_type_row === 'autonomo' ? 'text-teal-700' : 'text-sky-700'); ?> inline-flex items-center"
                                        data-inline-edit="1"
                                        data-field="prospect_type"
                                        data-value="<?php echo s($prospect_type_row); ?>"
                                        title="Doble click para editar"
                                    >
                                        <?php echo $prospect_type_row === 'empresa' ? 'EMPRESA' : ($prospect_type_row === 'autonomo' ? 'AUTÓNOMO' : 'PERSONA'); ?>
                                    </button>
                                    <p class="label-mono text-[9px] text-secondary">DNI/NIE: <?php echo s((string) ($prospect['dni'] ?? '---')); ?></p>
                                    <?php if ($prospect_type_row === 'empresa' && !empty($rowRepresentatives)): ?>
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <span class="label-mono text-[9px] text-secondary">Representantes:</span>
                                            <?php foreach (array_slice($rowRepresentatives, 0, 3) as $representative): ?>
                                                <?php
                                                $representativeId = (int) ($representative['id'] ?? 0);
                                                $representativeName = trim((string) ($representative['name'] ?? ''));
                                                if ($representativeId <= 0 || $representativeName === '') {
                                                    continue;
                                                }
                                                ?>
                                                <button
                                                    type="button"
                                                    hx-get="<?php echo s('router.php?view=clientes&modo=detalle&id=' . $representativeId); ?>"
                                                    hx-target="#main-content"
                                                    hx-swap="innerHTML"
                                                    class="label-mono text-[9px] text-secondary underline decoration-secondary/40 underline-offset-2 hover:text-tertiary transition-colors"
                                                    data-core-hover-card="1"
                                                    data-hover-entity-type="client"
                                                    data-hover-entity-id="<?php echo $representativeId; ?>"
                                                ><?php echo s($representativeName); ?></button>
                                            <?php endforeach; ?>
                                            <?php if (count($rowRepresentativeNames) > 3): ?>
                                                <span class="label-mono text-[9px] text-secondary">+<?php echo count($rowRepresentativeNames) - 3; ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <span class="bulk-advanced-id hidden label-mono text-[8px] text-secondary">#<?php echo str_pad((string) ((int) ($prospect['id'] ?? 0)), 4, '0', STR_PAD_LEFT); ?></span>
                                    <?php if (!empty($rowLabels)): ?>
                                        <div class="flex flex-wrap gap-1 mt-2">
                                            <?php foreach ($rowLabels as $rowLabel): ?>
                                                <span class="inline-flex items-center rounded-xs border border-secondary/15 bg-neutral/40 overflow-hidden">
                                                    <button type="button" data-prospect-tag-filter="<?php echo (int) ($rowLabel['id'] ?? 0); ?>" class="<?php echo ui_label_dot_classes('xs'); ?> px-2 py-0.5 hover:bg-neutral/70" style="<?php echo s(ui_label_dot_style((string) ($rowLabel['color'] ?? ''))); ?>">
                                                        <?php echo s((string) ($rowLabel['name'] ?? '')); ?>
                                                    </button>
                                                    <?php if ((int) ($rowLabel['assignment_id'] ?? 0) > 0): ?>
                                                        <button type="button" data-prospect-tag-remove="<?php echo (int) ($rowLabel['assignment_id'] ?? 0); ?>" data-prospect-tag-id="<?php echo (int) ($rowLabel['id'] ?? 0); ?>" class="px-1.5 py-0.5 text-[9px] text-secondary hover:text-red-600 hover:bg-neutral/70">×</button>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td data-grid-col="contacto" data-core-list-column="contacto" class="px-6 py-4 <?php echo !empty($gridView['columns']['contacto']) ? '' : 'hidden'; ?>">
                                    <p class="text-[11px] font-medium text-primary"><?php echo s((string) ($prospect['email'] ?? '---')); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($prospect['phone'] ?? '---')); ?></p>
                                </td>
                                <td data-grid-col="origen" data-core-list-column="origen" class="px-6 py-4 <?php echo !empty($gridView['columns']['origen']) ? '' : 'hidden'; ?>">
                                    <button
                                        type="button"
                                        class="text-[11px] text-primary text-left"
                                        data-inline-edit="1"
                                        data-field="source"
                                        data-value="<?php echo s((string) ($prospect['source'] ?? '')); ?>"
                                        title="Doble click para editar"
                                    ><?php echo s((string) ($prospect['source'] ?? '---')); ?></button>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo !empty($prospect['created_at']) ? s(date('d/m/Y H:i', strtotime((string) $prospect['created_at']))) : '---'; ?></p>
                                </td>
                                <td data-grid-col="estado" data-core-list-column="estado" class="px-6 py-4 <?php echo !empty($gridView['columns']['estado']) ? '' : 'hidden'; ?>">
                                    <button
                                        type="button"
                                        class="<?php echo $statusClass; ?>"
                                        data-inline-edit="1"
                                        data-field="status"
                                        data-value="<?php echo s($status); ?>"
                                        title="Doble click para editar"
                                    >
                                        <?php echo s($statusText); ?>
                                    </button>
                                </td>
                                <?php
                                $labelIds = array_map(static fn (array $it): int => (int) ($it['id'] ?? 0), $rowLabels);
                                $labelIds = array_values(array_filter($labelIds, static fn (int $v): bool => $v > 0));
                                $labelIdsCsv = implode(',', $labelIds);
                                $labelNamesCsv = implode(', ', array_values(array_map(static fn (array $it): string => (string) ($it['name'] ?? ''), $rowLabels)));
                                $relatedClientIds = $prospect_client_links_map[(int) ($prospect['id'] ?? 0)] ?? [];
                                $relatedClientIds = array_values(array_filter(array_map('intval', (array) $relatedClientIds), static fn (int $v): bool => $v > 0));
                                $relatedClientIdsCsv = implode(',', $relatedClientIds);
                                $relatedProspectIds = $prospect_prospect_links_map[(int) ($prospect['id'] ?? 0)] ?? [];
                                $relatedProspectIds = array_values(array_filter(array_map('intval', (array) $relatedProspectIds), static fn (int $v): bool => $v > 0));
                                $relatedProspectIdsCsv = implode(',', $relatedProspectIds);
                                ?>
                                <td data-grid-col="acciones" data-core-list-column="acciones" class="px-6 py-4 text-right <?php echo !empty($gridView['columns']['acciones']) ? '' : 'hidden'; ?>">
                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                        <button
                                            type="button"
                                            data-core-media-picker-open="1"
                                            data-core-media-entity-type="prospect"
                                            data-core-media-entity-id="<?php echo (int) ($prospect['id'] ?? 0); ?>"
                                            data-core-media-target-label="Archivos de <?php echo s((string) ($prospect['name'] ?? 'Prospecto')); ?>"
                                            class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                            title="Medios"
                                            aria-label="Abrir medios del prospecto"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21.44 11.05 12.25 20.24a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 115.66 5.66l-9.2 9.19a2 2 0 11-2.83-2.83l8.49-8.48"></path></svg>
                                        </button>
                                        <button
                                            type="button"
                                            data-prospect-tag-assign-btn="<?php echo (int) ($prospect['id'] ?? 0); ?>"
                                            class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                            title="Asignar etiquetas"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.53 0 1.039.211 1.414.586l7 7a2 2 0 010 2.828l-5.586 5.586a2 2 0 01-2.828 0l-7-7A2 2 0 014 10V5a2 2 0 012-2h1z"></path></svg>
                                        </button>
                                        <button
                                            type="button"
                                            hx-get="<?php echo s($prospect_detail_url); ?>"
                                            hx-push-url="<?php echo s($prospect_detail_push_url); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                                            class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                            title="Ver"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                        </button>
                                        <button
                                            type="button"
                                            data-prospect-action="edit"
                                            data-id="<?php echo (int) $prospect['id']; ?>"
                                            data-first-name="<?php echo s((string) ($prospect['first_name'] ?? '')); ?>"
                                            data-last-name1="<?php echo s((string) ($prospect['last_name1'] ?? '')); ?>"
                                            data-last-name2="<?php echo s((string) ($prospect['last_name2'] ?? '')); ?>"
                                            data-name="<?php echo s((string) ($prospect['name'] ?? '')); ?>"
                                            data-prospect-type="<?php echo s((string) ($prospect['prospect_type'] ?? 'persona')); ?>"
                                            data-dni="<?php echo s((string) ($prospect['dni'] ?? '')); ?>"
                                            data-document-type="<?php echo s((string) ($prospect['document_type'] ?? '')); ?>"
                                            data-nationality="<?php echo s((string) ($prospect['nationality'] ?? '')); ?>"
                                            data-iban="<?php echo s((string) ($prospect['iban'] ?? '')); ?>"
                                            data-email="<?php echo s((string) ($prospect['email'] ?? '')); ?>"
                                            data-phone="<?php echo s((string) ($prospect['phone'] ?? '')); ?>"
                                            data-address="<?php echo s((string) ($prospect['address'] ?? '')); ?>"
                                            data-zip-code="<?php echo s((string) ($prospect['zip_code'] ?? '')); ?>"
                                            data-city="<?php echo s((string) ($prospect['city'] ?? '')); ?>"
                                            data-province="<?php echo s((string) ($prospect['province'] ?? '')); ?>"
                                            data-source="<?php echo s((string) ($prospect['source'] ?? '')); ?>"
                                            data-status="<?php echo s((string) ($prospect['status'] ?? 'nuevo')); ?>"
                                            data-avatar-style="<?php echo s((string) ($prospect['avatar_style'] ?? 'initials')); ?>"
                                            data-notes="<?php echo s((string) ($prospect['notes'] ?? '')); ?>"
                                            data-created-at="<?php echo s(!empty($prospect['created_at']) ? date('d/m/Y H:i', strtotime((string) $prospect['created_at'])) : ''); ?>"
                                            data-label-ids="<?php echo s($labelIdsCsv); ?>"
                                            data-label-names="<?php echo s($labelNamesCsv); ?>"
                                            data-related-client-ids="<?php echo s($relatedClientIdsCsv); ?>"
                                            data-related-prospect-ids="<?php echo s($relatedProspectIdsCsv); ?>"
                                            data-custom-fields="<?php echo s((string) json_encode($prospect_custom_values_map[(int) $prospect['id']] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                                            aria-label="Editar prospecto"
                                            class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                            title="Editar"
                                        >
                                            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                        </button>
                                        <?php if (($prospect['status'] ?? '') !== 'convertido'): ?>
                                            <form hx-post="<?php echo s('router.php?view=prospectos&action=convert' . $list_context_suffix); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Convertir este prospecto en cliente?" class="inline">
                                                <input type="hidden" name="id" value="<?php echo (int) $prospect['id']; ?>">
                                                <button type="submit" class="p-2 bg-emerald-500/10 rounded-xs text-emerald-700 hover:text-emerald-800 border border-emerald-500/20 transition-all" title="Convertir a cliente">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form data-prospect-delete-form="1" method="post" action="<?php echo s('router.php?view=prospectos&action=delete' . $list_context_suffix); ?>" class="inline">
                                            <input type="hidden" name="id" value="<?php echo (int) $prospect['id']; ?>">
                                            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($prospectsListError === null): ?>
            <div id="prospects-grid-empty-by-columns" class="hidden px-6 py-8 text-center border-t border-secondary/10">
                <?php
                $coreState = [
                    'kind' => 'no_results',
                    'tone' => 'neutral',
                    'message' => 'No hay registros visibles con los filtros de columnas.',
                    'region' => 'inline',
                    'class' => 'core-state--compact',
                ];
                include __DIR__ . '/partials/core_state.php';
                unset($coreState);
                ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($prospectsListError === null): ?>
    <div class="mt-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <p id="prospects-count-summary" class="label-mono text-[10px] text-secondary">
            Mostrando <span id="prospects-count-visible"><?php echo count($prospects); ?></span> de <span id="prospects-count-total"><?php echo (int) $prospectsTotal; ?></span> prospectos
            <?php if ($cursor_mode): ?>
                · Modo cursor
            <?php else: ?>
                · Página <?php echo (int) $page; ?> de <?php echo (int) $totalPages; ?>
            <?php endif; ?>
        </p>
        <div class="flex items-center gap-2">
            <label class="label-mono text-[10px] text-secondary">Por página</label>
            <select
                id="prospects-per-page"
                data-core-select
                data-core-select-search="false"
                data-core-select-placeholder="Por página"
                class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>"
                hx-get="<?php echo s($list_base_url); ?>"
                hx-trigger="change"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                hx-include="#prospect-filter-state"
                hx-vals='{"page":"1"}'
                name="per_page"
            >
                <?php foreach ([25, 50, 100, 200] as $optPerPage): ?>
                    <option value="<?php echo $optPerPage; ?>" <?php echo $perPage === $optPerPage ? 'selected' : ''; ?>><?php echo $optPerPage; ?></option>
                <?php endforeach; ?>
            </select>
            <button
                <?php echo ($cursor_mode ? !$has_prev_cursor : $page <= 1) ? 'disabled' : ''; ?>
                hx-get="<?php echo s($list_page_base_url . '&' . ($cursor_mode ? ('cursor=' . urlencode($cursor_prev) . '&cursor_dir=prev') : ('page=' . max(1, $page - 1))) . '&per_page=' . $perPage); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                class="border-secondary/20 <?php echo ($cursor_mode ? !$has_prev_cursor : $page <= 1) ? 'text-secondary/40' : 'text-primary hover:text-tertiary'; ?>"
            >Anterior</button>
            <button
                <?php echo ($cursor_mode ? !$has_next_cursor : $page >= $totalPages) ? 'disabled' : ''; ?>
                hx-get="<?php echo s($list_page_base_url . '&' . ($cursor_mode ? ('cursor=' . urlencode($cursor_next) . '&cursor_dir=next') : ('page=' . min($totalPages, $page + 1))) . '&per_page=' . $perPage); ?>"
                                        hx-target="#main-content"
                                        hx-swap="innerHTML"
                class="border-secondary/20 <?php echo ($cursor_mode ? !$has_next_cursor : $page >= $totalPages) ? 'text-secondary/40' : 'text-primary hover:text-tertiary'; ?>"
            >Siguiente</button>
        </div>
    </div>
    <?php endif; ?>

    <?php
    $prospect_custom_field_identity_kind = static fn (array $definition): string => CustomFieldService::identityKind($definition);
    $render_prospect_custom_field = static function (array $definition, string $identityKind = ''): void {
        $custom_field_definition = $definition;
        $custom_field_entity = 'prospect';
        $custom_field_identity_kind = $identityKind;
        include __DIR__ . '/partials/custom_field_control.php';
    };
    ?>
    <div id="prospect-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide core-pines-modal--commercial">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="prospect-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div class="min-w-0">
                        <p class="core-pines-modal__eyebrow">Prospectos · Ficha comercial</p>
                        <h3 id="prospect-modal-title" class="core-pines-modal__title text-balance">Lead</h3>
                        <p class="core-pines-modal__description text-pretty">Captura primero los datos comerciales esenciales.</p>
                    </div>
                    <button type="button" id="prospect-modal-close" data-core-pines-modal-close="1" aria-label="Cerrar prospecto" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">
                        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </header>

                <form id="prospect-modal-form" data-core-select-engine="native" hx-post="router.php?view=prospectos&action=create" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" enctype="multipart/form-data" hx-disabled-elt="#prospect-submit-button" hx-indicator="#prospect-submit-button" class="core-pines-modal__form">
                    <input type="hidden" name="id" id="prospect-id">
                    <div class="core-pines-modal__body grid-cols-1 md:grid-cols-2 min-w-0 overflow-y-auto overscroll-contain">

                    <div class="core-pines-modal__section-heading md:col-span-2">
                        <span class="text-sm font-semibold text-primary">Datos del lead</span>
                        <span class="h-px flex-1 bg-secondary/10"></span>
                    </div>
                    <div class="core-pines-modal__field min-w-0 md:col-span-2">
                        <?php
                        $commercialIdentityPickerIdPrefix = 'prospect-avatar-style';
                        $commercialIdentityPickerSelectedStyle = 'initials';
                        $commercialIdentityPickerPreviewSeed = 'nuevo-prospecto';
                        include __DIR__ . '/partials/commercial_identity_picker.php';
                        unset($commercialIdentityPickerIdPrefix, $commercialIdentityPickerSelectedStyle, $commercialIdentityPickerPreviewSeed);
                        ?>
                    </div>
                    <div class="core-pines-modal__field min-w-0 md:col-span-2 core-filepond-compact">
                        <label for="prospect-avatar-file">Foto privada</label>
                        <input id="prospect-avatar-file" type="file" name="avatar_file" accept="image/jpeg,image/png,image/gif,image/webp" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="5MB" data-core-filepond-label-idle="Arrastra una foto o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" class="core-pines-modal__input <?php echo ui_field_classes('file'); ?>">
                        <p class="core-pines-modal__help">Máximo 5 MB. Las fotos de más de 900 KB se optimizan al guardar.</p>
                    </div>

                    <div class="core-pines-modal__field min-w-0 md:col-span-2">
                        <label for="prospect-type">Tipo</label>
                            <select id="prospect-type" name="prospect_type" data-core-select autocomplete="off" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <option value="persona">Persona</option>
                                <option value="autonomo">Autónomo</option>
                                <option value="empresa">Empresa</option>
                            </select>
                    </div>

                    <div id="prospect-created-at-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden>
                        <label for="prospect-created-at">Fecha de registro</label>
                        <input id="prospect-created-at" type="text" autocomplete="off" class="core-pines-modal__input text-secondary <?php echo ui_field_classes('text'); ?>" readonly>
                    </div>

                    <div id="prospect-first-name-wrap" class="core-pines-modal__field min-w-0">
                        <label id="prospect-first-name-label" for="prospect-first-name">Nombre</label>
                        <input id="prospect-first-name" type="text" name="first_name" autocomplete="given-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div id="prospect-last-name1-wrap" class="core-pines-modal__field min-w-0">
                        <label for="prospect-last-name1">Primer apellido</label>
                        <input id="prospect-last-name1" type="text" name="last_name1" autocomplete="family-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div id="prospect-last-name2-wrap" class="core-pines-modal__field min-w-0">
                        <label for="prospect-last-name2">Segundo apellido</label>
                        <input id="prospect-last-name2" type="text" name="last_name2" autocomplete="additional-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div id="prospect-name-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden>
                        <label id="prospect-name-label" for="prospect-name">Razón social</label>
                        <input id="prospect-name" type="text" name="name" autocomplete="organization" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__section-heading md:col-span-2">
                        <span class="text-sm font-semibold text-primary">Identificación</span>
                        <span class="h-px flex-1 bg-secondary/10"></span>
                    </div>
                    <div class="core-pines-modal__field min-w-0" data-identity-document-type-field="1">
                        <label for="prospect-document-type">Tipo de documento</label>
                        <select id="prospect-document-type" name="document_type" data-core-select class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                            <option value="">Seleccionar…</option>
                            <option value="dni">DNI</option>
                            <option value="nie">NIE</option>
                            <option value="passport">Pasaporte</option>
                            <option value="cif">CIF</option>
                        </select>
                    </div>
                    <div class="core-pines-modal__field min-w-0">
                        <label id="prospect-dni-label" for="prospect-dni">DNI/NIE</label>
                        <input id="prospect-dni" type="text" name="dni" data-core-mask="dni_nie" autocomplete="off" spellcheck="false" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="core-pines-modal__field min-w-0" data-identity-nationality-field="1" hidden>
                        <label for="prospect-nationality">Nacionalidad</label>
                        <input id="prospect-nationality" type="text" name="nationality" autocomplete="country-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-iban">IBAN habitual <span class="font-normal text-secondary">(opcional)</span></label>
                        <input id="prospect-iban" type="text" name="iban" autocomplete="off" data-core-mask="iban" aria-describedby="prospect-iban-help" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" placeholder="ES00 0000 0000 0000 0000 0000">
                        <p id="prospect-iban-help" class="core-pines-modal__help">Déjalo vacío si todavía no dispones de la cuenta.</p>
                    </div>

                    <div class="core-pines-modal__section-heading md:col-span-2">
                        <span class="text-sm font-semibold text-primary">Contacto</span>
                        <span class="h-px flex-1 bg-secondary/10"></span>
                    </div>

                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-phone">Teléfono</label>
                        <input id="prospect-phone" type="tel" name="phone" data-core-mask="phone_es" autocomplete="tel" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-email">Correo electrónico</label>
                        <input id="prospect-email" type="email" name="email" data-core-mask="email_sanitize" autocomplete="email" spellcheck="false" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div id="prospect-representatives-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden>
                        <div class="flex items-center justify-between mb-2">
                            <label for="prospect-representative-tags">Representantes (clientes persona/autónomo)</label>
                            <button type="button" id="prospect-representative-quick-add" aria-label="Añadir representante" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">+</button>
                        </div>
                        <input id="prospect-representative-tags" type="text" autocomplete="off" placeholder="Buscar representante por nombre o correo…" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        <div id="prospect-representative-selected-summary" class="label-mono text-[9px] text-secondary mt-2">Seleccionados: 0</div>
                        <select id="prospect-representative-ids" name="related_client_ids[]" multiple class="hidden" aria-hidden="true" tabindex="-1">
                            <?php foreach ($representative_options as $representative_option): ?>
                                <option
                                    value="<?php echo (int) ($representative_option['id'] ?? 0); ?>"
                                    data-name="<?php echo s((string) ($representative_option['name'] ?? '')); ?>"
                                    data-email="<?php echo s((string) ($representative_option['email'] ?? '')); ?>"
                                ><?php echo s((string) ($representative_option['name'] ?? '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1.5 text-[11px] text-secondary">Escribe para buscar y añade uno o varios representantes sin cargar una lista visible gigante.</p>
                    </div>
                    <div id="prospect-related-prospects-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden>
                        <label for="prospect-related-prospect-tags">Leads vinculados</label>
                        <input id="prospect-related-prospect-tags" type="text" autocomplete="off" placeholder="Buscar lead por nombre o correo…" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        <div id="prospect-related-prospect-selected-summary" class="label-mono text-[9px] text-secondary mt-2">Seleccionados: 0</div>
                        <select id="prospect-related-prospect-ids" name="related_prospect_ids[]" multiple class="hidden" aria-hidden="true" tabindex="-1">
                            <?php foreach ($form_prospect_options as $prospect_option): ?>
                                <option
                                    value="<?php echo (int) ($prospect_option['id'] ?? 0); ?>"
                                    data-name="<?php echo s((string) ($prospect_option['name'] ?? '')); ?>"
                                    data-email="<?php echo s((string) ($prospect_option['email'] ?? '')); ?>"
                                ><?php echo s((string) ($prospect_option['name'] ?? '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1.5 text-[11px] text-secondary">Escribe para buscar leads y vincularlos sin desplegar toda la base.</p>
                    </div>

                    <div class="core-pines-modal__section-heading md:col-span-2">
                        <span class="text-sm font-semibold text-primary">Dirección</span>
                        <span class="h-px flex-1 bg-secondary/10"></span>
                    </div>

                    <div class="core-pines-modal__field min-w-0 md:col-span-2">
                        <label for="prospect-address">Dirección</label>
                        <input id="prospect-address" type="text" name="address" autocomplete="street-address" data-address-autocomplete="1" data-addr-zip-target="#prospect-zip-code" data-addr-city-target="#prospect-city" data-addr-province-target="#prospect-province" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-zip-code">Código postal</label>
                        <input id="prospect-zip-code" type="text" name="zip_code" data-core-mask="postal_es" autocomplete="postal-code" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-city">Ciudad</label>
                        <input id="prospect-city" type="text" name="city" autocomplete="address-level2" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-province">Provincia</label>
                        <input id="prospect-province" type="text" name="province" autocomplete="address-level1" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <?php if (!empty($prospect_custom_groups)): ?>
                        <?php
                        /*
                         * LAS SECCIONES SE PINTAN COMO PESTANAS DEL MISMO MODAL: un
                         * encabezado por grupo, con el patron que este modal YA usa
                         * para "Seguimiento" unas lineas mas abajo.
                         *
                         * El encabezado sale SOLO cuando hay mas de un grupo. Con
                         * una base recien migrada -todo en `general`- el marcado que
                         * se emite es exactamente el de antes: ni un `<div>` de mas.
                         */
                        $prospectCustomMultiSection = count($prospect_custom_groups) > 1;
                        ?>
                        <?php foreach ($prospect_custom_groups as $prospect_custom_group): ?>
                            <?php
                            $prospectGroupRendered = array_values(array_filter(
                                $prospect_custom_group['definitions'],
                                static fn (array $definition): bool => $prospect_custom_field_identity_kind($definition) === ''
                            ));
                            ?>
                            <?php if ($prospectGroupRendered === []) { continue; } ?>
                            <?php if ($prospectCustomMultiSection): ?>
                                <div class="core-pines-modal__section-heading md:col-span-2">
                                    <span class="text-sm font-semibold text-primary"><?php echo s((string) $prospect_custom_group['label']); ?></span>
                                    <span class="h-px flex-1 bg-secondary/10"></span>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($prospectGroupRendered as $custom_def): ?>
                                <?php $render_prospect_custom_field($custom_def); ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <div class="core-pines-modal__section-heading md:col-span-2">
                        <span class="text-sm font-semibold text-primary">Seguimiento</span>
                        <span class="h-px flex-1 bg-secondary/10"></span>
                    </div>

                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-source">Origen</label>
                        <input id="prospect-source" type="text" name="source" autocomplete="off" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospect-status">Estado</label>
                        <select id="prospect-status" name="status" data-core-select data-core-select-placeholder="Estado" autocomplete="off" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                            <option value="nuevo">Nuevo</option>
                            <option value="contactado">Contactado</option>
                            <option value="calificado">Calificado</option>
                            <option value="descartado">Descartado</option>
                        </select>
                    </div>

                    <div class="core-pines-modal__field min-w-0 md:col-span-2">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <label id="prospect-notes-label">Notas</label>
                        </div>
                        <div id="prospect-notes-editor" aria-labelledby="prospect-notes-label" class="core-pines-modal__editor w-full"></div>
                        <input id="prospect-notes" type="hidden" name="notes" value="">
                        <input id="prospect-notes-json" type="hidden" value="">
                        <textarea id="prospect-notes-fallback" rows="4" aria-labelledby="prospect-notes-label" autocomplete="off" class="core-pines-modal__input hidden mt-2 <?php echo ui_field_classes('textarea'); ?>" placeholder="Notas del prospecto…"></textarea>
                    </div>

                    <div class="core-pines-modal__field min-w-0 md:col-span-2">
                        <label for="prospect-label-search">Etiquetas</label>
                        <input id="prospect-label-search" type="text" autocomplete="off" placeholder="Buscar y añadir etiquetas…" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        <select id="prospect-label-ids" name="label_ids[]" multiple class="hidden">
                            <?php foreach ($labels_payload as $labelData): ?>
                                <?php $lid = (int) ($labelData['id'] ?? 0); if ($lid <= 0) continue; ?>
                                <option value="<?php echo $lid; ?>"><?php echo s((string) ($labelData['name'] ?? ('Etiqueta #' . $lid))); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" id="prospect-open-full" class="core-pines-modal__primary-action hidden <?php echo ui_button_classes('primary', 'md'); ?>">Ver completo</button>
                        <button type="button" id="prospect-modal-cancel" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" id="prospect-submit-button" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>" aria-live="polite">
                            <span data-core-pines-submit-idle>Guardar</span>
                            <span data-core-pines-submit-pending>
                                <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><path d="M21 12a9 9 0 0 0-9-9"></path></svg>
                                Guardando…
                            </span>
                        </button>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <div id="prospect-quick-representative-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="prospect-quick-representative-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Prospectos · Empresa</p>
                        <h3 id="prospect-quick-representative-modal-title" class="core-pines-modal__title">Nuevo representante</h3>
                        <p class="core-pines-modal__description">Crea y asigna una persona o autónomo como representante de esta empresa.</p>
                    </div>
                    <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar nuevo representante" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">×</button>
                </header>
                <form id="prospect-quick-representative-form" class="core-pines-modal__form">
                    <div class="core-pines-modal__body grid max-h-[60vh] grid-cols-1 gap-3 min-w-0 overflow-y-auto overscroll-contain md:grid-cols-2">
                        <div class="core-pines-modal__field min-w-0 md:col-span-2">
                            <label for="prospect-quick-representative-type">Tipo</label>
                            <select id="prospect-quick-representative-type" name="client_type" data-core-select autocomplete="off" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <option value="persona">Persona</option>
                                <option value="autonomo">Autónomo</option>
                            </select>
                        </div>
                        <div class="core-pines-modal__field min-w-0"><label for="prospect-quick-representative-first-name">Nombre</label><input id="prospect-quick-representative-first-name" type="text" name="first_name" required autocomplete="given-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"></div>
                        <div class="core-pines-modal__field min-w-0"><label for="prospect-quick-representative-last-name1">Primer apellido</label><input id="prospect-quick-representative-last-name1" type="text" name="last_name1" autocomplete="family-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"></div>
                        <div class="core-pines-modal__field min-w-0"><label for="prospect-quick-representative-last-name2">Segundo apellido</label><input id="prospect-quick-representative-last-name2" type="text" name="last_name2" autocomplete="additional-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"></div>
                        <div class="core-pines-modal__field min-w-0"><label for="prospect-quick-representative-dni">NIF</label><input id="prospect-quick-representative-dni" type="text" name="dni" data-core-mask="dni_nie" autocomplete="off" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"></div>
                        <div class="core-pines-modal__field min-w-0"><label for="prospect-quick-representative-phone">Teléfono</label><input id="prospect-quick-representative-phone" type="tel" name="phone" data-core-mask="phone_es" autocomplete="tel" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"></div>
                        <div class="core-pines-modal__field min-w-0"><label for="prospect-quick-representative-email">Email</label><input id="prospect-quick-representative-email" type="email" name="email" data-core-mask="email_sanitize" autocomplete="email" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"></div>
                        <div id="prospect-quick-representative-feedback" role="status" aria-live="polite" class="md:col-span-2 hidden rounded border px-3 py-2 text-xs"></div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" id="prospect-quick-representative-submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Crear y asignar</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('prospect-modal');

    const advancedToggleButton = document.getElementById('prospects-advanced-toggle');
    const bulkPanel = document.getElementById('prospects-bulk-panel');
    const bulkCols = document.querySelectorAll('.bulk-advanced-col');
    const bulkIds = document.querySelectorAll('.bulk-advanced-id');
    const bulkCheckboxes = Array.from(document.querySelectorAll('.prospects-bulk-checkbox'));
    const bulkSelectAll = document.getElementById('prospects-bulk-select-all');
    const bulkSelectedCount = document.getElementById('prospects-bulk-selected-count');
    const bulkIdsAssign = document.getElementById('prospects-bulk-ids-assign');
    const bulkIdsDelete = document.getElementById('prospects-bulk-ids-delete');
    const gridBody = document.getElementById('prospects-grid-body');
    const gridRefreshBtn = document.getElementById('prospects-grid-refresh');
    const gridSortSelect = document.getElementById('prospects-grid-sort');
    const gridRoot = document.querySelector('[data-core-list="prospectos"]');
    const gridColToggles = Array.from(document.querySelectorAll('#prospects-columns-panel [data-col-toggle]'));
    const gridFilterToggles = Array.from(document.querySelectorAll('#prospects-columns-panel [data-grid-filter-toggle]'));
    const resetViewBtn = document.getElementById('prospects-reset-view');
    const activeTagFiltersWrap = document.getElementById('prospects-active-tag-filters');
    const tagsManageButtons = Array.from(document.querySelectorAll('[data-prospects-tags-open], #prospects-tags-manage-btn'));
    const tagsModal = document.getElementById('prospects-tags-modal');
    const tagsCreateForm = document.getElementById('prospects-tags-create-form');
    const tagsList = document.getElementById('prospects-tags-modal-list');
    const shouldOpenTagsOnLoad = <?php echo !empty($_GET['open_tags']) ? 'true' : 'false'; ?>;
    const gridViewSettingKey = 'prospects_grid_view_v1';
    const selectedTagFilterIds = new Set();
    const postProspectAction = async (action, payload) => {
        const fd = new FormData();
        Object.keys(payload || {}).forEach((key) => fd.append(key, String(payload[key] ?? '')));
        const response = await fetch(`router.php?view=prospectos&action=${encodeURIComponent(action)}&ajax=1`, { method: 'POST', body: fd });
        const result = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!result || result.ok !== true) {
            throw new Error(result?.error || 'Operación fallida');
        }
        return result;
    };
    let prospectLabelsCatalog = <?php echo json_encode($labels_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const filterSearch = document.getElementById('prospect-filter-search');
    const filterType = document.getElementById('prospect-filter-type');
    const filterStatus = document.getElementById('prospect-filter-status');
    const filterLabel = document.getElementById('prospect-filter-label');
    const filterLinks = document.getElementById('prospect-filter-links');

    const modalTitle = document.getElementById('prospect-modal-title');
    const modalForm = document.getElementById('prospect-modal-form');
    const prospectNameLabel = document.getElementById('prospect-name-label');
    const prospectFirstNameLabel = document.getElementById('prospect-first-name-label');
    const prospectDniLabel = document.getElementById('prospect-dni-label');
    const submitButton = document.getElementById('prospect-submit-button');
    const openFullButton = document.getElementById('prospect-open-full');
    const prospectCreatedAtWrap = document.getElementById('prospect-created-at-wrap');
    const prospectFirstNameWrap = document.getElementById('prospect-first-name-wrap');
    const prospectLastName1Wrap = document.getElementById('prospect-last-name1-wrap');
    const prospectLastName2Wrap = document.getElementById('prospect-last-name2-wrap');
    const prospectNameWrap = document.getElementById('prospect-name-wrap');

    const fields = {
        id: document.getElementById('prospect-id'),
        prospectType: document.getElementById('prospect-type'),
        firstName: document.getElementById('prospect-first-name'),
        lastName1: document.getElementById('prospect-last-name1'),
        lastName2: document.getElementById('prospect-last-name2'),
        name: document.getElementById('prospect-name'),
        dni: document.getElementById('prospect-dni'),
        documentType: document.getElementById('prospect-document-type'),
        nationality: document.getElementById('prospect-nationality'),
        iban: document.getElementById('prospect-iban'),
        email: document.getElementById('prospect-email'),
        phone: document.getElementById('prospect-phone'),
        address: document.getElementById('prospect-address'),
        zipCode: document.getElementById('prospect-zip-code'),
        city: document.getElementById('prospect-city'),
        province: document.getElementById('prospect-province'),
        source: document.getElementById('prospect-source'),
        status: document.getElementById('prospect-status'),
        notes: document.getElementById('prospect-notes'),
        createdAt: document.getElementById('prospect-created-at')
    };
    const readCoreSelectValue = (select, fallback = '') => {
        const value = window.CoreSelect && typeof window.CoreSelect.getValue === 'function'
            ? window.CoreSelect.getValue(select)
            : select?.value;
        return String(Array.isArray(value) ? (value[0] || '') : (value || fallback));
    };
    const setAvatarStyleValue = (value) => {
        const target = String(value || 'initials').trim() || 'initials';
        const input = modalForm?.querySelector(`input[name="avatar_style"][value="${target}"]`)
            || modalForm?.querySelector('input[name="avatar_style"][value="initials"]');
        if (input instanceof HTMLInputElement) input.checked = true;
    };
    const prospectRepsWrap = document.getElementById('prospect-representatives-wrap');
    const prospectRepTagInput = document.getElementById('prospect-representative-tags');
    const prospectRepSummary = document.getElementById('prospect-representative-selected-summary');
    const prospectRepSelect = document.getElementById('prospect-representative-ids');
    let prospectRepTagify = null;
    let prospectRepTagifySyncing = false;
    const relatedProspectsWrap = document.getElementById('prospect-related-prospects-wrap');
    const relatedProspectTagInput = document.getElementById('prospect-related-prospect-tags');
    const relatedProspectSummary = document.getElementById('prospect-related-prospect-selected-summary');
    const relatedProspectSelect = document.getElementById('prospect-related-prospect-ids');
    let relatedProspectTagify = null;
    let relatedProspectTagifySyncing = false;
    const syncProspectRepSummary = () => {
        if (!prospectRepSummary || !prospectRepSelect) return;
        const total = Array.from(prospectRepSelect.options || []).filter((o) => o.selected).length;
        prospectRepSummary.textContent = `Seleccionados: ${total}`;
    };
    const representativeWhitelist = () => {
        return Array.from(prospectRepSelect?.options || []).map((option) => {
            const name = String(option.dataset.name || option.textContent || '').trim();
            const email = String(option.dataset.email || '').trim();
            return {
                id: String(option.value || ''),
                value: String(option.value || ''),
                name,
                email,
                searchBy: `${name} ${email}`.trim()
            };
        }).filter((item) => item.id !== '' && item.value !== '');
    };
    const syncProspectRepTagifyFromSelect = () => {
        if (!prospectRepTagify) {
            syncProspectRepSummary();
            return;
        }
        const selectedIds = new Set(
            Array.from(prospectRepSelect?.options || [])
                .filter((option) => option.selected)
                .map((option) => String(option.value || ''))
        );
        const selectedTags = representativeWhitelist().filter((item) => selectedIds.has(item.id));
        prospectRepTagifySyncing = true;
        prospectRepTagify.removeAllTags();
        if (selectedTags.length > 0) prospectRepTagify.addTags(selectedTags);
        window.requestAnimationFrame(() => {
            prospectRepTagify?.getTagElms().forEach((tagElement) => {
                const tagData = tagElement.__tagifyTagData || {};
                const label = String(tagData.name || '').trim();
                const textElement = tagElement.querySelector('.tagify__tag-text');
                if (label !== '' && textElement) textElement.textContent = label;
            });
        });
        prospectRepTagifySyncing = false;
        syncProspectRepSummary();
    };
    const syncProspectRepSelectFromTagify = () => {
        if (prospectRepTagifySyncing || !prospectRepTagify || !prospectRepSelect) return;
        const selectedIds = new Set(
            (prospectRepTagify.value || [])
                .map((tag) => String(tag?.id || ''))
                .filter((id) => id !== '')
        );
        Array.from(prospectRepSelect.options || []).forEach((option) => {
            option.selected = selectedIds.has(String(option.value || ''));
        });
        syncProspectRepSummary();
    };
    const relatedProspectWhitelist = () => {
        const ownId = String(fields.id?.value || '').trim();
        return Array.from(relatedProspectSelect?.options || []).map((option) => {
            const id = String(option.value || '');
            const name = String(option.dataset.name || option.textContent || '').trim();
            const email = String(option.dataset.email || '').trim();
            return {
                id,
                value: id,
                name,
                email,
                searchBy: `${name} ${email}`.trim(),
                disabled: ownId !== '' && id === ownId,
            };
        }).filter((item) => item.id !== '' && item.value !== '' && !item.disabled);
    };
    const initProspectRepresentativeTagify = () => {
        if (prospectRepTagify || !prospectRepTagInput || !window.CoreTagify) return;
        prospectRepTagify = window.CoreTagify.initInput(prospectRepTagInput, {
            whitelist: representativeWhitelist(),
            tagTextProp: 'name',
            maxTags: 20,
            dropdownEnabled: 1
        });
        if (!prospectRepTagify) return;
        prospectRepTagify.settings.enforceWhitelist = true;
        prospectRepTagify.settings.dropdown.enabled = 1;
        prospectRepTagify.settings.dropdown.mapValueTo = 'name';
        prospectRepTagify.on('change', syncProspectRepSelectFromTagify);
        syncProspectRepTagifyFromSelect();
    };
    const syncProspectCompositeName = () => {
        const type = readCoreSelectValue(fields.prospectType, 'persona');
        if (type === 'empresa') return;
        const composed = [fields.firstName?.value, fields.lastName1?.value, fields.lastName2?.value]
            .map((value) => String(value || '').trim())
            .filter((value) => value !== '')
            .join(' ');
        if (fields.name) fields.name.value = composed;
    };
    const setSingleSelectValue = (select, value, fallback = '') => {
        if (!(select instanceof HTMLSelectElement)) return;
        const target = String(value ?? '').trim();
        const options = window.CoreSelect && typeof window.CoreSelect.getOptions === 'function'
            ? window.CoreSelect.getOptions(select)
            : Array.from(select.options || []);
        const matched = target !== '' && options.some((option) => String(option.value || '') === target);
        const nextValue = matched ? target : String(fallback || '');
        if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
            window.CoreSelect.setValue(select, nextValue, { disableEvent: true });
        } else {
            select.value = nextValue;
        }
    };
    const syncRelatedProspectSummary = () => {
        if (!relatedProspectSummary || !relatedProspectSelect) return;
        const total = Array.from(relatedProspectSelect.options || []).filter((o) => o.selected).length;
        relatedProspectSummary.textContent = `Seleccionados: ${total}`;
    };
    const syncRelatedProspectTagifyFromSelect = () => {
        if (!relatedProspectTagify) {
            syncRelatedProspectSummary();
            return;
        }
        const selectedIds = new Set(
            Array.from(relatedProspectSelect?.options || [])
                .filter((option) => option.selected)
                .map((option) => String(option.value || ''))
        );
        const selectedTags = relatedProspectWhitelist().filter((item) => selectedIds.has(item.id));
        relatedProspectTagifySyncing = true;
        relatedProspectTagify.removeAllTags();
        if (selectedTags.length > 0) relatedProspectTagify.addTags(selectedTags);
        window.requestAnimationFrame(() => {
            relatedProspectTagify?.getTagElms().forEach((tagElement) => {
                const tagData = tagElement.__tagifyTagData || {};
                const label = String(tagData.name || '').trim();
                const textElement = tagElement.querySelector('.tagify__tag-text');
                if (label !== '' && textElement) textElement.textContent = label;
            });
        });
        relatedProspectTagifySyncing = false;
        syncRelatedProspectSummary();
    };
    const syncRelatedProspectSelectFromTagify = () => {
        if (relatedProspectTagifySyncing || !relatedProspectTagify || !relatedProspectSelect) return;
        const selectedIds = new Set(
            (relatedProspectTagify.value || [])
                .map((tag) => String(tag?.id || ''))
                .filter((id) => id !== '')
        );
        const ownId = String(fields.id?.value || '').trim();
        Array.from(relatedProspectSelect.options || []).forEach((option) => {
            const optionId = String(option.value || '');
            option.selected = optionId !== ownId && selectedIds.has(optionId);
        });
        syncRelatedProspectSummary();
    };
    const initRelatedProspectTagify = () => {
        if (relatedProspectTagify || !relatedProspectTagInput || !window.CoreTagify) return;
        relatedProspectTagify = window.CoreTagify.initInput(relatedProspectTagInput, {
            whitelist: relatedProspectWhitelist(),
            tagTextProp: 'name',
            maxTags: 30,
            dropdownEnabled: 1
        });
        if (!relatedProspectTagify) return;
        relatedProspectTagify.settings.enforceWhitelist = true;
        relatedProspectTagify.settings.dropdown.enabled = 1;
        relatedProspectTagify.settings.dropdown.mapValueTo = 'name';
        relatedProspectTagify.on('change', syncRelatedProspectSelectFromTagify);
        syncRelatedProspectTagifyFromSelect();
    };
    const identityDocumentOptionKind = (option) => {
        const text = `${option?.value || ''} ${option?.textContent || option?.label || ''}`.toLocaleLowerCase('es-ES');
        if (text.includes('cif')) return 'cif';
        if (text.includes('nie')) return 'nie';
        if (text.includes('pasaporte') || text.includes('passport')) return 'passport';
        if (text.includes('nif')) return 'nif';
        if (text.includes('dni')) return 'dni';
        return '';
    };
    const syncIdentityDocumentFields = (partyType = '') => {
        const typeWrap = modalForm?.querySelector('[data-identity-document-type-field="1"]');
        const nationalityWrap = modalForm?.querySelector('[data-identity-nationality-field="1"]');
        const resolvedPartyType = String(partyType || readCoreSelectValue(fields.prospectType, 'persona')).toLowerCase();
        const isCompany = resolvedPartyType === 'empresa';
        const documentSelect = fields.documentType;
        const allowedKinds = isCompany ? ['cif'] : ['dni', 'nie', 'passport'];
        let kind = '';
        if (documentSelect instanceof HTMLSelectElement) {
            const options = window.CoreSelect && typeof window.CoreSelect.getOptions === 'function'
                ? window.CoreSelect.getOptions(documentSelect)
                : Array.from(documentSelect.options || []);
            const currentValue = window.CoreSelect && typeof window.CoreSelect.getValue === 'function'
                ? window.CoreSelect.getValue(documentSelect)
                : documentSelect.value;
            const currentOption = options.find((option) => String(option?.value || '') === String(currentValue || ''));
            kind = identityDocumentOptionKind(currentOption);
            const currentIsAllowed = kind === '' || allowedKinds.includes(kind);
            if (!currentIsAllowed || (isCompany && kind === '')) {
                kind = isCompany ? 'cif' : '';
                window.CoreSelect?.setValue(documentSelect, kind, { disableEvent: true });
            }
            const selectedValue = kind;
            const visibleOptions = options
                .filter((option) => {
                    const optionKind = identityDocumentOptionKind(option);
                    return optionKind === '' ? !isCompany : allowedKinds.includes(optionKind);
                })
                .map((option) => ({
                    label: String(option.textContent || option.label || ''),
                    value: String(option.value || ''),
                    selected: String(option.value || '') === selectedValue,
                    disabled: false,
                }));
            if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
                window.CoreSelect.setOptions(documentSelect, visibleOptions, selectedValue);
            } else Array.from(documentSelect.options || []).forEach((option) => {
                const optionKind = identityDocumentOptionKind(option);
                const allowed = optionKind === '' ? !isCompany : allowedKinds.includes(optionKind);
                option.disabled = !allowed;
                option.hidden = !allowed;
            });
            window.CoreSelect?.setValue(documentSelect, selectedValue, { disableEvent: true });
        } else {
            kind = '';
        }
        const showNationality = !isCompany && kind === 'nie';
        if (nationalityWrap) {
            nationalityWrap.hidden = !showNationality;
            nationalityWrap.querySelectorAll('input, select, textarea').forEach((control) => {
                if (showNationality && nationalityWrap.dataset.customRequired === '1') control.required = true;
                else if (nationalityWrap.dataset.customRequired === '1') control.required = false;
            });
        }
        if (prospectDniLabel) {
            const labels = { dni: 'DNI', nie: 'NIE', passport: 'Pasaporte' };
            prospectDniLabel.textContent = isCompany ? 'CIF' : (labels[kind] || 'DNI/NIE');
        }
        if (fields.dni) {
            const placeholders = { dni: '12345678Z', nie: 'X1234567L', cif: 'A12345678', passport: 'Número de pasaporte' };
            fields.dni.placeholder = placeholders[kind] || '';
        }
    };
    const syncProspectTypeLabels = (partyType = '') => {
        const type = String(partyType || readCoreSelectValue(fields.prospectType, 'persona')).toLowerCase();
        const isCompany = type === 'empresa';
        if (prospectNameWrap) prospectNameWrap.hidden = !isCompany;
        if (prospectFirstNameWrap) prospectFirstNameWrap.hidden = isCompany;
        if (prospectLastName1Wrap) prospectLastName1Wrap.hidden = isCompany;
        if (prospectLastName2Wrap) prospectLastName2Wrap.hidden = isCompany;
        if (prospectNameLabel) prospectNameLabel.textContent = 'Razón social';
        if (prospectFirstNameLabel) prospectFirstNameLabel.textContent = type === 'autonomo' ? 'Nombre' : 'Nombre';
        if (prospectDniLabel) prospectDniLabel.textContent = type === 'empresa' ? 'CIF' : (type === 'autonomo' ? 'NIF' : 'DNI/NIE');
        if (prospectRepsWrap) prospectRepsWrap.hidden = type !== 'empresa';
        if (relatedProspectsWrap) relatedProspectsWrap.hidden = type !== 'empresa';
        if (prospectRepSelect) prospectRepSelect.required = false;
        if (fields.firstName) fields.firstName.required = !isCompany;
        if (fields.name) fields.name.required = isCompany;
        if (fields.dni) fields.dni.required = type === 'empresa';
        if (type === 'empresa') {
            if (fields.firstName) fields.firstName.value = '';
            if (fields.lastName1) fields.lastName1.value = '';
            if (fields.lastName2) fields.lastName2.value = '';
            window.requestAnimationFrame(() => initProspectRepresentativeTagify());
        } else {
            syncProspectCompositeName();
        }
        syncIdentityDocumentFields(type);
    };
    const prospectNotesEditorHolder = document.getElementById('prospect-notes-editor');
    const prospectNotesFallback = document.getElementById('prospect-notes-fallback');
    const prospectNotesJson = document.getElementById('prospect-notes-json');
    let prospectEditorInstance = null;
    let prospectEditorSeq = 0;
    const prospectCreateButton = document.getElementById('prospect-open-create');
    const labelSearchInput = document.getElementById('prospect-label-search');
    const labelIdsSelect = document.getElementById('prospect-label-ids');
    let labelTagify = null;
    const syncSelectToTagify = () => {
        if (!labelTagify || !labelIdsSelect) return;
        const selected = Array.from(labelIdsSelect.options || [])
            .filter((opt) => opt.selected && String(opt.value || '').trim() !== '')
            .map((opt) => ({ value: String(opt.text || '').trim(), id: String(opt.value || '').trim() }));
        labelTagify.removeAllTags();
        if (selected.length > 0) labelTagify.addTags(selected);
    };
    const syncTagifyToSelect = () => {
        if (!labelTagify || !labelIdsSelect) return;
        const ids = (labelTagify.value || [])
            .map((tag) => String((tag && tag.id) || '').trim())
            .filter((v) => v !== '');
        Array.from(labelIdsSelect.options || []).forEach((opt) => {
            opt.selected = ids.includes(String(opt.value || ''));
        });
    };
    const initLabelTagify = () => {
        if (labelTagify || !labelSearchInput || !labelIdsSelect || !window.CoreTagify) return;
        const whitelist = Array.from(labelIdsSelect.options || [])
            .map((opt) => ({ value: String(opt.text || '').trim(), id: String(opt.value || '').trim() }))
            .filter((row) => row.id !== '');
        labelTagify = window.CoreTagify.initInput(labelSearchInput, {
            maxTags: 30,
            whitelist,
            tagTextProp: 'value',
            dropdownEnabled: 1
        });
        if (!labelTagify) return;
        labelTagify.settings.enforceWhitelist = whitelist.length > 0;
        labelTagify.settings.dropdown.enabled = 1;
        labelTagify.settings.dropdown.mapValueTo = 'value';
        labelTagify.on('change', syncTagifyToSelect);
        syncSelectToTagify();
    };

    let gridPrefSaveTimer = null;
    const saveGridPrefs = () => {
        const payload = {
            sort: String((gridSortSelect && gridSortSelect.value) || 'created_desc'),
            columns: {},
            filters: {}
        };
        gridColToggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!key) return;
            payload.columns[key] = !!checkbox.checked;
        });
        gridFilterToggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-grid-filter-toggle') || '').trim();
            if (!key) return;
            payload.filters[key] = !!checkbox.checked;
        });
        fetch('actions/usuarios/save_setting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({
                key: gridViewSettingKey,
                value: JSON.stringify(payload),
            }),
        }).catch(() => {});
    };
    const scheduleSaveGridPrefs = () => {
        if (gridPrefSaveTimer) {
            window.clearTimeout(gridPrefSaveTimer);
        }
        gridPrefSaveTimer = window.setTimeout(saveGridPrefs, 180);
    };

    const reloadList = () => {
        if (!window.htmx) return;
        const params = new URLSearchParams();
        params.set('view', 'prospectos');
        params.set('modo', 'lista');
        if (filterSearch && String(filterSearch.value || '').trim() !== '') params.set('search', String(filterSearch.value || '').trim());
        if (filterType && String(filterType.value || '').trim() !== '') params.set('f_type', String(filterType.value || '').trim());
        if (filterStatus && String(filterStatus.value || '').trim() !== '') params.set('f_status', String(filterStatus.value || '').trim());
        if (filterLabel && String(filterLabel.value || '').trim() !== '' && String(filterLabel.value || '0') !== '0') params.set('f_label', String(filterLabel.value || '0').trim());
        if (filterLinks && String(filterLinks.value || '').trim() !== '') params.set('f_links', String(filterLinks.value || '').trim());
        window.htmx.ajax('GET', `router.php?${params.toString()}`, { target: '#main-content', swap: 'innerHTML' });
    };
    const renderProspectTagsModalList = () => {
        if (!tagsList) return;
        tagsList.replaceChildren();
        if (!Array.isArray(prospectLabelsCatalog) || prospectLabelsCatalog.length === 0) {
            const p = document.createElement('p');
            p.className = 'label-mono text-[10px] text-secondary';
            p.textContent = 'No hay etiquetas creadas.';
            tagsList.appendChild(p);
            return;
        }
        prospectLabelsCatalog.forEach((tag) => {
            const id = Number(tag.id || 0);
            if (!id) return;
            const row = document.createElement('div');
            row.className = 'flex min-w-0 items-center gap-2';

            const nameInput = document.createElement('input');
            nameInput.type = 'text';
            nameInput.value = String(tag.name || '');
            nameInput.setAttribute('aria-label', 'Nombre de etiqueta');
            nameInput.dataset.tagName = '1';
            nameInput.className = 'min-w-0 bg-neutral px-3 h-9 rounded-md border border-secondary/20 text-sm focus-visible:ring-2 focus-visible:ring-tertiary/40 flex-1';

            const colorInput = document.createElement('input');
            colorInput.type = 'color';
            colorInput.value = String(tag.color || '#3B82F6');
            colorInput.setAttribute('aria-label', 'Color de etiqueta');
            colorInput.dataset.tagColor = '1';
            colorInput.className = 'bg-neutral px-2 h-9 rounded-md border border-secondary/20 focus-visible:ring-2 focus-visible:ring-tertiary/40 w-16';

            const saveButton = document.createElement('button');
            saveButton.type = 'button';
            saveButton.dataset.tagSave = '1';
            saveButton.className = 'px-2 h-9 rounded-md border text-xs focus-visible:ring-2 focus-visible:ring-tertiary/40';
            saveButton.textContent = 'Guardar';

            const deleteButton = document.createElement('button');
            deleteButton.type = 'button';
            deleteButton.dataset.tagDelete = '1';
            deleteButton.className = 'px-2 h-9 rounded-md border border-red-500/30 text-red-600 text-xs focus-visible:ring-2 focus-visible:ring-red-500/40';
            deleteButton.textContent = 'Eliminar';

            saveButton.addEventListener('click', async () => {
                const name = String(nameInput.value || '').trim();
                const color = String(colorInput.value || '#3B82F6');
                if (!name) return;
                try {
                    await postProspectAction('update_label', { id, name, color });
                    tag.name = name;
                    tag.color = color;
                } catch (error) {
                    window.crmNotify ? window.crmNotify(error?.message || 'No se pudo actualizar la etiqueta.', 'error') : null;
                }
            });
            deleteButton.addEventListener('click', async () => {
                if (!confirm('¿Eliminar etiqueta?')) return;
                try {
                    await postProspectAction('delete_label', { id });
                    prospectLabelsCatalog = prospectLabelsCatalog.filter((it) => Number(it.id || 0) !== id);
                    renderProspectTagsModalList();
                } catch (error) {
                    window.crmNotify ? window.crmNotify(error?.message || 'No se pudo eliminar la etiqueta.', 'error') : null;
                }
            });
            row.append(nameInput, colorInput, saveButton, deleteButton);
            tagsList.appendChild(row);
        });
    };
    const openProspectTagsModal = () => {
        if (!tagsModal) {
            if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=prospectos&modo=lista&open_tags=1', {
                    target: '#main-content',
                    swap: 'innerHTML'
                });
            }
            return;
        }
        renderProspectTagsModalList();
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('prospects-tags-modal', { initialFocus: '#prospects-tags-create-name' });
        }
    };
    tagsManageButtons.forEach((btn) => btn.addEventListener('click', openProspectTagsModal));
    if (shouldOpenTagsOnLoad && tagsModal) {
        openProspectTagsModal();
    }
    tagsCreateForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const name = String(form.querySelector('input[name="name"]')?.value || '').trim();
        const color = String(form.querySelector('input[name="color"]')?.value || '#3B82F6');
        if (!name) return;
        try {
            await postProspectAction('create_label', { name, color });
            reloadList();
        } catch (error) {
            window.crmNotify ? window.crmNotify(error?.message || 'No se pudo crear la etiqueta.', 'error') : null;
        }
    });

    let advancedMode = false;
    const syncBulkSelection = () => {
        const selectedIds = bulkCheckboxes
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => String(checkbox.value));
        const csv = selectedIds.join(',');
        if (bulkIdsAssign) bulkIdsAssign.value = csv;
        if (bulkIdsDelete) bulkIdsDelete.value = csv;
        if (bulkSelectedCount) bulkSelectedCount.textContent = String(selectedIds.length);
        if (bulkSelectAll) {
            bulkSelectAll.checked = bulkCheckboxes.length > 0 && selectedIds.length === bulkCheckboxes.length;
        }
    };

    const setAdvancedMode = (enabled) => {
        advancedMode = enabled;
        bulkCols.forEach((col) => col.classList.toggle('hidden', !enabled));
        bulkIds.forEach((idEl) => idEl.classList.toggle('hidden', !enabled));
        if (bulkPanel) {
            bulkPanel.classList.toggle('hidden', !enabled);
        }
        if (advancedToggleButton) {
            // El estado es el atributo; la piel la pone `.ui-selectable--toggle`.
            advancedToggleButton.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        }
        if (!enabled) {
            bulkCheckboxes.forEach((checkbox) => {
                checkbox.checked = false;
            });
            if (bulkSelectAll) {
                bulkSelectAll.checked = false;
            }
        }
        syncBulkSelection();
    };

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

    gridRefreshBtn?.addEventListener('click', () => reloadList());
    gridColToggles.forEach((checkbox) => {
        checkbox.addEventListener('change', scheduleSaveGridPrefs);
    });
    const applyGridVisibilityFilters = () => {
        if (!gridBody) return;
        const hideIncompletePersona = !!gridFilterToggles.find((el) => el.getAttribute('data-grid-filter-toggle') === 'hide_incomplete_persona')?.checked;
        const hideIncompleteEmpresa = !!gridFilterToggles.find((el) => el.getAttribute('data-grid-filter-toggle') === 'hide_incomplete_empresa')?.checked;
        const rows = Array.from(gridBody.querySelectorAll('[data-prospect-row="1"]'));
        rows.forEach((row) => {
            if (!(row instanceof HTMLElement)) return;
            const type = String(row.dataset.prospectType || 'persona');
            const hasTaxId = String(row.dataset.hasTaxId || '0') === '1';
            const rowTagIds = String(row.dataset.prospectTagIds || '').split(',').map((v) => parseInt(v, 10)).filter((v) => Number.isFinite(v) && v > 0);
            let hide = false;
            if (!hasTaxId && type === 'persona' && hideIncompletePersona) hide = true;
            if (!hasTaxId && type === 'empresa' && hideIncompleteEmpresa) hide = true;
            if (!hide && selectedTagFilterIds.size > 0) {
                const hasAll = Array.from(selectedTagFilterIds).every((id) => rowTagIds.includes(id));
                if (!hasAll) hide = true;
            }
            row.classList.toggle('hidden', hide);
        });
        const emptyByColumns = document.getElementById('prospects-grid-empty-by-columns');
        if (emptyByColumns) {
            const visibleRows = rows.filter((row) => row instanceof HTMLElement && !row.classList.contains('hidden'));
            emptyByColumns.classList.toggle('hidden', visibleRows.length > 0);
        }
        if (resetViewBtn) {
            const hasCompletenessFilters = hideIncompletePersona || hideIncompleteEmpresa;
            resetViewBtn.classList.toggle('hidden', !(hasCompletenessFilters || selectedTagFilterIds.size > 0));
        }
    };
    const syncTagFilterVisuals = () => {
        document.querySelectorAll('[data-prospect-tag-filter]').forEach((node) => {
            const id = parseInt(String(node.getAttribute('data-prospect-tag-filter') || '0'), 10);
            if (!Number.isFinite(id) || id <= 0) return;
            node.classList.toggle('ring-2', selectedTagFilterIds.has(id));
            node.classList.toggle('ring-tertiary/60', selectedTagFilterIds.has(id));
        });
        if (activeTagFiltersWrap) {
            activeTagFiltersWrap.innerHTML = '';
            activeTagFiltersWrap.classList.toggle('hidden', selectedTagFilterIds.size === 0);
            Array.from(selectedTagFilterIds).forEach((id) => {
                const sourceBtn = document.querySelector(`[data-prospect-tag-filter="${id}"]`);
                const label = sourceBtn ? String(sourceBtn.textContent || '').trim() : `Etiqueta #${id}`;
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'px-2 py-0.5 rounded border border-secondary/20 label-mono text-[9px] text-primary mr-1';
                chip.textContent = label;
                chip.addEventListener('click', () => {
                    selectedTagFilterIds.delete(id);
                    syncTagFilterVisuals();
                    applyGridVisibilityFilters();
                });
                activeTagFiltersWrap.appendChild(chip);
            });
        }
    };
    gridFilterToggles.forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            applyGridVisibilityFilters();
            scheduleSaveGridPrefs();
        });
    });
    document.querySelectorAll('[data-prospect-tag-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = parseInt(String(btn.getAttribute('data-prospect-tag-filter') || '0'), 10);
            if (!Number.isFinite(id) || id <= 0) return;
            if (selectedTagFilterIds.has(id)) selectedTagFilterIds.delete(id);
            else selectedTagFilterIds.add(id);
            syncTagFilterVisuals();
            applyGridVisibilityFilters();
        });
    });
    document.querySelectorAll('[data-prospect-tag-remove]').forEach((btn) => {
        btn.addEventListener('click', async (event) => {
            event.stopPropagation();
            const assignmentId = parseInt(String(btn.getAttribute('data-prospect-tag-remove') || '0'), 10);
            if (!Number.isFinite(assignmentId) || assignmentId <= 0) return;
            try {
                await postProspectAction('remove_label', { assignment_id: assignmentId });
                reloadList();
            } catch (error) {
                window.crmNotify ? window.crmNotify(error?.message || 'No se pudo quitar la etiqueta.', 'error') : null;
            }
        });
    });
    const getRowByProspectId = (prospectId) => document.querySelector(`tr[data-prospect-id="${prospectId}"]`);
    const getAssignedTagIdsByProspect = (prospectId) => {
        const row = getRowByProspectId(prospectId);
        if (!row) return [];
        return String(row.getAttribute('data-prospect-tag-ids') || '').split(',').map((v) => parseInt(v, 10)).filter((v) => Number.isFinite(v) && v > 0);
    };
    const getAssignmentIdForProspectTag = (prospectId, tagId) => {
        const row = getRowByProspectId(prospectId);
        if (!row) return 0;
        const btn = row.querySelector(`[data-prospect-tag-remove][data-prospect-tag-id="${tagId}"]`);
        return parseInt(String(btn?.getAttribute('data-prospect-tag-remove') || '0'), 10) || 0;
    };
    document.querySelectorAll('[data-prospect-tag-assign-btn]').forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.stopPropagation();
            const prospectId = parseInt(String(btn.getAttribute('data-prospect-tag-assign-btn') || '0'), 10);
            if (!Number.isFinite(prospectId) || prospectId <= 0) return;
            const assigned = new Set(getAssignedTagIdsByProspect(prospectId));
            window.CorePines?.openAssignmentPicker?.({
                anchor: btn,
                title: 'Etiquetas',
                emptyMessage: 'Este espacio todavía no tiene etiquetas de prospecto.',
                emptyAction: { label: 'Crear la primera etiqueta', onSelect: openProspectTagsModal },
                items: prospectLabelsCatalog.map((tag) => ({
                    id: Number(tag.id || 0),
                    label: String(tag.name || 'Etiqueta'),
                    color: String(tag.color || '#3B82F6'),
                    selected: assigned.has(Number(tag.id || 0))
                })),
                onToggle: async (tag, shouldAssign) => {
                    try {
                        const tagId = Number(tag.id || 0);
                        if (shouldAssign) {
                            await postProspectAction('assign_label', { prospect_id: prospectId, label_id: tagId });
                        } else {
                            const assignmentId = getAssignmentIdForProspectTag(prospectId, tagId);
                            if (assignmentId <= 0) return;
                            await postProspectAction('remove_label', { assignment_id: assignmentId });
                        }
                        reloadList();
                    } catch (error) {
                        window.crmNotify ? window.crmNotify(error?.message || 'No se pudo actualizar la etiqueta.', 'error') : null;
                        throw error;
                    }
                }
            });
        });
    });
    resetViewBtn?.addEventListener('click', () => {
        selectedTagFilterIds.clear();
        gridFilterToggles.forEach((checkbox) => {
            checkbox.checked = false;
        });
        syncTagFilterVisuals();
        applyGridVisibilityFilters();
        scheduleSaveGridPrefs();
    });
    gridSortSelect?.addEventListener('change', () => {
        if (!gridBody) return;
        const mode = String(gridSortSelect.value || 'created_desc');
        const rows = Array.from(gridBody.querySelectorAll('[data-prospect-row="1"]'));
        const getDateValue = (text) => {
            const ts = Date.parse(String(text || ''));
            return Number.isFinite(ts) ? ts : 0;
        };
        rows.sort((a, b) => {
            if (!(a instanceof HTMLElement) || !(b instanceof HTMLElement)) return 0;
            if (mode === 'name_asc') {
                return String(a.dataset.sortName || '').localeCompare(String(b.dataset.sortName || ''));
            }
            if (mode === 'status_asc') {
                const byStatus = String(a.dataset.sortStatus || '').localeCompare(String(b.dataset.sortStatus || ''));
                if (byStatus !== 0) return byStatus;
                return String(a.dataset.sortName || '').localeCompare(String(b.dataset.sortName || ''));
            }
            return getDateValue(String(b.dataset.sortCreated || '')) - getDateValue(String(a.dataset.sortCreated || ''));
        });
        rows.forEach((row) => gridBody.appendChild(row));
        scheduleSaveGridPrefs();
    });
    gridRoot?.addEventListener('corelist:sort', (event) => {
        const value = String(event.detail?.value || '');
        if (!gridSortSelect || !Array.from(gridSortSelect.options).some((option) => option.value === value)) return;
        gridSortSelect.value = value;
        gridSortSelect.dispatchEvent(new Event('change'));
    });
    if (gridSortSelect) {
        gridSortSelect.dispatchEvent(new Event('change'));
    }
    syncTagFilterVisuals();
    applyGridVisibilityFilters();

    const statusLabelMap = {
        nuevo: 'Nuevo',
        contactado: 'Contactado',
        calificado: 'Calificado',
        descartado: 'Descartado',
        convertido: 'Convertido'
    };
    const inlinePost = async (id, field, value) => {
        const payload = new URLSearchParams();
        payload.set('id', String(id));
        payload.set('field', String(field));
        payload.set('value', String(value));
        const response = await fetch('router.php?view=prospectos&action=update_inline', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'HX-Request': 'true',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: payload.toString()
        });
        return response.json();
    };
    const renderInlineButtonText = (btn, field, value) => {
        if (!(btn instanceof HTMLElement)) return;
        if (field === 'status') {
            btn.textContent = statusLabelMap[value] || value;
            return;
        }
        if (field === 'prospect_type') {
            btn.textContent = value === 'empresa' ? 'EMPRESA' : (value === 'autonomo' ? 'AUTÓNOMO' : 'PERSONA');
            btn.classList.toggle('text-indigo-700', value === 'empresa');
            btn.classList.toggle('text-teal-700', value === 'autonomo');
            btn.classList.toggle('text-sky-700', value !== 'empresa' && value !== 'autonomo');
            return;
        }
        btn.textContent = value || '---';
    };
    const openInlineEditor = (btn) => {
        if (!(btn instanceof HTMLElement)) return;
        const cell = btn.closest('td');
        const row = btn.closest('[data-prospect-row="1"]');
        if (!(cell instanceof HTMLElement) || !(row instanceof HTMLElement)) return;
        const id = parseInt(String(row.dataset.prospectId || '0'), 10);
        if (!Number.isFinite(id) || id <= 0) return;
        const field = String(btn.getAttribute('data-field') || '').trim();
        const currentValue = String(btn.getAttribute('data-value') || '').trim();
        if (!field) return;

        let editor;
        if (field === 'status' || field === 'prospect_type') {
            editor = document.createElement('select');
            editor.className = 'bg-neutral px-2 py-1 rounded-md text-xs border border-secondary/20 focus:border-tertiary outline-hidden';
            const options = field === 'status'
                ? [['nuevo', 'Nuevo'], ['contactado', 'Contactado'], ['calificado', 'Calificado'], ['descartado', 'Descartado']]
                : [['persona', 'Persona'], ['autonomo', 'Autónomo'], ['empresa', 'Empresa']];
            options.forEach(([value, label]) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                if (value === currentValue) option.selected = true;
                editor.appendChild(option);
            });
        } else {
            editor = document.createElement('input');
            editor.type = 'text';
            editor.value = currentValue;
            editor.className = 'w-full bg-neutral px-2 py-1 rounded-md text-xs border border-secondary/20 focus:border-tertiary outline-hidden';
        }

        const original = btn.cloneNode(true);
        btn.replaceWith(editor);
        editor.focus();
        if (editor instanceof HTMLInputElement) editor.select();

        let done = false;
        const restore = (nextValue, commitOk) => {
            if (done) return;
            done = true;
            const restored = original.cloneNode(true);
            if (commitOk && typeof nextValue === 'string') {
                restored.setAttribute('data-value', nextValue);
                renderInlineButtonText(restored, field, nextValue);
                if (field === 'status') row.dataset.sortStatus = nextValue;
            }
            editor.replaceWith(restored);
        };
        const commit = async () => {
            const nextValue = String(editor.value || '').trim();
            if (nextValue === currentValue) {
                restore(currentValue, false);
                return;
            }
            editor.disabled = true;
            try {
                const result = await inlinePost(id, field, nextValue);
                if (!result || result.ok !== true) {
                    throw new Error((result && result.error) || 'No se pudo actualizar.');
                }
                restore(String(result.value || nextValue), true);
            } catch (err) {
                restore(currentValue, false);
            }
        };

        editor.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                commit();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                restore(currentValue, false);
            }
        });
        editor.addEventListener('blur', () => commit());
    };
    document.addEventListener('dblclick', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;
        const btn = target.closest('[data-inline-edit="1"]');
        if (!(btn instanceof HTMLElement)) return;
        if (!btn.closest('#prospects-grid-table')) return;
        event.preventDefault();
        openInlineEditor(btn);
    });

    const postProspectDelete = async (form) => {
        const actionRaw = String(form.getAttribute('hx-post') || form.getAttribute('action') || '').trim();
        if (!actionRaw) {
            throw new Error('Acción no disponible.');
        }
        const actionUrl = actionRaw.includes('?') ? (actionRaw + '&ajax=1') : (actionRaw + '?ajax=1');
        const response = await fetch(actionUrl, {
            method: 'POST',
            headers: {
                'HX-Request': 'true',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new FormData(form),
            credentials: 'same-origin'
        });
        const payload = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida.' }));
        if (!response.ok || !payload || payload.ok !== true) {
            throw new Error(String((payload && payload.error) || ('HTTP ' + response.status)));
        }
        return payload;
    };

    const decrementProspectCounter = (id) => {
        const node = document.getElementById(id);
        if (!(node instanceof HTMLElement)) return;
        const current = parseInt(String(node.textContent || '0'), 10);
        if (!Number.isFinite(current)) return;
        node.textContent = String(Math.max(0, current - 1));
    };

    const previousProspectDeleteSubmitHandler = window.__crmProspectDeleteSubmitHandler;
    if (typeof previousProspectDeleteSubmitHandler === 'function') {
        document.removeEventListener('submit', previousProspectDeleteSubmitHandler, true);
    }
    const prospectDeleteSubmitHandler = async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (!form.matches('[data-prospect-delete-form="1"]')) return;
        if (form.dataset.deleting === '1') {
            event.preventDefault();
            return;
        }
        event.preventDefault();
        const row = form.closest('[data-prospect-row="1"]');
        if (!(row instanceof HTMLElement)) {
            if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=prospectos&modo=lista', { target: '#main-content', swap: 'innerHTML' });
            }
            return;
        }
        const ok = window.confirm('¿Seguro que quieres eliminar este prospecto?');
        if (!ok) return;
        form.dataset.deleting = '1';
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = true;
        try {
            await postProspectDelete(form);
            decrementProspectCounter('prospects-count-visible');
            decrementProspectCounter('prospects-count-total');
            row.remove();
            applyGridVisibilityFilters();
            gridSortSelect?.dispatchEvent(new Event('change'));
        } catch (_) {
            if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=prospectos&modo=lista', { target: '#main-content', swap: 'innerHTML' });
            } else {
                window.location.reload();
            }
        } finally {
            form.dataset.deleting = '0';
            if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = false;
        }
    };
    window.__crmProspectDeleteSubmitHandler = prospectDeleteSubmitHandler;
    document.addEventListener('submit', prospectDeleteSubmitHandler, true);

    const initialOpenEditId = <?php echo (int) ($_GET['open_edit'] ?? 0); ?>;
    const initialOpenCreate = <?php echo !empty($_GET['open_create']) ? 'true' : 'false'; ?>;
    const repQuickAddBtn = document.getElementById('prospect-representative-quick-add');
    const repQuickModal = document.getElementById('prospect-quick-representative-modal');
    const repQuickForm = document.getElementById('prospect-quick-representative-form');
    const repQuickSubmit = document.getElementById('prospect-quick-representative-submit');
    const repQuickFeedback = document.getElementById('prospect-quick-representative-feedback');

    const closeModal = () => {
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal(modal);
        }
    };
    const setProspectSubmitPending = (pending) => {
        if (!(submitButton instanceof HTMLButtonElement)) return;
        submitButton.classList.toggle('htmx-request', Boolean(pending));
        if (pending) submitButton.setAttribute('aria-busy', 'true');
        else submitButton.removeAttribute('aria-busy');
    };
    const prospectSaveSucceeded = (event) => {
        const detail = event?.detail || {};
        const xhr = detail.xhr || null;
        const status = Number(xhr?.status || 0);
        if (detail.successful === false || status < 200 || status >= 300) return false;
        const responseText = typeof xhr?.responseText === 'string' ? xhr.responseText : '';
        if (responseText === '') return false;
        const template = document.createElement('template');
        template.innerHTML = responseText;
        return template.content.querySelector(
            '[data-action-feedback="1"][data-feedback-type="success"][data-prospect-save-ok="1"]'
        ) !== null;
    };
    const createProspectSubmitController = ({
        form,
        syncEditor,
        startRequest,
        setPending,
        onAfterRequest,
        onBlocked,
        schedule = window.setTimeout.bind(window),
        syncTimeoutMs = 1500,
    }) => {
        let phase = 'idle';

        const reset = () => {
            phase = 'idle';
            setPending(false);
        };
        const block = () => {
            reset();
            onBlocked();
        };
        const syncWithTimeout = () => new Promise((resolve) => {
            let settled = false;
            const finish = () => {
                if (settled) return;
                settled = true;
                resolve();
            };
            schedule(finish, syncTimeoutMs);
            Promise.resolve()
                .then(syncEditor)
                .then(finish, finish);
        });
        const handleSubmit = async (event) => {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (phase !== 'idle') return;

            phase = 'syncing';
            setPending(true);
            await syncWithTimeout();

            try {
                const request = startRequest();
                schedule(() => {
                    if (phase === 'syncing') block();
                }, 0);
                if (request && typeof request.catch === 'function') {
                    request.catch(() => {
                        if (phase !== 'idle') block();
                    });
                }
            } catch (_) {
                block();
            }
        };

        form.addEventListener('submit', handleSubmit, true);
        form.addEventListener('htmx:beforeRequest', () => {
            if (phase === 'syncing') phase = 'requesting';
        });
        form.addEventListener('htmx:afterRequest', (event) => {
            reset();
            onAfterRequest(event);
        });

        return { reset };
    };
    const ensureModalControls = async () => {
        if (!window.CoreSelect || typeof window.CoreSelect.mount !== 'function') return;
        try {
            await window.CoreSelect.mount(modal);
        } catch (_) {
            // El select nativo sigue siendo funcional si el enriquecimiento no carga.
        }
    };
    const openModal = (initialFocus) => {
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('prospect-modal', { initialFocus });
        }
    };
    const clearRepQuickFeedback = () => {
        if (!repQuickFeedback) return;
        repQuickFeedback.classList.add('hidden');
        repQuickFeedback.textContent = '';
    };
    const showRepQuickFeedback = (message) => {
        if (!repQuickFeedback) return;
        repQuickFeedback.textContent = String(message || 'No se pudo crear el representante.');
        repQuickFeedback.classList.remove('hidden');
    };
    const remountRepQuickSelect = () => {
        if (!repQuickModal || !window.CoreSelect) return;
        window.requestAnimationFrame(() => {
            if (typeof window.CoreSelect.remount === 'function') {
                window.CoreSelect.remount(repQuickModal);
            } else if (typeof window.CoreSelect.mount === 'function') {
                window.CoreSelect.mount(repQuickModal);
            }
        });
    };
    const resetRepQuickForm = () => {
        if (repQuickForm) repQuickForm.reset();
        window.CoreSelect?.setValue(document.getElementById('prospect-quick-representative-type'), 'persona');
        remountRepQuickSelect();
    };
    const openRepQuickModal = () => {
        if (!repQuickModal || readCoreSelectValue(fields.prospectType, 'persona') !== 'empresa') return;
        clearRepQuickFeedback();
        resetRepQuickForm();
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('prospect-quick-representative-modal', { initialFocus: '#prospect-quick-representative-first-name' });
        }
    };
    repQuickAddBtn?.addEventListener('click', openRepQuickModal);
    repQuickForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!repQuickForm) return;
        const firstName = String(repQuickForm.querySelector('input[name="first_name"]')?.value || '').trim();
        if (!firstName) {
            showRepQuickFeedback('Indica el nombre del representante.');
            return;
        }
        if (!repQuickSubmit) return;
        const previousSubmitLabel = repQuickSubmit.textContent;
        repQuickSubmit.disabled = true;
        repQuickSubmit.textContent = 'Creando…';
        const fd = new FormData();
        ['client_type','first_name','last_name1','last_name2','dni','phone','email'].forEach((name) => {
            const el = repQuickForm.querySelector(`[name="${name}"]`);
            fd.append(name, String(el && 'value' in el ? el.value : '').trim());
        });
        try {
            const res = await fetch('router.php?view=prospectos&action=create_representative&ajax=1', { method: 'POST', body: fd });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data || !data.ok) throw new Error(data?.error || 'No se pudo crear el representante');
            const repId = parseInt(String(data.id || '0'), 10);
            if (!Number.isInteger(repId) || repId <= 0) throw new Error('ID inválido');
            if (prospectRepSelect && !prospectRepSelect.querySelector(`option[value="${repId}"]`)) {
                const opt = document.createElement('option');
                opt.value = String(repId);
                opt.textContent = String(data.name || `Representante #${repId}`);
                prospectRepSelect.appendChild(opt);
            }
            if (prospectRepSelect) {
                const target = prospectRepSelect.querySelector(`option[value="${repId}"]`);
                if (target) target.selected = true;
            }
            const target = prospectRepSelect?.querySelector(`option[value="${repId}"]`);
            if (target) {
                target.dataset.name = String(data.name || target.textContent || '').trim();
                target.dataset.email = String(data.email || '').trim();
                target.selected = true;
            }
            if (prospectRepTagify) {
                prospectRepTagify.settings.whitelist = representativeWhitelist();
            }
            syncProspectRepTagifyFromSelect();
            resetRepQuickForm();
            clearRepQuickFeedback();
            if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
                window.CorePines.closeModal('prospect-quick-representative-modal');
            }
        } catch (error) {
            showRepQuickFeedback(error?.message || 'Error creando representante');
        } finally {
            repQuickSubmit.disabled = false;
            repQuickSubmit.textContent = previousSubmitLabel;
        }
    });
    const setFormAction = (url) => {
        modalForm.setAttribute('hx-post', url);
        if (window.htmx && typeof window.htmx.process === 'function') {
            window.htmx.process(modalForm);
        }
    };

    const prospectCustomFieldNameToKey = (name) => {
        const match = String(name || '').match(/^custom_fields\[([a-zA-Z0-9_]+)\](\[\])?$/);
        return match ? String(match[1]) : '';
    };
    const setProspectCustomDateValue = (field, value) => {
        if (!(field instanceof HTMLInputElement)) return;
        if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
            window.CoreDatepicker.setValue(field, value, false);
        } else {
            field.value = String(value || '');
        }
    };
    const resetProspectCustomFields = () => {
        modalForm?.querySelectorAll('input[name^="custom_fields["], textarea[name^="custom_fields["], select[name^="custom_fields["]')?.forEach((field) => {
            if (field instanceof HTMLInputElement && field.type === 'hidden') return;
            if (field instanceof HTMLInputElement && field.type === 'checkbox') field.checked = false;
            else if (field instanceof HTMLSelectElement && field.multiple) Array.from(field.options).forEach((option) => { option.selected = false; });
            else if (field instanceof HTMLInputElement && field.hasAttribute('data-core-datepicker')) setProspectCustomDateValue(field, '');
            else if ('value' in field) field.value = '';
        });
        syncIdentityDocumentFields();
    };
    const applyProspectCustomFields = (customFields) => {
        if (!customFields || typeof customFields !== 'object') return;
        modalForm?.querySelectorAll('input[name^="custom_fields["], textarea[name^="custom_fields["], select[name^="custom_fields["]')?.forEach((field) => {
            if (field instanceof HTMLInputElement && field.type === 'hidden') return;
            const key = prospectCustomFieldNameToKey(field.name);
            if (!key || !(key in customFields)) return;
            const rawValue = customFields[key];
            if (field instanceof HTMLInputElement && field.type === 'checkbox') {
                field.checked = rawValue === true || rawValue === 1 || rawValue === '1' || rawValue === 'true';
            } else if (field instanceof HTMLSelectElement && field.multiple) {
                const selected = new Set(Array.isArray(rawValue) ? rawValue.map((value) => String(value)) : []);
                Array.from(field.options).forEach((option) => { option.selected = selected.has(String(option.value)); });
            } else if (field instanceof HTMLInputElement && field.hasAttribute('data-core-datepicker')) {
                setProspectCustomDateValue(field, rawValue);
            } else if ('value' in field) {
                field.value = rawValue === null || typeof rawValue === 'undefined' ? '' : String(rawValue);
            }
        });
        if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(modalForm);
        syncIdentityDocumentFields();
    };

    const setReadOnly = (readOnly) => {
        [fields.prospectType, fields.firstName, fields.lastName1, fields.lastName2, fields.name, fields.dni, fields.documentType, fields.nationality, fields.iban, fields.email, fields.phone, fields.address, fields.zipCode, fields.city, fields.province, fields.source, fields.status, fields.notes].forEach((el) => {
            el.disabled = readOnly;
        });
        initLabelTagify();
        if (labelSearchInput) labelSearchInput.disabled = readOnly;
        if (labelTagify) {
            labelTagify.setReadonly(readOnly);
        }
        initProspectRepresentativeTagify();
        if (prospectRepTagInput) prospectRepTagInput.disabled = readOnly;
        if (prospectRepTagify && typeof prospectRepTagify.setReadonly === 'function') {
            prospectRepTagify.setReadonly(readOnly);
        }
        initRelatedProspectTagify();
        if (relatedProspectTagInput) relatedProspectTagInput.disabled = readOnly;
        if (relatedProspectTagify && typeof relatedProspectTagify.setReadonly === 'function') {
            relatedProspectTagify.setReadonly(readOnly);
        }
        [labelIdsSelect, prospectRepSelect, relatedProspectSelect].forEach((el) => {
            if (el) el.disabled = readOnly;
        });
        modalForm?.querySelectorAll('.custom-field input, .custom-field select, .custom-field textarea').forEach((el) => {
            el.disabled = readOnly;
        });
        submitButton.disabled = readOnly;
        if (openFullButton) openFullButton.disabled = !readOnly;
        submitButton.classList.toggle('hidden', readOnly);
        openFullButton?.classList.toggle('hidden', !readOnly);
    };

    const resetForm = () => {
        fields.id.value = '';
        setSingleSelectValue(fields.prospectType, 'persona', 'persona');
        fields.firstName.value = '';
        fields.lastName1.value = '';
        fields.lastName2.value = '';
        fields.name.value = '';
        fields.dni.value = '';
        setSingleSelectValue(fields.documentType, '', '');
        fields.nationality.value = '';
        fields.iban.value = '';
        fields.email.value = '';
        fields.phone.value = '';
        fields.address.value = '';
        fields.zipCode.value = '';
        fields.city.value = '';
        fields.province.value = '';
        fields.source.value = '';
        setSingleSelectValue(fields.status, 'nuevo', 'nuevo');
        fields.notes.value = '';
        resetProspectCustomFields();
        if (prospectNotesJson) prospectNotesJson.value = '';
        if (prospectNotesFallback) prospectNotesFallback.value = '';
        fields.createdAt.value = '';
        setAvatarStyleValue('initials');
        if (prospectRepSelect) {
            Array.from(prospectRepSelect.options || []).forEach((o) => { o.selected = false; });
        }
        if (relatedProspectSelect) {
            Array.from(relatedProspectSelect.options || []).forEach((o) => { o.selected = false; });
        }
        syncProspectRepTagifyFromSelect();
        syncRelatedProspectTagifyFromSelect();
        syncProspectTypeLabels();
        if (labelIdsSelect) {
            Array.from(labelIdsSelect.options || []).forEach((opt) => { opt.selected = false; });
        }
        syncSelectToTagify();
    };

    const fillForm = (data) => {
        fields.id.value = data.id || '';
        let resolvedType = 'persona';
        {
            const t = String(data.prospectType || 'persona').toLowerCase();
            resolvedType = (t === 'empresa' || t === 'autonomo') ? t : 'persona';
            setSingleSelectValue(fields.prospectType, resolvedType, 'persona');
        }
        fields.firstName.value = data.firstName || (resolvedType === 'empresa' ? '' : (data.name || ''));
        fields.lastName1.value = data.lastName1 || '';
        fields.lastName2.value = data.lastName2 || '';
        fields.name.value = data.name || '';
        fields.dni.value = data.dni || '';
        setSingleSelectValue(fields.documentType, data.documentType || '', '');
        fields.nationality.value = data.nationality || '';
        fields.iban.value = data.iban || '';
        fields.email.value = data.email || '';
        fields.phone.value = data.phone || '';
        fields.address.value = data.address || '';
        fields.zipCode.value = data.zipCode || '';
        fields.city.value = data.city || '';
        fields.province.value = data.province || '';
        fields.source.value = data.source || '';
        setSingleSelectValue(fields.status, data.status || 'nuevo', 'nuevo');
        fields.notes.value = data.notes || '';
        fields.createdAt.value = data.createdAt || '';
        setAvatarStyleValue(data.avatarStyle || 'initials');
        let customFields = {};
        if (typeof data.customFields === 'string' && data.customFields.trim() !== '') {
            try {
                const parsedCustomFields = JSON.parse(data.customFields);
                if (parsedCustomFields && typeof parsedCustomFields === 'object') customFields = parsedCustomFields;
            } catch (_) {
                customFields = {};
            }
        }
        applyProspectCustomFields(customFields);
        const selected = (data.labelIds || '').split(',').map((v) => parseInt(v, 10)).filter((v) => Number.isInteger(v) && v > 0);
        if (labelIdsSelect) {
            const selectedSet = new Set(selected.map((v) => String(v)));
            Array.from(labelIdsSelect.options || []).forEach((opt) => {
                opt.selected = selectedSet.has(String(opt.value || ''));
            });
        }
        syncSelectToTagify();
        if (openFullButton) {
            openFullButton.dataset.prospectId = data.id || '';
        }
        const repSelected = (String(data.relatedClientIds || '')).split(',').map((v) => parseInt(v, 10)).filter((v) => Number.isInteger(v) && v > 0);
        if (prospectRepSelect) {
            const set = new Set(repSelected.map((v) => String(v)));
            Array.from(prospectRepSelect.options || []).forEach((o) => { o.selected = set.has(String(o.value || '')); });
        }
        syncProspectRepTagifyFromSelect();
        const linkedProspects = (String(data.relatedProspectIds || '')).split(',').map((v) => parseInt(v, 10)).filter((v) => Number.isInteger(v) && v > 0);
        if (relatedProspectSelect) {
            const set = new Set(linkedProspects.map((v) => String(v)));
            Array.from(relatedProspectSelect.options || []).forEach((o) => { o.selected = set.has(String(o.value || '')); });
            if (fields.id && String(fields.id.value || '') !== '') {
                const own = String(fields.id.value);
                const selfOpt = relatedProspectSelect.querySelector(`option[value="${own}"]`);
                if (selfOpt) selfOpt.selected = false;
            }
        }
        if (relatedProspectTagify) {
            relatedProspectTagify.settings.whitelist = relatedProspectWhitelist();
        }
        syncRelatedProspectTagifyFromSelect();
        syncProspectCompositeName();
        setSingleSelectValue(fields.prospectType, resolvedType, 'persona');
        setSingleSelectValue(fields.documentType, resolvedType === 'empresa' ? 'cif' : (data.documentType || ''), '');
        syncProspectTypeLabels(resolvedType);
    };
    const renderProspectEditor = async (plainText) => {
        if (!prospectNotesEditorHolder) return;
        const ensureRichEditor = async () => {
            if (window.CoreRichEditor) return true;
            for (let i = 0; i < 20; i += 1) {
                await new Promise((resolve) => window.setTimeout(resolve, 50));
                if (window.CoreRichEditor) return true;
            }
            return false;
        };
        const ready = await ensureRichEditor();
        if (!ready) {
            prospectNotesEditorHolder.innerHTML = '';
            prospectNotesEditorHolder.classList.add('hidden');
            if (prospectNotesFallback) {
                prospectNotesFallback.classList.remove('hidden');
                prospectNotesFallback.value = String(plainText || '').trim();
                fields.notes.value = prospectNotesFallback.value;
            }
            if (prospectNotesJson) prospectNotesJson.value = '';
            return;
        }
        const seq = ++prospectEditorSeq;
        if (prospectEditorInstance && typeof prospectEditorInstance.destroy === 'function') {
            try { await prospectEditorInstance.destroy(); } catch (_) {}
        }
        prospectEditorInstance = null;
        prospectNotesEditorHolder.innerHTML = '';
        prospectNotesEditorHolder.classList.remove('hidden');
        if (prospectNotesFallback) prospectNotesFallback.classList.add('hidden');
        try {
            const instance = await window.CoreRichEditor.createEditor({
                holder: prospectNotesEditorHolder,
                initialHtml: String(plainText || ''),
                initialJson: '',
                onChange: () => {
                    if (!prospectEditorInstance || !window.CoreRichEditor) return;
                    window.CoreRichEditor.syncHidden(prospectEditorInstance, fields.notes, prospectNotesJson).catch(() => {});
                }
            });
            if (seq !== prospectEditorSeq) {
                if (instance && typeof instance.destroy === 'function') {
                    try { await instance.destroy(); } catch (_) {}
                }
                return;
            }
            prospectEditorInstance = instance;
            await window.CoreRichEditor.syncHidden(prospectEditorInstance, fields.notes, prospectNotesJson).catch(() => {});
        } catch (_) {
            prospectNotesEditorHolder.innerHTML = '';
            prospectNotesEditorHolder.classList.add('hidden');
            if (prospectNotesFallback) {
                prospectNotesFallback.classList.remove('hidden');
                prospectNotesFallback.value = String(plainText || '').trim();
                fields.notes.value = prospectNotesFallback.value;
            }
            if (prospectNotesJson) prospectNotesJson.value = '';
        }
    };

    const openEditOrView = async (button, mode) => {
        await ensureModalControls();
        resetForm();
        fillForm(button.dataset);
        if (prospectCreatedAtWrap) prospectCreatedAtWrap.hidden = false;
        await renderProspectEditor(fields.notes.value || '');
        const isView = mode === 'view';
        setReadOnly(isView);
        modalTitle.textContent = isView ? 'Detalle de Prospecto' : 'Editar Prospecto';
        setFormAction('router.php?view=prospectos&action=update');
        openModal(isView ? '#prospect-open-full' : '#prospect-type');
    };
    const openCreate = async () => {
        await ensureModalControls();
        resetForm();
        if (prospectCreatedAtWrap) prospectCreatedAtWrap.hidden = true;
        await renderProspectEditor('');
        setReadOnly(false);
        modalTitle.textContent = 'Nuevo Prospecto';
        setFormAction('router.php?view=prospectos&action=create');
        openModal('#prospect-type');
    };

    const bindProspectRowContextMenus = () => {
        if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        document.querySelectorAll('[data-prospect-row="1"]').forEach((row) => {
            if (!(row instanceof HTMLElement)) return;
            if (row.dataset.contextMenuBound === '1') return;
            row.dataset.contextMenuBound = '1';
            row.addEventListener('contextmenu', (event) => {
                const target = event.target instanceof Element ? event.target : null;
                if (target && target.closest('input,textarea,select,[contenteditable="true"]')) return;
                event.preventDefault();
                const openBtn = row.querySelector('button[hx-get*="modo=detalle"]');
                const editBtn = row.querySelector('[data-prospect-action="edit"]');
                const convertForm = row.querySelector('form[hx-post*="action=convert"]');
                const deleteForm = row.querySelector('form[data-prospect-delete-form="1"]');
                const items = [
                    {
                        label: 'Abrir 360',
                        onClick: () => { if (openBtn instanceof HTMLElement) openBtn.click(); }
                    },
                    {
                        label: 'Editar',
                        onClick: () => { if (editBtn instanceof HTMLElement) { void openEditOrView(editBtn, 'edit'); } }
                    }
                ];
                if (convertForm instanceof HTMLFormElement) {
                    items.push({
                        label: 'Convertir en cliente',
                        onClick: () => {
                            const submit = convertForm.querySelector('button[type="submit"]');
                            if (submit instanceof HTMLButtonElement) submit.click();
                            else if (typeof convertForm.requestSubmit === 'function') convertForm.requestSubmit();
                        }
                    });
                }
                items.push({
                    label: 'Eliminar',
                    danger: true,
                    onClick: () => {
                        if (!(deleteForm instanceof HTMLFormElement)) return;
                        if (typeof deleteForm.requestSubmit === 'function') deleteForm.requestSubmit();
                        else deleteForm.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
                    }
                });
                window.CorePines.openContextMenu({
                    x: event.clientX,
                    y: event.clientY,
                    items
                });
            });
        });
    };
    bindProspectRowContextMenus();

    document.querySelectorAll('[data-prospect-action="edit"]').forEach((button) => {
        button.addEventListener('click', () => { void openEditOrView(button, 'edit'); });
    });

    document.querySelectorAll('[data-prospect-action="view"]').forEach((button) => {
        button.addEventListener('click', () => { void openEditOrView(button, 'view'); });
    });
    fields.prospectType?.addEventListener('change', syncProspectTypeLabels);
    modalForm?.addEventListener('change', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (target?.id === 'prospect-type' || target?.closest?.('#prospect-type')) {
            syncProspectTypeLabels();
        }
        if (target?.closest?.('[data-identity-document-type-field="1"]')) {
            syncIdentityDocumentFields();
        }
    });
    fields.firstName?.addEventListener('input', syncProspectCompositeName);
    fields.lastName1?.addEventListener('input', syncProspectCompositeName);
    fields.lastName2?.addEventListener('input', syncProspectCompositeName);
    prospectCreateButton?.addEventListener('click', () => { void openCreate(); });
    initLabelTagify();
    initProspectRepresentativeTagify();
    syncProspectRepTagifyFromSelect();
    initRelatedProspectTagify();
    syncRelatedProspectTagifyFromSelect();
    syncProspectTypeLabels();
    if (modalForm instanceof HTMLFormElement) {
        createProspectSubmitController({
            form: modalForm,
            syncEditor: () => {
                if (!prospectEditorInstance || !window.CoreRichEditor) return Promise.resolve();
                return window.CoreRichEditor.syncHidden(prospectEditorInstance, fields.notes, prospectNotesJson);
            },
            startRequest: () => {
                const action = modalForm.getAttribute('hx-post') || '';
                if (!window.htmx || typeof window.htmx.ajax !== 'function' || action === '') {
                    throw new Error('Prospect submit requires HTMX and a form action.');
                }
                return window.htmx.ajax('POST', action, {
                    source: modalForm,
                    target: '#main-content',
                    swap: 'innerHTML',
                });
            },
            setPending: setProspectSubmitPending,
            onAfterRequest: (event) => {
                if (prospectSaveSucceeded(event)) closeModal();
            },
            onBlocked: () => {
                if (!modalForm.reportValidity()) return;
                if (window.CorePines && typeof window.CorePines.toast === 'function') {
                    window.CorePines.toast({
                        type: 'error',
                        message: 'No se pudo iniciar el guardado. Inténtalo de nuevo.',
                    });
                }
            },
        });
    }
    prospectNotesFallback?.addEventListener('input', () => {
        fields.notes.value = String(prospectNotesFallback.value || '').trim();
        if (prospectNotesJson) prospectNotesJson.value = '';
    });
    openFullButton?.addEventListener('click', () => {
        const prospectId = openFullButton.dataset.prospectId || '';
        if (!/^\d+$/.test(prospectId)) {
            return;
        }
        closeModal();
        if (typeof window.crmOpenEntityDetail === 'function') {
            window.crmOpenEntityDetail('prospect', prospectId);
        } else {
            window.location.href = `admin.php?view=prospecto_ficha&id=${encodeURIComponent(prospectId)}`;
        }
    });
    if (initialOpenEditId > 0) {
        const button = document.querySelector(`[data-prospect-action="edit"][data-id="${initialOpenEditId}"]`);
        if (button instanceof HTMLElement) {
            window.setTimeout(() => { button.click(); }, 0);
        }
    } else if (initialOpenCreate) {
        window.setTimeout(() => { void openCreate(); }, 0);
    }
})();
</script>

<?php // El listado también necesita el picker compartido para las acciones directas de Medios por fila. ?>
<?php include __DIR__ . '/partials/media_picker_modal.php'; ?>

<div id="prospects-import-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="prospects-import-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div class="min-w-0">
                    <p class="core-pines-modal__eyebrow">Prospectos · DataPort</p>
                    <h3 id="prospects-import-modal-title" class="core-pines-modal__title">Importar prospectos CSV</h3>
                    <p class="core-pines-modal__description">Carga un archivo CSV para crear o actualizar prospectos.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar importación de prospectos" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">×</button>
            </header>
            <form
                hx-post="router.php?view=prospectos&action=dataport_import&entity=prospects"
                hx-target="#import-status"
                hx-swap="innerHTML"
                hx-encoding="multipart/form-data"
                enctype="multipart/form-data"
                class="core-pines-modal__form"
            >
                <div class="core-pines-modal__body min-w-0 max-h-[60vh] overflow-y-auto overscroll-contain">
                    <div class="core-pines-modal__field min-w-0">
                        <label for="prospects-import-file">Archivo CSV</label>
                        <input id="prospects-import-file" type="file" name="file" accept=".csv,text/csv" required data-core-filepond data-core-filepond-allow-image-preview="false" data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="16MB" data-core-filepond-label-idle="Arrastra el CSV de prospectos o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" data-core-filepond-expected-types="Solo CSV" class="<?php echo ui_field_classes('file'); ?>">
                    </div>
                </div>
                <footer class="core-pines-modal__footer">
                    <button type="button" id="prospects-import-cancel" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" id="prospects-import-submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Importar CSV</button>
                </footer>
            </form>
        </section>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('prospects-import-modal');
    if (!(modal instanceof HTMLElement)) return;
    const form = modal.querySelector('form[hx-post*="action=dataport_import"]');
    const importSubmit = document.getElementById('prospects-import-submit');
    if (!(form instanceof HTMLFormElement) || !(importSubmit instanceof HTMLButtonElement)) return;
    const openModal = () => {
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('prospects-import-modal', { initialFocus: '#prospects-import-cancel' });
        }
        window.requestAnimationFrame(() => {
            if (!window.CoreFilePond) return;
            if (typeof window.CoreFilePond.remount === 'function') {
                window.CoreFilePond.remount(modal);
            } else if (typeof window.CoreFilePond.mount === 'function') {
                window.CoreFilePond.mount(modal);
            }
        });
    };
    document.querySelectorAll('[data-prospects-import-open="1"]').forEach((button) => button.addEventListener('click', openModal));
    form.addEventListener('htmx:beforeRequest', () => {
        importSubmit.dataset.previousLabel = importSubmit.textContent || 'Importar CSV';
        importSubmit.disabled = true;
        importSubmit.textContent = 'Importando…';
    });
    form.addEventListener('htmx:afterRequest', (event) => {
        const previousLabel = importSubmit.dataset.previousLabel || 'Importar CSV';
        importSubmit.disabled = false;
        importSubmit.textContent = previousLabel;
        delete importSubmit.dataset.previousLabel;
        const detail = event.detail || {};
        const responseText = String(detail.xhr?.responseText || '');
        if (detail.successful === true && responseText.includes('data-dataport-import-ok="1"') && window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal('prospects-import-modal');
        }
    });
})();
</script>
