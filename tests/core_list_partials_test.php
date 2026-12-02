<?php
declare(strict_types=1);

if (!function_exists('s')) {
    function s(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$render = static function (string $file, array $variables) use ($baseDir): string {
    extract($variables, EXTR_SKIP);
    ob_start();
    include $baseDir . DIRECTORY_SEPARATOR . $file;
    return (string) ob_get_clean();
};

$toolbar = $render('views/partials/core_table_toolbar.php', [
    'tableToolbarId' => 'external-orders-toolbar',
    'tableToolbarLeadingHtml' => '<strong>Pedidos</strong>',
    'tableToolbarContentHtml' => '<button type="button">Filtros</button>',
    'tableToolbarTrailingHtml' => '<button type="button">Nuevo</button>',
    'tableToolbarAttributes' => [
        'data-core-list-toolbar' => 'external-orders',
        'data-safe' => 'ok',
        'onclick' => null,
        'bad attr' => 'blocked',
    ],
]);
$assert(str_contains($toolbar, 'id="external-orders-toolbar"'), 'Toolbar admite identidad estable');
$assert(str_contains($toolbar, 'data-core-list-toolbar="external-orders"'), 'Toolbar admite atributos de contrato');
$assert(str_contains($toolbar, 'data-core-list-toolbar-region="leading"'), 'Toolbar admite region inicial');
$assert(str_contains($toolbar, 'data-core-list-toolbar-region="actions"'), 'Toolbar declara region de acciones');
$assert(!str_contains($toolbar, 'bad attr'), 'Toolbar descarta atributos invalidos');

$footer = $render('views/partials/core_table_footer.php', [
    'tableFooterId' => 'external-orders-footer',
    'tableFooterSummary' => 'Mostrando 1-10 de 42',
    'tableFooterPerPageControl' => '<select><option>10</option></select>',
    'tableFooterNav' => '<button type="button">Siguiente</button>',
    'tableFooterAttributes' => ['data-core-list-footer-scope' => 'external-orders'],
    'tableFooterSummaryAttributes' => ['aria-live' => 'polite'],
]);
$assert(str_contains($footer, 'id="external-orders-footer"'), 'Footer admite identidad estable');
$assert(str_contains($footer, 'data-core-list-footer="summary"'), 'Footer declara resumen semantico');
$assert(str_contains($footer, 'data-core-list-footer="per-page"'), 'Footer declara selector por pagina');
$assert(str_contains($footer, 'data-core-list-footer="pagination"'), 'Footer declara navegacion de paginas');
$assert(str_contains($footer, 'aria-live="polite"'), 'Footer admite atributos de accesibilidad');

$table = $render('views/partials/core_table.php', [
    'tableId' => 'external-orders-table',
    'tableColumns' => [
        ['id' => 'reference', 'label' => 'Referencia'],
        ['id' => 'status', 'label' => 'Estado', 'align' => 'right', 'attributes' => ['data-sort-key' => 'status']],
    ],
    'tableRowsHtml' => '<tr data-core-list-row="1"><td data-core-list-column="reference">EXT-1</td><td data-core-list-column="status">Activo</td></tr>',
    'tableBodyAttributes' => ['data-core-list-body' => 'external-orders'],
]);
$assert(str_contains($table, 'data-ds-component="core-table"'), 'Tabla declara superficie reutilizable');
$assert(str_contains($table, 'data-core-list-column="reference"'), 'Tabla declara encabezados de columna');
$assert(str_contains($table, 'data-sort-key="status"'), 'Tabla admite atributos por columna');
$assert(str_contains($table, 'data-core-list-body="external-orders"'), 'Tabla admite identidad de cuerpo');

$emptyTable = $render('views/partials/core_table.php', [
    'tableColumns' => [['id' => 'reference', 'label' => 'Referencia']],
    'tableEmptyMessage' => 'No hay pedidos.',
]);
$assert(str_contains($emptyTable, 'data-core-list-empty="1"'), 'Tabla compone estado vacio reutilizable');
$assert(str_contains($emptyTable, 'No hay pedidos.'), 'Tabla permite mensaje vacio de dominio');

$header = $render('views/partials/core_list_header.php', [
    'coreListHeaderId' => 'external-orders-header',
    'coreListHeaderEyebrow' => 'Operativa',
    'coreListHeaderTitle' => 'Pedidos',
    'coreListHeaderDescription' => 'Seguimiento de pedidos activos.',
    'coreListHeaderMetaHtml' => '<span>42 activos</span>',
    'coreListHeaderActionsHtml' => '<button type="button">Nuevo pedido</button>',
    'coreListHeaderAttributes' => ['data-core-list-header-scope' => 'external-orders'],
]);
$assert(str_contains($header, 'data-ds-component="core-list-header"'), 'Header declara componente reutilizable');
$assert(str_contains($header, 'data-core-list-header="title"'), 'Header declara titulo semantico');
$assert(str_contains($header, 'data-core-list-header="actions"'), 'Header declara region de acciones');
$assert(str_contains($header, 'data-core-list-header-scope="external-orders"'), 'Header admite scope de listado');

$surface = $render('views/partials/core_list_surface.php', [
    'coreListSurfaceId' => 'external-orders-surface',
    'coreListSurfaceAttributes' => ['data-core-list' => 'external-orders', 'data-core-list-contract' => 'v1'],
    'coreListSurfaceModeNavHtml' => '<nav>Lista</nav>',
    'coreListSurfaceToolbarHtml' => '<div>Controles</div>',
    'coreListSurfaceFiltersHtml' => '<form>Filtros</form>',
    'coreListSurfaceColumnsHtml' => '<div>Columnas</div>',
    'coreListSurfaceFeedbackHtml' => '<p>Actualizado</p>',
    'coreListSurfaceDataHtml' => '<table><tbody><tr><td>Pedido</td></tr></tbody></table>',
    'coreListSurfaceFooterHtml' => '<div>Paginacion</div>',
]);
$assert(str_contains($surface, 'data-ds-component="core-list-surface"'), 'Superficie declara componente reutilizable');
$assert(str_contains($surface, 'data-core-list="external-orders"'), 'Superficie conserva contrato CoreList del dominio');
$assert(str_contains($surface, 'data-core-list-region="toolbar"'), 'Superficie declara region de controles');
$assert(str_contains($surface, 'data-core-list-region="data"'), 'Superficie declara region de datos');
$assert(str_contains($surface, 'data-core-list-region="footer"'), 'Superficie declara region de paginacion');

$modeNav = $render('views/partials/core_list_mode_nav.php', [
    'coreListModeNavId' => 'external-orders-mode-nav',
    'coreListModeNavHtml' => '<button type="button">Lista</button>',
    'coreListModeNavAttributes' => ['data-core-list-mode-nav-scope' => 'external-orders'],
]);
$assert(str_contains($modeNav, 'data-ds-component="core-list-mode-nav"'), 'Franja de acciones declara componente reutilizable');
$assert(str_contains($modeNav, 'data-core-list-mode-nav="actions"'), 'Franja de acciones declara region semantica');
$assert(str_contains($modeNav, 'data-core-list-mode-nav-scope="external-orders"'), 'Franja de acciones admite scope de listado');

$whiteboardsSource = (string) file_get_contents($baseDir . '/views/whiteboards.php');
$assert(str_contains($whiteboardsSource, "new ListDefinition(\n            'whiteboards'") && str_contains($whiteboardsSource, "contractVersion: 'v2'"), 'Pizarras declara una definición CoreList v2 completa.');
$assert(str_contains($whiteboardsSource, "include __DIR__ . '/partials/core_list_complete.php';"), 'Pizarras delega su representación tabular al compositor v2.');
$assert(str_contains($whiteboardsSource, "ListSearch::server('search'") && str_contains($whiteboardsSource, "new ListFilter('client_id'") && str_contains($whiteboardsSource, "new ListFilter('prospect_id'"), 'Pizarras declara búsqueda y filtros CRM en servidor.');
$assert(!str_contains($whiteboardsSource, 'renderWhiteboardGrid') && !str_contains($whiteboardsSource, 'whiteboards-grid-per-page'), 'Pizarras elimina filtrado y paginación locales reemplazados por CoreList.');

$tasksSource = (string) file_get_contents($baseDir . '/views/tareas.php');
$assert(str_contains($tasksSource, "new ListDefinition(\n                'tareas'"), 'Tareas declara una definición CoreList completa');
$assert(str_contains($tasksSource, "contractVersion: 'v2'") && str_contains($tasksSource, "core_list_complete.php"), 'Tareas delega su representación tabular al compositor v2');
$assert(!str_contains($tasksSource, "include __DIR__ . '/partials/core_list_mode_nav.php';"), 'Tareas conserva un único selector de modo en el hero del módulo.');
$assert(str_contains($tasksSource, 'data-tasks-mode-switcher="hero"'), 'Tareas sitúa Lista, Kanban y Plan en las acciones del hero.');

$notesSource = (string) file_get_contents($baseDir . '/views/notas.php');
$assert(str_contains($notesSource, "'data-core-list' => 'notas'"), 'Notas adopta la superficie CoreList');
$assert(str_contains($notesSource, "? 'table' : 'collection'"), 'Notas declara tabla y cuadricula como representaciones del mismo listado');
$assert(str_contains($notesSource, 'data-notes-view-mode="lista"'), 'Notas integra sus modos de vista en el hero del módulo');
$assert(str_contains($notesSource, 'data-note-category-manage-open="1"'), 'Notas integra la gestión de categorías en el hero del módulo');

$submissionsSource = (string) file_get_contents($baseDir . '/views/formularios/submissions.php');
$assert(str_contains($submissionsSource, "new ListDefinition(\n            'formularios-submissions'") && str_contains($submissionsSource, "contractVersion: 'v2'"), 'Formularios adopta la superficie CoreList v2');
$assert(str_contains($submissionsSource, '$coreListModeNavHtml') && str_contains($submissionsSource, 'data-quick-view'), 'Formularios conserva sus vistas rápidas de dominio.');
$assert(str_contains($submissionsSource, 'data-core-list-column="estado"'), 'Formularios declara sus columnas dentro del contrato CoreList');
$assert(str_contains($submissionsSource, 'data-core-select-placeholder="Asignado a"'), 'Formularios usa CoreSelect para la asignacion inline');
$assert(!str_contains($submissionsSource, 'formularios-submission-status-select'), 'Formularios no conserva el selector visual propio de estados');
$assert(!str_contains($submissionsSource, 'formulariosSubmissionApplyStatusStyle'), 'Formularios no inyecta estilos inline en el selector de estados');
$assert(!str_contains($submissionsSource, 'data-grid-col="relacion"'), 'Formularios integra el perfil CRM en remitente sin duplicar columna de relación');
$assert(str_contains($submissionsSource, 'data-core-hover-card="1"'), 'Formularios muestra información del perfil con hover card compartida');

$knowledgeSource = (string) file_get_contents($baseDir . '/views/partials/knowledge/_books_table.php');
$assert(str_contains($knowledgeSource, "new ListDefinition(\n    'knowledge'") && str_contains($knowledgeSource, "contractVersion: 'v2'"), 'Conocimiento adopta la superficie CoreList v2');
$knowledgeViewSource = (string) file_get_contents($baseDir . '/views/knowledge.php');
$assert(str_contains($knowledgeViewSource, '$knowledgeModeNavHtml') && str_contains($knowledgeViewSource, 'module_hero.php'), 'Conocimiento mantiene la navegación de modos en el hero.');

$budgetsSource = (string) file_get_contents($baseDir . '/views/propuestas_presupuestos.php');
$assert(str_contains($budgetsSource, "new ListDefinition(\n    'propuestas-presupuestos'") && str_contains($budgetsSource, "contractVersion: 'v2'"), 'Presupuestos adopta la superficie CoreList v2.');
$assert(str_contains($budgetsSource, "ListSearch::server('search'") && str_contains($budgetsSource, 'LOWER(COALESCE(b.title'), 'Presupuestos busca en servidor por título y relaciones.');
$assert(str_contains($budgetsSource, 'data-core-list-row="<?php echo $bid; ?>"'), 'Presupuestos conserva filas ricas bajo el contrato CoreList.');
$assert(str_contains($budgetsSource, 'data-status-select="1"') && str_contains($budgetsSource, 'data-core-hover-card="1"'), 'Presupuestos conserva estado inline y hover de entidad.');
$assert(!str_contains($budgetsSource, 'pp-budgets-table') && !str_contains($budgetsSource, 'bindSortControl'), 'Presupuestos elimina chrome y ciclo de vida locales reemplazados.');

$intranetSource = (string) file_get_contents($baseDir . '/views/intranet.php');
$assert(str_contains($intranetSource, "'data-core-list' => 'intranet'"), 'Anuncios adopta la superficie CoreList');
$assert(str_contains($intranetSource, '$coreListSurfaceDataMode = \'collection\';'), 'Anuncios declara su representacion editorial como coleccion');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
