<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/docuinmo';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "docuinmo_panel_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

require_once $root . '/helpers.php';

$makeDatabase = static function (bool $withClients = true) use ($moduleRoot): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if ($withClients) {
        $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente reciente'), (2, 'Cliente antiguo'), (3, 'Cliente de otra fase')");
        $pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Agente de prueba')");
    }
    $pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
    return $pdo;
};

$pdo = $makeDatabase();
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
require_once $moduleRoot . '/views/_helpers.php';

$insertExpediente = $pdo->prepare('INSERT INTO mod_docuinmo_expedientes (id, client_id, code, titulo, operacion_tipo, estado, current_phase, property_address, property_price, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)');
$insertExpediente->execute([1, 1, 'DI-001', 'Expediente reciente', 'COMPRA', 'ACTIVO', 'CAPTACION', 'Calle Uno', 200000, date('Y-m-d H:i:s', time() - 86400)]);
$insertExpediente->execute([2, 2, 'DI-002', 'Expediente antiguo', 'COMPRA', 'PAUSADO', 'CAPTACION', 'Calle Dos', 100000, date('Y-m-d H:i:s', time() - 5 * 86400)]);
$insertExpediente->execute([3, 3, 'DI-003', 'Expediente otra fase', 'VENTA', 'BLOQUEADO', 'VISITAS', 'Calle Tres', 300000, date('Y-m-d H:i:s', time() - 20 * 86400)]);

$render = static function (array $query = [], array $permissions = [], ?PDO $database = null, ?array $actionResult = null) use ($moduleRoot, $pdo): string {
    $pdo = $database ?? $pdo;
    $_GET = $query + ['view' => 'docuinmo_panel'];
    $module_action_result = $actionResult;
    $current_group_id = 7;
    $gestor_modulos = new class($permissions) {
        /** @param array<string, bool> $permissions */
        public function __construct(private array $permissions) {}
        public function tienePermiso(string $slug, string $permission, int $groupId): bool
        {
            return $slug === 'docuinmo' && $groupId === 7 && ($this->permissions[$permission] ?? false);
        }
    };
    ob_start();
    include $moduleRoot . '/views/panel.php';
    return (string) ob_get_clean();
};

$managerPermissions = [
    'docuinmo_panel.ver' => true,
    'docuinmo_panel.gestionar' => true,
    'docuinmo_nuevo.ver' => true,
    'docuinmo_ajustes.ver' => true,
    'docuinmo_expediente.ver' => true,
    'docuinmo_expediente.gestionar' => true,
];
$viewerPermissions = [
    'docuinmo_panel.ver' => true,
    'docuinmo_expediente.ver' => true,
];

$renderWarnings = [];
set_error_handler(static function (int $severity, string $message) use (&$renderWarnings): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    $renderWarnings[] = $message;
    return true;
});
$kanbanHtml = $render(['modo' => 'kanban'], $managerPermissions);
$viewerKanbanHtml = $render(['modo' => 'kanban'], $viewerPermissions);
$listHtml = $render(['modo' => 'lista'], $managerPermissions);
$filteredAgeHtml = $render(['tab_panel' => 'busqueda', 'min_days' => '3'], $managerPermissions);
$filteredMaxAgeHtml = $render(['tab_panel' => 'busqueda', 'max_days' => '2'], $managerPermissions);
$filteredPriceHtml = $render(['tab_panel' => 'busqueda', 'min_price' => '150000', 'max_price' => '250000'], $managerPermissions);
$noResultsHtml = $render(['tab_panel' => 'busqueda', 'q' => 'sin-coincidencias'], $managerPermissions);
$activityHtml = $render(['tab_panel' => 'actividad'], $managerPermissions);
$successHtml = $render(['modo' => 'lista'], $managerPermissions, null, ['ok' => true, 'message' => 'Guardado']);
$failureHtml = $render(['modo' => 'lista'], $managerPermissions, null, ['ok' => false, 'error' => 'Rechazado']);
restore_error_handler();

$assertions = [];
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions[] = [$condition, $message];
};
$assert($renderWarnings === [], 'Los modos del panel se renderizan sin warnings: ' . implode(' | ', $renderWarnings));

$parse = static function (string $html): ?DOMXPath {
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return $loaded ? new DOMXPath($document) : null;
};
$kanbanXPath = $parse($kanbanHtml);
$viewerXPath = $parse($viewerKanbanHtml);
$listXPath = $parse($listHtml);
$searchXPath = $parse($filteredAgeHtml);
$assert($kanbanXPath instanceof DOMXPath && $viewerXPath instanceof DOMXPath && $listXPath instanceof DOMXPath && $searchXPath instanceof DOMXPath, 'Kanban, lista y búsqueda se parsean como HTML.');

