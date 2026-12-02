<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/db.php';

use App\Billing\Verifactu\VerifactuService;

if (!isset($pdo) || !$pdo instanceof PDO) {
    fwrite(STDOUT, "SKIP: no hay conexión de base de datos.\n");
    exit(0);
}

$_ENV['APP_ENV'] = 'development';
$_SERVER['APP_ENV'] = 'development';
$pdo->beginTransaction();

try {
    $service = new VerifactuService($pdo);
    $service->saveConfig([
        'enabled' => false,
        'environment' => 'production',
        'software_id' => 'NG',
        'software_installation_number' => 'cancellation-test',
        'software_vendor_name' => 'NEXGestion',
        'software_vendor_nif' => 'B12345674',
        'taxpayer_name' => 'Empresa de prueba SL',
        'taxpayer_nif' => 'B12345674',
        'taxpayer_business_type' => 'sociedad_limitada',
        'taxpayer_address' => 'Calle Fiscal 1',
        'taxpayer_postal_code' => '28001',
        'taxpayer_city' => 'Madrid',
        'taxpayer_province' => 'Madrid',
        'taxpayer_country' => 'España',
    ]);
    $created = $service->createInvoice([
        'series_code' => 'FRA', 'invoice_number' => 'C' . time(), 'issue_date' => date('Y-m-d'),
        'operation_date' => date('Y-m-d'), 'currency' => 'EUR', 'doc_type' => 'FACTURA',
        'customer_name' => 'Cliente de prueba SL', 'customer_tax_id' => 'B12345674', 'customer_country' => 'España',
        'description' => 'Factura anulable de prueba', 'subtotal_amount' => '100.00', 'tax_amount' => '21.00', 'total_amount' => '121.00', 'tax_rate' => 21,
        'lines' => [['description' => 'Servicio', 'quantity' => 1, 'unit_price' => '100.00', 'line_total' => '100.00']],
    ]);
    if (empty($created['ok'])) {
        throw new RuntimeException((string) ($created['error'] ?? 'No se creó la factura.'));
    }
    $invoiceId = (int) $created['invoice_id'];
    $issued = $service->issueDraft($invoiceId);
    if (empty($issued['ok'])) {
        throw new RuntimeException((string) ($issued['error'] ?? 'No se emitió la factura.'));
    }
    $cancelled = $service->cancelIssuedInvoice($invoiceId);
    if (empty($cancelled['ok'])) {
        throw new RuntimeException((string) ($cancelled['error'] ?? 'No se creó la anulación.'));
    }
    $cancellationId = (int) $cancelled['cancellation_id'];
    $xml = (string) $pdo->query('SELECT record_xml FROM billing_fiscal_cancellations WHERE id = ' . $cancellationId)->fetchColumn();
    if (!str_contains($xml, '<sum1:RegistroAnulacion>')) {
        throw new RuntimeException('El XML no contiene RegistroAnulacion.');
    }
    $ledger = $pdo->query('SELECT record_type, invoice_id, cancellation_id FROM billing_fiscal_records WHERE cancellation_id = ' . $cancellationId)->fetch(PDO::FETCH_ASSOC);
    if (!is_array($ledger) || (string) $ledger['record_type'] !== 'cancellation' || $ledger['invoice_id'] !== null) {
        throw new RuntimeException('La anulación no quedó registrada como evento independiente en el ledger.');
    }
    if ((string) $pdo->query('SELECT status FROM billing_invoices WHERE id = ' . $invoiceId)->fetchColumn() !== 'issued') {
        throw new RuntimeException('La anulación ha alterado la factura original.');
    }
    if (!empty($service->cancelIssuedInvoice($invoiceId)['ok'])) {
        throw new RuntimeException('La misma factura no debe admitir una segunda anulación.');
    }
    $pdo->rollBack();
    echo "OK: RegistroAnulacion encadenado sin mutar la factura original.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Uncaught Exception: ' . $e->getMessage() . "\n");
    exit(1);
}
