<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/presupuestos.php';
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';

$install = static function (string $path) use ($pdo): void {
    $sql = (string) file_get_contents($path);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $pdo->exec($statement);
    }
};
$install($root . '/modules/gob_base/db/install.sqlite.sql');
$install($moduleRoot . '/db/install.sqlite.sql');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente UIX')");
$pdo->exec("INSERT INTO gob_presupuestos (id, numero, client_id, estado, tipo_obra, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, pec, version, origen, created_by) VALUES (1, 'PRE-UIX-0001', 1, 'borrador', 'reforma_integral', 1000, 13, 6, 0, 0, 1190, 1, 'manual', 1)");
$pdo->exec("INSERT INTO gob_presupuestos (id, numero, client_id, estado, tipo_obra, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, pec, version, origen, created_by) VALUES (2, 'PRE-UIX-0002', 1, 'pendiente_aprobacion', 'bano', 1500, 13, 6, 0, 0, 1785, 1, 'manual', 1)");

require_once $root . '/helpers.php';

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$allPermissions = [
    'gobp_presupuestos.ver', 'gobp_presupuestos.crear', 'gobp_presupuestos.editar',
    'gobp_presupuestos.eliminar', 'gobp_presupuestos.exportar', 'gobp_presupuestos.bulk',
    'gobp_presupuestos.duplicar', 'gobp_presupuestos.enviar', 'gobp_presupuestos.aprobar',
    'gobp_presupuesto_form.crear', 'gobp_presupuesto_form.editar',
    'gobp_banco_precios.ver',
];
$gestor_modulos = new class {
    /** @var array<string, bool> */
    public array $permissions = [];

    public function tienePermiso(string $module, string $permission, ?int $groupId): bool
    {
        return $module === 'gob_presupuestos' && $groupId === 5 && ($this->permissions[$permission] ?? false);
    }
};
$current_group_id = 5;
$module_action_result = null;
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    $warnings[] = $message;
    return true;
});

$render = static function (array $permissions, array $query = []) use (&$gestor_modulos, &$current_group_id, &$module_action_result, $pdo, $viewPath): string {
    $gestor_modulos->permissions = array_fill_keys($permissions, true);
    $_GET = ['view' => 'gobp_presupuestos'] + $query;
    ob_start();
    include $viewPath;
    return (string) ob_get_clean();
};

