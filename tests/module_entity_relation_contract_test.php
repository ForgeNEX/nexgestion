<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

use App\Modulos\GestorModulos;
use App\Modulos\ModuleEntityRelationService;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] SQLite no disponible.\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE module_group_permissions (module_slug TEXT, group_id INTEGER, permission_key TEXT, is_allowed INTEGER)');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, city TEXT, dni TEXT, lifecycle_stage TEXT, client_type TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, status TEXT, source TEXT)');
$pdo->exec("INSERT INTO groups (id, name) VALUES (7, 'Staff')");
$pdo->exec("INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES ('crm_core', 7, 'clientes.ver', 1)");
$pdo->exec("INSERT INTO clients (id, name, email, phone, city, dni, lifecycle_stage, client_type) VALUES (12, 'Acme Talleres', 'acme@example.test', '600111222', 'Sevilla', '', '', '')");
$pdo->exec("INSERT INTO prospects (id, name, email, phone, status, source) VALUES (24, 'Lead Acme', 'lead@example.test', '600333444', 'new', 'web')");

$relations = new ModuleEntityRelationService($pdo, new GestorModulos($pdo, dirname(__DIR__)), 7);
$clients = $relations->search('client', 'Ac');
$assert(count($clients) === 1 && ($clients[0]['id'] ?? 0) === 12 && ($clients[0]['entity_type'] ?? '') === 'client', 'La relación busca clientes autorizados mediante identidad pública mínima.');
$assert(array_keys($clients[0] ?? []) === ['entity_type', 'id', 'label', 'secondary'] && ($clients[0]['secondary'] ?? '') === 'acme@example.test', 'La búsqueda no expone filas ni columnas core fuera de la identidad publicada.');
$assert($relations->search('client', 'A') === [], 'La relación no permite enumerar entidades con una consulta inferior al mínimo.');
$resolved = $relations->resolve('client', 12);
$assert(($resolved['label'] ?? '') === 'Acme Talleres' && $relations->resolve('client', 999) === null, 'La resolución server-side acepta sólo IDs existentes del target declarado.');
try {
    $relations->search('prospect', 'Ac');
    $assert(false, 'El target sin permiso debe rechazarse.');
} catch (RuntimeException) {
    $assert(true, 'El target sin permiso se rechaza con el permiso de sesión.');
}
try {
    $relations->search('user', 'Ac');
    $assert(false, 'Un target fuera del contrato debe rechazarse.');
} catch (RuntimeException) {
    $assert(true, 'Un target fuera del contrato no se interpreta como tabla.');
}

$router = (string) file_get_contents(dirname(__DIR__) . '/router.php');
$selector = (string) file_get_contents(dirname(__DIR__) . '/assets/js/core-entity-select.js');
$assert(str_contains($router, "view'] ?? '') === 'module_relations'") && str_contains($router, 'ModuleEntityRelationService') && str_contains($router, 'X-Content-Type-Options: nosniff'), 'El router expone sólo el bridge JSON de sesión para relaciones publicadas.');
$assert(str_contains($selector, "credentials: 'same-origin'") && !str_contains($selector, 'Authorization') && str_contains($selector, 'data-core-entity-select'), 'CoreEntitySelect usa la sesión staff, no transmite un token MCP y mantiene un campo HTML enviable.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "module_entity_relation_contract_test: OK\n";
