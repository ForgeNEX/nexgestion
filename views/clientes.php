<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/clientes.php - Gestión de clientes (MVP funcional)

/** @var PDO $pdo */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../src/Auth/client_portal_accounts.php';
require_once __DIR__ . '/../src/CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../src/Audit/entity_snapshots.php';
require_once __DIR__ . '/../src/Infrastructure/Repository/ClientRepository.php';
require_once __DIR__ . '/../src/Application/Service/ClientViewService.php';

use App\Application\Service\ClientViewService;
use App\CustomFields\CustomFieldService;
use App\Infrastructure\Repository\ClientRepository;

$canViewClientCustomFields = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'configuracion_campos.ver', $current_group_id);

$client_custom_definitions = [];
$client_custom_groups = [];
$client_custom_values_map = [];
$clientRepository = new ClientRepository($pdo);

if (!function_exists('client_build_insight_badges')) {
    /**
     * Catálogo central de badges insight para clientes.
     *
     * @return array<string, array{label:string,class:string,priority:int}>
     */
    function client_insight_badge_catalog(): array
    {
        return [
            // El tono lo decide la escala de estado de la primitiva
            // (ui_badge_state_scale()['cliente_insight']), no una opacidad
            // elegida a mano: estas insignias eran las unicas del CRM con
            // /15, /40 y text-*-800.
            'no_contact_14d' => [
                'label' => 'Sin contacto 14d',
                'class' => ui_badge_state_classes('cliente_insight', 'no_contact_14d', 'dot', 'xs'),
                'priority' => 10,
            ],
            'overdue_task' => [
                'label' => 'Tarea vencida',
                'class' => ui_badge_state_classes('cliente_insight', 'overdue_task', 'dot', 'xs'),
                'priority' => 1,
            ],
            'due_24h' => [
                'label' => 'Vence <24h',
                'class' => ui_badge_state_classes('cliente_insight', 'due_24h', 'dot', 'xs'),
                'priority' => 2,
            ],
            'health_high' => [
                'label' => 'Salud alta',
                'class' => ui_badge_state_classes('cliente_insight', 'health_high', 'dot', 'xs'),
                'priority' => 8,
            ],
            'health_mid' => [
                'label' => 'Salud media',
                'class' => ui_badge_state_classes('cliente_insight', 'health_mid', 'dot', 'xs'),
                'priority' => 6,
            ],
            'health_low' => [
                'label' => 'Salud baja',
                'class' => ui_badge_state_classes('cliente_insight', 'health_low', 'dot', 'xs'),
                'priority' => 3,
            ],
        ];
    }

    /**
     * Ranking de riesgo para selección única.
     */
    function client_insight_risk_rank(): array
    {
        // Se identifica por id, no por el texto de la etiqueta: el texto dejo
        // de ir en mayusculas y no puede seguir siendo la clave.
        return [
            'overdue_task' => 1,
            'health_low' => 2,
            'due_24h' => 3,
        ];
    }

    /**
     * Umbrales de score de salud.
     *
     * @return array{low:int,high:int}
     */
    function client_insight_health_thresholds(): array
    {
        return ['low' => 45, 'high' => 75];
    }

    /**
     * Opciones del filtro de insight rápido.
     *
     * EL COLOR ERA EL DATO, Y AHORA LO SIGUE SIENDO -- PERO NO ESCRITO A MANO.
     * Hasta este lote cada opción guardaba su propia piel en `active_class` /
     * `inactive_class`: `bg-red-600`, `bg-amber-500/25`, `text-amber-900`.
     * Eran el último origen suelto de piel de seleccionado del core y estaban
     * declarados como excepción en `tests/ui_selected_handwritten_guard_test.php`
     * (FORMA E) precisamente porque la fila entera comparte lenguaje: o migraba
     * completa a una primitiva CON eje de tono, o no migraba ninguna.
     *
     * Ya se puede migrar completa, y son DOS primitivas, no una:
     *   - el TONO lo aporta la escala semántica de insignia
     *     (`ui_badge_state_tone('cliente_insight', ...)`), la MISMA tabla que
     *     pinta la insignia de ese insight en la ficha del cliente. Cambiar
     *     ahí el tono de un insight cambia a la vez su insignia y su filtro.
     *   - la SELECCIÓN la aporta la primitiva por atributo, forma `toggle`:
     *     un anillo interior de acento que se suma al tono sin taparlo.
     * Antes el seleccionado SUSTITUÍA el color por el suyo, y por eso "Vence
     * <24h" seleccionado se quedaba en 4.19 -- por debajo de AA. Ahora el tono
     * no cambia entre estados y el contraste es el mismo en los dos.
     *
     * @return array<int, array{id:string,label:string,tone:string}>
     */
    function client_insight_filter_options(): array
    {
        $catalog = client_insight_badge_catalog();
        $base = [
            [
                // "Todos" no es un insight: es el "sin filtro". Neutro.
                'id' => 'all',
                'label' => 'Todos',
                'tone' => 'neutral',
            ],
        ];
        foreach (['overdue_task', 'due_24h', 'no_contact_14d', 'health_low'] as $id) {
            $badge = $catalog[$id] ?? null;
            if (!is_array($badge)) {
                continue;
            }
            $base[] = [
                'id' => $id,
                'label' => (string) ($badge['label'] ?? $id),
                'tone' => ui_badge_state_tone('cliente_insight', $id),
            ];
        }
        return $base;
    }

    /**
     * Construye badges UX de cliente con regla fija: 1 riesgo + 1 contexto.
     *
     * @return array<int, array{label:string,tooltip:string,class:string,priority:int}>
     */
    function client_build_insight_badges(string $lastInteractionAt, string $nextDueAt, int $healthScore): array
    {
        $catalog = client_insight_badge_catalog();
        $riskRank = client_insight_risk_rank();
        $healthThresholds = client_insight_health_thresholds();
        $badges = [];
        $lastInteractionTs = $lastInteractionAt !== '' ? strtotime($lastInteractionAt) : false;
        if ($lastInteractionTs === false || $lastInteractionTs < strtotime('-14 days')) {
            $badges[] = [
                'id' => 'no_contact_14d',
                'label' => (string) ($catalog['no_contact_14d']['label'] ?? 'Sin contacto 14d'),
                'tooltip' => $lastInteractionAt !== '' ? ('Última interacción: ' . $lastInteractionAt) : 'Sin interacciones registradas',
                'class' => (string) ($catalog['no_contact_14d']['class'] ?? ''),
                'priority' => (int) ($catalog['no_contact_14d']['priority'] ?? 10),
            ];
        }
        $nextDueTs = $nextDueAt !== '' ? strtotime($nextDueAt) : false;
        if ($nextDueTs !== false) {
            $nowTs = time();
            if ($nextDueTs < $nowTs) {
                $badges[] = [
                    'id' => 'overdue_task',
                    'label' => (string) ($catalog['overdue_task']['label'] ?? 'Tarea vencida'),
                    'tooltip' => 'Venció: ' . $nextDueAt,
                    'class' => (string) ($catalog['overdue_task']['class'] ?? ''),
                    'priority' => (int) ($catalog['overdue_task']['priority'] ?? 1),
                ];
            } elseif ($nextDueTs <= ($nowTs + 86400)) {
                $badges[] = [
                    'id' => 'due_24h',
                    'label' => (string) ($catalog['due_24h']['label'] ?? 'Vence <24h'),
                    'tooltip' => 'Próximo vencimiento: ' . $nextDueAt,
                    'class' => (string) ($catalog['due_24h']['class'] ?? ''),
                    'priority' => (int) ($catalog['due_24h']['priority'] ?? 2),
                ];
            }
        }
        if ($healthScore > 0) {
            $healthBucket = 'health_mid';
            if ($healthScore >= (int) ($healthThresholds['high'] ?? 75)) {
                $healthBucket = 'health_high';
            } elseif ($healthScore < (int) ($healthThresholds['low'] ?? 45)) {
                $healthBucket = 'health_low';
            }
            $badges[] = [
                'id' => $healthBucket,
                'label' => (string) ($catalog[$healthBucket]['label'] ?? 'Salud media'),
                'tooltip' => 'Health score: ' . $healthScore,
                'class' => (string) ($catalog[$healthBucket]['class'] ?? ''),
                'priority' => (int) ($catalog[$healthBucket]['priority'] ?? 6),
            ];
        }

        $riskBadge = null;
        $contextBadge = null;
        foreach ($badges as $candidateBadge) {
            $candidateId = (string) ($candidateBadge['id'] ?? '');
            $isRisk = isset($riskRank[$candidateId]);
            if ($isRisk) {
                if ($riskBadge === null) {
                    $riskBadge = $candidateBadge;
                    continue;
                }
                $currentRank = (int) ($riskRank[(string) ($riskBadge['id'] ?? '')] ?? 99);
                $newRank = (int) ($riskRank[$candidateId] ?? 99);
                if ($newRank < $currentRank) {
                    $riskBadge = $candidateBadge;
                }
            } else {
                if ($contextBadge === null || (int) ($candidateBadge['priority'] ?? 99) < (int) ($contextBadge['priority'] ?? 99)) {
                    $contextBadge = $candidateBadge;
                }
            }
        }

        $result = [];
        if (is_array($riskBadge)) {
            $result[] = $riskBadge;
        }
        if (is_array($contextBadge)) {
            $result[] = $contextBadge;
        }
        return $result;
    }
}

