<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/docuinmo';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "docuinmo_ajustes_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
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

$pdo->exec("INSERT INTO mod_docuinmo_custom_flows (slug, label, orden, visible) VALUES ('UIX_FIXTURE', 'Flujo UIX', 999, 1)");
$pdo->exec("INSERT INTO mod_docuinmo_phases (operacion_tipo, slug, label, color, orden, is_final, is_system, visible) VALUES ('UIX_FIXTURE', 'FASE_FIXTURE', 'Fase UIX', 'violet', 10, 0, 0, 1)");
$pdo->exec("INSERT INTO mod_docuinmo_phases (operacion_tipo, slug, label, color, orden, is_final, is_system, visible) VALUES ('ALL', 'FASE_ALL_FIXTURE', 'Fase genérica UIX', 'amber', 999, 0, 0, 1)");
$pdo->exec("INSERT INTO mod_docuinmo_templates (operacion_tipo, phase, item_key, item_label, orden, obligatorio) VALUES ('UIX_FIXTURE', 'FASE_FIXTURE', 'fixture_item', 'Documento UIX', 10, 1)");
$pdo->exec("INSERT INTO mod_docuinmo_sections (slug, label, icon, orden, visible, is_system, descripcion) VALUES ('uix_fixture', 'Sección UIX', 'folder', 999, 1, 0, 'fixture')");
$pdo->exec("INSERT INTO mod_docuinmo_custom_fields (seccion, field_key, field_label, field_type, opciones, requerido, visible, orden) VALUES ('expediente', 'uix_fixture', 'Campo UIX', 'checkbox', NULL, 1, 1, 999)");

$render = static function (array $query, bool $canManageTemplates = true) use ($moduleRoot, $pdo): string {
    $_GET = $query + ['view' => 'docuinmo_ajustes'];
    $module_action_result = null;
    $current_group_id = 7;
    $gestor_modulos = new class($canManageTemplates) {
        public function __construct(private bool $canManageTemplates) {}
        public function tienePermiso(string $slug, string $permission, ?int $groupId = null): bool
        {
            return $slug === 'docuinmo'
                && in_array($permission, ['docuinmo_ajustes.gestionar', 'docuinmo_admin.gestionar'], true)
                && $groupId === 7
                && $this->canManageTemplates;
        }
    };
    ob_start();
    include $moduleRoot . '/views/ajustes.php';
    return (string) ob_get_clean();
};

$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    $warnings[] = $message;
    return true;
});
$normalHtml = $render([]);
$editHtml = $render(['edit_generic' => '1']);
$readOnlyHtml = $render([], false);
restore_error_handler();

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$assert($warnings === [], 'Los dos modos de la vista renderizan sin warnings: ' . implode(' | ', $warnings));

$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true);
$assert(is_array($manifest), 'El manifiesto del módulo se puede leer.');
$actionMap = [];
$adminActionMap = [];
foreach ((array) ($manifest['actions'] ?? []) as $action) {
    if (($action['view'] ?? '') === 'docuinmo_ajustes') {
        $actionMap[(string) ($action['id'] ?? '')] = $action;
    }
    if (($action['view'] ?? '') === 'docuinmo_admin') {
        $adminActionMap[(string) ($action['id'] ?? '')] = $action;
    }
}
$assert(count($actionMap) === 14, 'Ajustes declara sus 12 acciones y dos rutas válidas para edición de plantillas.');
foreach ([
    'ajustes_save_template_item' => 'save_template_item',
    'ajustes_delete_template_item' => 'delete_template_item',
] as $aliasId => $adminId) {
    $alias = $actionMap[$aliasId] ?? [];
    $adminAction = $adminActionMap[$adminId] ?? [];
    $assert(($alias['file'] ?? '') === ($adminAction['file'] ?? '')
        && ($alias['permission'] ?? '') === 'docuinmo_admin.gestionar'
        && ($adminAction['permission'] ?? '') === 'docuinmo_admin.gestionar'
        && (array) ($alias['methods'] ?? []) === ['POST'],
        "El alias {$aliasId} conserva handler, POST y permiso de la ruta Admin original.");
}

