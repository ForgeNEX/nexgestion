<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/prospects.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(substr_count($source, "ui_field_classes('select', 'sm')") >= 5, 'Los cinco filtros usan la variante CoreForm compacta.');
$assert(substr_count($source, 'data-core-select') >= 5, 'Cada filtro declara CoreSelect.');
$assert(str_contains($source, "ui_field_classes('choice', 'sm')"), 'La selección masiva usa CoreChoice.');
$assert(str_contains($source, "ui_button_classes('danger', 'sm')"), 'Las acciones destructivas usan CoreButton.');
$assert(str_contains($source, 'data-core-pines-modal-root="1"'), 'La respuesta usa una raíz de Modal CorePines.');
$assert(str_contains($source, 'data-core-pines-modal-dialog="1"') && str_contains($source, 'aria-modal="true"'), 'La respuesta conserva diálogo accesible.');
$assert(str_contains($source, 'CorePines.openModal') && str_contains($source, 'CorePines.closeModal'), 'Apertura/cierre de la respuesta delegan en CorePines.');
$assert(str_contains($source, 'CorePines.toast'), 'El feedback de respuesta/asignación usa el toast core.');
$assert(!str_contains($source, "document.addEventListener('keydown', function(e)"), 'El fragmento no instala Escape global por cada swap HTMX.');
$assert(!str_contains($source, "document.getElementById('main-content').innerHTML"), 'La acción masiva no reconstruye el shell manualmente.');
$assert(str_contains($source, "name=\"op\" value=\"delete\"") && str_contains($source, "name=\"ids[]\""), 'La acción masiva conserva op e ids[].');
$assert(str_contains($source, "action' => 'prospect_bulk'") && str_contains($source, "action' => 'prospect_reply'"), 'La vista conserva las acciones masivas y de respuesta.');

$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    $actions[(string) ($action['view'] ?? '') . '::' . (string) ($action['id'] ?? '')] = true;
}
foreach (['prospect_bulk', 'prospect_reply', 'assignment_add', 'prospect_delete', 'prospect_export', 'prospects_pdf'] as $actionId) {
    $assert(isset($actions['gpc_prospects::' . $actionId]), "El manifiesto conserva la acción {$actionId} de gpc_prospects.");
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO users (id, name) VALUES (5, 'Agente de prueba')");
$pdo->exec("INSERT INTO mod_gpc_sectors (id, parent_id, name, slug, color, order_pos)
            VALUES (20, NULL, 'Sector de prueba', 'sector-prueba', '#336699', 1),
                   (21, 20, 'Subsector de prueba', 'subsector-prueba', '#669933', 1)");
$pdo->exec("INSERT INTO mod_gpc_tags (id, name, color) VALUES (22, 'Etiqueta de prueba', '#993366')");
$pdo->exec("INSERT INTO mod_gpc_prospects
            (id, type, name, company_name, mobile_phone, email, address, province, sector_id,
             subsector_id, section, status, lead_score)
            VALUES (31, 'PERSON', 'Ana Prospecto', 'Empresa de prueba', '+34123456789',
                    'ana@example.test', 'Calle de prueba', 'Madrid', 20, 21, 'PROSPECTS', 'NUEVO', 'hot')");
$pdo->exec('INSERT INTO mod_gpc_prospect_tags (prospect_id, tag_id) VALUES (31, 22)');

$_SESSION = ['user_id' => 5];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'gpc_prospects', 'q' => 'Ana', 'section' => 'PROSPECTS', 'sector' => '20', 'sub' => '21', 'score' => 'hot', 'tag' => '22'];
$module_action_result = null;
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;
    }
    $warnings[] = $message;
    return true;
});
ob_start();
include $viewPath;
$html = (string) ob_get_clean();
restore_error_handler();

$assert($warnings === [], 'El listado renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'Ana Prospecto') && str_contains($html, 'Sector de prueba') && str_contains($html, 'Subsector de prueba'), 'La consulta conserva búsqueda y agrupación por sector/subsector.');
foreach (['name="q" value="Ana"', 'name="section"', 'name="sector"', 'name="sub"', 'name="score"', 'name="tag"'] as $field) {
    $assert(str_contains($html, $field), "El formulario conserva el parámetro {$field}.");
}
foreach (['gpc-prospects-section', 'gpc-prospects-sector', 'gpc-prospects-subsector', 'gpc-prospects-score', 'gpc-prospects-tag'] as $id) {
    $assert(str_contains($html, 'id="' . $id . '"') && str_contains($html, 'for="' . $id . '"'), "El filtro {$id} tiene label asociado.");
}
$assert(str_contains($html, 'hx-target="#main-content" hx-swap="innerHTML"') && str_contains($html, 'hx-push-url="true"'), 'Los filtros y navegación conservan target, swap y push URL.');
$assert(str_contains($html, 'gpc-replied-popup') && str_contains($html, 'gpc-replied-note'), 'El flujo de respuesta sigue disponible en el listado.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_prospects_uix_contract_test: OK (SQLite :memory:)\n");
