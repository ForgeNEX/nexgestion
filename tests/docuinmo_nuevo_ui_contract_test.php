<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/docuinmo';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "docuinmo_nuevo_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$clients = $pdo->prepare('INSERT INTO clients (id, name) VALUES (?, ?)');
$users = $pdo->prepare('INSERT INTO users (id, name) VALUES (?, ?)');
for ($id = 1; $id <= 16; $id++) {
    $clients->execute([$id, 'Cliente ' . $id]);
    $users->execute([$id, 'Usuario ' . $id]);
}
$pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("UPDATE mod_docuinmo_phases SET label = '</script><script>globalThis.pwned=1</script>' WHERE operacion_tipo = 'COMPRA' AND slug = 'CAPTACION'");

$render = static function (array $permissions, array $query = [], ?array $actionResult = null) use ($moduleRoot, $pdo): string {
    $module_action_result = $actionResult;
    $_GET = $query + ['view' => 'docuinmo_nuevo'];
    $current_group_id = 9;
    $gestor_modulos = new class($permissions) {
        /** @param array<string, bool> $permissions */
        public function __construct(private array $permissions) {}
        public function tienePermiso(string $slug, string $permission, ?int $groupId): bool
        {
            return $slug === 'docuinmo' && $groupId === 9 && ($this->permissions[$permission] ?? false);
        }
    };
    ob_start();
    include $moduleRoot . '/views/nuevo.php';
    return (string) ob_get_clean();
};

$managerHtml = $render(['docuinmo_panel.gestionar' => true], ['client_id' => '7']);
$viewerHtml = $render(['docuinmo_nuevo.ver' => true]);
$errorHtml = $render(['docuinmo_panel.gestionar' => true], [], ['ok' => false, 'error' => '<mensaje inválido>']);
$parse = static function (string $html): ?DOMXPath {
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return $loaded ? new DOMXPath($document) : null;
};
$managerXPath = $parse($managerHtml);
$viewerXPath = $parse($viewerHtml);
$errorXPath = $parse($errorHtml);
$assertions = [];
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions[] = [$condition, $message];
};
$assert($managerXPath instanceof DOMXPath && $viewerXPath instanceof DOMXPath && $errorXPath instanceof DOMXPath,
    'Edición, consulta y error se parsean como HTML.');