$action_ok = null;
$action_error = null;
$action_message = '';
if (isset($client_action_result) && is_array($client_action_result)) {
    $action_ok = $client_action_result['ok'] ?? false;
    $action_error = $client_action_result['error'] ?? null;
    $action_message = (string) ($client_action_result['message'] ?? '');
}

$clientContextualCreate = (string) ($_GET['contextual_create'] ?? '') === '1';
$modo_param = strtolower(trim((string) ($_GET['modo'] ?? '')));
// MD4-200: Clientes deja de tener una vista de dashboard dedicada. Su vista
// operativa es la lista, de modo que `modo=panel`, `modo=formulario`, un `modo`
// vacío o cualquier otro valor son aliases compatibles que aterrizan aquí sin
// perder el resto de la URL (`search`, `page`, `per_page`, `client_type`,
// `has_phone`, `has_email`, `has_province`, `created_from`, `created_to`,
// `tag_id`, `insight`, `cursor`, `cursor_dir` y `contextual_create` se siguen
// leyendo más abajo). `modo=detalle` conserva su rama propia.
$modo = $modo_param === 'detalle' ? 'detalle' : 'lista';

if ($modo === 'detalle') {
    include __DIR__ . '/partials/clientes/detalle.php';
    return;
}

// Obtener parámetros de búsqueda
$search = $_GET['search'] ?? '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page_param = strtolower(trim((string) ($_GET['per_page'] ?? '50')));
$client_type_filter_input = strtolower(trim((string) ($_GET['client_type'] ?? 'all')));
$client_type_filter = in_array($client_type_filter_input, ['all', 'empresa', 'persona'], true) ? $client_type_filter_input : 'all';
$client_has_phone = ($_GET['has_phone'] ?? '') === '1';
$client_has_email = ($_GET['has_email'] ?? '') === '1';
$client_has_province = ($_GET['has_province'] ?? '') === '1';
$client_created_from = trim((string) ($_GET['created_from'] ?? ''));
$client_created_to = trim((string) ($_GET['created_to'] ?? ''));
foreach (['client_created_from', 'client_created_to'] as $clientDateFilterKey) {
    $clientDateFilterValue = (string) ${$clientDateFilterKey};
    if ($clientDateFilterValue !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/', $clientDateFilterValue)) {
        ${$clientDateFilterKey} = '';
    }
}
$tag_filter_id = max(0, (int) ($_GET['tag_id'] ?? 0));
$insight_filter_input = strtolower(trim((string) ($_GET['insight'] ?? 'all')));
$insight_filter_options_map = client_insight_filter_options();
$insight_filter_allowed_ids = array_values(array_filter(array_map(static function (array $row): string {
    return strtolower(trim((string) ($row['id'] ?? '')));
}, $insight_filter_options_map), static function (string $id): bool {
    return $id !== '';
}));
if (empty($insight_filter_allowed_ids)) {
    $insight_filter_allowed_ids = ['all'];
}
$insight_filter = in_array($insight_filter_input, $insight_filter_allowed_ids, true) ? $insight_filter_input : 'all';
$per_page = 50;
$show_all = false;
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
$db_driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
$supports_fulltext = $db_driver === 'mysql';
$search_tokens = array_values(array_filter(preg_split('/\s+/', trim($search)) ?: [], static function (string $token): bool {
    return mb_strlen(trim($token)) >= 2;
}));
$search_fulltext_query = empty($search_tokens) ? '' : ('+' . implode(' +', $search_tokens) . '*');

