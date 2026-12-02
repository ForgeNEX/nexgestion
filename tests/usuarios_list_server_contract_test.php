<?php

declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "usuarios_list_server_contract_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$root = dirname(__DIR__);
$action = $root . '/actions/usuarios/list.php';
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (
    id INTEGER PRIMARY KEY,
    group_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    email TEXT NOT NULL,
    department TEXT NULL,
    status TEXT NOT NULL,
    created_at TEXT NOT NULL
)');
$pdo->exec("INSERT INTO groups (id, name) VALUES (1, 'Administración'), (2, 'Operaciones')");

$insert = $pdo->prepare('INSERT INTO users (id, group_id, name, email, department, status, created_at) VALUES (:id, :group_id, :name, :email, :department, :status, :created_at)');
for ($id = 1; $id <= 14; $id++) {
    $insert->execute([
        ':id' => $id,
        ':group_id' => $id === 1 ? 1 : 2,
        ':name' => $id === 3 ? 'Ana Finanzas' : sprintf('Usuario %02d', $id),
        ':email' => $id === 4 ? 'busqueda@ejemplo.test' : sprintf('usuario%02d@ejemplo.test', $id),
        ':department' => $id === 5 ? 'Departamento de búsqueda' : ($id === 3 ? 'Finanzas' : 'Operaciones'),
        ':status' => $id % 4 === 0 ? 'inactive' : 'active',
        ':created_at' => sprintf('2026-01-%02d 09:00:00', $id),
    ]);
}

$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['usuarios_list_include_transfer_candidates'] = true;
$GLOBALS['usuarios_list_administrative_group_ids'] = [1];

$runList = static function (array $query) use ($action): array {
    global $pdo;
    $_GET = $query;
    $result = require $action;

    return is_array($result) ? $result : [];
};

$pageTwo = $runList([
    'search' => '',
    'sort' => 'created_desc',
    'per_page' => '10',
    'page' => '2',
]);

$assert(
    array_keys($pageTwo) === ['items', 'total', 'active', 'inactive', 'search', 'sort', 'page', 'pages', 'per_page', 'error', 'transfer_candidates', 'protected_primary_admin_id'],
    'La action devuelve el resultado estructurado del listado, incluidas las garantías globales de transferencia y administrador principal.'
);
$assert(
    ($pageTwo['total'] ?? null) === 14
        && ($pageTwo['page'] ?? null) === 2
        && ($pageTwo['pages'] ?? null) === 2
        && ($pageTwo['per_page'] ?? null) === 10
        && array_column($pageTwo['items'] ?? [], 'id') === [4, 3, 2, 1],
    'LIMIT/OFFSET devuelve de forma determinista la segunda página del orden global creado-descendente.'
);
$assert(
    ($pageTwo['active'] ?? null) === 11 && ($pageTwo['inactive'] ?? null) === 3,
    'Los contadores activo/inactivo se calculan sobre el conjunto filtrado completo y no sólo sobre la página.'
);
$assert(
    ($pageTwo['protected_primary_admin_id'] ?? null) === 1
        && count($pageTwo['transfer_candidates'] ?? []) === 14
        && in_array(1, array_column($pageTwo['transfer_candidates'] ?? [], 'id'), true),
    'La protección del administrador y los destinos de transferencia siguen siendo globales aunque la página no contenga al administrador.'
);

$byDepartment = $runList(['search' => 'Finanzas', 'sort' => 'name_asc', 'per_page' => '10', 'page' => '1']);
$assert(
    ($byDepartment['search'] ?? null) === 'Finanzas'
        && ($byDepartment['total'] ?? null) === 1
        && array_column($byDepartment['items'] ?? [], 'id') === [3]
        && ($byDepartment['sort'] ?? null) === 'name_asc',
    'La búsqueda preparada cubre nombre, email, departamento y grupo, y conserva el sort permitido.'
);

$byEmail = $runList(['search' => 'busqueda@ejemplo.test', 'sort' => 'created_desc', 'per_page' => '10', 'page' => '1']);
$assert(
    ($byEmail['total'] ?? null) === 1 && array_column($byEmail['items'] ?? [], 'id') === [4],
    'La búsqueda preparada encuentra coincidencias por email sin reutilizar placeholders PDO.'
);

$byGroup = $runList(['search' => 'Administración', 'sort' => 'created_desc', 'per_page' => '10', 'page' => '1']);
$assert(
    ($byGroup['total'] ?? null) === 1 && array_column($byGroup['items'] ?? [], 'id') === [1],
    'La búsqueda preparada encuentra coincidencias por grupo con su placeholder propio.'
);

$longSearch = $runList(['search' => str_repeat('á', 200), 'sort' => 'created_desc', 'per_page' => '10', 'page' => '1']);
$assert(
    preg_match_all('/./u', (string) ($longSearch['search'] ?? ''), $matches) === 160,
    'La búsqueda se limita en servidor a 160 caracteres UTF-8 antes de construir LIKE.'
);

$invalidControls = $runList(['search' => '', 'sort' => 'DROP TABLE users', 'per_page' => '3', 'page' => '0']);
$assert(
    ($invalidControls['sort'] ?? null) === 'created_desc'
        && ($invalidControls['per_page'] ?? null) === 25
        && ($invalidControls['page'] ?? null) === 1
        && ($invalidControls['pages'] ?? null) === 1,
    'Sort, per_page y page se normalizan con whitelist, valores permitidos y límite inferior.'
);

$lastPage = $runList(['search' => '', 'sort' => 'status_asc', 'per_page' => '10', 'page' => '999']);
$assert(
    ($lastPage['page'] ?? null) === 2
        && ($lastPage['pages'] ?? null) === 2
        && array_column($lastPage['items'] ?? [], 'id') === [14, 4, 8, 12],
    'La página se limita al total y status_asc conserva un desempate determinista por nombre e id.'
);

$pdo->exec('DROP TABLE groups');
$databaseError = $runList(['search' => 'no importa', 'sort' => 'created_desc', 'per_page' => '10', 'page' => '1']);
$assert(
    ($databaseError['items'] ?? null) === []
        && ($databaseError['total'] ?? null) === 0
        && ($databaseError['error'] ?? null) === 'No se pudo cargar el listado de usuarios. Inténtalo de nuevo.'
        && !str_contains((string) ($databaseError['error'] ?? ''), 'no such table'),
    'Un error PDO produce un error genérico distinto de vacío sin filtrar su detalle.'
);

unset($GLOBALS['pdo'], $GLOBALS['nexgestion_db_bootstrapped'], $GLOBALS['usuarios_list_include_transfer_candidates'], $GLOBALS['usuarios_list_administrative_group_ids']);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
