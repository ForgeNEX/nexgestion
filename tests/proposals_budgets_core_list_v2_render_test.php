<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "proposals_budgets_core_list_v2_render_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, group_id INTEGER)');
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260525_000081_add_core_proposals_budgets.sql'));
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260602_000086_add_terms_to_core_proposals_budgets.sql'));
foreach (['core_proposals', 'core_budgets'] as $table) {
    $pdo->exec("ALTER TABLE $table ADD COLUMN document_label TEXT NULL");
    $pdo->exec("ALTER TABLE $table ADD COLUMN discount_type TEXT NOT NULL DEFAULT 'none'");
    $pdo->exec("ALTER TABLE $table ADD COLUMN discount_value NUMERIC NOT NULL DEFAULT 0");
    $pdo->exec("ALTER TABLE $table ADD COLUMN discount_total NUMERIC NOT NULL DEFAULT 0");
}
foreach (['core_proposal_items', 'core_budget_items'] as $table) {
    $pdo->exec("ALTER TABLE $table ADD COLUMN line_discount_pct NUMERIC NOT NULL DEFAULT 0");
    $pdo->exec("ALTER TABLE $table ADD COLUMN line_discount_amount NUMERIC NOT NULL DEFAULT 0");
}

$pdo->exec("INSERT INTO users (id, name, email, group_id) VALUES (1, 'Equipo', 'equipo@example.test', 1)");
$pdo->exec("INSERT INTO clients (id, name, group_id) VALUES (1, 'Acme Norte', 1)");
$pdo->exec("INSERT INTO prospects (id, name, group_id) VALUES (2, 'Beta Sur', 1)");
$pdo->exec("INSERT INTO core_budgets (id, group_id, client_id, title, status, total, created_by_user_id, document_label, created_at) VALUES (10, 1, 1, 'Implantación CRM', 'draft', 1200, 1, 'Presupuesto', '2026-08-12 10:00:00')");
$pdo->exec("INSERT INTO core_budgets (id, group_id, prospect_id, title, status, total, created_by_user_id, document_label, created_at) VALUES (11, 1, 2, 'Consultoría anual', 'sent', 2500, 1, 'Propuesta económica', '2026-08-11 09:00:00')");
$pdo->exec("INSERT INTO core_budget_items (budget_id, sort_order, concept, qty, unit_price, tax_percent, line_subtotal, line_tax, line_total) VALUES (10, 1, 'Configuración', 1, 1200, 21, 1200, 252, 1452)");

$gestor_modulos = new class {
    public function tienePermiso(string $module, string $permission, mixed $groupId): bool
    {
        return $module === 'crm_core' && str_starts_with($permission, 'propuestas_presupuestos.');
    }
};
$current_group_id = 1;
$current_user = ['id' => 1, 'name' => 'Equipo', 'email' => 'equipo@example.test'];

$render = static function (array $query) use ($baseDir, $pdo, $gestor_modulos, $current_group_id, $current_user): string {
    $_GET = $query;
    ob_start();
    include $baseDir . '/views/propuestas_presupuestos.php';
    return (string) ob_get_clean();
};

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

try {
    $html = $render(['sort' => 'total_desc', 'per_page' => '10']);
    $assert(str_contains($html, 'data-core-list="propuestas-presupuestos"') && str_contains($html, 'data-core-list-contract="v2"'), 'El render declara una única superficie CoreList v2.');
    $assert(str_contains($html, 'data-core-list-search="server"') && str_contains($html, 'Buscar título, cliente o prospecto'), 'El buscador persistente usa el contrato de servidor.');
    $assert(str_contains($html, 'data-core-list-panel="filters"') && str_contains($html, 'name="status"'), 'El filtro de estado se compone dentro del popover canónico.');
    $assert(strpos($html, 'Consultoría anual') < strpos($html, 'Implantación CRM'), 'El orden por importe se aplica antes de renderizar la página.');
    $assert(str_contains($html, 'data-core-hover-card="1"') && str_contains($html, 'data-status-select="1"'), 'Las filas conservan hover de entidad y estado inline.');
    $assert(str_contains($html, 'Editor líneas') && str_contains($html, 'Eliminar línea'), 'La utilidad y el editor de líneas siguen disponibles con permisos de edición.');

    $searchHtml = $render(['search' => 'acme', 'status' => 'draft', 'sort' => 'id_desc', 'per_page' => '10']);
    $assert(str_contains($searchHtml, 'Implantación CRM') && !str_contains($searchHtml, 'Consultoría anual'), 'La búsqueda y el filtro se aplican en servidor sobre el conjunto autorizado.');
    $assert(str_contains($searchHtml, 'name="search" value="acme"') && str_contains($searchHtml, 'value="draft" selected'), 'El estado normalizado permanece visible tras el swap.');
} catch (Throwable $error) {
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    $assert(false, 'La vista renderiza sin excepciones: ' . $error->getMessage());
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
