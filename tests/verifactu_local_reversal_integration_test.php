<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/db.php';

use App\Billing\Verifactu\VerifactuService;

$_ENV['APP_ENV'] = 'local';
$_SERVER['APP_ENV'] = 'local';

if (!isset($pdo) || !$pdo instanceof PDO) {
    fwrite(STDOUT, "SKIP: no hay conexión de base de datos.\n");
    exit(0);
}

$pdo->beginTransaction();

try {
    $service = new VerifactuService($pdo);
    $service->saveConfig([
        'enabled' => false,
        'environment' => 'production',
        'taxpayer_name' => 'Empresa local de prueba SL',
        'taxpayer_nif' => 'B12345674',
        'taxpayer_business_type' => 'sociedad_limitada',
        'taxpayer_address' => 'Calle Fiscal 1',
        'taxpayer_postal_code' => '28001',
        'taxpayer_city' => 'Madrid',
        'taxpayer_province' => 'Madrid',
        'taxpayer_country' => 'España',
    ]);
    $series = 'FRA';
    $issueDate = '2099-07-21';
    $created = $service->createInvoice([
        'series_code' => $series,
        'invoice_number' => 'LOCAL-' . time(),
        'issue_date' => $issueDate,
        'operation_date' => $issueDate,
        'currency' => 'EUR',
        'doc_type' => 'FACTURA',
        'issuer_name' => 'Empresa local de prueba SL',
        'issuer_nif' => 'B12345674',
        'customer_name' => 'Cliente local SL',
        'customer_tax_id' => 'B12345674',
        'customer_country' => 'España',
        'description' => 'Prueba de reversión local',
        'subtotal_amount' => '100.00',
        'tax_amount' => '21.00',
        'total_amount' => '121.00',
        'tax_rate' => 21,
    ]);
    if (($created['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($created['error'] ?? 'No se pudo crear la factura local.'));
    }

    $invoiceId = (int) $created['invoice_id'];
    $issued = $service->issueDraft($invoiceId);
    if (($issued['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($issued['error'] ?? 'No se pudo emitir la factura local.'));
    }

    $reversed = $service->deleteLocalIssuedInvoice($invoiceId);
    if (($reversed['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($reversed['error'] ?? 'No se pudo revertir la factura local.'));
    }
    $remaining = $pdo->query("SELECT COUNT(*) FROM billing_invoices WHERE id = $invoiceId")->fetchColumn();
    if ((int) $remaining !== 0) {
        throw new RuntimeException('La factura local revertida no fue eliminada.');
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM billing_fiscal_exercises WHERE fiscal_year = 2099')->fetchColumn() !== 0) {
        throw new RuntimeException('El ejercicio local debe liberarse cuando no quedan facturas emitidas.');
    }

    fwrite(STDOUT, "OK: sandbox local revierte solo el extremo fiscal y libera la configuración.\n");
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
