<?php
declare(strict_types=1);

/**
 * Contrato del mini dashboard Core de cuatro bloques (MD4-010).
 *
 * Comprueba la composición compartida `views/partials/core_mini_dashboard.php`:
 * reutiliza CoreKpiCard, resuelve la selección en servidor con LayoutEngine,
 * monta CoreDashboardGrid en modo `capacity` + `replaceOnly`, no carga
 * GridStack, no ofrece «Añadir widget» ni «Mostrar todos» y no introduce
 * ninguna región con scroll interno.
 */

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        echo "[PASS] {$message}\n";
        return;
    }
    $failures++;
    echo "[FAIL] {$message}\n";
};

$root = dirname(__DIR__);
// El partial compone su botón con la primitiva de `helpers.php`; sin cargarla,
// la composición muere con `undefined function ui_button_classes()`.
require_once $root . '/helpers.php';
$partial = (string) file_get_contents($root . '/views/partials/core_mini_dashboard.php');
$engine = (string) file_get_contents($root . '/src/Layout/LayoutEngine.php');
$runtime = (string) file_get_contents($root . '/assets/js/core-dashboard-grid.js');
$loader = (string) file_get_contents($root . '/assets/js/core-asset-loader.js');
$dashboard = (string) file_get_contents($root . '/views/dashboard.php');
$themeCss = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');
$kpiCard = (string) file_get_contents($root . '/views/partials/core_kpi_card.php');

$assert(
    str_contains($partial, "include __DIR__ . '/core_kpi_card.php'")
        && !str_contains($partial, 'core-kpi-card__value'),
    'El mini dashboard compone sus bloques con CoreKpiCard en vez de recrear una tarjeta local.'
);

$assert(
    !str_contains($partial, "CRMAssetLoader.load('gridstack')")
        && !str_contains($partial, 'assets/vendor/gridstack')
        && !str_contains($partial, 'grid-stack')
        && !str_contains($partial, 'window.GridStack')
        && !str_contains($partial, 'CoreDashboardGrid.mount('),
    'El mini dashboard no carga GridStack ni usa el modo geométrico.'
);

$assert(
    str_contains($partial, 'capacity: <?php echo (int) $capacity; ?>')
        && str_contains($partial, '$capacity = (int) ($config[\'capacity\'] ?? 4);')
        && str_contains($partial, 'replaceOnly: true'),
    'El montaje declara la capacidad de slots y el modo de sólo reemplazo.'
);

$assert(
    str_contains($partial, 'LayoutEngine.php')
        && str_contains($partial, '->resolveSelection(')
        && str_contains($partial, 'defaultVisibleIds: <?php echo json_encode($visibleIds'),
    'La selección se resuelve en servidor con LayoutEngine antes del primer render.'
);

$assert(
    str_contains($partial, 'editorId: <?php echo json_encode($editorId')
        && str_contains($partial, 'id="<?php echo $escape($editorId); ?>"')
        && str_contains($runtime, 'function resolveSelectionEditor(options)'),
    'Cada mini dashboard declara su propio editor y no captura el de otra superficie.'
);

$assert(
    str_contains($partial, 'data-ds-component="dashboard-layout"')
        && str_contains($partial, 'data-dashboard-layout-mode="selection"')
        && str_contains($partial, 'data-layout-item="<?php echo $escape($widgetId); ?>"')
        && str_contains($partial, 'data-ds-widget-kind="kpi"')
        && str_contains($partial, 'data-ds-layout-profile="kpi"'),
    'El contenedor y los artículos conservan el contrato DOM de CoreDashboardGrid.'
);

$assert(
    stripos($partial, 'overflow: auto') === false
        && stripos($partial, 'overflow-auto') === false
        && stripos($partial, 'overflow-y-auto') === false
        && stripos($partial, 'overflow-x-auto') === false,
    'El mini dashboard no declara ninguna región con scroll interno.'
);

$assert(
    stripos($partial, 'Añadir widget') === false
        && stripos($partial, 'Mostrar todos') === false
        && !str_contains($partial, 'data-dashboard-grid-show-all')
        && stripos($partial, 'Vista Dashboard') === false
        && stripos($partial, 'Volver al dashboard') === false,
    'La personalización excluye añadir un quinto bloque y los accesos a dashboards dedicados.'
);

$assert(
    !str_contains($partial, '<style'),
    'La geometría vive en Theme V2, no en un <style> por vista.'
);

// Runtime: capacidad, reemplazo atómico y serialización por slot.
$assert(
    substr_count($runtime, 'function mountSelection(options)') === 1
        && str_contains($runtime, 'var capacity = Math.max(0, Math.trunc(Number(options.capacity || 0)) || 0);')
        && str_contains($runtime, 'var replaceOnly = capacity > 0 && options.replaceOnly === true;'),
    'El runtime declara capacidad y sólo-reemplazo dentro de la única mountSelection existente.'
);

$assert(
    str_contains($runtime, 'function replaceSlot(slot, candidate)')
        && str_contains($runtime, 'parent.insertBefore(candidate, slot);')
        && str_contains($runtime, 'candidate.hidden = false;')
        && str_contains($runtime, 'slot.hidden = true;'),
    'El reemplazo alterna la visibilidad de forma atómica y en la posición DOM del slot.'
);

$assert(
    str_contains($runtime, 'slotIndex >= 0 ? slotIndex : capacity + (hiddenSequence++)')
        && str_contains($runtime, "w: isExternal ? 12 : (isKpi ? 3 : 6),"),
    'La serialización usa `y` como índice de slot y conserva w/h por compatibilidad.'
);

$assert(
    str_contains($runtime, 'if (capacity > 0) return;')
        && str_contains($runtime, 'if (showAll && replaceOnly) showAll.hidden = true;')
        && str_contains($runtime, "if (replaceOnly && !pendingSlot && freeSlots() === 0)"),
    'Con capacidad fija no hay reequilibrio de cola, ni «Mostrar todos», ni «Añadir» al tope.'
);

$assert(
    str_contains($runtime, "detail: { scope: options.scope, mode: 'selection', capacity: capacity }")
        && str_contains($runtime, "panel.style.top = 'calc(var(--nxg-topbar-height, 44px) + 1rem)';"),
    'crm:layout-ready publica la capacidad y el panel deriva su posición del token de cabecera.'
);

$assert(
    str_contains($runtime, 'window.CoreDashboardGrid = { version: 23,')
        && str_contains($loader, 'core-dashboard-grid.js?v=23')
        && str_contains($loader, 'CoreDashboardGrid.version || 0) >= 23')
        && str_contains($dashboard, "'v=23'")
        && str_contains($dashboard, 'version || 0) < 23')
        && str_contains($partial, "'v=23'"),
    'La revisión del runtime sube de forma coordinada en loader, Dashboard y mini dashboard.'
);

// PHP compartido.
$assert(
    str_contains($engine, 'public function resolveSelection(')
        && str_contains($engine, 'int $capacity = 0,')
        && str_contains($engine, '$selection = array_slice($selection, 0, $capacity);'),
    'LayoutEngine expone la resolución de selección con tope de capacidad.'
);

$assert(
    str_contains($dashboard, '$dashboardLayoutEngine->resolveSelection(')
        && !str_contains($dashboard, '$storedDashboardItems'),
    'El Dashboard global consume la misma resolución en servidor en vez de duplicarla en la vista.'
);

$assert(
    str_contains($kpiCard, "\$hxPushUrl = trim((string) (\$hx['pushUrl'] ?? \$hx['push_url'] ?? ''));")
        && str_contains($kpiCard, "\$interactiveAttributes['hx-push-url'] = \$hxPushUrl;"),
    'CoreKpiCard admite hx.pushUrl para preservar HX-Push-Url en un KPI navegable.'
);

// Theme V2: rejilla 4 / 2 / 1, contención y tokens.
$assert(
    str_contains($themeCss, '.core-mini-dashboard__grid {')
        && str_contains($themeCss, 'grid-template-columns: minmax(0, 1fr);')
        && str_contains($themeCss, 'grid-template-columns: repeat(2, minmax(0, 1fr));')
        && str_contains($themeCss, 'grid-template-columns: repeat(4, minmax(0, 1fr));')
        && str_contains($themeCss, '@media (min-width: 1280px) {'),
    'Theme V2 declara la rejilla 4 / 2 / 1 del mini dashboard.'
);

$assert(
    str_contains($themeCss, '--core-mini-dashboard-gap: var(--ds-component-dashboardgrid-gap')
        && str_contains($themeCss, '--core-mini-dashboard-slot-radius: var(--ds-component-dashboardgrid-kpi-radius')
        && str_contains($themeCss, '--core-mini-dashboard-value-size: 1.875rem;')
        && str_contains($themeCss, '--core-mini-dashboard-label-size: .75rem;')
        && str_contains($themeCss, '--core-mini-dashboard-comparison-size: .6875rem;')
        && str_contains($themeCss, '--core-mini-dashboard-visual-width: 5rem;')
        && str_contains($themeCss, '--core-mini-dashboard-visual-height: 2rem;'),
    'La geometría de referencia (label 12px, valor 30px, pie 11px, sparkline 80x32) deriva de tokens locales.'
);

$miniSlotBlock = (string) (preg_match('/\.core-mini-dashboard__slot \{(.+?)\}/s', $themeCss, $slotMatch) === 1 ? $slotMatch[1] : '');
$assert(
    $miniSlotBlock !== ''
        && str_contains($miniSlotBlock, 'overflow: clip;')
        && str_contains($miniSlotBlock, 'min-width: 0;')
        && str_contains($miniSlotBlock, 'height: 100%;')
        && !str_contains($miniSlotBlock, 'overflow: auto')
        && !str_contains($miniSlotBlock, 'overflow-y'),
    'Cada slot recorta por contenido, comparte altura de fila y nunca abre scroll interno.'
);

// Render real: sin base de datos, la composición cae en los defaults y
// mantiene exactamente `capacity` bloques visibles con el resto declarado.
$coreMiniDashboard = [
    'container_id' => 'contract-mini-dashboard',
    'scope' => 'contract_mini',
    'capacity' => 4,
    'catalog' => [
        'alpha' => ['label' => 'Alpha', 'card' => ['id' => 'alpha', 'label' => 'Alpha', 'value' => '128', 'trend' => ['direction' => 'up', 'value' => '+12,4%', 'label' => 'vs. mes anterior', 'series' => [1, 3, 2, 5, 4, 6, 7, 9]]]],
        'beta' => ['label' => 'Beta', 'card' => ['id' => 'beta', 'label' => 'Beta', 'value' => '17']],
        'gamma' => ['label' => 'Gamma', 'card' => ['id' => 'gamma', 'label' => 'Gamma', 'value' => '6']],
        'delta' => ['label' => 'Delta', 'card' => ['id' => 'delta', 'label' => 'Delta', 'value' => '41']],
        'epsilon' => ['label' => 'Epsilon', 'card' => ['id' => 'epsilon', 'label' => 'Epsilon', 'value' => '3']],
        'zeta' => ['label' => 'Zeta', 'card' => ['id' => 'zeta', 'label' => 'Zeta', 'value' => '9']],
    ],
    'default_ids' => ['beta', 'delta', 'alpha', 'gamma'],
];
ob_start();
include $root . '/views/partials/core_mini_dashboard.php';
$rendered = (string) ob_get_clean();

