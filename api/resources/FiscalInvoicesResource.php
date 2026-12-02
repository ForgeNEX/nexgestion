<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Response;
use App\Api\StaffCapabilities;
use App\Api\StaffSession;
use App\Billing\Verifactu\VerifactuService;
use PDO;
use Throwable;

/**
 * Contrato staff reducido para la app móvil.
 * Las facturas emitidas son inmutables: aquí se consultan y se gestionan
 * borradores. La emisión fiscal permanece exclusivamente en la interfaz web.
 */
final class FiscalInvoicesResource
{
    public function __construct(private PDO $pdo, private array $apiKey)
    {
    }

    public function staffIndex(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->capabilities()->require($session, 'invoices', 'read');
        try {
            $stmt = $this->pdo->query('SELECT id, series_code, invoice_number, issue_date, currency, status, client_id, customer_name, customer_tax_id, description, subtotal_amount, tax_amount, total_amount, corrects_invoice_id, verifactu_status, created_at FROM billing_invoices ORDER BY issue_date DESC, id DESC LIMIT 50');
            Response::json(['ok' => true, 'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []]);
        } catch (Throwable) {
            Response::error('No se pudo cargar la facturación del tenant.', 500);
        }
    }

    public function staffShow(int $invoiceId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->capabilities()->require($session, 'invoices', 'read');
        try {
            $stmt = $this->pdo->prepare('SELECT id, series_code, invoice_number, issue_date, operation_date, currency, status, client_id, customer_name, customer_tax_id, description, subtotal_amount, tax_amount, total_amount, payload_json, corrects_invoice_id, verifactu_status, verifactu_hash, verifactu_qr_url, created_at, updated_at FROM billing_invoices WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $invoiceId]);
            $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($invoice)) {
                Response::notFound('Factura');
            }

            $payload = json_decode((string) ($invoice['payload_json'] ?? '{}'), true);
            $payload = is_array($payload) ? $payload : [];
            $breakdownStmt = $this->pdo->prepare('SELECT tax_type, operation_type, tax_rate, base_amount, tax_amount, surcharge_amount FROM billing_invoice_breakdowns WHERE invoice_id = :invoice_id ORDER BY id ASC');
            $breakdownStmt->execute([':invoice_id' => $invoiceId]);
            unset($invoice['payload_json']);
            $invoice['customer_country'] = (string) ($payload['customer_country'] ?? 'España');
            $invoice['client_id'] = (int) ($invoice['client_id'] ?? $payload['client_id'] ?? 0) ?: null;
            $invoice['document_type'] = (string) ($payload['doc_type'] ?? 'FACTURA');
            $invoice['rectification_reason_code'] = (string) ($payload['rectification_reason_code'] ?? '');
            $invoice['rectification_reason_desc'] = (string) ($payload['rectification_reason_desc'] ?? '');
            $invoice['lines'] = is_array($payload['lines'] ?? null) ? $payload['lines'] : [];
            $invoice['breakdown'] = $breakdownStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            Response::json(['ok' => true, 'data' => $invoice]);
        } catch (Throwable) {
            Response::error('No se pudo cargar la factura del tenant.', 500);
        }
    }

    public function staffStoreDraft(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->capabilities()->require($session, 'invoices', 'write');
        $body = $this->jsonBody();
        $result = (new VerifactuService($this->pdo))->createDraft([
            'source_module' => 'mobile_app',
            'client_id' => $body['client_id'] ?? 0,
            'customer_name' => $body['customer_name'] ?? '',
            'customer_tax_id' => $body['customer_tax_id'] ?? '',
            'customer_country' => $body['customer_country'] ?? 'España',
            'description' => $body['description'] ?? '',
            'subtotal_amount' => $body['subtotal_amount'] ?? 0,
            'tax_rate' => $body['tax_rate'] ?? 21,
            'issue_date' => $body['issue_date'] ?? date('Y-m-d'),
            'currency' => $body['currency'] ?? 'EUR',
            'lines' => $body['lines'] ?? [],
        ], (int) ($session['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            if (($result['validation'] ?? false) === true) {
                Response::validation((string) ($result['error'] ?? 'El borrador no es válido.'));
            }
            Response::error((string) ($result['error'] ?? 'No se pudo crear el borrador de factura.'), 500);
        }

        Response::created($result['data'] ?? [], 'Borrador de factura creado.');
    }

    public function staffCreateRectificationDraft(int $invoiceId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->capabilities()->require($session, 'invoices', 'write');
        $result = (new VerifactuService($this->pdo))->createRectificationDraft(
            $invoiceId,
            (int) ($session['user_id'] ?? 0),
        );
        if (!($result['ok'] ?? false)) {
            Response::validation((string) ($result['error'] ?? 'No se pudo crear la rectificativa.'));
        }

        Response::created([
            'id' => (int) ($result['invoice_id'] ?? 0),
            'status' => 'draft',
            'document_type' => 'RECTIFICATIVA',
            'rectification_invoice_type' => 'R4',
            'rectification_mode' => 'I',
            'corrects_invoice_id' => $invoiceId,
        ], 'Borrador rectificativo creado.');
    }

    public function staffUpdateDraft(int $invoiceId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->capabilities()->require($session, 'invoices', 'write');
        $result = (new VerifactuService($this->pdo))->updateDraft($invoiceId, $this->jsonBody());
        if (!($result['ok'] ?? false)) {
            Response::validation((string) ($result['error'] ?? 'No se pudo actualizar el borrador.'));
        }

        Response::json(['ok' => true, 'data' => $result['data'] ?? []]);
    }

    private function capabilities(): StaffCapabilities
    {
        return new StaffCapabilities($this->pdo);
    }

    /** @return array<string,mixed> */
    private function jsonBody(): array
    {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        return is_array($decoded) ? $decoded : $_POST;
    }
}
