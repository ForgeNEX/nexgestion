<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "billing_core_list_v2_render_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';
if (!function_exists('app_env')) {
    function app_env(string $key, mixed $default = null): mixed
    {
        return $default;
    }
}
require_once $baseDir . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, dni TEXT, email TEXT, address TEXT, zip_code TEXT, city TEXT, province TEXT, country TEXT)');
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260701_000092_add_billing_verifactu_core.sql'));
$pdo->exec('CREATE TABLE billing_fiscal_cancellations (id INTEGER PRIMARY KEY, invoice_id INTEGER, status TEXT, response_csv TEXT, last_error TEXT)');
$pdo->exec('CREATE TABLE billing_fiscal_chains (id INTEGER PRIMARY KEY, taxpayer_tax_id TEXT, sif_id TEXT, installation_number TEXT)');
$pdo->exec('CREATE TABLE billing_fiscal_records (
    id INTEGER PRIMARY KEY,
    chain_id INTEGER,
    invoice_id INTEGER,
    sequence_no INTEGER,
    record_type TEXT,
    document_number TEXT,
    document_issue_date TEXT,
    previous_hash TEXT,
    record_hash TEXT,
    record_xml_sha256 TEXT,
    hash_generated_at TEXT,
    created_at TEXT
)');
$pdo->exec("INSERT INTO clients (id, name, dni, email, country) VALUES (1, 'Acme Norte', 'B12345678', 'acme@example.test', 'España')");
$insertInvoice = $pdo->prepare('INSERT INTO billing_invoices (
    id, series_code, invoice_number, issue_date, operation_date, currency, status,
    customer_name, description, total_amount, payload_json, verifactu_status
) VALUES (:id, :series, :number, :date, :date, :currency, :status, :customer, :description, :total, :payload, :fiscal)');
$rows = [
    [1, 'FRA', '0001', '2026-08-10', 'EUR', 'draft', 'Acme Norte', 'Implantación', '1200.00', 'draft'],
    [2, 'FRA', '0002', '2026-08-11', 'EUR', 'issued', 'Beta Sur', 'Consultoría', '2500.00', 'accepted'],
    [3, 'FRA', '0003', '2026-08-12', 'EUR', 'issued', 'Gamma Este', 'Soporte', '500.00', 'error'],
];
foreach ($rows as [$id, $series, $number, $date, $currency, $status, $customer, $description, $total, $fiscal]) {
    $insertInvoice->execute([
        ':id' => $id,
        ':series' => $series,
        ':number' => $number,
        ':date' => $date,
        ':currency' => $currency,
        ':status' => $status,
        ':customer' => $customer,
        ':description' => $description,
        ':total' => $total,
        ':payload' => json_encode(['lines' => [], 'customer_tax_id' => ''], JSON_THROW_ON_ERROR),
        ':fiscal' => $fiscal,
    ]);
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$render = static function (array $query) use ($baseDir, $pdo): string {
    $_GET = $query;
    $_POST = [];
    ob_start();
    include $baseDir . '/views/partials/gestion_facturacion.php';
    return (string) ob_get_clean();
};

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

try {
    $html = $render([
        'mode' => 'list',
        'sort' => 'total_desc',
        'per_page' => '10',
    ]);
    $assert(substr_count($html, 'data-core-list="facturacion"') === 1 && str_contains($html, 'data-core-list-contract="v2"'), 'El listado declara una única superficie CoreList v2.');
    $assert(str_contains($html, 'data-core-list-search="server"') && str_contains($html, 'Buscar por factura o cliente'), 'El buscador persistente delega la consulta al servidor.');
    $assert(str_contains($html, 'name="billing_status"') && str_contains($html, 'name="billing_fiscal"'), 'Los filtros fiscales viven dentro del popover canónico.');
    $assert(strpos($html, 'FRA-0002') < strpos($html, 'FRA-0001'), 'El orden por importe se aplica antes de renderizar la página.');
    $assert(str_contains($html, 'data-billing-preview="2"') && str_contains($html, 'data-billing-pdf='), 'Las acciones de documento del dominio permanecen disponibles.');

    $filteredHtml = $render([
        'mode' => 'list',
        'search' => 'acme',
        'billing_status' => 'draft',
        'billing_fiscal' => 'draft',
        'sort' => 'id_desc',
        'per_page' => '10',
    ]);
    $assert(str_contains($filteredHtml, 'FRA-0001') && !str_contains($filteredHtml, 'FRA-0002'), 'Búsqueda y filtros se aplican sobre el conjunto completo en servidor.');
    $assert(str_contains($filteredHtml, 'name="search" value="acme"') && str_contains($filteredHtml, 'value="draft" selected'), 'El estado normalizado permanece visible después del swap.');

    $documentHtml = $render([
        'mode' => 'list',
        'search' => 'FRA-0002',
        'sort' => 'id_desc',
        'per_page' => '10',
    ]);
    $assert(str_contains($documentHtml, 'FRA-0002') && !str_contains($documentHtml, 'FRA-0001'), 'La búsqueda acepta la referencia completa que ve el usuario.');
} catch (Throwable $error) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $assert(false, 'La vista renderiza sin excepciones: ' . $error->getMessage());
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