if ($per_page_param === '100') {
    $per_page = 100;
} elseif ($per_page_param === 'all' || $per_page_param === 'todo') {
    $show_all = true;
}

$where_parts = [];
$params = [];
if (!empty($search)) {
    if ($supports_fulltext && $search_fulltext_query !== '') {
        $search_conditions = ["MATCH(c.name, c.phone, c.city) AGAINST(:search_ft IN BOOLEAN MODE)"];
        if (filter_var($search, FILTER_VALIDATE_EMAIL)) {
            $search_conditions[] = "c.email = :search_email_exact";
            $params[':search_email_exact'] = $search;
        }
        if (preg_match('/^[A-Za-z0-9\\-]{5,30}$/', $search)) {
            $search_conditions[] = "c.dni = :search_dni_exact";
            $params[':search_dni_exact'] = strtoupper($search);
        }
        $where_parts[] = '(' . implode(' OR ', $search_conditions) . ')';
        $params[':search_ft'] = $search_fulltext_query;
    } else {
        $where_parts[] = "(
            LOWER(c.name) LIKE LOWER(:search_name)
            OR LOWER(c.dni) LIKE LOWER(:search_dni)
            OR LOWER(c.email) LIKE LOWER(:search_email)
            OR LOWER(c.address) LIKE LOWER(:search_address)
            OR LOWER(c.city) LIKE LOWER(:search_city)
            OR LOWER(c.province) LIKE LOWER(:search_province)
        )";
        $params[':search_name'] = "%$search%";
        $params[':search_dni'] = "%$search%";
        $params[':search_email'] = "%$search%";
        $params[':search_address'] = "%$search%";
        $params[':search_city'] = "%$search%";
        $params[':search_province'] = "%$search%";
    }
}
if ($client_type_filter === 'empresa' || $client_type_filter === 'persona') {
    $where_parts[] = "c.client_type = :client_type_filter";
    $params[':client_type_filter'] = $client_type_filter;
}
if ($client_has_phone) {
    $where_parts[] = "COALESCE(TRIM(c.phone), '') <> ''";
}
if ($client_has_email) {
    $where_parts[] = "COALESCE(TRIM(c.email), '') <> ''";
}
if ($client_has_province) {
    $where_parts[] = "COALESCE(TRIM(c.province), '') <> ''";
}
if ($client_created_from !== '') {
    $where_parts[] = "c.created_at >= :client_created_from";
    $params[':client_created_from'] = $client_created_from;
}
if ($client_created_to !== '') {
    $where_parts[] = "c.created_at < :client_created_to";
    $params[':client_created_to'] = $client_created_to;
}
if ($tag_filter_id > 0) {
    $where_parts[] = "EXISTS (
        SELECT 1
        FROM client_tag_assignments ctaf
        WHERE ctaf.client_id = c.id
          AND ctaf.tag_id = :tag_filter_id
    )";
    $params[':tag_filter_id'] = $tag_filter_id;
}
if ($client_has_phone) {
    $where_parts_without_type[] = "COALESCE(TRIM(c.phone), '') <> ''";
}
if ($client_has_email) {
    $where_parts_without_type[] = "COALESCE(TRIM(c.email), '') <> ''";
}
if ($client_has_province) {
    $where_parts_without_type[] = "COALESCE(TRIM(c.province), '') <> ''";
}
if ($client_created_from !== '') {
    $where_parts_without_type[] = "c.created_at >= :client_created_from";
    $params_without_type[':client_created_from'] = $client_created_from;
}
if ($client_created_to !== '') {
    $where_parts_without_type[] = "c.created_at < :client_created_to";
    $params_without_type[':client_created_to'] = $client_created_to;
}
if ($insight_filter === 'no_contact_14d') {
    $where_parts[] = "(COALESCE((SELECT MAX(i.created_at) FROM crm_interactions i WHERE i.client_id = c.id), '1970-01-01 00:00:00') < (NOW() - INTERVAL 14 DAY))";
} elseif ($insight_filter === 'overdue_task') {
    $where_parts[] = "EXISTS (
        SELECT 1 FROM tasks t
        WHERE t.client_id = c.id
          AND LOWER(COALESCE(t.status, '')) NOT IN ('realizada', 'completada')
          AND t.due_at IS NOT NULL
          AND t.due_at < NOW()
    )";
} elseif ($insight_filter === 'due_24h') {
    $where_parts[] = "EXISTS (
        SELECT 1 FROM tasks t
        WHERE t.client_id = c.id
          AND LOWER(COALESCE(t.status, '')) NOT IN ('realizada', 'completada')
          AND t.due_at IS NOT NULL
          AND t.due_at >= NOW()
          AND t.due_at <= (NOW() + INTERVAL 1 DAY)
    )";
} elseif ($insight_filter === 'health_low') {
    $where_parts[] = "EXISTS (
        SELECT 1
        FROM client_health_snapshots hs
        INNER JOIN (
            SELECT client_id, MAX(created_at) AS max_created_at
            FROM client_health_snapshots
            GROUP BY client_id
        ) hsl ON hsl.client_id = hs.client_id AND hsl.max_created_at = hs.created_at
        WHERE hs.client_id = c.id
          AND hs.score < 45
    )";
}
$base_where = '';
if (!empty($where_parts)) {
    $base_where = ' WHERE ' . implode(' AND ', $where_parts);
}

