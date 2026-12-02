<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$module = $root . '/modules/real_estate';
$viewPath = $module . '/views/form.php';
$renderOnly = in_array('--render', $argv, true);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "real_estate_form_uix_contract_test: pdo_sqlite no disponible\n");
    exit(2);
}

require_once $root . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, group_id INTEGER, name TEXT NOT NULL, status TEXT DEFAULT \'active\')');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY)');
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';

$installSql = (string) file_get_contents($module . '/db/install.sqlite.sql');
$pdo->exec($installSql);

$viewSource = (string) file_get_contents($viewPath);
$actionSource = (string) file_get_contents($module . '/actions/save.php');
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);

$moduleActionResult = null;
$id = 0;
$_GET = ['id' => $id, 'view' => 're_form'];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    $warnings[] = $message;
    return true;
});
ob_start();
include $viewPath;
$html = (string) ob_get_clean();
restore_error_handler();

if ($renderOnly) {
    echo $html;
    exit(0);
}

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$assert($warnings === [], 'La vista real renderiza en SQLite sin warnings: ' . implode(' | ', $warnings));
$saveAction = null;
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'save_property' && ($action['view'] ?? '') === 're_form') {
        $saveAction = $action;
        break;
    }
}
$assert(($saveAction['permission'] ?? null) === 're_form.gestionar'
    && ($saveAction['methods'] ?? null) === ['POST'], 'El contrato manifest de save_property conserva permiso y método.');
$assert(str_contains($viewSource, 'router.php?view=re_form&action=save_property')
    && str_contains($viewSource, 'hx-target="#main-content"')
    && str_contains($viewSource, 'hx-swap="innerHTML"'), 'El flujo HTMX de guardado conserva URL, target y swap.');
$assert(str_contains($viewSource, 'data-core-pines-tabs="1"')
    && str_contains($viewSource, 'data-core-pines-tab-trigger="1"')
    && str_contains($viewSource, 'data-core-pines-tabs-panel="1"'), 'Las pestañas usan el contrato CorePines.');
$assert(str_contains($viewSource, "include __DIR__ . '/../../../views/partials/module_hero.php';"), 'La cabecera consume CoreHero.');
$assert(!str_contains($viewSource, 'innerHTML = items.map'), 'El geocoder no concatena respuesta externa dentro de HTML.');
$assert(str_contains($viewSource, 'textContent =') && str_contains($viewSource, 're:coords-picked'), 'El geocoder renderiza texto seguro y mantiene el enlace de coordenadas.');
$assert(!str_contains($viewSource, 'window.addEventListener(\'re:coords-picked\''), 'El listener de coordenadas queda en el fragmento y no en window.');

$dom = new DOMDocument();
$previousLibxml = libxml_use_internal_errors(true);
$loaded = $dom->loadHTML($html);
libxml_clear_errors();
libxml_use_internal_errors($previousLibxml);
$assert($loaded, 'El HTML renderizado se puede parsear.');

if ($loaded) {
    $xpath = new DOMXPath($dom);
    $formNodes = $xpath->query('//form[@id="re-property-form"]');
    $assert($formNodes !== false && $formNodes->length === 1, 'Se renderiza el formulario principal de ficha.');
    $form = $formNodes?->item(0);
    if ($form instanceof DOMElement) {
        $assert($form->getAttribute('hx-post') === 'router.php?view=re_form&action=save_property', 'El formulario principal conserva la action declarada.');
        $assert($form->getAttribute('hx-target') === '#main-content' && $form->getAttribute('hx-swap') === 'innerHTML', 'El formulario principal conserva target/swap.');

        preg_match_all('~\$_POST\s*\[\s*[\'\"]([^\'\"]+)[\'\"]\s*\]~', $actionSource, $postMatches);
        $expectedNames = array_values(array_unique($postMatches[1] ?? []));
        $actualNames = [];
        foreach ($xpath->query('.//input[@name] | .//select[@name] | .//textarea[@name]', $form) ?: [] as $control) {
            if (!$control instanceof DOMElement) continue;
            $name = $control->getAttribute('name');
            $actualNames[] = $name;
            $type = strtolower($control->getAttribute('type'));
            if ($control->tagName === 'input' && $type === 'hidden') continue;
            if ($control->tagName === 'input' && $type === 'file') continue;
            $variant = $control->tagName === 'select'
                ? 'select'
                : ($control->tagName === 'textarea' ? 'textarea' : (in_array($type, ['checkbox', 'radio'], true) ? 'choice' : 'text'));
            $expectedClasses = preg_split('/\\s+/', trim(ui_field_classes($variant))) ?: [];
            $actualClasses = preg_split('/\\s+/', trim($control->getAttribute('class'))) ?: [];
            $assert(array_diff($expectedClasses, $actualClasses) === [], "El control {$name} consume CoreForm {$variant}.");
        }
        $actualUniqueNames = array_values(array_unique($actualNames));
        sort($expectedNames);
        sort($actualUniqueNames);
        $assert($expectedNames === $actualUniqueNames, 'Los nombres del formulario coinciden con todos los campos que consume save.php.');
    }

    $mainTabs = $xpath->query('//*[@data-core-pines-tabs="1"][1]');
    $assert($mainTabs !== false && $mainTabs->length === 1, 'El render tiene una raíz de tabs CorePines para la ficha.');
    $assert($xpath->query('//*[@data-core-pines-tab-trigger="1"]')->length >= 2, 'El render conserva las tabs de detalles y ubicación.');
    $assert($xpath->query('//*[@data-core-pines-tabs-panel="1"]')->length >= 2, 'Cada tab visible del alta tiene panel asociado.');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "real_estate_form_uix_contract_test: OK (SQLite :memory:, manifest y action POST)\n");