preg_match_all('/<article\s[^>]*data-layout-item="([a-z]+)"([^>]*)>/s', $rendered, $articles, PREG_SET_ORDER);
$renderedVisible = [];
foreach ($articles as $article) {
    if (!str_contains($article[2], 'hidden')) {
        $renderedVisible[] = $article[1];
    }
}

$assert(
    count($articles) === 6 && $renderedVisible === ['beta', 'delta', 'alpha', 'gamma'],
    'El render declara todo el catálogo y deja visibles exactamente los cuatro slots en orden.'
);

$assert(
    substr_count($rendered, 'data-core-kpi-card="1"') === 6
        && str_contains($rendered, 'core-kpi-card__sparkline')
        && str_contains($rendered, 'class="core-mini-dashboard__grid min-w-0"'),
    'Cada slot renderiza una CoreKpiCard real dentro de la rejilla compartida.'
);

$assert(
    stripos($rendered, 'gridstack') === false
        && stripos($rendered, 'overflow: auto') === false
        && stripos($rendered, 'Añadir widget') === false,
    'La salida no arrastra GridStack, scroll interno ni acciones excluidas por el plan.'
);

// Guarda de servidor: con una copia en memoria de `core_layouts` se comprueba
// que ningún payload persistido puede pintar más ni menos de `capacity`, y que
// `capacity = 0` conserva intacto el modo abierto del Dashboard global.
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    require_once $root . '/src/Layout/LayoutEngine.php';
    $memory = new PDO('sqlite::memory:');
    $memory->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $memory->exec('CREATE TABLE core_layouts (id INTEGER PRIMARY KEY AUTOINCREMENT, scope TEXT, scope_entity_id INTEGER, user_id INTEGER NULL, group_id INTEGER NULL, breakpoint TEXT, layout_json TEXT, created_at TEXT, updated_at TEXT)');
    $layoutEngine = new \App\Layout\LayoutEngine($memory);
    $catalogIds = ['a', 'b', 'c', 'd', 'e', 'f'];
    $slotDefaults = ['a', 'b', 'c', 'd'];
    $item = static fn (string $id, int $y, bool $visible = true): array => [
        'widget_id' => $id, 'x' => 0, 'y' => $y, 'w' => 3, 'h' => 1, 'visible' => $visible,
    ];

    $assert(
        $layoutEngine->resolveSelection('mini_empty', 0, 7, null, $catalogIds, $slotDefaults, 4) === ['a', 'b', 'c', 'd'],
        'Sin composición guardada, los slots toman el orden por defecto del área.'
    );

    $layoutEngine->saveLayout('mini_slots', 0, 7, null, 'desktop', [
        $item('f', 2), $item('a', 0), $item('b', 4, false), $item('e', 1), $item('d', 3),
    ], ['columns' => 12, 'layout_version' => 1]);
    $assert(
        $layoutEngine->resolveSelection('mini_slots', 0, 7, null, $catalogIds, $slotDefaults, 4) === ['a', 'e', 'f', 'd'],
        'La selección persistida se reordena por índice de slot, no por el orden del array.'
    );

    $layoutEngine->saveLayout('mini_over', 0, 7, null, 'desktop', [
        $item('a', 0), $item('b', 1), $item('c', 2), $item('d', 3), $item('e', 4), $item('f', 5),
    ], []);
    $assert(
        count($layoutEngine->resolveSelection('mini_over', 0, 7, null, $catalogIds, $slotDefaults, 4)) === 4,
        'Un payload heredado con más visibles de la cuenta se recorta a la capacidad.'
    );

    $layoutEngine->saveLayout('mini_short', 0, 7, null, 'desktop', [$item('f', 0), $item('c', 1)], []);
    $assert(
        $layoutEngine->resolveSelection('mini_short', 0, 7, null, $catalogIds, $slotDefaults, 4) === ['f', 'c', 'a', 'b'],
        'Una composición incompleta se rellena con los defaults sin duplicar bloques.'
    );

    $layoutEngine->saveLayout('mini_perm', 0, 7, null, 'desktop', [$item('zz', 0), $item('c', 1)], []);
    $assert(
        $layoutEngine->resolveSelection('mini_perm', 0, 7, null, $catalogIds, $slotDefaults, 4) === ['c', 'a', 'b', 'd'],
        'Un bloque fuera del catálogo autorizado se descarta y su slot se rellena.'
    );

    $layoutEngine->saveLayout('mini_global', 0, 7, null, 'desktop', [$item('d', 0), $item('a', 1), $item('b', 2, false)], []);
    $assert(
        $layoutEngine->resolveSelection('mini_global', 0, 7, null, $catalogIds, $slotDefaults, 0) === ['d', 'a'],
        'Con capacity 0 el Dashboard global conserva el orden persistido y no recorta.'
    );

    $layoutEngine->saveLayout('mini_none', 0, 7, null, 'desktop', [$item('a', 0, false)], []);
    $assert(
        $layoutEngine->resolveSelection('mini_none', 0, 7, null, $catalogIds, $slotDefaults, 0) === [],
        'Con capacity 0 ocultar todos los bloques sigue siendo una elección válida del usuario.'
    );

    $layoutEngine->saveLayout('dashboard_migration', 0, 7, null, 'desktop', [
        $item('a', 0), $item('b', 1), $item('c', 2),
    ], ['layout_version' => 3]);
    $assert(
        $layoutEngine->resolveSelection(
            'dashboard_migration',
            0,
            7,
            null,
            $catalogIds,
            $slotDefaults,
            0,
            'desktop',
            ['b'],
            4
        ) === ['a', 'c'],
        'Una migración de composición puede retirar un widget heredado sin borrar el resto de la selección abierta.'
    );
    $layoutEngine->saveLayout('dashboard_migration', 0, 7, null, 'desktop', [
        $item('a', 0), $item('b', 1), $item('c', 2),
    ], ['layout_version' => 4]);
    $assert(
        $layoutEngine->resolveSelection(
            'dashboard_migration',
            0,
            7,
            null,
            $catalogIds,
            $slotDefaults,
            0,
            'desktop',
            ['b'],
            4
        ) === ['a', 'b', 'c'],
        'Una elección explícita guardada en la nueva composición recupera el widget migrado.'
    );

    $assert(
        $layoutEngine->resolveSelection('mini_slots', 0, 0, null, $catalogIds, $slotDefaults, 4) === ['a', 'b', 'c', 'd']
            && $layoutEngine->resolveSelection('mini_tiny', 0, 7, null, ['a', 'b'], ['a'], 4) === ['a', 'b'],
        'Sin usuario se resuelven los defaults, y un catálogo menor que la capacidad no inventa bloques.'
    );
} else {
    echo "[SKIP] Guarda de servidor: pdo_sqlite no disponible.\n";
}

// ---------------------------------------------------------------------------
// CRMUI-100 / MD4-100: piloto vertical de Tickets. La vista operativa es la
// lista, `modo=dashboard` es un alias compatible y el mini dashboard vive entre
// la cabecera y el bloque de lista, fuera del contenedor CoreList.
// ---------------------------------------------------------------------------
$tickets = (string) file_get_contents($root . '/views/tickets.php');

$assert(
    str_contains($tickets, "\$ticketMode = 'lista';")
        && !str_contains($tickets, "in_array(\$ticketMode, ['dashboard', 'lista']")
        && !str_contains($tickets, "\$ticketMode === 'dashboard'")
        && str_contains($tickets, "'modo' => \$ticketMode"),
    'Tickets resuelve `modo` siempre a `lista`: `modo=dashboard` es un alias sin rama propia.'
);

foreach (['q', 'status_filter', 'date_from', 'date_to', 'unread_only', 'prospect_id', 'client_id', 'tag_ids', 'sort', 'page', 'per_page'] as $preservedParam) {
    $assert(
        str_contains($tickets, "\$_GET['" . $preservedParam . "']"),
        'El alias de modo conserva el parámetro `' . $preservedParam . '` de la URL.'
    );
}

