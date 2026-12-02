<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/helpers.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "recursos_humanos_ausencias_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
});

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$GLOBALS['current_user'] = ['id' => 7, 'name' => 'Usuario Ausencias UIX'];
$current_group_id = 7;

$schema = (string) file_get_contents($root . '/modules/recursos_humanos/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$departmentId = (int) $pdo->query("SELECT id FROM rrhh_departamentos WHERE nombre = 'Administración'")->fetchColumn();
$pdo->prepare("INSERT INTO rrhh_empleados (id, nombre, dni, email, departamento_id, puesto, fecha_alta)
    VALUES (1, 'Empleado Ausencias UIX', 'AUS-UIX-001', 'aus-uix@example.test', ?, 'Analista', '2024-01-10')")
    ->execute([$departmentId]);
$pdo->exec("INSERT INTO rrhh_ausencias (id, empleado_id, tipo, fecha_inicio, fecha_fin, dias_solicitados, motivo, estado)
    VALUES (1, 1, 'vacaciones', '2026-10-05', '2026-10-06', 2, 'Descanso', 'pendiente')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$manifest = json_decode((string) file_get_contents($root . '/modules/recursos_humanos/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$expectedActions = [
    'ausencia_save' => ['ausencia_save.php', 'rrhh_ausencias.crear', ['POST']],
    'ausencia_review' => ['ausencia_review.php', 'rrhh_ausencias.gestionar', ['POST']],
    'ausencia_delete' => ['ausencia_delete.php', 'rrhh_ausencias.gestionar', ['POST']],
    'ausencia_export' => ['ausencia_export.php', 'rrhh_ausencias.ver', ['GET', 'POST']],
];
foreach ($manifest['actions'] ?? [] as $action) {
    $id = (string) ($action['id'] ?? '');
    if (!isset($expectedActions[$id])) continue;
    [$file, $permission, $methods] = $expectedActions[$id];
    $assert(($action['view'] ?? '') === 'rrhh_ausencias' && ($action['file'] ?? '') === $file, "{$id} conserva vista y handler.");
    $assert(($action['permission'] ?? '') === $permission && ($action['methods'] ?? []) === $methods, "{$id} conserva permisos y métodos del manifest.");
    $guard = (string) file_get_contents($root . '/modules/recursos_humanos/actions/' . $file);
    $assert(str_contains($guard, "['{$permission}']"), "El guard de {$id} coincide con el manifest.");
    unset($expectedActions[$id]);
}
$assert($expectedActions === [], 'Todas las actions de ausencias esperadas siguen declaradas.');

$module_action_result = null;
$_GET = ['view' => 'rrhh_ausencias', 'vista' => 'lista'];
$_POST = [];
ob_start();
include $root . '/modules/recursos_humanos/views/ausencias.php';
$html = (string) ob_get_clean();
$document = new DOMDocument();
libxml_use_internal_errors(true);
$document->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
$xpath = new DOMXPath($document);

$form = $xpath->query('//form[@id="rrhh-aus-form"]')->item(0);
$assert($form instanceof DOMElement && $form->getAttribute('hx-post') === 'router.php?view=rrhh_ausencias&vista=lista&action=ausencia_save', 'El formulario conserva action/HTMX de alta y edición.');
$assert($form->getAttribute('hx-target') === '#main-content' && $form->getAttribute('hx-swap') === 'innerHTML' && $form->getAttribute('hx-encoding') === 'multipart/form-data', 'El formulario conserva target, swap y multipart.');
$payloadNames = [];
foreach ($xpath->query('.//*[@name]', $form) as $field) $payloadNames[] = $field->getAttribute('name');
$assert($payloadNames === ['id', 'empleado_id', 'tipo', 'fecha_inicio', 'fecha_fin', 'motivo', 'justificante'], 'El payload de guardar ausencia conserva names y orden.');
$reviewForm = $xpath->query('//form[contains(@hx-post,"action=ausencia_review")]')->item(0);
$reviewNames = [];
foreach ($xpath->query('.//*[@name]', $reviewForm) as $field) $reviewNames[] = $field->getAttribute('name');
$reviewDecisions = [];
foreach ($xpath->query('.//button[@name="decision"]', $reviewForm) as $decision) $reviewDecisions[] = $decision->getAttribute('value');
$assert($reviewNames === ['id', 'review_notas', 'decision', 'decision'] && $reviewDecisions === ['aprobada', 'rechazada'], 'La revisión conserva names y decisiones de aprobar/rechazar.');
$exportForm = $xpath->query('//form[contains(@action,"action=ausencia_export")]')->item(0);
$assert($exportForm instanceof DOMElement && $exportForm->getAttribute('method') === 'POST' && $exportForm->getAttribute('target') === '_blank', 'La exportación conserva POST y apertura en pestaña separada.');

$visibleFields = $xpath->query('//input[not(@type="hidden") and not(@type="file") and not(@type="range")]|//select|//textarea');
foreach ($visibleFields as $field) {
    $assert(str_contains(' ' . $field->getAttribute('class') . ' ', ' ui-field '), 'Cada control visible adopta la variante CoreField correcta.');
}
$assert($xpath->query('//select[@data-core-select]')->length >= 6, 'Los selects de exportación, filtros y formulario usan CoreSelect.');
$assert($xpath->query('//select[@name="anio" and @data-core-select and @x-init]')->length === 1, 'El select dinámico de exportación monta CoreSelect tras la clonación Alpine.');
$file = $xpath->query('//input[@name="justificante"]')->item(0);
$assert($file instanceof DOMElement && $file->hasAttribute('data-core-filepond') && $file->getAttribute('accept') === '.pdf,.jpg,.jpeg,.png', 'Justificante adopta CoreFilePond y conserva accept.');
$assert($file->getAttribute('data-core-filepond-accepted-file-types') === 'application/pdf,image/jpeg,image/png' && $file->getAttribute('data-core-filepond-store-as-file') === 'true' && $file->getAttribute('data-core-filepond-instant-upload') === 'false', 'CoreFilePond conserva upload multipart de un archivo y tipos permitidos.');
$assert(str_contains((string) file_get_contents($root . '/modules/recursos_humanos/actions/ausencia_save.php'), "['pdf', 'jpg', 'jpeg', 'png']")
    && str_contains((string) file_get_contents($root . '/modules/recursos_humanos/includes/helpers.php'), '$maxBytes = 10485760'), 'Los formatos y el límite backend de 10 MB permanecen sin cambios.');

$filter = $xpath->query('//form[@id="rrhh-aus-filters"]')->item(0);
$filterNames = [];
foreach ($xpath->query('.//*[@name]', $filter) as $field) $filterNames[] = $field->getAttribute('name');
$assert($filterNames === ['view', 'partial', 'vista', 'q', 'emp', 'dep', 'tipo', 'estado', 'fd', 'fh'], 'Los nombres y el orden de filtros GET se conservan.');
$assert($filter instanceof DOMElement && $filter->getAttribute('hx-get') === 'router.php' && $filter->getAttribute('hx-target') === '#rrhh-aus-region' && $filter->getAttribute('hx-swap') === 'outerHTML', 'La búsqueda conserva su destino HTMX y reemplazo de región.');
$assert($xpath->query('//a[@aria-current="page" and contains(@class,"ui-selectable")]')->length === 1, 'La vista activa se declara mediante CoreSelectable/aria-current.');
$assert($xpath->query('//span[@data-ds-component="badge" and @data-ds-accent and contains(@class,"rounded-md")]')->length >= 2, 'Tipos y estados consumen badges del core y acento semántico.');
$assert($xpath->query('//button[contains(@class,"ui-btn")]')->length >= 8, 'Las acciones principales, revisión y modal usan CoreButton.');

fwrite(STDOUT, "OK: Ausencias conserva payloads, permisos, formatos, multipart y HTMX; campos, selects, botones, badges y seleccionado adoptan primitivas core.\n");
