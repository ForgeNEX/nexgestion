<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$createdTables = static function (string $sql): array {
    preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?/i', $sql, $matches);
    return array_values(array_unique($matches[1] ?? []));
};

$droppedTables = static function (string $sql): array {
    preg_match_all('/DROP\s+TABLE\s+IF\s+EXISTS\s+`?([a-z0-9_]+)`?/i', $sql, $matches);
    return array_values(array_unique($matches[1] ?? []));
};

$assertUninstallContract = static function (string $driver) use ($root, $assert, $createdTables, $droppedTables): void {
    $installSql = (string) file_get_contents($root . '/modules/energia/db/install.' . $driver . '.sql');
    $uninstallSql = (string) file_get_contents($root . '/modules/energia/db/uninstall.' . $driver . '.sql');
    $created = $createdTables($installSql);
    $dropped = $droppedTables($uninstallSql);

    $missingDrops = array_values(array_diff($created, $dropped));
    $assert(
        $missingDrops === [],
        'El uninstall de ' . $driver . ' no elimina: ' . implode(', ', $missingDrops)
    );

    $unexpectedDrops = array_values(array_diff($dropped, $created));
    $assert(
        $unexpectedDrops === [],
        'El uninstall de ' . $driver . ' elimina tablas que no pertenecen al install: ' . implode(', ', $unexpectedDrops)
    );

    $dropOrder = array_flip($dropped);
    preg_match_all(
        '/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?\s*\((.*?)\)\s*(?:ENGINE\s*=.*)?;/is',
        $installSql,
        $tableBlocks,
        PREG_SET_ORDER
    );

    foreach ($tableBlocks as $tableBlock) {
        $child = $tableBlock[1];
        preg_match_all('/REFERENCES\s+`?([a-z0-9_]+)`?/i', $tableBlock[2], $references);
        foreach (array_unique($references[1] ?? []) as $parent) {
            if (!isset($dropOrder[$child], $dropOrder[$parent])) {
                continue;
            }
            $assert(
                $dropOrder[$child] < $dropOrder[$parent],
                'Orden inválido en ' . $driver . ': ' . $child . ' debe eliminarse antes de ' . $parent
            );
        }
    }
};

$assertUninstallContract('mysql');
$assertUninstallContract('sqlite');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec((string) file_get_contents($root . '/modules/energia/db/install.sqlite.sql'));

    $pdo->exec("INSERT INTO mod_energia_comercializadoras (nombre) VALUES ('Comercializadora prueba')");
    $carrierId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO mod_energia_gerencias (nombre) VALUES ('Gerencia prueba')");
    $gerenciaId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO mod_energia_tarifas (comercializadora_id, nombre) VALUES ({$carrierId}, 'Tarifa prueba')");
    $pdo->exec("INSERT INTO mod_energia_contratos (contrato_ref, comercializadora_id, gerencia_id, cliente_nombre) VALUES ('ENE-UNINSTALL-1', {$carrierId}, {$gerenciaId}, 'Titular prueba')");
    $contractId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO mod_energia_comisiones_historicas (contrato_id, beneficiario_tipo) VALUES ({$contractId}, 'Usuario')");

    $pdo->exec((string) file_get_contents($root . '/modules/energia/db/uninstall.sqlite.sql'));
    $remaining = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'mod_energia_%'")
        ->fetchAll(PDO::FETCH_COLUMN);
    $assert($remaining === [], 'La desinstalación SQLite dejó tablas del módulo: ' . implode(', ', $remaining));
}

echo "energia_uninstall_contract_test: OK\n";