$assert(
    substr_count($tickets, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($tickets, "include __DIR__ . '/partials/module_hero.php'") < strpos($tickets, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($tickets, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($tickets, "include __DIR__ . '/partials/core_list_complete.php'"),
    'El mini dashboard se incluye una sola vez, entre la cabecera y el compositor CoreList, y nunca dentro de `div[data-core-list="tickets"]`.'
);

$assert(
    str_contains($tickets, "'scope' => 'tickets_mini'")
        && !str_contains($tickets, "'scope' => 'tickets_dashboard'")
        && str_contains($tickets, "'layout_version' => 1")
        && str_contains($tickets, "'capacity' => 4"),
    'La persistencia estrena scope `tickets_mini` y no hereda las filas GridStack de `tickets_dashboard`.'
);

preg_match('/\$ticketMiniDashboardCatalog = \[(.+?)\n\];/s', $tickets, $catalogMatch);
$ticketCatalogBlock = (string) ($catalogMatch[1] ?? '');
$assert(
    substr_count($ticketCatalogBlock, "'card' => \$ticketKpiCard(") === 5
        && str_contains($tickets, "\$ticketMiniDashboardDefaults = ['visibles', 'nuevos', 'pendientes_staff', 'cerrados'];")
        && str_contains($ticketCatalogBlock, "'respondidos' =>"),
    'El catálogo declara cinco bloques CoreKpiCard para una capacidad de cuatro, con «Respondidos» como alternativa.'
);

foreach (['status_filter=open', 'status_filter=answered_customer', 'status_filter=answered_staff', 'status_filter=closed'] as $ticketStatusQuery) {
    $assert(
        str_contains($ticketCatalogBlock, "'" . $ticketStatusQuery . "'"),
        'El bloque correspondiente conserva su filtro `' . $ticketStatusQuery . '` hacia la lista.'
    );
}

$assert(
    str_contains($tickets, "'pushUrl' => 'admin.php?' . \$query")
        && str_contains($tickets, "'href' => 'admin.php?' . \$query")
        && str_contains($tickets, "'get' => 'router.php?' . \$query"),
    'Cada bloque navega con fallback HTML y empuja su URL al historial para preservar Atrás/Adelante.'
);

$assert(
    !str_contains($tickets, 'grid-stack')
        && !str_contains($tickets, 'assets/vendor/gridstack')
        && !str_contains($tickets, "CRMAssetLoader.load('gridstack')")
        && !str_contains($tickets, 'CoreDashboardGrid.mount(')
        && !str_contains($tickets, 'data-dashboard-grid-')
        && !str_contains($tickets, 'core_dashboard_grid_reset_confirm.php')
        && !str_contains($tickets, 'tickets-dashboard-layout')
        && !str_contains($tickets, 'layoutVersion:'),
    'Tickets no arrastra ningún resto de GridStack: ni runtime, ni hojas de estilo, ni editor geométrico.'
);

// El bloque que aporta la vista al mini dashboard: catálogo, tarjetas y
// configuración. La contención del markup vive en el partial y en Theme V2, así
// que aquí sólo se comprueba que el dominio no reintroduzca scroll ni color.
$ticketMiniStart = strpos($tickets, '// MD4-100: mini dashboard de área.');
$ticketMiniEnd = strpos($tickets, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$ticketMiniBlock = ($ticketMiniStart !== false && $ticketMiniEnd !== false && $ticketMiniEnd > $ticketMiniStart)
    ? substr($tickets, $ticketMiniStart, $ticketMiniEnd - $ticketMiniStart)
    : '';
$assert($ticketMiniBlock !== '', 'El bloque del mini dashboard de Tickets es localizable para su verificación.');

foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'overflow:auto', 'min-w-[', 'min-width:', 'max-height', 'height:'] as $ticketScrollNeedle) {
    $assert(
        !str_contains($ticketMiniBlock, $ticketScrollNeedle),
        'El mini dashboard de Tickets no puede introducir «' . $ticketScrollNeedle . '»: el scroll interno y la altura fija están prohibidos.'
    );
}

$assert(
    !str_contains($tickets, '<style')
        && preg_match('/#[0-9a-fA-F]{6}\b/', $ticketMiniBlock) !== 1,
    'La vista ya no declara `<style>` y el mini dashboard no fija color literal: geometría y color viven en Theme V2.'
);

$assert(
    str_contains($tickets, "id=\"tickets-kpis-data-store\"")
        && str_contains($tickets, "'tickets-kpi-answered-customer':'pendientes_staff'")
        && str_contains($tickets, 'const syncKpiCard=(id)=>{')
        && str_contains($tickets, 'syncKpiCard(id);')
        && !str_contains($tickets, 'refreshTicketsStatusChart')
        && !str_contains($tickets, '_ticketsSlideoverChart')
        && !str_contains($tickets, 'so-kpi-'),
    'Los KPI en vivo reutilizan el almacén existente y `bumpKpi` sin duplicar contadores ni conservar restos del dashboard.'
);

$assert(
    !str_contains($tickets, 'tickets-recent-modal')
        && !str_contains($tickets, 'data-ticket-dashboard-jump')
        && !str_contains($tickets, 'tickets-operational-anchor')
        && !str_contains($tickets, '$ticketRecentRows')
        && !str_contains($tickets, '$ticketAgeBuckets')
        && !str_contains($tickets, 'Volver al dashboard'),
    'La limpieza retira lo que sólo servía al dashboard: recientes, su modal, antigüedad de abiertos y el acceso de vuelta.'
);

$assert(
    str_contains($tickets, "new ListDefinition(\n            'tickets'")
        && str_contains($tickets, "include __DIR__ . '/partials/core_list_complete.php'")
        && str_contains($tickets, 'data-bulk-ticket-action')
        && str_contains($tickets, 'tickets-bulk-select-filtered'),
    'La lista CoreList v2, sus filtros y sus acciones masivas siguen intactos bajo el mini dashboard.'
);

// ---------------------------------------------------------------------------
// MD4-200: comercial. Clientes y Prospectos repiten el modelo del piloto: la
// vista operativa es la lista, `modo=panel` es un alias compatible, el mini
// dashboard vive entre la cabecera y el bloque de lista —fuera del contenedor
// CoreList— y no queda ningún resto de GridStack en el área.
// ---------------------------------------------------------------------------
$clients = (string) file_get_contents($root . '/views/clientes.php');
$clientsList = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$prospects = (string) file_get_contents($root . '/views/prospectos.php');

// --- Clientes -------------------------------------------------------------
$assert(
    str_contains($clients, "\$modo = \$modo_param === 'detalle' ? 'detalle' : 'lista';")
        && !str_contains($clients, "\$modo === 'panel'")
        && !str_contains($clients, "clientes/panel.php")
        && !is_file($root . '/views/partials/clientes/panel.php'),
    'Clientes resuelve `modo` a `lista` salvo `detalle`: `modo=panel` es un alias sin rama ni panel propio.'
);

foreach (['search', 'page', 'per_page', 'client_type', 'has_phone', 'has_email', 'has_province', 'created_from', 'created_to', 'tag_id', 'insight', 'cursor', 'cursor_dir', 'contextual_create'] as $clientParam) {
    $assert(
        str_contains($clients, "\$_GET['" . $clientParam . "']"),
        'El alias de modo de Clientes conserva el parámetro `' . $clientParam . '` de la URL.'
    );
}

$clientsHeroPos = strpos($clientsList, "include __DIR__ . '/../module_hero.php'");
$clientsMiniPos = strpos($clientsList, "include __DIR__ . '/../core_mini_dashboard.php'");
$clientsListPos = strpos($clientsList, '<div class="min-w-0" data-core-list="clientes"');
$assert(
    substr_count($clientsList, "include __DIR__ . '/../core_mini_dashboard.php'") === 1
        && $clientsHeroPos !== false && $clientsMiniPos !== false && $clientsListPos !== false
        && $clientsHeroPos < $clientsMiniPos
        && $clientsMiniPos < $clientsListPos,
    'El mini dashboard de Clientes se incluye una sola vez, entre la cabecera y el bloque de lista, y nunca dentro de `div[data-core-list="clientes"]`.'
);

$assert(
    str_contains($clientsList, "'scope' => 'clients_mini'")
        && !str_contains($clientsList, "'scope' => 'clients_dashboard'")
        && str_contains($clientsList, "'layout_version' => 1")
        && str_contains($clientsList, "'capacity' => 4"),
    'La persistencia de Clientes estrena scope `clients_mini` y no hereda las filas GridStack de `clients_dashboard`.'
);

preg_match('/\$clientsMiniCatalog = \[(.+?)\n\];/s', $clients, $clientsCatalogMatch);
$clientsCatalogBlock = (string) ($clientsCatalogMatch[1] ?? '');
$assert(
    substr_count($clientsCatalogBlock, "'card' => \$clientsMiniCard(") === 7
        && str_contains($clients, "\$clientsMiniDefaults = ['total', 'con_telefono', 'con_correo', 'nuevos_7'];")
        && str_contains($clients, "\$clientsMiniCatalog['etiqueta_top'] = ["),
    'El catálogo de Clientes declara siete bloques CoreKpiCard más la etiqueta líder para una capacidad de cuatro.'
);

foreach (["['has_phone' => '1']", "['has_email' => '1']", "['created_from' => \$clientsMiniSevenDaysFrom]", "['has_province' => '1']", "['client_type' => 'empresa']", "['client_type' => 'persona']", "['tag_id' => (string) \$clientsMiniTopTag['id']]"] as $clientDestination) {
    $assert(
        str_contains($clients, $clientDestination),
        'El bloque correspondiente de Clientes conserva su destino filtrado `' . $clientDestination . '`.'
    );
}

$assert(
    str_contains($clients, "\$clientsMiniContext = ['view' => 'clientes', 'modo' => 'lista'];")
        && str_contains($clients, 'array_merge($clientsMiniContext, $ownFilter)')
        && str_contains($clients, "'pushUrl' => 'admin.php?' . \$query")
        && str_contains($clients, "'href' => 'admin.php?' . \$query")
        && str_contains($clients, "'get' => 'router.php?' . \$query"),
    'Cada bloque de Clientes preserva el contexto de filtros, sobrescribe sólo el suyo y empuja su URL al historial.'
);

foreach (['grid-stack', 'assets/vendor/gridstack', "CRMAssetLoader.load('gridstack')", 'CoreDashboardGrid.mount(', 'data-dashboard-grid-', 'core_dashboard_grid_reset_confirm.php', 'core_dashboard_grid_editor.php', 'clients-dashboard-layout', 'layoutVersion:'] as $clientGridNeedle) {
    $assert(
        !str_contains($clients, $clientGridNeedle) && !str_contains($clientsList, $clientGridNeedle),
        'Clientes no arrastra el resto de GridStack «' . $clientGridNeedle . '».'
    );
}

$clientsMiniStart = strpos($clients, '// MD4-200: mini dashboard de área.');
$clientsMiniEnd = strpos($clients, "\$clientsMiniDefaults = ['total'");
$clientsMiniBlock = ($clientsMiniStart !== false && $clientsMiniEnd !== false && $clientsMiniEnd > $clientsMiniStart)
    ? substr($clients, $clientsMiniStart, $clientsMiniEnd - $clientsMiniStart)
    : '';
$clientsMiniViewBlock = ($clientsMiniPos !== false)
    ? substr($clientsList, (int) strpos($clientsList, '// MD4-200: el mini dashboard se coloca'), $clientsMiniPos - (int) strpos($clientsList, '// MD4-200: el mini dashboard se coloca'))
    : '';
$assert($clientsMiniBlock !== '' && $clientsMiniViewBlock !== '', 'El bloque del mini dashboard de Clientes es localizable para su verificación.');

foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'overflow:auto', 'min-w-[', 'min-width:', 'max-height', 'height:', '<style'] as $clientScrollNeedle) {
    $assert(
        !str_contains($clientsMiniBlock, $clientScrollNeedle) && !str_contains($clientsMiniViewBlock, $clientScrollNeedle),
        'El mini dashboard de Clientes no puede introducir «' . $clientScrollNeedle . '»: el scroll interno, la altura fija y el estilo por vista están prohibidos.'
    );
}

$assert(
    preg_match('/#[0-9a-fA-F]{6}\b/', $clientsMiniBlock) !== 1
        && preg_match('/#[0-9a-fA-F]{6}\b/', $clientsMiniViewBlock) !== 1,
    'El mini dashboard de Clientes no fija color literal: color y geometría viven en Theme V2.'
);

$assert(
    str_contains($clientsList, 'data-core-list="clientes"')
        && str_contains($clientsList, 'data-core-list-toggle="columns"')
        && str_contains($clientsList, "'data-core-list-panel' => 'columns'")
        && str_contains($clientsList, 'id="client-open-create"'),
    'La lista de Clientes, sus paneles y su alta manual siguen intactos bajo el mini dashboard.'
);

// --- Prospectos -----------------------------------------------------------
$assert(
    str_contains($prospects, "\$prospectOperationalModes = ['lista', 'formulario', 'detalle', 'seguimiento', 'ads_google', 'ads_google_config'];")
        && str_contains($prospects, "\$modo = in_array(\$modo_param, \$prospectOperationalModes, true) ? \$modo_param : 'lista';")
        && !str_contains($prospects, "\$modo === 'panel'"),
    'Prospectos resuelve `modo=panel` y cualquier valor desconocido como alias hacia la lista.'
);

foreach (["if (\$modo === 'seguimiento') {", "if (\$modo === 'detalle') {", "if (\$modo === 'ads_google' || \$modo === 'ads_google_config') {"] as $prospectModeBranch) {
    $assert(
        str_contains($prospects, $prospectModeBranch),
        'El modo operativo propio de Prospectos «' . $prospectModeBranch . '» sigue resolviendo.'
    );
}

foreach (['search', 'f_type', 'f_status', 'f_created_from', 'f_created_to', 'f_converted_from', 'f_converted_to', 'f_label', 'f_links', 'page', 'per_page', 'cursor', 'cursor_dir'] as $prospectParam) {
    $assert(
        str_contains($prospects, "\$_GET['" . $prospectParam . "']"),
        'El alias de modo de Prospectos conserva el parámetro `' . $prospectParam . '` de la URL.'
    );
}