if ($managerXPath instanceof DOMXPath && $viewerXPath instanceof DOMXPath && $errorXPath instanceof DOMXPath) {
    $form = $managerXPath->query('//form[@hx-post="router.php?view=docuinmo_panel&action=create_expediente"][@hx-target="#main-content"]')->item(0);
    $assert($form !== null, 'El alta conserva action, método POST y destino HTMX del formulario.');
    $assert(($managerXPath->query('//select[@id="di-nuevo-client"]/option[@value="7"][@selected]')?->length ?? 0) === 1,
        'El parámetro GET client_id conserva la preselección del cliente.');

    $expectedNames = [
        'client_id', 'operacion_tipo', 'operation_size', 'current_phase', 'property_address',
        'property_city', 'property_price', 'property_m2', 'property_rooms', 'property_baths',
        'responsable_firmas_user_id', 'responsable_marketing_user_id', 'notas',
    ];
    $missingNames = array_values(array_filter($expectedNames, static fn(string $name): bool =>
        ($managerXPath->query('//*[@name="' . $name . '"]')?->length ?? 0) !== 1));
    $assert($missingNames === [], 'Los names del payload se conservan: ' . implode(', ', $missingNames));

    $selects = $managerXPath->query('//form[@hx-post]//select');
    $assert(($selects?->length ?? 0) === 6
        && ($managerXPath->query('//form[@hx-post]//select[@data-core-select]')?->length ?? 0) === 6,
        'Los seis select conservan el nodo nativo como fuente y montan CoreSelect.');
    $assert(($managerXPath->query('//select[@id="di-nuevo-size"][@data-core-select-engine="native"]')?->length ?? 0) === 1
        && ($managerXPath->query('//select[@id="di-nuevo-client"][@data-core-select-engine="native"]')?->length ?? 0) === 0,
        'El enum de tamaño fuerza motor nativo; el catálogo grande de clientes conserva búsqueda adaptativa.');
    $missingFieldPrimitives = [];
    foreach ($managerXPath->query('//form[@hx-post]//input | //form[@hx-post]//select | //form[@hx-post]//textarea') ?: [] as $control) {
        if (!str_contains($control->getAttribute('class'), 'ui-field')) $missingFieldPrimitives[] = $control->getAttribute('name');
        $id = $control->getAttribute('id');
        $hasLabel = $control->parentNode?->nodeName === 'label'
            || ($id !== '' && ($managerXPath->query('//label[@for="' . $id . '"]')?->length ?? 0) > 0);
        if (!$hasLabel) $missingFieldPrimitives[] = $control->getAttribute('name') . ' (sin label asociado)';
    }
    $assert($missingFieldPrimitives === [], 'Los controles adoptan CoreForm y etiquetas: ' . implode(', ', $missingFieldPrimitives));

    $submit = $managerXPath->query('//form[@hx-post]//button[@type="submit"]')->item(0);
    $assert($submit !== null && str_contains($submit->getAttribute('class'), 'ui-btn'),
        'La acción Crear expediente usa CoreButton y conserva el tipo submit.');
    $assert(($managerXPath->query('//a[@href="router.php?view=docuinmo_panel"][@hx-get="router.php?view=docuinmo_panel"][@hx-push-url="true"][@hx-target="#main-content"]')?->length ?? 0) === 2,
        'Volver y Cancelar mantienen fallback HTML y semántica HTMX.');
    $assert(($viewerXPath->query('//form[@hx-post]')?->length ?? 0) === 0
        && ($viewerXPath->query('//*[@role="status"][@data-ds-accent="warning"]')?->length ?? 0) === 1,
        'El permiso de solo lectura no ofrece el formulario cuya action requiere gestionar.');
    $assert(($viewerXPath->query('//option[contains(.,"Cliente 1")]')?->length ?? 0) === 0,
        'La vista de solo lectura no carga ni expone el catálogo de clientes.');

    $assert(str_contains($managerHtml, 'window.CoreSelect.setOptions(phaseSel, options, selected)'),
        'El cambio de flujo usa CoreSelect.setOptions para sincronizar el selector dependiente.');
    $assert(str_contains($managerHtml, "opSel.dataset.diInit = '1'"),
        'El listener del flujo conserva su guard de inicialización tras swaps HTMX.');
    $assert(str_contains($managerHtml, 'window.CoreSelect.mount(moduleRoot)'),
        'CoreSelect monta acotado a la raíz del fragmento.');
    $assert(!str_contains($managerHtml, '</script><script>globalThis.pwned=1</script>')
        && str_contains($managerHtml, '\\u003C\\/script\\u003E'),
        'Las etiquetas de fases se serializan sin poder cerrar el bloque JSON ni inyectar scripts.');
    $assert(($errorXPath->query('//*[@role="alert"][@aria-live="assertive"][@data-ds-accent="danger"]')?->length ?? 0) === 1
        && !str_contains($errorHtml, '<mensaje inválido>'),
        'El error se anuncia accesiblemente y su contenido se escapa.');
}

$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$createView = null;
foreach ((array) ($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'docuinmo_nuevo') $createView = $view;
}
$createAction = null;
foreach ((array) ($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'create_expediente') $createAction = $action;
}
$assert(in_array('ver', (array) ($createView['permissions'] ?? []), true)
    && in_array('gestionar', (array) ($createView['permissions'] ?? []), true),
    'La vista conserva las capacidades del manifiesto.');
$assert(($createAction['view'] ?? '') === 'docuinmo_panel'
    && ($createAction['permission'] ?? '') === 'docuinmo_panel.gestionar'
    && in_array('POST', (array) ($createAction['methods'] ?? []), true),
    'La acción create_expediente conserva vista, permiso y método del manifiesto.');

$failed = array_values(array_filter($assertions, static fn(array $assertion): bool => !$assertion[0]));
if ($failed !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(array $assertion): string => '[FAIL] ' . $assertion[1], $failed)) . "\n");
    exit(1);
}

fwrite(STDOUT, 'docuinmo_nuevo_ui_contract_test: OK (' . count($assertions) . " contratos, SQLite :memory:)\n");
