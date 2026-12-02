<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/docuinmo';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "docuinmo_admin_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("INSERT INTO mod_docuinmo_templates (operacion_tipo, phase, item_key, item_label, orden, obligatorio) VALUES ('COMPRA', 'CAPTACION', 'dni_cliente', 'DNI del cliente', 10, 1)");

$render = static function (array $permissions, ?array $actionResult = null) use ($moduleRoot, $pdo): string {
    $module_action_result = $actionResult;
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
    include $moduleRoot . '/views/admin.php';
    return (string) ob_get_clean();
};

$managerHtml = $render(['docuinmo_admin.gestionar' => true], ['ok' => true, 'message' => 'Guardado']);
$viewerHtml = $render(['docuinmo_admin.ver' => true]);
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
$assertions = [];
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions[] = [$condition, $message];
};
$assert($managerXPath instanceof DOMXPath && $viewerXPath instanceof DOMXPath, 'Las vistas de edición y consulta se parsean como HTML.');

if ($managerXPath instanceof DOMXPath && $viewerXPath instanceof DOMXPath) {
    $assert(($managerXPath->query('//a[@href="router.php?view=docuinmo_panel"][@hx-target="#main-content"]')?->length ?? 0) === 1,
        'El retorno al panel conserva fallback y navegación HTMX.');
    $assert(($managerXPath->query('//form[@hx-post="router.php?view=docuinmo_admin&action=save_template_item"]')?->length ?? 0) === 1,
        'El gestor conserva el alta en la ruta declarada.');
    $assert(($managerXPath->query('//form[@hx-post="router.php?view=docuinmo_admin&action=delete_template_item"]')?->length ?? 0) === 1,
        'El gestor conserva el borrado en la ruta declarada.');
    $assert(($viewerXPath->query('//form[@hx-post]')?->length ?? 0) === 0,
        'El usuario de consulta no recibe formularios mutables.');
    $assert(($viewerXPath->query('//p[contains(.,"solo lectura")]')?->length ?? 0) === 1,
        'El usuario de consulta recibe indicación explícita y mantiene los datos.');
    $assert(($viewerXPath->query('//li[contains(.,"DNI del cliente")]')?->length ?? 0) === 1,
        'La consulta de plantillas permanece visible en solo lectura.');

    $checkboxes = $managerXPath->query('//form[@hx-post="router.php?view=docuinmo_admin&action=save_template_item"]//input[@name="obligatorio"]');
    $assert(($checkboxes?->length ?? 0) === 2
        && $checkboxes->item(0)?->getAttribute('type') === 'hidden'
        && $checkboxes->item(0)?->getAttribute('value') === '0'
        && $checkboxes->item(1)?->getAttribute('type') === 'checkbox'
        && $checkboxes->item(1)?->getAttribute('value') === '1'
        && str_contains($checkboxes->item(1)?->getAttribute('class') ?? '', 'ui-field--choice'),
        'CoreChoice conserva el hidden 0 primero y el checkbox con su valor.');
    $assert(($managerXPath->query('//select[@data-core-select][@data-core-select-engine="native"]')?->length ?? 0) === 2,
        'Operación y fase declaran CoreSelect nativo para el selector de fase dinámico.');

    $buttonsWithoutPrimitive = [];
    foreach ($managerXPath->query('//button') ?: [] as $button) {
        if (!in_array('ui-btn', preg_split('/\s+/', trim($button->getAttribute('class'))) ?: [], true)) {
            $buttonsWithoutPrimitive[] = trim($button->textContent);
        }
    }
    $assert($buttonsWithoutPrimitive === [], 'Las acciones del gestor usan ui_button_classes().');
    $assert(($managerXPath->query('//*[@role="status"][@aria-live="polite"]')?->length ?? 0) === 1,
        'El feedback positivo mantiene semántica accesible.');
}

$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
foreach (['save_template_item', 'delete_template_item'] as $actionId) {
    $action = null;
    foreach ((array) ($manifest['actions'] ?? []) as $candidate) {
        if (($candidate['id'] ?? '') === $actionId) $action = $candidate;
    }
    $assert(($action['view'] ?? '') === 'docuinmo_admin'
        && ($action['permission'] ?? '') === 'docuinmo_admin.gestionar'
        && in_array('POST', (array) ($action['methods'] ?? []), true),
        "La action {$actionId} conserva vista, permiso y método declarados.");
}
$assert(str_contains($managerHtml, 'window.CoreSelect.mount(moduleRoot)'), 'CoreSelect monta sus selects dentro de la raíz del fragmento.');
$assert(str_contains($managerHtml, "opSel.dataset.diInit = '1'"), 'El listener de fases conserva guard idempotente tras swaps.');

$failed = array_values(array_filter($assertions, static fn(array $assertion): bool => !$assertion[0]));
if ($failed !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(array $assertion): string => '[FAIL] ' . $assertion[1], $failed)) . "\n");
    exit(1);
}

fwrite(STDOUT, 'docuinmo_admin_ui_contract_test: OK (' . count($assertions) . " contratos, SQLite :memory:)\n");