$prospectsHeroPos = strpos($prospects, "\$moduleHeroDescription = 'Gestión comercial y seguimiento operativo de oportunidades activas.';");
$prospectsMiniPos = strpos($prospects, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$prospectsListPos = strpos($prospects, '<div class="min-w-0" data-core-list="prospectos"');
$assert(
    substr_count($prospects, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && $prospectsHeroPos !== false && $prospectsMiniPos !== false && $prospectsListPos !== false
        && $prospectsHeroPos < $prospectsMiniPos
        && $prospectsMiniPos < $prospectsListPos,
    'El mini dashboard de Prospectos se incluye una sola vez, entre la cabecera y el bloque de lista, y nunca dentro de `div[data-core-list="prospectos"]`.'
);

$assert(
    str_contains($prospects, "'scope' => 'prospects_mini'")
        && !str_contains($prospects, "'scope' => 'prospects_dashboard'")
        && str_contains($prospects, "'layout_version' => 1")
        && str_contains($prospects, "'capacity' => 4"),
    'La persistencia de Prospectos estrena scope `prospects_mini` y no hereda las filas GridStack de `prospects_dashboard`.'
);

preg_match('/\$prospectsMiniCatalog = \[(.+?)\n\];/s', $prospects, $prospectsCatalogMatch);
$prospectsCatalogBlock = (string) ($prospectsCatalogMatch[1] ?? '');
$assert(
    substr_count($prospectsCatalogBlock, "'card' => \$prospectsMiniCard(") === 6
        && str_contains($prospects, "\$prospectsMiniDefaults = ['total', 'nuevos_7', 'activos', 'conversion'];")
        && str_contains($prospectsCatalogBlock, "'nuevos_30' =>")
        && str_contains($prospectsCatalogBlock, "'descartados' =>"),
    'El catálogo de Prospectos declara seis bloques CoreKpiCard para una capacidad de cuatro, con nuevos 30 días y descartados como alternativas.'
);

foreach (["['f_created_from' => \$prospectsMiniSevenDaysFrom]", "['f_created_from' => \$prospectsMiniThirtyDaysFrom]", "['f_status' => 'active']", "['f_status' => 'convertido']", "['f_status' => 'descartado']"] as $prospectDestination) {
    $assert(
        str_contains($prospects, $prospectDestination),
        'El bloque correspondiente de Prospectos conserva su destino filtrado `' . $prospectDestination . '`.'
    );
}

$assert(
    str_contains($prospects, "\$prospectsMiniContext = array_merge(['view' => 'prospectos', 'modo' => 'lista'], \$list_context_params);")
        && str_contains($prospects, 'array_merge($prospectsMiniContext, $ownFilter)')
        && str_contains($prospects, "'pushUrl' => 'admin.php?' . \$query")
        && str_contains($prospects, "'href' => 'admin.php?' . \$query")
        && str_contains($prospects, "'get' => 'router.php?' . \$query"),
    'Cada bloque de Prospectos preserva el contexto de filtros, sobrescribe sólo el suyo y empuja su URL al historial.'
);

// La ficha por entidad (`prospect_profile`) queda fuera de este programa y
// conserva GridStack; lo que desaparece es el dashboard de área.
foreach (["scope: 'prospects_dashboard'", 'prospects-dashboard-layout', 'data-ds-widget-kind="kpi_group"', '$prospectsGridDefaults', '$prospectsGridLabels', 'prospectos-gridstack-v1', 'layoutVersion: 4'] as $prospectGridNeedle) {
    $assert(
        !str_contains($prospects, $prospectGridNeedle),
        'Prospectos no arrastra el resto del dashboard de área «' . $prospectGridNeedle . '».'
    );
}

$prospectsMiniStart = strpos($prospects, '// MD4-200: mini dashboard de área.');
$prospectsMiniEnd = $prospectsMiniPos;
$prospectsMiniBlock = ($prospectsMiniStart !== false && $prospectsMiniEnd !== false && $prospectsMiniEnd > $prospectsMiniStart)
    ? substr($prospects, $prospectsMiniStart, $prospectsMiniEnd - $prospectsMiniStart)
    : '';
$assert($prospectsMiniBlock !== '', 'El bloque del mini dashboard de Prospectos es localizable para su verificación.');

foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'overflow:auto', 'min-w-[', 'min-width:', 'max-height', 'height:', '<style'] as $prospectScrollNeedle) {
    $assert(
        !str_contains($prospectsMiniBlock, $prospectScrollNeedle),
        'El mini dashboard de Prospectos no puede introducir «' . $prospectScrollNeedle . '»: el scroll interno, la altura fija y el estilo por vista están prohibidos.'
    );
}

$assert(
    preg_match('/#[0-9a-fA-F]{6}\b/', $prospectsMiniBlock) !== 1,
    'El mini dashboard de Prospectos no fija color literal: color y geometría viven en Theme V2.'
);

$assert(
    str_contains($prospects, 'data-core-list="prospectos"')
        && str_contains($prospects, 'data-core-list-toggle="columns"')
        && str_contains($prospects, 'id="prospect-open-create"')
        && str_contains($prospects, 'id="prospect-filter-search"'),
    'La lista de Prospectos, sus paneles y su alta manual siguen intactos bajo el mini dashboard.'
);

// ---------------------------------------------------------------------------
// MD4-300: productividad. Pizarras, Notas, Intranet, Medios y Conocimiento
// repiten el modelo aprobado en el piloto: mini dashboard entre cabecera y
// bloque operativo, scope propio sin heredar geometría GridStack, filtros
// reales cuando el listado los soporta y ausencia total de GridStack. Tareas
// se suma sin estar en el inventario original del plan porque volvió como
// vista suelta en el commit 0e13ba3 y el lote le exige el mismo tratamiento.
// ---------------------------------------------------------------------------

// --- Pizarras ---------------------------------------------------------------
$whiteboardsSrc = (string) file_get_contents($root . '/views/whiteboards.php');

$assert(
    str_contains($whiteboardsSrc, "\$modo = \$modo_param === 'editor' ? 'editor' : 'lista';")
        && !str_contains($whiteboardsSrc, "\$modo === 'dashboard'")
        && str_contains($whiteboardsSrc, "\$openEditor = \$modo === 'editor';"),
    'Pizarras resuelve `modo` a `lista` salvo `editor`: `modo=dashboard` es un alias sin rama propia.'
);

