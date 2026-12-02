<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/erp_logistica_catalogo';
$contractPath = $root . '/modules/ERP_CATALOG_CONTRACT.json';
$ownershipPath = $root . '/modules/ERP_DATA_CONTRACT.json';
$failures = 0;
$assertions = 0;

$assert = static function (bool $condition, string $message) use (&$failures, &$assertions): void {
    $assertions++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$tableBlock = static function (string $sql, string $table): string {
    if (preg_match(
        '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\((.*?)\)\s*(?:ENGINE=.*?)?;/si',
        $sql,
        $match
    ) !== 1) {
        return '';
    }
    return (string) ($match[1] ?? '');
};

$tableColumns = static function (string $sql, string $table) use ($tableBlock): array {
    $block = $tableBlock($sql, $table);
    preg_match_all('/^\s*([a-z][a-z0-9_]*)\s+(?:INT|INTEGER|BIGINT|VARCHAR|TEXT|MEDIUMTEXT|DECIMAL|NUMERIC|TINYINT|DATETIME)/mi', $block, $matches);
    $columns = array_values(array_unique(array_map('strtolower', $matches[1] ?? [])));
    sort($columns, SORT_STRING);
    return $columns;
};

$assert(is_file($contractPath), 'Existe el contrato machine-readable del catálogo ERP');
$contract = is_file($contractPath)
    ? json_decode((string) file_get_contents($contractPath), true)
    : null;
$assert(is_array($contract), 'El contrato de catálogo es JSON válido');
if (!is_array($contract)) {
    echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
    echo 'Failures: ' . $failures . PHP_EOL;
    exit(1);
}

$mysql = (string) file_get_contents($moduleRoot . '/db/install.mysql.sql');
$sqlite = (string) file_get_contents($moduleRoot . '/db/install.sqlite.sql');
$catalogLib = (string) file_get_contents($moduleRoot . '/lib.php');
$salesLib = (string) file_get_contents($root . '/modules/erp_logistica_ventas/lib.php');
$warehouseLib = (string) file_get_contents($root . '/modules/erp_logistica_almacenes/lib.php');
$shippingLib = (string) file_get_contents($root . '/modules/erp_logistica_envios/lib.php');
$purchasesLib = (string) file_get_contents($root . '/modules/erp_logistica_compras/lib.php');
$saveProduct = (string) file_get_contents($moduleRoot . '/actions/save_product.php');

$assert((int) ($contract['contract_version'] ?? 0) === 3, 'El contrato de catálogo declara versión 3');
$assert(($contract['phase'] ?? '') === 'ERP-300C', 'El contrato corresponde al checkpoint ERP-300C');
$assert(($contract['owner_module'] ?? '') === 'erp_logistica_catalogo', 'Catálogo conserva el ownership del maestro');
$assert(($contract['ownership_contract'] ?? '') === 'ERP_DATA_CONTRACT.json', 'El contrato semántico referencia y no duplica el contrato de ownership');
$assert(($contract['canonical_product']['table'] ?? '') === 'erp_products', 'erp_products es el maestro canónico');
$assert(($contract['canonical_product']['identity'] ?? '') === 'id', 'La identidad intermodular estable es product_id');
$assert(
    !in_array('tenant_id', $contract['canonical_product']['current_fields'] ?? [], true)
        && str_starts_with((string) ($contract['isolation'] ?? ''), 'one Docker deployment'),
    'El contrato conserva el aislamiento por despliegue sin tenant_id en producto'
);

$mysqlProductColumns = $tableColumns($mysql, 'erp_products');
$sqliteProductColumns = $tableColumns($sqlite, 'erp_products');
$assert($mysqlProductColumns === $sqliteProductColumns, 'MySQL y SQLite publican las mismas columnas de producto');
$declaredFields = array_values($contract['canonical_product']['current_fields'] ?? []);
sort($declaredFields, SORT_STRING);
$assert($declaredFields === $mysqlProductColumns, 'El contrato enumera exactamente los campos actuales de erp_products');

$businessKeys = $contract['canonical_product']['business_keys'] ?? [];
$assert(($businessKeys['sku'] ?? '') === 'required_global_unique', 'SKU es clave de negocio global, obligatoria y única');
$assert(($businessKeys['slug'] ?? '') === 'required_global_unique', 'Slug es clave técnica global, obligatoria y única');
foreach (['sku', 'slug'] as $uniqueColumn) {
    $assert(
        preg_match('/\b' . $uniqueColumn . '\b[^,\n]*\bNOT NULL UNIQUE\b/i', $tableBlock($mysql, 'erp_products')) === 1
            && preg_match('/\b' . $uniqueColumn . '\b[^,\n]*\bNOT NULL UNIQUE\b/i', $tableBlock($sqlite, 'erp_products')) === 1,
        $uniqueColumn . ': unicidad obligatoria presente en ambos instaladores'
    );
}

$kinds = is_array($contract['current_product_kinds'] ?? null) ? $contract['current_product_kinds'] : [];
$kindNames = array_keys($kinds);
sort($kindNames, SORT_STRING);
$assert($kindNames === ['pack', 'service', 'simple'], 'El contrato caracteriza exactamente los tres tipos sembrados');
foreach ($kindNames as $kind) {
    $seedPattern = '/[\(,]\s*\'[^\']+\'\s*,\s*\'' . preg_quote($kind, '/') . '\'/i';
    $assert(
        preg_match($seedPattern, $mysql) === 1
            && preg_match($seedPattern, $sqlite) === 1
            && str_contains($catalogLib, "'" . $kind . "' =>"),
        $kind . ': el tipo existe en instaladores y seed runtime'
    );
}
$assert(($kinds['simple']['end_to_end_status'] ?? '') === 'stock_flows_supported', 'Producto simple se reconoce como flujo inventariable soportado');
$assert(($kinds['service']['end_to_end_status'] ?? '') === 'non_stock_flows_supported_when_is_stock_managed_is_zero', 'Servicio no inventariable se anuncia con flujo end-to-end explícito');
$assert(($kinds['pack']['end_to_end_status'] ?? '') === 'composition_only_not_exploded', 'Pack no se anuncia todavía con explosión de stock/venta');
$inventoryPolicy = $contract['inventory_policy'] ?? [];
$assert(
    ($inventoryPolicy['field'] ?? '') === 'erp_products.is_stock_managed'
        && ($inventoryPolicy['type_independent'] ?? null) === true
        && ($inventoryPolicy['legacy_policy'] ?? '') === 'preserve_as_stock_managed_without_semantic_reclassification',
    'La política inventariable es explícita, independiente del tipo y compatible con datos legacy'
);

$capabilities = $contract['current_capabilities'] ?? [];
$assert(($capabilities['attributes']['status'] ?? '') === 'definitions_only', 'Atributos se caracterizan como definiciones sin valores');
$assert(($capabilities['tags']['status'] ?? '') === 'definitions_only', 'Etiquetas se caracterizan como definiciones sin asignación');
$assert(($capabilities['prices']['status'] ?? '') === 'definitions_only_quantity_tiers_not_resolved', 'Tarifas auxiliares no se anuncian como resolver comercial');
$assert(($capabilities['packs']['status'] ?? '') === 'composition_definition_only', 'Packs actuales sólo garantizan su composición');

$quantityContract = is_array($contract['quantity_and_units'] ?? null) ? $contract['quantity_and_units'] : [];
$assert(
    ($quantityContract['status'] ?? '') === 'base_unit_and_quantity_precision_supported'
        && ($quantityContract['registry_table'] ?? '') === 'erp_units_of_measure'
        && ($quantityContract['product_reference'] ?? '') === 'erp_products.base_unit_id',
    'El contrato publica unidad base y precisión como capacidad transversal'
);
$assert(
    ($quantityContract['precision_range'] ?? []) === [0, 4]
        && ($quantityContract['invalid_scale_behavior'] ?? '') === 'reject_without_silent_rounding'
        && (float) ($quantityContract['max_operational_quantity'] ?? 0) === 99999999.9999,
    'La precisión y el máximo operativo están acotados sin redondear entradas inválidas'
);

$allCreatedTables = strtolower($mysql . "\n" . $sqlite);
$absentTables = array_values($contract['explicitly_absent']['tables'] ?? []);
sort($absentTables, SORT_STRING);
$expectedAbsentTables = [
    'erp_product_attribute_values',
    'erp_product_identifiers',
    'erp_product_tag_assignments',
    'erp_product_variants',
];
$assert($absentTables === $expectedAbsentTables, 'El contrato enumera las relaciones universales aún ausentes');
foreach ($absentTables as $table) {
    $assert(!preg_match('/\bCREATE TABLE(?: IF NOT EXISTS)?\s+' . preg_quote($table, '/') . '\b/i', $allCreatedTables), $table . ': la ausencia declarada coincide con el DDL');
}

$absentProductColumns = array_values($contract['explicitly_absent']['product_columns'] ?? []);
sort($absentProductColumns, SORT_STRING);
$expectedAbsentColumns = ['primary_identifier'];
$assert($absentProductColumns === $expectedAbsentColumns, 'El contrato identifica las políticas mínimas aún no codificadas');
foreach ($absentProductColumns as $column) {
    $assert(!in_array($column, $mysqlProductColumns, true), $column . ': la ausencia declarada coincide con erp_products');
}

$snapshots = is_array($contract['document_snapshots'] ?? null) ? $contract['document_snapshots'] : [];
$snapshotTables = [
    'sales_order_line' => [$root . '/modules/erp_logistica_ventas/db/install.mysql.sql', 'erp_sales_order_lines'],
    'sales_return_line' => [$root . '/modules/erp_logistica_ventas/db/install.mysql.sql', 'erp_sales_return_lines'],
    'purchase_order_line' => [$root . '/modules/erp_logistica_compras/db/install.mysql.sql', 'erp_purchase_order_lines'],
    'purchase_receipt_line' => [$root . '/modules/erp_logistica_recepcion/db/install.mysql.sql', 'erp_purchase_receipt_lines'],
    'shipment_line' => [$root . '/modules/erp_logistica_envios/db/install.mysql.sql', 'erp_shipment_lines'],
    'delivery_note_line' => [$root . '/modules/erp_logistica_envios/db/install.mysql.sql', 'erp_sales_delivery_note_lines'],
];
foreach ($snapshotTables as $contractKey => [$installPath, $table]) {
    $sourceColumns = $tableColumns((string) file_get_contents($installPath), $table);
    $snapshotFields = array_values($snapshots[$contractKey]['fields'] ?? []);
    $missing = array_values(array_diff($snapshotFields, $sourceColumns));
    $assert($snapshotFields !== [] && $missing === [], $contractKey . ': todos los campos snapshot declarados existen');
}

$ownership = json_decode((string) file_get_contents($ownershipPath), true);
$catalogTables = array_values($contract['owned_domain_tables'] ?? []);
sort($catalogTables, SORT_STRING);
$expectedCatalogTables = [
    'erp_product_attributes',
    'erp_product_brands',
    'erp_product_categories',
    'erp_product_pack_items',
    'erp_product_packs',
    'erp_product_prices',
    'erp_product_tags',
    'erp_product_types',
    'erp_products',
    'erp_units_of_measure',
];
$assert($catalogTables === $expectedCatalogTables, 'El contrato semántico referencia exactamente las diez tablas de dominio del catálogo');
foreach ($catalogTables as $table) {
    $assert(
        (($ownership['table_ownership'][$table]['owner'] ?? '') === 'erp_logistica_catalogo'),
        $table . ': ownership delegado al contrato global'
    );
}

$sqlite = new PDO('sqlite::memory:');
$sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sqlite->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
$seededTypes = $sqlite->query('SELECT slug FROM erp_product_types ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN);
$assert($seededTypes === ['pack', 'service', 'simple'], 'SQLite instala exactamente los tres tipos base caracterizados');
$seededUnits = $sqlite->query('SELECT id, code, quantity_precision FROM erp_units_of_measure ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$assert(
    ($seededUnits[0] ?? null) === ['id' => 1, 'code' => 'unit', 'quantity_precision' => 2]
        && in_array(['id' => 2, 'code' => 'piece', 'quantity_precision' => 0], $seededUnits, true)
        && in_array(['id' => 3, 'code' => 'kg', 'quantity_precision' => 3], $seededUnits, true),
    'SQLite instala unidades base estables con precisiones operativas'
);
$insert = $sqlite->prepare(
    'INSERT INTO erp_products (sku, name, slug, product_type) VALUES (:sku, :name, :slug, :product_type)'
);
$insert->execute(['sku' => 'ERP-300A-SKU', 'name' => 'Producto contractual', 'slug' => 'erp-300a-producto', 'product_type' => 'simple']);
$duplicateRejected = false;
try {
    $insert->execute(['sku' => 'ERP-300A-SKU', 'name' => 'Duplicado', 'slug' => 'erp-300a-duplicado', 'product_type' => 'simple']);
} catch (PDOException) {
    $duplicateRejected = true;
}
$assert($duplicateRejected, 'El motor rechaza un SKU duplicado');
$assert(
    (int) $sqlite->query("SELECT is_stock_managed FROM erp_products WHERE sku = 'ERP-300A-SKU'")->fetchColumn() === 1,
    'El valor por defecto mantiene inventariables los productos legacy'
);
$assert(
    (int) $sqlite->query("SELECT base_unit_id FROM erp_products WHERE sku = 'ERP-300A-SKU'")->fetchColumn() === 1,
    'El valor por defecto asigna la unidad legacy sin reinterpretar cantidades'
);

$assert(
    str_contains($salesLib, 'SELECT id, sku, name, is_stock_managed, price_sale, tax_rate FROM erp_products')
        && str_contains($warehouseLib, 'erp_warehouse_assert_stock_managed_product')
        && str_contains($shippingLib, 'Las líneas no inventariables no se pueden expedir.')
        && str_contains($purchasesLib, "(int) (\$line['is_stock_managed'] ?? 1) === 1")
        && str_contains($saveProduct, "in_array((string) \$rawStockPolicy, ['0', '1'], true)")
        && !str_contains($warehouseLib, 'erp_product_pack_items')
        && !str_contains($salesLib, 'erp_product_pack_items'),
    'La política no inventariable y el límite de packs son observables en todos los consumidores'
);
$assert(
    ($contract['vertical_extension_rule']['reference'] ?? '') === 'product_id'
        && ($contract['vertical_extension_rule']['duplicate_master'] ?? null) === false,
    'Los verticales referencian product_id y no duplican el maestro'
);
$assert(
    array_map('basename', glob($moduleRoot . '/db/migrations/mysql/*.sql') ?: [])
        === array_map('basename', glob($moduleRoot . '/db/migrations/sqlite/*.sql') ?: []),
    'ERP-300C publica el mismo historial de migraciones de Catálogo por driver'
);

$readme = (string) file_get_contents($moduleRoot . '/README.md');
$matrix = (string) file_get_contents($root . '/docs/architecture/ERP_CAPABILITY_MATRIX.md');
$assert(str_contains($readme, 'CATALOG_CONTRACT.json'), 'El README local enlaza el contrato distribuible');
$assert(str_contains($matrix, 'ERP-300C'), 'La matriz global distingue el alcance certificado de ERP-300C');

echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