if ($kanbanXPath instanceof DOMXPath && $viewerXPath instanceof DOMXPath && $listXPath instanceof DOMXPath && $searchXPath instanceof DOMXPath) {
    $assert(($kanbanXPath->query('//a[@href="router.php?view=docuinmo_nuevo"]')?->length ?? 0) === 1, 'La acción de crear se muestra al grupo autorizado para la vista nueva y la action.');
    $assert(($viewerXPath->query('//a[contains(@href,"docuinmo_nuevo")]')?->length ?? 0) === 0, 'La acción de crear se oculta al grupo de solo lectura.');
    $assert(($kanbanXPath->query('//a[@href="router.php?view=docuinmo_ajustes"]')?->length ?? 0) > 0, 'La navegación a Ajustes conserva fallback y solo aparece con acceso.');
    $assert(($viewerXPath->query('//a[contains(@href,"docuinmo_ajustes")]')?->length ?? 0) === 0, 'Ajustes no se enlaza a grupos sin acceso a esa vista.');
    $assert(($kanbanXPath->query('//article[@data-docuinmo-card="1"][@draggable="true"]')?->length ?? 0) > 0, 'El gestor conserva el drag-and-drop del Kanban.');
    $assert(($viewerXPath->query('//article[@data-docuinmo-card="1"][@draggable]')?->length ?? 0) === 0, 'El grupo de solo lectura no recibe cards arrastrables.');
    $assert(!str_contains($viewerKanbanHtml, 'data-fragment-script="docuinmo-panel-kanban"'), 'La vista sin permiso de avance no monta listeners de drag-and-drop.');
    $assert(str_contains($kanbanHtml, 'CoreSelect.mount(moduleRoot)'), 'CoreSelect monta dentro del fragmento para filtros HTMX.');
    $assert(($kanbanXPath->query('//select[@data-core-select][@data-core-select-engine="native"]')?->length ?? 0) === 2, 'Los dos filtros rápidos conservan selects nativos CoreSelect.');
    $assert(($searchXPath->query('//select[@data-core-select][@data-core-select-engine="native"]')?->length ?? 0) === 1, 'El selector avanzado de operación consume CoreSelect nativo.');

    $formsWithoutTarget = [];
    foreach ($kanbanXPath->query('//form[@hx-get]') ?: [] as $form) {
        if ($form->getAttribute('hx-target') !== '#main-content') $formsWithoutTarget[] = $form->getAttribute('hx-get');
    }
    $assert($formsWithoutTarget === [], 'El filtro conserva hx-target=#main-content.');

    $legacyControls = [];
    $unnamedControls = [];
    foreach ($searchXPath->query('//input[not(@type="hidden")] | //select') ?: [] as $control) {
        $classes = preg_split('/\s+/', trim($control->getAttribute('class'))) ?: [];
        if (!in_array('ui-field', $classes, true)) $legacyControls[] = $control->getAttribute('name');
        $forLabel = $control->hasAttribute('id')
            && ($searchXPath->query('//label[@for="' . addslashes($control->getAttribute('id')) . '"]')?->length ?? 0) > 0;
        if (!$forLabel && !$control->hasAttribute('aria-label') && !$control->hasAttribute('aria-labelledby')) $unnamedControls[] = $control->getAttribute('name');
    }
    $assert($legacyControls === [], 'Los controles de búsqueda avanzada consumen CoreForm: ' . implode(', ', $legacyControls));
    $assert($unnamedControls === [], 'Los controles de búsqueda avanzada tienen nombre accesible: ' . implode(', ', $unnamedControls));

    $unstyledButtons = 0;
    foreach ($searchXPath->query('//button') ?: [] as $button) {
        if (!in_array('ui-btn', preg_split('/\s+/', trim($button->getAttribute('class'))) ?: [], true)) $unstyledButtons++;
    }
    $assert($unstyledButtons === 0, 'Los botones HTML restantes usan ui_button_classes().');

    $selectedLinks = $kanbanXPath->query('//a[@aria-current="page"]');
    $invalidSelectedLinks = [];
    foreach ($selectedLinks ?: [] as $link) {
        if (!str_contains($link->getAttribute('class'), 'ui-selectable')) $invalidSelectedLinks[] = $link->textContent;
    }
    $assert($invalidSelectedLinks === [], 'El estado actual de navegación usa ui_selectable_classes() y aria-current.');

    $invalidBadges = [];
    foreach ($listXPath->query('//*[@data-ds-component="badge"]') ?: [] as $badge) {
        $classes = preg_split('/\s+/', trim($badge->getAttribute('class'))) ?: [];
        $tone = $badge->getAttribute('data-ds-accent');
        if ($badge->getAttribute('data-ds-accent-role') !== 'badge'
            || array_diff(preg_split('/\s+/', trim(ui_badge_classes($tone, 'soft', 'xs', true))) ?: [], $classes) !== []) {
            $invalidBadges[] = trim($badge->textContent);
        }
    }
    $assert($invalidBadges === [], 'Las insignias de lista emiten la primitive y tono semántico: ' . implode(', ', $invalidBadges));

    $listRows = $listXPath->query('//tr[@hx-get]');
    $assert(($listRows?->length ?? 0) === 3, 'La lista conserva los tres expedientes sin modificar la navegación de filas.');
    $assert(($parse($filteredAgeHtml)?->query('//article[contains(.,"Cliente antiguo")]')?->length ?? 0) === 1
        && ($parse($filteredAgeHtml)?->query('//article[contains(.,"Cliente reciente")]')?->length ?? 0) === 0,
        'El filtro min_days conserva el cálculo SQLite por antigüedad.');
    $assert(($parse($filteredMaxAgeHtml)?->query('//article[contains(.,"Cliente reciente")]')?->length ?? 0) === 1
        && ($parse($filteredMaxAgeHtml)?->query('//article[contains(.,"Cliente antiguo")]')?->length ?? 0) === 0,
        'El filtro max_days conserva el cálculo SQLite por antigüedad.');
    $assert(($parse($filteredPriceHtml)?->query('//article[contains(.,"Cliente reciente")]')?->length ?? 0) === 1
        && ($parse($filteredPriceHtml)?->query('//article[contains(.,"Cliente antiguo") or contains(.,"Cliente de otra fase")]')?->length ?? 0) === 0,
        'El filtro de rango de precio conserva ambos límites.');
    $assert(($parse($noResultsHtml)?->query('//*[@data-core-state-kind="no_results"]')?->length ?? 0) === 1, 'La búsqueda vacía usa CoreStates no_results.');
    $assert(($parse($activityHtml)?->query('//*[@data-core-state-kind="empty"]')?->length ?? 0) === 1, 'La actividad vacía usa CoreStates empty.');
    $assert(($parse($successHtml)?->query('//*[@role="status"][@aria-live="polite"]')?->length ?? 0) === 1, 'El feedback correcto conserva anuncio accesible.');
    $assert(($parse($failureHtml)?->query('//*[@role="alert"][@aria-live="assertive"]')?->length ?? 0) === 1, 'El feedback de error conserva anuncio urgente.');
}