$assert(
    substr_count($whiteboardsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($whiteboardsSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($whiteboardsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($whiteboardsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($whiteboardsSrc, "include __DIR__ . '/partials/core_list_complete.php'"),
    'El mini dashboard de Pizarras se incluye una sola vez, entre la cabecera y el compositor CoreList.'
);

$assert(
    str_contains($whiteboardsSrc, "'scope' => 'whiteboards_mini'")
        && !str_contains($whiteboardsSrc, "'scope' => 'whiteboards_dashboard'")
        && str_contains($whiteboardsSrc, "'capacity' => 4"),
    'La persistencia de Pizarras estrena scope `whiteboards_mini` y no hereda las filas GridStack de `whiteboards_dashboard`.'
);

preg_match('/\$whiteboardsMiniCatalog = \[(.+?)\n\];/s', $whiteboardsSrc, $whiteboardsCatalogMatch);
$whiteboardsCatalogBlock = (string) ($whiteboardsCatalogMatch[1] ?? '');
$assert(
    substr_count($whiteboardsCatalogBlock, "'card' => \$whiteboardsMiniCard(") === 5
        && str_contains($whiteboardsSrc, "\$whiteboardsMiniDefaults = ['tableros', 'editables', 'publicos', 'colaborativos'];")
        && str_contains($whiteboardsCatalogBlock, "'media_equipo' =>"),
    'El catálogo de Pizarras declara cinco bloques CoreKpiCard para una capacidad de cuatro, con «Media equipo» como alternativa.'
);

$assert(
    !str_contains($whiteboardsSrc, 'grid-stack')
        && !str_contains($whiteboardsSrc, 'core_dashboard_grid_reset_confirm.php')
        && !str_contains($whiteboardsSrc, 'whiteboards-dashboard-layout')
        && !str_contains($whiteboardsSrc, 'data-dashboard-grid-'),
    'Pizarras no arrastra ningún resto de GridStack de dashboard.'
);

$whiteboardsMiniStart = strpos($whiteboardsSrc, '// MD4-300: el mini dashboard se coloca');
$whiteboardsMiniEnd = strpos($whiteboardsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$whiteboardsMiniBlock = ($whiteboardsMiniStart !== false && $whiteboardsMiniEnd !== false && $whiteboardsMiniEnd > $whiteboardsMiniStart)
    ? substr($whiteboardsSrc, $whiteboardsMiniStart, $whiteboardsMiniEnd - $whiteboardsMiniStart)
    : '';
$assert($whiteboardsMiniBlock !== '', 'El bloque del mini dashboard de Pizarras es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height', '<style'] as $wbScrollNeedle) {
    $assert(!str_contains($whiteboardsMiniBlock, $wbScrollNeedle), 'El mini dashboard de Pizarras no puede introducir «' . $wbScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $whiteboardsMiniBlock) !== 1, 'El mini dashboard de Pizarras no fija color literal.');

$assert(
    str_contains($whiteboardsSrc, 'id="wb-editor-shell"')
        && str_contains($whiteboardsSrc, 'id="wb-excal-root"')
        && str_contains($whiteboardsSrc, "\$openEditor && \$editingId > 0"),
    'El modo `editor` (lienzo Excalidraw) sigue resolviendo: no es un dashboard, no se toca.'
);

// --- Notas -------------------------------------------------------------------
$notasSrc = (string) file_get_contents($root . '/views/notas.php');

$assert(
    str_contains($notasSrc, '$mode = $preferredOperationalMode;')
        && !str_contains($notasSrc, "'panel'")
        && str_contains($notasSrc, "in_array(\$preferredOperationalModeParam, ['cuadricula', 'lista'], true)"),
    'Notas resuelve `modo=panel` (y cualquier valor desconocido) hacia la vista operativa preferida: no queda ninguna rama `panel`.'
);

$assert(
    substr_count($notasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($notasSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($notasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($notasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($notasSrc, "include __DIR__ . '/partials/core_list_surface.php'"),
    'El mini dashboard de Notas se incluye una sola vez, entre la cabecera y el bloque de lista/cuadrícula.'
);

$assert(
    str_contains($notasSrc, "'scope' => 'notes_mini'")
        && !str_contains($notasSrc, "'scope' => 'notes_dashboard'")
        && str_contains($notasSrc, "'capacity' => 4"),
    'La persistencia de Notas estrena scope `notes_mini` y no hereda las filas GridStack de `notes_dashboard`.'
);

preg_match('/\$notesMiniCatalog = \[(.+?)\n\        \];/s', $notasSrc, $notesCatalogMatch);
$notesCatalogBlock = (string) ($notesCatalogMatch[1] ?? '');
$assert(
    substr_count($notesCatalogBlock, "'card' => \$notesMiniCard(") === 6
        && str_contains($notasSrc, "\$notesMiniDefaults = ['visibles', 'manuales', 'automaticas', 'vinculadas'];")
        && str_contains($notesCatalogBlock, "'categorias' =>")
        && str_contains($notesCatalogBlock, "'asignacion' =>"),
    'El catálogo de Notas declara seis bloques CoreKpiCard para una capacidad de cuatro, con categorías y asignación como alternativas.'
);

$assert(
    !str_contains($notasSrc, "scope: 'notes_dashboard'")
        && !str_contains($notasSrc, 'notesDashboardGridDefaults')
        && !str_contains($notasSrc, 'notes-dashboard-layout')
        && !str_contains($notasSrc, 'core_dashboard_grid_reset_confirm.php'),
    'Notas no arrastra ningún resto del dashboard GridStack de ocho grupos retirado.'
);

$assert(
    str_contains($notasSrc, "data-notes-view-mode=\"cuadricula\"")
        && str_contains($notasSrc, "elseif (\$mode === 'cuadricula'):")
        && str_contains($notasSrc, "window.GridStack.init({")
        && str_contains($notasSrc, "notesMode !== 'cuadricula'"),
    'El modo `cuadricula` conserva su propio GridStack de disposición de tarjetas: es un modo operativo, no un dashboard.'
);

$notesMiniStart = strpos($notasSrc, '// MD4-300: mini dashboard de área.');
$notesMiniEnd = strpos($notasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$notesMiniBlock = ($notesMiniStart !== false && $notesMiniEnd !== false && $notesMiniEnd > $notesMiniStart)
    ? substr($notasSrc, $notesMiniStart, $notesMiniEnd - $notesMiniStart)
    : '';
$assert($notesMiniBlock !== '', 'El bloque del mini dashboard de Notas es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height'] as $notesScrollNeedle) {
    $assert(!str_contains($notesMiniBlock, $notesScrollNeedle), 'El mini dashboard de Notas no puede introducir «' . $notesScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $notesMiniBlock) !== 1, 'El mini dashboard de Notas no fija color literal.');

$assert(
    !str_contains($notasSrc, 'window.CRMSpaces'),
    'Notas retira la comprobación muerta de `window.CRMSpaces`: Espacios ya no existe como contenedor.'
);

// --- Intranet ------------------------------------------------------------
$intranetSrc = (string) file_get_contents($root . '/views/intranet.php');

$assert(
    str_contains($intranetSrc, '$intranet_mode = \'intranet\';')
        && !str_contains($intranetSrc, "\$intranet_mode === 'dashboard'")
        && !str_contains($intranetSrc, "in_array(\$intranet_mode, ['dashboard', 'intranet']"),
    'Intranet resuelve `modo` siempre a `intranet`: `modo=dashboard` es un alias sin rama propia y sin cambiar el modo por defecto.'
);

$assert(
    substr_count($intranetSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($intranetSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($intranetSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($intranetSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($intranetSrc, "include __DIR__ . '/partials/core_list_surface.php'"),
    'El mini dashboard de Intranet se incluye una sola vez, entre la cabecera y el tablón.'
);

$assert(
    str_contains($intranetSrc, "'scope' => 'intranet_mini'")
        && !str_contains($intranetSrc, "'scope' => 'intranet_dashboard'")
        && str_contains($intranetSrc, "'capacity' => 4"),
    'La persistencia de Intranet estrena scope `intranet_mini` y no hereda las filas GridStack de `intranet_dashboard`.'
);

preg_match('/\$intranetMiniDashboardCatalog = \[(.+?)\n    \];/s', $intranetSrc, $intranetCatalogMatch);
$intranetCatalogBlock = (string) ($intranetCatalogMatch[1] ?? '');
$assert(
    substr_count($intranetCatalogBlock, "'card' => \$intranetKpiCard(") === 7
        && str_contains($intranetSrc, "\$intranetMiniDashboardDefaults = ['publicaciones', 'publicadas', 'borradores', 'movidas_7d'];"),
    'El catálogo de Intranet declara siete bloques CoreKpiCard para una capacidad de cuatro.'
);

$assert(
    !str_contains($intranetSrc, "scope:'intranet_dashboard'")
        && !str_contains($intranetSrc, 'intranet-gridstack-v1')
        && !str_contains($intranetSrc, 'intranet-dashboard-layout')
        && !str_contains($intranetSrc, 'core_dashboard_grid_editor.php')
        && !str_contains($intranetSrc, '.intranet-dashboard-card{'),
    'Intranet no arrastra ningún resto del dashboard GridStack de cinco grupos retirado, incluido el bloque `kpi_resumen` con CSS local.'
);

$intranetMiniStart = strpos($intranetSrc, '// MD4-300: el mini dashboard se coloca');
$intranetMiniEnd = strpos($intranetSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$intranetMiniBlock = ($intranetMiniStart !== false && $intranetMiniEnd !== false && $intranetMiniEnd > $intranetMiniStart)
    ? substr($intranetSrc, $intranetMiniStart, $intranetMiniEnd - $intranetMiniStart)
    : '';
$assert($intranetMiniBlock !== '', 'El bloque del mini dashboard de Intranet es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height', '<style'] as $intranetScrollNeedle) {
    $assert(!str_contains($intranetMiniBlock, $intranetScrollNeedle), 'El mini dashboard de Intranet no puede introducir «' . $intranetScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $intranetMiniBlock) !== 1, 'El mini dashboard de Intranet no fija color literal.');

$assert(
    str_contains($intranetSrc, "'data-core-list' => 'intranet'")
        && str_contains($intranetSrc, 'id="it-layout-mode"'),
    'El tablón de Intranet, su layout personal/grupo y sus filtros de cliente siguen intactos bajo el mini dashboard.'
);

// --- Medios --------------------------------------------------------------
$mediaSrc = (string) file_get_contents($root . '/views/media_elfinder.php');

$assert(
    str_contains($mediaSrc, "\$mediaMode = 'archivos';")
        && !str_contains($mediaSrc, "\$mediaMode === 'dashboard'")
        && !str_contains($mediaSrc, "in_array(\$mediaMode, ['dashboard', 'archivos']"),
    'Medios resuelve `modo` siempre a `archivos`: `modo=dashboard` es un alias sin rama propia.'
);

$assert(
    substr_count($mediaSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($mediaSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($mediaSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($mediaSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($mediaSrc, 'id="media-elfinder-shell"'),
    'El mini dashboard de Medios se incluye una sola vez, entre la cabecera y el explorador elFinder.'
);

$assert(
    str_contains($mediaSrc, "'scope' => 'media_mini'")
        && !str_contains($mediaSrc, "'scope' => 'media_dashboard'")
        && str_contains($mediaSrc, "'capacity' => 4"),
    'La persistencia de Medios estrena scope `media_mini` y no hereda las filas GridStack de `media_dashboard`.'
);

preg_match('/\$mediaMiniDashboardCatalog = \[(.+?)\n\];/s', $mediaSrc, $mediaCatalogMatch);
$mediaCatalogBlock = (string) ($mediaCatalogMatch[1] ?? '');
$assert(
    substr_count($mediaCatalogBlock, "'card' => \$mediaKpiCard(") === 6
        && str_contains($mediaSrc, "\$mediaMiniDashboardDefaults = ['archivos', 'espacio_usado', 'vinculados', 'publicos'];")
        && str_contains($mediaCatalogBlock, "'privados' =>")
        && str_contains($mediaCatalogBlock, "'papelera' =>"),
    'El catálogo de Medios declara seis bloques CoreKpiCard para una capacidad de cuatro, con privados y papelera como alternativas.'
);

$assert(
    !str_contains($mediaSrc, "scope:'media_dashboard'")
        && !str_contains($mediaSrc, 'media-gridstack-v1')
        && !str_contains($mediaSrc, 'media-dashboard-layout')
        && !str_contains($mediaSrc, 'core_dashboard_grid_editor.php')
        && !str_contains($mediaSrc, 'data-ds-widget-kind="kpi_group"'),
    'Medios no arrastra ningún resto del dashboard GridStack de cinco grupos retirado.'
);

// El tono ya no forma parte de esta aserción: fijaba por cadena un 'attention'
// decorativo -el tamaño de la papelera no es una alarma, es una cifra- y por eso
// bloqueaba la neutralización de color de 2026-09. Lo que la aserción quiere
// demostrar es que la tarjeta sólo LEE y que purgar vive en la toolbar.
$assert(
    str_contains($mediaSrc, "'papelera' => ['label' => 'Papelera', 'card' => \$mediaKpiCard('papelera', 'Papelera', media_dashboard_format_bytes((int) \$mediaQuotaUsage['trash_bytes']), ")
        && str_contains($mediaSrc, 'action=purge_file_trash')
        && str_contains($mediaSrc, 'VACIAR PAPELERA'),
    'La tarjeta «Papelera» es de sólo lectura; la acción destructiva de purgar vive en la toolbar del explorador, no en el bloque.'
);

preg_match(
    '/<form method="post" hx-post="router\.php\?view=media&action=purge_file_trash".*?<\/form>/s',
    $mediaSrc,
    $mediaPurgeFormMatch
);
$mediaPurgeForm = (string) ($mediaPurgeFormMatch[0] ?? '');
$mediaMiniDashboardBlockPos = strpos($mediaSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$mediaPurgeFormPos = strpos($mediaSrc, $mediaPurgeForm !== '' ? $mediaPurgeForm : "\0");
$assert(
    $mediaPurgeForm !== '' && $mediaMiniDashboardBlockPos !== false && $mediaPurgeFormPos !== false && $mediaPurgeFormPos > $mediaMiniDashboardBlockPos,
    'El formulario destructivo de purgar la papelera vive después del mini dashboard, en la vista, nunca dentro de una tarjeta.'
);

$mediaMiniStart = strpos($mediaSrc, '// MD4-300: el mini dashboard se coloca');
$mediaMiniEnd = strpos($mediaSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$mediaMiniBlock = ($mediaMiniStart !== false && $mediaMiniEnd !== false && $mediaMiniEnd > $mediaMiniStart)
    ? substr($mediaSrc, $mediaMiniStart, $mediaMiniEnd - $mediaMiniStart)
    : '';
$assert($mediaMiniBlock !== '', 'El bloque del mini dashboard de Medios es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height'] as $mediaScrollNeedle) {
    $assert(!str_contains($mediaMiniBlock, $mediaScrollNeedle), 'El mini dashboard de Medios no puede introducir «' . $mediaScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $mediaMiniBlock) !== 1, 'El mini dashboard de Medios no fija color literal.');

// --- Tareas ----------------------------------------------------------------
// Tareas no estaba en el inventario original del plan (volvió como vista
// suelta en el commit 0e13ba3); nunca tuvo un dashboard GridStack de área, así
// que no hace falta alias ni retirada de GridStack: sólo compone el mini
// dashboard nuevo sobre `modo=lista` reutilizando los destinos filtrados
// reales del submenú de la topbar (`WorkspaceMenuCatalog::coreSubmenus()`).
$tareasSrc = (string) file_get_contents($root . '/views/tareas.php');
$workspaceMenuCatalog = (string) file_get_contents($root . '/src/UI/WorkspaceMenuCatalog.php');

$assert(
    str_contains($tareasSrc, "\$modo = in_array(\$modoParam, ['lista', 'kanban', 'plan'], true) ? \$modoParam : 'lista';"),
    'Tareas ya usaba `lista` como modo por defecto: no hace falta ningún alias de dashboard.'
);

$assert(
    substr_count($tareasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($tareasSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($tareasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($tareasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($tareasSrc, "include __DIR__ . '/partials/core_list_complete.php'"),
    'El mini dashboard de Tareas se incluye una sola vez, entre la cabecera y el compositor CoreList.'
);

$assert(
    str_contains($tareasSrc, "if (\$modo === 'lista'):")
        && str_contains($tareasSrc, "'scope' => 'tasks_mini'")
        && str_contains($tareasSrc, "'capacity' => 4"),
    'El mini dashboard de Tareas sólo se compone en la vista operativa `lista`, con scope propio.'
);

preg_match('/\$tareasMiniCatalog = \[(.+?)\n        \];/s', $tareasSrc, $tareasCatalogMatch);
$tareasCatalogBlock = (string) ($tareasCatalogMatch[1] ?? '');
$assert(
    substr_count($tareasCatalogBlock, "'card' => \$tareasMiniCard(") === 4
        && str_contains($tareasSrc, "\$tareasMiniDefaults = ['total', 'vencidas', 'para_hoy', 'mis_tareas'];"),
    'El catálogo de Tareas declara exactamente los cuatro bloques con destino filtrado real disponible.'
);

$tareasDestinationPairs = [
    // [aserción en tareas.php, aserción equivalente en WorkspaceMenuCatalog.php]
    ["'dashboard_preset' => 'overdue'", "'dashboard_preset' => 'overdue'"],
    ["'due_date' => date('Y-m-d')", "'due_date' => \$today]"],
    ["'assignee_id' => (string) \$currentTaskUserId", "'assignee_id' => \$currentUserId]"],
];
foreach ($tareasDestinationPairs as [$tareasDestination, $catalogDestination]) {
    $assert(
        str_contains($tareasSrc, $tareasDestination) && str_contains($workspaceMenuCatalog, $catalogDestination),
        'El bloque correspondiente de Tareas reutiliza el destino filtrado real `' . $tareasDestination . '` ya usado por el submenú de la topbar.'
    );
}

$assert(
    !str_contains($tareasSrc, 'grid-stack')
        && !str_contains($tareasSrc, 'GridStack')
        && !str_contains($tareasSrc, 'core_dashboard_grid_editor.php'),
    'Tareas no introduce ningún resto de GridStack: nunca tuvo dashboard de área.'
);

$tareasMiniStart = strpos($tareasSrc, '// MD4-300: mini dashboard de área.');
$tareasMiniEnd = strpos($tareasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$tareasMiniBlock = ($tareasMiniStart !== false && $tareasMiniEnd !== false && $tareasMiniEnd > $tareasMiniStart)
    ? substr($tareasSrc, $tareasMiniStart, $tareasMiniEnd - $tareasMiniStart)
    : '';
$assert($tareasMiniBlock !== '', 'El bloque del mini dashboard de Tareas es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height', '<style'] as $tareasScrollNeedle) {
    $assert(!str_contains($tareasMiniBlock, $tareasScrollNeedle), 'El mini dashboard de Tareas no puede introducir «' . $tareasScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $tareasMiniBlock) !== 1, 'El mini dashboard de Tareas no fija color literal.');

$assert(
    str_contains($tareasSrc, "\$coreListDefinition = new ListDefinition(\n                'tareas'")
        && str_contains($tareasSrc, "elseif (\$modo === 'kanban')") === false
        && str_contains($tareasSrc, "data-tasks-mode-switcher=\"hero\""),
    'La lista CoreList v2, Kanban y Plan siguen intactos bajo el mini dashboard.'
);

// --- Conocimiento ----------------------------------------------------------
// Conocimiento tampoco estaba en el inventario original (volvió como vista
// suelta en el commit 0e13ba3) y nunca tuvo un dashboard GridStack: sólo
// compone el mini dashboard nuevo sobre `modo=lista`.
$knowledgeSrc = (string) file_get_contents($root . '/views/knowledge.php');

$assert(
    str_contains($knowledgeSrc, "if (!in_array(\$knowledgeMode, ['lista', 'leer', 'bibliotecas', 'articulos', 'paginas'], true)) {")
        && str_contains($knowledgeSrc, "\$knowledgeMode = 'lista';"),
    'Conocimiento ya usaba `lista` como modo por defecto: no hace falta ningún alias de dashboard.'
);

$assert(
    substr_count($knowledgeSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($knowledgeSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($knowledgeSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($knowledgeSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($knowledgeSrc, "include __DIR__ . '/partials/knowledge/_books_table.php'"),
    'El mini dashboard de Conocimiento se incluye una sola vez, entre la cabecera y la tabla de libros, y sólo cuando `modo=lista`.'
);

$assert(
    str_contains($knowledgeSrc, "if (\$knowledgeMode === 'lista'):")
        && str_contains($knowledgeSrc, "'scope' => 'knowledge_mini'")
        && str_contains($knowledgeSrc, "'capacity' => 4"),
    'El mini dashboard de Conocimiento sólo se compone en la vista operativa `lista`, con scope propio.'
);

preg_match('/\$knowledgeMiniDashboardCatalog = \[(.+?)\n        \];/s', $knowledgeSrc, $knowledgeCatalogMatch);
$knowledgeCatalogBlock = (string) ($knowledgeCatalogMatch[1] ?? '');
$assert(
    substr_count($knowledgeCatalogBlock, "'card' => \$knowledgeKpiCard(") === 5
        && str_contains($knowledgeSrc, "\$knowledgeMiniDashboardDefaults = ['total', 'publicados', 'borradores', 'portal'];")
        && str_contains($knowledgeCatalogBlock, "'archivados' =>"),
    'El catálogo de Conocimiento declara cinco bloques CoreKpiCard para una capacidad de cuatro, con archivados como alternativa.'
);

foreach (["'status=published'", "'status=draft'", "'visibility=portal_shared'", "'status=archived'"] as $knowledgeDestination) {
    $assert(
        str_contains($knowledgeSrc, $knowledgeDestination),
        'El bloque correspondiente de Conocimiento conserva su destino filtrado `' . $knowledgeDestination . '`, ya soportado por `ListFilter`.'
    );
}

$assert(
    !str_contains($knowledgeSrc, 'GridStack')
        && !str_contains($knowledgeSrc, 'grid-stack'),
    'Conocimiento no introduce ningún resto de GridStack: nunca tuvo dashboard de área.'
);

$knowledgeMiniStart = strpos($knowledgeSrc, "if (\$knowledgeMode === 'lista'):");
$knowledgeMiniEnd = strpos($knowledgeSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$knowledgeMiniBlock = ($knowledgeMiniStart !== false && $knowledgeMiniEnd !== false && $knowledgeMiniEnd > $knowledgeMiniStart)
    ? substr($knowledgeSrc, $knowledgeMiniStart, $knowledgeMiniEnd - $knowledgeMiniStart)
    : '';
$assert($knowledgeMiniBlock !== '', 'El bloque del mini dashboard de Conocimiento es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height', '<style'] as $knowledgeScrollNeedle) {
    $assert(!str_contains($knowledgeMiniBlock, $knowledgeScrollNeedle), 'El mini dashboard de Conocimiento no puede introducir «' . $knowledgeScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $knowledgeMiniBlock) !== 1, 'El mini dashboard de Conocimiento no fija color literal.');

$assert(
    !str_contains($knowledgeSrc, 'window.CRMSpaces'),
    'Conocimiento retira la comprobación muerta de `window.CRMSpaces`: Espacios ya no existe como contenedor.'
);

$knowledgeBooksTable = (string) file_get_contents($root . '/views/partials/knowledge/_books_table.php');
$assert(
    str_contains($knowledgeBooksTable, "\$coreListDefinition = new ListDefinition(\n    'knowledge'")
        && str_contains($knowledgeSrc, "elseif (\$knowledgeMode === 'leer')")
        && str_contains($knowledgeSrc, "elseif (\$knowledgeMode === 'paginas')"),
    'La lista de Conocimiento y sus modos de lectura/edición de página siguen intactos bajo el mini dashboard.'
);

// ---------------------------------------------------------------------------
// MD4-400: gestión. Extracciones, Gestión comercial, Facturación y Gastos
// completan la migración de áreas Core: vista operativa por defecto, mini
// dashboard entre cabecera y bloque de lista/listado, scope propio y
// ausencia total de GridStack. Gestión comercial es el único caso donde el
// destino operativo (`views/propuestas_presupuestos.php`) vive en un fichero
// distinto al que resolvía el alias (`views/gestion.php`).
// ---------------------------------------------------------------------------

// --- Extracciones ----------------------------------------------------------
$extractionsSrc = (string) file_get_contents($root . '/views/extracciones.php');

$assert(
    str_contains($extractionsSrc, "\$extractionMode = 'lista';")
        && !str_contains($extractionsSrc, "in_array(\$extractionMode, ['panel', 'lista']")
        && !str_contains($extractionsSrc, "\$extractionMode === 'panel'"),
    'Extracciones resuelve `modo` siempre a `lista`: `modo=panel` es un alias sin rama propia.'
);

foreach (['q', 'status', 'qualification', 'priority', 'contact_status', 'tag', 'email_state', 'batch_id', 'scope', 'sort', 'page', 'per_page'] as $extractionParam) {
    $assert(
        str_contains($extractionsSrc, "\$_GET['" . $extractionParam . "']"),
        'El alias de modo de Extracciones conserva el parámetro `' . $extractionParam . '` de la URL.'
    );
}

$assert(
    substr_count($extractionsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($extractionsSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($extractionsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($extractionsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($extractionsSrc, "include __DIR__ . '/partials/core_list_complete.php'"),
    'El mini dashboard de Extracciones se incluye una sola vez, entre la cabecera y el primer compositor CoreList (registros o lotes).'
);

$assert(
    str_contains($extractionsSrc, "'scope' => 'extractions_mini'")
        && !str_contains($extractionsSrc, "'scope' => 'extracciones_dashboard'")
        && str_contains($extractionsSrc, "'layout_version' => 1")
        && str_contains($extractionsSrc, "'capacity' => 4"),
    'La persistencia de Extracciones estrena scope `extractions_mini` y no hereda las filas GridStack de `extracciones_dashboard`.'
);

preg_match('/\$extractionsMiniCatalog = \[(.+?)\n\];/s', $extractionsSrc, $extractionsCatalogMatch);
$extractionsCatalogBlock = (string) ($extractionsCatalogMatch[1] ?? '');
$assert(
    substr_count($extractionsCatalogBlock, "'card' => \$extractionsMiniCard(") === 5
        && str_contains($extractionsSrc, "\$extractionsMiniDefaults = ['lotes', 'registros', 'pendientes', 'revisados'];")
        && str_contains($extractionsCatalogBlock, "'descartados' =>"),
    'El catálogo de Extracciones declara cinco bloques CoreKpiCard para una capacidad de cuatro, con «Descartados» como alternativa.'
);

foreach (["['scope' => 'batches']", "['scope' => 'records']", "['scope' => 'records', 'status' => 'pending_review']", "['scope' => 'records', 'status' => 'reviewed']", "['scope' => 'records', 'status' => 'discarded']"] as $extractionDestination) {
    $assert(
        str_contains($extractionsSrc, $extractionDestination),
        'El bloque correspondiente de Extracciones conserva su destino filtrado `' . $extractionDestination . '`.'
    );
}

$assert(
    str_contains($extractionsSrc, "\$extractionsMiniContext = ['view' => 'extracciones', 'modo' => 'lista'];")
        && str_contains($extractionsSrc, 'array_merge($extractionsMiniContext, $ownFilter)')
        && str_contains($extractionsSrc, "'pushUrl' => 'admin.php?' . \$query")
        && str_contains($extractionsSrc, "'href' => 'admin.php?' . \$query")
        && str_contains($extractionsSrc, "'get' => 'router.php?' . \$query"),
    'Cada bloque de Extracciones preserva el contexto de filtros, sobrescribe sólo el suyo y empuja su URL al historial.'
);

foreach (['grid-stack', 'assets/vendor/gridstack', "CRMAssetLoader.load('gridstack')", 'CoreDashboardGrid.mount(', 'data-dashboard-grid-', 'core_dashboard_grid_editor.php', 'core_dashboard_grid_reset_confirm.php', 'extracciones-dashboard-layout', 'extracciones-gridstack-v1'] as $extractionGridNeedle) {
    $assert(
        !str_contains($extractionsSrc, $extractionGridNeedle),
        'Extracciones no arrastra el resto de GridStack «' . $extractionGridNeedle . '».'
    );
}

$assert(
    str_contains($extractionsSrc, '>Descargar extractor</a>')
        && !str_contains($extractionsCatalogBlock, 'Descargar extractor'),
    'La descarga del ejecutable es una acción de la cabecera, no un bloque del catálogo del mini dashboard.'
);

$extractionsMiniStart = strpos($extractionsSrc, '// MD4-400: mini dashboard de área.');
$extractionsMiniEnd = strpos($extractionsSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$extractionsMiniBlock = ($extractionsMiniStart !== false && $extractionsMiniEnd !== false && $extractionsMiniEnd > $extractionsMiniStart)
    ? substr($extractionsSrc, $extractionsMiniStart, $extractionsMiniEnd - $extractionsMiniStart)
    : '';
$assert($extractionsMiniBlock !== '', 'El bloque del mini dashboard de Extracciones es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height', '<style'] as $extractionScrollNeedle) {
    $assert(!str_contains($extractionsMiniBlock, $extractionScrollNeedle), 'El mini dashboard de Extracciones no puede introducir «' . $extractionScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $extractionsMiniBlock) !== 1, 'El mini dashboard de Extracciones no fija color literal.');

$assert(
    str_contains($extractionsSrc, "new ListDefinition(\n            'extracciones'")
        || str_contains($extractionsSrc, "surface: new ListSurface('extraction-records'")
        && str_contains($extractionsSrc, "surface: new ListSurface('extraction-batches'"),
    'Los dos listados CoreList de Extracciones (registros y lotes) siguen intactos bajo el mini dashboard.'
);

// --- Gestión comercial -------------------------------------------------------
// El único caso del lote donde la vista operativa de destino
// (`views/propuestas_presupuestos.php`) no es el mismo fichero que resolvía
// el alias (`views/gestion.php`): no existe ningún enlace real a
// `section=resumen`, así que el alias real es `view=gestion` sin sección.
$gestionSrc = (string) file_get_contents($root . '/views/gestion.php');
$propuestasSrc = (string) file_get_contents($root . '/views/propuestas_presupuestos.php');

$assert(
    !str_contains($gestionSrc, "\$gestionSection === 'resumen'")
        && str_contains($gestionSrc, "include __DIR__ . '/propuestas_presupuestos.php';")
        && !str_contains($gestionSrc, 'gestion-dashboard-layout')
        && !str_contains($gestionSrc, "scope: 'gestion_dashboard'"),
    'Gestión resuelve `section=resumen` (el valor por defecto) incluyendo directamente la vista operativa real, sin dashboard GridStack propio.'
);

$assert(
    !str_contains($gestionSrc, 'http_build_query')
        && str_contains($gestionSrc, "if (\$gestionSection === 'facturacion') {")
        && str_contains($gestionSrc, "if (\$gestionSection === 'gastos') {"),
    'El alias de Gestión no reconstruye la query string: `$_GET` llega intacto a la vista de destino, y `facturacion`/`gastos` siguen resolviendo sus propias secciones.'
);

$assert(
    substr_count($propuestasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") === 1
        && strpos($propuestasSrc, "include __DIR__ . '/partials/module_hero.php'") < strpos($propuestasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'")
        && strpos($propuestasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'") < strpos($propuestasSrc, "include __DIR__ . '/partials/core_list_complete.php'"),
    'El mini dashboard de Gestión comercial se incluye una sola vez en `propuestas_presupuestos.php`, entre la cabecera y el compositor CoreList.'
);

$assert(
    str_contains($propuestasSrc, "'scope' => 'management_mini'")
        && !str_contains($propuestasSrc, "'scope' => 'gestion_dashboard'")
        && str_contains($propuestasSrc, "'layout_version' => 1")
        && str_contains($propuestasSrc, "'capacity' => 4"),
    'La persistencia de Gestión comercial estrena scope `management_mini` y no hereda las filas GridStack de `gestion_dashboard`.'
);

preg_match('/\$gestionMiniCatalog = \[(.+?)\n\];/s', $propuestasSrc, $gestionCatalogMatch);
$gestionCatalogBlock = (string) ($gestionCatalogMatch[1] ?? '');
$assert(
    substr_count($gestionCatalogBlock, "'card' => \$gestionMiniCard(") === 6
        && str_contains($propuestasSrc, "\$gestionMiniDefaults = ['propuestas', 'presupuestos', 'propuestas_enviadas', 'presupuestos_enviados'];")
        && str_contains($gestionCatalogBlock, "'presupuestos_aceptados' =>")
        && str_contains($gestionCatalogBlock, "'vencimientos' =>"),
    'El catálogo de Gestión comercial declara seis bloques CoreKpiCard para una capacidad de cuatro, con aceptados y vencimientos como alternativas.'
);

// Lo que se comprueba es el DESTINO sin filtro (`[]`), no el tono: los tonos
// 'info' y 'warning' que había aquí eran color por categoría y quedaron neutros
// en la neutralización de 2026-09.
$assert(
    str_contains($gestionCatalogBlock, "\$gestionMiniCard('propuestas', 'Propuestas', \$proposalCount, 'neutral', [])")
        && str_contains($gestionCatalogBlock, "\$gestionMiniCard('presupuestos', 'Presupuestos', \$budgetCount, 'neutral', [])")
        && str_contains($gestionCatalogBlock, "\$gestionMiniCard('propuestas_enviadas', 'Propuestas enviadas', \$proposalSentCount, 'neutral', [])"),
    'Propuestas, Presupuestos y Propuestas enviadas enlazan sin filtro: las propuestas no tienen listado propio en esta vista.'
);

foreach (["['status' => 'sent']", "['status' => 'accepted']"] as $gestionDestination) {
    $assert(
        str_contains($gestionCatalogBlock, $gestionDestination),
        'El bloque correspondiente de Gestión comercial conserva su destino filtrado real `' . $gestionDestination . '` sobre el listado de presupuestos.'
    );
}

$assert(
    !str_contains($propuestasSrc, 'grid-stack')
        && !str_contains($propuestasSrc, 'core_dashboard_grid_editor.php')
        && !str_contains($propuestasSrc, 'core_dashboard_grid_reset_confirm.php'),
    'Gestión comercial no introduce ningún resto de GridStack en su vista de destino.'
);

$gestionMiniStart = strpos($propuestasSrc, '// MD4-400: el mini dashboard se coloca');
$gestionMiniEnd = strpos($propuestasSrc, "include __DIR__ . '/partials/core_mini_dashboard.php'");
$gestionMiniBlock = ($gestionMiniStart !== false && $gestionMiniEnd !== false && $gestionMiniEnd > $gestionMiniStart)
    ? substr($propuestasSrc, $gestionMiniStart, $gestionMiniEnd - $gestionMiniStart)
    : '';
$assert($gestionMiniBlock !== '', 'El bloque del mini dashboard de Gestión comercial es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height'] as $gestionScrollNeedle) {
    $assert(!str_contains($gestionMiniBlock, $gestionScrollNeedle), 'El mini dashboard de Gestión comercial no puede introducir «' . $gestionScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $gestionMiniBlock) !== 1, 'El mini dashboard de Gestión comercial no fija color literal.');

$assert(
    str_contains($propuestasSrc, "\$coreListDefinition = new ListDefinition(\n    'propuestas-presupuestos'")
        && str_contains($propuestasSrc, "surface: new ListSurface('propuestas-presupuestos'"),
    'El listado CoreList de presupuestos sigue intacto bajo el mini dashboard.'
);

// --- Facturación -------------------------------------------------------------
$billingSrc = (string) file_get_contents($root . '/views/partials/gestion_facturacion.php');

$assert(
    str_contains($billingSrc, "\$billingViewMode = in_array(\$billingViewModeRaw, ['dashboard', 'list', 'composer', 'traceability'], true) ? \$billingViewModeRaw : 'list';")
        && str_contains($billingSrc, "if (\$billingViewMode === 'dashboard') {\n    \$billingViewMode = 'list';\n}"),
    'Facturación resuelve `mode` a `list` por defecto y normaliza `mode=dashboard` como alias: `composer` y `traceability` siguen siendo modos operativos reales.'
);

foreach (['billing_status', 'billing_fiscal', 'search', 'sort', 'per_page', 'page', 'billing_id', 'download_billing_draft'] as $billingParam) {
    $assert(
        str_contains($billingSrc, "\$_GET['" . $billingParam . "']"),
        'El alias de modo de Facturación conserva el parámetro `' . $billingParam . '` de la URL.'
    );
}

$assert(
    substr_count($billingSrc, "include __DIR__ . '/core_mini_dashboard.php'") === 1
        && strpos($billingSrc, "include __DIR__ . '/module_hero.php'") < strpos($billingSrc, "include __DIR__ . '/core_mini_dashboard.php'")
        && strpos($billingSrc, "include __DIR__ . '/core_mini_dashboard.php'") < strpos($billingSrc, "include __DIR__ . '/core_list_complete.php'")
        && str_contains($billingSrc, "<?php if (\$billingViewMode === 'list'): ?>\n    <?php\n        // MD4-400: el mini dashboard se coloca"),
    'El mini dashboard de Facturación se incluye una sola vez, sólo en el modo `list`, entre la cabecera y el compositor CoreList.'
);

$assert(
    str_contains($billingSrc, "'scope' => 'billing_mini'")
        && !str_contains($billingSrc, "'scope' => 'billing_dashboard'")
        && str_contains($billingSrc, "'layout_version' => 1")
        && str_contains($billingSrc, "'capacity' => 4"),
    'La persistencia de Facturación estrena scope `billing_mini` y no hereda las filas GridStack de `billing_dashboard`.'
);

preg_match('/\$billingMiniCatalog = \[(.+?)\n\];/s', $billingSrc, $billingCatalogMatch);
$billingCatalogBlock = (string) ($billingCatalogMatch[1] ?? '');
$assert(
    substr_count($billingCatalogBlock, "'card' => \$billingMiniCard(") === 6
        && str_contains($billingSrc, "\$billingMiniDefaults = ['documentos', 'borradores', 'emitidas', 'errores'];")
        && str_contains($billingCatalogBlock, "'aeat_ok' =>")
        && str_contains($billingCatalogBlock, "'pendiente' =>"),
    'El catálogo de Facturación declara seis bloques CoreKpiCard para una capacidad de cuatro, con AEAT OK y pendiente como alternativas.'
);

foreach (["['billing_status' => 'all']", "['billing_status' => 'draft']", "['billing_status' => 'issued']", "['billing_fiscal' => 'error']", "['billing_fiscal' => 'submitted']"] as $billingDestination) {
    $assert(
        str_contains($billingCatalogBlock, $billingDestination),
        'El bloque correspondiente de Facturación conserva su destino filtrado real `' . $billingDestination . '`.'
    );
}

$assert(
    str_contains($billingSrc, "\$billingMiniContext = ['view' => 'gestion', 'section' => 'facturacion', 'mode' => 'list'];")
        && str_contains($billingSrc, 'array_merge($billingMiniContext, $ownFilter)')
        && str_contains($billingSrc, "'pushUrl' => 'admin.php?' . \$query")
        && str_contains($billingSrc, "'href' => 'admin.php?' . \$query")
        && str_contains($billingSrc, "'get' => 'router.php?' . \$query"),
    'Cada bloque de Facturación preserva el contexto de filtros, sobrescribe sólo el suyo y empuja su URL al historial.'
);

foreach (['grid-stack', 'assets/vendor/gridstack', "CRMAssetLoader.load('gridstack')", 'CoreDashboardGrid.mount(', 'core_dashboard_grid_editor.php', 'core_dashboard_grid_reset_confirm.php', 'billing-dashboard-layout', 'billing-dashboard-gridstack-v1', 'Volver al dashboard'] as $billingGridNeedle) {
    $assert(
        !str_contains($billingSrc, $billingGridNeedle),
        'Facturación no arrastra el resto de GridStack ni el acceso «' . $billingGridNeedle . '».'
    );
}

$assert(
    str_contains($billingSrc, "\$moduleHeroDescription = \$billingViewMode === 'composer'")
        && !str_contains($billingSrc, 'Dashboard operativo fiscal con KPIs'),
    'La descripción de cabecera ya no ofrece una rama muerta para `mode=dashboard`, que nunca vuelve a producirse.'
);

$billingMiniStart = strpos($billingSrc, '// MD4-400: el mini dashboard se coloca');
$billingMiniEnd = strpos($billingSrc, "include __DIR__ . '/core_mini_dashboard.php'");
$billingMiniBlock = ($billingMiniStart !== false && $billingMiniEnd !== false && $billingMiniEnd > $billingMiniStart)
    ? substr($billingSrc, $billingMiniStart, $billingMiniEnd - $billingMiniStart)
    : '';
$assert($billingMiniBlock !== '', 'El bloque del mini dashboard de Facturación es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height'] as $billingScrollNeedle) {
    $assert(!str_contains($billingMiniBlock, $billingScrollNeedle), 'El mini dashboard de Facturación no puede introducir «' . $billingScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $billingMiniBlock) !== 1, 'El mini dashboard de Facturación no fija color literal.');

$assert(
    str_contains($billingSrc, "\$coreListDefinition = new ListDefinition(\n        'facturacion'")
        && str_contains($billingSrc, "surface: new ListSurface('facturacion'")
        && str_contains($billingSrc, "elseif (\$billingViewMode === 'traceability'): ?>")
        && str_contains($billingSrc, "if (\$billingViewMode === 'composer'):"),
    'El listado CoreList de Facturación y los modos `composer`/`traceability` siguen intactos bajo el mini dashboard.'
);

// --- Gastos ------------------------------------------------------------------
$gastosSrc = (string) file_get_contents($root . '/views/partials/gestion_gastos.php');

// La lista blanca puede crecer -`186caf5` le anadio `composer`-; lo que este
// contrato fija es el DEFECTO y el alias, no cuantos modos existan.
$assert(
    preg_match("/\\\$gastosMode = in_array\\(\\\$gastosModeRaw, \\[[^\\]]*'list'[^\\]]*\\], true\\) \\? \\\$gastosModeRaw : 'list';/", $gastosSrc) === 1
        && str_contains($gastosSrc, "if (\$gastosMode === 'dashboard') {\n    \$gastosMode = 'list';\n}"),
    'Gastos resuelve `mode` a `list` por defecto y normaliza `mode=dashboard` como alias sin rama propia.'
);

foreach (['search', 'expense_category', 'expense_relation', 'expense_tag', 'expense_from', 'expense_to', 'expense_linked', 'sort', 'page', 'per_page'] as $gastosParam) {
    $assert(
        str_contains($gastosSrc, "\$_GET['" . $gastosParam . "']"),
        'El alias de modo de Gastos conserva el parámetro `' . $gastosParam . '` de la URL.'
    );
}

$assert(
    substr_count($gastosSrc, "include __DIR__ . '/core_mini_dashboard.php'") === 1
        && strpos($gastosSrc, "include __DIR__ . '/module_hero.php'") < strpos($gastosSrc, "include __DIR__ . '/core_mini_dashboard.php'")
        && strpos($gastosSrc, "include __DIR__ . '/core_mini_dashboard.php'") < strpos($gastosSrc, "include __DIR__ . '/core_list_complete.php'"),
    'El mini dashboard de Gastos se incluye una sola vez, entre la cabecera y el compositor CoreList.'
);

$assert(
    str_contains($gastosSrc, "'scope' => 'expenses_mini'")
        && !str_contains($gastosSrc, "'scope' => 'gastos_dashboard'")
        && str_contains($gastosSrc, "'layout_version' => 1")
        && str_contains($gastosSrc, "'capacity' => 4"),
    'La persistencia de Gastos estrena scope `expenses_mini` y no hereda las filas GridStack de `gastos_dashboard`.'
);

preg_match('/\$gastosMiniCatalog = \[(.+?)\n\];/s', $gastosSrc, $gastosCatalogMatch);
$gastosCatalogBlock = (string) ($gastosCatalogMatch[1] ?? '');
$assert(
    substr_count($gastosCatalogBlock, "'card' => \$gastosMiniCard(") === 4
        && str_contains($gastosSrc, "\$gastosMiniDefaults = ['este_mes', 'ultimos_30', 'registros', 'vinculados'];"),
    'El catálogo de Gastos declara exactamente los cuatro bloques con destino filtrado real disponible.'
);

foreach (["'expense_from' => date('Y-m-01')", "'expense_from' => date('Y-m-d', strtotime('-30 days'))", "'expense_linked' => '1'"] as $gastosDestination) {
    $assert(
        str_contains($gastosCatalogBlock, $gastosDestination),
        'El bloque correspondiente de Gastos conserva su destino filtrado real `' . $gastosDestination . '`.'
    );
}

$assert(
    str_contains($gastosSrc, "\$gastosMiniContext = ['view' => 'gestion', 'section' => 'gastos', 'mode' => 'list'];")
        && str_contains($gastosSrc, 'array_merge($gastosMiniContext, $ownFilter)')
        && str_contains($gastosSrc, "'pushUrl' => 'admin.php?' . \$query")
        && str_contains($gastosSrc, "'href' => 'admin.php?' . \$query")
        && str_contains($gastosSrc, "'get' => 'router.php?' . \$query"),
    'Cada bloque de Gastos preserva el contexto de filtros, sobrescribe sólo el suyo y empuja su URL al historial.'
);

foreach (['grid-stack', 'assets/vendor/gridstack', "CRMAssetLoader.load('gridstack')", 'CoreDashboardGrid.mount(', 'core_dashboard_grid_editor.php', 'core_dashboard_grid_reset_confirm.php', 'gastos-dashboard-layout', 'gastos-gridstack-v2', 'Ver dashboard'] as $gastosGridNeedle) {
    $assert(
        !str_contains($gastosSrc, $gastosGridNeedle),
        'Gastos no arrastra el resto de GridStack ni el acceso «' . $gastosGridNeedle . '».'
    );
}

$gastosMiniStart = strpos($gastosSrc, '// MD4-400: el mini dashboard se coloca');
$gastosMiniEnd = strpos($gastosSrc, "include __DIR__ . '/core_mini_dashboard.php'");
$gastosMiniBlock = ($gastosMiniStart !== false && $gastosMiniEnd !== false && $gastosMiniEnd > $gastosMiniStart)
    ? substr($gastosSrc, $gastosMiniStart, $gastosMiniEnd - $gastosMiniStart)
    : '';
$assert($gastosMiniBlock !== '', 'El bloque del mini dashboard de Gastos es localizable para su verificación.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'min-w-[', 'min-width:', 'max-height'] as $gastosScrollNeedle) {
    $assert(!str_contains($gastosMiniBlock, $gastosScrollNeedle), 'El mini dashboard de Gastos no puede introducir «' . $gastosScrollNeedle . '».');
}
$assert(preg_match('/#[0-9a-fA-F]{6}\b/', $gastosMiniBlock) !== 1, 'El mini dashboard de Gastos no fija color literal.');

$assert(
    str_contains($gastosSrc, "\$coreListDefinition = new ListDefinition(\n        'gastos'")
        && str_contains($gastosSrc, "surface: new ListSurface('gastos'"),
    'El listado CoreList de Gastos sigue intacto bajo el mini dashboard.'
);

/* -------------------------------------------------------------------------
 * Tono: acento lateral, nunca cifra coloreada.
 * Documento dueno: PROMPTS/arquitectura/CONTRATO_CORE_KPI_CARD.md
 * ---------------------------------------------------------------------- */

$miniPartial = $partial;
$themeCssKpi = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');

$assert(
    str_contains($miniPartial, 'data-ds-accent="<?php echo $escape($slotTone); ?>"'),
    'El slot publica el tono del KPI para que --ds-accent se resuelva en su propio nodo.'
);

$assert(
    str_contains($themeCssKpi, 'html[data-ds-v2="1"][data-ds-dashboard-kpi="accented"] .core-mini-dashboard__slot[data-ds-accent]')
        && str_contains($themeCssKpi, 'border-inline-start-color: var(--ds-accent,'),
    'La receta accented pinta el estado como barra lateral en el mini dashboard y en el ribbon del Dashboard global.'
);

$assert(
    str_contains($themeCssKpi, 'html[data-ds-v2="1"] [data-core-kpi-card="1"] .core-kpi-card__value'),
    'El valor del KPI conserva la tinta neutra del contrato: el tono no colorea la cifra.'
);

$assert(
    str_contains($miniPartial, 'data-ds-surface="card"'),
    'El slot declara que el es la superficie, no un mero portador de rejilla.'
);

// CRMUI-052: regla invertida. El portador se declara; el resto recibe
// superficie por defecto. La propiedad que importa sigue siendo la misma: un
// slot que ES la tarjeta no puede quedarse transparente.
$assert(
    str_contains($themeCssKpi, '> [data-layout-item]:is([data-ds-layout-profile="external"]')
        && !str_contains($themeCssKpi, ':not([data-ds-surface]):not([class*="bg-"])'),
    'La regla solo vacia a quien se declara portador; un slot con superficie propia conserva fondo, borde y sombra.'
);

echo "\nFailures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
