<?php
declare(strict_types=1);

$root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $root . '/src/Triggers/TriggerEngine.php';

use App\Triggers\TriggerEngine;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$create = (string) file_get_contents($root . '/actions/clients/create.php');
$presets = (string) file_get_contents($root . '/views/configuracion_triggers.php');
$mysqlMigration = (string) file_get_contents($root . '/db/migrations/mysql/20260810_000143_repair_company_representative_trigger.sql');
$sqliteMigration = (string) file_get_contents($root . '/db/migrations/sqlite/20260810_000143_repair_company_representative_trigger.sql');

$assert(
    str_contains($create, 'SELECT COUNT(*) FROM client_representatives WHERE company_client_id = :client_id')
        && str_contains($create, '$hookClientData[\'representative_count\'] = $representativeCount;'),
    'El evento after_client_create recibe el número persistido de representantes.'
);
$assert(
    str_contains($presets, "'condition' => ['client_type' => 'empresa', 'representative_count' => 0]")
        && str_contains($presets, "'href' => 'router.php?view=clientes&modo=detalle&id={id}'"),
    'El preset solo avisa para empresas sin representantes y navega mediante router.php.'
);
$assert(
    str_contains($mysqlMigration, "'representative_count', 0")
        && str_contains($sqliteMigration, "'representative_count', 0"),
    'La reparación alcanza los presets legacy instalados en MySQL y SQLite.'
);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $engine = new TriggerEngine($pdo);
    $matchesCondition = new ReflectionMethod(TriggerEngine::class, 'matchesCondition');
    $assert(
        $matchesCondition->invoke($engine, '{"client_type":"empresa","representative_count":0}', ['client_type' => 'empresa', 'representative_count' => 0]) === true
            && $matchesCondition->invoke($engine, '{"client_type":"empresa","representative_count":0}', ['client_type' => 'empresa', 'representative_count' => 1]) === false
            && $matchesCondition->invoke($engine, '{"client_type":"empresa","representative_count":0}', ['client_type' => 'persona', 'representative_count' => 0]) === false,
        'El motor exige simultáneamente empresa y cero representantes.'
    );
    $pdo->exec('CREATE TABLE core_triggers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        event TEXT NOT NULL,
        condition_json TEXT NULL,
        action TEXT NOT NULL,
        action_params_json TEXT NULL,
        updated_at TEXT NULL
    )');
    $insert = $pdo->prepare('INSERT INTO core_triggers (name, event, condition_json, action, action_params_json)
        VALUES (:name, :event, :condition, :action, :params)');
    $insert->execute([
        ':name' => 'Preset - Empresa sin representante',
        ':event' => 'after_client_create',
        ':condition' => '{"field":"client_type","operator":"eq","value":"empresa"}',
        ':action' => 'send_notification',
        ':params' => '{"message":"Revisar representantes de empresa {name}","type":"warning","href":"admin.php?view=clientes&modo=detalle&id={id}"}',
    ]);
    $pdo->exec($sqliteMigration);
    $row = $pdo->query('SELECT condition_json, action_params_json FROM core_triggers LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $condition = json_decode((string) ($row['condition_json'] ?? ''), true);
    $params = json_decode((string) ($row['action_params_json'] ?? ''), true);
    $assert(
        ($condition['client_type'] ?? null) === 'empresa'
            && (int) ($condition['representative_count'] ?? -1) === 0
            && ($params['href'] ?? null) === 'router.php?view=clientes&modo=detalle&id={id}',
        'La migración SQLite convierte realmente el preset legacy sin reinstalarlo.'
    );
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