$allHtml = $render($allPermissions, ['q' => 'PRE-UIX', 'desde' => date('Y-m-01'), 'hasta' => date('Y-m-d')]);
$assert($warnings === [], 'El listado renderiza desde SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($allHtml, 'PRE-UIX-0001') && str_contains($allHtml, 'PRE-UIX-0002') && str_contains($allHtml, 'Cliente UIX'), 'El listado conserva fixture, estados y cliente.');
$assert(str_contains($allHtml, 'hx-get="router.php?view=gobp_presupuestos"')
    && str_contains($allHtml, 'hx-target="#go-presupuestos-region"')
    && str_contains($allHtml, 'hx-swap="outerHTML"')
    && str_contains($allHtml, 'hx-push-url="true"'), 'Filtros y navegación mantienen sus destinos, swap y push URL.');
$assert(str_contains($allHtml, 'name="q" value="PRE-UIX"')
    && str_contains($allHtml, 'name="desde" value="' . date('Y-m-01') . '"')
    && str_contains($allHtml, 'name="hasta" value="' . date('Y-m-d') . '"'), 'Los nombres y valores GET de búsqueda y rango de fechas se conservan.');
$assert(str_contains($allHtml, 'data-core-pines-modal-root="1"')
    && str_contains($allHtml, 'id="go-pre-preview-modal" x-data="Object.create($data)"')
    && str_contains($allHtml, 'role="dialog" aria-modal="true" aria-labelledby="go-pre-preview-title"')
    && !str_contains($allHtml, '@click.self='), 'La vista previa usa modal CorePines accesible sin cierre por backdrop.');
$assert(str_contains($allHtml, 'action=gobp_pre_export') && str_contains($allHtml, 'goPre.openEnviarPreview(')
    && str_contains($allHtml, 'goPre.aprobar(') && str_contains($allHtml, 'goPre.duplicar(')
    && str_contains($allHtml, 'goPre.eliminar('), 'Las acciones habilitadas conservan los handlers declarados.');
$viewSource = (string) file_get_contents($viewPath);
$assert(str_contains($viewSource, "&action=gobp_pre_bulk") && str_contains($viewSource, 'op: \'estado\', estado: est, ids: ids')
    && str_contains($viewSource, "input.name = 'ids[]'"), 'La edición masiva conserva ruta, operación y payload IDs.');
$assert(!str_contains($viewSource, 'f.innerHTML') && str_contains($viewSource, "input.type = 'hidden'")
    && str_contains($viewSource, "['format', 'csv']") && str_contains($viewSource, "['period', 'all']"), 'La exportación seleccionada compone sus campos ocultos por DOM seguro, sin controles visibles ni HTML manual.');

$restrictedHtml = $render(['gobp_presupuestos.ver']);
$restrictedDoc = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$restrictedLoaded = $restrictedDoc->loadHTML($restrictedHtml);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$assert($restrictedLoaded, 'El HTML restringido se puede parsear.');
if ($restrictedLoaded) {
    $xp = new DOMXPath($restrictedDoc);
    foreach ([
        '//*[@id="gobp-guide-nuevo"]', '//*[@id="gobp-guide-export"]',
        '//*[@id="gob-bulk-bar"]', '//input[@data-gob-check-all]',
        '//input[contains(concat(" ", normalize-space(@class), " "), " gob-row-check ")] ',
        '//a[@title="Editar"]', '//button[contains(@onclick,"goPre.duplicar(")]',
        '//button[contains(@onclick,"goPre.aprobar(")]', '//button[contains(@onclick,"goPre.openEnviarPreview(")]',
        '//button[contains(@onclick,"goPre.eliminar(")]',
    ] as $selector) {
        $assert($xp->query($selector)->length === 0, 'Solo lectura no muestra acción no autorizada: ' . $selector);
    }
    $assert($xp->query('//a[@hx-get="router.php?view=gobp_presupuesto_detalle&id=1"]')->length === 2, 'Solo lectura conserva acceso autorizado al detalle.');
}

$createOnly = $render(['gobp_presupuestos.ver', 'gobp_presupuestos.crear', 'gobp_presupuesto_form.crear']);
$createDoc = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$createDoc->loadHTML($createOnly);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$createXp = new DOMXPath($createDoc);
$assert($createXp->query('//*[@id="gobp-guide-nuevo"]')->length === 1
    && $createXp->query('//a[@title="Editar"]')->length === 0, 'Crear sin editar puede iniciar altas, no abrir acciones de actualización.');

$missingCreateView = $render(['gobp_presupuestos.ver', 'gobp_presupuestos.crear']);
$missingCreateViewDoc = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$missingCreateViewDoc->loadHTML($missingCreateView);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$assert((new DOMXPath($missingCreateViewDoc))->query('//*[@id="gobp-guide-nuevo"]')->length === 0, 'No se enlaza al asistente cuando falta su permiso de vista aunque exista el permiso de acción.');

$editOnly = $render(['gobp_presupuestos.ver', 'gobp_presupuestos.editar', 'gobp_presupuesto_form.editar']);
$editDoc = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$editDoc->loadHTML($editOnly);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$editXp = new DOMXPath($editDoc);
$assert($editXp->query('//*[@id="gobp-guide-nuevo"]')->length === 0
    && $editXp->query('//a[@title="Editar"]')->length === 2, 'Editar sin crear conserva actualización pero no muestra alta.');

$exportOnly = $render(['gobp_presupuestos.ver', 'gobp_presupuestos.exportar']);
$exportDoc = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$exportDoc->loadHTML($exportOnly);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$exportXp = new DOMXPath($exportDoc);
$assert($exportXp->query('//input[@data-gob-check-all]')->length === 1
    && $exportXp->query('//select[@id="go-bulk-estado"]')->length === 0
    && $exportXp->query('//button[@data-action="bulk-export"]')->length === 1, 'Exportar permite seleccionar/exportar, pero no cambiar estados.');
$assert($exportXp->query('//button[contains(@onclick,"goPre.openEnviarPreview(")]')->length === 0
    && $exportXp->query('//iframe[@title="Vista previa del presupuesto"]')->length === 0, 'Exportar sin enviar no muestra el flujo de envío.');

$sendOnly = $render(['gobp_presupuestos.ver', 'gobp_presupuestos.enviar']);
$sendDoc = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$sendDoc->loadHTML($sendOnly);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$sendXp = new DOMXPath($sendDoc);
$assert($sendXp->query('//button[contains(@onclick,"goPre.enviar(")]')->length === 1
    && $sendXp->query('//iframe[@title="Vista previa del presupuesto"]')->length === 0, 'Enviar sin exportar conserva envío directo y no carga PDF no autorizado.');

$bulkOnly = $render(['gobp_presupuestos.ver', 'gobp_presupuestos.bulk']);
$bulkDoc = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$bulkDoc->loadHTML($bulkOnly);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$bulkXp = new DOMXPath($bulkDoc);
$assert($bulkXp->query('//input[@data-gob-check-all]')->length === 1
    && $bulkXp->query('//select[@id="go-bulk-estado"]')->length === 1
    && $bulkXp->query('//button[@data-action="bulk-export"]')->length === 0, 'Bulk permite cambiar estado sin conceder exportación.');

$manifestActions = [
    'gobp_pre_delete' => ['gobp_presupuestos.eliminar', ['POST']],
    'gobp_pre_duplicar' => ['gobp_presupuestos.duplicar', ['POST']],
    'gobp_pre_estado' => ['gobp_presupuestos.editar', ['POST']],
    'gobp_pre_enviar' => ['gobp_presupuestos.enviar', ['POST']],
    'gobp_pre_bulk' => ['gobp_presupuestos.bulk', ['POST']],
    'gobp_pre_export' => ['gobp_presupuestos.exportar', ['GET', 'POST']],
    'gobp_pre_pdf' => ['gobp_presupuestos.exportar', ['GET', 'POST']],
    'gobp_pre_aprobar' => ['gobp_presupuestos.aprobar', ['POST']],
];
foreach ($manifestActions as $id => [$permission, $methods]) {
    $entry = null;
    foreach (($manifest['actions'] ?? []) as $action) {
        if (($action['view'] ?? '') === 'gobp_presupuestos' && ($action['id'] ?? '') === $id) $entry = $action;
    }
    $assert(($entry['permission'] ?? null) === $permission && ($entry['methods'] ?? null) === $methods, 'Manifest alinea permiso/métodos de ' . $id . '.');
    $assert(is_file($moduleRoot . '/actions/' . $id . '.php'), 'Existe handler declarado ' . $id . '.');
}
$saveAction = null;
$createAction = null;
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'gobp_pre_save') $saveAction = $action;
    if (($action['id'] ?? '') === 'gobp_pre_create') $createAction = $action;
}
$assert(($saveAction['view'] ?? null) === 'gobp_presupuesto_form'
    && ($saveAction['permission'] ?? null) === 'gobp_presupuestos.editar'
    && ($saveAction['methods'] ?? null) === ['POST'], 'El manifiesto conserva gobp_pre_save como acción exclusiva de actualización.');
