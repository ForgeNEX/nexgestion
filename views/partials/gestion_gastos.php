<?php
/**
 * Gastos: dashboard operativo y listado CoreList dentro de Gestión.
 * Las reglas de escritura viven en router.php; esta vista solo consulta y presenta.
 */

use App\UI\List\CoreListUrlBuilder;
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

$gastosGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
$gastosCanCreate = $gestor_modulos->tienePermiso('crm_core', 'gastos.crear', $gastosGroupId);
$gastosCanEdit = $gestor_modulos->tienePermiso('crm_core', 'gastos.editar', $gastosGroupId);
$gastosCanDelete = $gestor_modulos->tienePermiso('crm_core', 'gastos.eliminar', $gastosGroupId);
$gastosCanViewMedia = $gestor_modulos->tienePermiso('crm_core', 'media.ver', $gastosGroupId);
$gastosCanUploadMedia = $gestor_modulos->tienePermiso('crm_core', 'media.crear', $gastosGroupId);
$gastosModeRaw = strtolower(trim((string) ($_GET['mode'] ?? '')));
$gastosMode = in_array($gastosModeRaw, ['dashboard', 'list', 'composer'], true) ? $gastosModeRaw : 'list';
// MD4-400: Gastos deja de tener un panel de dashboard dedicado
// (`gastos_dashboard`, 4 grupos GridStack). `mode=dashboard`, un `mode` vacío
// o cualquier otro valor son aliases compatibles que aterrizan en `list` sin
// perder el resto de la URL (`search`, `expense_category`, `expense_relation`,
// `expense_tag`, `expense_from`, `expense_to`, `expense_linked`, `sort`,
// `page` y `per_page` se siguen leyendo abajo).
if ($gastosMode === 'dashboard') {
    $gastosMode = 'list';
}
$gastosSearch = mb_substr(trim((string) ($_GET['search'] ?? '')), 0, 160);
$gastosCategoryFilter = mb_substr(trim((string) ($_GET['expense_category'] ?? 'all')), 0, 80);
$gastosRelationFilter = strtolower(trim((string) ($_GET['expense_relation'] ?? 'all')));
$gastosTagFilter = mb_substr(trim((string) ($_GET['expense_tag'] ?? '')), 0, 60);
$gastosDateFrom = trim((string) ($_GET['expense_from'] ?? ''));
$gastosDateTo = trim((string) ($_GET['expense_to'] ?? ''));
$gastosLinkedFilter = ($_GET['expense_linked'] ?? '') === '1';
$gastosSortOptions = [
    'date_desc' => 'Fecha reciente',
    'date_asc' => 'Fecha antigua',
    'amount_desc' => 'Mayor importe',
    'amount_asc' => 'Menor importe',
    'title_asc' => 'Concepto A-Z',
    'id_desc' => 'ID descendente',
];
$gastosSort = strtolower(trim((string) ($_GET['sort'] ?? 'date_desc')));
if (!array_key_exists($gastosSort, $gastosSortOptions)) {
    $gastosSort = 'date_desc';
}
if (!in_array($gastosRelationFilter, ['all', 'linked', 'client', 'prospect', 'none'], true)) {
    $gastosRelationFilter = 'all';
}
if ($gastosLinkedFilter && $gastosRelationFilter === 'all') {
    $gastosRelationFilter = 'linked';
}
foreach (['gastosDateFrom', 'gastosDateTo'] as $gastosDateFilterKey) {
    $gastosDateFilterValue = (string) ${$gastosDateFilterKey};
    if ($gastosDateFilterValue !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $gastosDateFilterValue)) {
        ${$gastosDateFilterKey} = '';
    }
}
$gastosPage = max(1, (int) ($_GET['page'] ?? 1));
$gastosPerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($gastosPerPage, [10, 25, 50, 100], true)) $gastosPerPage = 10;
$gastosTotalRows = 0;
$gastosPages = 1;
$gastosRows = [];
$gastosClients = [];
$gastosProspects = [];
$gastosCategories = [];
$gastosConfiguredCategories = [];
$gastosStoredCategories = [];
$gastosFilterCategories = [];
$gastosTotals = ['month' => 0.0, 'thirty_days' => 0.0, 'count' => 0, 'linked' => 0];
$gastosActionResult = isset($gastos_action_result) && is_array($gastos_action_result) ? $gastos_action_result : [];
if ($gastosActionResult === [] && isset($_GET['expense_ok'])) {
    $gastosActionResult = [
        'ok' => (int) $_GET['expense_ok'] === 1,
        'message' => (int) $_GET['expense_ok'] === 1 ? 'Gasto guardado.' : '',
        'error' => trim((string) ($_GET['expense_error'] ?? 'No se pudo guardar el gasto.')),
    ];
}

try {
    $categorySetting = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
    $categorySetting->execute([':key' => 'gastos_categories_v1_group_' . $gastosGroupId]);
    $decodedCategories = json_decode((string) $categorySetting->fetchColumn(), true);
    if (is_array($decodedCategories)) {
        foreach ($decodedCategories as $configuredCategory) {
            $configuredCategory = mb_substr(trim((string) $configuredCategory), 0, 80);
            if ($configuredCategory !== '' && !in_array($configuredCategory, $gastosConfiguredCategories, true)) {
                $gastosConfiguredCategories[] = $configuredCategory;
            }
        }
    }
} catch (Throwable $e) {
    // Settings is optional during first-run migrations; use defaults below.
}

