<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/db.php';

use App\Billing\Verifactu\VerifactuService;
use App\Billing\Verifactu\FiscalLifecycleService;

if (!isset($pdo) || !$pdo instanceof PDO || !extension_loaded('openssl')) {
    fwrite(STDOUT, "SKIP: no hay conexión de base de datos u OpenSSL.\n");
    exit(0);
}

$_ENV['APP_ENV'] = 'production';
$_SERVER['APP_ENV'] = 'production';

$certificateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
$certificateRequest = $certificateKey !== false
    ? openssl_csr_new(['commonName' => 'Queue Integration Test', 'organizationName' => 'NEXGestion Test'], $certificateKey)
    : false;
$certificate = $certificateRequest !== false && $certificateKey !== false
    ? openssl_csr_sign($certificateRequest, null, $certificateKey, 2)
    : false;
$certificatePath = tempnam(sys_get_temp_dir(), 'vf-queue-cert-');
$certificatePassword = 'queue-test-secret';
if (
    $certificateKey === false
    || $certificate === false
    || $certificatePath === false
    || !openssl_pkcs12_export_to_file($certificate, $certificatePath, $certificateKey, $certificatePassword)
) {
    if (is_string($certificatePath)) {
        @unlink($certificatePath);
    }
    throw new RuntimeException('No se pudo crear el certificado temporal de la cola fiscal.');
}

