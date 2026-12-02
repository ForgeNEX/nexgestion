<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$module = $root . '/modules/taller_reparaciones';
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec((string) file_get_contents($module . '/db/install.sqlite.sql'));

$columns = $pdo->query('PRAGMA table_info(mod_tr_work_order_findings)')->fetchAll(PDO::FETCH_ASSOC);
$columnNames = array_column($columns, 'name');
foreach ([
    'work_order_id',
    'component_key',
    'severity',
    'status',
    'title',
    'description',
    'created_by_user_id',
    'resolved_by_user_id',
    'resolved_at',
    'created_at',
    'updated_at',
] as $column) {
    $assert(in_array($column, $columnNames, true), "El esquema SQLite declara {$column}.");
}

$indexes = $pdo->query('PRAGMA index_list(mod_tr_work_order_findings)')->fetchAll(PDO::FETCH_ASSOC);
$indexNames = array_column($indexes, 'name');
$assert(in_array('idx_mod_tr_findings_order_component', $indexNames, true), 'El esquema indexa los componentes por orden.');
$assert(in_array('idx_mod_tr_findings_order_status', $indexNames, true), 'El esquema indexa el estado por orden.');

$pdo->exec('DROP TABLE mod_tr_work_order_findings');
require_once $root . '/helpers.php';
require_once $module . '/lib/settings.php';
tr_workshop_ensure_operational_schema($pdo);
$assert((int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'mod_tr_work_order_findings'")->fetchColumn() === 1, 'El bootstrap operativo repara la tabla de hallazgos ausente.');
$migration = (string) file_get_contents($module . '/db/migrations/sqlite/20260820_000001_add_vehicle_findings.sql');
foreach (array_filter(array_map('trim', explode(';', $migration))) as $statement) {
    $pdo->exec($statement);
}
$assert((int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'mod_tr_work_order_findings'")->fetchColumn() === 1, 'La migración SQLite crea la tabla de hallazgos.');

$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente prueba')");
$pdo->exec("INSERT INTO mod_tr_vehicles (id, client_id, plate) VALUES (1, 1, '1234ABC')");
$pdo->exec("INSERT INTO mod_tr_work_orders (id, client_id, vehicle_id, public_code, security_lastname) VALUES (1, 1, 1, 'TRKTEST1', 'test')");
$pdo->exec("INSERT INTO mod_tr_work_order_findings (work_order_id, component_key, title) VALUES (1, 'engine', 'No arranca')");
$assert((int) $pdo->query('SELECT COUNT(*) FROM mod_tr_work_order_findings')->fetchColumn() === 1, 'Los hallazgos se asocian a una orden.');
$pdo->exec('DELETE FROM mod_tr_work_orders WHERE id = 1');
$assert((int) $pdo->query('SELECT COUNT(*) FROM mod_tr_work_order_findings')->fetchColumn() === 0, 'Los hallazgos se eliminan con la orden.');

echo "Taller vehicle findings schema tests passed\n";