$assert(($createAction['view'] ?? null) === 'gobp_presupuesto_form'
    && ($createAction['file'] ?? null) === 'gobp_pre_create.php'
    && ($createAction['permission'] ?? null) === 'gobp_presupuestos.crear'
    && ($createAction['methods'] ?? null) === ['POST'], 'El manifiesto declara un handler de alta con permiso crear y POST.');
$createHandler = (string)file_get_contents($moduleRoot . '/actions/gobp_pre_create.php');
$updateHandler = (string)file_get_contents($moduleRoot . '/actions/gobp_pre_save.php');
$saveImplementation = (string)file_get_contents($moduleRoot . '/actions/_pre_save_handler.php');
$routerSource = (string)file_get_contents($root . '/router.php');
$assert(str_contains($createHandler, "['gobp_presupuestos.crear']")
    && str_contains($createHandler, "(int)(\$_POST['id'] ?? 0) !== 0")
    && str_contains($updateHandler, "['gobp_presupuestos.editar']")
    && str_contains($updateHandler, "(int)(\$_POST['id'] ?? 0) <= 0"), 'Los handlers y guards impiden usar el permiso de alta para editar y viceversa.');
$assert(str_contains($createHandler, '_pre_save_handler.php') && str_contains($updateHandler, '_pre_save_handler.php')
    && str_contains($saveImplementation, 'HX-Redirect:') && str_contains($saveImplementation, 'beginTransaction()')
    && str_contains($saveImplementation, 'commit()') && str_contains($saveImplementation, 'rollBack()'), 'Ambas acciones reutilizan persistencia transaccional y el redirect existente.');