try {
    $pdo->beginTransaction();
    $service = new VerifactuService($pdo);
    $fiscalConfig = [
        'enabled' => true,
        'environment' => 'production',
        'software_name' => 'NEXGestion CRM',
        'software_id' => 'NG',
        'software_version' => '1.0.0',
        'software_installation_number' => 'queue-test',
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
        'fiscal_activation_date' => date('Y-m-d'),
        'certificate_path' => $certificatePath,
        'certificate_password' => $certificatePassword,
    ];
    if (!$service->saveConfig($fiscalConfig)) {
        throw new RuntimeException('No se pudo guardar la configuración temporal VERI*FACTU.');
    }

    $suffix = (string) time();
    $created = $service->createInvoice([
        'series_code' => 'VFQ',
        'invoice_number' => 'Q' . $suffix,
        'issue_date' => date('Y-m-d'),
        'operation_date' => date('Y-m-d'),
        'currency' => 'EUR',
        'doc_type' => 'FACTURA',
        'customer_name' => 'Cliente de prueba SL',
        'customer_tax_id' => 'B12345674',
        'customer_country' => 'España',
        'description' => 'Prueba de cola fiscal',
        'subtotal_amount' => '100.00',
        'tax_amount' => '21.00',
        'total_amount' => '121.00',
        'tax_rate' => 21,
    ]);
    if (($created['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($created['error'] ?? 'No se pudo crear la factura de prueba.'));
    }

    $invoiceId = (int) $created['invoice_id'];
    $issued = $service->issueDraft($invoiceId);
    if (($issued['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($issued['error'] ?? 'No se pudo emitir la factura de prueba.'));
    }

    if (empty($issued['queued'])) {
        $queued = $service->queueInvoiceSubmission($invoiceId);
        if (($queued['ok'] ?? false) !== true || empty($queued['queued'])) {
            throw new RuntimeException((string) ($queued['error'] ?? 'La factura no quedó encolada.'));
        }
    }

    $statusStmt = $pdo->prepare('SELECT verifactu_status FROM billing_invoices WHERE id = :id');
    $statusStmt->execute([':id' => $invoiceId]);
    if ((string) $statusStmt->fetchColumn() !== 'queued') {
        throw new RuntimeException('La factura debe permanecer en estado queued antes de que el worker la procese.');
    }

    $jobStmt = $pdo->prepare("SELECT COUNT(*) FROM jobs WHERE queue = 'fiscal' AND JSON_EXTRACT(payload, '$.data.invoice_id') = :invoice_id");
    $jobStmt->execute([':invoice_id' => $invoiceId]);
    if ((int) $jobStmt->fetchColumn() !== 1) {
        throw new RuntimeException('Debe existir exactamente un trabajo fiscal para la factura emitida.');
    }

    $second = $service->createInvoice([
        'series_code' => 'VFS',
        'invoice_number' => 'S' . $suffix,
        'issue_date' => date('Y-m-d'),
        'operation_date' => date('Y-m-d'),
        'currency' => 'EUR',
        'doc_type' => 'FACTURA',
        'customer_name' => 'Cliente de prueba SL',
        'customer_tax_id' => 'B12345674',
        'customer_country' => 'España',
        'description' => 'Prueba de cadena fiscal entre series',
        'subtotal_amount' => '100.00',
        'tax_amount' => '21.00',
        'total_amount' => '121.00',
        'tax_rate' => 21,
    ]);
    if (($second['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($second['error'] ?? 'No se pudo crear la segunda factura de cadena.'));
    }
    $secondInvoiceId = (int) $second['invoice_id'];
    $secondIssued = $service->issueDraft($secondInvoiceId);
    if (($secondIssued['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($secondIssued['error'] ?? 'No se pudo emitir la segunda serie fiscal.'));
    }
    $chainStmt = $pdo->prepare('SELECT chain_id, sequence_no, previous_hash FROM billing_fiscal_records WHERE invoice_id = :invoice_id');
    $chainStmt->execute([':invoice_id' => $invoiceId]);
    $firstTrace = $chainStmt->fetch(PDO::FETCH_ASSOC);
    $chainStmt->execute([':invoice_id' => $secondInvoiceId]);
    $secondTrace = $chainStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($firstTrace) || !is_array($secondTrace)
        || (int) $firstTrace['chain_id'] !== (int) $secondTrace['chain_id']
        || (int) $secondTrace['sequence_no'] !== (int) $firstTrace['sequence_no'] + 1) {
        throw new RuntimeException('Dos series del mismo SIF y emisor deben compartir una única cadena fiscal consecutiva.');
    }
    $firstHashStmt = $pdo->prepare('SELECT verifactu_hash FROM billing_invoices WHERE id = :id');
    $firstHashStmt->execute([':id' => $invoiceId]);
    if ((string) $secondTrace['previous_hash'] !== (string) $firstHashStmt->fetchColumn()) {
        throw new RuntimeException('La segunda serie debe enlazar la huella de la factura anterior, no abrir una cadena paralela.');
    }

    try {
        $pdo->prepare('UPDATE billing_invoices SET total_amount = 999.99 WHERE id = :id')->execute([':id' => $invoiceId]);
        throw new RuntimeException('Una actualización SQL directa no debe poder cambiar una factura emitida.');
    } catch (PDOException $e) {
        if (!str_contains($e->getMessage(), 'inmutable')) {
            throw $e;
        }
    }
    try {
        $pdo->prepare('DELETE FROM billing_invoices WHERE id = :id')->execute([':id' => $invoiceId]);
        throw new RuntimeException('Un borrado SQL directo no debe poder borrar una factura emitida.');
    } catch (PDOException $e) {
        if (!str_contains($e->getMessage(), 'no se puede borrar')) {
            throw $e;
        }
    }

    $fiscalConfig['software_version'] = '1.0.1';
    $service->saveConfig($fiscalConfig);
    $changed = $service->createInvoice([
        'series_code' => 'VFQ',
        'invoice_number' => 'Q' . $suffix . 'B',
        'issue_date' => date('Y-m-d'),
        'operation_date' => date('Y-m-d'),
        'currency' => 'EUR',
        'doc_type' => 'FACTURA',
        'customer_name' => 'Cliente de prueba SL',
        'customer_tax_id' => 'B12345674',
        'customer_country' => 'España',
        'description' => 'Prueba de bloqueo fiscal',
        'subtotal_amount' => '100.00',
        'tax_amount' => '21.00',
        'total_amount' => '121.00',
        'tax_rate' => 21,
    ]);
    if (($changed['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($changed['error'] ?? 'No se pudo crear el borrador de bloqueo.'));
    }
    $blocked = $service->issueDraft((int) $changed['invoice_id']);
    if (($blocked['ok'] ?? true) !== false || !str_contains((string) ($blocked['error'] ?? ''), 'ya está bloqueado')) {
        throw new RuntimeException('Una modificación del SIF no debe poder emitir en un ejercicio ya iniciado.');
    }
    try {
        (new FiscalLifecycleService($pdo))->assertCurrentExerciseConfigurationMutable();
        throw new RuntimeException('La configuración fiscal debía quedar bloqueada tras la primera emisión.');
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(), 'ya tiene emisiones')) {
            throw $e;
        }
    }

    fwrite(STDOUT, "OK: cola fiscal persistente y bloqueo de ejercicio verificados sin envío HTTP a AEAT.\n");
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    @unlink($certificatePath);
}
