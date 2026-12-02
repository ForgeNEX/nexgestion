<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/_prospect_form.php';
$source = (string)file_get_contents($viewPath);
$manifest = json_decode((string)file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';

$pdo->exec("INSERT INTO mod_gpc_sectors (id, parent_id, name, slug, color) VALUES
    (20, NULL, 'Sector de prueba', 'sector-prueba', '#336699'),
    (21, 20, 'Subsector de prueba', 'subsector-prueba', '#669933')");
$pdo->exec("INSERT INTO mod_gpc_tags (id, name, color) VALUES (22, 'Etiqueta de prueba', '#993366')");
$pdo->exec("INSERT INTO mod_gpc_prospects
    (id, type, name, company_name, mobile_phone, landline_phone, email, address, province, website,
     sector_id, subsector_id, lead_score, next_action_date, notes, default_message, lang)
    VALUES (31, 'PERSON', 'Prospecto edición', 'Empresa de prueba', '+34123456789', '+34987654321',
     'edicion@example.test', 'Calle de prueba', 'Madrid', 'https://example.test', 20, 21, 'warm',
     '2026-10-01', 'Nota existente', 'Hola {name}', 'es')");
$pdo->exec('INSERT INTO mod_gpc_prospect_tags (prospect_id, tag_id) VALUES (31, 22)');

$tags = gpc_tags($pdo);
$sectors = gpc_sectors($pdo);
$render = static function (array $query) use ($viewPath, $pdo, $tags, $sectors, &$failures, $assert): string {
    $_GET = $query;
    $warnings = [];
    set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
        $warnings[] = $message;
        return true;
    });
    ob_start();
    include $viewPath;
    $html = (string)ob_get_clean();
    restore_error_handler();
    $assert($warnings === [], 'El formulario renderiza sin warnings: ' . implode(' | ', $warnings));
    return $html;
};

$createHtml = $render(['mode' => 'new']);
$editHtml = $render(['mode' => 'new', 'id' => 31]);
$expectedNames = [
    'type', 'name', 'company_name', 'mobile_phone', 'landline_phone', 'email', 'address', 'province',
    'website', 'sector_id', 'subsector_id', 'lead_score', 'next_action_date', 'lang', 'tag_ids[]',
    'default_message', 'notes',
];
$fieldNames = static function (string $html): array {
    preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname=["\']([^"\']*)["\']/s', $html, $matches);
    $names = $matches[1] ?? [];
    sort($names);
    return $names;
};
$expectedCreateNames = array_values(array_diff($expectedNames, ['tag_ids[]']));
sort($expectedCreateNames);
$expectedEditNames = [...$expectedNames, 'id'];
sort($expectedEditNames);
$actualCreateNames = $fieldNames($createHtml);
$actualEditNames = $fieldNames($editHtml);
$assert($actualCreateNames === $expectedCreateNames, 'Crear conserva exactamente nombres y multiplicidad: ' . json_encode($actualCreateNames));
$assert($actualEditNames === $expectedEditNames, 'Editar conserva exactamente nombres y multiplicidad, incluido id: ' . json_encode($actualEditNames));
$assert(str_contains($createHtml, 'Nuevo prospecto') && str_contains($editHtml, 'Editar prospecto'), 'Las variantes crear/editar mantienen su título.');
$assert(str_contains($editHtml, 'value="Prospecto edición"') && preg_match('/<option value="21" selected>/', $editHtml) === 1, 'Editar conserva los valores del prospecto y su subsector.');

foreach (['prospect_create', 'prospect_update', 'prospect_history', 'prospect_tag_save', 'prospect_tag_delete', 'ai_prospect_parse'] as $actionId) {
    $found = false;
    foreach (($manifest['actions'] ?? []) as $action) {
        if (($action['view'] ?? '') === 'gpc_prospects' && ($action['id'] ?? '') === $actionId) {
            $found = true;
            break;
        }
    }
    $assert($found, "El manifiesto mantiene declarada la acción {$actionId}.");
}

$assert(substr_count($createHtml, 'data-core-select') >= 5, 'Tipo, sector, subsector, lead score e idioma consumen CoreSelect.');
$assert(substr_count($createHtml, 'data-core-pines-modal-root="1"') === 2, 'Los overlays de etiquetas e IA declaran dos raíces Modal CorePines.');
$assert(str_contains($createHtml, 'data-core-pines-modal-close="1"') && str_contains($createHtml, 'aria-modal="true"'), 'Los modales exponen cierre y semántica accesible CorePines.');
$assert(str_contains($createHtml, 'CorePines.openModal') && str_contains($createHtml, 'CorePines.closeModal'), 'Apertura y cierre delegan en CorePines.');
$assert(str_contains($createHtml, 'data-gpc-tag-summary') && str_contains($editHtml, 'data-gpc-tag-selection'), 'La selección inicial y sus valores se renderizan sin perder tag_ids[].');
$assert(str_contains($source, "x-init=\"syncSelection()\"") && str_contains($source, "data-core-pines-modal-root=\"1\""), 'El estado Alpine de etiquetas pertenece a la raíz portalizada del modal.');
$assert(str_contains($source, "name: this.newName, color: this.newColor, format: 'json'") && str_contains($source, "id: tg.id, format: 'json'"), 'Crear/eliminar etiquetas conservan sus payloads JSON.');
$assert(str_contains($source, "text: text, format: 'json'") && str_contains($source, "action=ai_prospect_parse"), 'El parseo IA conserva su endpoint y payload JSON.');
$assert(str_contains($createHtml, 'CoreSelect.setOptions') && str_contains($createHtml, 'node.textContent'), 'El subsector dependiente usa CoreSelect y no concatena HTML de datos.');
$assert(str_contains($createHtml, 'data-core-datepicker-value-format="Y-m-d"'), 'La fecha conserva el formato enviado al servidor.');
$assert(str_contains($createHtml, 'hx-target="#main-content" hx-swap="innerHTML"'), 'Crear/editar conservan el destino y swap HTMX.');
$assert(str_contains($createHtml, 'hx-push-url="true"'), 'La vuelta al listado conserva push URL.');
$assert(str_contains($createHtml, 'ui-field--choice') && str_contains($createHtml, 'ui-btn'), 'Elecciones y acciones consumen primitivas Core.');
$assert(!str_contains($source, "document.addEventListener('keydown', function(e)"), 'El modal IA no deja listener global por cada render HTMX.');
$assert(!str_contains($source, '${x.name}'), 'La respuesta de subsectores no se concatena como HTML.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_prospect_form_uix_contract_test: OK (crear/editar, SQLite :memory:)\n");
