<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Billing\Verifactu\VerifactuService;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP: PDO SQLite no disponible.\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$pdo->exec('CREATE TABLE billing_invoices (
    id INTEGER PRIMARY KEY AUTOINCREMENT, source_module TEXT, source_ref TEXT, series_code TEXT, invoice_number TEXT,
    issue_date TEXT, operation_date TEXT, currency TEXT, status TEXT, fiscal_exercise_id INTEGER, fiscal_series_id INTEGER,
    fiscal_mode TEXT, fiscal_profile_snapshot_json TEXT, customer_name TEXT, customer_tax_id TEXT,
    description TEXT, subtotal_amount TEXT, tax_amount TEXT, total_amount TEXT, payload_json TEXT,
    verifactu_status TEXT, verifactu_hash TEXT, verifactu_qr_url TEXT, verifactu_record_xml TEXT,
    verifactu_response_csv TEXT, verifactu_last_error TEXT, submitted_to_aeat_at TEXT, created_by_user_id INTEGER,
    created_at TEXT, updated_at TEXT
)');
$pdo->exec('CREATE TABLE billing_invoice_breakdowns (
    id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER, tax_type TEXT, operation_type TEXT,
    tax_rate TEXT, base_amount TEXT, tax_amount TEXT, surcharge_amount TEXT, created_at TEXT
)');

$pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)')->execute(['business_legal_name', 'Empresa de prueba SL']);
$pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)')->execute(['business_tax_id', 'B12345674']);
$service = new VerifactuService($pdo);

$baseInvoice = [
    'invoice_number' => '0001',
    'series_code' => 'FAC',
    'issue_date' => '2026-07-21',
    'operation_date' => '2026-07-21',
    'currency' => 'EUR',
    'doc_type' => 'FACTURA',
    'customer_name' => 'Cliente de prueba SL',
    'customer_tax_id' => 'B12345674',
    'customer_country' => 'España',
    'description' => 'Servicio mensual',
    'subtotal_amount' => '100.00',
    'tax_amount' => '21.00',
    'total_amount' => '121.00',
    'tax_rate' => 21,
];

$valid = $service->createInvoice($baseInvoice);
if (($valid['ok'] ?? false) !== true) {
    throw new RuntimeException('La factura ordinaria válida debía poder preparar su registro: ' . ($valid['error'] ?? 'sin detalle'));
}

$issued = $service->issueDraft((int) ($valid['invoice_id'] ?? 0));
if (($issued['ok'] ?? false) !== true || empty($issued['test']) || ($issued['series_code'] ?? '') !== 'TST' || !empty($issued['record_hash'])) {
    throw new RuntimeException('En entorno test la factura debe convertirse en una simulación TST sin huella fiscal: ' . ($issued['error'] ?? 'sin detalle'));
}

$invalidType = $service->createInvoice(array_merge($baseInvoice, ['invoice_number' => '0002', 'doc_type' => 'ALBARAN']));
if (($invalidType['ok'] ?? true) !== false || !str_contains((string) ($invalidType['error'] ?? ''), 'solo admite facturas ordinarias')) {
    throw new RuntimeException('Un albarán no debe poder emitirse como factura fiscal.');
}

$invalidIrpf = $service->createInvoice(array_merge($baseInvoice, ['invoice_number' => '0003', 'irpf_amount' => '15.00']));
if (($invalidIrpf['ok'] ?? true) !== false || !str_contains((string) ($invalidIrpf['error'] ?? ''), 'retención de IRPF')) {
    throw new RuntimeException('Una factura con retención no debe superar el control de total fiscal.');
}

fwrite(STDOUT, "OK: validación fiscal básica VERI*FACTU.\n");