$assert(strpos($routerSource, '$gestor_modulos->tienePermiso($moduleSlug, $permissionKey') !== false
    && strpos($routerSource, '$gestor_modulos->tienePermiso($moduleSlug, $permissionKey') < strpos($routerSource, '$module_action_result = require $actionPath;'), 'El dispatcher comprueba permiso antes de incluir el handler.');

$document = new DOMDocument();
$libxmlState = libxml_use_internal_errors(true);
$loaded = $document->loadHTML($allHtml);
libxml_clear_errors();
libxml_use_internal_errors($libxmlState);
$assert($loaded, 'El HTML completo del listado se puede parsear.');
if ($loaded) {
    $xp = new DOMXPath($document);
    $controls = $xp->query('//form[@id="gobp-guide-filtros"]//input[not(@type="hidden")] | //form[@id="gobp-guide-filtros"]//select | //input[@data-gob-check-all] | //input[contains(concat(" ", normalize-space(@class), " "), " gob-row-check ")] | //div[@id="gob-bulk-bar"]//select');
    $assert($controls !== false && $controls->length === 11, 'Filtros, selección de todas/filas y estado masivo conservan once controles visibles esperados.');
    if ($controls !== false) foreach ($controls as $control) {
        $id = $control->getAttribute('id');
        $isChoice = strtolower($control->getAttribute('type')) === 'checkbox';
        $detail = $id . ' (type=' . $control->getAttribute('type') . ', class=' . $control->getAttribute('class') . ', aria=' . $control->getAttribute('aria-label') . ')';
        $assert($control->getAttribute('class') !== '' && str_contains($control->getAttribute('class'), 'ui-field'), 'Control visible usa primitive Core: ' . $detail);
        $assert($isChoice ? $control->getAttribute('aria-label') !== '' : ($id !== '' && $xp->query('//label[@for="' . $id . '"]')->length === 1), 'Control visible tiene nombre accesible asociado: ' . $detail);
        if (strtolower($control->tagName) === 'select') $assert($control->hasAttribute('data-core-select'), 'Cada select visible declara CoreSelect: ' . $detail);
    }
    $assert($xp->query('//input[@type="date"][@data-core-datepicker]')->length === 2, 'Los dos filtros de fecha declaran CoreDatepicker.');
    $assert($xp->query('//select[@id="go-pres-filter-est"][@data-core-select-engine="native"]')->length === 1
        && $xp->query('//select[@id="go-pres-filter-tip"][@data-core-select-engine="native"]')->length === 1
        && $xp->query('//select[@id="go-bulk-estado"][@data-core-select-engine="native"]')->length === 1, 'Los catálogos cortos declaran motor CoreSelect nativo.');
    $assert($xp->query('//select[@id="go-pres-filter-cli"][@data-core-select-search="true"]')->length === 1, 'El catálogo extenso de clientes conserva CoreSelect buscable.');
    $assert($xp->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1"]')->length === 1, 'El preview contiene exactamente un diálogo CorePines.');
}

restore_error_handler();
if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "gob_presupuestos_listado_uix_contract_test: OK (SQLite :memory:)\n");
