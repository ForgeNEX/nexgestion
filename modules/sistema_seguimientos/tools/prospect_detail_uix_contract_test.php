<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$viewPath = dirname(__DIR__) . '/views/_prospect_detail.php';
$source = (string)file_get_contents($viewPath);
$manifest = json_decode((string)file_get_contents(dirname(__DIR__) . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(str_contains($source, "ui_field_classes('text', 'md')"), 'Los campos de una línea delegan en ui_field_classes().');
$assert(str_contains($source, "ui_field_classes('textarea', 'sm')"), 'Las notas en línea delegan en la variante textarea compacta.');
$assert(str_contains($source, "ui_field_classes('select', 'sm', 'auto')"), 'Los selectores compactos conservan ancho automático.');
$assert(str_contains($source, "ui_field_classes('choice', 'sm')"), 'Las casillas usan la variante CoreChoice.');
$assert(str_contains($source, "ui_button_classes('primary', 'sm')"), 'Las acciones principales delegan en ui_button_classes().');
$assert(str_contains($source, "ui_button_classes('danger', 'sm', true)"), 'Las acciones destructivas compactas usan el contrato icon-only.');
$assert(str_contains($source, 'ui_badge_state_classes('), 'Las prioridades usan la escala de estados core.');
$assert(str_contains($source, 'ui_badge_skin_classes('), 'La piel de insignias mantiene la geometría local donde aplica.');
$assert(str_contains($source, 'data-core-select'), 'Los enums nativos cortos declaran CoreSelect.');
$assert(str_contains($source, 'data-ds-tone='), 'Los estados de fecha/timeline usan tonos semánticos Theme V2.');
$assert(str_contains($source, 'data-ds-accent="success"'), 'Los enlaces de contacto expresan acento semántico.');

preg_match_all('/\bname=["\']([^"\']*)["\']/', $source, $nameMatches);
$names = $nameMatches[1] ?? [];
sort($names);
$assert(
    hash('sha256', implode("\n", $names)) === '75562b004c0f57536b88a1babd83c7921787199c3d469736660545b48fa53870',
    'La migración visual conserva todos los nombres y multiplicidad de campos.'
);
$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    $actions[(string)($action['view'] ?? '') . '::' . (string)($action['id'] ?? '')] = true;
}
preg_match_all("/gpc_url\\('([^']+)'\\s*,\\s*\\['action'\\s*=>\\s*'([^']+)'/", $source, $routeMatches, PREG_SET_ORDER);
$assert($routeMatches !== [], 'El partial conserva acciones staff declaradas con gpc_url().');
foreach ($routeMatches as $route) {
    $routeKey = $route[1] . '::' . $route[2];
    $assert(isset($actions[$routeKey]), "El manifiesto mantiene declarada la acción {$routeKey}.");
}
$assert(str_contains($source, 'hx-target="#main-content" hx-swap="innerHTML"'), 'Los formularios conservan el destino y swap HTMX SPA.');
$assert(str_contains($source, 'hx-push-url="true"'), 'La navegación al detalle y edición conserva push URL.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$runtimeWarnings = [];
set_error_handler(static function (int $severity, string $message) use (&$runtimeWarnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;
    }
    $runtimeWarnings[] = $message;
    return true;
});
require_once dirname(__DIR__) . '/views/_helpers.php';

$pdo->prepare('INSERT INTO mod_gpc_prospects (name, section, lead_score, next_action_date, notes) VALUES (?, ?, ?, ?, ?)')
    ->execute(['Prospecto de prueba', 'KANBAN', 'hot', date('Y-m-d'), 'Nota del prospecto']);
$prospectId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO mod_gpc_history (prospect_id, event_type, message) VALUES (?, ?, ?)')
    ->execute([$prospectId, 'created', 'Alta de prueba']);
$pdo->prepare('INSERT INTO mod_gpc_ticket_links (prospect_id, title, status, priority) VALUES (?, ?, ?, ?)')
    ->execute([$prospectId, 'Ticket de prueba', 'open', 'high']);
gpc_ensure_prospect_contacts_table($pdo);
$pdo->prepare('INSERT INTO mod_gpc_prospect_contacts (prospect_id, name, role, phone, email, notes, is_primary) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$prospectId, 'Contacto de prueba', 'Gerencia', '+34600000000', 'contacto@example.test', 'Nota de contacto', 1]);
$contactId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO mod_gpc_products (name, price) VALUES (?, ?)')
    ->execute(['Producto de prueba', 25.0]);
$productId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO mod_gpc_prospect_products (prospect_id, product_id, qty, unit_price) VALUES (?, ?, ?, ?)')
    ->execute([$prospectId, $productId, 2, 25.0]);

$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['id' => $prospectId];
ob_start();
include $viewPath;
$html = (string)ob_get_clean();
$assert(str_contains($html, 'Prospecto de prueba'), 'El detalle renderiza el prospecto solicitado.');
$assert(str_contains($html, 'data-ds-tone="warning"'), 'La fecha de hoy renderiza tono de atención.');
$assert(str_contains($html, 'data-ds-tone="success"'), 'El timeline renderiza estados semánticos.');
$assert(str_contains($html, 'ui-btn'), 'Los controles renderizados reciben clases de primitivas core.');
$assert(str_contains($html, 'data-core-select'), 'Los selects renderizados declaran CoreSelect.');
$assert(str_contains($html, 'hx-target="#main-content"'), 'Las mutaciones renderizadas mantienen el target SPA.');
$assert(str_contains($html, 'Contacto de prueba') && str_contains($html, 'aria-label="Editar persona"'), 'La lista de contactos renderiza su acción accesible normalizada.');
$assert(str_contains($html, 'Producto de prueba') && str_contains($html, 'Generar presupuesto PDF'), 'El presupuesto vinculado sigue renderizando su resumen y acción.');

$_GET = ['id' => $prospectId, 'edit_contact_id' => $contactId];
ob_start();
include $viewPath;
$editingHtml = (string)ob_get_clean();
$assert(str_contains($editingHtml, 'formOpen: true') && str_contains($editingHtml, 'value="Contacto de prueba"'), 'La edición de contacto abre Alpine y conserva sus valores.');

$_GET = ['id' => 999999];
ob_start();
include $viewPath;
$missingHtml = (string)ob_get_clean();
$assert(str_contains($missingHtml, 'role="alert"') && str_contains($missingHtml, 'data-ds-tone="danger"'), 'El detalle ausente comunica un error accesible con tono Theme V2.');
restore_error_handler();
$assert($runtimeWarnings === [], 'El detalle con datos mínimos y el estado ausente renderizan sin warnings: ' . implode(' | ', $runtimeWarnings));

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_prospect_detail_uix_contract_test: OK (SQLite :memory:)\n");
