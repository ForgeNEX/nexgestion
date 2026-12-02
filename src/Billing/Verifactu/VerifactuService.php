<?php

namespace App\Billing\Verifactu;

use App\Billing\Verifactu\Engine\Models\ComputerSystem;
use App\Billing\Verifactu\Engine\Models\Records\BreakdownDetails;
use App\Billing\Verifactu\Engine\Models\Records\CancellationRecord;
use App\Billing\Verifactu\Engine\Models\Records\CorrectiveType;
use App\Billing\Verifactu\Engine\Models\Records\FiscalIdentifier;
use App\Billing\Verifactu\Engine\Models\Records\InvoiceIdentifier;
use App\Billing\Verifactu\Engine\Models\Records\InvoiceType;
use App\Billing\Verifactu\Engine\Models\Records\OperationType;
use App\Billing\Verifactu\Engine\Models\Records\RegimeType;
use App\Billing\Verifactu\Engine\Models\Records\Record;
use App\Billing\Verifactu\Engine\Models\Records\RegistrationRecord;
use App\Billing\Verifactu\Engine\Models\Records\TaxType;
use App\Billing\Verifactu\Engine\Services\AeatClient;
use App\Billing\Verifactu\Engine\Services\QrGenerator;
use App\Billing\Verifactu\Support\UXML;
use App\Queue\JobDispatcher;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__) . '/DocumentContext.php';
require_once __DIR__ . '/FiscalIdentityValidator.php';
require_once dirname(__DIR__, 3) . '/helpers.php';