$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$advanceAction = null;
foreach ((array) ($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'advance_phase') $advanceAction = $action;
}
$fetchRoute = [];
if (preg_match('/fetch\([\'\"]router\.php\?view=([^&\'\"]+)&action=([^\'\"]+)[\'\"]/', $kanbanHtml, $match) === 1) {
    $fetchRoute = ['view' => $match[1], 'action' => $match[2]];
}
$assert($fetchRoute === ['view' => 'docuinmo_expediente', 'action' => 'advance_phase'], 'El drag despacha al par view/action declarado en el manifest.');
$assert(($advanceAction['view'] ?? '') === ($fetchRoute['view'] ?? null)
    && ($advanceAction['permission'] ?? '') === 'docuinmo_expediente.gestionar'
    && in_array('POST', (array)($advanceAction['methods'] ?? []), true),
    'La ruta de avance conserva permiso y método POST del manifest.');
$assert(str_contains($kanbanHtml, "fd.append('id', card.dataset.id)")
    && str_contains($kanbanHtml, "fd.append('current_phase', newPhase)"),
    'El drag-and-drop conserva los names y payload que espera advance_phase.');
$assert(str_contains((string)file_get_contents($moduleRoot . '/views/panel.php'), 'TIMESTAMPDIFF(SECOND, e.created_at, CURRENT_TIMESTAMP)'),
    'El filtro de antigüedad declara una expresión compatible con el driver MySQL.');

$brokenPdo = $makeDatabase(false);
$safeErrorHtml = $render([], $managerPermissions, $brokenPdo);
$safeErrorXPath = $parse($safeErrorHtml);
$assert($safeErrorXPath instanceof DOMXPath
    && ($safeErrorXPath->query('//*[@data-core-state-kind="error"][@role="alert"]')?->length ?? 0) === 1,
    'Una excepción se presenta como CoreStates error accesible.');
$assert(!str_contains($safeErrorHtml, 'no such table') && !str_contains($safeErrorHtml, 'getTraceAsString')
    && !str_contains($safeErrorHtml, 'panel.php:'),
    'La respuesta de error no expone excepción, ruta ni stack trace al navegador.');

$failed = array_values(array_filter($assertions, static fn(array $assertion): bool => !$assertion[0]));
if ($failed !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(array $assertion): string => '[FAIL] ' . $assertion[1], $failed)) . "\n");
    exit(1);
}

fwrite(STDOUT, 'docuinmo_panel_ui_contract_test: OK (' . count($assertions) . " contratos, SQLite :memory:)\n");