try {
    $storedCategoriesStmt = $pdo->prepare('SELECT DISTINCT category FROM core_expenses WHERE group_id = :gid ORDER BY category ASC');
    $storedCategoriesStmt->execute([':gid' => $gastosGroupId]);
    foreach ($storedCategoriesStmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $storedCategory) {
        $storedCategory = mb_substr(trim((string) $storedCategory), 0, 80);
        if ($storedCategory !== '' && !in_array($storedCategory, $gastosStoredCategories, true)) {
            $gastosStoredCategories[] = $storedCategory;
        }
    }
    $gastosFilterCategories = $gastosConfiguredCategories !== []
        ? $gastosConfiguredCategories
        : ['General', 'Software', 'Marketing', 'Viajes', 'Material', 'Servicios', 'Personal', 'Impuestos', 'Otros'];
    foreach ($gastosStoredCategories as $storedCategory) {
        if (!in_array($storedCategory, $gastosFilterCategories, true)) {
            $gastosFilterCategories[] = $storedCategory;
        }
    }
    if ($gastosCategoryFilter !== 'all') {
        $canonicalCategory = null;
        foreach ($gastosFilterCategories as $filterCategory) {
            if (mb_strtolower($filterCategory) === mb_strtolower($gastosCategoryFilter)) {
                $canonicalCategory = $filterCategory;
                break;
            }
        }
        $gastosCategoryFilter = $canonicalCategory ?? 'all';
    }

    $gastosWhereSql = ' WHERE e.group_id = :gid';
    $gastosWhereParams = [':gid' => $gastosGroupId];
    if ($gastosDateFrom !== '') {
        $gastosWhereSql .= ' AND e.expense_date >= :expense_from';
        $gastosWhereParams[':expense_from'] = $gastosDateFrom;
    }
    if ($gastosDateTo !== '') {
        $gastosWhereSql .= ' AND e.expense_date < :expense_to';
        $gastosWhereParams[':expense_to'] = $gastosDateTo;
    }
    if ($gastosMode === 'list') {
        if ($gastosSearch !== '') {
            $gastosWhereSql .= ' AND (
                LOWER(COALESCE(e.title, \'\')) LIKE LOWER(:expense_search_title)
                OR LOWER(COALESCE(e.description, \'\')) LIKE LOWER(:expense_search_description)
                OR LOWER(COALESCE(e.category, \'\')) LIKE LOWER(:expense_search_category)
                OR LOWER(COALESCE(e.tags_json, \'\')) LIKE LOWER(:expense_search_tags)
                OR LOWER(COALESCE(c.name, \'\')) LIKE LOWER(:expense_search_client)
                OR LOWER(COALESCE(p.name, \'\')) LIKE LOWER(:expense_search_prospect)
            )';
            foreach (['title', 'description', 'category', 'tags', 'client', 'prospect'] as $gastosSearchField) {
                $gastosWhereParams[':expense_search_' . $gastosSearchField] = '%' . $gastosSearch . '%';
            }
        }
        if ($gastosCategoryFilter !== '' && $gastosCategoryFilter !== 'all') {
            $gastosWhereSql .= ' AND LOWER(COALESCE(e.category, \'General\')) = LOWER(:expense_category)';
            $gastosWhereParams[':expense_category'] = $gastosCategoryFilter;
        }
        if ($gastosTagFilter !== '') {
            $encodedTag = json_encode($gastosTagFilter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $gastosWhereSql .= ' AND LOWER(COALESCE(e.tags_json, \'\')) LIKE LOWER(:expense_tag)';
            $gastosWhereParams[':expense_tag'] = '%' . ($encodedTag !== false ? $encodedTag : $gastosTagFilter) . '%';
        }
        if ($gastosRelationFilter === 'linked') {
            $gastosWhereSql .= ' AND (e.client_id IS NOT NULL OR e.prospect_id IS NOT NULL)';
        } elseif ($gastosRelationFilter === 'client') {
            $gastosWhereSql .= ' AND e.client_id IS NOT NULL';
        } elseif ($gastosRelationFilter === 'prospect') {
            $gastosWhereSql .= ' AND e.prospect_id IS NOT NULL';
        } elseif ($gastosRelationFilter === 'none') {
            $gastosWhereSql .= ' AND e.client_id IS NULL AND e.prospect_id IS NULL';
        }
    } elseif ($gastosLinkedFilter) {
        $gastosWhereSql .= ' AND (e.client_id IS NOT NULL OR e.prospect_id IS NOT NULL)';
    }
    $gastosJoinSql = '
        LEFT JOIN clients c ON c.id = e.client_id
        LEFT JOIN prospects p ON p.id = e.prospect_id';
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM core_expenses e' . $gastosJoinSql . $gastosWhereSql);
    $countStmt->execute($gastosWhereParams);
    $gastosTotalRows = (int) $countStmt->fetchColumn();
    $gastosPages = max(1, (int) ceil($gastosTotalRows / $gastosPerPage));
    $gastosPage = min($gastosPage, $gastosPages);
    $expenseLimitSql = $gastosMode === 'list' ? ' LIMIT :limit OFFSET :offset' : ' LIMIT 300';
    $gastosOrderSql = match ($gastosSort) {
        'date_asc' => 'e.expense_date ASC, e.id ASC',
        'amount_desc' => 'e.amount DESC, e.id DESC',
        'amount_asc' => 'e.amount ASC, e.id ASC',
        'title_asc' => 'e.title ASC, e.id DESC',
        'id_desc' => 'e.id DESC',
        default => 'e.expense_date DESC, e.id DESC',
    };
    $expensesStmt = $pdo->prepare('
        SELECT e.*, c.name AS client_name, p.name AS prospect_name, u.name AS creator_name
        FROM core_expenses e
        ' . $gastosJoinSql . '
        LEFT JOIN users u ON u.id = e.created_by_user_id
        ' . $gastosWhereSql . '
        ORDER BY ' . ($gastosMode === 'list' ? $gastosOrderSql : 'e.expense_date DESC, e.id DESC') . $expenseLimitSql);
    if ($gastosMode === 'list') {
        foreach ($gastosWhereParams as $gastosParamKey => $gastosParamValue) {
            $expensesStmt->bindValue($gastosParamKey, $gastosParamValue, is_int($gastosParamValue) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $expensesStmt->bindValue(':limit', $gastosPerPage, PDO::PARAM_INT);
        $expensesStmt->bindValue(':offset', ($gastosPage - 1) * $gastosPerPage, PDO::PARAM_INT);
        $expensesStmt->execute();
    } else {
        $expensesStmt->execute($gastosWhereParams);
    }
    $gastosRows = $expensesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $gastosAggregateStmt = $pdo->prepare('
        SELECT
            COALESCE(SUM(CASE WHEN e.expense_date >= :month_from THEN e.amount ELSE 0 END), 0) AS month_total,
            COALESCE(SUM(CASE WHEN e.expense_date >= :thirty_from THEN e.amount ELSE 0 END), 0) AS thirty_days_total,
            COALESCE(SUM(CASE WHEN e.client_id IS NOT NULL OR e.prospect_id IS NOT NULL THEN 1 ELSE 0 END), 0) AS linked_total
        FROM core_expenses e
        WHERE e.group_id = :aggregate_gid
    ');
    $gastosAggregateStmt->execute([
        ':month_from' => date('Y-m-01'),
        ':thirty_from' => date('Y-m-d', strtotime('-30 days')),
        ':aggregate_gid' => $gastosGroupId,
    ]);
    $gastosAggregate = $gastosAggregateStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $gastosTotals['month'] = (float) ($gastosAggregate['month_total'] ?? 0);
    $gastosTotals['thirty_days'] = (float) ($gastosAggregate['thirty_days_total'] ?? 0);
    $gastosTotals['count'] = $gastosTotalRows;
    $gastosTotals['linked'] = (int) ($gastosAggregate['linked_total'] ?? 0);

    try {
        $clientsStmt = $pdo->prepare('SELECT id, name FROM clients WHERE group_id = :gid ORDER BY name ASC LIMIT 500');
        $clientsStmt->execute([':gid' => $gastosGroupId]);
    } catch (Throwable $e) {
        $clientsStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500');
    }
    $gastosClients = $clientsStmt ? ($clientsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    try {
        $prospectsStmt = $pdo->prepare('SELECT id, name FROM prospects WHERE group_id = :gid ORDER BY name ASC LIMIT 500');
        $prospectsStmt->execute([':gid' => $gastosGroupId]);
    } catch (Throwable $e) {
        $prospectsStmt = $pdo->query('SELECT id, name FROM prospects ORDER BY name ASC LIMIT 500');
    }
    $gastosProspects = $prospectsStmt ? ($prospectsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    ?>
    <div class="rounded-xl border border-red-500/20 bg-red-500/10 p-5 text-sm font-semibold text-red-600">
        No se pudo cargar Gastos. Comprueba que la migración <code>20260718_000120_add_core_expenses.sql</code> se haya aplicado.
    </div>
    <?php return;
}

$gastosTrendDates = [];
$gastosTrendTotals = [];
for ($gastosDayOffset = 13; $gastosDayOffset >= 0; $gastosDayOffset--) {
    $gastosTrendDate = date('Y-m-d', strtotime('-' . $gastosDayOffset . ' days'));
    $gastosTrendDates[] = $gastosTrendDate;
    $gastosTrendTotals[$gastosTrendDate] = 0.0;
}
foreach ($gastosRows as $gastosRow) {
    $amount = (float) ($gastosRow['amount'] ?? 0);
    $gastosTotals['count']++;
    if ((string) ($gastosRow['expense_date'] ?? '') >= date('Y-m-01')) {
        $gastosTotals['month'] += $amount;
    }
    if ((string) ($gastosRow['expense_date'] ?? '') >= date('Y-m-d', strtotime('-30 days'))) {
        $gastosTotals['thirty_days'] += $amount;
    }
    if ((int) ($gastosRow['client_id'] ?? 0) > 0 || (int) ($gastosRow['prospect_id'] ?? 0) > 0) {
        $gastosTotals['linked']++;
    }
    $category = trim((string) ($gastosRow['category'] ?? 'General')) ?: 'General';
    $gastosCategories[$category] = ($gastosCategories[$category] ?? 0.0) + $amount;
    $expenseDate = (string) ($gastosRow['expense_date'] ?? '');
    if (array_key_exists($expenseDate, $gastosTrendTotals)) {
        $gastosTrendTotals[$expenseDate] += $amount;
    }
}
arsort($gastosCategories, SORT_NUMERIC);
$gastosFormat = static fn (float $amount, string $currency = 'EUR'): string => number_format($amount, 2, ',', '.') . ' ' . ($currency !== '' ? $currency : 'EUR');
$gastosCategoryOptions = $gastosFilterCategories;
$gastosComposerCategoryOptions = $gastosCategoryOptions;
if (!in_array('General', $gastosComposerCategoryOptions, true)) {
    array_unshift($gastosComposerCategoryOptions, 'General');
}
$gastosComposerExpenseId = $gastosMode === 'composer' ? max(0, (int) ($_GET['expense_id'] ?? 0)) : 0;
$gastosComposerPayload = [];
if ($gastosComposerExpenseId > 0 && $gastosCanEdit) {
    $gastosComposerStmt = $pdo->prepare('SELECT id, title, category, amount, currency, expense_date, client_id, prospect_id, tags_json FROM core_expenses WHERE id = :id AND group_id = :group_id LIMIT 1');
    $gastosComposerStmt->execute([':id' => $gastosComposerExpenseId, ':group_id' => $gastosGroupId]);
    $gastosComposerExpense = $gastosComposerStmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($gastosComposerExpense)) {
        $gastosComposerLinesStmt = $pdo->prepare('SELECT title, category, amount, currency FROM core_expense_lines WHERE expense_id = :expense_id ORDER BY position, id');
        $gastosComposerLinesStmt->execute([':expense_id' => $gastosComposerExpenseId]);
        $gastosComposerPayload = [
            'id' => $gastosComposerExpenseId,
            'expense_date' => (string) $gastosComposerExpense['expense_date'],
            'client_id' => (int) ($gastosComposerExpense['client_id'] ?? 0),
            'prospect_id' => (int) ($gastosComposerExpense['prospect_id'] ?? 0),
            'tags' => implode(', ', is_array($gastosTags = json_decode((string) ($gastosComposerExpense['tags_json'] ?? ''), true)) ? $gastosTags : []),
            'lines' => $gastosComposerLinesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [[
                'title' => (string) $gastosComposerExpense['title'],
                'category' => (string) ($gastosComposerExpense['category'] ?: 'General'),
                'amount' => (float) $gastosComposerExpense['amount'],
                'currency' => (string) ($gastosComposerExpense['currency'] ?: 'EUR'),
            ]],
        ];
    } else {
        $gastosComposerExpenseId = 0;
    }
}
$gastosCategoryChartConfig = [
    'chart' => ['type' => 'donut', 'height' => 260],
    'series' => [array_values(array_map('floatval', array_slice($gastosCategories, 0, 6, true)))],
    'labels' => array_keys(array_slice($gastosCategories, 0, 6, true)),
    // Seis categorias de gasto no son seis estados: rampa de un solo matiz.
    'colors' => ['ramp'],
];
$gastosTrendChartConfig = [
    'chart' => ['type' => 'bar', 'height' => 260],
    'series' => [['name' => 'Gasto', 'data' => array_values($gastosTrendTotals)]],
    'xaxis' => ['categories' => array_map(static fn (string $date): string => date('d/m', strtotime($date)), $gastosTrendDates)],
    'colors' => ['accent'],
];

// ---------------------------------------------------------------------------
// MD4-400: mini dashboard de área. Los mismos totales que alimentaban las
// cuatro anclas crudas del panel GridStack retirado (`gastos_dashboard`, 4
// grupos) alimentan ahora un catálogo `CoreKpiCard` de cuatro bloques. El
// dominio conserva cálculo, formato y destino; el partial compartido sólo
// compone slots, editor y persistencia.
// ---------------------------------------------------------------------------
// Contexto que un bloque conserva al filtrar: cambiar de rango no puede
// perder la búsqueda, la categoría, la etiqueta, el orden ni el tamaño de
// página que la lista ya tiene aplicados. `expense_relation` queda fuera del
// contexto compartido porque es exactamente la dimensión que controla el
// bloque «Vinculados».
$gastosMiniContext = ['view' => 'gestion', 'section' => 'gastos', 'mode' => 'list'];
if ($gastosSearch !== '') {
    $gastosMiniContext['search'] = $gastosSearch;
}
if ($gastosCategoryFilter !== 'all') {
    $gastosMiniContext['expense_category'] = $gastosCategoryFilter;
}
if ($gastosTagFilter !== '') {
    $gastosMiniContext['expense_tag'] = $gastosTagFilter;
}
if ($gastosSort !== 'date_desc') {
    $gastosMiniContext['sort'] = $gastosSort;
}
if ($gastosPerPage !== 10) {
    $gastosMiniContext['per_page'] = (string) $gastosPerPage;
}
// `href` conserva el fallback HTML y `hx.pushUrl` deja una URL compartible y
// compatible con Atrás/Adelante, igual que cualquier filtro de la lista.
$gastosMiniCard = static function (string $id, string $label, string $value, string $tone, array $ownFilter) use ($gastosMiniContext): array {
    $query = http_build_query(array_merge($gastosMiniContext, $ownFilter));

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
$gastosMiniCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'este_mes' => ['label' => 'Este mes', 'card' => $gastosMiniCard('este_mes', 'Este mes', $gastosFormat((float) $gastosTotals['month']), 'neutral', ['expense_from' => date('Y-m-01'), 'expense_to' => date('Y-m-d', strtotime('+1 day'))])],
    'ultimos_30' => ['label' => 'Últimos 30 días', 'card' => $gastosMiniCard('ultimos_30', 'Últimos 30 días', $gastosFormat((float) $gastosTotals['thirty_days']), 'neutral', ['expense_from' => date('Y-m-d', strtotime('-30 days')), 'expense_to' => date('Y-m-d', strtotime('+1 day'))])],
    'registros' => ['label' => 'Registros', 'card' => $gastosMiniCard('registros', 'Registros', number_format((int) $gastosTotals['count'], 0, ',', '.'), 'neutral', [])],
    'vinculados' => ['label' => 'Vinculados', 'card' => $gastosMiniCard('vinculados', 'Vinculados', number_format((int) $gastosTotals['linked'], 0, ',', '.'), 'neutral', ['expense_linked' => '1'])],
];
// Catálogo de cuatro según el inventario del plan: no hay alternativas más
// allá de los cuatro bloques disponibles.
$gastosMiniDefaults = ['este_mes', 'ultimos_30', 'registros', 'vinculados'];

if ($gastosMode === 'list') {
    $gastosCategoryFilterOptions = ['all' => 'Todas las categorías'];
    foreach ($gastosCategoryOptions as $categoryOption) {
        $gastosCategoryFilterOptions[$categoryOption] = $categoryOption;
    }
    $gastosRelationFilterOptions = [
        'all' => 'Todas las relaciones',
        'linked' => 'Con relación',
        'client' => 'Cliente',
        'prospect' => 'Prospecto',
        'none' => 'Sin vincular',
    ];
    $coreListDefinition = new ListDefinition(
        'gastos',
        'Gastos',
        [
            // CRMUI-040: anchos reducidos (suma ~1130px -> ~940px) tras compactar celda de
            // concepto/relación y chips de etiquetas al mismo patrón que Tickets/Notas.
            new ListColumn('date', 'Fecha', static fn(array $row): string => '', headerClass: 'w-[90px]', sortValues: ['asc' => 'date_asc', 'desc' => 'date_desc']),
            new ListColumn('title', 'Concepto', static fn(array $row): string => '', headerClass: 'min-w-[190px]', sortValues: ['asc' => 'title_asc']),
            new ListColumn('category', 'Categoría', static fn(array $row): string => '', headerClass: 'min-w-[120px]'),
            new ListColumn('relation', 'Cliente / prospecto', static fn(array $row): string => '', headerClass: 'min-w-[150px]'),
            new ListColumn('tags', 'Etiquetas', static fn(array $row): string => '', headerClass: 'min-w-[140px]'),
            new ListColumn('amount', 'Importe', static fn(array $row): string => '', align: 'right', headerClass: 'w-[110px]', sortValues: ['asc' => 'amount_asc', 'desc' => 'amount_desc']),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right', headerClass: 'w-[140px]'),
        ],
        [
            new ListFilter('expense_category', 'Categoría', 'select', $gastosCategoryFilterOptions),
            new ListFilter('expense_relation', 'Relación', 'select', $gastosRelationFilterOptions),
            new ListFilter('expense_from', 'Desde', 'date'),
            new ListFilter('expense_to', 'Hasta', 'date'),
            new ListFilter('expense_tag', 'Etiqueta', 'text'),
        ],
        search: ListSearch::server(
            'search',
            'Buscar por concepto, detalle, categoría, etiqueta o relación...',
            ['expenses.title', 'expenses.description', 'expenses.category', 'expenses.tags', 'clients.name', 'prospects.name'],
            350
        ),
        sort: new ListSort($gastosSortOptions, 'date_desc'),
        pagination: ListPagination::paged([10, 25, 50, 100], 10),
        navigation: new ListNavigation(
            'router.php?view=gestion&section=gastos&mode=list',
            'admin.php?view=gestion&section=gastos&mode=list'
        ),
        surface: new ListSurface('gastos', 'gastos-grid-v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $gastosSearch,
        filters: [
            'expense_category' => $gastosCategoryFilter,
            'expense_relation' => $gastosRelationFilter,
            'expense_from' => $gastosDateFrom,
            'expense_to' => $gastosDateTo,
            'expense_tag' => $gastosTagFilter,
        ],
        sort: $gastosSort,
        page: $gastosPage,
        perPage: $gastosPerPage
    );
    $coreListResult = new ListResult(
        $gastosRows,
        $gastosTotalRows,
        'No hay gastos registrados con los filtros actuales.'
    );
    $gastosListUrlBuilder = new CoreListUrlBuilder($coreListDefinition, $coreListState);
}

// MD4-400: `$gastosMode` ya nunca vale 'dashboard' (se normaliza a 'list' al
// resolverlo). El panel GridStack (`gastos_dashboard`, 4 grupos) se retira;
// esta rama es ahora la única vista operativa.
?>
    <?php ob_start(); ?>
<?php if ($gastosCanEdit): ?><button type="button" data-expense-open-categories class="<?php echo ui_button_classes('secondary', 'md'); ?>">Categorías</button><?php endif; ?>
<?php if ($gastosMode === 'composer'): ?><button type="button" hx-get="router.php?view=gestion&section=gastos&mode=list" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=gastos&mode=list" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Volver al listado</button><?php elseif ($gastosCanCreate): ?><button type="button" hx-get="router.php?view=gestion&section=gastos&mode=composer" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=gastos&mode=composer" class="<?php echo ui_button_classes('primary', 'md'); ?>">+ Nuevo gasto</button><?php endif; ?>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = $gastosMode === 'composer' ? 'Borrador de gasto' : 'Gastos'; $moduleHeroDescription = $gastosMode === 'composer' ? 'Editor de líneas y contexto previo al registro del gasto.' : 'Bandeja de gastos operativos y relaciones comerciales.'; $moduleHeroSectionClass = 'mb-4'; $moduleHeroOnCanvas = true; include __DIR__ . '/module_hero.php'; ?>
    <?php if ($gastosMode === 'list'): ?>
    <?php
        // MD4-400: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="gastos"]`, porque el
        // compositor CoreList gobierna su propio interior. Scope nuevo
        // (`expenses_mini`) en vez de reutilizar `gastos_dashboard` (el scope
        // GridStack del panel retirado): esas filas describían la geometría de
        // cuatro widgets que ya no existen.
        $coreMiniDashboard = [
            'container_id' => 'gastos-mini-dashboard',
            'scope' => 'expenses_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Gastos',
            'catalog' => $gastosMiniCatalog,
            'default_ids' => $gastosMiniDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0)),
        ];
        include __DIR__ . '/core_mini_dashboard.php';
    ?>
    <?php
    $coreListFeedbackHtml = '';
    if ($gastosActionResult !== []) {
        ob_start();
        ?>
        <div class="rounded-xl border p-3 text-sm font-semibold <?php echo !empty($gastosActionResult['ok']) ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-700' : 'border-red-500/20 bg-red-500/10 text-red-600'; ?>" role="status"><?php echo s((string) (!empty($gastosActionResult['ok']) ? ($gastosActionResult['message'] ?? 'Operación completada.') : ($gastosActionResult['error'] ?? 'No se pudo completar la operación.'))); ?></div>
        <?php
        $coreListFeedbackHtml = trim((string) ob_get_clean());
    }
    ob_start();
    foreach ($gastosRows as $gastosRow):
            $tags = json_decode((string) ($gastosRow['tags_json'] ?? ''), true); $tags = is_array($tags) ? $tags : [];
            $clientId = (int) ($gastosRow['client_id'] ?? 0); $prospectId = (int) ($gastosRow['prospect_id'] ?? 0);
            $relationType = $clientId > 0 ? 'client' : ($prospectId > 0 ? 'prospect' : 'none');
            $relationName = $clientId > 0 ? (string) ($gastosRow['client_name'] ?? 'Cliente #' . $clientId) : ($prospectId > 0 ? (string) ($gastosRow['prospect_name'] ?? 'Prospecto #' . $prospectId) : 'Sin vincular');
            $relationUrl = $clientId > 0 ? 'router.php?view=clientes&modo=detalle&id=' . $clientId : ($prospectId > 0 ? 'router.php?view=prospectos&modo=detalle&id=' . $prospectId : '');
            $expenseLinesStmt = $pdo->prepare('SELECT title, category, amount, currency FROM core_expense_lines WHERE expense_id = :expense_id ORDER BY position, id');
            $expenseLinesStmt->execute([':expense_id' => (int) $gastosRow['id']]);
            $expenseLines = $expenseLinesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($expenseLines === []) {
                $expenseLines[] = ['title' => (string) $gastosRow['title'], 'category' => (string) ($gastosRow['category'] ?? 'General'), 'amount' => (float) $gastosRow['amount'], 'currency' => (string) ($gastosRow['currency'] ?? 'EUR')];
            } else {
                foreach ($expenseLines as &$expenseLine) {
                    if (trim((string) ($expenseLine['title'] ?? '')) === '') {
                        $expenseLine['title'] = (string) $gastosRow['title'];
                    }
                    if ((float) ($expenseLine['amount'] ?? 0) <= 0) {
                        $expenseLine['amount'] = (float) $gastosRow['amount'];
                    }
                    if (trim((string) ($expenseLine['category'] ?? '')) === '') {
                        $expenseLine['category'] = (string) ($gastosRow['category'] ?? 'General');
                    }
                    if (trim((string) ($expenseLine['currency'] ?? '')) === '') {
                        $expenseLine['currency'] = (string) ($gastosRow['currency'] ?? 'EUR');
                    }
                }
                unset($expenseLine);
            }
            $payload = ['id' => (int) $gastosRow['id'], 'tags' => implode(', ', $tags), 'expense_date' => (string) $gastosRow['expense_date'], 'client_id' => $clientId, 'prospect_id' => $prospectId, 'lines' => $expenseLines];
        ?>
            <tr class="group transition-colors hover:bg-secondary/[0.035]">
                <td data-core-list-column="date" class="whitespace-nowrap px-4 py-3"><span data-core-list-cell="identifier"><?php echo s((string) $gastosRow['expense_date']); ?></span></td>
                <td data-core-list-column="title" class="min-w-[190px] px-4 py-3"><div data-core-list-cell="meta"><p data-core-list-cell="primary"><?php echo s((string) $gastosRow['title']); ?></p><?php if (trim((string) ($gastosRow['description'] ?? '')) !== ''): ?><p data-core-list-cell="secondary" class="max-w-sm truncate"><?php echo s((string) $gastosRow['description']); ?></p><?php endif; ?></div></td>
                <td data-core-list-column="category" class="px-4 py-3"><span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) ($gastosRow['category'] ?? 'General')); ?></span></td>
                <td data-core-list-column="relation" class="min-w-[150px] px-4 py-3"><?php if ($relationUrl !== ''): ?><a hx-get="<?php echo s($relationUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s(str_replace('router.php?', 'admin.php?', $relationUrl)); ?>" class="text-sm font-semibold text-primary hover:text-tertiary" title="Abrir ficha relacionada" data-core-hover-card="1" data-hover-entity-type="<?php echo s($relationType); ?>" data-hover-entity-id="<?php echo $clientId > 0 ? $clientId : $prospectId; ?>"><?php echo s($relationName); ?></a><?php else: ?><span class="text-sm text-secondary">Sin vincular</span><?php endif; ?></td>
                <td data-core-list-column="tags" class="min-w-[140px] px-4 py-3">
                    <div class="flex flex-wrap gap-1">
                        <?php foreach (array_slice($tags, 0, 3) as $tag): ?>
                            <?php
                            $tagEndpoint = $gastosListUrlBuilder->endpoint(['expense_tag' => (string) $tag, 'page' => 1]);
                            $tagPushUrl = $gastosListUrlBuilder->pushUrl(['expense_tag' => (string) $tag, 'page' => 1]);
                            ?>
                            <a href="<?php echo s($tagPushUrl); ?>" hx-get="<?php echo s($tagEndpoint); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($tagPushUrl); ?>" class="rounded bg-secondary/10 px-2 py-0.5 text-[10px] font-semibold text-secondary transition hover:bg-tertiary/15 hover:text-tertiary">#<?php echo s((string) $tag); ?></a>
                        <?php endforeach; ?>
                        <?php if ($tags === []): ?><span class="text-xs text-secondary">Sin etiquetas</span><?php endif; ?>
                    </div>
                </td>
                <td data-core-list-column="amount" class="whitespace-nowrap px-4 py-3 text-right font-bold text-red-600">-<?php echo s($gastosFormat(abs((float) $gastosRow['amount']), (string) ($gastosRow['currency'] ?? 'EUR'))); ?></td>
                <td data-core-list-column="actions" class="whitespace-nowrap px-4 py-3"><div class="flex justify-end gap-1 opacity-100 transition-opacity duration-200 md:opacity-0 md:group-hover:opacity-100 md:group-focus-within:opacity-100"><button type="button" data-expense-pdf data-expense-pdf-payload="<?php echo s((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" title="Descargar PDF" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"><i data-lucide="file-down" class="h-4 w-4"></i></button><?php if ($gastosCanViewMedia): ?><button type="button" data-expense-open-files="<?php echo (int) $gastosRow['id']; ?>" title="Ver archivos" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"><i data-lucide="paperclip" class="h-4 w-4"></i></button><?php endif; ?><?php if ($gastosCanEdit): ?><button type="button" hx-get="router.php?view=gestion&section=gastos&mode=composer&expense_id=<?php echo (int) $gastosRow['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=gastos&mode=composer&expense_id=<?php echo (int) $gastosRow['id']; ?>" title="Editar gasto" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"><i data-lucide="pencil" class="h-4 w-4"></i></button><?php endif; ?><?php if ($gastosCanDelete): ?><form hx-post="router.php?view=gestion&section=gastos&mode=list&action=delete_expense" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este gasto?" class="inline"><input type="hidden" name="id" value="<?php echo (int) $gastosRow['id']; ?>"><button type="submit" title="Eliminar gasto" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form><?php endif; ?></div></td>
            </tr>
    <?php endforeach; $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Categoría</span>
                <select name="expense_category" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($gastosCategoryFilterOptions as $filterValue => $filterLabel): ?>
                        <option value="<?php echo s((string) $filterValue); ?>" <?php echo $gastosCategoryFilter === $filterValue ? 'selected' : ''; ?>><?php echo s((string) $filterLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Relación</span>
                <select name="expense_relation" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($gastosRelationFilterOptions as $filterValue => $filterLabel): ?>
                        <option value="<?php echo s($filterValue); ?>" <?php echo $gastosRelationFilter === $filterValue ? 'selected' : ''; ?>><?php echo s($filterLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Etiqueta</span>
                <input type="text" name="expense_tag" value="<?php echo s($gastosTagFilter); ?>" placeholder="Ej. mensual" class="mt-1 <?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Desde</span>
                <input type="date" name="expense_from" value="<?php echo s($gastosDateFrom); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Hasta (sin incluir)</span>
                <input type="date" name="expense_to" value="<?php echo s($gastosDateTo); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
            </label>
        </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php
    // CRMUI-040: sin min-w de tabla; el ancho mínimo real ya lo fijan las columnas (ver ListColumn),
    // que suman ~940px tras compactar concepto/relación/etiquetas y chip de categoría.
    $coreListTableClass = 'w-full text-left border-collapse';
    $coreListTableBodyClass = 'divide-y divide-secondary/10 bg-surface';
    $coreListTableBodyAttributes = ['data-expense-table-body' => '1'];
    include __DIR__ . '/core_list_complete.php';
    ?>
    <?php endif; ?>

<?php if ($gastosMode === 'composer'): ?>
<section id="expense-composer-dialog" data-core-decision-surface="composer" x-data="{ optionsOpen: false }" @expense-composer-reset="optionsOpen = false" class="relative min-w-0 rounded-xl border border-secondary/15 bg-surface text-primary shadow-sm">
    <form id="expense-composer-form" hx-post="router.php?view=gestion&section=gastos&mode=list&action=save_expenses" hx-target="#main-content" hx-swap="innerHTML" class="p-5">
        <input type="hidden" name="lines_json" value="">
        <input type="hidden" name="draft_expense_id" value="">
        <div class="mb-5 flex flex-col gap-2 md:flex-row md:items-end md:justify-between"><div><p class="label-mono text-[10px] uppercase text-secondary">Gestión</p><h3 class="mt-1 text-xl font-display font-bold"><?php echo $gastosComposerExpenseId > 0 ? 'Editar gasto' : 'Nuevo gasto'; ?></h3><p class="mt-1 text-sm text-secondary">Empieza por las líneas; los datos de contexto son opcionales.</p></div><div class="flex flex-wrap gap-2"><?php if ($gastosCanUploadMedia): ?><button type="button" data-expense-open-draft-files class="h-9 rounded-md border border-secondary/20 bg-surface px-3 text-xs font-bold uppercase tracking-wide">Archivos</button><?php endif; ?><button type="button" @click="optionsOpen = !optionsOpen; $nextTick(() => window.CoreSelect?.mount($el.closest('#expense-composer-dialog')))" class="h-9 rounded-md border border-secondary/20 bg-surface px-3 text-xs font-bold uppercase tracking-wide" x-text="optionsOpen ? 'Cerrar opciones' : 'Opciones'">Opciones</button><button type="button" data-expense-open-preview class="h-9 rounded-md border border-secondary/20 bg-surface px-3 text-xs font-bold uppercase tracking-wide">Vista previa</button><button type="button" hx-get="router.php?view=gestion&section=gastos&mode=list" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=gastos&mode=list" class="<?php echo ui_button_classes('secondary', 'md', true); ?>"><i data-lucide="x" class="h-4 w-4"></i></button></div></div>
        <div class="grid gap-3 rounded-xl border border-secondary/10 bg-neutral/35 p-4 md:grid-cols-[220px_minmax(0,1fr)]"><label class="text-xs font-semibold">Fecha del gasto<input name="expense_date" type="text" required value="<?php echo s(date('Y-m-d')); ?>" data-core-datepicker data-core-datepicker-append-to="#expense-composer-dialog" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 block <?php echo ui_field_classes('text'); ?>"></label><p class="self-end pb-2 text-sm text-secondary">La fecha se aplicará a todas las líneas de este registro.</p></div>
        <div x-cloak x-show="optionsOpen" x-transition class="mt-4 grid gap-3 rounded-xl border border-secondary/10 bg-neutral/35 p-4 md:grid-cols-3"><label class="text-xs font-semibold">Cliente<select name="client_id" data-core-select data-core-select-placeholder="Buscar cliente" data-core-select-options-count="12" class="mt-1 block <?php echo ui_field_classes('select'); ?>"><option value="">Sin cliente</option><?php foreach ($gastosClients as $client): ?><option value="<?php echo (int) $client['id']; ?>"><?php echo s((string) $client['name']); ?></option><?php endforeach; ?></select></label><label class="text-xs font-semibold">Prospecto<select name="prospect_id" data-core-select data-core-select-placeholder="Buscar prospecto" data-core-select-options-count="12" class="mt-1 block <?php echo ui_field_classes('select'); ?>"><option value="">Sin prospecto</option><?php foreach ($gastosProspects as $prospect): ?><option value="<?php echo (int) $prospect['id']; ?>"><?php echo s((string) $prospect['name']); ?></option><?php endforeach; ?></select></label><label class="text-xs font-semibold">Etiquetas<input name="tags" placeholder="proveedor, mensual" class="mt-1 block <?php echo ui_field_classes('text'); ?>"></label></div>
        <div class="mt-4 overflow-x-auto rounded-xl border border-secondary/10 bg-surface"><div class="flex items-center justify-between border-b border-secondary/10 bg-neutral/30 px-4 py-3"><div><p class="label-mono text-[10px] text-secondary">Líneas de gasto</p><p class="text-sm text-secondary">Concepto, categoría e importe por cada movimiento.</p></div><button type="button" data-expense-add-line class="h-9 rounded-md border border-secondary/20 bg-surface px-3 text-xs font-bold uppercase tracking-wide">+ Línea</button></div><table class="w-full min-w-[720px] text-sm"><thead class="bg-neutral/50 label-mono text-[10px] uppercase text-secondary"><tr><th class="px-3 py-3 text-left">Concepto</th><th class="px-3 py-3 text-left">Categoría</th><th class="px-3 py-3 text-right">Importe</th><th class="px-3 py-3 text-left">Moneda</th><th class="px-3 py-3"></th></tr></thead><tbody data-expense-composer-lines></tbody></table></div>
        <div class="mt-3 flex items-center justify-end gap-3"><p data-expense-composer-total class="text-sm font-semibold text-primary">Total: 0,00 EUR</p></div>
        <div class="mt-5 flex justify-end gap-2"><button type="button" hx-get="router.php?view=gestion&section=gastos&mode=list" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=gastos&mode=list" class="h-10 rounded-md border border-secondary/20 px-4 text-xs font-bold uppercase tracking-wide">Cancelar</button><button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar gastos</button></div>
    </form>
</section>
<?php
$coreDocumentPreviewId = 'expense-quick-preview';
$coreDocumentPreviewTitleHtml = '<p class="core-pines-modal__eyebrow">Vista previa</p><h3 id="expense-quick-preview-title" class="core-pines-modal__title">Resumen del gasto</h3>';
ob_start();
?>
<div class="grid gap-3 md:grid-cols-2"><section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[10px] text-secondary">REGISTRO</p><p data-expense-preview-date class="mt-1 font-semibold">Fecha pendiente</p><p data-expense-preview-count class="text-sm text-secondary">0 movimientos</p></section><section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[10px] text-secondary">RELACIÓN</p><p data-expense-preview-recipient class="mt-1 font-semibold">Sin ficha vinculada</p><p data-expense-preview-relation class="text-sm text-secondary">Sin cliente ni prospecto</p><p data-expense-preview-tags class="mt-1 text-sm text-secondary"></p></section></div>
<div class="mt-5 overflow-x-auto"><table class="w-full min-w-[560px] text-sm"><thead class="border-b border-secondary/15 text-left label-mono text-[10px] uppercase text-secondary"><tr><th class="pb-3">Concepto</th><th class="pb-3">Categoría</th><th class="pb-3 text-right">Importe</th></tr></thead><tbody data-expense-preview-lines></tbody></table></div>
<dl class="ml-auto mt-5 max-w-sm space-y-2 text-sm"><div class="flex justify-between gap-5"><dt>Movimientos</dt><dd data-expense-preview-count-total>0</dd></div><div class="flex justify-between gap-5 border-t border-secondary/15 pt-2 text-base font-bold"><dt>Total</dt><dd data-expense-preview-total class="text-tertiary">0,00 EUR</dd></div></dl>
<?php
$coreDocumentPreviewContentHtml = trim((string) ob_get_clean());
include __DIR__ . '/core_document_quick_preview.php';
?>
<?php endif; ?>

<div id="expense-categories-dialog" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="expense-categories-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Configuración de gastos</p>
                    <h3 id="expense-categories-title" class="core-pines-modal__title">Gestionar categorías</h3>
                    <p class="core-pines-modal__description">Define las categorías disponibles para registrar nuevos gastos.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar gestión de categorías"><i data-lucide="x" class="h-4 w-4"></i></button>
            </header>
            <form x-data='{ categories: <?php echo s((string) json_encode(array_values($gastosCategoryOptions), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>, newCategory: "", addCategory() { const name = this.newCategory.trim(); if (!name || this.categories.some(category => category.toLowerCase() === name.toLowerCase())) return; this.categories.push(name); this.newCategory = ""; }, removeCategory(index) { if (this.categories.length > 1) this.categories.splice(index, 1); } }' hx-post="router.php?view=gestion&section=gastos&mode=list&action=save_expense_categories" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                <div class="core-pines-modal__body">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_auto] sm:items-end"><label class="text-xs font-semibold">Nueva categoría<input x-model="newCategory" @keydown.enter.prevent="addCategory()" type="text" maxlength="80" placeholder="Ej. Suministros" class="core-pines-modal__input mt-1 block <?php echo ui_field_classes('text'); ?>"></label><button type="button" @click="addCategory()" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Crear</button></div>
                    <input type="hidden" name="categories" :value="categories.join('\n')">
                    <div class="grid gap-2">
                        <template x-for="(category, index) in categories" :key="index">
                            <div class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2 rounded-md border border-secondary/20 bg-neutral/20 px-3 py-2"><span class="inline-flex rounded-full px-2 py-1 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>" x-text="category"></span><input x-model="categories[index]" type="text" maxlength="80" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"><button type="button" @click="removeCategory(index)" :disabled="categories.length === 1" class="<?php echo ui_button_classes('danger', 'md', true); ?>" aria-label="Eliminar categoría">×</button></div>
                        </template>
                    </div>
                    <p class="text-xs text-secondary">Los gastos ya registrados conservan su categoría histórica aunque retires una categoría disponible.</p>
                </div>
                <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar categorías</button></footer>
            </form>
        </section>
    </div>
</div>

<?php include __DIR__ . '/media_picker_modal.php'; ?>

<script>
(function () {
    var composerInitialPayload = <?php echo json_encode($gastosMode === 'composer' ? $gastosComposerPayload : null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    if (window.__crmExpensesUiMounted) {
        if (composerInitialPayload !== null && typeof window.__crmExpensesOpenComposer === 'function') {
            window.setTimeout(function () { window.__crmExpensesOpenComposer(composerInitialPayload); }, 0);
        }
        return;
    }
    window.__crmExpensesUiMounted = true;
    var reopenComposerAfterFiles = false;
    var composerCategoryOptions = <?php echo json_encode(array_values($gastosComposerCategoryOptions), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    function setSelectValue(field, value) {
        if (!(field instanceof HTMLSelectElement)) return;
        if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') window.CoreSelect.setValue(field, value);
        else field.value = value;
    }
    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (character) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[character]; });
    }
    function composerCategoryOptionsHtml(selectedCategory) {
        var selected = String(selectedCategory || 'General').trim() || 'General';
        var options = composerCategoryOptions.slice();
        if (options.indexOf(selected) === -1) options.push(selected);
        return options.map(function (category) {
            var value = String(category || '').trim();
            if (!value) return '';
            var escaped = escapeHtml(value);
            return '<option value="' + escaped + '"' + (value === selected ? ' selected' : '') + '>' + escaped + '</option>';
        }).join('');
    }
    function composerLine(selectedCategory) {
        return '<tr class="border-t border-secondary/10" data-expense-composer-line><td class="px-3 py-2"><input name="line_title[]" data-expense-line-title required maxlength="190" placeholder="Concepto del gasto" class="<?php echo ui_field_classes('text'); ?>"></td><td class="px-3 py-2"><select name="line_category[]" data-expense-line-category class="<?php echo ui_field_classes('select'); ?>">' + composerCategoryOptionsHtml(selectedCategory) + '</select></td><td class="px-3 py-2"><input name="line_amount[]" data-expense-line-amount type="number" required min="0.01" step="0.01" value="" placeholder="0,00" class="text-right <?php echo ui_field_classes('text'); ?>"></td><td class="px-3 py-2"><select name="line_currency[]" data-expense-line-currency class="<?php echo ui_field_classes('select'); ?>"><option value="EUR">EUR</option><option value="USD">USD</option><option value="GBP">GBP</option></select></td><td class="px-3 py-2 text-right"><button type="button" data-expense-remove-line class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" aria-label="Eliminar línea"><i data-lucide="trash-2" class="h-4 w-4"></i></button></td></tr>';
    }
    function appendComposerLine(selectedCategory) {
        var lines = document.querySelector('#expense-composer-dialog [data-expense-composer-lines]');
        if (!lines) return null;
        lines.insertAdjacentHTML('beforeend', composerLine(selectedCategory || 'General'));
        var next = lines.lastElementChild;
        bindComposerLineEnter(next);
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(next);
        if (next) { var nextTitle = next.querySelector('[data-expense-line-title]'); if (nextTitle) nextTitle.focus(); }
        updateComposerTotal();
        if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.8 } });
        return next;
    }
    function bindComposerLineEnter(row) {
        if (!row || !row.querySelectorAll) return;
        row.querySelectorAll('input, select').forEach(function (field) {
            if (field.dataset.expenseEnterBound === '1') return;
            field.dataset.expenseEnterBound = '1';
            field.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter' || event.isComposing) return;
                event.preventDefault();
                var category = (row.querySelector('[data-expense-line-category]') || {}).value || 'General';
                appendComposerLine(category);
            });
        });
    }
    function updateComposerTotal() {
        var dialog = document.getElementById('expense-composer-dialog'); if (!dialog) return;
        var total = 0; var currency = 'EUR';
        dialog.querySelectorAll('[data-expense-composer-line]').forEach(function (row) { total += Number((row.querySelector('[data-expense-line-amount]') || {}).value || 0); currency = String((row.querySelector('[data-expense-line-currency]') || {}).value || currency); });
        var totalText = 'Total: ' + total.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + currency;
        dialog.querySelectorAll('[data-expense-composer-total]').forEach(function (target) { target.textContent = totalText; });
        var count = dialog.querySelector('[data-expense-composer-count]'); if (count) count.textContent = String(dialog.querySelectorAll('[data-expense-composer-line]').length);
    }
    function openExpenseQuickPreview() {
        var composer = document.getElementById('expense-composer-dialog');
        var modal = document.getElementById('expense-quick-preview');
        var form = document.getElementById('expense-composer-form');
        if (!composer || !modal || !form || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
        var totals = {};
        var rows = [];
        composer.querySelectorAll('[data-expense-composer-line]').forEach(function (row) {
            var title = String((row.querySelector('[data-expense-line-title]') || {}).value || '').trim();
            var category = String((row.querySelector('[data-expense-line-category]') || {}).value || 'General').trim();
            var amount = Math.max(0, Number((row.querySelector('[data-expense-line-amount]') || {}).value || 0));
            var currency = String((row.querySelector('[data-expense-line-currency]') || {}).value || 'EUR').trim() || 'EUR';
            if (!title && amount <= 0) return;
            rows.push({ title: title || 'Sin concepto', category: category, amount: amount, currency: currency });
            totals[currency] = (totals[currency] || 0) + amount;
        });
        var lineTarget = modal.querySelector('[data-expense-preview-lines]');
        if (lineTarget) {
            lineTarget.replaceChildren();
            rows.forEach(function (line) {
                var tr = document.createElement('tr'); tr.className = 'border-b border-secondary/10';
                [line.title, line.category, line.amount.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + line.currency].forEach(function (value, index) {
                    var td = document.createElement('td'); td.className = 'py-3' + (index === 2 ? ' text-right font-semibold' : ''); td.textContent = value; tr.appendChild(td);
                });
                lineTarget.appendChild(tr);
            });
            if (!rows.length) { var empty = document.createElement('tr'); var cell = document.createElement('td'); cell.colSpan = 3; cell.className = 'py-4 text-secondary'; cell.textContent = 'Sin movimientos todavía.'; empty.appendChild(cell); lineTarget.appendChild(empty); }
        }
        var date = String((form.elements.expense_date || {}).value || '').trim();
        var client = form.elements.client_id instanceof HTMLSelectElement ? form.elements.client_id : null;
        var prospect = form.elements.prospect_id instanceof HTMLSelectElement ? form.elements.prospect_id : null;
        var relation = client && client.value ? { type: 'Cliente', option: client.selectedOptions[0] } : (prospect && prospect.value ? { type: 'Prospecto', option: prospect.selectedOptions[0] } : null);
        var totalText = Object.keys(totals).map(function (currency) { return totals[currency].toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + currency; }).join(' · ') || '0,00 EUR';
        var values = {
            '[data-expense-preview-date]': date || 'Fecha pendiente',
            '[data-expense-preview-count]': rows.length + (rows.length === 1 ? ' movimiento' : ' movimientos'),
            '[data-expense-preview-recipient]': relation && relation.option ? relation.option.textContent.trim() : 'Sin ficha vinculada',
            '[data-expense-preview-relation]': relation ? relation.type + ' vinculado' : 'Sin cliente ni prospecto',
            '[data-expense-preview-tags]': String((form.elements.tags || {}).value || '').trim(),
            '[data-expense-preview-count-total]': String(rows.length),
            '[data-expense-preview-total]': totalText
        };
        Object.keys(values).forEach(function (selector) { var target = modal.querySelector(selector); if (target) target.textContent = values[selector]; });
        window.CorePines.openModal(modal);
    }
    function openComposer(payload) {
        var dialog = document.getElementById('expense-composer-dialog'); if (!dialog) return;
        var lines = dialog.querySelector('[data-expense-composer-lines]'); if (!lines) return;
        payload = payload || {};
        var expenseLines = Array.isArray(payload.lines) && payload.lines.length ? payload.lines : [{}];
        lines.innerHTML = expenseLines.map(function (line) {
            var row = document.createElement('tbody'); row.innerHTML = composerLine(line.category);
            var item = row.firstElementChild;
            ['title', 'category', 'amount', 'currency'].forEach(function (key) { var field = item.querySelector('[data-expense-line-' + key + ']'); if (field && line[key] != null) field.value = line[key]; });
            return item.outerHTML;
        }).join('');
        lines.querySelectorAll('[data-expense-composer-line]').forEach(function (item, index) {
            var line = expenseLines[index] || {};
            ['title', 'category', 'amount', 'currency'].forEach(function (key) {
                var field = item.querySelector('[data-expense-line-' + key + ']');
                if (field && line[key] != null) field.value = line[key];
            });
        });
        if (dialog.querySelector('[name="draft_expense_id"]')) dialog.querySelector('[name="draft_expense_id"]').value = payload.id || '';
        var composerForm = document.getElementById('expense-composer-form');
        ['expense_date', 'tags', 'client_id', 'prospect_id'].forEach(function (key) { if (composerForm) { var field = composerForm.elements[key]; if (field && payload[key] != null) field.value = payload[key]; } });
        lines.querySelectorAll('[data-expense-composer-line]').forEach(bindComposerLineEnter);
        dialog.dispatchEvent(new Event('expense-composer-reset'));
        updateComposerTotal();
        if (dialog instanceof HTMLDialogElement && !dialog.open) dialog.showModal();
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(dialog);
        if (window.CoreDatepicker && typeof window.CoreDatepicker.mount === 'function') window.CoreDatepicker.mount(dialog);
        if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.8 } });
    }
    window.__crmExpensesOpenComposer = openComposer;
    function openExpenseFiles(expenseId) {
        expenseId = Number(expenseId || 0);
        if (expenseId <= 0) return;
        if (typeof window.coreOpenMediaPicker === 'function') {
            var composer = document.getElementById('expense-composer-dialog');
            if (composer instanceof HTMLDialogElement && composer.open) composer.close();
            window.coreOpenMediaPicker({ entityType: 'expense', entityId: expenseId, lockContext: true, targetLabel: 'Archivos del gasto #' + expenseId });
            return;
        }
        window.open('elfinder_host.php?entity_type=expense&entity_id=' + encodeURIComponent(expenseId) + '&lock_context=1', '_blank', 'noopener');
    }
    async function createDraftAndOpenFiles() {
        var dialog = document.getElementById('expense-composer-dialog');
        var form = document.getElementById('expense-composer-form');
        if (!dialog || !form) return;
        var rows = dialog.querySelectorAll('[data-expense-composer-line]');
        if (rows.length !== 1) { alert('Para adjuntar archivos antes de guardar, deja una sola línea de gasto.'); return; }
        var row = rows[0];
        var title = String((row.querySelector('[data-expense-line-title]') || {}).value || '').trim();
        var amount = Number((row.querySelector('[data-expense-line-amount]') || {}).value || 0);
        if (!title || amount <= 0) { alert('Indica concepto e importe antes de añadir archivos.'); return; }
        var draftIdField = form.querySelector('[name="draft_expense_id"]');
        var draftId = Number((draftIdField || {}).value || 0);
        if (draftId > 0) { openExpenseFiles(draftId); return; }
        var body = new FormData();
        body.append('title', title); body.append('amount', String(amount));
        body.append('category', String((row.querySelector('[data-expense-line-category]') || {}).value || 'General'));
        body.append('currency', String((row.querySelector('[data-expense-line-currency]') || {}).value || 'EUR'));
        body.append('expense_date', String((form.elements.expense_date || {}).value || ''));
        body.append('client_id', String((form.elements.client_id || {}).value || ''));
        body.append('prospect_id', String((form.elements.prospect_id || {}).value || ''));
        try {
            var response = await fetch('router.php?view=gestion&section=gastos&mode=list&action=create_expense_draft', { method: 'POST', body: body, credentials: 'same-origin' });
            var payload = await response.json();
            var expenseId = Number((payload && payload.expense && payload.expense.id) || 0);
            if (!response.ok || !payload || payload.ok !== true || expenseId <= 0) throw new Error((payload && payload.error) || 'No se pudo preparar el gasto.');
            if (draftIdField) draftIdField.value = String(expenseId);
            reopenComposerAfterFiles = true;
            openExpenseFiles(expenseId);
        } catch (error) { alert((error && error.message) || 'No se pudo preparar el gasto para adjuntar archivos.'); }
    }
    document.addEventListener('change', function (event) {
        if (event.target.matches('#expense-form [name="client_id"]') && event.target.value) setSelectValue(document.querySelector('#expense-form [name="prospect_id"]'), '');
        if (event.target.matches('#expense-form [name="prospect_id"]') && event.target.value) setSelectValue(document.querySelector('#expense-form [name="client_id"]'), '');
        if (event.target.matches('#expense-composer-form [name="client_id"]') && event.target.value) setSelectValue(document.querySelector('#expense-composer-form [name="prospect_id"]'), '');
        if (event.target.matches('#expense-composer-form [name="prospect_id"]') && event.target.value) setSelectValue(document.querySelector('#expense-composer-form [name="client_id"]'), '');
    });
    document.addEventListener('click', function (event) {
        var filesOpener = event.target.closest('[data-expense-open-files]');
        if (filesOpener) { event.preventDefault(); openExpenseFiles(filesOpener.getAttribute('data-expense-open-files')); return; }
        if (event.target.closest('[data-expense-open-draft-files]')) { event.preventDefault(); createDraftAndOpenFiles(); return; }
        if (event.target.closest('[data-expense-open-categories]')) { event.preventDefault(); var categoriesDialog = document.getElementById('expense-categories-dialog'); if (categoriesDialog && window.CorePines && typeof window.CorePines.openModal === 'function') { window.CorePines.openModal(categoriesDialog, { initialFocus: 'input[type="text"]' }); if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.8 } }); } return; }
        if (event.target.closest('[data-expense-open-preview]')) { event.preventDefault(); openExpenseQuickPreview(); return; }
        if (event.target.closest('[data-expense-add-line]')) { appendComposerLine('General'); return; }
        var removeLine = event.target.closest('[data-expense-remove-line]'); if (removeLine) { var row = removeLine.closest('[data-expense-composer-line]'); if (row) row.remove(); updateComposerTotal(); return; }
    });
    document.addEventListener('input', function (event) { if (event.target.closest('#expense-composer-dialog')) updateComposerTotal(); });
    window.addEventListener('core:media-picker:closed', function () {
        if (!reopenComposerAfterFiles) return;
        reopenComposerAfterFiles = false;
        var dialog = document.getElementById('expense-composer-dialog');
        if (dialog instanceof HTMLDialogElement && !dialog.open) dialog.showModal();
    });
    document.addEventListener('submit', function (event) {
        var form = event.target; if (!form || form.id !== 'expense-composer-form') return;
        var lines = Array.prototype.map.call(form.querySelectorAll('[data-expense-composer-line]'), function (row) { return { title: String((row.querySelector('[data-expense-line-title]') || {}).value || '').trim(), category: String((row.querySelector('[data-expense-line-category]') || {}).value || 'General').trim(), amount: Number((row.querySelector('[data-expense-line-amount]') || {}).value || 0), currency: String((row.querySelector('[data-expense-line-currency]') || {}).value || 'EUR') }; }).filter(function (line) { return line.title !== '' && line.amount > 0; });
        if (!lines.length) { event.preventDefault(); alert('Añade al menos una línea válida.'); return; }
        form.elements.lines_json.value = JSON.stringify(lines);
    }, true);
    document.body.addEventListener('htmx:afterSwap', function () { if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.8 } }); });
    <?php if ($gastosMode === 'composer'): ?>
    window.setTimeout(function () { window.__crmExpensesOpenComposer(composerInitialPayload); }, 0);
    <?php endif; ?>
    if (!window.__expensePdfBound) {
        window.__expensePdfBound = true;
        document.addEventListener('click', async function (event) {
            var trigger = event.target.closest('[data-expense-pdf]'); if (!trigger) return;
            event.preventDefault();
            var payload = {}; try { payload = JSON.parse(trigger.getAttribute('data-expense-pdf-payload') || '{}'); } catch (e) {}
            if (Number(payload.id || 0) > 0) {
                if (!window.DocumentTemplateEngine) throw new Error('No se pudo cargar el motor de documentos.');
                await window.DocumentTemplateEngine.open('expense', Number(payload.id));
                return;
            }
            try {
                if (!window.jspdf) {
                    await new Promise(function (resolve, reject) { var script = document.createElement('script'); script.src = 'assets/vendor/jspdf/jspdf.umd.min.js?v=1'; script.onload = resolve; script.onerror = reject; document.head.appendChild(script); });
                }
                var doc = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4' });
                doc.setFontSize(18); doc.text('Gasto #' + String(payload.id || ''), 15, 18);
                doc.setFontSize(10); doc.text('Fecha: ' + String(payload.expense_date || ''), 15, 26);
                var y = 38; (payload.lines || []).forEach(function (line) { doc.text(String(line.title || ''), 15, y); doc.text(String(line.category || ''), 95, y); doc.text(Number(line.amount || 0).toLocaleString('es-ES', {minimumFractionDigits:2}) + ' ' + String(line.currency || 'EUR'), 145, y, {align:'right'}); y += 8; });
                doc.save('gasto-' + String(payload.id || 'sin-id') + '.pdf');
            } catch (error) {
                console.error(error); alert('No se pudo generar el PDF del gasto.');
            }
        });
    }
})();
</script>
<script>
if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
    window.CRMECharts.autoMount(document.getElementById('main-content') || document);
}
</script>
