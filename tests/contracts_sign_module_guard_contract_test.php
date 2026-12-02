<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/modules/contracts/lib/contracts_utils.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE modules (slug TEXT PRIMARY KEY, installed INTEGER NOT NULL DEFAULT 0)');

$assert(!contracts_table_exists($pdo), 'La disponibilidad detecta que falta mod_contracts');
$assert(!contracts_module_is_installed($pdo), 'La disponibilidad detecta que contracts no está instalado');
contracts_ensure_schema($pdo);
$assert(
    (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'mod_contracts'")->fetchColumn() === 0,
    'contracts_ensure_schema no crea tablas cuando falta el módulo'
);

$pdo->exec("INSERT INTO modules (slug, installed) VALUES ('contracts', 0)");
$pdo->exec('CREATE TABLE mod_contracts (id INTEGER PRIMARY KEY, title TEXT)');
$assert(contracts_table_exists($pdo), 'La disponibilidad detecta mod_contracts existente');
$assert(!contracts_module_is_installed($pdo), 'La disponibilidad respeta installed=0 aunque exista la tabla');

$legacyPdo = new PDO('sqlite::memory:');
$legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacyPdo->exec('CREATE TABLE modules (slug TEXT PRIMARY KEY)');
$legacyPdo->exec("INSERT INTO modules (slug) VALUES ('contracts')");
$assert(contracts_module_is_installed($legacyPdo), 'La disponibilidad conserva módulos legacy sin columna installed');

$source = (string) file_get_contents($root . '/contracts_sign.php');
$assert(str_contains($source, "http_response_code(404);"), 'contracts_sign devuelve 404 cuando el módulo no está disponible');
$assert(str_contains($source, "http_response_code(400);"), 'contracts_sign devuelve 400 para token ausente');
$assert(str_contains($source, "preg_match('/\\\\A[a-f0-9]{48}\\\\z/D', \$token)"), 'contracts_sign rechaza tokens con formato inválido');
$assert(str_contains($source, "contract.sign.module_unavailable"), 'contracts_sign conserva auditoría de módulo no disponible');

echo PHP_EOL . 'contracts_sign_module_guard_contract_test: ' . ($failures === 0 ? 'OK' : 'FAIL') . PHP_EOL;
exit($failures > 0 ? 1 : 0);