$parse = static function (string $html): array {
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return [$loaded ? $document : null, $loaded ? new DOMXPath($document) : null];
};

foreach (['normal' => $normalHtml, 'edición' => $editHtml, 'solo lectura' => $readOnlyHtml] as $mode => $html) {
    [$document, $xpath] = $parse($html);
    $assert($document instanceof DOMDocument && $xpath instanceof DOMXPath, "El HTML del modo {$mode} se parsea.");
    if (!$xpath instanceof DOMXPath) continue;

    $forms = $xpath->query('//form[@hx-post]');
    $isReadOnly = $mode === 'solo lectura';
    $assert($forms !== false && ($isReadOnly ? $forms->length === 0 : $forms->length > 0), "El modo {$mode} presenta únicamente formularios permitidos.");
    $invalidActions = [];
    $invalidTargets = 0;
    foreach ($forms ?: [] as $form) {
        $url = html_entity_decode($form->getAttribute('hx-post'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $actionId = (string) ($query['action'] ?? '');
        $action = $actionMap[$actionId] ?? null;
        if (!is_array($action)) $invalidActions[] = $actionId;
        if (is_array($action)) {
            if (!in_array('POST', (array) ($action['methods'] ?? []), true)) $invalidActions[] = $actionId . ':method';
            $expectedPermission = str_starts_with($actionId, 'ajustes_')
                ? 'docuinmo_admin.gestionar'
                : 'docuinmo_ajustes.gestionar';
            if (($action['permission'] ?? '') !== $expectedPermission) $invalidActions[] = $actionId . ':permission';
        }
        if ($form->getAttribute('hx-target') !== '#main-content') $invalidTargets++;
    }
    $assert($invalidActions === [], "El modo {$mode} sólo despacha actions POST declaradas con su permiso original: " . implode(', ', $invalidActions));
    $assert($invalidTargets === 0, "El modo {$mode} conserva hx-target=#main-content en todos los formularios.");

    $checkboxes = $xpath->query('//input[@type="checkbox"]');
    $assert($checkboxes !== false && ($isReadOnly ? $checkboxes->length === 0 : $checkboxes->length > 0), "El modo {$mode} presenta elecciones editables sólo con permiso.");
    $legacyChoices = [];
    foreach ($checkboxes ?: [] as $checkbox) {
        $parentChoice = $xpath->query('ancestor::label[@data-core-form-choice="1"]', $checkbox);
        if ($parentChoice === false || $parentChoice->length !== 1) $legacyChoices[] = (string)$checkbox->getAttribute('name');
    }
    $assert($legacyChoices === [], "El modo {$mode} normaliza todas las elecciones con CoreChoice: " . implode(', ', $legacyChoices));

    $controls = $xpath->query('//input[not(@type="hidden") and not(@type="checkbox") and not(@type="radio")] | //select | //textarea');
    $legacyControls = [];
    $unnamedControls = [];
    foreach ($controls ?: [] as $control) {
        $classes = preg_split('/\s+/', trim($control->getAttribute('class'))) ?: [];
        if (!in_array('ui-field', $classes, true)) $legacyControls[] = (string)$control->getAttribute('name');
        $hasAccessibleName = $control->hasAttribute('aria-label') || $control->hasAttribute('aria-labelledby')
            || (($xpath->query('ancestor::label[1]', $control)?->length ?? 0) > 0);
        if (!$hasAccessibleName) $unnamedControls[] = (string)$control->getAttribute('name');
    }
    $assert($legacyControls === [], "El modo {$mode} aplica CoreForm a todos los campos: " . implode(', ', $legacyControls));
    $assert($unnamedControls === [], "El modo {$mode} conserva nombres accesibles: " . implode(', ', $unnamedControls));

    $invalidSelects = [];
    foreach ($xpath->query('//select') ?: [] as $select) {
        if (!$select->hasAttribute('data-core-select') || $select->getAttribute('data-core-select-engine') !== 'native' || $select->getAttribute('id') === '') {
            $invalidSelects[] = (string)$select->getAttribute('name');
        }
    }
    $assert($invalidSelects === [], "El modo {$mode} conserva CoreSelect nativo con IDs estables: " . implode(', ', $invalidSelects));

    $unstyledButtons = 0;
    foreach ($xpath->query('//button') ?: [] as $button) {
        $classes = preg_split('/\s+/', trim($button->getAttribute('class'))) ?: [];
        if (!in_array('ui-btn', $classes, true)) $unstyledButtons++;
    }
    $assert($unstyledButtons === 0, "El modo {$mode} usa ui_button_classes() en todos los botones ({$unstyledButtons} pendientes).");

    $unstyledBadges = 0;
    foreach ($xpath->query('//*[@data-ds-component="badge"]') ?: [] as $badge) {
        $classes = preg_split('/\s+/', trim($badge->getAttribute('class'))) ?: [];
        $tone = $badge->getAttribute('data-ds-accent');
        $expectedClasses = preg_split('/\s+/', trim(ui_badge_classes($tone, 'soft', 'xs'))) ?: [];
        if ($badge->getAttribute('data-ds-accent-role') !== 'badge' || array_diff($expectedClasses, $classes) !== []) $unstyledBadges++;
    }
    $assert($unstyledBadges === 0, "El modo {$mode} emite insignias con primitive y acento semántico ({$unstyledBadges} pendientes).");
}

$assert(str_contains($normalHtml, 'href="router.php?view=docuinmo_panel"'), 'El enlace de vuelta conserva fallback de navegación.');
$assert(str_contains($editHtml, 'href="router.php?view=docuinmo_ajustes"'), 'El enlace Hecho conserva fallback y elimina edit_generic.');
$assert(str_contains($normalHtml, 'href="router.php?view=docuinmo_ajustes&edit_generic=1"'), 'El enlace Editar conserva fallback y el parámetro de modo.');
$assert(str_contains($normalHtml, 'name="scope" value="panel"') && str_contains($normalHtml, 'name="scope" value="expediente"'), 'Los dos formularios de pestañas conservan su scope.');
$assert(str_contains($normalHtml, 'name="visible[]"') && str_contains($normalHtml, 'name="tabs[]"'), 'Los checkboxes múltiples conservan nombres de array sin hidden de falso.');
$assert(str_contains($normalHtml, 'name="obligatorio" value="0"'), 'Las ediciones parciales conservan hidden=0 delante del checkbox obligatorio.');
$assert(str_contains($normalHtml, 'data-fragment-script="docuinmo-ajustes-drag"'), 'El drag-and-drop sigue inicializado como script de fragmento.');
$assert(str_contains($normalHtml, 'CoreSelect.mount(scope)'), 'CoreSelect monta de forma idempotente en el scope tras HTMX.');
$assert(str_contains($normalHtml, "action=generic_phase_save") && str_contains($normalHtml, "fd.append('op', 'reorder')") && str_contains($normalHtml, "fd.append('ids', ids.join(','))"), 'El endpoint de reordenación por drag conserva action, operación y payload.');
$assert(str_contains($normalHtml, 'action=ajustes_save_template_item') && str_contains($normalHtml, 'action=ajustes_delete_template_item'), 'Las mutaciones de checklist desde Ajustes usan alias declarados para la misma vista.');
$assert(!str_contains($readOnlyHtml, 'action=ajustes_save_template_item') && !str_contains($readOnlyHtml, 'action=ajustes_delete_template_item'), 'Sin docuinmo_admin.gestionar el checklist se presenta en modo lectura.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "docuinmo_ajustes_ui_contract_test: OK (SQLite :memory:, edición y lectura)\n");
