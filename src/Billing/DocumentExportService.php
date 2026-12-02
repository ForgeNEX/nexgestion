<?php

require_once __DIR__ . '/DocumentTemplateSnapshot.php';

final class DocumentExportService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{filename:string,document:array<string,mixed>,business:array<string,mixed>,runtime:array<string,mixed>,lines:array<int,array<string,mixed>>,summary:array<string,mixed>}
     */
    public function build(string $type, int $id, int $groupId): array
    {
        $context = BillingDocumentContext::load($this->pdo);
        $business = (array) ($context['business'] ?? []);
        $runtime = (array) ($context['runtime'] ?? []);
        $verifactu = (array) ($context['verifactu'] ?? []);

        return match ($type) {
            'billing' => $this->buildBilling($id, $business, $runtime, $verifactu),
            'budget' => $this->buildBudget($id, $groupId, $business, $runtime),
            'expense' => $this->buildExpense($id, $groupId, $business, $runtime),
            default => throw new RuntimeException('Tipo de documento no válido.'),
        };
    }

    /** @param array<string,mixed> $business @param array<string,mixed> $runtime */
    private function buildBilling(int $id, array $business, array $runtime, array $verifactu): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM billing_invoices WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($invoice)) throw new RuntimeException('Documento fiscal no encontrado.');
        $payload = json_decode((string) ($invoice['payload_json'] ?? '{}'), true);
        $payload = is_array($payload) ? $payload : [];
        $snapshot = is_array($payload['template_snapshot'] ?? null) ? $payload['template_snapshot'] : [];
        $business = array_merge($business, is_array($snapshot['business'] ?? null) ? $snapshot['business'] : []);
        $runtime = array_merge($runtime, is_array($snapshot['runtime'] ?? null) ? $snapshot['runtime'] : []);
        $business['logo_render_src'] = (string) ($business['logo_data_uri'] ?? $business['logo_path'] ?? '');
        $lines = array_values(array_filter((array) ($payload['lines'] ?? []), 'is_array'));
        $isTest = strtolower((string) ($invoice['status'] ?? 'draft')) === 'test' || !empty($payload['test_document']);
        $documentNumber = (string) ($invoice['series_code'] ?? 'FAC') . '-' . (string) ($invoice['invoice_number'] ?? $id);

        return [
            'filename' => $this->filename(($isTest ? 'SIMULACION-' : '') . $documentNumber),
            'document' => [
                'doc_type' => (string) ($payload['doc_type'] ?? 'FACTURA'),
                'doc_type_label' => $isTest ? 'Simulación de factura' : (strtolower((string) ($invoice['status'] ?? 'draft')) === 'draft' ? 'Borrador' : (string) ($payload['doc_type_label'] ?? $payload['doc_type'] ?? 'Factura')),
                'series_code' => (string) ($invoice['series_code'] ?? 'FAC'),
                'invoice_number' => (string) ($invoice['invoice_number'] ?? $id),
                'issue_date' => (string) ($invoice['issue_date'] ?? ''),
                'due_date' => (string) ($payload['due_date'] ?? ''),
                'customer_name' => (string) ($invoice['customer_name'] ?? ''),
                'customer_tax_id' => (string) ($invoice['customer_tax_id'] ?? ''),
                'customer_address' => (string) ($payload['customer_address'] ?? ''),
                'customer_zip_code' => (string) ($payload['customer_zip_code'] ?? ''),
                'customer_city' => (string) ($payload['customer_city'] ?? ''),
                'customer_province' => (string) ($payload['customer_province'] ?? ''),
                'customer_country' => (string) ($payload['customer_country'] ?? 'España'),
                'description' => (string) ($invoice['description'] ?? ''),
                'notes' => (string) ($payload['notes'] ?? ''),
                'payment_method' => (string) ($payload['payment_method'] ?? 'Transferencia'),
                'tax_name' => (string) ($payload['tax_name'] ?? 'IVA'),
                'tax_rate' => (float) ($payload['tax_rate'] ?? 21),
                'irpf_name' => (string) ($payload['irpf_name'] ?? 'Sin IRPF'),
                'irpf_rate' => (float) ($payload['irpf_rate'] ?? 0),
                'fiscal_qr_url' => $isTest ? '' : (string) ($invoice['verifactu_qr_url'] ?? ''),
                'fiscal_hash' => $isTest ? '' : (string) ($invoice['verifactu_hash'] ?? ''),
                'fiscal_label' => $isTest ? 'ENTORNO DE PRUEBAS · SIN VALIDEZ FISCAL' : (!empty($verifactu['enabled']) ? 'VERI*FACTU' : 'Registro fiscal de prueba'),
                'is_test' => $isTest,
                'template_snapshot' => $snapshot,
            ],
            'business' => $business,
            'runtime' => $runtime,
            'lines' => $lines,
            'summary' => $this->summary(
                $lines,
                (array) [
                    'currency' => (string) ($invoice['currency'] ?? 'EUR'),
                    'tax_name' => (string) ($payload['tax_name'] ?? 'IVA'),
                    'tax_rate' => (float) ($payload['tax_rate'] ?? 21),
                    'irpf_name' => (string) ($payload['irpf_name'] ?? 'Sin IRPF'),
                    'irpf_rate' => (float) ($payload['irpf_rate'] ?? 0),
                    'base_amount' => (float) ($invoice['subtotal_amount'] ?? 0),
                    'tax_amount' => (float) ($invoice['tax_amount'] ?? 0),
                    'total_amount' => (float) ($invoice['total_amount'] ?? 0),
                ]
            ),
        ];
    }

    /** @param array<string,mixed> $business @param array<string,mixed> $runtime */
    private function buildBudget(int $id, int $groupId, array $business, array $runtime): array
    {
        $stmt = $this->pdo->prepare('SELECT b.*, c.name AS client_name, c.dni AS client_tax_id, c.address AS client_address, c.zip_code AS client_zip_code, c.city AS client_city, c.province AS client_province, c.country AS client_country, p.name AS prospect_name FROM core_budgets b LEFT JOIN clients c ON c.id = b.client_id LEFT JOIN prospects p ON p.id = b.prospect_id WHERE b.id = :id AND b.group_id = :group_id LIMIT 1');
        $stmt->execute([':id' => $id, ':group_id' => $groupId]);
        $budget = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($budget)) throw new RuntimeException('Presupuesto no encontrado.');
        $snapshot = DocumentTemplateSnapshot::decode($budget['template_snapshot_json'] ?? '');
        $business = array_merge($business, is_array($snapshot['business'] ?? null) ? $snapshot['business'] : []);
        $runtime = array_merge($runtime, is_array($snapshot['runtime'] ?? null) ? $snapshot['runtime'] : []);
        $business['logo_render_src'] = (string) ($business['logo_data_uri'] ?? $business['logo_path'] ?? '');
        $items = $this->pdo->prepare('SELECT concept, qty, unit_price, line_subtotal FROM core_budget_items WHERE budget_id = :id ORDER BY sort_order, id');
        $items->execute([':id' => $id]);
        $lines = array_map(static fn(array $line): array => ['description' => (string) $line['concept'], 'quantity' => (float) $line['qty'], 'unit_price' => (float) $line['unit_price'], 'line_total' => (float) $line['line_subtotal']], $items->fetchAll(PDO::FETCH_ASSOC) ?: []);
        $customer = trim((string) ($budget['client_name'] ?? $budget['prospect_name'] ?? ''));

        return [
            'filename' => $this->filename('PRE-' . $id),
            'document' => [
                'doc_type' => 'PRESUPUESTO', 'doc_type_label' => (string) ($budget['document_label'] ?? 'Presupuesto'), 'series_code' => 'PRE', 'invoice_number' => str_pad((string) $id, 4, '0', STR_PAD_LEFT), 'issue_date' => (string) ($budget['created_at'] ?? ''), 'due_date' => (string) ($budget['valid_until'] ?? ''), 'customer_name' => $customer, 'customer_tax_id' => (string) ($budget['client_tax_id'] ?? ''), 'customer_address' => (string) ($budget['client_address'] ?? ''), 'customer_zip_code' => (string) ($budget['client_zip_code'] ?? ''), 'customer_city' => (string) ($budget['client_city'] ?? ''), 'customer_province' => (string) ($budget['client_province'] ?? ''), 'customer_country' => (string) ($budget['client_country'] ?? ''), 'description' => '', 'notes' => (string) ($budget['footer_terms'] ?? ''), 'payment_method' => '', 'tax_name' => 'IVA', 'tax_rate' => 21, 'irpf_name' => 'IRPF', 'irpf_rate' => 0, 'template_snapshot' => $snapshot,
            ], 'business' => $business, 'runtime' => $runtime, 'lines' => $lines,
            'summary' => $this->summary($lines, [
                'currency' => (string) ($budget['currency'] ?? 'EUR'),
                'tax_name' => 'IVA',
                'tax_rate' => 21,
                'irpf_name' => 'IRPF',
                'irpf_rate' => 0,
            ]),
        ];
    }

    /** @param array<string,mixed> $business @param array<string,mixed> $runtime */
    private function buildExpense(int $id, int $groupId, array $business, array $runtime): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM core_expenses WHERE id = :id AND group_id = :group_id LIMIT 1');
        $stmt->execute([':id' => $id, ':group_id' => $groupId]);
        $expense = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($expense)) throw new RuntimeException('Gasto no encontrado.');
        $snapshot = DocumentTemplateSnapshot::decode($expense['template_snapshot_json'] ?? '');
        $business = array_merge($business, is_array($snapshot['business'] ?? null) ? $snapshot['business'] : []);
        $runtime = array_merge($runtime, is_array($snapshot['runtime'] ?? null) ? $snapshot['runtime'] : []);
        $business['logo_render_src'] = (string) ($business['logo_data_uri'] ?? $business['logo_path'] ?? '');
        $items = $this->pdo->prepare('SELECT title, category, amount, currency FROM core_expense_lines WHERE expense_id = :id ORDER BY position, id');
        $items->execute([':id' => $id]);
        $lines = array_map(static fn(array $line): array => ['description' => trim((string) $line['title'] . ((string) $line['category'] !== '' ? ' · ' . $line['category'] : '')), 'quantity' => 1, 'unit_price' => (float) $line['amount'], 'line_total' => (float) $line['amount']], $items->fetchAll(PDO::FETCH_ASSOC) ?: []);
        if ($lines === []) $lines[] = ['description' => (string) ($expense['title'] ?? 'Gasto'), 'quantity' => 1, 'unit_price' => (float) ($expense['amount'] ?? 0), 'line_total' => (float) ($expense['amount'] ?? 0)];

        return [
            'filename' => $this->filename('Gasto-' . $id),
            'document' => ['doc_type' => 'GASTO', 'doc_type_label' => 'Gasto', 'series_code' => 'GAS', 'invoice_number' => str_pad((string) $id, 4, '0', STR_PAD_LEFT), 'issue_date' => (string) ($expense['expense_date'] ?? ''), 'customer_name' => 'Gasto operativo', 'description' => (string) ($expense['description'] ?? ''), 'notes' => '', 'payment_method' => '', 'tax_name' => 'IVA', 'tax_rate' => 0, 'irpf_name' => 'IRPF', 'irpf_rate' => 0, 'template_snapshot' => $snapshot], 'business' => $business, 'runtime' => $runtime, 'lines' => $lines,
            'summary' => $this->summary($lines, ['currency' => (string) ($expense['currency'] ?? 'EUR'), 'tax_name' => 'IVA', 'tax_rate' => 0, 'irpf_name' => 'IRPF', 'irpf_rate' => 0]),
        ];
    }

    /** @param array<int,array<string,mixed>> $lines @param array<string,mixed> $document */
    private function summary(array $lines, array $document): array
    {
        $lineBase = array_reduce($lines, static fn(float $total, array $line): float => $total + (float) ($line['line_total'] ?? ((float) ($line['quantity'] ?? 0) * (float) ($line['unit_price'] ?? 0))), 0.0);
        $base = array_key_exists('base_amount', $document) && (float) $document['base_amount'] > 0 ? (float) $document['base_amount'] : $lineBase;
        $taxRate = (float) ($document['tax_rate'] ?? 0);
        $irpfRate = (float) ($document['irpf_rate'] ?? 0);
        $tax = array_key_exists('tax_amount', $document) && (float) $document['tax_amount'] > 0 ? (float) $document['tax_amount'] : round($base * ($taxRate / 100), 2);
        $irpf = round($base * ($irpfRate / 100), 2);
        $total = array_key_exists('total_amount', $document) && (float) $document['total_amount'] > 0 ? (float) $document['total_amount'] : round($base + $tax - $irpf, 2);

        return [
            'currency' => (string) ($document['currency'] ?? 'EUR'),
            'base_amount' => $base,
            'tax_name' => (string) ($document['tax_name'] ?? 'IVA'),
            'tax_rate' => $taxRate,
            'tax_amount' => $tax,
            'irpf_name' => (string) ($document['irpf_name'] ?? 'IRPF'),
            'irpf_rate' => $irpfRate,
            'irpf_amount' => $irpf,
            'total_amount' => $total,
        ];
    }

    private function filename(string $value): string
    {
        return (string) (preg_replace('/[^a-zA-Z0-9_-]+/', '-', $value) ?: 'documento') . '.pdf';
    }
}
