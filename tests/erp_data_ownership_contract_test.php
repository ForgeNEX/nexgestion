<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$contractPath = $root . '/modules/ERP_DATA_CONTRACT.json';
$failures = 0;
$assertions = 0;

$assert = static function (bool $condition, string $message) use (&$failures, &$assertions): void {
    $assertions++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$extractCreatedTables = static function (string $source): array {
    preg_match_all(
        '~\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?([a-z][a-z0-9_]*)~i',
        $source,
        $matches
    );
    $tables = array_values(array_unique(array_map('strtolower', $matches[1] ?? [])));
    sort($tables, SORT_STRING);
    return $tables;
};

$assert(is_file($contractPath), 'Existe el contrato machine-readable de datos ERP');
$contract = is_file($contractPath)
    ? json_decode((string) file_get_contents($contractPath), true)
    : null;
$assert(is_array($contract), 'El contrato ERP es JSON válido');
if (!is_array($contract)) {
    echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
    exit(1);
}

$assert((int) ($contract['contract_version'] ?? 0) === 2, 'El contrato de datos ERP declara versión 2');
$modules = array_values($contract['family_modules'] ?? []);
$tables = is_array($contract['table_ownership'] ?? null) ? $contract['table_ownership'] : [];
$assert(count($modules) === 7, 'El contrato enumera los siete módulos ERP');
$assert(count($tables) === 43, 'El contrato asigna las 43 tablas ERP');
$assert(
    count(array_filter($tables, static fn (array $entry): bool => ($entry['kind'] ?? '') === 'domain')) === 38,
    'El contrato distingue las 38 tablas de dominio'
);
$assert(
    count(array_filter($tables, static fn (array $entry): bool => ($entry['kind'] ?? '') === 'module_meta')) === 5,
    'El contrato distingue las cinco tablas meta históricas'
);

$installedOwners = [];
foreach ($modules as $slug) {
    $modulePath = $root . '/modules/' . $slug;
    $mysqlPath = $modulePath . '/db/install.mysql.sql';
    $sqlitePath = $modulePath . '/db/install.sqlite.sql';
    $assert(is_file($mysqlPath) && is_file($sqlitePath), $slug . ': instaladores MySQL y SQLite presentes');

    $mysqlTables = $extractCreatedTables((string) file_get_contents($mysqlPath));
    $sqliteTables = $extractCreatedTables((string) file_get_contents($sqlitePath));
    $assert($mysqlTables === $sqliteTables, $slug . ': MySQL y SQLite crean los mismos nombres de tabla');

    foreach ($mysqlTables as $table) {
        $assert(!isset($installedOwners[$table]), $table . ': un único instalador propietario');
        $installedOwners[$table] = $slug;
    }

    $libPath = $modulePath . '/lib.php';
    $libSource = (string) file_get_contents($libPath);
    $ensureFunction = (string) ($contract['schema_evolution'][$slug]['ensure_function'] ?? '');
    $assert(
        $ensureFunction !== '' && preg_match('/\bfunction\s+' . preg_quote($ensureFunction, '/') . '\s*\(/', $libSource) === 1,
        $slug . ': declara su ensure_schema inventariado'
    );

    $mysqlMigrations = $modulePath . '/db/migrations/mysql';
    $sqliteMigrations = $modulePath . '/db/migrations/sqlite';
    $mysqlMigrationFiles = is_dir($mysqlMigrations)
        ? array_map('basename', glob($mysqlMigrations . '/*.sql') ?: [])
        : [];
    $sqliteMigrationFiles = is_dir($sqliteMigrations)
        ? array_map('basename', glob($sqliteMigrations . '/*.sql') ?: [])
        : [];
    sort($mysqlMigrationFiles, SORT_STRING);
    sort($sqliteMigrationFiles, SORT_STRING);
    $migrationsPresent = $mysqlMigrationFiles !== [] || $sqliteMigrationFiles !== [];
    $assert(
        $migrationsPresent === (bool) ($contract['schema_evolution'][$slug]['module_migrations_present'] ?? false),
        $slug . ': el contrato refleja la presencia real de migraciones locales'
    );
    $assert(
        $mysqlMigrationFiles === $sqliteMigrationFiles,
        $slug . ': ambos drivers publican el mismo historial de migraciones locales'
    );
    $upgradePath = (string) ($contract['schema_evolution'][$slug]['current_upgrade_path'] ?? '');
    $assert(
        $migrationsPresent
            ? $upgradePath === 'versioned_module_migrations_with_runtime_fallback'
            : $upgradePath === 'install_with_runtime_ensure',
        $slug . ': la ruta contractual de evolución coincide con sus migraciones'
    );
}

ksort($installedOwners);
$contractTableNames = array_keys($tables);
sort($contractTableNames, SORT_STRING);
$assert(array_keys($installedOwners) === $contractTableNames, 'El contrato cubre exactamente las tablas de los instaladores');

foreach ($tables as $table => $entry) {
    $owner = (string) ($entry['owner'] ?? '');
    $writers = array_values($entry['allowed_direct_writers'] ?? []);
    $assert(isset($installedOwners[$table]) && $installedOwners[$table] === $owner, $table . ': propietario contractual coincide con el instalador');
    $assert(in_array($owner, $modules, true), $table . ': propietario pertenece a la familia');
    if (($entry['kind'] ?? '') === 'domain') {
        $assert(in_array($owner, $writers, true), $table . ': el propietario conserva escritura SQL');
    } else {
        $assert($writers === [], $table . ': tabla meta sin escritores runtime');
    }
}

$observedCrossWrites = [];
$dmlPattern = '~\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+[`"]?(erp_[a-z0-9_]+|module_erp_logistica_[a-z0-9_]+)\b~i';
foreach ($modules as $slug) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/modules/' . $slug, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        preg_match_all($dmlPattern, $source, $matches);
        foreach (array_unique(array_map('strtolower', $matches[1] ?? [])) as $table) {
            $assert(isset($tables[$table]), $slug . ': DML literal apunta a tabla ERP inventariada ' . $table);
            if (!isset($tables[$table])) {
                continue;
            }
            $writers = array_values($tables[$table]['allowed_direct_writers'] ?? []);
            $assert(in_array($slug, $writers, true), $slug . ': escritor SQL autorizado para ' . $table);
            $owner = (string) ($tables[$table]['owner'] ?? '');
            if ($slug !== $owner) {
                $observedCrossWrites[$slug . '|' . $owner . '|' . $table] = true;
            }
        }
    }
}