$where_parts_without_type = [];
$params_without_type = [];
if (!empty($search)) {
    if ($supports_fulltext && $search_fulltext_query !== '') {
        $search_conditions = ["MATCH(c.name, c.phone, c.city) AGAINST(:search_ft IN BOOLEAN MODE)"];
        if (filter_var($search, FILTER_VALIDATE_EMAIL)) {
            $search_conditions[] = "c.email = :search_email_exact";
            $params_without_type[':search_email_exact'] = $search;
        }
        if (preg_match('/^[A-Za-z0-9\\-]{5,30}$/', $search)) {
            $search_conditions[] = "c.dni = :search_dni_exact";
            $params_without_type[':search_dni_exact'] = strtoupper($search);
        }
        $where_parts_without_type[] = '(' . implode(' OR ', $search_conditions) . ')';
        $params_without_type[':search_ft'] = $search_fulltext_query;
    } else {
        $where_parts_without_type[] = "(
            LOWER(c.name) LIKE LOWER(:search_name)
            OR LOWER(c.dni) LIKE LOWER(:search_dni)
            OR LOWER(c.email) LIKE LOWER(:search_email)
            OR LOWER(c.address) LIKE LOWER(:search_address)
            OR LOWER(c.city) LIKE LOWER(:search_city)
            OR LOWER(c.province) LIKE LOWER(:search_province)
        )";
        $params_without_type[':search_name'] = "%$search%";
        $params_without_type[':search_dni'] = "%$search%";
        $params_without_type[':search_email'] = "%$search%";
        $params_without_type[':search_address'] = "%$search%";
        $params_without_type[':search_city'] = "%$search%";
        $params_without_type[':search_province'] = "%$search%";
    }
}
if ($tag_filter_id > 0) {
    $where_parts_without_type[] = "EXISTS (
        SELECT 1
        FROM client_tag_assignments ctaf
        WHERE ctaf.client_id = c.id
          AND ctaf.tag_id = :tag_filter_id
    )";
    $params_without_type[':tag_filter_id'] = $tag_filter_id;
}
if ($insight_filter === 'no_contact_14d') {
    $where_parts_without_type[] = "(COALESCE((SELECT MAX(i.created_at) FROM crm_interactions i WHERE i.client_id = c.id), '1970-01-01 00:00:00') < (NOW() - INTERVAL 14 DAY))";
} elseif ($insight_filter === 'overdue_task') {
    $where_parts_without_type[] = "EXISTS (
        SELECT 1 FROM tasks t
        WHERE t.client_id = c.id
          AND LOWER(COALESCE(t.status, '')) NOT IN ('realizada', 'completada')
          AND t.due_at IS NOT NULL
          AND t.due_at < NOW()
    )";
} elseif ($insight_filter === 'due_24h') {
    $where_parts_without_type[] = "EXISTS (
        SELECT 1 FROM tasks t
        WHERE t.client_id = c.id
          AND LOWER(COALESCE(t.status, '')) NOT IN ('realizada', 'completada')
          AND t.due_at IS NOT NULL
          AND t.due_at >= NOW()
          AND t.due_at <= (NOW() + INTERVAL 1 DAY)
    )";
} elseif ($insight_filter === 'health_low') {
    $where_parts_without_type[] = "EXISTS (
        SELECT 1
        FROM client_health_snapshots hs
        INNER JOIN (
            SELECT client_id, MAX(created_at) AS max_created_at
            FROM client_health_snapshots
            GROUP BY client_id
        ) hsl ON hsl.client_id = hs.client_id AND hsl.max_created_at = hs.created_at
        WHERE hs.client_id = c.id
          AND hs.score < 45
    )";
}
$base_where_without_type = '';
if (!empty($where_parts_without_type)) {
    $base_where_without_type = ' WHERE ' . implode(' AND ', $where_parts_without_type);
}

