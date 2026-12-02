<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "whiteboards_core_list_v2_render_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, avatar_style TEXT, avatar_seed TEXT, is_active INTEGER NOT NULL DEFAULT 1)');
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260523_000075_add_core_whiteboards.sql'));
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260523_000076_whiteboards_participants_and_meta_json.sql'));
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260523_000078_whiteboards_public_links.sql'));

$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Acme Norte'), (2, 'Cliente Sur')");
$pdo->exec("INSERT INTO prospects (id, name) VALUES (10, 'Lead Beta'), (11, 'Lead Gamma')");
$pdo->exec("INSERT INTO users (id, name, email, avatar_style, avatar_seed, is_active) VALUES (1, 'Equipo', 'equipo@example.test', 'initials', 'Equipo', 1)");
$insertBoard = $pdo->prepare('INSERT INTO core_whiteboards (
    id, title, description, scene_json, client_id, prospect_id,
    created_by_user_id, updated_by_user_id, created_at, updated_at
) VALUES (
    :id, :title, :description, :scene_json, :client_id, :prospect_id,
    1, 1, :created_at, :updated_at
)');
$boards = [
    [1, 'Mapa Acme', 'Operativa norte', 1, null, '2026-08-12 10:00:00'],
    [2, 'Embudo Beta', 'Seguimiento comercial', null, 10, '2026-08-11 10:00:00'],
    [3, 'Tablero mixto', 'Cuenta y oportunidad', 2, 11, '2026-08-10 10:00:00'],
];
for ($index = 0; $index < 10; $index++) {
    $boards[] = [100 + $index, 'Pizarra auxiliar ' . $index, 'Registro de paginación', null, null, sprintf('2026-08-%02d 09:00:00', 9 - min($index, 8))];
}
foreach ($boards as [$id, $title, $description, $clientId, $prospectId, $updatedAt]) {
    $insertBoard->execute([
        ':id' => $id,
        ':title' => $title,
        ':description' => $description,
        ':scene_json' => '{}',
        ':client_id' => $clientId,
        ':prospect_id' => $prospectId,
        ':created_at' => $updatedAt,
        ':updated_at' => $updatedAt,
    ]);
}
$pdo->exec("INSERT INTO core_whiteboard_participants (whiteboard_id, user_id, can_edit) VALUES (1, 1, 1)");
$pdo->exec("INSERT INTO core_whiteboard_public_links (whiteboard_id, token, is_active, created_by_user_id) VALUES (1, 'public-acme', 1, 1)");

$current_user_id = 1;
$current_user = ['id' => 1, 'name' => 'Equipo', 'email' => 'equipo@example.test', 'group_name' => 'administrador'];

$render = static function (array $query) use ($baseDir, $pdo, $current_user_id, $current_user): string {
    $_GET = $query;
    $_POST = [];
    ob_start();
    include $baseDir . '/views/whiteboards.php';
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
    $html = $render(['modo' => 'lista', 'sort' => 'title_asc', 'per_page' => '10']);
    $assert(substr_count($html, 'data-core-list="whiteboards"') === 1 && str_contains($html, 'data-core-list-contract="v2"'), 'Pizarras declara una única superficie CoreList v2.');
    $assert(str_contains($html, 'data-core-list-search="server"') && str_contains($html, 'Buscar por título, cliente o lead'), 'El buscador persistente consulta el conjunto completo en servidor.');
    $assert(str_contains($html, 'name="client_id"') && str_contains($html, 'name="prospect_id"') && substr_count($html, 'data-core-select-engine="pines"') >= 2, 'Los filtros de Cliente y Lead consumen CoreSelect PineUI dentro del popover.');
    $assert(substr_count($html, 'data-core-list-row=') === 10 && str_contains($html, 'data-core-list-page="next"'), 'La paginación CoreList limita la página y expone navegación al resto del conjunto.');
    $assert(strpos($html, 'Embudo Beta') < strpos($html, 'Mapa Acme'), 'El orden whitelisteado se aplica antes de renderizar la página.');
    $assert(str_contains($html, 'action=share_create') && str_contains($html, 'action=delete') && str_contains($html, 'data-wb-meta-open="1"'), 'Las acciones autorizadas por fila permanecen disponibles.');

    $clientHtml = $render([
        'modo' => 'lista',
        'search' => 'acme',
        'client_id' => '1',
        'sort' => 'updated_desc',
        'per_page' => '10',
    ]);
    $assert(str_contains($clientHtml, 'Mapa Acme') && !str_contains($clientHtml, 'Embudo Beta') && !str_contains($clientHtml, 'Tablero mixto'), 'La búsqueda y el filtro de cliente se aplican antes de paginar.');
    $assert(str_contains($clientHtml, 'name="search" value="acme"') && str_contains($clientHtml, 'value="1" selected'), 'El estado de búsqueda y Cliente permanece visible tras el swap HTMX.');

    $prospectHtml = $render([
        'modo' => 'lista',
        'prospect_id' => '10',
        'sort' => 'updated_desc',
        'per_page' => '25',
    ]);
    $assert(str_contains($prospectHtml, 'Embudo Beta') && !str_contains($prospectHtml, 'Mapa Acme'), 'El filtro de Lead limita el resultado en servidor.');

    // MD4-300: Pizarras retira su dashboard GridStack dedicado. `modo=dashboard`
    // es ahora un alias compatible que aterriza en la lista con el mini
    // dashboard de cuatro bloques encima, fuera del contenedor CoreList.
    $dashboardHtml = $render(['modo' => 'dashboard']);
    $assert(
        !str_contains($dashboardHtml, 'id="whiteboards-dashboard-layout"')
            && !str_contains($dashboardHtml, 'data-layout-item="kpi_resumen"')
            && !str_contains($dashboardHtml, 'grid-stack')
            && !str_contains($dashboardHtml, 'scope: \'whiteboards_dashboard\''),
        'El alias `modo=dashboard` ya no monta el dashboard GridStack ni sus widgets.'
    );
    $assert(
        str_contains($dashboardHtml, 'id="whiteboards-mini-dashboard"')
            && str_contains($dashboardHtml, 'data-core-mini-dashboard-scope="whiteboards_mini"')
            && substr_count($dashboardHtml, 'data-core-list="whiteboards"') === 1,
        'El alias `modo=dashboard` aterriza en la lista con el mini dashboard de cuatro bloques encima.'
    );

    $editorHtml = $render(['modo' => 'editor', 'id' => '1']);
    $assert(str_contains($editorHtml, 'id="wb-editor-shell"') && str_contains($editorHtml, 'id="wb-excal-root"'), 'El editor Excalidraw conserva su entrada y contenedor.');
} catch (Throwable $error) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $assert(false, 'La vista renderiza sin excepciones: ' . $error->getMessage());
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
