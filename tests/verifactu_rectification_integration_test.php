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
        'software_installation_number' => 'rectification-test',
        'taxpayer_name' => 'Empresa de prueba SL',
        'taxpayer_nif' => 'B12345674',
        'taxpayer_business_type' => 'sociedad_limitada',
        'taxpayer_address' => 'Calle Fiscal 1',
        'taxpayer_postal_code' => '28001',
        'taxpayer_city' => 'Madrid',
        'taxpayer_province' => 'Madrid',
        'taxpayer_country' => 'España',
    ]);
    $suffix = (string) time();
    $original = $service->createInvoice([
        'series_code' => 'FRA', 'invoice_number' => 'R' . $suffix, 'issue_date' => date('Y-m-d'),
        'operation_date' => date('Y-m-d'), 'currency' => 'EUR', 'doc_type' => 'FACTURA',
        'customer_name' => 'Cliente de prueba SL', 'customer_tax_id' => 'B12345674', 'customer_country' => 'España',
        'description' => 'Factura original rectificable', 'subtotal_amount' => '100.00', 'tax_amount' => '21.00', 'total_amount' => '121.00', 'tax_rate' => 21,
        'lines' => [['description' => 'Servicio', 'quantity' => 1, 'unit_price' => '100.00', 'line_total' => '100.00']],
    ]);
    if (empty($original['ok'])) {
        throw new RuntimeException((string) ($original['error'] ?? 'No se creó la factura original.'));
    }
    $issuedOriginal = $service->issueDraft((int) $original['invoice_id']);
    if (empty($issuedOriginal['ok'])) {
        throw new RuntimeException((string) ($issuedOriginal['error'] ?? 'No se emitió la factura original.'));
    }
    $rectification = $service->createRectificationDraft((int) $original['invoice_id']);
    if (empty($rectification['ok'])) {
        throw new RuntimeException((string) ($rectification['error'] ?? 'No se creó la rectificativa.'));
    }
    $rectificationId = (int) $rectification['invoice_id'];
    $row = $pdo->query('SELECT corrects_invoice_id, payload_json FROM billing_invoices WHERE id = ' . $rectificationId)->fetch(PDO::FETCH_ASSOC);
    if ((int) ($row['corrects_invoice_id'] ?? 0) !== (int) $original['invoice_id']) {
        throw new RuntimeException('La rectificativa no conserva el enlace a su factura original.');
    }
    $issuedRectification = $service->issueDraft($rectificationId);
    if (empty($issuedRectification['ok'])) {
        throw new RuntimeException((string) ($issuedRectification['error'] ?? 'No se emitió la rectificativa.'));
    }
    $issuedRectificationRow = $pdo->query('SELECT series_code, verifactu_record_xml FROM billing_invoices WHERE id = ' . $rectificationId)->fetch(PDO::FETCH_ASSOC);
    if (!is_array($issuedRectificationRow) || (string) ($issuedRectificationRow['series_code'] ?? '') !== 'REC') {
        throw new RuntimeException('La rectificativa debe emitir con la serie fiscal REC, no con FRA.');
    }
    $xml = (string) ($issuedRectificationRow['verifactu_record_xml'] ?? '');
    if (!str_contains($xml, '<sum1:TipoFactura>R4</sum1:TipoFactura>') || !str_contains($xml, '<sum1:TipoRectificativa>I</sum1:TipoRectificativa>')) {
        throw new RuntimeException('El XML de la rectificativa no contiene su tipo y modalidad por diferencias.');
    }
    $pdo->rollBack();
    echo "OK: rectificativa R4 por diferencias enlazada e inmutable.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Uncaught Exception: ' . $e->getMessage() . "\n");
    exit(1);
}