$client_portal_accounts_map = [];
$portal_accounts_available = true;
$portal_sync_warning = '';

try {
    $type_counts = [
        'all' => 0,
        'empresa' => 0,
        'persona' => 0,
    ];

    $type_counts['all'] = $clientRepository->countByWhere($base_where_without_type, $params_without_type);

    $type_counts['empresa'] = $clientRepository->countByWhere(
        $base_where_without_type . ($base_where_without_type === '' ? ' WHERE ' : ' AND ') . "c.client_type = :count_type_empresa",
        array_merge($params_without_type, [':count_type_empresa' => 'empresa'])
    );

    $type_counts['persona'] = $clientRepository->countByWhere(
        $base_where_without_type . ($base_where_without_type === '' ? ' WHERE ' : ' AND ') . "c.client_type = :count_type_persona",
        array_merge($params_without_type, [':count_type_persona' => 'persona'])
    );

    $total_clients = $clientRepository->countByWhere($base_where, $params);

    $offset = 0;
    if (!$show_all && !$cursor_mode) {
        $total_pages = max(1, (int) ceil($total_clients / $per_page));
        if ($page > $total_pages) {
            $page = $total_pages;
        }
        $offset = ($page - 1) * $per_page;
    } else {
        $total_pages = 1;
        $page = 1;
    }

    $sql = "SELECT c.* FROM clients c" . $base_where;
    if ($cursor_mode && !$show_all) {
        $cursor_condition = $cursor_dir === 'prev'
            ? " AND (c.created_at > :cursor_created_at OR (c.created_at = :cursor_created_at AND c.id > :cursor_id))"
            : " AND (c.created_at < :cursor_created_at OR (c.created_at = :cursor_created_at AND c.id < :cursor_id))";
        $sql .= ($base_where === '' ? ' WHERE 1=1' : '') . $cursor_condition;
        $sql .= " ORDER BY c.created_at " . ($cursor_dir === 'prev' ? 'ASC' : 'DESC') . ", c.id " . ($cursor_dir === 'prev' ? 'ASC' : 'DESC');
        $sql .= " LIMIT :limit";
    } else {
        $sql .= " ORDER BY c.created_at DESC, c.id DESC";
        if (!$show_all) {
            $sql .= " LIMIT :limit OFFSET :offset";
        }
    }

    $limit_plus_one = null;
    $offset_param = null;
    $cursor_created_at_param = null;
    $cursor_id_param = null;
    if (!$show_all) {
        $limit_plus_one = $cursor_mode ? ($per_page + 1) : $per_page;
        if (!$cursor_mode) {
            $offset_param = $offset;
        } else {
            $cursor_created_at_param = $cursor_created_at;
            $cursor_id_param = $cursor_id;
        }
    }
    $clients = $clientRepository->fetchClientsBySql(
        $sql,
        $params,
        $limit_plus_one,
        $offset_param,
        $cursor_created_at_param,
        $cursor_id_param
    );
    $cursor_has_more = false;
    if ($cursor_mode && !$show_all) {
        if (count($clients) > $per_page) {
            $cursor_has_more = true;
            array_pop($clients);
        }
        if ($cursor_dir === 'prev') {
            $clients = array_reverse($clients);
        }
    }

    try {
        $client_custom_definitions = CustomFieldService::getDefinitions($pdo, 'client', true);
        // UNA consulta mas, no una por seccion: `getSections()` trae las
        // declaradas y la agrupacion es una funcion pura sobre lo que ya esta en
        // memoria. Sin secciones declaradas y con todo en `general` -que es donde
        // la migracion dejo lo que ya existia- el orden que sale es identico.
        $client_custom_groups = CustomFieldService::groupBySection(
            $client_custom_definitions,
            CustomFieldService::getSections($pdo, 'client')
        );
    } catch (Throwable $e) {
        $client_custom_definitions = [];
        $client_custom_groups = [];
    }

    $client_representative_ids = [];
    $client_representative_names = [];
    $representative_profile_map = [];
    $client_portal_accounts_map = [];
    $client_tag_map = [];
    $client_last_interaction_map = [];
    $client_task_alert_map = [];
    $client_health_map = [];
    $filter_tag_options = [];
    if (!empty($clients)) {
        $client_ids = array_map(static function ($row): int {
            return (int) ($row['id'] ?? 0);
        }, $clients);
        $client_ids = array_values(array_filter($client_ids, static function (int $id): bool {
            return $id > 0;
        }));

        if (!empty($client_ids)) {
            if (!empty($client_custom_definitions)) {
                try {
                    // El listado vuelca estos valores en el HTML de cada fila para precargar el modal sin ida al servidor. Se acotan a lo que el modal RINDE: sin definiciones desactivadas y sin identidad heredada, que es el dato que CORE_CAPABILITIES.md promete mantener fuera de los listados.
                    $client_custom_values_map = CustomFieldService::restrictValuesMapToRenderedDefinitions(CustomFieldService::getValuesMapForEntityIds($pdo, 'client', $client_ids), $client_custom_definitions);
                } catch (Throwable $e) {
                    $client_custom_values_map = [];
                }
            }

            $rep_maps = ClientViewService::buildRepresentativeMaps($clientRepository->fetchRepresentativesByCompanyIds($client_ids));
            $client_representative_ids = $rep_maps['ids'] ?? [];
            $client_representative_names = $rep_maps['names'] ?? [];
            $representative_profile_map = $rep_maps['profiles'] ?? [];

            if ($portal_accounts_available) {
                try {
                    $portal_account_client_ids = $client_ids;
                    foreach ($client_representative_ids as $representativeIds) {
                        foreach ((array) $representativeIds as $representativeId) {
                            if ((int) $representativeId > 0) {
                                $portal_account_client_ids[] = (int) $representativeId;
                            }
                        }
                    }
                    $portal_account_client_ids = array_values(array_unique($portal_account_client_ids));
                    $client_portal_accounts_map = ClientViewService::buildPortalAccountsMap(
                        $clientRepository->fetchPortalAccountsByClientIds($portal_account_client_ids)
                    );
                } catch (Throwable $e) {
                    $portal_accounts_available = false;
                    $client_portal_accounts_map = [];
                }
            }

            $client_tag_map = ClientViewService::buildTagMap($clientRepository->fetchTagAssignmentsByClientIds($client_ids));

            try {
                $client_last_interaction_map = ClientViewService::buildLastInteractionMap(
                    $clientRepository->fetchLastInteractionsByClientIds($client_ids)
                );
            } catch (Throwable $e) {
                $client_last_interaction_map = [];
            }

            try {
                $client_task_alert_map = ClientViewService::buildTaskAlertMap(
                    $clientRepository->fetchTaskAlertsByClientIds($client_ids)
                );
            } catch (Throwable $e) {
                $client_task_alert_map = [];
            }

            try {
                $client_health_map = ClientViewService::buildHealthMap(
                    $clientRepository->fetchHealthByClientIds($client_ids)
                );
            } catch (Throwable $e) {
                $client_health_map = [];
            }
        }
    }

    $filter_tag_options = $clientRepository->fetchFilterTagOptions();
    $representative_options = $clientRepository->fetchRepresentativeOptions();
    $address_rows = $clientRepository->fetchAddressSuggestions(150);
    $address_data = ClientViewService::buildAddressSuggestionData($address_rows);
    $address_suggestions = is_array($address_data['suggestions'] ?? null) ? $address_data['suggestions'] : [];
    $address_autofill_index = is_array($address_data['autofill'] ?? null) ? $address_data['autofill'] : [];
} catch (PDOException $e) {
    $clients = [];
    $type_counts = ['all' => 0, 'empresa' => 0, 'persona' => 0];
    $client_representative_ids = [];
    $client_representative_names = [];
    $representative_profile_map = [];
    $client_tag_map = [];
    $filter_tag_options = [];
    $representative_options = [];
    $address_suggestions = [];
    $address_autofill_index = [];
    $total_clients = 0;
    $total_pages = 1;
    $page = 1;
    $per_page = 50;
    $show_all = false;
}

