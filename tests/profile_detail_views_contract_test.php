<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/src/UI/ProfileDetailRoutes.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

use App\UI\ProfileDetailRoutes;

$client = ProfileDetailRoutes::resolveLegacyGet([
    'view' => 'clientes',
    'modo' => 'detalle',
    'id' => '27',
    'tab' => 'tareas',
]);
$assert(
    $client === ['view' => 'cliente_ficha', 'id' => '27', 'tab' => 'tareas'],
    'El GET histórico de cliente resuelve la vista ficha y conserva su contexto.'
);

$prospect = ProfileDetailRoutes::resolveLegacyGet([
    'view' => 'prospectos',
    'modo' => 'detalle',
    'id' => '31',
]);
$assert(
    $prospect === ['view' => 'prospecto_ficha', 'id' => '31'],
    'El GET histórico de prospecto resuelve la vista ficha.'
);

$assert(
    ProfileDetailRoutes::resolveLegacyGet(['view' => 'clientes', 'modo' => 'detalle', 'id' => '27', 'action' => 'add_note']) === null,
    'Los endpoints con acción conservan la ruta operativa histórica.'
);
$assert(
    ProfileDetailRoutes::resolveLegacyGet(['view' => 'clientes', 'modo' => 'lista']) === null,
    'El listado de clientes no se trata como una ficha.'
);

$admin = (string) file_get_contents($root . '/admin.php');
$router = (string) file_get_contents($root . '/router.php');
$entityNavigation = (string) file_get_contents($root . '/assets/js/core-entity-navigation.js');
$mysqlMigration = (string) @file_get_contents($root . '/db/migrations/mysql/20260911_000206_add_profile_detail_view_permissions.sql');
$sqliteMigration = (string) @file_get_contents($root . '/db/migrations/sqlite/20260911_000206_add_profile_detail_view_permissions.sql');

$assert(
    str_contains($admin, 'ProfileDetailRoutes::resolveLegacyGet(')
        && str_contains($router, 'ProfileDetailRoutes::resolveLegacyGet('),
    'La carga completa y HTMX comparten un único resolvedor de compatibilidad.'
);
$assert(
    str_contains($entityNavigation, 'view=cliente_ficha')
        && str_contains($entityNavigation, 'view=prospecto_ficha')
        && str_contains($entityNavigation, "typeof window.crmOpenView === 'function'")
        && !str_contains($entityNavigation, 'modo=detalle'),
    'La primitiva global abre las rutas canónicas y delega el historial visible en crmOpenView.'
);
$clientList = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$clientDetail = (string) file_get_contents($root . '/views/partials/clientes/detalle.php');
$prospects = (string) file_get_contents($root . '/views/prospectos.php');
$assert(
    str_contains($clientList, 'hx-push-url="<?php echo s($client_detail_push_url); ?>"')
        && str_contains($clientDetail, 'hx-push-url="admin.php?view=cliente_ficha')
        && str_contains($prospects, 'hx-push-url="<?php echo s($prospect_detail_push_url); ?>"')
        && str_contains($prospects, 'hx-push-url="admin.php?view=prospecto_ficha'),
    'Listas y pestañas actualizan la URL canónica durante la navegación HTMX.'
);
$assert(
    str_contains($mysqlMigration, "'cliente_ficha.ver'")
        && str_contains($mysqlMigration, "'clientes.ver'")
        && str_contains($mysqlMigration, "'prospecto_ficha.ver'")
        && str_contains($mysqlMigration, "'prospectos.ver'")
        && $mysqlMigration === $sqliteMigration,
    'MySQL y SQLite heredan de forma idempotente los permisos actuales de ambos listados.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