$declaredCrossWrites = [];
foreach (($contract['direct_cross_write_exceptions'] ?? []) as $exception) {
    $key = (string) ($exception['writer'] ?? '')
        . '|' . (string) ($exception['owner'] ?? '')
        . '|' . (string) ($exception['table'] ?? '');
    $declaredCrossWrites[$key] = true;
    $assert(trim((string) ($exception['removal_target'] ?? '')) !== '', $key . ': excepción directa tiene fase de retirada');
}
ksort($observedCrossWrites);
ksort($declaredCrossWrites);
$assert($observedCrossWrites === $declaredCrossWrites, 'Toda escritura SQL cruzada está declarada y no hay excepciones obsoletas');

foreach (($contract['mutation_service_edges'] ?? []) as $edge) {
    $caller = (string) ($edge['caller'] ?? '');
    $owner = (string) ($edge['owner'] ?? '');
    $callerSource = (string) file_get_contents($root . '/modules/' . $caller . '/lib.php');
    $ownerSource = (string) file_get_contents($root . '/modules/' . $owner . '/lib.php');
    foreach (($edge['functions'] ?? []) as $function) {
        $function = (string) $function;
        $assert(
            preg_match('/\bfunction\s+' . preg_quote($function, '/') . '\s*\(/', $ownerSource) === 1,
            $owner . ': define el servicio de mutación ' . $function
        );
        $assert(
            preg_match('/\b' . preg_quote($function, '/') . '\s*\(/', $callerSource) === 1,
            $caller . ': consume el servicio de ' . $owner . ' ' . $function
        );
    }
}

require_once $root . '/modules/erp_logistica_catalogo/lib.php';
$assert(
    erp_catalog_assert_term_table('erp_product_categories') === 'erp_product_categories',
    'La allowlist conserva las taxonomías de catálogo declaradas'
);
$catalogPdo = (new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
foreach (['erp_catalog_find_or_create_term', 'erp_catalog_insert_term'] as $dynamicHelper) {
    $rejectedDynamicTable = false;
    try {
        $dynamicHelper($catalogPdo, 'users', 'No permitido');
    } catch (InvalidArgumentException) {
        $rejectedDynamicTable = true;
    }
    $assert($rejectedDynamicTable, $dynamicHelper . ': rechaza tablas ajenas al catálogo');
}

echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
