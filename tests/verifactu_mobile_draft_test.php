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
$pdo->exec('CREATE TABLE billing_invoices (
    id INTEGER PRIMARY KEY AUTOINCREMENT, source_module TEXT, source_ref TEXT, client_id INTEGER, series_code TEXT,
    invoice_number TEXT, issue_date TEXT, operation_date TEXT, currency TEXT, status TEXT,
    customer_name TEXT, customer_tax_id TEXT, description TEXT, subtotal_amount TEXT,
    tax_amount TEXT, total_amount TEXT, payload_json TEXT, verifactu_status TEXT,
    verifactu_hash TEXT, verifactu_qr_url TEXT, verifactu_record_xml TEXT,
    created_by_user_id INTEGER, created_at TEXT, updated_at TEXT
)');
$pdo->exec('CREATE TABLE billing_invoice_breakdowns (
    id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER, tax_type TEXT, operation_type TEXT,
    tax_rate TEXT, base_amount TEXT, tax_amount TEXT, surcharge_amount TEXT, created_at TEXT
)');

$result = (new VerifactuService($pdo))->createDraft([
    'customer_name' => 'Cliente móvil',
    'customer_tax_id' => 'B12345674',
    'description' => 'Servicios de mantenimiento',
    'issue_date' => '2026-08-03',
    'tax_rate' => 21,
    'lines' => [
        ['description' => 'Primera línea', 'quantity' => 1, 'unit_price' => 100],
        ['description' => 'Segunda línea', 'quantity' => 2, 'unit_price' => 50],
    ],
], 7);

if (($result['ok'] ?? false) !== true) {
    throw new RuntimeException((string) ($result['error'] ?? 'No se creó el borrador móvil.'));
}

$data = $result['data'] ?? [];
if ((float) ($data['subtotal_amount'] ?? 0) !== 200.0 || (float) ($data['tax_amount'] ?? 0) !== 42.0 || (float) ($data['total_amount'] ?? 0) !== 242.0) {
    throw new RuntimeException('El CRM no recalculó correctamente los totales del borrador.');
}

$row = $pdo->query('SELECT client_id, status, verifactu_status, verifactu_hash, payload_json FROM billing_invoices LIMIT 1')->fetch(PDO::FETCH_ASSOC);
if (!is_array($row) || $row['client_id'] !== null || $row['status'] !== 'draft' || $row['verifactu_status'] !== 'draft' || $row['verifactu_hash'] !== null) {
    throw new RuntimeException('El borrador no debe generar evidencia fiscal.');
}

$payload = json_decode((string) $row['payload_json'], true);
$breakdownCount = (int) $pdo->query('SELECT COUNT(*) FROM billing_invoice_breakdowns')->fetchColumn();
if (!is_array($payload) || count($payload['lines'] ?? []) !== 2 || $breakdownCount !== 1) {
    throw new RuntimeException('El borrador no conservó sus líneas y desglose de IVA.');
}

fwrite(STDOUT, "OK: borrador móvil con líneas y totales server-side.\n");