$has_prev_page = !$show_all && $page > 1;
$has_next_page = !$show_all && $page < $total_pages;
$prev_page = $has_prev_page ? $page - 1 : 1;
$next_page = $has_next_page ? $page + 1 : $total_pages;
$cursor_prev = '';
$cursor_next = '';
$has_prev_cursor = false;
$has_next_cursor = false;
if (!$show_all && !empty($clients)) {
    $first_client = $clients[0];
    $last_client = $clients[count($clients) - 1];
    $first_cursor_raw = ((string) ($first_client['created_at'] ?? '')) . '|' . (int) ($first_client['id'] ?? 0);
    $last_cursor_raw = ((string) ($last_client['created_at'] ?? '')) . '|' . (int) ($last_client['id'] ?? 0);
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
        $has_next_cursor = count($clients) >= $per_page;
    }
}
$per_page_value = $show_all ? 'all' : (string) $per_page;
$query_search = urlencode($search);
$query_per_page = urlencode($per_page_value);
$query_client_type = urlencode($client_type_filter);
$query_has_phone = urlencode($client_has_phone ? '1' : '');
$query_has_email = urlencode($client_has_email ? '1' : '');
$query_has_province = urlencode($client_has_province ? '1' : '');
$query_created_from = urlencode($client_created_from);
$query_created_to = urlencode($client_created_to);
$query_tag_id = urlencode((string) $tag_filter_id);
$query_insight = urlencode($insight_filter);
$insight_filter_options = client_insight_filter_options();
$clientsGridViewDefaults = [
    'sort' => 'created_desc',
    'columns' => [
        'nombre' => true,
        'dni' => true,
        'contacto' => true,
        'localizacion' => true,
        'etiquetas' => true,
        'acciones' => true,
    ],
    'filters' => [
        'hide_incomplete_persona' => false,
        'hide_incomplete_empresa' => false,
    ],
];
$clientsGridView = $clientsGridViewDefaults;
if (isset($current_user_id) && (int) $current_user_id > 0) {
    try {
        $gridStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $gridStmt->execute([
            ':user_id' => (int) $current_user_id,
            ':setting_key' => 'clients_grid_view_v1',
        ]);
        $gridRaw = (string) $gridStmt->fetchColumn();
        if ($gridRaw !== '') {
            $decoded = json_decode($gridRaw, true);
            if (is_array($decoded)) {
                $sort = strtolower(trim((string) ($decoded['sort'] ?? '')));
                if (in_array($sort, ['created_desc', 'name_asc', 'city_asc'], true)) {
                    $clientsGridView['sort'] = $sort;
                }
                $cols = isset($decoded['columns']) && is_array($decoded['columns']) ? $decoded['columns'] : [];
                foreach (array_keys($clientsGridViewDefaults['columns']) as $colKey) {
                    if (array_key_exists($colKey, $cols)) {
                        $clientsGridView['columns'][$colKey] = (bool) $cols[$colKey];
                    }
                }
                $filters = isset($decoded['filters']) && is_array($decoded['filters']) ? $decoded['filters'] : [];
                foreach (array_keys($clientsGridViewDefaults['filters']) as $filterKey) {
                    if (array_key_exists($filterKey, $filters)) {
                        $clientsGridView['filters'][$filterKey] = (bool) $filters[$filterKey];
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $clientsGridView = $clientsGridViewDefaults;
    }
}

// ---------------------------------------------------------------------------
// MD4-200: mini dashboard de área. Los contadores se agregan sobre el mismo
// `WHERE` que ya filtra la lista, así que cada bloque describe el conjunto
// visible y no una foto global desconectada del filtro activo. El dominio
// conserva consulta, formato y destino; el partial compartido sólo compone
// slots, editor y persistencia.
// ---------------------------------------------------------------------------
$clientsMiniCounts = [
    'total' => (int) ($total_clients ?? 0),
    'con_telefono' => 0,
    'con_correo' => 0,
    'nuevos_7' => 0,
    'provincias' => 0,
    'empresas' => 0,
    'personas' => 0,
];
$clientsMiniSevenDaysFrom = date('Y-m-d 00:00:00', strtotime('-6 days'));
$clientsMiniTopTag = null;
try {
    $clientsMiniStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN COALESCE(TRIM(c.phone), '') <> '' THEN 1 ELSE 0 END) AS con_telefono,
            SUM(CASE WHEN COALESCE(TRIM(c.email), '') <> '' THEN 1 ELSE 0 END) AS con_correo,
            SUM(CASE WHEN c.created_at >= :mini_created_from THEN 1 ELSE 0 END) AS nuevos_7,
            COUNT(DISTINCT CASE WHEN COALESCE(TRIM(c.province), '') <> '' THEN c.province END) AS provincias,
            SUM(CASE WHEN c.client_type = 'empresa' THEN 1 ELSE 0 END) AS empresas,
            SUM(CASE WHEN c.client_type = 'persona' THEN 1 ELSE 0 END) AS personas
        FROM clients c" . $base_where);
    foreach ($params as $clientsMiniParam => $clientsMiniValue) {
        $clientsMiniStmt->bindValue($clientsMiniParam, $clientsMiniValue);
    }
    $clientsMiniStmt->bindValue(':mini_created_from', $clientsMiniSevenDaysFrom);
    $clientsMiniStmt->execute();
    $clientsMiniRow = (array) ($clientsMiniStmt->fetch(PDO::FETCH_ASSOC) ?: []);
    foreach (array_keys($clientsMiniCounts) as $clientsMiniKey) {
        $clientsMiniCounts[$clientsMiniKey] = (int) ($clientsMiniRow[$clientsMiniKey] ?? 0);
    }

    // Resumen de etiquetas compacto: la etiqueta con más cobertura dentro del
    // mismo contexto, para que su bloque abra exactamente esa lista filtrada.
    $clientsMiniTagStmt = $pdo->prepare("
        SELECT ct.id AS tag_id, ct.name AS tag_name, COUNT(DISTINCT c.id) AS total
        FROM client_tags ct
        INNER JOIN client_tag_assignments cta ON cta.tag_id = ct.id
        INNER JOIN clients c ON c.id = cta.client_id" . $base_where . "
        GROUP BY ct.id, ct.name
        ORDER BY total DESC, ct.name ASC
        LIMIT 1");
    foreach ($params as $clientsMiniParam => $clientsMiniValue) {
        $clientsMiniTagStmt->bindValue($clientsMiniParam, $clientsMiniValue);
    }
    $clientsMiniTagStmt->execute();
    $clientsMiniTagRow = $clientsMiniTagStmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($clientsMiniTagRow) && (int) ($clientsMiniTagRow['tag_id'] ?? 0) > 0) {
        $clientsMiniTopTag = [
            'id' => (int) $clientsMiniTagRow['tag_id'],
            'name' => (string) ($clientsMiniTagRow['tag_name'] ?? 'Etiqueta'),
            'total' => (int) ($clientsMiniTagRow['total'] ?? 0),
        ];
    }
} catch (Throwable $e) {
    $clientsMiniCounts['total'] = (int) ($total_clients ?? 0);
    $clientsMiniTopTag = null;
}
$clientsMiniNumber = static fn (int $value): string => number_format($value, 0, ',', '.');
// Contexto que un bloque conserva al filtrar: cambiar de dimensión no puede
// perder la búsqueda, el tipo, la etiqueta, el insight ni el rango de alta que
// la lista ya tiene aplicados. Cada bloque sobrescribe únicamente su propio
// filtro y siempre vuelve a la primera página.
$clientsMiniContext = ['view' => 'clientes', 'modo' => 'lista'];
if ((string) $search !== '') {
    $clientsMiniContext['search'] = (string) $search;
}
if ($per_page_value !== '50') {
    $clientsMiniContext['per_page'] = $per_page_value;
}
if ($client_type_filter !== 'all') {
    $clientsMiniContext['client_type'] = $client_type_filter;
}
if ($client_has_phone) {
    $clientsMiniContext['has_phone'] = '1';
}
if ($client_has_email) {
    $clientsMiniContext['has_email'] = '1';
}
if ($client_has_province) {
    $clientsMiniContext['has_province'] = '1';
}
if ($client_created_from !== '') {
    $clientsMiniContext['created_from'] = $client_created_from;
}
if ($client_created_to !== '') {
    $clientsMiniContext['created_to'] = $client_created_to;
}
if ($tag_filter_id > 0) {
    $clientsMiniContext['tag_id'] = (string) $tag_filter_id;
}
if ($insight_filter !== 'all') {
    $clientsMiniContext['insight'] = $insight_filter;
}
// `href` conserva el fallback HTML y `hx.pushUrl` deja una URL compartible y
// compatible con Atrás/Adelante, igual que cualquier filtro de la lista.
$clientsMiniCard = static function (string $id, string $label, string $value, string $tone, array $ownFilter) use ($clientsMiniContext): array {
    $query = http_build_query(array_merge($clientsMiniContext, $ownFilter));

    return [
        'id' => $id,
        'label' => $label,
        'value' => $value,
        'tone' => $tone,
        'href' => 'admin.php?' . $query,
        'hx' => [
            'get' => 'router.php?' . $query,
            'target' => '#main-content',
            'pushUrl' => 'admin.php?' . $query,
        ],
    ];
};
$clientsMiniCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'total' => ['label' => 'Total clientes', 'card' => $clientsMiniCard('total', 'Total clientes', $clientsMiniNumber($clientsMiniCounts['total']), 'neutral', [])],
    'con_telefono' => ['label' => 'Con teléfono', 'card' => $clientsMiniCard('con_telefono', 'Con teléfono', $clientsMiniNumber($clientsMiniCounts['con_telefono']), 'neutral', ['has_phone' => '1'])],
    'con_correo' => ['label' => 'Con correo', 'card' => $clientsMiniCard('con_correo', 'Con correo', $clientsMiniNumber($clientsMiniCounts['con_correo']), 'neutral', ['has_email' => '1'])],
    'nuevos_7' => ['label' => 'Nuevos 7 días', 'card' => $clientsMiniCard('nuevos_7', 'Nuevos 7 días', $clientsMiniNumber($clientsMiniCounts['nuevos_7']), 'neutral', ['created_from' => $clientsMiniSevenDaysFrom])],
    'provincias' => ['label' => 'Provincias activas', 'card' => $clientsMiniCard('provincias', 'Provincias activas', $clientsMiniNumber($clientsMiniCounts['provincias']), 'neutral', ['has_province' => '1'])],
    'empresas' => ['label' => 'Empresas', 'card' => $clientsMiniCard('empresas', 'Empresas', $clientsMiniNumber($clientsMiniCounts['empresas']), 'neutral', ['client_type' => 'empresa'])],
    'personas' => ['label' => 'Personas', 'card' => $clientsMiniCard('personas', 'Personas', $clientsMiniNumber($clientsMiniCounts['personas']), 'neutral', ['client_type' => 'persona'])],
];
if (is_array($clientsMiniTopTag)) {
    $clientsMiniTagLabel = mb_strimwidth($clientsMiniTopTag['name'], 0, 22, '…', 'UTF-8');
    $clientsMiniCatalog['etiqueta_top'] = [
        'label' => 'Etiqueta líder',
        'card' => $clientsMiniCard(
            'etiqueta_top',
            'Etiqueta · ' . $clientsMiniTagLabel,
            $clientsMiniNumber($clientsMiniTopTag['total']),
            'attention',
            ['tag_id' => (string) $clientsMiniTopTag['id']]
        ),
    ];
}
// Cuatro slots iniciales según el inventario del plan: Total, con teléfono, con
// correo y nuevos 7 días. Provincias, tipos y etiqueta líder quedan como
// alternativas seleccionables dentro del mismo catálogo.
$clientsMiniDefaults = ['total', 'con_telefono', 'con_correo', 'nuevos_7'];

if ($modo === 'lista') {
    include __DIR__ . '/partials/clientes/lista.php';
    return;
}