class VerifactuService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return array<string,mixed>
     */
    public function getConfig(): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
            $stmt->execute([':key' => 'verifactu_config_v1']);
            $raw = $stmt->fetchColumn();
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $this->normalizeAndDecryptConfig($decoded);
                }
            }
        } catch (Throwable $e) {
        }

        return $this->defaultConfig();
    }

    /** @return array{ready:bool,checks:list<array{label:string,ok:bool,detail:string}>,errors:list<string>} */
    public function productionPreflight(?array $candidate = null): array
    {
        $config = $candidate ?? $this->getConfig();
        $checks = [];
        $add = static function (string $label, bool $ok, string $detail) use (&$checks): void {
            $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
        };
        try {
            FiscalIdentityValidator::assertIssuerConfiguration($config);
            $add('Obligado tributario', true, 'Identidad fiscal y domicilio completos.');
        } catch (Throwable $e) {
            $add('Obligado tributario', false, $e->getMessage());
        }
        $vendorNif = (string) ($config['software_vendor_nif'] ?? '');
        $vendorValid = FiscalIdentityValidator::isValidSpanishIdentifier($vendorNif);
        $add(
            'Productor del software',
            $vendorValid,
            $vendorValid
                ? 'NIF del productor del SIF validado.'
                : 'La plataforma debe configurar VERIFACTU_SOFTWARE_VENDOR_NIF con el NIF válido del productor del SIF.'
        );
        $certificate = $this->validateCertificate($config);
        $certificateDetail = (string) ($certificate['errors'][0] ?? 'Certificado P12/PFX validado con clave privada.');
        $add('Certificado', (bool) $certificate['valid'], $certificateDetail);
        $activation = trim((string) ($config['fiscal_activation_date'] ?? ''));
        $activationValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $activation) === 1 && $activation <= date('Y-m-d');
        $add('Fecha de activación', $activationValid, $activationValid ? 'Activación fiscal registrada.' : 'Indica una fecha válida, no futura, para activar producción.');
        $runtimeProduction = FiscalLifecycleService::runtimeMode() === 'production';
        $add('Entorno del servidor', $runtimeProduction, $runtimeProduction ? 'APP_ENV=production.' : 'La remisión real exige APP_ENV=production.');
        $defaults = \BillingDocumentContext::defaultDocumentTypeDefaults();
        try {
            $stmt = $this->pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'billing_document_type_defaults' LIMIT 1");
            $stmt->execute();
            $stored = (string) ($stmt->fetchColumn() ?: '');
            if ($stored !== '') {
                $defaults = \BillingDocumentContext::normalizeDocumentTypeDefaults($stored);
            }
        } catch (Throwable) {
        }
        $invoiceSeries = trim((string) (($defaults['FACTURA'] ?? [])['series_code'] ?? ''));
        $rectificationSeries = trim((string) (($defaults['RECTIFICATIVA'] ?? [])['series_code'] ?? ''));
        $seriesOk = $invoiceSeries !== '' && $rectificationSeries !== '' && strtoupper($invoiceSeries) !== strtoupper($rectificationSeries);
        $add('Series fiscales', $seriesOk, $seriesOk ? 'Factura ' . strtoupper($invoiceSeries) . ' y rectificativa ' . strtoupper($rectificationSeries) . '.' : 'Define series distintas para factura y rectificativa.');
        $errors = array_values(array_map(static fn (array $check): string => $check['detail'], array_filter($checks, static fn (array $check): bool => !$check['ok'])));
        return ['ready' => $errors === [], 'checks' => $checks, 'errors' => $errors];
    }

    /**
     * Comprueba un PKCS#12 antes de persistirlo o usarlo para remisión AEAT.
     * Nunca devuelve ni registra la contraseña ni la clave privada.
     *
     * @param array<string,mixed>|null $candidate
     * @return array{valid:bool,checks:list<array{label:string,ok:bool,detail:string}>,errors:list<string>,subject:string,expires_at:?string}
     */
    public function validateCertificate(?array $candidate = null): array
    {
        $config = $candidate ?? $this->getConfig();
        $checks = [];
        $add = static function (string $label, bool $ok, string $detail) use (&$checks): void {
            $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
        };
        $path = trim((string) ($config['certificate_path'] ?? ''));
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            $add('Archivo', false, 'Indica una ruta P12/PFX legible por PHP.');
            return $this->certificateValidationResult($checks);
        }
        if (!function_exists('openssl_pkcs12_read') || !function_exists('openssl_x509_parse')) {
            $add('OpenSSL', false, 'El servidor PHP no tiene disponible la extensión OpenSSL.');
            return $this->certificateValidationResult($checks);
        }
        $contents = @file_get_contents($path);
        if (!is_string($contents) || $contents === '') {
            $add('Archivo', false, 'No se pudo leer el certificado desde la ruta indicada.');
            return $this->certificateValidationResult($checks);
        }
        $add('Archivo', true, 'Contenedor P12/PFX accesible.');
        $bundle = [];
        $password = (string) ($config['certificate_password'] ?? '');
        $this->drainOpenSslErrors();
        if (!@openssl_pkcs12_read($contents, $bundle, $password)) {
            $this->drainOpenSslErrors();
            $add('Contraseña y contenido', false, 'No se pudo abrir el P12/PFX: revisa la contraseña y el fichero.');
            return $this->certificateValidationResult($checks);
        }
        $add('Contraseña y contenido', true, 'El certificado se ha abierto correctamente.');
        $privateKey = $bundle['pkey'] ?? null;
        $keyResource = is_string($privateKey) && $privateKey !== '' ? @openssl_pkey_get_private($privateKey) : false;
        if ($keyResource === false) {
            $add('Clave privada', false, 'El contenedor no incluye una clave privada utilizable.');
            return $this->certificateValidationResult($checks);
        }
        if (is_object($keyResource) || is_resource($keyResource)) {
            @openssl_pkey_free($keyResource);
        }
        $add('Clave privada', true, 'Clave privada disponible para firma.');
        $certificatePem = $bundle['cert'] ?? '';
        $certificateResource = is_string($certificatePem) && $certificatePem !== '' ? @openssl_x509_read($certificatePem) : false;
        $parsed = $certificateResource !== false ? @openssl_x509_parse($certificateResource) : false;
        if ($certificateResource !== false && (is_object($certificateResource) || is_resource($certificateResource))) {
            @openssl_x509_free($certificateResource);
        }
        if (!is_array($parsed)) {
            $add('Identidad', false, 'No se pudo leer la información pública del certificado.');
            return $this->certificateValidationResult($checks);
        }
        $expiresAt = isset($parsed['validTo_time_t']) ? (int) $parsed['validTo_time_t'] : 0;
        $notBefore = isset($parsed['validFrom_time_t']) ? (int) $parsed['validFrom_time_t'] : 0;
        $now = time();
        if ($notBefore > $now) {
            $add('Vigencia', false, 'El certificado todavía no está vigente.');
        } elseif ($expiresAt <= $now) {
            $add('Vigencia', false, 'El certificado está caducado.');
        } else {
            $add('Vigencia', true, 'Válido hasta ' . date('d/m/Y', $expiresAt) . '.');
        }
        $subject = is_array($parsed['subject'] ?? null) ? $this->certificateSubjectLabel($parsed['subject']) : '';
        $add('Titular', $subject !== '', $subject !== '' ? $subject : 'El certificado no informa un titular reconocible.');
        return $this->certificateValidationResult($checks, $subject, $expiresAt > 0 ? date(DATE_ATOM, $expiresAt) : null);
    }

    /**
     * @param array<string,mixed> $config
     */
    public function saveConfig(array $config): bool
    {
        $normalized = $this->normalizeAndEncryptConfig($config);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }

        try {
            if ((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $sql = "INSERT INTO settings (`key`,`value`) VALUES (:key,:value) ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`";
            } else {
                $sql = "INSERT INTO settings (`key`,`value`) VALUES (:key,:value) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)";
            }
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                ':key' => 'verifactu_config_v1',
                ':value' => $json,
            ]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Valida la activación del motor sin confundir una simulación local con
     * una remisión fiscal. El NIF del productor es obligatorio cuando el
     * tenant va a comunicarse con AEAT, incluso en preproducción.
     *
     * @param array<string,mixed> $config
     */
    public function assertConfigurationCanBeEnabled(array $config): void
    {
        if (!((bool) ($config['enabled'] ?? false))) {
            return;
        }

        FiscalIdentityValidator::assertIssuerConfiguration($config);
        $requiresProducerIdentity = (string) ($config['environment'] ?? 'test') === 'production'
            || (bool) ($config['test_delivery_enabled'] ?? false);
        if ($requiresProducerIdentity
            && !FiscalIdentityValidator::isValidSpanishIdentifier((string) ($config['software_vendor_nif'] ?? ''))
        ) {
            throw new RuntimeException('La plataforma debe configurar un NIF válido del productor del software antes de habilitar la remisión a AEAT.');
        }
    }

    /**
     * @param array<string,mixed> $invoice
     * @return array{ok:bool,invoice_id?:int,error?:string,record_xml?:string,record_hash?:string,qr_url?:string}
     */
    public function createInvoice(array $invoice, ?int $createdByUserId = null): array
    {
        try {
            $record = $this->buildRegistrationRecord($invoice);
            $recordXml = $this->renderRecordXml($record);
            $qrUrl = $this->buildQrUrl($record);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        $sourceModule = trim((string) ($invoice['source_module'] ?? 'crm_core'));
        $sourceRef = trim((string) ($invoice['source_ref'] ?? ''));
        $seriesCode = trim((string) ($invoice['series_code'] ?? 'A'));
        $invoiceNumber = trim((string) ($invoice['invoice_number'] ?? ''));
        $currency = strtoupper(trim((string) ($invoice['currency'] ?? 'EUR')));
        $status = trim((string) ($invoice['status'] ?? 'draft'));
        $customerName = trim((string) ($invoice['customer_name'] ?? ''));
        $customerTaxId = trim((string) ($invoice['customer_tax_id'] ?? ''));
        $description = trim((string) ($invoice['description'] ?? ''));
        $issueDate = $this->normalizeDate((string) ($invoice['issue_date'] ?? 'now'))->format('Y-m-d');
        $operationDate = $this->normalizeDate((string) ($invoice['operation_date'] ?? $issueDate))->format('Y-m-d');
        $subtotalAmount = $this->normalizeMoney((string) ($invoice['subtotal_amount'] ?? '0.00'));
        $taxAmount = $this->normalizeMoney((string) ($invoice['tax_amount'] ?? '0.00'));
        $totalAmount = $this->normalizeMoney((string) ($invoice['total_amount'] ?? '0.00'));
        $payloadJson = json_encode($invoice, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payloadJson === false) {
            $payloadJson = '{}';
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO billing_invoices (
                    source_module, source_ref, series_code, invoice_number, issue_date, operation_date, currency, status,
                    customer_name, customer_tax_id, description, subtotal_amount, tax_amount, total_amount, payload_json,
                    verifactu_hash, verifactu_qr_url, verifactu_record_xml, created_by_user_id
                ) VALUES (
                    :source_module, :source_ref, :series_code, :invoice_number, :issue_date, :operation_date, :currency, :status,
                    :customer_name, :customer_tax_id, :description, :subtotal_amount, :tax_amount, :total_amount, :payload_json,
                    :verifactu_hash, :verifactu_qr_url, :verifactu_record_xml, :created_by_user_id
                )
            ");
            $stmt->execute([
                ':source_module' => $sourceModule,
                ':source_ref' => $sourceRef !== '' ? $sourceRef : null,
                ':series_code' => $seriesCode,
                ':invoice_number' => $invoiceNumber,
                ':issue_date' => $issueDate,
                ':operation_date' => $operationDate,
                ':currency' => $currency,
                ':status' => $status,
                ':customer_name' => $customerName,
                ':customer_tax_id' => $customerTaxId !== '' ? $customerTaxId : null,
                ':description' => $description,
                ':subtotal_amount' => $subtotalAmount,
                ':tax_amount' => $taxAmount,
                ':total_amount' => $totalAmount,
                ':payload_json' => $payloadJson,
                ':verifactu_hash' => $record->hash,
                ':verifactu_qr_url' => $qrUrl,
                ':verifactu_record_xml' => $recordXml,
                ':created_by_user_id' => $createdByUserId,
            ]);
            $invoiceId = (int) $this->pdo->lastInsertId();
            if ($invoiceId <= 0) {
                throw new RuntimeException('No se pudo persistir la factura fiscal.');
            }

            $this->storeBreakdown($invoiceId, $invoice);

            return [
                'ok' => true,
                'invoice_id' => $invoiceId,
                'record_xml' => $recordXml,
                'record_hash' => $record->hash,
                'qr_url' => $qrUrl,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'No se pudo guardar la factura fiscal.'];
        }
    }

    /**
     * Creates an editable draft without producing fiscal evidence. Drafts
     * share the same persistence and breakdown rules as issued invoices, but
     * do not require the issuer/customer fiscal identity needed at issuance.
     *
     * @param array<string,mixed> $invoice
     * @return array{ok:bool,data?:array<string,mixed>,error?:string,validation?:bool}
     */
    public function createDraft(array $invoice, ?int $createdByUserId = null): array
    {
        try {
            $clientId = (int) ($invoice['client_id'] ?? 0);
            $customerName = trim((string) ($invoice['customer_name'] ?? ''));
            $customerTaxId = trim((string) ($invoice['customer_tax_id'] ?? ''));
            [$customerName, $customerTaxId] = $this->resolveClientSnapshot($clientId, $customerName, $customerTaxId);
            $description = trim((string) ($invoice['description'] ?? ''));
            $currency = strtoupper(trim((string) ($invoice['currency'] ?? 'EUR'))) ?: 'EUR';
            $taxRate = round((float) ($invoice['tax_rate'] ?? 21), 2);
            $issueDate = $this->normalizeDate((string) ($invoice['issue_date'] ?? 'now'))->format('Y-m-d');
            $customerCountry = trim((string) ($invoice['customer_country'] ?? 'España')) ?: 'España';

            if ($customerName === '' || mb_strlen($customerName) > 120) {
                throw new RuntimeException('Indica un cliente válido de hasta 120 caracteres.');
            }
            if ($description === '' || mb_strlen($description) > 500) {
                throw new RuntimeException('Indica un concepto de entre 1 y 500 caracteres.');
            }
            if ($currency !== 'EUR') {
                throw new RuntimeException('Los borradores móviles solo admiten EUR.');
            }
            if ($taxRate < 0 || $taxRate > 100) {
                throw new RuntimeException('El IVA debe estar entre 0 y 100 %.');
            }

            $rawLines = is_array($invoice['lines'] ?? null) ? $invoice['lines'] : [];
            if ($rawLines === []) {
                $rawLines = [[
                    'description' => $description,
                    'quantity' => 1,
                    'unit_price' => $invoice['subtotal_amount'] ?? 0,
                ]];
            }

            $lines = [];
            $subtotal = 0.0;
            foreach ($rawLines as $rawLine) {
                if (!is_array($rawLine)) {
                    throw new RuntimeException('Cada línea de factura debe ser un objeto válido.');
                }
                $lineDescription = trim((string) ($rawLine['description'] ?? ''));
                $quantity = round((float) ($rawLine['quantity'] ?? 0), 4);
                $unitPrice = round((float) ($rawLine['unit_price'] ?? 0), 2);
                if ($lineDescription === '' || mb_strlen($lineDescription) > 500 || $quantity <= 0 || $unitPrice < 0) {
                    throw new RuntimeException('Cada línea necesita descripción, cantidad positiva e importe válido.');
                }
                $lineTotal = round($quantity * $unitPrice, 2);
                $subtotal += $lineTotal;
                $lines[] = [
                    'description' => $lineDescription,
                    'quantity' => $quantity,
                    'unit_price' => number_format($unitPrice, 2, '.', ''),
                    'line_total' => number_format($lineTotal, 2, '.', ''),
                ];
            }
            $subtotal = round($subtotal, 2);
            if ($subtotal <= 0) {
                throw new RuntimeException('La factura necesita al menos una línea con importe positivo.');
            }
            $taxAmount = round($subtotal * ($taxRate / 100), 2);
            $total = round($subtotal + $taxAmount, 2);
            $breakdown = [[
                'tax_type' => 'IVA',
                'operation_type' => 'S1',
                'tax_rate' => $taxRate,
                'base_amount' => number_format($subtotal, 2, '.', ''),
                'tax_amount' => number_format($taxAmount, 2, '.', ''),
                'surcharge_amount' => null,
            ]];
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'validation' => true];
        }

        $payload = [
            'doc_type' => 'FACTURA',
            'status' => 'draft',
            'source_module' => (string) ($invoice['source_module'] ?? 'mobile_app'),
            'client_id' => $clientId > 0 ? $clientId : null,
            'customer_name' => $customerName,
            'customer_tax_id' => $customerTaxId,
            'customer_country' => $customerCountry,
            'description' => $description,
            'issue_date' => $issueDate,
            'currency' => $currency,
            'tax_rate' => $taxRate,
            'subtotal_amount' => number_format($subtotal, 2, '.', ''),
            'tax_amount' => number_format($taxAmount, 2, '.', ''),
            'total_amount' => number_format($total, 2, '.', ''),
            'lines' => $lines,
            'breakdown' => $breakdown,
        ];
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payloadJson === false) {
            return ['ok' => false, 'error' => 'No se pudo serializar el borrador.'];
        }

        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) {
                $this->pdo->beginTransaction();
            }
            $series = 'BO-FRA';
            $number = $this->nextDraftNumber($series);
            $stmt = $this->pdo->prepare('
                INSERT INTO billing_invoices (
                    source_module, source_ref, client_id, series_code, invoice_number, issue_date, operation_date, currency, status,
                    customer_name, customer_tax_id, description, subtotal_amount, tax_amount, total_amount,
                    payload_json, verifactu_status, created_by_user_id, created_at
                ) VALUES (
                    :source_module, :source_ref, :client_id, :series_code, :invoice_number, :issue_date, :operation_date, :currency, \'draft\',
                    :customer_name, :customer_tax_id, :description, :subtotal_amount, :tax_amount, :total_amount,
                    :payload_json, \'draft\', :created_by_user_id, CURRENT_TIMESTAMP
                )
            ');
            $stmt->execute([
                ':source_module' => (string) ($invoice['source_module'] ?? 'mobile_app'),
                ':source_ref' => $invoice['source_ref'] ?? null,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':series_code' => $series,
                ':invoice_number' => $number,
                ':issue_date' => $issueDate,
                ':operation_date' => $issueDate,
                ':currency' => $currency,
                ':customer_name' => $customerName,
                ':customer_tax_id' => $customerTaxId !== '' ? $customerTaxId : null,
                ':description' => $description,
                ':subtotal_amount' => number_format($subtotal, 2, '.', ''),
                ':tax_amount' => number_format($taxAmount, 2, '.', ''),
                ':total_amount' => number_format($total, 2, '.', ''),
                ':payload_json' => $payloadJson,
                ':created_by_user_id' => $createdByUserId,
            ]);
            $invoiceId = (int) $this->pdo->lastInsertId();
            if ($invoiceId <= 0) {
                throw new RuntimeException('No se pudo persistir el borrador.');
            }
            $this->storeBreakdown($invoiceId, $payload);
            if ($ownsTransaction) {
                $this->pdo->commit();
            }

            return [
                'ok' => true,
                'data' => [
                    'id' => $invoiceId,
                    'series_code' => $series,
                    'invoice_number' => $number,
                    'status' => 'draft',
                    'client_id' => $clientId > 0 ? $clientId : null,
                    'customer_name' => $customerName,
                    'customer_tax_id' => $customerTaxId,
                    'customer_country' => $customerCountry,
                    'description' => $description,
                    'subtotal_amount' => number_format($subtotal, 2, '.', ''),
                    'tax_amount' => number_format($taxAmount, 2, '.', ''),
                    'total_amount' => number_format($total, 2, '.', ''),
                    'currency' => $currency,
                    'issue_date' => $issueDate,
                    'lines' => $lines,
                    'breakdown' => $breakdown,
                ],
            ];
        } catch (Throwable) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'No se pudo guardar el borrador de factura.'];
        }
    }

    /**
     * Opens a linked R4 rectification draft by differences. It never changes
     * the original invoice: the proposed amounts are the inverse of it and
     * can only be edited while the new document remains a draft.
     *
     * @return array{ok:bool,invoice_id?:int,error?:string}
     */
    public function createRectificationDraft(int $originalInvoiceId, ?int $createdByUserId = null): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) {
                $this->pdo->beginTransaction();
            }
            $original = $this->getInvoiceRowForUpdate($originalInvoiceId);
            if ($original === null || strtolower((string) ($original['status'] ?? 'draft')) === 'draft') {
                throw new RuntimeException('Solo se puede rectificar una factura ya emitida.');
            }

            $sourcePayload = $this->buildPayloadFromStoredInvoice($original);
            $lines = is_array($sourcePayload['lines'] ?? null) ? $sourcePayload['lines'] : [];
            foreach ($lines as &$line) {
                if (!is_array($line)) {
                    continue;
                }
                $line['unit_price'] = number_format(-abs((float) ($line['unit_price'] ?? 0)), 2, '.', '');
                $line['line_total'] = number_format(-abs((float) ($line['line_total'] ?? 0)), 2, '.', '');
            }
            unset($line);
            if ($lines === []) {
                throw new RuntimeException('La factura original no contiene líneas aptas para crear una rectificativa.');
            }

            $draftNumber = $this->nextDraftNumber('BO-REC');
            $originalNumber = trim((string) ($original['series_code'] ?? 'FRA')) . '-' . trim((string) ($original['invoice_number'] ?? ''));
            $payload = array_merge($sourcePayload, [
                'doc_type' => 'RECTIFICATIVA',
                'rectification_invoice_type' => 'R4',
                'rectification_mode' => 'I',
                'corrects_invoice_id' => (int) $original['id'],
                'corrected_invoice' => [
                    'issuer_nif' => trim((string) ($this->getConfig()['taxpayer_nif'] ?? '')),
                    'invoice_number' => $originalNumber,
                    'issue_date' => (string) ($original['issue_date'] ?? ''),
                ],
                'official_series_code' => 'REC',
                'official_start_number' => '0001',
                'lines' => $lines,
            ]);
            $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payloadJson === false) {
                throw new RuntimeException('No se pudo preparar el borrador rectificativo.');
            }

            $subtotal = -abs((float) ($original['subtotal_amount'] ?? 0));
            $tax = -abs((float) ($original['tax_amount'] ?? 0));
            $total = -abs((float) ($original['total_amount'] ?? 0));
            $insert = $this->pdo->prepare('
                INSERT INTO billing_invoices (
                    source_module, source_ref, client_id, series_code, invoice_number, issue_date, operation_date, currency, status,
                    customer_name, customer_tax_id, description, subtotal_amount, tax_amount, total_amount, payload_json,
                    corrects_invoice_id, verifactu_status, created_by_user_id
                ) VALUES (
                    :source_module, :source_ref, :client_id, :series_code, :invoice_number, :issue_date, :operation_date, :currency, \'draft\',
                    :customer_name, :customer_tax_id, :description, :subtotal_amount, :tax_amount, :total_amount, :payload_json,
                    :corrects_invoice_id, \'draft\', :created_by_user_id
                )
            ');
            $insert->execute([
                ':source_module' => (string) ($original['source_module'] ?? 'crm_core'),
                ':source_ref' => 'rectification:' . (int) $original['id'],
                ':client_id' => ((int) ($original['client_id'] ?? 0)) > 0 ? (int) $original['client_id'] : null,
                ':series_code' => 'BO-REC',
                ':invoice_number' => $draftNumber,
                ':issue_date' => date('Y-m-d'),
                ':operation_date' => (string) ($original['operation_date'] ?? date('Y-m-d')),
                ':currency' => (string) ($original['currency'] ?? 'EUR'),
                ':customer_name' => (string) ($original['customer_name'] ?? ''),
                ':customer_tax_id' => (string) ($original['customer_tax_id'] ?? ''),
                ':description' => 'Rectificación por diferencias de ' . $originalNumber,
                ':subtotal_amount' => number_format($subtotal, 2, '.', ''),
                ':tax_amount' => number_format($tax, 2, '.', ''),
                ':total_amount' => number_format($total, 2, '.', ''),
                ':payload_json' => $payloadJson,
                ':corrects_invoice_id' => (int) $original['id'],
                ':created_by_user_id' => $createdByUserId,
            ]);
            $draftId = (int) $this->pdo->lastInsertId();
            if ($draftId <= 0) {
                throw new RuntimeException('No se pudo crear el borrador rectificativo.');
            }
            $this->storeBreakdown($draftId, [
                'breakdown' => array_map(static fn (array $detail): array => [
                    ...$detail,
                    'base_amount' => number_format(-abs((float) ($detail['base_amount'] ?? 0)), 2, '.', ''),
                    'tax_amount' => number_format(-abs((float) ($detail['tax_amount'] ?? 0)), 2, '.', ''),
                ], (array) ($sourcePayload['breakdown'] ?? [])),
            ]);
            if ($ownsTransaction) {
                $this->pdo->commit();
            }
            return ['ok' => true, 'invoice_id' => $draftId];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Updates a draft while preserving the fiscal boundary: issued, test and
     * already submitted documents can never pass through this method.
     * Rectification drafts may contain positive or negative differences;
     * ordinary drafts must remain positive.
     *
     * @param array<string,mixed> $changes
     * @return array{ok:bool,data?:array<string,mixed>,error?:string,validation?:bool}
     */
    public function updateDraft(int $invoiceId, array $changes): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) {
                $this->pdo->beginTransaction();
            }
            $invoice = $this->getInvoiceRowForUpdate($invoiceId);
            if ($invoice === null) {
                throw new RuntimeException('Borrador fiscal no encontrado.');
            }
            if (strtolower((string) ($invoice['status'] ?? 'draft')) !== 'draft') {
                throw new RuntimeException('Solo se pueden editar documentos en estado borrador.');
            }

            $payload = json_decode((string) ($invoice['payload_json'] ?? '{}'), true);
            $payload = is_array($payload) ? $payload : [];
            $documentType = strtoupper(trim((string) ($payload['doc_type'] ?? 'FACTURA')));
            $isRectification = $documentType === 'RECTIFICATIVA';
            $clientId = array_key_exists('client_id', $changes)
                ? (int) $changes['client_id']
                : (int) ($invoice['client_id'] ?? $payload['client_id'] ?? 0);
            $customerName = trim((string) ($changes['customer_name'] ?? $invoice['customer_name'] ?? ''));
            $customerTaxId = trim((string) ($changes['customer_tax_id'] ?? $invoice['customer_tax_id'] ?? ''));
            [$customerName, $customerTaxId] = $this->resolveClientSnapshot($clientId, $customerName, $customerTaxId);
            $description = trim((string) ($changes['description'] ?? $invoice['description'] ?? ''));
            $currency = strtoupper(trim((string) ($changes['currency'] ?? $invoice['currency'] ?? 'EUR'))) ?: 'EUR';
            $issueDate = $this->normalizeDate((string) ($changes['issue_date'] ?? $invoice['issue_date'] ?? 'now'))->format('Y-m-d');
            $operationDate = $this->normalizeDate((string) ($changes['operation_date'] ?? $invoice['operation_date'] ?? $issueDate))->format('Y-m-d');
            $taxRate = round((float) str_replace(',', '.', (string) ($changes['tax_rate'] ?? $payload['tax_rate'] ?? 21)), 2);

            if ($customerName === '' || mb_strlen($customerName) > 120) {
                throw new RuntimeException('Indica un cliente válido de hasta 120 caracteres.');
            }
            if ($description === '' || mb_strlen($description) > 500) {
                throw new RuntimeException('Indica un concepto de entre 1 y 500 caracteres.');
            }
            if ($currency !== 'EUR') {
                throw new RuntimeException('Los documentos fiscales móviles solo admiten EUR.');
            }
            if ($taxRate < 0 || $taxRate > 100) {
                throw new RuntimeException('El IVA debe estar entre 0 y 100 %.');
            }

            $rawLines = array_key_exists('lines', $changes)
                ? $changes['lines']
                : ($payload['lines'] ?? []);
            if (!is_array($rawLines) || $rawLines === []) {
                throw new RuntimeException('El borrador necesita al menos una línea.');
            }

            $lines = [];
            $subtotal = 0.0;
            foreach ($rawLines as $rawLine) {
                if (!is_array($rawLine)) {
                    throw new RuntimeException('Cada línea de factura debe ser un objeto válido.');
                }
                $lineDescription = trim((string) ($rawLine['description'] ?? $rawLine['concept'] ?? ''));
                $quantity = round((float) str_replace(',', '.', (string) ($rawLine['quantity'] ?? $rawLine['qty'] ?? 0)), 4);
                $unitPrice = round((float) str_replace(',', '.', (string) ($rawLine['unit_price'] ?? 0)), 2);
                if ($lineDescription === '' || mb_strlen($lineDescription) > 500 || $quantity <= 0) {
                    throw new RuntimeException('Cada línea necesita descripción y cantidad positiva.');
                }
                if (!$isRectification && $unitPrice < 0) {
                    throw new RuntimeException('Una factura ordinaria no puede contener importes negativos.');
                }
                if ($isRectification && abs($unitPrice) < 0.0001) {
                    throw new RuntimeException('Una línea rectificativa debe tener una diferencia distinta de cero.');
                }
                $lineTotal = round($quantity * $unitPrice, 2);
                $subtotal += $lineTotal;
                $lines[] = [
                    'description' => $lineDescription,
                    'quantity' => $quantity,
                    'unit_price' => number_format($unitPrice, 2, '.', ''),
                    'line_total' => number_format($lineTotal, 2, '.', ''),
                ];
            }
            $subtotal = round($subtotal, 2);
            if ((!$isRectification && $subtotal <= 0) || ($isRectification && abs($subtotal) < 0.01)) {
                throw new RuntimeException($isRectification
                    ? 'La rectificativa necesita una diferencia total distinta de cero.'
                    : 'La factura necesita una base imponible positiva.');
            }
            $taxAmount = round($subtotal * ($taxRate / 100), 2);
            $total = round($subtotal + $taxAmount, 2);
            if ($isRectification && abs($total) < 0.01) {
                throw new RuntimeException('La rectificativa necesita un importe total distinto de cero.');
            }

            $reasonCode = trim((string) ($changes['rectification_reason_code'] ?? $payload['rectification_reason_code'] ?? ''));
            $reasonDescription = trim((string) ($changes['rectification_reason_desc'] ?? $payload['rectification_reason_desc'] ?? ''));
            if (!$isRectification && ($reasonCode !== '' || $reasonDescription !== '')) {
                throw new RuntimeException('El motivo fiscal solo aplica a rectificativas.');
            }
            if ($isRectification && $reasonCode !== '' && !in_array($reasonCode, ['R1', 'R2', 'R3', 'R4', 'R5'], true)) {
                throw new RuntimeException('El código de motivo debe ser R1, R2, R3, R4 o R5.');
            }
            if (mb_strlen($reasonDescription) > 500) {
                throw new RuntimeException('La descripción del motivo no puede superar 500 caracteres.');
            }

            $breakdown = [[
                'tax_type' => 'IVA',
                'operation_type' => 'S1',
                'tax_rate' => $taxRate,
                'base_amount' => number_format($subtotal, 2, '.', ''),
                'tax_amount' => number_format($taxAmount, 2, '.', ''),
                'surcharge_amount' => null,
            ]];
            $payload = array_merge($payload, [
                'doc_type' => $documentType,
                'status' => 'draft',
                'client_id' => $clientId > 0 ? $clientId : null,
                'customer_name' => $customerName,
                'customer_tax_id' => $customerTaxId,
                'description' => $description,
                'issue_date' => $issueDate,
                'operation_date' => $operationDate,
                'currency' => $currency,
                'tax_rate' => $taxRate,
                'subtotal_amount' => number_format($subtotal, 2, '.', ''),
                'tax_amount' => number_format($taxAmount, 2, '.', ''),
                'total_amount' => number_format($total, 2, '.', ''),
                'lines' => $lines,
                'breakdown' => $breakdown,
            ]);
            if ($isRectification) {
                $payload['rectification_reason_code'] = $reasonCode;
                $payload['rectification_reason_desc'] = $reasonDescription;
            }
            $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payloadJson === false) {
                throw new RuntimeException('No se pudo serializar el borrador actualizado.');
            }

            $update = $this->pdo->prepare('
                UPDATE billing_invoices
                SET issue_date = :issue_date,
                    operation_date = :operation_date,
                    currency = :currency,
                    client_id = :client_id,
                    customer_name = :customer_name,
                    customer_tax_id = :customer_tax_id,
                    description = :description,
                    subtotal_amount = :subtotal_amount,
                    tax_amount = :tax_amount,
                    total_amount = :total_amount,
                    payload_json = :payload_json,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND status = \'draft\'
            ');
            $update->execute([
                ':issue_date' => $issueDate,
                ':operation_date' => $operationDate,
                ':currency' => $currency,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':customer_name' => $customerName,
                ':customer_tax_id' => $customerTaxId !== '' ? $customerTaxId : null,
                ':description' => $description,
                ':subtotal_amount' => number_format($subtotal, 2, '.', ''),
                ':tax_amount' => number_format($taxAmount, 2, '.', ''),
                ':total_amount' => number_format($total, 2, '.', ''),
                ':payload_json' => $payloadJson,
                ':id' => $invoiceId,
            ]);
            $this->pdo->prepare('DELETE FROM billing_invoice_breakdowns WHERE invoice_id = :invoice_id')->execute([':invoice_id' => $invoiceId]);
            $this->storeBreakdown($invoiceId, ['breakdown' => $breakdown]);
            if ($ownsTransaction) {
                $this->pdo->commit();
            }

            return [
                'ok' => true,
                'data' => [
                    'id' => $invoiceId,
                    'series_code' => (string) ($invoice['series_code'] ?? 'BO-FRA'),
                    'invoice_number' => (string) ($invoice['invoice_number'] ?? ''),
                    'status' => 'draft',
                    'document_type' => $documentType,
                    'client_id' => $clientId > 0 ? $clientId : null,
                    'corrects_invoice_id' => (int) ($invoice['corrects_invoice_id'] ?? 0),
                    'customer_name' => $customerName,
                    'customer_tax_id' => $customerTaxId,
                    'description' => $description,
                    'subtotal_amount' => number_format($subtotal, 2, '.', ''),
                    'tax_amount' => number_format($taxAmount, 2, '.', ''),
                    'total_amount' => number_format($total, 2, '.', ''),
                    'currency' => $currency,
                    'issue_date' => $issueDate,
                    'lines' => $lines,
                    'breakdown' => $breakdown,
                    'rectification_reason_code' => $reasonCode,
                    'rectification_reason_desc' => $reasonDescription,
                ],
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage(), 'validation' => true];
        }
    }

    /**
     * @return array{ok:bool,submission_id?:int,response_status?:string,error?:string,response_csv?:string,already_submitted?:bool}
     */
    public function submitInvoice(int $invoiceId): array
    {
        $invoice = $this->getInvoiceRow($invoiceId);
        if ($invoice === null) {
            return ['ok' => false, 'error' => 'Factura fiscal no encontrada.'];
        }
        if (in_array(strtolower(trim((string) ($invoice['verifactu_status'] ?? ''))), ['accepted', 'accepted_with_warnings'], true)) {
            return ['ok' => true, 'already_submitted' => true, 'response_status' => (string) $invoice['verifactu_status']];
        }

        $config = $this->getConfig();
        if (!((bool) ($config['enabled'] ?? false))) {
            return ['ok' => false, 'error' => 'VERI*FACTU está desactivado.'];
        }

        try {
            $claim = $this->pdo->prepare("\n                UPDATE billing_invoices\n                SET verifactu_status = 'sending',\n                    verifactu_last_attempt_at = CURRENT_TIMESTAMP,\n                    verifactu_attempt_count = COALESCE(verifactu_attempt_count, 0) + 1,\n                    updated_at = CURRENT_TIMESTAMP\n                WHERE id = :id\n                  AND status = 'issued'\n                  AND verifactu_status IN ('ready', 'queued', 'retryable_error', 'failed')\n            ");
            $claim->execute([':id' => $invoiceId]);
            if ($claim->rowCount() !== 1) {
                throw new RuntimeException('La factura fiscal no está disponible para envío o ya está siendo procesada.');
            }
            $recordXml = (string) ($invoice['verifactu_record_xml'] ?? '');
            if ($recordXml === '') {
                throw new RuntimeException('La factura no tiene XML VERI*FACTU preparado.');
            }
            $recordNode = UXML::fromString($recordXml);
            $recordElement = $recordNode->get('sum1:RegistroAlta');
            if ($recordElement === null) {
                throw new RuntimeException('No se encontró el nodo RegistroAlta en el XML almacenado.');
            }
            $record = Record::fromXml($recordElement);
            if (!$record instanceof RegistrationRecord) {
                throw new RuntimeException('El XML almacenado no es un registro de alta válido.');
            }

            $system = $this->buildComputerSystem($config);
            [$taxpayerName, $taxpayerNif] = $this->resolveIssuerIdentity([]);
            $taxpayer = new FiscalIdentifier($taxpayerName, $taxpayerNif);

            $client = new AeatClient($system, $taxpayer);
            $certificatePath = trim((string) ($config['certificate_path'] ?? ''));
            if ($certificatePath !== '') {
                $client->setCertificate(
                    $certificatePath,
                    trim((string) ($config['certificate_password'] ?? '')) !== ''
                        ? (string) $config['certificate_password']
                        : null
                );
            }
            $client->setProduction(((string) ($config['environment'] ?? 'test')) === 'production');

            $response = $client->send([$record])->wait();
            $responseStatus = isset($response->status) ? $response->status->value : 'unknown';
            $responseCsv = $response->csv ?? '';
            $responseJson = json_encode($this->responseToArray($response), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($responseJson === false) {
                $responseJson = '{}';
            }

            $stmt = $this->pdo->prepare("
                INSERT INTO billing_verifactu_submissions (
                    invoice_id, record_type, request_xml, response_status, response_csv, response_payload_json, submitted_at
                ) VALUES (
                    :invoice_id, 'registration', :request_xml, :response_status, :response_csv, :response_payload_json, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':invoice_id' => $invoiceId,
                ':request_xml' => $recordXml,
                ':response_status' => $responseStatus,
                ':response_csv' => $responseCsv !== '' ? $responseCsv : null,
                ':response_payload_json' => $responseJson,
            ]);
            $submissionId = (int) $this->pdo->lastInsertId();

            $fiscalState = match ($responseStatus) {
                'Correcto' => 'accepted',
                'ParcialmenteCorrecto' => 'accepted_with_warnings',
                'Incorrecto' => 'rejected',
                default => 'retryable_error',
            };
            $update = $this->pdo->prepare("
                UPDATE billing_invoices
                SET verifactu_status = :verifactu_status,
                    verifactu_last_error = :verifactu_last_error,
                    verifactu_response_csv = :verifactu_response_csv,
                    submitted_to_aeat_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $update->execute([
                ':verifactu_status' => $fiscalState,
                ':verifactu_last_error' => $this->extractSubmissionError($response),
                ':verifactu_response_csv' => $responseCsv !== '' ? $responseCsv : null,
                ':id' => $invoiceId,
            ]);

            return [
                'ok' => true,
                'submission_id' => $submissionId,
                'response_status' => $responseStatus,
                'response_csv' => $responseCsv,
            ];
        } catch (Throwable $e) {
            $this->markSubmissionError($invoiceId, $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Queue an issued registration record. The worker, not the HTTP request,
     * owns AEAT delivery and retries.
     *
     * @return array{ok:bool,queued?:bool,already_queued?:bool,error?:string,job_id?:int}
     */
    public function queueInvoiceSubmission(int $invoiceId): array
    {
        $invoice = $this->getInvoiceRow($invoiceId);
        if ($invoice === null || strtolower((string) ($invoice['status'] ?? 'draft')) !== 'issued') {
            return ['ok' => false, 'error' => 'Solo se pueden encolar facturas emitidas.'];
        }
        if (trim((string) ($invoice['verifactu_record_xml'] ?? '')) === '') {
            return ['ok' => false, 'error' => 'La factura no tiene un registro VERI*FACTU preparado.'];
        }
        if (($error = $this->submissionConfigError()) !== null) {
            return ['ok' => false, 'error' => $error];
        }

        $status = strtolower(trim((string) ($invoice['verifactu_status'] ?? 'ready')));
        if (in_array($status, ['queued', 'sending', 'accepted', 'accepted_with_warnings'], true)) {
            return ['ok' => true, 'already_queued' => true];
        }

        try {
            $update = $this->pdo->prepare("\n                UPDATE billing_invoices\n                SET verifactu_status = 'queued',\n                    verifactu_queued_at = CURRENT_TIMESTAMP,\n                    verifactu_last_error = NULL,\n                    updated_at = CURRENT_TIMESTAMP\n                WHERE id = :id\n                  AND verifactu_status IN ('ready', 'retryable_error', 'failed')\n            ");
            $update->execute([':id' => $invoiceId]);
            if ($update->rowCount() !== 1) {
                return ['ok' => true, 'already_queued' => true];
            }
            $jobId = (new JobDispatcher($this->pdo))->dispatch(
                \App\Billing\Verifactu\Jobs\SubmitInvoiceJob::class,
                ['invoice_id' => $invoiceId],
                0,
                'fiscal',
                5
            );
            return ['ok' => true, 'queued' => true, 'job_id' => $jobId];
        } catch (Throwable $e) {
            $this->markSubmissionError($invoiceId, $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo encolar el envío fiscal: ' . $e->getMessage()];
        }
    }

    /** @return array{ok:bool,submission_id?:int,response_status?:string,error?:string,already_submitted?:bool} */
    public function submitCancellation(int $cancellationId): array
    {
        $row = $this->getCancellationRow($cancellationId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Registro de anulación no encontrado.'];
        }
        if (in_array(strtolower((string) ($row['status'] ?? '')), ['accepted', 'accepted_with_warnings'], true)) {
            return ['ok' => true, 'already_submitted' => true, 'response_status' => (string) $row['status']];
        }
        if (($error = $this->submissionConfigError()) !== null) {
            return ['ok' => false, 'error' => $error];
        }
        try {
            $claim = $this->pdo->prepare("UPDATE billing_fiscal_cancellations SET status = 'sending', last_attempt_at = CURRENT_TIMESTAMP, attempt_count = attempt_count + 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND status IN ('ready', 'queued', 'retryable_error', 'failed')");
            $claim->execute([':id' => $cancellationId]);
            if ($claim->rowCount() !== 1) {
                throw new RuntimeException('La anulación no está disponible para envío o ya está siendo procesada.');
            }
            $node = UXML::fromString((string) $row['record_xml'])->get('sum1:RegistroAnulacion');
            if ($node === null) {
                throw new RuntimeException('No se encontró RegistroAnulacion en el XML almacenado.');
            }
            $record = Record::fromXml($node);
            if (!$record instanceof CancellationRecord) {
                throw new RuntimeException('El XML almacenado no es un registro de anulación válido.');
            }
            $config = $this->getConfig();
            [$taxpayerName, $taxpayerNif] = $this->resolveIssuerIdentity([]);
            $client = new AeatClient($this->buildComputerSystem($config), new FiscalIdentifier($taxpayerName, $taxpayerNif));
            $certificatePath = trim((string) ($config['certificate_path'] ?? ''));
            if ($certificatePath !== '') {
                $client->setCertificate($certificatePath, trim((string) ($config['certificate_password'] ?? '')) ?: null);
            }
            $client->setProduction(((string) ($config['environment'] ?? 'test')) === 'production');
            $response = $client->send([$record])->wait();
            $responseStatus = isset($response->status) ? $response->status->value : 'unknown';
            $responsePayload = json_encode($this->responseToArray($response), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
            $fiscalState = match ($responseStatus) {
                'Correcto' => 'accepted',
                'ParcialmenteCorrecto' => 'accepted_with_warnings',
                'Incorrecto' => 'rejected',
                default => 'retryable_error',
            };
            $this->pdo->prepare("UPDATE billing_fiscal_cancellations SET status = :status, response_csv = :csv, response_payload_json = :payload, last_error = :last_error, submitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                ->execute([
                    ':status' => $fiscalState,
                    ':csv' => ($response->csv ?? '') ?: null,
                    ':payload' => $responsePayload,
                    ':last_error' => $this->extractSubmissionError($response),
                    ':id' => $cancellationId,
                ]);
            return ['ok' => true, 'submission_id' => $cancellationId, 'response_status' => $responseStatus];
        } catch (Throwable $e) {
            $this->markCancellationSubmissionError($cancellationId, $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** @return array{ok:bool,queued?:bool,already_queued?:bool,error?:string,job_id?:int} */
    public function queueCancellationSubmission(int $cancellationId): array
    {
        $row = $this->getCancellationRow($cancellationId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Registro de anulación no encontrado.'];
        }
        if (($error = $this->submissionConfigError()) !== null) {
            return ['ok' => false, 'error' => $error];
        }
        if (in_array(strtolower((string) ($row['status'] ?? 'ready')), ['queued', 'sending', 'accepted', 'accepted_with_warnings'], true)) {
            return ['ok' => true, 'already_queued' => true];
        }
        try {
            $update = $this->pdo->prepare("UPDATE billing_fiscal_cancellations SET status = 'queued', queued_at = CURRENT_TIMESTAMP, last_error = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND status IN ('ready', 'retryable_error', 'failed')");
            $update->execute([':id' => $cancellationId]);
            if ($update->rowCount() !== 1) {
                return ['ok' => true, 'already_queued' => true];
            }
            $jobId = (new JobDispatcher($this->pdo))->dispatch(
                \App\Billing\Verifactu\Jobs\SubmitCancellationJob::class,
                ['cancellation_id' => $cancellationId],
                0,
                'fiscal',
                5
            );
            return ['ok' => true, 'queued' => true, 'job_id' => $jobId];
        } catch (Throwable $e) {
            $this->markCancellationSubmissionError($cancellationId, $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo encolar la anulación fiscal: ' . $e->getMessage()];
        }
    }

    /**
     * Generates the legally distinct cancellation record for an issued
     * invoice. The original registration remains immutable and visible; this
     * event is merely linked to it and appended to the global hash chain.
     *
     * @return array{ok:bool,cancellation_id?:int,record_hash?:string,record_xml?:string,error?:string}
     */
    public function cancelIssuedInvoice(int $invoiceId, ?int $createdByUserId = null): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) {
                $this->pdo->beginTransaction();
            }
            $invoice = $this->getInvoiceRowForUpdate($invoiceId);
            if ($invoice === null || strtolower((string) ($invoice['status'] ?? 'draft')) !== 'issued') {
                throw new RuntimeException('Solo se pueden anular facturas ya emitidas.');
            }
            $alreadyCancelled = $this->pdo->prepare('SELECT id FROM billing_fiscal_cancellations WHERE invoice_id = :invoice_id LIMIT 1 FOR UPDATE');
            $alreadyCancelled->execute([':invoice_id' => $invoiceId]);
            if ((int) ($alreadyCancelled->fetchColumn() ?: 0) > 0) {
                throw new RuntimeException('Esta factura ya tiene un registro de anulación fiscal.');
            }
            $hasRectification = $this->pdo->prepare('SELECT id FROM billing_invoices WHERE corrects_invoice_id = :invoice_id AND status <> \'draft\' LIMIT 1');
            $hasRectification->execute([':invoice_id' => $invoiceId]);
            if ((int) ($hasRectification->fetchColumn() ?: 0) > 0) {
                throw new RuntimeException('La factura ya tiene una rectificativa emitida; no puede anularse desde este flujo.');
            }

            $config = $this->getConfig();
            FiscalIdentityValidator::assertIssuerConfiguration($config);
            [$issuerName, $issuerNif] = $this->resolveIssuerIdentity([]);
            $fiscalProfile = $this->buildFiscalProfile((string) $invoice['series_code'], '0001', $config);
            $fiscalProfile['issuer_name'] = $issuerName;
            $fiscalProfile['issuer_nif'] = $issuerNif;
            $traceability = new FiscalTraceabilityService($this->pdo);
            $reservation = $traceability->reserveRegistration($issuerNif, $fiscalProfile);
            $record = $this->buildCancellationRecord($invoice, $reservation['previous']);
            $recordXml = $this->renderRecordXml($record);

            $insert = $this->pdo->prepare("\n                INSERT INTO billing_fiscal_cancellations\n                    (invoice_id, status, record_hash, record_xml, created_by_user_id)\n                VALUES (:invoice_id, 'ready', :record_hash, :record_xml, :created_by_user_id)\n            ");
            $insert->execute([
                ':invoice_id' => $invoiceId,
                ':record_hash' => $record->hash,
                ':record_xml' => $recordXml,
                ':created_by_user_id' => $createdByUserId,
            ]);
            $cancellationId = (int) $this->pdo->lastInsertId();
            if ($cancellationId <= 0) {
                throw new RuntimeException('No se pudo crear el registro de anulación fiscal.');
            }
            $traceability->appendCancellation(
                $reservation,
                $cancellationId,
                $issuerNif,
                $record->invoiceId->invoiceNumber,
                $record->invoiceId->issueDate->format('Y-m-d'),
                $record->hash,
                $record->hashedAt->format(DATE_ATOM),
                $recordXml,
                ['invoice_id' => $invoiceId, 'cancellation_id' => $cancellationId, 'original_record_hash' => (string) ($invoice['verifactu_hash'] ?? '')],
                $fiscalProfile,
            );
            if ($ownsTransaction) {
                $this->pdo->commit();
            }
            $queueResult = null;
            if ((bool) ($config['enabled'] ?? false)
                && FiscalLifecycleService::runtimeMode() === 'production'
                && (string) ($config['environment'] ?? 'test') === 'production') {
                $queueResult = $this->queueCancellationSubmission($cancellationId);
            }
            return [
                'ok' => true,
                'cancellation_id' => $cancellationId,
                'record_hash' => $record->hash,
                'record_xml' => $recordXml,
                'queued' => (bool) ($queueResult['queued'] ?? false),
                'queue_error' => ($queueResult['ok'] ?? true) ? null : (string) ($queueResult['error'] ?? ''),
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Local-only sandbox reversal. It removes no historical middle record and
     * rewinds the reserved counter only when the invoice is the current tail.
     *
     * @return array{ok:bool,error?:string}
     */
    public function deleteLocalIssuedInvoice(int $invoiceId): array
    {
        if (FiscalLifecycleService::runtimeMode() !== 'local') {
            return ['ok' => false, 'error' => 'El borrado de facturas emitidas solo existe en APP_ENV=local.'];
        }

        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) {
                $this->pdo->beginTransaction();
            }
            $invoice = $this->getInvoiceRowForUpdate($invoiceId);
            if ($invoice === null || strtolower((string) ($invoice['status'] ?? 'draft')) === 'draft') {
                throw new RuntimeException('Solo se pueden revertir facturas emitidas del sandbox local.');
            }

            if (strtolower((string) ($invoice['status'] ?? '')) === 'test') {
                $mysql = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
                if ($mysql) {
                    $this->pdo->exec('SET @billing_allow_local_reversal = 1');
                }
                try {
                    $delete = $this->pdo->prepare('DELETE FROM billing_invoices WHERE id = :id');
                    $delete->execute([':id' => $invoiceId]);
                    if ($delete->rowCount() !== 1) {
                        throw new RuntimeException('No se pudo borrar la simulación local.');
                    }
                } finally {
                    if ($mysql) {
                        $this->pdo->exec('SET @billing_allow_local_reversal = 0');
                    }
                }
                if ($ownsTransaction) {
                    $this->pdo->commit();
                }
                return ['ok' => true, 'test' => true];
            }

            $lifecycle = new FiscalLifecycleService($this->pdo);
            $lifecycle->assertLocalTailDeletion($invoice);
            $seriesId = (int) $invoice['fiscal_series_id'];
            $exerciseId = (int) ($invoice['fiscal_exercise_id'] ?? 0);
            $number = (int) ltrim((string) ($invoice['invoice_number'] ?? '0'), '0');
            if ($number < 1) {
                throw new RuntimeException('La factura local no tiene una numeración reversible.');
            }

            $previous = $this->pdo->prepare('SELECT id FROM billing_invoices WHERE fiscal_series_id = :series_id AND status <> \'draft\' AND id <> :id ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $previous->execute([':series_id' => $seriesId, ':id' => $invoiceId]);
            $previousInvoiceId = (int) ($previous->fetchColumn() ?: 0);
            $rewind = $this->pdo->prepare('UPDATE billing_fiscal_series SET last_invoice_id = :last_invoice_id, next_number = :next_number, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $rewind->execute([
                ':last_invoice_id' => $previousInvoiceId > 0 ? $previousInvoiceId : null,
                ':next_number' => $number,
                ':id' => $seriesId,
            ]);

            $mysql = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            if ($mysql) {
                $this->pdo->exec('SET @billing_allow_local_reversal = 1');
            }
            try {
                (new FiscalTraceabilityService($this->pdo))->removeLocalTailRegistration($invoiceId);
                $delete = $this->pdo->prepare('DELETE FROM billing_invoices WHERE id = :id');
                $delete->execute([':id' => $invoiceId]);
            } finally {
                if ($mysql) {
                    $this->pdo->exec('SET @billing_allow_local_reversal = 0');
                }
            }

            $remaining = $this->pdo->prepare('SELECT COUNT(*) FROM billing_invoices WHERE fiscal_exercise_id = :exercise_id AND status <> \'draft\'');
            $remaining->execute([':exercise_id' => $exerciseId]);
            if ((int) $remaining->fetchColumn() === 0) {
                $this->pdo->prepare('DELETE FROM billing_fiscal_series WHERE exercise_id = :exercise_id')->execute([':exercise_id' => $exerciseId]);
                $this->pdo->prepare('DELETE FROM billing_fiscal_exercises WHERE id = :id')->execute([':id' => $exerciseId]);
            }
            if ($ownsTransaction) {
                $this->pdo->commit();
            }
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array{ok:bool,error?:string,invoice_id?:int,record_xml?:string,record_hash?:string,qr_url?:string}
     */
    public function issueDraft(int $invoiceId): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) {
                $this->pdo->beginTransaction();
            }
            $invoice = $this->getInvoiceRowForUpdate($invoiceId);
            if ($invoice === null) {
                throw new RuntimeException('Borrador fiscal no encontrado.');
            }
            if (strtolower((string) ($invoice['status'] ?? 'draft')) !== 'draft') {
                throw new RuntimeException('Solo se pueden emitir documentos en estado borrador.');
            }

            $config = $this->getConfig();
            if ((string) ($config['environment'] ?? 'test') === 'test') {
                return $this->issueTestDocument($invoice, $ownsTransaction);
            }

            $payload = $this->buildPayloadFromStoredInvoice($invoice);
            [$officialSeriesCode, $officialStartNumber] = $this->resolveOfficialSeriesConfig($payload, $invoice);
            FiscalIdentityValidator::assertIssuerConfiguration($config);
            [$issuerName, $issuerNif] = $this->resolveIssuerIdentity($payload);
            $fiscalProfile = $this->buildFiscalProfile($officialSeriesCode, $officialStartNumber, $config);
            $fiscalProfile['issuer_name'] = $issuerName;
            $fiscalProfile['issuer_nif'] = $issuerNif;
            $reservation = (new FiscalLifecycleService($this->pdo))->reserveNumber(
                $this->normalizeDate((string) ($payload['issue_date'] ?? date('Y-m-d'))),
                $officialSeriesCode,
                $officialStartNumber,
                $fiscalProfile
            );
            $officialSeriesCode = $reservation['series_code'];
            $officialInvoiceNumber = $reservation['invoice_number'];
            $payload['series_code'] = $officialSeriesCode;
            $payload['invoice_number'] = $officialInvoiceNumber;
            $traceability = new FiscalTraceabilityService($this->pdo);
            $traceReservation = $traceability->reserveRegistration($issuerNif, $fiscalProfile);
            $payload['_trace_previous'] = $traceReservation['previous'];

            $record = $this->buildRegistrationRecord($payload);
            $recordXml = $this->renderRecordXml($record);
            $qrUrl = $this->buildQrUrl($record);
            $storedPayload = json_decode((string) ($invoice['payload_json'] ?? '{}'), true);
            if (!is_array($storedPayload)) {
                $storedPayload = [];
            }
            $storedPayload['official_series_code'] = $officialSeriesCode;
            $storedPayload['official_start_number'] = $officialStartNumber;
            $storedPayload['fiscal_mode'] = $reservation['mode'];
            $payloadJson = json_encode($storedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payloadJson === false) {
                $payloadJson = '{}';
            }

            $stmt = $this->pdo->prepare("
                UPDATE billing_invoices
                SET series_code = :series_code,
                    invoice_number = :invoice_number,
                    status = 'issued',
                    fiscal_exercise_id = :fiscal_exercise_id,
                    fiscal_series_id = :fiscal_series_id,
                    fiscal_mode = :fiscal_mode,
                    fiscal_profile_snapshot_json = :fiscal_profile_snapshot_json,
                    verifactu_status = 'ready',
                    payload_json = :payload_json,
                    verifactu_hash = :verifactu_hash,
                    verifactu_qr_url = :verifactu_qr_url,
                    verifactu_record_xml = :verifactu_record_xml,
                    verifactu_last_error = NULL,
                    verifactu_response_csv = NULL,
                    submitted_to_aeat_at = NULL,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':series_code' => $officialSeriesCode,
                ':invoice_number' => $officialInvoiceNumber,
                ':fiscal_exercise_id' => $reservation['exercise_id'],
                ':fiscal_series_id' => $reservation['series_id'],
                ':fiscal_mode' => $reservation['mode'],
                ':fiscal_profile_snapshot_json' => $reservation['profile_json'],
                ':payload_json' => $payloadJson,
                ':verifactu_hash' => $record->hash,
                ':verifactu_qr_url' => $qrUrl,
                ':verifactu_record_xml' => $recordXml,
                ':id' => $invoiceId,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('El borrador ya fue modificado durante la emisión. Vuelve a cargarlo antes de reintentar.');
            }
            $seriesUpdate = $this->pdo->prepare('UPDATE billing_fiscal_series SET last_invoice_id = :invoice_id, updated_at = CURRENT_TIMESTAMP WHERE id = :series_id');
            $seriesUpdate->execute([':invoice_id' => $invoiceId, ':series_id' => $reservation['series_id']]);
            $traceability->appendRegistration(
                $traceReservation,
                $invoiceId,
                $issuerNif,
                (string) $record->invoiceId->invoiceNumber,
                $record->invoiceId->issueDate->format('Y-m-d'),
                $record->hash,
                $record->hashedAt->format(DATE_ATOM),
                $recordXml,
                [
                    'invoice_id' => $invoiceId,
                    'series_code' => $officialSeriesCode,
                    'invoice_number' => $officialInvoiceNumber,
                    'fiscal_exercise_id' => $reservation['exercise_id'],
                    'fiscal_series_id' => $reservation['series_id'],
                    'fiscal_mode' => $reservation['mode'],
                    'payload' => $storedPayload,
                ],
                $fiscalProfile,
            );
            if ($ownsTransaction) {
                $this->pdo->commit();
            }

            $queueResult = null;
            $deliveryConfig = $this->getConfig();
            if ((bool) ($deliveryConfig['enabled'] ?? false)
                && FiscalLifecycleService::runtimeMode() === 'production'
                && (string) ($deliveryConfig['environment'] ?? 'test') === 'production') {
                $queueResult = $this->queueInvoiceSubmission($invoiceId);
            }

            return [
                'ok' => true,
                'invoice_id' => $invoiceId,
                'record_xml' => $recordXml,
                'record_hash' => $record->hash,
                'qr_url' => $qrUrl,
                'queued' => (bool) ($queueResult['queued'] ?? false),
                'queue_error' => ($queueResult['ok'] ?? true) ? null : (string) ($queueResult['error'] ?? ''),
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($ownsTransaction) {
                $this->markSubmissionError($invoiceId, $e->getMessage());
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @param array<string,mixed> $invoice
     * @return array<string,mixed>
     */
    private function issueTestDocument(array $invoice, bool $ownsTransaction): array
    {
        $invoiceId = (int) ($invoice['id'] ?? 0);
        $storedPayload = json_decode((string) ($invoice['payload_json'] ?? '{}'), true);
        if (!is_array($storedPayload)) {
            $storedPayload = [];
        }
        $storedPayload['test_document'] = true;
        $storedPayload['test_environment'] = 'local_simulation';
        $storedPayload['test_issued_at'] = date(DATE_ATOM);
        $payloadJson = json_encode($storedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $testNumber = str_pad((string) $invoiceId, 6, '0', STR_PAD_LEFT);

        $stmt = $this->pdo->prepare("\n            UPDATE billing_invoices\n            SET series_code = 'TST', invoice_number = :invoice_number, status = 'test',\n                fiscal_exercise_id = NULL, fiscal_series_id = NULL, fiscal_mode = 'test',\n                fiscal_profile_snapshot_json = NULL, verifactu_status = 'test', payload_json = :payload_json,\n                verifactu_hash = NULL, verifactu_qr_url = NULL, verifactu_record_xml = NULL,\n                verifactu_last_error = NULL, verifactu_response_csv = NULL, submitted_to_aeat_at = NULL,\n                updated_at = CURRENT_TIMESTAMP\n            WHERE id = :id AND status = 'draft'\n        ");
        $stmt->execute([':invoice_number' => $testNumber, ':payload_json' => $payloadJson, ':id' => $invoiceId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('El borrador ya fue modificado durante la simulación. Vuelve a cargarlo antes de reintentar.');
        }
        if ($ownsTransaction) {
            $this->pdo->commit();
        }

        return ['ok' => true, 'invoice_id' => $invoiceId, 'test' => true, 'series_code' => 'TST', 'invoice_number' => $testNumber];
    }

    /**
     * @return array<string,mixed>
     */
    private function defaultConfig(): array
    {
        $platformIdentity = $this->platformSoftwareIdentity();
        $platformSifVersion = $this->platformSifVersion();
        return [
            'enabled' => false,
            'test_delivery_enabled' => false,
            'environment' => 'test',
            'software_name' => 'NEXGestion CRM',
            'software_id' => 'NG',
            // La versión del SIF es independiente de la versión técnica del
            // CRM. Solo la plataforma la promueve tras una revisión fiscal.
            'software_version' => $platformSifVersion ?? '1.0.0',
            'software_installation_number' => 'default',
            'software_vendor_name' => $platformIdentity['name'],
            'software_vendor_nif' => $platformIdentity['nif'],
            'taxpayer_name' => '',
            'taxpayer_nif' => '',
            'taxpayer_business_type' => '',
            'taxpayer_address' => '',
            'taxpayer_postal_code' => '',
            'taxpayer_city' => '',
            'taxpayer_province' => '',
            'taxpayer_country' => 'España',
            'fiscal_activation_date' => '',
            'certificate_path' => '',
            'certificate_password' => '',
        ];
    }

    /**
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    private function normalizeConfig(array $config): array
    {
        $base = $this->defaultConfig();
        $base['enabled'] = ((bool) ($config['enabled'] ?? false)) === true;
        $base['test_delivery_enabled'] = ((bool) ($config['test_delivery_enabled'] ?? false)) === true;
        foreach (array_keys($base) as $key) {
            if (in_array($key, ['enabled', 'test_delivery_enabled'], true)) {
                continue;
            }
            $base[$key] = trim((string) ($config[$key] ?? $base[$key]));
        }
        if (!in_array($base['environment'], ['test', 'production'], true)) {
            $base['environment'] = 'test';
        }
        $platformIdentity = $this->platformSoftwareIdentity();
        if ($platformIdentity['name'] !== '') {
            $base['software_vendor_name'] = $platformIdentity['name'];
        }
        if ($platformIdentity['nif'] !== '') {
            $base['software_vendor_nif'] = $platformIdentity['nif'];
        }
        $platformSifVersion = $this->platformSifVersion();
        if ($platformSifVersion !== null) {
            $base['software_version'] = $platformSifVersion;
        }
        return $base;
    }

    /** @return array{name:string,nif:string} */
    private function platformSoftwareIdentity(): array
    {
        $name = trim((string) (getenv('VERIFACTU_SOFTWARE_VENDOR_NAME') ?: 'NEXGestion'));
        $nif = FiscalIdentityValidator::normalizeIdentifier((string) (getenv('VERIFACTU_SOFTWARE_VENDOR_NIF') ?: ''));
        return ['name' => $name, 'nif' => $nif];
    }

    /**
     * Versionado fiscal, deliberadamente separado de releases, tags y pushes
     * generales del CRM. La ausencia de la variable conserva configuraciones
     * existentes para no cambiar el perfil de un ejercicio ya iniciado.
     */
    private function platformSifVersion(): ?string
    {
        $value = trim((string) (getenv('VERIFACTU_SIF_VERSION') ?: ''));
        return $value !== '' ? $value : null;
    }

    /**
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    private function normalizeAndDecryptConfig(array $config): array
    {
        $normalized = $this->normalizeConfig($config);
        $normalized['certificate_password'] = app_secret_decrypt_string((string) ($normalized['certificate_password'] ?? ''));
        return $normalized;
    }

    /**
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    private function normalizeAndEncryptConfig(array $config): array
    {
        $normalized = $this->normalizeConfig($config);
        $normalized['certificate_password'] = app_secret_encrypt_string((string) ($normalized['certificate_password'] ?? ''));
        return $normalized;
    }

    /**
     * @param list<array{label:string,ok:bool,detail:string}> $checks
     * @return array{valid:bool,checks:list<array{label:string,ok:bool,detail:string}>,errors:list<string>,subject:string,expires_at:?string}
     */
    private function certificateValidationResult(array $checks, string $subject = '', ?string $expiresAt = null): array
    {
        $errors = array_values(array_map(
            static fn (array $check): string => $check['detail'],
            array_filter($checks, static fn (array $check): bool => !$check['ok'])
        ));
        return [
            'valid' => $errors === [],
            'checks' => $checks,
            'errors' => $errors,
            'subject' => $subject,
            'expires_at' => $expiresAt,
        ];
    }

    /** @param array<string,mixed> $subject */
    private function certificateSubjectLabel(array $subject): string
    {
        $parts = [];
        foreach (['CN', 'organizationName', 'serialNumber'] as $field) {
            $value = trim((string) ($subject[$field] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }
        return implode(' · ', array_unique($parts));
    }

    private function drainOpenSslErrors(): void
    {
        while (@openssl_error_string() !== false) {
        }
    }

    /**
     * @param array<string,mixed> $invoice
     * @return array{0:string,1:string}
     */
    private function resolveIssuerIdentity(array $invoice): array
    {
        $config = $this->getConfig();
        $issuerName = trim((string) ($invoice['issuer_name'] ?? ''));
        $issuerNif = trim((string) ($invoice['issuer_nif'] ?? ''));
        if ($issuerName === '') {
            $issuerName = trim((string) ($config['taxpayer_name'] ?? ''));
        }
        if ($issuerNif === '') {
            $issuerNif = trim((string) ($config['taxpayer_nif'] ?? ''));
        }
        if ($issuerName !== '' && $issuerNif !== '') {
            return [$issuerName, $issuerNif];
        }

        try {
            $stmt = $this->pdo->query("\n                SELECT `key`, `value`\n                FROM settings\n                WHERE `key` IN ('business_legal_name', 'business_name', 'business_tax_id')\n            ");
            $settings = $stmt ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];
            if ($issuerName === '') {
                $issuerName = trim((string) ($settings['business_legal_name'] ?? $settings['business_name'] ?? ''));
            }
            if ($issuerNif === '') {
                $issuerNif = trim((string) ($settings['business_tax_id'] ?? ''));
            }
        } catch (Throwable $e) {
            // La validación final devuelve un error fiscal claro si no se pudo leer la identidad.
        }

        return [$issuerName, $issuerNif];
    }

    /**
     * @param array<string,mixed> $invoice
     */
    private function buildRegistrationRecord(array $invoice): RegistrationRecord
    {
        $this->assertSupportedFiscalInvoice($invoice);
        [$issuerName, $issuerNif] = $this->resolveIssuerIdentity($invoice);
        $invoiceNumber = trim((string) ($invoice['invoice_number'] ?? ''));
        $seriesCode = trim((string) ($invoice['series_code'] ?? 'A'));
        $issueDate = $this->normalizeDate((string) ($invoice['issue_date'] ?? 'now'));
        $operationDate = $this->normalizeDate((string) ($invoice['operation_date'] ?? $issueDate->format('Y-m-d')));
        $description = trim((string) ($invoice['description'] ?? 'Factura CRM'));
        $subtotalAmount = $this->normalizeMoney((string) ($invoice['subtotal_amount'] ?? '0.00'));
        $taxAmount = $this->normalizeMoney((string) ($invoice['tax_amount'] ?? '0.00'));
        $totalAmount = $this->normalizeMoney((string) ($invoice['total_amount'] ?? '0.00'));
        $taxRate = (float) ($invoice['tax_rate'] ?? 21);

        $record = new RegistrationRecord();
        $record->invoiceId = new InvoiceIdentifier();
        $record->invoiceId->issuerId = $issuerNif;
        $record->invoiceId->invoiceNumber = $seriesCode . '-' . $invoiceNumber;
        $record->invoiceId->issueDate = $issueDate;
        $tracePrevious = $invoice['_trace_previous'] ?? null;
        if (is_array($tracePrevious)) {
            $record->previousInvoiceId = $this->buildPreviousInvoiceIdentifierFromTraceRecord($tracePrevious);
            $record->previousHash = trim((string) ($tracePrevious['record_hash'] ?? '')) ?: null;
        } else {
            $previousInvoiceId = (int) ($invoice['previous_invoice_id'] ?? 0);
            $record->previousInvoiceId = $this->buildPreviousInvoiceIdentifier($previousInvoiceId);
            $record->previousHash = $this->resolvePreviousHashByInvoiceId($previousInvoiceId);
        }
        $record->hashedAt = new DateTimeImmutable();
        $record->issuerName = $issuerName;
        $documentType = strtoupper(trim((string) ($invoice['doc_type'] ?? 'FACTURA')));
        $record->invoiceType = $documentType === 'RECTIFICATIVA'
            ? InvoiceType::R4
            : InvoiceType::Factura;
        $record->operationDate = $operationDate;
        $record->description = $description;

        if ($documentType === 'RECTIFICATIVA') {
            $corrected = is_array($invoice['corrected_invoice'] ?? null) ? $invoice['corrected_invoice'] : [];
            $correctedIdentifier = new InvoiceIdentifier();
            $correctedIdentifier->issuerId = trim((string) ($corrected['issuer_nif'] ?? $issuerNif));
            $correctedIdentifier->invoiceNumber = trim((string) ($corrected['invoice_number'] ?? ''));
            $correctedIdentifier->issueDate = $this->normalizeDate((string) ($corrected['issue_date'] ?? ''));
            if ($correctedIdentifier->invoiceNumber === '') {
                throw new RuntimeException('La rectificativa debe identificar la factura original que corrige.');
            }
            $record->correctiveType = CorrectiveType::Differences;
            $record->correctedInvoices[] = $correctedIdentifier;
        }

        $customerName = trim((string) ($invoice['customer_name'] ?? ''));
        $customerTaxId = trim((string) ($invoice['customer_tax_id'] ?? ''));
        if ($customerName !== '' && $customerTaxId !== '') {
            $record->recipients[] = new FiscalIdentifier($customerName, $customerTaxId);
        }

        $record->breakdown = $this->buildSupportedBreakdown($invoice, $subtotalAmount, $taxAmount, $taxRate);
        $record->totalTaxAmount = number_format(array_sum(array_map(
            static fn (BreakdownDetails $detail): float => (float) ($detail->taxAmount ?? '0.00') + (float) ($detail->surchargeAmount ?? '0.00'),
            $record->breakdown
        )), 2, '.', '');
        $record->totalAmount = $totalAmount;
        $record->hash = $record->calculateHash();
        $config = $this->getConfig();
        (new FiscalRecordValidator())->validateRegistration(
            $record,
            (bool) ($config['enabled'] ?? false) ? $this->buildComputerSystem($config) : null
        );

        return $record;
    }

    private function renderRecordXml(Record $record): string
    {
        $xml = UXML::newInstance('sum:RegistroFactura', null, [
            'xmlns:sum' => AeatClient::NS_AEAT,
            'xmlns:sum1' => Record::NS,
        ]);
        $record->export($xml, $this->buildComputerSystem($this->getConfig()));
        return $xml->asXML();
    }

    /** @param array<string,mixed> $invoice @param array<string,mixed>|null $tracePrevious */
    private function buildCancellationRecord(array $invoice, ?array $tracePrevious): CancellationRecord
    {
        [$issuerName, $issuerNif] = $this->resolveIssuerIdentity([]);
        if ($issuerName === '' || !$this->isSpanishTaxIdentifier($issuerNif)) {
            throw new RuntimeException('No se puede identificar al emisor de la anulación fiscal.');
        }
        $record = new CancellationRecord();
        $record->invoiceId = new InvoiceIdentifier();
        $record->invoiceId->issuerId = $issuerNif;
        $record->invoiceId->invoiceNumber = trim((string) $invoice['series_code']) . '-' . trim((string) $invoice['invoice_number']);
        $record->invoiceId->issueDate = $this->normalizeDate((string) $invoice['issue_date']);
        if ($record->invoiceId->invoiceNumber === '-') {
            throw new RuntimeException('La factura emitida no tiene número fiscal anulable.');
        }
        if (is_array($tracePrevious)) {
            $record->previousInvoiceId = $this->buildPreviousInvoiceIdentifierFromTraceRecord($tracePrevious);
            $record->previousHash = trim((string) ($tracePrevious['record_hash'] ?? '')) ?: null;
        } else {
            $record->previousInvoiceId = null;
            $record->previousHash = null;
        }
        $record->hashedAt = new DateTimeImmutable();
        $record->hash = $record->calculateHash();
        (new FiscalRecordValidator())->validateCancellation($record, $this->buildComputerSystem($this->getConfig()));
        return $record;
    }

    private function buildQrUrl(RegistrationRecord $record): string
    {
        $generator = new QrGenerator();
        $generator->setProduction(((string) ($this->getConfig()['environment'] ?? 'test')) === 'production');
        return $generator->fromRegistrationRecord($record);
    }

    /**
     * @param array<string,mixed> $config
     */
    private function buildComputerSystem(array $config): ComputerSystem
    {
        $system = new ComputerSystem();
        $system->name = (string) ($config['software_name'] ?? 'NEXGestion CRM');
        $system->id = (string) ($config['software_id'] ?? 'NG');
        $system->version = (string) ($config['software_version'] ?? '1.0.0');
        $system->vendorName = (string) ($config['software_vendor_name'] ?? 'NEXGestion');
        $system->vendorNif = (string) ($config['software_vendor_nif'] ?? '');
        $system->installationNumber = (string) ($config['software_installation_number'] ?? 'default');
        $system->onlySupportsVerifactu = true;
        $system->supportsMultipleTaxpayers = true;
        $system->hasMultipleTaxpayers = false;
        return $system;
    }

    /**
     * The first fiscal release intentionally supports only ordinary national
     * invoices. Rejecting unsupported cases is safer than serialising them as
     * a standard invoice with incomplete VERI*FACTU data.
     *
     * @param array<string,mixed> $invoice
     */
    private function assertSupportedFiscalInvoice(array $invoice): void
    {
        [$issuerName, $issuerNif] = $this->resolveIssuerIdentity($invoice);
        $docType = strtoupper(trim((string) ($invoice['doc_type'] ?? 'FACTURA')));
        $currency = strtoupper(trim((string) ($invoice['currency'] ?? 'EUR')));
        $customerName = trim((string) ($invoice['customer_name'] ?? ''));
        $customerTaxId = strtoupper(preg_replace('/\s+/', '', trim((string) ($invoice['customer_tax_id'] ?? ''))) ?? '');
        $customerCountry = mb_strtolower(trim((string) ($invoice['customer_country'] ?? 'España')));
        $description = trim((string) ($invoice['description'] ?? ''));
        $invoiceNumber = trim((string) ($invoice['invoice_number'] ?? ''));
        $subtotalAmount = (float) $this->normalizeMoney((string) ($invoice['subtotal_amount'] ?? '0.00'));
        $taxAmount = (float) $this->normalizeMoney((string) ($invoice['tax_amount'] ?? '0.00'));
        $totalAmount = (float) $this->normalizeMoney((string) ($invoice['total_amount'] ?? '0.00'));
        $irpfAmount = (float) $this->normalizeMoney((string) ($invoice['irpf_amount'] ?? '0.00'));

        if (!in_array($docType, ['FACTURA', 'RECTIFICATIVA'], true)) {
            throw new RuntimeException('La emisión VERI*FACTU básica solo admite facturas ordinarias y rectificativas por diferencias.');
        }
        if ($currency !== 'EUR') {
            throw new RuntimeException('La emisión VERI*FACTU básica solo admite facturas en EUR.');
        }
        if ($issuerName === '' || mb_strlen($issuerName) > 120 || !$this->isSpanishTaxIdentifier($issuerNif)) {
            throw new RuntimeException('Completa la razón social y el NIF español de 9 caracteres del emisor antes de emitir.');
        }
        if ($invoiceNumber === '' || mb_strlen($invoiceNumber) > 60) {
            throw new RuntimeException('La factura necesita un número fiscal válido antes de emitirse.');
        }
        if ($customerName === '' || mb_strlen($customerName) > 120 || !$this->isSpanishTaxIdentifier($customerTaxId)) {
            throw new RuntimeException('La factura ordinaria necesita la razón social y el NIF español de 9 caracteres del cliente.');
        }
        if (!in_array($customerCountry, ['españa', 'espana', 'es', 'spain'], true)) {
            throw new RuntimeException('La primera versión fiscal solo admite destinatarios nacionales.');
        }
        if ($description === '' || mb_strlen($description) > 500) {
            throw new RuntimeException('Indica una descripción de operación de entre 1 y 500 caracteres.');
        }
        if ($docType === 'FACTURA' && ($subtotalAmount <= 0 || $taxAmount < 0 || $totalAmount <= 0)) {
            throw new RuntimeException('La factura fiscal necesita una base imponible y un importe total positivos.');
        }
        if ($docType === 'RECTIFICATIVA' && ($subtotalAmount == 0.0 || $totalAmount == 0.0 || !is_array($invoice['corrected_invoice'] ?? null))) {
            throw new RuntimeException('La rectificativa por diferencias necesita importes de corrección y la identificación de la factura original.');
        }
        if (abs(($subtotalAmount + $taxAmount) - $totalAmount) > 0.02) {
            throw new RuntimeException('El total fiscal debe coincidir con la base imponible más el IVA.');
        }
        if (abs($irpfAmount) > 0.001) {
            throw new RuntimeException('La retención de IRPF no está disponible todavía en la emisión VERI*FACTU básica.');
        }
    }

    /**
     * @param array<string,mixed> $invoice
     * @return list<BreakdownDetails>
     */
    private function buildSupportedBreakdown(array $invoice, string $fallbackBase, string $fallbackTax, float $fallbackRate): array
    {
        $isRectification = strtoupper(trim((string) ($invoice['doc_type'] ?? 'FACTURA'))) === 'RECTIFICATIVA';
        $rows = is_array($invoice['breakdown'] ?? null) ? $invoice['breakdown'] : [];
        if ($rows === []) {
            $rows = [[
                'tax_type' => 'IVA',
                'operation_type' => 'S1',
                'tax_rate' => $fallbackRate,
                'base_amount' => $fallbackBase,
                'tax_amount' => $fallbackTax,
            ]];
        }

        $details = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new RuntimeException('El desglose fiscal contiene una línea inválida.');
            }
            if (strtoupper(trim((string) ($row['tax_type'] ?? ''))) !== 'IVA') {
                throw new RuntimeException('La emisión VERI*FACTU básica solo admite desglose de IVA.');
            }
            if (!in_array(strtoupper(trim((string) ($row['operation_type'] ?? 'S1'))), ['S1', 'S2'], true)) {
                throw new RuntimeException('La emisión VERI*FACTU básica solo admite operaciones sujetas de IVA.');
            }

            $baseAmount = $this->normalizeMoney((string) ($row['base_amount'] ?? '0.00'));
            $taxAmount = $this->normalizeMoney((string) ($row['tax_amount'] ?? '0.00'));
            $taxRate = (float) ($row['tax_rate'] ?? 0);
            if (($isRectification ? (float) $baseAmount === 0.0 : (float) $baseAmount <= 0)
                || $taxRate < 0
                || $taxRate > 100
                || (!$isRectification && (float) $taxAmount < 0)) {
                throw new RuntimeException('El desglose de IVA contiene importes o tipo impositivo inválidos.');
            }
            if (abs(((float) $baseAmount * ($taxRate / 100)) - (float) $taxAmount) > 0.02) {
                throw new RuntimeException('La cuota de IVA no coincide con la base y el tipo impositivo indicados.');
            }

            $detail = new BreakdownDetails();
            $detail->taxType = TaxType::IVA;
            $detail->regimeType = RegimeType::C01;
            $detail->operationType = OperationType::Subject;
            $detail->taxRate = number_format($taxRate, 2, '.', '');
            $detail->baseAmount = $baseAmount;
            $detail->taxAmount = $taxAmount;
            $details[] = $detail;
        }

        $breakdownBase = array_sum(array_map(static fn (BreakdownDetails $detail): float => (float) $detail->baseAmount, $details));
        $breakdownTax = array_sum(array_map(static fn (BreakdownDetails $detail): float => (float) ($detail->taxAmount ?? '0.00'), $details));
        if (abs($breakdownBase - (float) $fallbackBase) > 0.02 || abs($breakdownTax - (float) $fallbackTax) > 0.02) {
            throw new RuntimeException('El desglose de IVA no coincide con los totales de la factura.');
        }

        return $details;
    }

    private function isSpanishTaxIdentifier(string $value): bool
    {
        return FiscalIdentityValidator::isValidSpanishIdentifier($value);
    }

    private function buildPreviousInvoiceIdentifier(int $invoiceId): ?InvoiceIdentifier
    {
        if ($invoiceId <= 0) {
            return null;
        }
        $row = $this->getInvoiceRow($invoiceId);
        if ($row === null) {
            return null;
        }

        $identifier = new InvoiceIdentifier();
        [, $issuerNif] = $this->resolveIssuerIdentity([]);
        $identifier->issuerId = $issuerNif;
        $identifier->invoiceNumber = (string) ($row['series_code'] ?? 'A') . '-' . (string) ($row['invoice_number'] ?? '');
        $identifier->issueDate = $this->normalizeDate((string) ($row['issue_date'] ?? 'now'));
        return $identifier;
    }

    /** @param array<string,mixed> $record */
    private function buildPreviousInvoiceIdentifierFromTraceRecord(array $record): ?InvoiceIdentifier
    {
        $documentNumber = trim((string) ($record['document_number'] ?? ''));
        $issueDate = trim((string) ($record['document_issue_date'] ?? ''));
        $issuerNif = trim((string) ($record['taxpayer_tax_id'] ?? ''));
        if ($documentNumber === '' || $issueDate === '' || $issuerNif === '') {
            throw new RuntimeException('El registro fiscal anterior no contiene un identificador válido para encadenar.');
        }

        $identifier = new InvoiceIdentifier();
        $identifier->issuerId = $issuerNif;
        $identifier->invoiceNumber = $documentNumber;
        $identifier->issueDate = $this->normalizeDate($issueDate);
        return $identifier;
    }

    private function resolvePreviousHashByInvoiceId(int $invoiceId): ?string
    {
        if ($invoiceId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT verifactu_hash FROM billing_invoices WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $invoiceId]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) && trim($hash) !== '' ? trim($hash) : null;
    }

    /**
     * @param array<string,mixed> $invoice
     */
    private function storeBreakdown(int $invoiceId, array $invoice): void
    {
        $breakdownRows = is_array($invoice['breakdown'] ?? null) ? $invoice['breakdown'] : [];
        if ($breakdownRows === []) {
            $breakdownRows = [[
                'tax_type' => 'IVA',
                'operation_type' => 'S1',
                'tax_rate' => (float) ($invoice['tax_rate'] ?? 21),
                'base_amount' => $this->normalizeMoney((string) ($invoice['subtotal_amount'] ?? '0.00')),
                'tax_amount' => $this->normalizeMoney((string) ($invoice['tax_amount'] ?? '0.00')),
                'surcharge_amount' => null,
            ]];
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO billing_invoice_breakdowns (
                invoice_id, tax_type, operation_type, tax_rate, base_amount, tax_amount, surcharge_amount
            ) VALUES (
                :invoice_id, :tax_type, :operation_type, :tax_rate, :base_amount, :tax_amount, :surcharge_amount
            )
        ");

        foreach ($breakdownRows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $stmt->execute([
                ':invoice_id' => $invoiceId,
                ':tax_type' => (string) ($row['tax_type'] ?? 'IVA'),
                ':operation_type' => (string) ($row['operation_type'] ?? 'S1'),
                ':tax_rate' => $this->normalizeMoney((string) ($row['tax_rate'] ?? '21')),
                ':base_amount' => $this->normalizeMoney((string) ($row['base_amount'] ?? '0.00')),
                ':tax_amount' => $this->normalizeMoney((string) ($row['tax_amount'] ?? '0.00')),
                ':surcharge_amount' => isset($row['surcharge_amount']) && $row['surcharge_amount'] !== ''
                    ? $this->normalizeMoney((string) $row['surcharge_amount'])
                    : null,
            ]);
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private function getInvoiceRow(int $invoiceId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM billing_invoices WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $invoiceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    private function getCancellationRow(int $cancellationId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM billing_fiscal_cancellations WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $cancellationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function nextDraftNumber(string $seriesCode): string
    {
        $lock = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $this->pdo->prepare("SELECT invoice_number FROM billing_invoices WHERE series_code = :series_code AND status = 'draft' ORDER BY id DESC LIMIT 1{$lock}");
        $stmt->execute([':series_code' => $seriesCode]);
        $last = trim((string) ($stmt->fetchColumn() ?: ''));
        if (preg_match('/(\d+)$/', $last, $matches) !== 1) {
            return '0001';
        }
        return str_pad((string) (((int) $matches[1]) + 1), max(4, strlen($matches[1])), '0', STR_PAD_LEFT);
    }

    /**
     * Locks the draft during issuance so the assigned fiscal number, chain and
     * stored XML are committed together.
     *
     * @return array<string,mixed>|null
     */
    private function getInvoiceRowForUpdate(int $invoiceId): ?array
    {
        $sql = 'SELECT * FROM billing_invoices WHERE id = :id LIMIT 1';
        if ((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $invoiceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Resolves the CRM client once when a draft is created or edited. The
     * invoice keeps a snapshot of name/tax ID for fiscal immutability, while
     * client_id preserves the relationship with the canonical client record.
     *
     * @return array{0:string,1:string}
     */
    private function resolveClientSnapshot(int $clientId, string $customerName, string $customerTaxId): array
    {
        if ($clientId <= 0) {
            return [$customerName, $customerTaxId];
        }

        $stmt = $this->pdo->prepare('SELECT name, dni FROM clients WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clientId]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($client)) {
            throw new RuntimeException('El cliente seleccionado ya no está disponible en el CRM.');
        }

        $resolvedName = trim((string) ($client['name'] ?? ''));
        $resolvedTaxId = trim((string) ($client['dni'] ?? ''));
        return [
            $resolvedName !== '' ? $resolvedName : $customerName,
            $resolvedTaxId !== '' ? $resolvedTaxId : $customerTaxId,
        ];
    }

    /**
     * @param array<string,mixed> $invoice
     * @return array<string,mixed>
     */
    private function buildPayloadFromStoredInvoice(array $invoice): array
    {
        $payload = json_decode((string) ($invoice['payload_json'] ?? '{}'), true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $breakdown = [];
        $stmt = $this->pdo->prepare("
            SELECT tax_type, operation_type, tax_rate, base_amount, tax_amount, surcharge_amount
            FROM billing_invoice_breakdowns
            WHERE invoice_id = :invoice_id
            ORDER BY id ASC
        ");
        $stmt->execute([':invoice_id' => (int) ($invoice['id'] ?? 0)]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $breakdown[] = $row;
        }

        return array_merge($payload, [
            'source_module' => (string) ($invoice['source_module'] ?? 'crm_core'),
            'source_ref' => (string) ($invoice['source_ref'] ?? ''),
            'client_id' => (int) ($invoice['client_id'] ?? $payload['client_id'] ?? 0),
            'series_code' => (string) ($invoice['series_code'] ?? 'A'),
            'invoice_number' => (string) ($invoice['invoice_number'] ?? ''),
            'issue_date' => (string) ($invoice['issue_date'] ?? date('Y-m-d')),
            'operation_date' => (string) ($invoice['operation_date'] ?? date('Y-m-d')),
            'currency' => (string) ($invoice['currency'] ?? 'EUR'),
            'status' => 'issued',
            'issuer_name' => (string) ($payload['issuer_name'] ?? ''),
            'issuer_nif' => (string) ($payload['issuer_nif'] ?? ''),
            'customer_name' => (string) ($invoice['customer_name'] ?? ''),
            'customer_tax_id' => (string) ($invoice['customer_tax_id'] ?? ''),
            'description' => (string) ($invoice['description'] ?? ''),
            'subtotal_amount' => (string) ($invoice['subtotal_amount'] ?? '0.00'),
            'tax_amount' => (string) ($invoice['tax_amount'] ?? '0.00'),
            'total_amount' => (string) ($invoice['total_amount'] ?? '0.00'),
            'tax_rate' => (float) ($payload['tax_rate'] ?? 21),
            'customer_email' => (string) ($payload['customer_email'] ?? ''),
            'customer_address' => (string) ($payload['customer_address'] ?? ''),
            'customer_zip_code' => (string) ($payload['customer_zip_code'] ?? ''),
            'customer_city' => (string) ($payload['customer_city'] ?? ''),
            'customer_province' => (string) ($payload['customer_province'] ?? ''),
            'customer_country' => (string) ($payload['customer_country'] ?? 'España'),
            'notes' => (string) ($payload['notes'] ?? ''),
            'template_key' => (string) ($payload['template_key'] ?? 'detailed'),
            'doc_type' => (string) ($payload['doc_type'] ?? 'FACTURA'),
            'irpf_amount' => (string) ($payload['irpf_amount'] ?? '0.00'),
            'lines' => is_array($payload['lines'] ?? null) ? $payload['lines'] : [],
            'breakdown' => $breakdown,
            'corrects_invoice_id' => (int) ($invoice['corrects_invoice_id'] ?? 0),
        ]);
    }

    private function findPreviousIssuedInvoiceId(int $currentInvoiceId, string $seriesCode, int $exerciseId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM billing_invoices
            WHERE id <> :current_id
              AND series_code = :series_code
              AND fiscal_exercise_id = :exercise_id
              AND status <> 'draft'
              AND verifactu_hash IS NOT NULL
              AND TRIM(verifactu_hash) <> ''
            ORDER BY issue_date DESC, id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':current_id' => $currentInvoiceId,
            ':series_code' => trim($seriesCode) !== '' ? trim($seriesCode) : 'A',
            ':exercise_id' => $exerciseId,
        ]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $invoice
     * @return array{0:string,1:string}
     */
    private function resolveOfficialSeriesConfig(array $payload, array $invoice): array
    {
        $seriesCode = trim((string) ($payload['official_series_code'] ?? ''));
        $startNumber = trim((string) ($payload['official_start_number'] ?? ''));
        if ($seriesCode !== '' && $startNumber !== '') {
            return [$seriesCode, $startNumber];
        }

        $docType = strtoupper(trim((string) ($payload['doc_type'] ?? 'FACTURA')));
        $context = \BillingDocumentContext::load($this->pdo);
        $runtime = is_array($context['runtime'] ?? null) ? $context['runtime'] : [];
        $defaults = is_array($runtime['document_type_defaults'] ?? null)
            ? $runtime['document_type_defaults']
            : \BillingDocumentContext::defaultDocumentTypeDefaults();
        $docConfig = is_array($defaults[$docType] ?? null) ? $defaults[$docType] : ($defaults['FACTURA'] ?? []);

        $seriesCode = trim((string) ($docConfig['series_code'] ?? ''));
        $startNumber = trim((string) ($docConfig['start_number'] ?? ''));

        if ($seriesCode === '') {
            $seriesCode = trim((string) ($invoice['series_code'] ?? 'A'));
            if ($seriesCode === '' || strtoupper($seriesCode) === 'BO') {
            $seriesCode = 'FRA';
            }
        }
        if ($startNumber === '') {
            $startNumber = '0001';
        }

        return [$seriesCode, $startNumber];
    }

    /** @param array<string,mixed> $config @return array<string,mixed> */
    private function buildFiscalProfile(string $seriesCode, string $startNumber, array $config): array
    {
        [$issuerName, $issuerNif] = $this->resolveIssuerIdentity([]);
        return [
            'series_code' => strtoupper(trim($seriesCode)),
            'start_number' => trim($startNumber),
            'issuer_name' => $issuerName,
            'issuer_nif' => $issuerNif,
            'software_name' => trim((string) ($config['software_name'] ?? '')),
            'software_id' => trim((string) ($config['software_id'] ?? '')),
            'software_version' => trim((string) ($config['software_version'] ?? '')),
            'software_installation_number' => trim((string) ($config['software_installation_number'] ?? '')),
            'software_vendor_name' => trim((string) ($config['software_vendor_name'] ?? '')),
            'software_vendor_nif' => trim((string) ($config['software_vendor_nif'] ?? '')),
        ];
    }

    private function markSubmissionError(int $invoiceId, string $message): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE billing_invoices
                SET verifactu_status = 'retryable_error',
                    verifactu_last_error = :message,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':message' => mb_substr($message, 0, 1000),
                ':id' => $invoiceId,
            ]);
        } catch (Throwable $e) {
        }
    }

    private function markCancellationSubmissionError(int $cancellationId, string $message): void
    {
        try {
            $this->pdo->prepare("UPDATE billing_fiscal_cancellations SET status = 'retryable_error', last_error = :message, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                ->execute([':message' => mb_substr($message, 0, 1000), ':id' => $cancellationId]);
        } catch (Throwable) {
        }
    }

    private function submissionConfigError(): ?string
    {
        $config = $this->getConfig();
        try {
            FiscalIdentityValidator::assertIssuerConfiguration($config);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        if (!((bool) ($config['enabled'] ?? false))) {
            return 'VERI*FACTU está desactivado para este tenant.';
        }
        $environment = (string) ($config['environment'] ?? 'test');
        if (FiscalLifecycleService::runtimeMode() !== 'production') {
            return 'La remisión a AEAT exige un runtime de servidor APP_ENV=production.';
        }
        if ($environment === 'test' && !((bool) ($config['test_delivery_enabled'] ?? false))) {
            return 'Activa explícitamente el envío de pruebas antes de remitir al entorno de preproducción AEAT.';
        }
        if ($environment === 'production') {
            $preflight = $this->productionPreflight($config);
            if (!$preflight['ready']) {
                return (string) ($preflight['errors'][0] ?? 'El preflight fiscal de producción no está completo.');
            }
        }
        [$taxpayerName, $taxpayerNif] = $this->resolveIssuerIdentity([]);
        if (mb_strlen($taxpayerName) < 2 || mb_strlen($taxpayerName) > 120) {
            return 'Falta la razón social válida del obligado tributario para enviar a AEAT.';
        }
        if (!$this->isSpanishTaxIdentifier($taxpayerNif)) {
            return 'Falta el NIF válido del obligado tributario para enviar a AEAT.';
        }
        if (!$this->isSpanishTaxIdentifier((string) ($config['software_vendor_nif'] ?? ''))) {
            return 'Falta el NIF válido del productor del software en la configuración VERI*FACTU.';
        }
        $certificatePath = trim((string) ($config['certificate_path'] ?? ''));
        $certificateHandle = $certificatePath !== '' ? @fopen($certificatePath, 'rb') : false;
        if ($certificateHandle !== false) {
            fclose($certificateHandle);
        }
        if ($certificatePath === '' || !is_file($certificatePath) || $certificateHandle === false) {
            return 'Configura un certificado fiscal legible antes de enviar a AEAT.';
        }
        return null;
    }

    private function extractSubmissionError(object $response): ?string
    {
        $errors = [];
        foreach ((array) ($response->items ?? []) as $item) {
            if (!is_object($item)) {
                continue;
            }
            $description = trim((string) ($item->errorDescription ?? ''));
            if ($description !== '') {
                $errors[] = $description;
            }
        }
        return $errors === [] ? null : mb_substr(implode(' · ', array_unique($errors)), 0, 1000);
    }

    private function normalizeDate(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (Throwable $e) {
            throw new RuntimeException('Fecha inválida en payload fiscal.');
        }
    }

    private function normalizeMoney(string $value): string
    {
        $number = (float) str_replace(',', '.', trim($value));
        return number_format($number, 2, '.', '');
    }

    /**
     * @return array<string,mixed>
     */
    private function responseToArray(object $response): array
    {
        $items = [];
        foreach ((array) ($response->items ?? []) as $item) {
            if (!is_object($item)) {
                continue;
            }
            $items[] = [
                'status' => isset($item->status) ? $item->status->value : null,
                'record_type' => isset($item->recordType) ? $item->recordType->value : null,
                'error_code' => $item->errorCode ?? null,
                'error_description' => $item->errorDescription ?? null,
            ];
        }

        return [
            'csv' => $response->csv ?? null,
            'submitted_at' => isset($response->submittedAt) && $response->submittedAt instanceof DateTimeImmutable
                ? $response->submittedAt->format(DATE_ATOM)
                : null,
            'wait_seconds' => $response->waitSeconds ?? null,
            'status' => isset($response->status) ? $response->status->value : null,
            'items' => $items,
        ];
    }
}
