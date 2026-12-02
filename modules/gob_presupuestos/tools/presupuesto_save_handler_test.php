<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$_SESSION = ['user_id' => 7];

$install = static function (string $path) use ($pdo): void {
    $sql = (string)file_get_contents($path);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $pdo->exec($statement);
    }
};
$install($root . '/modules/gob_base/db/install.sqlite.sql');
$install($moduleRoot . '/db/install.sqlite.sql');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente de prueba')");

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$payload = [
    'id' => '0', 'client_id' => '1', 'tipo_obra' => 'reforma_integral', 'origen' => 'manual',
    'valido_hasta' => '', 'plantilla_id' => '0', 'superficie_m2' => '', 'notas' => 'alta de prueba',
    'gg_pct' => '13', 'bi_pct' => '6', 'indirectos_pct' => '0', 'margen_pct' => '0',
    'estado' => 'borrador', 'estructura' => '[]',
];

$_POST = $payload;
ob_start();
require $moduleRoot . '/actions/_pre_save_handler.php';
$output = (string)ob_get_clean();
$created = $pdo->query('SELECT id, numero, client_id, notas, estado FROM gob_presupuestos')->fetch();
$assert($output === '' && is_array($created), 'La lógica compartida crea un registro sin emitir HTML.');
$assert((int)($created['client_id'] ?? 0) === 1 && ($created['notas'] ?? '') === 'alta de prueba'
    && ($created['estado'] ?? '') === 'borrador' && str_starts_with((string)($created['numero'] ?? ''), 'PRE-'), 'El payload de alta crea un borrador numerado con los datos esperados.');

if (is_array($created)) {
    $updatePayload = $payload;
    $updatePayload['id'] = (string)$created['id'];
    $_POST = $updatePayload;
    $_POST['notas'] = 'actualización de prueba';
    ob_start();
    require $moduleRoot . '/actions/_pre_save_handler.php';
    $updateOutput = (string)ob_get_clean();
    $updated = $pdo->query('SELECT id, notas, estado FROM gob_presupuestos')->fetch();
    $assert($updateOutput === '' && is_array($updated) && (int)$updated['id'] === (int)$created['id']
        && $updated['notas'] === 'actualización de prueba' && $updated['estado'] === 'borrador', 'La actualización conserva el id/estado y persiste los cambios.');
    $assert((int)$pdo->query('SELECT COUNT(*) FROM gob_presupuestos')->fetchColumn() === 1, 'Actualizar no crea un segundo presupuesto.');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "gob_presupuestos_presupuesto_save_handler_test: OK (SQLite :memory:)\n");
