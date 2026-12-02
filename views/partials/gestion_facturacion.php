<?php
/**
 * Workspace inicial de facturación dentro de Gestión.
 * Fase 1: composer visual + borradores en billing_invoices.
 */

require_once __DIR__ . '/../../src/Billing/DocumentRenderer.php';
require_once __DIR__ . '/../../src/Billing/DocumentContext.php';
require_once __DIR__ . '/../../src/Pdf/PdfRenderer.php';
require_once __DIR__ . '/../../src/Billing/Verifactu/FiscalIdentityValidator.php';

use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

$billingFlash = null;
$billingErrors = [];
$billingLatest = [];
$billingListTotal = 0;
$billingTraceabilityRecords = [];
$billingTraceabilitySummary = [
    'records' => 0,
    'chains' => 0,
    'latest_at' => '',
];
$billingClients = [];
$billingClientIdByName = [];
$billingBusiness = [
    'name' => 'NEXGestion CRM',
    'legal_name' => 'NEXGestion CRM',
    'tax_id' => '',
    'email' => '',
    'phone' => '',
    'website' => '',
    'country' => 'España',
    'address' => '',
    'logo_path' => '',
    'logo_data_uri' => '',
];
$billingRuntime = [
    'series_code' => 'FRA',
    'initial_invoice_number' => '0001',
    'default_currency' => 'EUR',
    'default_template_key' => 'detailed',
    'document_type_defaults' => BillingDocumentContext::defaultDocumentTypeDefaults(),
    'tax_catalog' => BillingDocumentContext::defaultTaxCatalog(),
    'bank_iban' => '',
    'bank_holder' => '',
    'bank_bic' => '',
    'footer_note' => '',
];
$billingTotals = [
    'drafts' => 0,
    'issued' => 0,
    'submitted' => 0,
    'errors' => 0,
];
$billingStatusCountMap = [
    'draft' => 0,
    'issued' => 0,
    'submitted' => 0,
    'error' => 0,
];
$billingFiscalCountMap = [
    'draft' => 0,
    'ready' => 0,
    'submitted' => 0,
    'error' => 0,
];
$billingIssuedAmountTotal = 0.0;
$billingPendingAmountTotal = 0.0;
$billingLatestIssuedAt = '';
$billingDashboardStatusChartConfig = [];
$billingDashboardFiscalChartConfig = [];
$billingVerifactuConfig = app_verifactu()->getConfig();
$billingIsTestEnvironment = (string) ($billingVerifactuConfig['environment'] ?? 'test') === 'test';
$billingId = (int) ($_GET['billing_id'] ?? 0);
$billingForm = [
    'doc_type' => 'FACTURA',
    'series_code' => 'FRA',
    'invoice_number' => '',
    'issue_date' => date('Y-m-d'),
    'operation_date' => date('Y-m-d'),
    'due_date' => '',
    'customer_name' => '',
    'customer_tax_id' => '',
    'customer_email' => '',
    'customer_address' => '',
    'customer_zip_code' => '',
    'customer_city' => '',
    'customer_province' => '',
    'customer_country' => 'España',
    'description' => '',
    'notes' => '',
    'payment_method' => 'Transferencia',
    'currency' => 'EUR',
    'template_key' => 'detailed',
    'tax_key' => 'iva_21',
    'tax_rate' => '21.00',
    'irpf_key' => 'irpf_0',
    'irpf_rate' => '0.00',
    'lines_json' => json_encode([[
        'description' => '',
        'quantity' => 1,
        'unit_price' => '0.00',
    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
];

$billingNormalizeAmount = static function ($value): float {
    if (is_string($value)) {
        $value = str_replace(['€', ' '], '', $value);
        $value = str_replace(',', '.', $value);
    }
    return round((float) $value, 2);
};

$billingFormatAmount = static function (float $value): string {
    return number_format($value, 2, '.', '');
};

$billingInferClientType = static function (string $taxId): string {
    $normalized = strtoupper(trim($taxId));
    if ($normalized === '') {
        return 'persona';
    }
    $first = mb_substr($normalized, 0, 1);
    if (preg_match('/^[A-W]$/', $first) === 1 && !in_array($first, ['X', 'Y', 'Z'], true)) {
        return 'empresa';
    }
    return 'persona';
};

$billingResolveDraftSeriesCode = static function (string $docType, array $docConfig = []): string {
    $docType = strtoupper(trim($docType));
    $officialSeries = strtoupper(trim((string) ($docConfig['series_code'] ?? '')));
    if ($officialSeries === '') {
        $officialSeries = match ($docType) {
            'ALBARAN' => 'ALB',
            'RECTIFICATIVA' => 'REC',
            'FACTURA PROFORMA' => 'PRO',
            'PRESUPUESTO' => 'PRE',
            default => 'FRA',
        };
    }
    return 'BO-' . $officialSeries;
};

$billingNextInvoiceNumber = static function (PDO $pdo, string $seriesCode, string $initialInvoiceNumber = '0001'): string {
    $seriesCode = trim($seriesCode) !== '' ? trim($seriesCode) : 'A';
    $initialInvoiceNumber = trim($initialInvoiceNumber) !== '' ? trim($initialInvoiceNumber) : '0001';
    $stmt = $pdo->prepare("SELECT invoice_number FROM billing_invoices WHERE series_code = :series_code AND status = 'issued' ORDER BY id DESC LIMIT 1");
    $stmt->execute([':series_code' => $seriesCode]);
    $raw = trim((string) ($stmt->fetchColumn() ?: ''));
    if ($raw === '') {
        return $initialInvoiceNumber;
    }
    if ($raw !== '' && preg_match('/(\d+)$/', $raw, $matches)) {
        $next = ((int) $matches[1]) + 1;
        return str_pad((string) $next, max(4, strlen($matches[1]), strlen($initialInvoiceNumber)), '0', STR_PAD_LEFT);
    }
    return $initialInvoiceNumber;
};

$billingNextDraftNumber = static function (PDO $pdo, string $draftSeriesCode, string $initialDraftNumber = '0001'): string {
    $draftSeriesCode = trim($draftSeriesCode) !== '' ? trim($draftSeriesCode) : 'BO-FRA';
    $initialDraftNumber = trim($initialDraftNumber) !== '' ? trim($initialDraftNumber) : '0001';
    $stmt = $pdo->prepare("SELECT invoice_number FROM billing_invoices WHERE series_code = :series_code AND status = 'draft' ORDER BY id DESC LIMIT 1");
    $stmt->execute([':series_code' => $draftSeriesCode]);
    $raw = trim((string) ($stmt->fetchColumn() ?: ''));
    if ($raw === '') {
        return $initialDraftNumber;
    }
    if ($raw !== '' && preg_match('/(\d+)$/', $raw, $matches)) {
        $next = ((int) $matches[1]) + 1;
        return str_pad((string) $next, max(4, strlen($matches[1]), strlen($initialDraftNumber)), '0', STR_PAD_LEFT);
    }
    return $initialDraftNumber;
};

$billingDocumentContext = BillingDocumentContext::load($pdo);
$billingBusiness = array_merge($billingBusiness, (array) ($billingDocumentContext['business'] ?? []));
$billingRuntime = array_merge($billingRuntime, (array) ($billingDocumentContext['runtime'] ?? []));
$billingDatabaseDriver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
$billingInvoicesHaveUpdatedAt = function_exists('column_exists')
    ? column_exists($pdo, $billingDatabaseDriver, 'billing_invoices', 'updated_at')
    : false;
$billingVerifactuConfig = (array) ($billingDocumentContext['verifactu'] ?? []);

$billingDocumentTypeDefaults = is_array($billingRuntime['document_type_defaults'] ?? null)
    ? $billingRuntime['document_type_defaults']
    : BillingDocumentContext::defaultDocumentTypeDefaults();
$billingTaxCatalog = is_array($billingRuntime['tax_catalog'] ?? null)
    ? array_values($billingRuntime['tax_catalog'])
    : BillingDocumentContext::defaultTaxCatalog();
$billingAllowedDocTypes = array_keys($billingDocumentTypeDefaults);
$billingDocTypeLabel = static function (string $docType) use ($billingDocumentTypeDefaults): string {
    return (string) ($billingDocumentTypeDefaults[$docType]['label'] ?? $docType);
};
$billingResolveDocTypeConfig = static function (string $docType) use ($billingDocumentTypeDefaults): array {
    return (array) ($billingDocumentTypeDefaults[$docType] ?? $billingDocumentTypeDefaults['FACTURA'] ?? [
        'label' => 'Factura',
        'series_code' => 'FRA',
        'start_number' => '0001',
    ]);
};
$billingResolveTaxOptions = static function (string $taxType) use ($billingTaxCatalog): array {
    return array_values(array_filter($billingTaxCatalog, static fn (array $row): bool => strtoupper((string) ($row['type'] ?? '')) === strtoupper($taxType)));
};
$billingFindTaxOptionByKey = static function (string $taxType, string $key) use ($billingResolveTaxOptions): array {
    $options = $billingResolveTaxOptions($taxType);
    foreach ($options as $option) {
        if ((string) ($option['key'] ?? '') === $key) {
            return $option;
        }
    }
    return $options[0] ?? [];
};
$billingResolveDefaultTax = static function (string $taxType) use ($billingResolveTaxOptions): array {
    $options = $billingResolveTaxOptions($taxType);
    foreach ($options as $option) {
        if (!empty($option['is_default'])) {
            return $option;
        }
    }
    return $options[0] ?? ['key' => strtolower($taxType) . '_0', 'name' => 'Sin ' . strtoupper($taxType), 'type' => strtoupper($taxType), 'rate' => 0.0, 'is_default' => true];
};
$billingIvaOptions = $billingResolveTaxOptions('IVA');
$billingIrpfOptions = $billingResolveTaxOptions('IRPF');
$billingDefaultIva = $billingResolveDefaultTax('IVA');
$billingDefaultIrpf = $billingResolveDefaultTax('IRPF');
$billingInitialDocConfig = $billingResolveDocTypeConfig((string) $billingForm['doc_type']);
$billingRuntime['series_code'] = (string) ($billingInitialDocConfig['series_code'] ?? $billingRuntime['series_code']);
$billingRuntime['initial_invoice_number'] = (string) ($billingInitialDocConfig['start_number'] ?? $billingRuntime['initial_invoice_number']);
$billingForm['series_code'] = $billingRuntime['series_code'];
$billingForm['currency'] = $billingRuntime['default_currency'];
$billingForm['template_key'] = $billingRuntime['default_template_key'];
$billingForm['tax_key'] = (string) ($billingDefaultIva['key'] ?? 'iva_21');
$billingForm['tax_rate'] = number_format((float) ($billingDefaultIva['rate'] ?? 21), 2, '.', '');
$billingForm['irpf_key'] = (string) ($billingDefaultIrpf['key'] ?? 'irpf_0');
$billingForm['irpf_rate'] = number_format((float) ($billingDefaultIrpf['rate'] ?? 0), 2, '.', '');
$billingForm['series_code'] = $billingResolveDraftSeriesCode((string) $billingForm['doc_type'], $billingInitialDocConfig);

$billingBusinessIdentity = trim((string) ($billingBusiness['legal_name'] !== '' ? $billingBusiness['legal_name'] : $billingBusiness['name']));
$billingBusinessPrimaryAddress = trim((string) ($billingBusiness['address'] ?? ''));
$billingBusinessContactBits = array_values(array_filter([
    trim((string) ($billingBusiness['tax_id'] ?? '')) !== '' ? 'NIF ' . trim((string) $billingBusiness['tax_id']) : '',
    trim((string) ($billingBusiness['email'] ?? '')),
    trim((string) ($billingBusiness['phone'] ?? '')),
    trim((string) ($billingBusiness['website'] ?? '')),
], static fn ($value): bool => trim((string) $value) !== ''));
$billingHasGovernedIssuerData = $billingBusinessIdentity !== '' || $billingBusinessPrimaryAddress !== '' || $billingBusinessContactBits !== [];
$billingIssuerMonogram = 'NG';
if ($billingBusinessIdentity !== '') {
    $billingIssuerMonogram = mb_strtoupper(mb_substr($billingBusinessIdentity, 0, 1));
}

$billingAction = (string) ($_POST['_action'] ?? '');
$billingFiscalSetupError = null;
try {
    \App\Billing\Verifactu\FiscalIdentityValidator::assertIssuerConfiguration(app_verifactu()->getConfig());
} catch (Throwable $e) {
    $billingFiscalSetupError = $e->getMessage();
}
$billingViewModeRaw = strtolower(trim((string) ($_GET['mode'] ?? '')));
$billingViewMode = in_array($billingViewModeRaw, ['dashboard', 'list', 'composer', 'traceability'], true) ? $billingViewModeRaw : 'list';
// MD4-400: Facturación deja de tener un panel de dashboard dedicado
// (`billing_dashboard` v2, 10 widgets GridStack). `mode=dashboard`, un `mode`
// vacío o cualquier otro valor son aliases compatibles que aterrizan en
// `list` sin perder el resto de la URL (`billing_status`, `billing_fiscal`,
// `search`, `sort`, `page` y `per_page` se siguen leyendo abajo). `composer`
// y `traceability` siguen siendo modos operativos reales.
if ($billingViewMode === 'dashboard') {
    $billingViewMode = 'list';
}
$billingListStatusFilter = strtolower(trim((string) ($_GET['billing_status'] ?? 'all')));
$billingListStatusFilter = in_array($billingListStatusFilter, ['all', 'draft', 'issued'], true) ? $billingListStatusFilter : 'all';
$billingListFiscalFilter = strtolower(trim((string) ($_GET['billing_fiscal'] ?? 'all')));
$billingListFiscalFilter = in_array($billingListFiscalFilter, ['all', 'draft', 'ready', 'submitted', 'error'], true) ? $billingListFiscalFilter : 'all';
$billingListSearch = trim((string) ($_GET['search'] ?? ''));
$billingListSortOptions = [
    'id_desc' => 'recientes',
    'id_asc' => 'antiguos',
    'total_desc' => 'mayor importe',
    'total_asc' => 'menor importe',
    'date_desc' => 'fecha descendente',
    'date_asc' => 'fecha ascendente',
];
$billingListSort = strtolower(trim((string) ($_GET['sort'] ?? 'id_desc')));
if (!array_key_exists($billingListSort, $billingListSortOptions)) {
    $billingListSort = 'id_desc';
}
$billingListPerPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($billingListPerPage, [10, 25, 50, 100], true)) {
    $billingListPerPage = 25;
}
$billingListPage = max(1, (int) ($_GET['page'] ?? 1));
$billingDownloadDraftId = (int) ($_GET['download_billing_draft'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'issue_billing_draft') {
    $targetInvoiceId = (int) ($_POST['target_invoice_id'] ?? 0);
    try {
        $result = app_verifactu()->issueDraft($targetInvoiceId);
        $billingFlash = [
            'ok' => (bool) ($result['ok'] ?? false),
            'msg' => !empty($result['ok'])
                ? (!empty($result['test'])
                    ? 'Simulación TST creada. No tiene validez fiscal, no reserva serie oficial y no se ha enviado a la AEAT.'
                    : (!empty($result['queued'])
                        ? 'Documento fiscal emitido, encadenado y encolado para entrega segura a AEAT.'
                        : 'Documento fiscal emitido y encadenado. ' . (!empty($result['queue_error']) ? 'No se ha encolado todavía: ' . (string) $result['queue_error'] : 'Pendiente de encolar para AEAT.')))
                : 'No se pudo emitir el borrador: ' . (string) ($result['error'] ?? 'Error desconocido.'),
        ];
        $billingId = 0;
        $billingViewMode = 'list';
        header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=list');
    } catch (Throwable $e) {
        $billingFlash = [
            'ok' => false,
            'msg' => 'No se pudo emitir el borrador: ' . $e->getMessage(),
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'create_billing_rectification') {
    $targetInvoiceId = (int) ($_POST['target_invoice_id'] ?? 0);
    $result = app_verifactu()->createRectificationDraft($targetInvoiceId, isset($current_user_id) ? (int) $current_user_id : null);
    if (!empty($result['ok'])) {
        $billingId = (int) ($result['invoice_id'] ?? 0);
        $billingViewMode = 'composer';
        $billingFlash = ['ok' => true, 'msg' => 'Borrador rectificativo creado. Revisa el abono, conserva el enlace a la original y emítelo cuando sea correcto.'];
        header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=composer&billing_id=' . $billingId);
    } else {
        $billingFlash = ['ok' => false, 'msg' => 'No se pudo crear la rectificativa: ' . (string) ($result['error'] ?? 'Error desconocido.')];
        $billingViewMode = 'list';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'cancel_billing_invoice') {
    $targetInvoiceId = (int) ($_POST['target_invoice_id'] ?? 0);
    $result = app_verifactu()->cancelIssuedInvoice($targetInvoiceId, isset($current_user_id) ? (int) $current_user_id : null);
    $billingFlash = [
        'ok' => (bool) ($result['ok'] ?? false),
        'msg' => !empty($result['ok'])
            ? 'Registro de anulación generado y encadenado. La factura original se conserva intacta; la entrega a AEAT queda pendiente de la cola fiscal.'
            : 'No se pudo generar la anulación fiscal: ' . (string) ($result['error'] ?? 'Error desconocido.'),
    ];
    $billingId = 0;
    $billingViewMode = 'list';
    header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=list');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'submit_billing_cancellation') {
    $cancellationId = (int) ($_POST['cancellation_id'] ?? 0);
    $result = app_verifactu()->queueCancellationSubmission($cancellationId);
    $billingFlash = [
        'ok' => (bool) ($result['ok'] ?? false),
        'msg' => !empty($result['ok'])
            ? (!empty($result['already_queued']) ? 'La anulación fiscal ya está en cola o fue aceptada.' : 'Anulación fiscal encolada para entrega segura a AEAT.')
            : 'No se pudo encolar la anulación fiscal: ' . (string) ($result['error'] ?? 'Error desconocido.'),
    ];
    $billingId = 0;
    $billingViewMode = 'list';
    header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=list');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'submit_billing_invoice') {
    $targetInvoiceId = (int) ($_POST['target_invoice_id'] ?? 0);
    try {
        $result = app_verifactu()->queueInvoiceSubmission($targetInvoiceId);
        $billingFlash = [
            'ok' => (bool) ($result['ok'] ?? false),
            'msg' => !empty($result['ok'])
                ? (!empty($result['already_queued']) ? 'El envío fiscal ya está en cola o fue aceptado previamente.' : 'Documento encolado para envío seguro a AEAT.')
                : 'No se pudo encolar el envío a AEAT: ' . (string) ($result['error'] ?? 'Error desconocido.'),
        ];
        $billingId = 0;
        $billingViewMode = 'list';
        header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=list');
    } catch (Throwable $e) {
        $billingFlash = [
            'ok' => false,
            'msg' => 'No se pudo encolar el envío a AEAT: ' . $e->getMessage(),
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'delete_local_issued_billing_invoice') {
    $targetInvoiceId = (int) ($_POST['target_invoice_id'] ?? 0);
    $result = app_verifactu()->deleteLocalIssuedInvoice($targetInvoiceId);
    $billingFlash = [
        'ok' => (bool) ($result['ok'] ?? false),
        'msg' => !empty($result['ok'])
            ? (!empty($result['test']) ? 'Simulación local eliminada. No existía numeración fiscal que revertir.' : 'Última factura local revertida y contador de serie actualizado.')
            : 'No se pudo revertir la factura local: ' . (string) ($result['error'] ?? 'Error desconocido.'),
    ];
    $billingId = 0;
    $billingViewMode = 'list';
    header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=list');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'delete_billing_draft') {
    $targetInvoiceId = (int) ($_POST['target_invoice_id'] ?? 0);
    try {
        if ($targetInvoiceId <= 0) {
            throw new RuntimeException('No se indicó ningún borrador válido.');
        }

        $pdo->beginTransaction();
        $draftStmt = $pdo->prepare('SELECT id, status, series_code, invoice_number FROM billing_invoices WHERE id = :id LIMIT 1');
        $draftStmt->execute([':id' => $targetInvoiceId]);
        $draftRow = $draftStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$draftRow) {
            throw new RuntimeException('El borrador indicado ya no existe.');
        }

        if (strtolower((string) ($draftRow['status'] ?? 'draft')) !== 'draft') {
            throw new RuntimeException('Solo se pueden eliminar documentos en estado borrador.');
        }

        $deleteBreakdownsStmt = $pdo->prepare('DELETE FROM billing_invoice_breakdowns WHERE invoice_id = :invoice_id');
        $deleteBreakdownsStmt->execute([':invoice_id' => $targetInvoiceId]);

        $deleteInvoiceStmt = $pdo->prepare('DELETE FROM billing_invoices WHERE id = :id');
        $deleteInvoiceStmt->execute([':id' => $targetInvoiceId]);

        $pdo->commit();

        $billingId = 0;
        $billingViewMode = 'list';
        header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=list');
        $billingFlash = [
            'ok' => true,
            'msg' => 'Borrador fiscal eliminado: ' . (string) ($draftRow['series_code'] ?? 'BO') . '-' . (string) ($draftRow['invoice_number'] ?? '') . '.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $billingFlash = [
            'ok' => false,
            'msg' => 'No se pudo eliminar el borrador: ' . $e->getMessage(),
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $billingAction === 'save_billing_draft') {
    $billingViewMode = 'composer';
    $billingId = (int) ($_POST['billing_id'] ?? $billingId);
    $requestedDocType = strtoupper(trim((string) ($_POST['doc_type'] ?? 'FACTURA')));
    if (!in_array($requestedDocType, $billingAllowedDocTypes, true)) {
        $requestedDocType = 'FACTURA';
    }
    $billingSelectedDocConfig = $billingResolveDocTypeConfig($requestedDocType);
    $billingSelectedIva = $billingDefaultIva;
    foreach ($billingIvaOptions as $option) {
        if ((string) ($option['key'] ?? '') === (string) ($_POST['tax_key'] ?? '')) {
            $billingSelectedIva = $option;
            break;
        }
    }
    $billingSelectedIrpf = $billingDefaultIrpf;
    foreach ($billingIrpfOptions as $option) {
        if ((string) ($option['key'] ?? '') === (string) ($_POST['irpf_key'] ?? '')) {
            $billingSelectedIrpf = $option;
            break;
        }
    }
    $billingForm = array_merge($billingForm, [
        'doc_type' => $requestedDocType,
        'series_code' => $billingResolveDraftSeriesCode($requestedDocType, $billingSelectedDocConfig),
        'invoice_number' => trim((string) ($_POST['invoice_number'] ?? '')),
        'issue_date' => trim((string) ($_POST['issue_date'] ?? date('Y-m-d'))),
        'operation_date' => trim((string) ($_POST['issue_date'] ?? date('Y-m-d'))),
        'due_date' => trim((string) ($_POST['due_date'] ?? '')),
        'customer_name' => trim((string) ($_POST['customer_name'] ?? '')),
        'customer_tax_id' => trim((string) ($_POST['customer_tax_id'] ?? '')),
        'customer_address' => trim((string) ($_POST['customer_address'] ?? '')),
        'customer_zip_code' => trim((string) ($_POST['customer_zip_code'] ?? '')),
        'customer_city' => trim((string) ($_POST['customer_city'] ?? '')),
        'customer_province' => trim((string) ($_POST['customer_province'] ?? '')),
        'customer_country' => trim((string) ($_POST['customer_country'] ?? 'España')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'notes' => trim((string) ($_POST['notes'] ?? '')),
        'payment_method' => trim((string) ($_POST['payment_method'] ?? 'Transferencia')),
        'currency' => strtoupper((string) $billingRuntime['default_currency']),
        'template_key' => in_array((string) $billingRuntime['default_template_key'], ['detailed', 'hero'], true) ? (string) $billingRuntime['default_template_key'] : 'detailed',
        'tax_key' => (string) ($billingSelectedIva['key'] ?? 'iva_21'),
        'tax_rate' => number_format((float) ($billingSelectedIva['rate'] ?? 21), 2, '.', ''),
        'irpf_key' => (string) ($billingSelectedIrpf['key'] ?? 'irpf_0'),
        'irpf_rate' => number_format((float) ($billingSelectedIrpf['rate'] ?? 0), 2, '.', ''),
        'lines_json' => (string) ($_POST['lines_json'] ?? '[]'),
    ]);

    if (!in_array($billingForm['doc_type'], $billingAllowedDocTypes, true)) {
        $billingForm['doc_type'] = 'FACTURA';
    }
    $billingSelectedDocConfig = $billingResolveDocTypeConfig((string) $billingForm['doc_type']);
    $billingForm['series_code'] = $billingResolveDraftSeriesCode((string) $billingForm['doc_type'], $billingSelectedDocConfig);
    if ($billingForm['invoice_number'] === '') {
        $billingForm['invoice_number'] = $billingNextDraftNumber($pdo, $billingForm['series_code'], '0001');
    }

    $lines = json_decode($billingForm['lines_json'], true);
    if (!is_array($lines)) {
        $lines = [];
    }
    $lines = array_values(array_filter(array_map(static function ($row) use ($billingNormalizeAmount) {
        if (!is_array($row)) {
            return null;
        }
        $description = trim((string) ($row['description'] ?? ''));
        $quantity = max(0.01, (float) ($row['quantity'] ?? 1));
        $unitPrice = $billingNormalizeAmount($row['unit_price'] ?? '0.00');
        $isRectificationDraft = $requestedDocType === 'RECTIFICATIVA';
        if ($description === '' || ($isRectificationDraft ? $unitPrice == 0.0 : $unitPrice <= 0)) {
            return null;
        }
        return [
            'description' => $description !== '' ? $description : 'Concepto sin título',
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => round($quantity * $unitPrice, 2),
        ];
    }, $lines), static fn($row) => is_array($row)));

    if ($billingForm['description'] === '' && $lines !== []) {
        $billingForm['description'] = (string) ($lines[0]['description'] ?? '');
    }

    if ($billingForm['customer_name'] === '') {
        $billingErrors[] = 'El cliente o razón social es obligatorio.';
    }
    if ($lines === []) {
        $billingErrors[] = 'Añade al menos una línea con importe.';
    }
    $submittedTaxRate = $billingNormalizeAmount($billingForm['tax_rate'] ?? '21.00');
    $submittedIrpfRate = $billingNormalizeAmount($billingForm['irpf_rate'] ?? '0.00');
    if ($submittedTaxRate < 0 || $submittedTaxRate > 100) {
        $billingErrors[] = 'El porcentaje de IVA debe estar entre 0 y 100.';
    }
    if ($submittedIrpfRate < 0 || $submittedIrpfRate > 100) {
        $billingErrors[] = 'El porcentaje de IRPF debe estar entre 0 y 100.';
    }

    if ($billingErrors === []) {
        $taxRate = $billingNormalizeAmount($billingForm['tax_rate'] ?? '21.00');
        $irpfRate = $billingNormalizeAmount($billingForm['irpf_rate'] ?? '0.00');
        $subtotalAmount = 0.0;
        foreach ($lines as $line) {
            $subtotalAmount += (float) ($line['line_total'] ?? 0);
        }
        $subtotalAmount = round($subtotalAmount, 2);
        $taxAmount = round($subtotalAmount * ($taxRate / 100), 2);
        $irpfAmount = round($subtotalAmount * ($irpfRate / 100), 2);
        $totalAmount = round($subtotalAmount + $taxAmount - $irpfAmount, 2);
        $templateSnapshot = DocumentTemplateCatalog::snapshot((string) $billingForm['template_key'], $billingBusiness, $billingRuntime);
        $billingExistingPayload = [];
        if ($billingId > 0) {
            $existingTemplateStmt = $pdo->prepare('SELECT payload_json FROM billing_invoices WHERE id = :id LIMIT 1');
            $existingTemplateStmt->execute([':id' => $billingId]);
            $existingTemplatePayload = json_decode((string) $existingTemplateStmt->fetchColumn(), true);
            if (is_array($existingTemplatePayload)) {
                $billingExistingPayload = $existingTemplatePayload;
            }
            if (is_array($existingTemplatePayload) && is_array($existingTemplatePayload['template_snapshot'] ?? null)) {
                $templateSnapshot = $existingTemplatePayload['template_snapshot'];
                $billingForm['template_key'] = (string) ($templateSnapshot['key'] ?? $billingForm['template_key']);
            }
        }
        $payload = array_merge($billingExistingPayload, [
            'doc_type' => $billingForm['doc_type'],
            'official_series_code' => (string) ($billingSelectedDocConfig['series_code'] ?? $billingRuntime['series_code']),
            'official_start_number' => (string) ($billingSelectedDocConfig['start_number'] ?? $billingRuntime['initial_invoice_number']),
            'customer_address' => $billingForm['customer_address'],
            'customer_zip_code' => $billingForm['customer_zip_code'],
            'customer_city' => $billingForm['customer_city'],
            'customer_province' => $billingForm['customer_province'],
            'customer_country' => $billingForm['customer_country'],
            'notes' => $billingForm['notes'],
            'due_date' => $billingForm['due_date'],
            'payment_method' => $billingForm['payment_method'],
            'template_key' => $billingForm['template_key'],
            'template_snapshot' => $templateSnapshot,
            'lines' => $lines,
            'doc_type_label' => $billingDocTypeLabel((string) $billingForm['doc_type']),
            'tax_key' => $billingForm['tax_key'],
            'tax_name' => (string) ($billingSelectedIva['name'] ?? 'IVA'),
            'tax_rate' => $taxRate,
            'irpf_key' => $billingForm['irpf_key'],
            'irpf_name' => (string) ($billingSelectedIrpf['name'] ?? 'Sin IRPF'),
            'irpf_rate' => $irpfRate,
            'irpf_amount' => $irpfAmount,
        ]);
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payloadJson === false) {
            $payloadJson = '{}';
        }

        try {
            $pdo->beginTransaction();
            if ($billingForm['customer_tax_id'] !== '') {
                $existingClientStmt = $pdo->prepare('SELECT id FROM clients WHERE UPPER(TRIM(COALESCE(dni, ""))) = UPPER(TRIM(:dni)) LIMIT 1');
                $existingClientStmt->execute([':dni' => $billingForm['customer_tax_id']]);
                $existingClientId = (int) ($existingClientStmt->fetchColumn() ?: 0);
                if ($existingClientId <= 0) {
                    $createClientStmt = $pdo->prepare('
                        INSERT INTO clients (
                            name, client_type, lifecycle_stage, dni, address, zip_code, city, province, country, email, created_at, updated_at
                        ) VALUES (
                            :name, :client_type, :lifecycle_stage, :dni, :address, :zip_code, :city, :province, :country, :email, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                        )
                    ');
                    $createClientStmt->execute([
                        ':name' => $billingForm['customer_name'],
                        ':client_type' => $billingInferClientType((string) $billingForm['customer_tax_id']),
                        ':lifecycle_stage' => 'cliente',
                        ':dni' => $billingForm['customer_tax_id'],
                        ':address' => $billingForm['customer_address'] !== '' ? $billingForm['customer_address'] : null,
                        ':zip_code' => $billingForm['customer_zip_code'] !== '' ? $billingForm['customer_zip_code'] : null,
                        ':city' => $billingForm['customer_city'] !== '' ? $billingForm['customer_city'] : null,
                        ':province' => $billingForm['customer_province'] !== '' ? $billingForm['customer_province'] : null,
                        ':country' => trim((string) ($billingForm['customer_country'] ?? '')) !== '' ? trim((string) $billingForm['customer_country']) : 'España',
                        ':email' => null,
                    ]);
                }
            }
            if ($billingId > 0) {
                $existingStmt = $pdo->prepare('SELECT id, status FROM billing_invoices WHERE id = :id LIMIT 1');
                $existingStmt->execute([':id' => $billingId]);
                $existingInvoice = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if (!$existingInvoice) {
                    throw new RuntimeException('El borrador indicado ya no existe.');
                }
                if (strtolower((string) ($existingInvoice['status'] ?? 'draft')) !== 'draft') {
                    throw new RuntimeException('Solo se pueden editar documentos en estado borrador.');
                }

                $updateInvoice = $pdo->prepare('
                    UPDATE billing_invoices
                    SET
                        series_code = :series_code,
                        invoice_number = :invoice_number,
                        issue_date = :issue_date,
                        operation_date = :operation_date,
                        currency = :currency,
                        customer_name = :customer_name,
                        customer_tax_id = :customer_tax_id,
                        description = :description,
                        subtotal_amount = :subtotal_amount,
                        tax_amount = :tax_amount,
                        total_amount = :total_amount,
                        payload_json = :payload_json' . ($billingInvoicesHaveUpdatedAt ? ', updated_at = CURRENT_TIMESTAMP' : '') . '
                    WHERE id = :id
                ');
                $updateInvoice->execute([
                    ':series_code' => $billingForm['series_code'],
                    ':invoice_number' => $billingForm['invoice_number'],
                    ':issue_date' => $billingForm['issue_date'],
                    ':operation_date' => $billingForm['operation_date'],
                    ':currency' => $billingForm['currency'],
                    ':customer_name' => $billingForm['customer_name'],
                    ':customer_tax_id' => $billingForm['customer_tax_id'] !== '' ? $billingForm['customer_tax_id'] : null,
                    ':description' => $billingForm['description'],
                    ':subtotal_amount' => $billingFormatAmount($subtotalAmount),
                    ':tax_amount' => $billingFormatAmount($taxAmount),
                    ':total_amount' => $billingFormatAmount($totalAmount),
                    ':payload_json' => $payloadJson,
                    ':id' => $billingId,
                ]);
                $invoiceId = $billingId;
                $deleteBreakdowns = $pdo->prepare('DELETE FROM billing_invoice_breakdowns WHERE invoice_id = :invoice_id');
                $deleteBreakdowns->execute([':invoice_id' => $invoiceId]);
            } else {
                $insertInvoice = $pdo->prepare('
                    INSERT INTO billing_invoices (
                        source_module, source_ref, series_code, invoice_number, issue_date, operation_date, currency, status,
                        customer_name, customer_tax_id, description, subtotal_amount, tax_amount, total_amount, payload_json,
                        verifactu_status, created_by_user_id, created_at' . ($billingInvoicesHaveUpdatedAt ? ', updated_at' : '') . '
                    ) VALUES (
                        :source_module, :source_ref, :series_code, :invoice_number, :issue_date, :operation_date, :currency, :status,
                        :customer_name, :customer_tax_id, :description, :subtotal_amount, :tax_amount, :total_amount, :payload_json,
                        :verifactu_status, :created_by_user_id, CURRENT_TIMESTAMP' . ($billingInvoicesHaveUpdatedAt ? ', CURRENT_TIMESTAMP' : '') . '
                    )
                ');
                $insertInvoice->execute([
                    ':source_module' => 'crm_core',
                    ':source_ref' => null,
                    ':series_code' => $billingForm['series_code'],
                    ':invoice_number' => $billingForm['invoice_number'],
                    ':issue_date' => $billingForm['issue_date'],
                    ':operation_date' => $billingForm['operation_date'],
                    ':currency' => $billingForm['currency'],
                    ':status' => 'draft',
                    ':customer_name' => $billingForm['customer_name'],
                    ':customer_tax_id' => $billingForm['customer_tax_id'] !== '' ? $billingForm['customer_tax_id'] : null,
                    ':description' => $billingForm['description'],
                    ':subtotal_amount' => $billingFormatAmount($subtotalAmount),
                    ':tax_amount' => $billingFormatAmount($taxAmount),
                    ':total_amount' => $billingFormatAmount($totalAmount),
                    ':payload_json' => $payloadJson,
                    ':verifactu_status' => 'draft',
                    ':created_by_user_id' => isset($current_user_id) ? (int) $current_user_id : null,
                ]);
                $invoiceId = (int) $pdo->lastInsertId();
            }

            $insertBreakdown = $pdo->prepare('
                INSERT INTO billing_invoice_breakdowns (
                    invoice_id, tax_type, operation_type, tax_rate, base_amount, tax_amount, surcharge_amount, created_at
                ) VALUES (
                    :invoice_id, :tax_type, :operation_type, :tax_rate, :base_amount, :tax_amount, :surcharge_amount, CURRENT_TIMESTAMP
                )
            ');
            $insertBreakdown->execute([
                ':invoice_id' => $invoiceId,
                ':tax_type' => 'IVA',
                ':operation_type' => 'S1',
                ':tax_rate' => $billingFormatAmount($taxRate),
                ':base_amount' => $billingFormatAmount($subtotalAmount),
                ':tax_amount' => $billingFormatAmount($taxAmount),
                ':surcharge_amount' => null,
            ]);
            if ($irpfRate > 0) {
                $insertBreakdown->execute([
                    ':invoice_id' => $invoiceId,
                    ':tax_type' => 'IRPF',
                    ':operation_type' => 'RET',
                    ':tax_rate' => $billingFormatAmount($irpfRate),
                    ':base_amount' => $billingFormatAmount($subtotalAmount),
                    ':tax_amount' => $billingFormatAmount($irpfAmount),
                    ':surcharge_amount' => null,
                ]);
            }
            $pdo->commit();

            $billingFlash = [
                'ok' => true,
                'msg' => ($billingId > 0 ? 'Borrador fiscal actualizado como ' : 'Borrador fiscal guardado como ') . $billingDocTypeLabel((string) $billingForm['doc_type']) . ' ' . $billingForm['series_code'] . '-' . $billingForm['invoice_number'] . '.',
            ];
            $billingId = 0;
            $billingViewMode = 'list';
            header('HX-Push-Url: admin.php?view=gestion&section=facturacion&mode=list');
            $billingForm['invoice_number'] = $billingNextDraftNumber($pdo, $billingForm['series_code'], '0001');
            $billingForm['customer_name'] = '';
            $billingForm['customer_tax_id'] = '';
            $billingForm['customer_email'] = '';
            $billingForm['customer_address'] = '';
            $billingForm['customer_zip_code'] = '';
            $billingForm['customer_city'] = '';
            $billingForm['customer_province'] = '';
            $billingForm['customer_country'] = 'España';
            $billingForm['description'] = '';
            $billingForm['notes'] = '';
            $billingForm['due_date'] = '';
            $billingForm['payment_method'] = 'Transferencia';
            $billingForm['tax_key'] = (string) ($billingDefaultIva['key'] ?? 'iva_21');
            $billingForm['tax_rate'] = number_format((float) ($billingDefaultIva['rate'] ?? 21), 2, '.', '');
            $billingForm['irpf_key'] = (string) ($billingDefaultIrpf['key'] ?? 'irpf_0');
            $billingForm['irpf_rate'] = number_format((float) ($billingDefaultIrpf['rate'] ?? 0), 2, '.', '');
            $billingForm['lines_json'] = json_encode([[
                'description' => '',
                'quantity' => 1,
                'unit_price' => '0.00',
            ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $billingFlash = [
                'ok' => false,
                'msg' => 'No se pudo guardar el borrador fiscal: ' . $e->getMessage(),
            ];
        }
    } else {
        $billingFlash = [
            'ok' => false,
            'msg' => implode(' ', $billingErrors),
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $billingDownloadDraftId > 0) {
    try {
        $invoiceStmt = $pdo->prepare('SELECT * FROM billing_invoices WHERE id = :id LIMIT 1');
        $invoiceStmt->execute([':id' => $billingDownloadDraftId]);
        $invoiceRow = $invoiceStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($invoiceRow)) {
            throw new RuntimeException('El borrador solicitado no existe.');
        }

        $payload = json_decode((string) ($invoiceRow['payload_json'] ?? '{}'), true);
        if (!is_array($payload)) {
            $payload = [];
        }
        $templateSnapshot = is_array($payload['template_snapshot'] ?? null) ? $payload['template_snapshot'] : [];
        $billingPrintBusiness = array_merge($billingBusiness, is_array($templateSnapshot['business'] ?? null) ? $templateSnapshot['business'] : []);
        $billingPrintRuntime = array_merge($billingRuntime, is_array($templateSnapshot['runtime'] ?? null) ? $templateSnapshot['runtime'] : []);
        $billingPrintBusiness['logo_render_src'] = (string) ($billingPrintBusiness['logo_data_uri'] ?? $billingPrintBusiness['logo_path'] ?? '');

        $previewLines = (array) ($payload['lines'] ?? []);
        if ($previewLines === []) {
            $previewLines = [[
                'description' => (string) ($invoiceRow['description'] ?? ''),
                'quantity' => 1,
                'unit_price' => (string) ($invoiceRow['total_amount'] ?? '0.00'),
            ]];
        }

        $docType = (string) ($payload['doc_type'] ?? 'FACTURA');
        $docConfig = $billingResolveDocTypeConfig($docType);
        $taxKey = (string) ($payload['tax_key'] ?? ($billingDefaultIva['key'] ?? 'iva_21'));
        $irpfKey = (string) ($payload['irpf_key'] ?? ($billingDefaultIrpf['key'] ?? 'irpf_0'));
        $taxOption = $billingFindTaxOptionByKey('IVA', $taxKey);
        $irpfOption = $billingFindTaxOptionByKey('IRPF', $irpfKey);
        $billingPrintIsTest = strtolower((string) ($invoiceRow['status'] ?? '')) === 'test' || !empty($payload['test_document']);

        $billingPrintDocument = [
            'doc_type' => $docType,
            'doc_type_label' => $billingPrintIsTest ? 'Simulación de factura' : $billingDocTypeLabel($docType),
            'is_test' => $billingPrintIsTest,
            'series_code' => (string) ($invoiceRow['series_code'] ?? ($payload['series_code'] ?? $billingResolveDraftSeriesCode($docType, $docConfig))),
            'invoice_number' => (string) ($invoiceRow['invoice_number'] ?? ($payload['invoice_number'] ?? '0001')),
            'issue_date' => (string) ($invoiceRow['issue_date'] ?? date('Y-m-d')),
            'due_date' => (string) ($payload['due_date'] ?? ''),
            'customer_name' => (string) ($invoiceRow['customer_name'] ?? ''),
            'customer_tax_id' => (string) ($invoiceRow['customer_tax_id'] ?? ''),
            'customer_address' => (string) ($payload['customer_address'] ?? ''),
            'customer_zip_code' => (string) ($payload['customer_zip_code'] ?? ''),
            'customer_city' => (string) ($payload['customer_city'] ?? ''),
            'customer_province' => (string) ($payload['customer_province'] ?? ''),
            'customer_country' => (string) ($payload['customer_country'] ?? 'España'),
            'description' => (string) ($invoiceRow['description'] ?? ''),
            'notes' => (string) ($payload['notes'] ?? ''),
            'payment_method' => (string) ($payload['payment_method'] ?? 'Transferencia'),
            'tax_name' => (string) ($taxOption['name'] ?? 'IVA'),
            'tax_rate' => (string) ($payload['tax_rate'] ?? ($taxOption['rate'] ?? 21)),
            'irpf_name' => (string) ($irpfOption['name'] ?? 'Sin IRPF'),
            'irpf_rate' => (string) ($payload['irpf_rate'] ?? ($irpfOption['rate'] ?? 0)),
        ];
        $billingPrintTitle = ($billingPrintIsTest ? 'Simulación sin validez fiscal ' : 'Borrador fiscal ') . (string) ($billingPrintDocument['series_code'] ?? 'BO') . '-' . (string) ($billingPrintDocument['invoice_number'] ?? '0001');

        if (strtolower(trim((string) ($_GET['format'] ?? ''))) === 'pdf') {
            $pdfHtml = BillingDocumentRenderer::renderPage(
                $billingPrintDocument,
                $billingPrintBusiness,
                $previewLines,
                $billingPrintRuntime,
                ['title' => $billingPrintTitle, 'auto_print' => false]
            );
            (new \App\Pdf\PdfRenderer())->download($pdfHtml, str_replace(' ', '-', $billingPrintTitle) . '.pdf');
        }

        echo BillingDocumentRenderer::renderPage(
            $billingPrintDocument,
            $billingPrintBusiness,
            $previewLines,
            $billingPrintRuntime,
            ['title' => $billingPrintTitle, 'auto_print' => false]
        );
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo 'No se pudo generar la vista imprimible del borrador: ' . s($e->getMessage());
        exit;
    }
}

if ($billingId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $billingViewMode = 'composer';
    try {
        $invoiceStmt = $pdo->prepare('SELECT * FROM billing_invoices WHERE id = :id LIMIT 1');
        $invoiceStmt->execute([':id' => $billingId]);
        $invoiceRow = $invoiceStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (is_array($invoiceRow)) {
            $payload = json_decode((string) ($invoiceRow['payload_json'] ?? '{}'), true);
            if (!is_array($payload)) {
                $payload = [];
            }
            $billingForm = array_merge($billingForm, [
                'doc_type' => (string) ($payload['doc_type'] ?? 'FACTURA'),
                'series_code' => (string) ($invoiceRow['series_code'] ?? $billingResolveDraftSeriesCode((string) ($payload['doc_type'] ?? 'FACTURA'))),
                'invoice_number' => (string) ($invoiceRow['invoice_number'] ?? ''),
                'issue_date' => (string) ($invoiceRow['issue_date'] ?? date('Y-m-d')),
                'operation_date' => (string) ($invoiceRow['issue_date'] ?? date('Y-m-d')),
                'customer_name' => (string) ($invoiceRow['customer_name'] ?? ''),
                'customer_tax_id' => (string) ($invoiceRow['customer_tax_id'] ?? ''),
                'customer_email' => (string) ($payload['customer_email'] ?? ''),
                'customer_address' => (string) ($payload['customer_address'] ?? ''),
                'customer_zip_code' => (string) ($payload['customer_zip_code'] ?? ''),
                'customer_city' => (string) ($payload['customer_city'] ?? ''),
                'customer_province' => (string) ($payload['customer_province'] ?? ''),
                'customer_country' => (string) ($payload['customer_country'] ?? 'España'),
                'description' => (string) ($invoiceRow['description'] ?? ''),
                'notes' => (string) ($payload['notes'] ?? ''),
                'due_date' => (string) ($payload['due_date'] ?? ''),
                'payment_method' => (string) ($payload['payment_method'] ?? 'Transferencia'),
                'currency' => (string) ($invoiceRow['currency'] ?? 'EUR'),
                'template_key' => in_array((string) ($payload['template_key'] ?? 'detailed'), ['detailed', 'hero'], true) ? (string) $payload['template_key'] : 'detailed',
                'tax_key' => (string) ($payload['tax_key'] ?? ($billingDefaultIva['key'] ?? 'iva_21')),
                'tax_rate' => isset($payload['tax_rate']) ? (string) $payload['tax_rate'] : '21.00',
                'irpf_key' => (string) ($payload['irpf_key'] ?? ($billingDefaultIrpf['key'] ?? 'irpf_0')),
                'irpf_rate' => isset($payload['irpf_rate']) ? (string) $payload['irpf_rate'] : '0.00',
                'lines_json' => json_encode((array) ($payload['lines'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            if ($billingForm['lines_json'] === '[]') {
                $billingForm['lines_json'] = json_encode([[
                    'description' => '',
                    'quantity' => 1,
                    'unit_price' => '0.00',
                ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        } else {
            $billingId = 0;
        }
    } catch (Throwable $e) {
        $billingFlash = [
            'ok' => false,
            'msg' => 'No se pudo cargar el borrador solicitado: ' . $e->getMessage(),
        ];
        $billingId = 0;
    }
}

if ($billingId <= 0 || $billingForm['invoice_number'] === '') {
    try {
        $billingDocConfigForCurrentForm = $billingResolveDocTypeConfig((string) $billingForm['doc_type']);
        $billingForm['series_code'] = $billingResolveDraftSeriesCode((string) $billingForm['doc_type'], $billingDocConfigForCurrentForm);
        $billingForm['invoice_number'] = $billingNextDraftNumber($pdo, $billingForm['series_code'], '0001');
    } catch (Throwable $e) {
        $billingForm['series_code'] = $billingResolveDraftSeriesCode((string) $billingForm['doc_type']);
        $billingForm['invoice_number'] = '0001';
    }
}

if ($billingViewMode !== 'composer' && $billingId > 0) {
    $billingViewMode = 'composer';
}

$billingPreviewLines = json_decode((string) ($billingForm['lines_json'] ?? '[]'), true);
if (!is_array($billingPreviewLines) || $billingPreviewLines === []) {
    $billingPreviewLines = [[
        'description' => '',
        'quantity' => 1,
        'unit_price' => '0.00',
        'line_total' => 0,
    ]];
}

try {
    $clientsStmt = $pdo->query('
        SELECT
            id,
            name,
            COALESCE(dni, "") AS dni,
            COALESCE(email, "") AS email,
            COALESCE(address, "") AS address,
            COALESCE(zip_code, "") AS zip_code,
            COALESCE(city, "") AS city,
            COALESCE(province, "") AS province,
            COALESCE(country, "España") AS country
        FROM clients
        ORDER BY id DESC
        LIMIT 150
    ');
    $billingClients = $clientsStmt ? ($clientsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($billingClients as $billingClientRow) {
        $billingClientName = trim((string) ($billingClientRow['name'] ?? ''));
        $billingClientId = (int) ($billingClientRow['id'] ?? 0);
        if ($billingClientName !== '' && $billingClientId > 0) {
            $billingClientIdByName[mb_strtolower($billingClientName, 'UTF-8')] = $billingClientId;
        }
    }

    $totalsStmt = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS drafts,
            SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) AS issued,
            SUM(CASE WHEN verifactu_status IN ('correct', 'accepted', 'accepted_with_warnings', 'submitted') THEN 1 ELSE 0 END) AS submitted,
            SUM(CASE WHEN verifactu_status IN ('error', 'incorrect', 'rejected', 'failed', 'retryable_error') THEN 1 ELSE 0 END) AS errors
        FROM billing_invoices
    ");
    $billingTotals = array_merge($billingTotals, $totalsStmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $billingInvoiceSelect = "
        SELECT bi.id, bi.series_code, bi.invoice_number, bi.issue_date, bi.customer_name, bi.status, bi.verifactu_status, bi.verifactu_last_error, bi.verifactu_response_csv, bi.total_amount,
               bi.payload_json, bi.currency,
               bc.id AS cancellation_id, bc.status AS cancellation_status, bc.response_csv AS cancellation_response_csv, bc.last_error AS cancellation_last_error,
               (
                   SELECT c.id
                   FROM clients c
                   WHERE LOWER(TRIM(c.name)) = LOWER(TRIM(bi.customer_name))
                   ORDER BY c.id DESC
                   LIMIT 1
               ) AS customer_client_id
        FROM billing_invoices bi
        LEFT JOIN billing_fiscal_cancellations bc ON bc.invoice_id = bi.id
    ";
    if ($billingViewMode === 'list') {
        $billingListWhere = [];
        $billingListParams = [];
        if ($billingListSearch !== '') {
            $billingListDocumentExpression = $billingDatabaseDriver === 'sqlite'
                ? "LOWER(COALESCE(bi.series_code, '') || '-' || COALESCE(bi.invoice_number, ''))"
                : "LOWER(CONCAT(COALESCE(bi.series_code, ''), '-', COALESCE(bi.invoice_number, '')))";
            $billingListWhere[] = "(
                $billingListDocumentExpression LIKE :search_document
                OR LOWER(COALESCE(bi.series_code, '')) LIKE :search_series
                OR LOWER(COALESCE(bi.invoice_number, '')) LIKE :search_number
                OR LOWER(COALESCE(bi.customer_name, '')) LIKE :search_customer
            )";
            $billingListSearchLike = '%' . mb_strtolower($billingListSearch, 'UTF-8') . '%';
            $billingListParams[':search_document'] = $billingListSearchLike;
            $billingListParams[':search_series'] = $billingListSearchLike;
            $billingListParams[':search_number'] = $billingListSearchLike;
            $billingListParams[':search_customer'] = $billingListSearchLike;
        }
        if ($billingListStatusFilter !== 'all') {
            $billingListWhere[] = 'bi.status = :billing_status';
            $billingListParams[':billing_status'] = $billingListStatusFilter;
        }
        if ($billingListFiscalFilter !== 'all') {
            $billingListFiscalExpression = "CASE
                WHEN bc.id IS NOT NULL THEN 'cancellation_' || LOWER(COALESCE(bc.status, ''))
                WHEN LOWER(COALESCE(bi.verifactu_status, 'draft')) IN ('correct', 'accepted', 'accepted_with_warnings', 'submitted') THEN 'submitted'
                WHEN LOWER(COALESCE(bi.verifactu_status, 'draft')) IN ('incorrect', 'rejected', 'failed', 'retryable_error', 'error') THEN 'error'
                ELSE LOWER(COALESCE(bi.verifactu_status, 'draft'))
            END";
            if ($billingDatabaseDriver !== 'sqlite') {
                $billingListFiscalExpression = str_replace("'cancellation_' || LOWER(COALESCE(bc.status, ''))", "CONCAT('cancellation_', LOWER(COALESCE(bc.status, '')))", $billingListFiscalExpression);
            }
            $billingListWhere[] = '(' . $billingListFiscalExpression . ') = :billing_fiscal';
            $billingListParams[':billing_fiscal'] = $billingListFiscalFilter;
        }
        $billingListWhereSql = $billingListWhere === [] ? '1 = 1' : implode(' AND ', $billingListWhere);
        $billingListCountStmt = $pdo->prepare("
            SELECT COUNT(DISTINCT bi.id)
            FROM billing_invoices bi
            LEFT JOIN billing_fiscal_cancellations bc ON bc.invoice_id = bi.id
            WHERE $billingListWhereSql
        ");
        $billingListCountStmt->execute($billingListParams);
        $billingListTotal = (int) $billingListCountStmt->fetchColumn();
        $billingListTotalPages = max(1, (int) ceil($billingListTotal / $billingListPerPage));
        if ($billingListPage > $billingListTotalPages) {
            $billingListPage = $billingListTotalPages;
        }
        $billingListOrderSql = [
            'id_desc' => 'bi.id DESC',
            'id_asc' => 'bi.id ASC',
            'total_desc' => 'CAST(bi.total_amount AS DECIMAL(18, 2)) DESC, bi.id DESC',
            'total_asc' => 'CAST(bi.total_amount AS DECIMAL(18, 2)) ASC, bi.id ASC',
            'date_desc' => 'bi.issue_date DESC, bi.id DESC',
            'date_asc' => 'bi.issue_date ASC, bi.id ASC',
        ][$billingListSort];
        $billingListOffset = ($billingListPage - 1) * $billingListPerPage;
        $latestStmt = $pdo->prepare($billingInvoiceSelect . "
            WHERE $billingListWhereSql
            ORDER BY $billingListOrderSql
            LIMIT $billingListPerPage OFFSET $billingListOffset
        ");
        $latestStmt->execute($billingListParams);
    } else {
        $latestStmt = $pdo->query($billingInvoiceSelect . ' ORDER BY bi.id DESC LIMIT 12');
    }
    $billingLatest = $latestStmt ? ($latestStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $statusStmt = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count,
            SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) AS issued_count,
            SUM(CASE WHEN verifactu_status IN ('correct', 'accepted', 'accepted_with_warnings', 'submitted') THEN 1 ELSE 0 END) AS submitted_count,
            SUM(CASE WHEN verifactu_status IN ('error', 'incorrect', 'rejected', 'failed', 'retryable_error') THEN 1 ELSE 0 END) AS error_count,
            SUM(CASE WHEN verifactu_status = 'draft' THEN 1 ELSE 0 END) AS fiscal_draft_count,
            SUM(CASE WHEN verifactu_status = 'ready' THEN 1 ELSE 0 END) AS fiscal_ready_count,
            SUM(CASE WHEN verifactu_status IN ('correct', 'accepted', 'accepted_with_warnings', 'submitted') THEN 1 ELSE 0 END) AS fiscal_submitted_count,
            SUM(CASE WHEN verifactu_status IN ('error', 'incorrect', 'rejected', 'failed', 'retryable_error') THEN 1 ELSE 0 END) AS fiscal_error_count,
            SUM(CASE WHEN status = 'issued' THEN COALESCE(total_amount, 0) ELSE 0 END) AS issued_amount_total,
            SUM(CASE WHEN status = 'draft' THEN COALESCE(total_amount, 0) ELSE 0 END) AS pending_amount_total,
            MAX(CASE WHEN status = 'issued' THEN issue_date ELSE NULL END) AS latest_issued_at
        FROM billing_invoices
    ");
    $statusRow = $statusStmt ? ($statusStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
    $billingStatusCountMap = [
        'draft' => (int) ($statusRow['draft_count'] ?? 0),
        'issued' => (int) ($statusRow['issued_count'] ?? 0),
        'submitted' => (int) ($statusRow['submitted_count'] ?? 0),
        'error' => (int) ($statusRow['error_count'] ?? 0),
    ];
    $billingFiscalCountMap = [
        'draft' => (int) ($statusRow['fiscal_draft_count'] ?? 0),
        'ready' => (int) ($statusRow['fiscal_ready_count'] ?? 0),
        'submitted' => (int) ($statusRow['fiscal_submitted_count'] ?? 0),
        'error' => (int) ($statusRow['fiscal_error_count'] ?? 0),
    ];
    $billingIssuedAmountTotal = round((float) ($statusRow['issued_amount_total'] ?? 0), 2);
    $billingPendingAmountTotal = round((float) ($statusRow['pending_amount_total'] ?? 0), 2);
    $billingLatestIssuedAt = trim((string) ($statusRow['latest_issued_at'] ?? ''));

    $traceabilitySummaryStmt = $pdo->query('
        SELECT COUNT(*) AS records, COUNT(DISTINCT chain_id) AS chains, MAX(created_at) AS latest_at
        FROM billing_fiscal_records
    ');
    $billingTraceabilitySummary = array_merge(
        $billingTraceabilitySummary,
        $traceabilitySummaryStmt ? ($traceabilitySummaryStmt->fetch(PDO::FETCH_ASSOC) ?: []) : []
    );

    $traceabilityStmt = $pdo->query('
        SELECT
            fr.id,
            fr.sequence_no,
            fr.record_type,
            fr.document_number,
            fr.document_issue_date,
            fr.previous_hash,
            fr.record_hash,
            fr.record_xml_sha256,
            fr.hash_generated_at,
            fr.created_at,
            fc.taxpayer_tax_id,
            fc.sif_id,
            fc.installation_number,
            bi.verifactu_status,
            bi.verifactu_response_csv,
            bi.verifactu_last_error
        FROM billing_fiscal_records fr
        INNER JOIN billing_fiscal_chains fc ON fc.id = fr.chain_id
        LEFT JOIN billing_invoices bi ON bi.id = fr.invoice_id
        ORDER BY fr.created_at DESC, fr.id DESC
        LIMIT 100
    ');
    $billingTraceabilityRecords = $traceabilityStmt ? ($traceabilityStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $billingFlash = [
        'ok' => false,
        'msg' => 'No se pudieron cargar los datos de facturación: ' . $e->getMessage(),
    ];
}

$billingDashboardStatusChartConfig = [
    'type' => 'donut',
    'height' => 220,
    'series' => [
        (int) $billingStatusCountMap['draft'],
        (int) $billingStatusCountMap['issued'],
        (int) $billingStatusCountMap['submitted'],
        (int) $billingStatusCountMap['error'],
    ],
    'labels' => ['Borrador', 'Emitido', 'AEAT OK', 'Error'],
    // Borrador y emitido son etapas (neutro y acento); AEAT OK y Error si son
    // estado, y toman los tokens semanticos que usa el resto de la interfaz.
    'colors' => ['neutral', 'accent', 'positive', 'negative'],
    'legend' => ['position' => 'bottom'],
];
$billingDashboardFiscalChartConfig = [
    'type' => 'donut',
    'height' => 220,
    'series' => [
        (int) $billingFiscalCountMap['draft'],
        (int) $billingFiscalCountMap['ready'],
        (int) $billingFiscalCountMap['submitted'],
        (int) $billingFiscalCountMap['error'],
    ],
    'labels' => ['Local', 'Listo AEAT', 'Enviado/aceptado', 'Error'],
    'colors' => ['neutral', 'accent', 'positive', 'negative'],
    'legend' => ['position' => 'bottom'],
];
$billingDocumentCount = (int) (($billingTotals['drafts'] ?? 0) + ($billingTotals['issued'] ?? 0));
$billingIssuedCount = (int) ($billingTotals['issued'] ?? 0);
$billingDraftCount = (int) ($billingTotals['drafts'] ?? 0);
$billingSubmittedCount = (int) ($billingTotals['submitted'] ?? 0);
$billingErrorCount = (int) ($billingTotals['errors'] ?? 0);
$billingSubmissionRate = $billingIssuedCount > 0 ? (int) round(($billingSubmittedCount / $billingIssuedCount) * 100) : 0;
$billingDraftShare = $billingDocumentCount > 0 ? (int) round(($billingDraftCount / $billingDocumentCount) * 100) : 0;
$billingErrorRate = $billingIssuedCount > 0 ? (int) round(($billingErrorCount / $billingIssuedCount) * 100) : 0;
// ---------------------------------------------------------------------------
// MD4-400: mini dashboard de área. Los mismos totales que alimentaban el
// panel GridStack retirado (`billing_dashboard` v2, 10 widgets) alimentan
// ahora un catálogo de seis bloques del que el área muestra cuatro. El
// dominio conserva cálculo, formato y destino; el partial compartido sólo
// compone slots, editor y persistencia.
// ---------------------------------------------------------------------------
// Contexto que un bloque conserva al filtrar: cambiar de estado no puede
// perder la búsqueda, el orden ni el tamaño de página que la lista ya tiene
// aplicados. Cada bloque sobrescribe únicamente `billing_status`/`billing_fiscal`.
$billingMiniContext = ['view' => 'gestion', 'section' => 'facturacion', 'mode' => 'list'];
if ($billingListSearch !== '') {
    $billingMiniContext['search'] = $billingListSearch;
}
if ($billingListSort !== 'id_desc') {
    $billingMiniContext['sort'] = $billingListSort;
}
if ($billingListPerPage !== 25) {
    $billingMiniContext['per_page'] = (string) $billingListPerPage;
}
// `href` conserva el fallback HTML y `hx.pushUrl` deja una URL compartible y
// compatible con Atrás/Adelante, igual que cualquier filtro de la lista.
$billingMiniCard = static function (string $id, string $label, string $value, string $tone, array $ownFilter, string $unit = '') use ($billingMiniContext): array {
    $query = http_build_query(array_merge($billingMiniContext, $ownFilter));
    $card = [
        'id' => $id,
        'label' => $label,
        'value' => $value,
        'tone' => $tone,
        'href' => 'admin.php?' . $query,
        'hx' => [
            'get' => 'router.php?' . $query,
            'target' => '#main-content',
            'pushUrl' => 'admin.php?' . $query,
        ],
    ];
    if ($unit !== '') {
        $card['unit'] = $unit;
    }
    return $card;
};
$billingMiniCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    // Se conservan dos: "Errores" (un documento fiscal rechazado es un fallo, no un
    // corte de la lista) y "Pendiente" (importe aun sin emitir, el dinero que se
    // escapa si nadie lo mira). Ambos solo toman tono cuando hay algo que mirar.
    'documentos' => ['label' => 'Documentos', 'card' => $billingMiniCard('documentos', 'Documentos', (string) $billingDocumentCount, 'neutral', ['billing_status' => 'all'])],
    'borradores' => ['label' => 'Borradores', 'card' => $billingMiniCard('borradores', 'Borradores', (string) $billingDraftCount, 'neutral', ['billing_status' => 'draft'])],
    'emitidas' => ['label' => 'Emitidas', 'card' => $billingMiniCard('emitidas', 'Emitidas', (string) $billingIssuedCount, 'neutral', ['billing_status' => 'issued'])],
    'errores' => ['label' => 'Errores', 'card' => $billingMiniCard('errores', 'Errores', (string) $billingErrorCount, $billingErrorCount > 0 ? 'danger' : 'neutral', ['billing_fiscal' => 'error'])],
    'aeat_ok' => ['label' => 'AEAT OK', 'card' => $billingMiniCard('aeat_ok', 'AEAT OK', (string) $billingSubmittedCount, 'neutral', ['billing_fiscal' => 'submitted'])],
    'pendiente' => ['label' => 'Pendiente', 'card' => $billingMiniCard('pendiente', 'Pendiente', number_format($billingPendingAmountTotal, 2, ',', '.'), $billingPendingAmountTotal > 0 ? 'attention' : 'neutral', ['billing_status' => 'draft'], '€')],
];
// Cuatro slots iniciales según el inventario del plan: Documentos, borradores,
// emitidas y errores. AEAT OK y pendientes quedan como alternativas
// seleccionables dentro del mismo catálogo de seis.
$billingMiniDefaults = ['documentos', 'borradores', 'emitidas', 'errores'];

if ($billingViewMode === 'list') {
    $billingStatusFilterOptions = [
        'all' => 'Todos los estados',
        'draft' => 'Borrador',
        'issued' => 'Emitido',
    ];
    $billingFiscalFilterOptions = [
        'all' => 'Todos los estados fiscales',
        'draft' => 'Local',
        'ready' => 'Listo para AEAT',
        'submitted' => 'Aceptado por AEAT',
        'error' => 'Con error',
    ];
    $coreListDefinition = new ListDefinition(
        'facturacion',
        'Facturación',
        [
            // CRMUI-040: min-w/w reducidos tras compactar chips de estado/fiscal (140->auto) y celda
            // documento (título+descripción); la suma de columnas baja de ~1075px a ~790px.
            new ListColumn('document', 'Documento', static fn(array $row): string => '', headerClass: 'min-w-[140px]', sortValues: ['asc' => 'id_asc', 'desc' => 'id_desc']),
            new ListColumn('date', 'Fecha', static fn(array $row): string => '', headerClass: 'w-[90px]', sortValues: ['asc' => 'date_asc', 'desc' => 'date_desc']),
            new ListColumn('client', 'Cliente', static fn(array $row): string => '', headerClass: 'min-w-[150px]'),
            new ListColumn('status', 'Estado', static fn(array $row): string => '', headerClass: 'w-[100px]'),
            new ListColumn('fiscal', 'Fiscal', static fn(array $row): string => '', headerClass: 'w-[110px]'),
            new ListColumn('total', 'Total', static fn(array $row): string => '', align: 'right', headerClass: 'w-[100px]', sortValues: ['asc' => 'total_asc', 'desc' => 'total_desc']),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right', headerClass: 'w-[100px]'),
        ],
        [
            new ListFilter('billing_status', 'Estado', 'select', $billingStatusFilterOptions),
            new ListFilter('billing_fiscal', 'Estado fiscal', 'select', $billingFiscalFilterOptions),
        ],
        search: ListSearch::server('search', 'Buscar por factura o cliente...', ['billing.series_code', 'billing.invoice_number', 'billing.customer_name'], 350),
        sort: new ListSort($billingListSortOptions, 'id_desc'),
        pagination: ListPagination::paged([10, 25, 50, 100], 25),
        navigation: new ListNavigation(
            'router.php?view=gestion&section=facturacion&mode=list',
            'admin.php?view=gestion&section=facturacion&mode=list'
        ),
        surface: new ListSurface('facturacion', 'billing-grid-v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $billingListSearch,
        filters: [
            'billing_status' => $billingListStatusFilter,
            'billing_fiscal' => $billingListFiscalFilter,
        ],
        sort: $billingListSort,
        page: $billingListPage,
        perPage: $billingListPerPage
    );
    $coreListResult = new ListResult(
        $billingLatest,
        $billingListTotal,
        'No hay documentos fiscales para los filtros actuales.'
    );
}
?>

<?php
ob_start();
if ($billingViewMode === 'composer'):
?>
    <button
        type="button"
        hx-get="router.php?view=gestion&section=facturacion"
        hx-target="#main-content"
        hx-swap="innerHTML"
        hx-push-url="admin.php?view=gestion&section=facturacion"
        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
    >Volver al listado</button>
<?php elseif ($billingViewMode === 'traceability'): ?>
    <button
        type="button"
        hx-get="router.php?view=gestion&section=facturacion&mode=list"
        hx-target="#main-content"
        hx-swap="innerHTML"
        hx-push-url="admin.php?view=gestion&section=facturacion&mode=list"
        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
    >Ver facturas</button>
<?php elseif ($billingViewMode === 'list'): ?>
    <button
        type="button"
        hx-get="router.php?view=gestion&section=facturacion&mode=composer"
        hx-target="#main-content"
        hx-swap="innerHTML"
        hx-push-url="admin.php?view=gestion&section=facturacion&mode=composer"
        class="<?php echo ui_button_classes('primary', 'md'); ?>"
    >+ Nuevo borrador</button>
    <button
        type="button"
        hx-get="router.php?view=configuracion&section=configuracion_facturacion"
        hx-target="#main-content"
        hx-swap="innerHTML"
        hx-push-url="admin.php?view=configuracion&section=configuracion_facturacion"
        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
    >Ajustes facturación</button>
    <button
        type="button"
        hx-get="router.php?view=gestion&section=facturacion&mode=traceability"
        hx-target="#main-content"
        hx-swap="innerHTML"
        hx-push-url="admin.php?view=gestion&section=facturacion&mode=traceability"
        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
    >Trazabilidad</button>
<?php
endif;
$moduleHeroActionsHtml = trim((string) ob_get_clean());
$moduleHeroKey = 'dashboard';
$moduleHeroTitle = $billingViewMode === 'composer' ? 'Borrador fiscal' : ($billingViewMode === 'traceability' ? 'Trazabilidad fiscal' : 'Facturación');
// MD4-400: `$billingViewMode` ya nunca vale 'dashboard' (se normaliza a
// 'list' al resolverlo), así que sólo quedan las tres ramas operativas
// reales.
$moduleHeroDescription = $billingViewMode === 'composer'
    ? 'Editor de borradores previo a la emisión fiscal.'
    : ($billingViewMode === 'traceability'
        ? 'Ledger inmutable del SIF: cadena de hashes, documentos y evidencia de integridad disponible para revisión.'
        : 'Listado operativo de documentos fiscales con acciones rápidas para editar, emitir y empujar a AEAT.');
$moduleHeroSectionClass = 'mb-6';
$moduleHeroOnCanvas = true;
include __DIR__ . '/module_hero.php';
?>

<section class="space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-500">

    <?php if ($billingFlash): ?>
        <div
            data-action-feedback="1"
            data-feedback-type="<?php echo $billingFlash['ok'] ? 'success' : 'error'; ?>"
            data-feedback-message="<?php echo s((string) $billingFlash['msg']); ?>"
            class="rounded-2xl border px-4 py-3 text-sm <?php echo $billingFlash['ok'] ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200'; ?>"
        >
            <span data-feedback-text="1"><?php echo s((string) $billingFlash['msg']); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($billingFiscalSetupError !== null): ?>
        <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-amber-950">
            <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="font-display text-lg font-bold">Antes de emitir la primera factura</p>
                    <p class="mt-1 text-sm"><?php echo s($billingFiscalSetupError); ?> Puedes preparar borradores, pero el sistema impedirá emitir hasta completar esta identidad.</p>
                </div>
                <button type="button" hx-get="router.php?view=configuracion&section=configuracion_facturacion" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=configuracion&section=configuracion_facturacion" class="shrink-0 rounded-md bg-amber-700 px-4 py-2 text-sm font-bold text-white hover:bg-amber-800">Completar datos fiscales</button>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($billingViewMode === 'list'): ?>
    <?php
        // MD4-400: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="facturacion"]`, porque el
        // compositor CoreList gobierna su propio interior. Sólo aparece en el
        // modo `list`: `composer` y `traceability` son pantallas operativas
        // propias, no la vista de lista.
        //
        // Scope nuevo (`billing_mini`) en vez de reutilizar `billing_dashboard`
        // (el scope GridStack del panel retirado): esas filas describían la
        // geometría de diez widgets que ya no existen.
        $coreMiniDashboard = [
            'container_id' => 'billing-mini-dashboard',
            'scope' => 'billing_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Facturación',
            'catalog' => $billingMiniCatalog,
            'default_ids' => $billingMiniDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0)),
        ];
        include __DIR__ . '/core_mini_dashboard.php';
    ?>
    <?php endif; ?>


    <?php if ($billingViewMode === 'traceability'): ?>
    <div class="space-y-4">
        <section data-fiscal-continuity class="rounded-xl border border-sky-200 bg-sky-50/70 p-4 text-sm text-sky-950">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div class="max-w-4xl">
                    <p class="font-display text-base font-bold">Archivo fiscal y continuidad tras una baja</p>
                    <p class="mt-2">El obligado tributario debe custodiar sus facturas y justificantes durante el plazo aplicable. Como referencia general, la AEAT indica cuatro años, aunque determinadas operaciones pueden requerir más tiempo. En VERI*FACTU, los registros remitidos se conservan en la AEAT; ello no sustituye la conservación de las facturas y documentación que corresponda al negocio.</p>
                    <p class="mt-2">Antes de cancelar el servicio, descarga el expediente técnico y las copias documentales necesarias. Tras el periodo de recuperación previsto en el contrato, el CRM puede cerrarse y los datos operativos dejar de estar disponibles.</p>
                    <p class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-xs font-semibold">
                        <a class="underline decoration-sky-400 underline-offset-2 hover:text-sky-700" href="https://sede.agenciatributaria.gob.es/Sede/iva/facturacion-registro/facturacion-iva/obligacion-conservar-facturas.html" target="_blank" rel="noopener noreferrer">AEAT: obligación de conservar facturas</a>
                        <a class="underline decoration-sky-400 underline-offset-2 hover:text-sky-700" href="https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-conservacion-accesibilidad-legibilidad.html?faqId=dd5077fe52572910VgnVCM100000dc381e0aRCRD" target="_blank" rel="noopener noreferrer">AEAT: conservación en VERI*FACTU</a>
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <a data-fiscal-export href="fiscal_traceability_export.php" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                        Descargar expediente ZIP
                    </a>
                    <button type="button" hx-get="router.php?view=gestion&section=facturacion&mode=list" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=facturacion&mode=list" class="inline-flex h-10 items-center rounded-md border border-sky-300 bg-white px-4 font-display text-sm font-bold text-sky-900 transition hover:bg-sky-100">
                        Consultar facturas
                    </button>
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <a data-fiscal-export href="fiscal_traceability_export.php" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                Exportar evidencia técnica ZIP
            </a>
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            <article class="rounded-xl border border-secondary/10 bg-surface p-4">
                <p class="label-mono text-[10px] uppercase text-secondary">Registros encadenados</p>
                <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($billingTraceabilitySummary['records'] ?? 0); ?></p>
                <p class="mt-2 text-sm text-secondary">Altas fiscales preservadas en el ledger.</p>
            </article>
            <article class="rounded-xl border border-secondary/10 bg-surface p-4">
                <p class="label-mono text-[10px] uppercase text-secondary">Cadenas SIF</p>
                <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($billingTraceabilitySummary['chains'] ?? 0); ?></p>
                <p class="mt-2 text-sm text-secondary">Una cadena por obligado tributario e instalación.</p>
            </article>
            <article class="rounded-xl border border-secondary/10 bg-surface p-4">
                <p class="label-mono text-[10px] uppercase text-secondary">Último registro</p>
                <p class="mt-2 text-lg font-display font-bold text-primary"><?php echo s(trim((string) ($billingTraceabilitySummary['latest_at'] ?? '')) ?: 'Sin registros'); ?></p>
                <p class="mt-2 text-sm text-secondary">La secuencia no depende de la serie de factura.</p>
            </article>
        </div>

        <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-4 text-sm text-sky-950">
            <strong class="font-display">Consulta de inspección.</strong>
            Cada alta conserva el XML original, su huella SHA-256 y el hash del registro anterior. El expediente ZIP descarga el manifiesto y los archivos originales sin reconstruirlos desde las facturas.
        </div>

        <div class="overflow-hidden rounded-xl border border-secondary/10 bg-surface shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1060px] border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-secondary/10 bg-neutral/50 text-left text-secondary">
                            <th class="px-4 py-3 label-mono">Secuencia</th>
                            <th class="px-4 py-3 label-mono">Documento</th>
                            <th class="px-4 py-3 label-mono">Registro</th>
                            <th class="px-4 py-3 label-mono">Hash actual</th>
                            <th class="px-4 py-3 label-mono">Hash anterior</th>
                            <th class="px-4 py-3 label-mono">Integridad XML</th>
                            <th class="px-4 py-3 label-mono">AEAT</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($billingTraceabilityRecords === []): ?>
                        <tr><td colspan="7" class="px-6 py-12 text-center text-secondary">Todavía no hay facturas emitidas en el ledger fiscal.</td></tr>
                    <?php else: ?>
                        <?php foreach ($billingTraceabilityRecords as $traceRecord): ?>
                            <?php
                            $traceFiscalStatus = strtolower(trim((string) ($traceRecord['verifactu_status'] ?? '')));
                            $traceAeatLabel = in_array($traceFiscalStatus, ['correct', 'accepted', 'submitted'], true)
                                ? 'Aceptado / enviado'
                                : (in_array($traceFiscalStatus, ['error', 'incorrect', 'rejected', 'failed', 'retryable_error'], true) ? 'Requiere revisión' : 'Pendiente de remisión');
                            $traceAeatClass = in_array($traceFiscalStatus, ['correct', 'accepted', 'submitted'], true)
                                ? ui_badge_classes('success', 'soft', 'sm')
                                : (in_array($traceFiscalStatus, ['error', 'incorrect', 'rejected', 'failed', 'retryable_error'], true) ? ui_badge_classes('danger', 'soft', 'sm') : ui_badge_classes('warning', 'soft', 'sm'));
                            ?>
                            <tr class="border-b border-secondary/10 align-top last:border-b-0">
                                <td class="px-4 py-4">
                                    <span class="font-display font-bold text-primary">#<?php echo (int) ($traceRecord['sequence_no'] ?? 0); ?></span>
                                    <p class="mt-1 text-xs text-secondary">SIF <?php echo s((string) ($traceRecord['installation_number'] ?? '')); ?></p>
                                </td>
                                <td class="px-4 py-4">
                                    <p class="font-semibold text-primary"><?php echo s((string) ($traceRecord['document_number'] ?? 'Sin número')); ?></p>
                                    <p class="mt-1 text-xs text-secondary"><?php echo s((string) ($traceRecord['document_issue_date'] ?? '')); ?> · <?php echo s((string) ($traceRecord['taxpayer_tax_id'] ?? '')); ?></p>
                                </td>
                                <td class="px-4 py-4 text-secondary whitespace-nowrap">
                                    <?php echo s((string) ($traceRecord['created_at'] ?? '')); ?>
                                    <p class="mt-1 text-xs">Huella: <?php echo s((string) ($traceRecord['hash_generated_at'] ?? '')); ?></p>
                                </td>
                                <td class="px-4 py-4 font-mono text-xs text-primary break-all"><?php echo s((string) ($traceRecord['record_hash'] ?? '')); ?></td>
                                <td class="px-4 py-4 font-mono text-xs text-secondary break-all"><?php echo s((string) ($traceRecord['previous_hash'] ?? '') ?: 'Inicio de cadena'); ?></td>
                                <td class="px-4 py-4">
                                    <span class="<?php echo ui_badge_classes('success', 'soft', 'lg', true); ?>">SHA-256 preservado</span>
                                    <p class="mt-2 font-mono text-[10px] text-secondary break-all"><?php echo s((string) ($traceRecord['record_xml_sha256'] ?? '')); ?></p>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="<?php echo $traceAeatClass; ?>"><?php echo s($traceAeatLabel); ?></span>
                                    <?php if (trim((string) ($traceRecord['verifactu_response_csv'] ?? '')) !== ''): ?><p class="mt-2 font-mono text-[10px] text-secondary">CSV <?php echo s((string) $traceRecord['verifactu_response_csv']); ?></p><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($billingViewMode === 'list'): ?>
        <?php ob_start(); ?>
        <?php foreach ($billingLatest as $row): ?>
                                <?php
                                $isDraft = strtolower((string) ($row['status'] ?? 'draft')) === 'draft';
                                $isTest = strtolower((string) ($row['status'] ?? '')) === 'test';
                                $statusValue = $isDraft ? 'draft' : ($isTest ? 'test' : 'issued');
                                $fiscalRaw = strtolower((string) ($row['verifactu_status'] ?? 'draft'));
                                $cancellationId = (int) ($row['cancellation_id'] ?? 0);
                                $cancellationRaw = strtolower(trim((string) ($row['cancellation_status'] ?? '')));
                                $hasCancellation = $cancellationId > 0 && $cancellationRaw !== '';
                                $fiscalValue = $hasCancellation
                                    ? 'cancellation_' . $cancellationRaw
                                    : (in_array($fiscalRaw, ['correct', 'accepted', 'accepted_with_warnings', 'submitted'], true) ? 'submitted' : (in_array($fiscalRaw, ['incorrect', 'rejected', 'failed', 'retryable_error', 'error'], true) ? 'error' : $fiscalRaw));
                                $statusLabel = $isDraft ? 'Borrador' : ($isTest ? 'Simulación TST' : 'Emitido');
                                $statusClass = $isDraft ? 'pp-status-draft' : ($isTest ? 'pp-status-draft' : 'pp-status-sent');
                                $fiscalLabelMap = [
                                    'draft' => 'Local',
                                    'test' => 'No remitible',
                                    'ready' => 'Listo AEAT',
                                    'queued' => 'En cola AEAT',
                                    'sending' => 'Enviando AEAT',
                                    'submitted' => 'AEAT OK',
                                    'accepted_with_warnings' => 'AEAT con avisos',
                                    'retryable_error' => 'Reintento pendiente',
                                    'error' => 'Error',
                                    'cancellation_ready' => 'Anulación pendiente',
                                    'cancellation_queued' => 'Anulación en cola',
                                    'cancellation_sending' => 'Enviando anulación',
                                    'cancellation_accepted' => 'Anulación aceptada',
                                    'cancellation_accepted_with_warnings' => 'Anulación con avisos',
                                    'cancellation_rejected' => 'Anulación rechazada',
                                    'cancellation_retryable_error' => 'Reintento de anulación',
                                ];
                                $fiscalClassMap = [
                                    'draft' => 'pp-status-draft',
                                    'test' => 'pp-status-draft',
                                    'ready' => 'pp-status-sent',
                                    'queued' => 'pp-status-sent',
                                    'sending' => 'pp-status-sent',
                                    'submitted' => 'pp-status-accepted',
                                    'accepted_with_warnings' => 'pp-status-accepted',
                                    'retryable_error' => 'pp-status-rejected',
                                    'error' => 'pp-status-rejected',
                                    'cancellation_ready' => 'pp-status-sent',
                                    'cancellation_queued' => 'pp-status-sent',
                                    'cancellation_sending' => 'pp-status-sent',
                                    'cancellation_accepted' => 'pp-status-accepted',
                                    'cancellation_accepted_with_warnings' => 'pp-status-accepted',
                                    'cancellation_rejected' => 'pp-status-rejected',
                                    'cancellation_retryable_error' => 'pp-status-rejected',
                                ];
                                $documentCode = (string) ($row['series_code'] ?? 'A') . '-' . (string) ($row['invoice_number'] ?? '');
                                $billingCustomerName = trim((string) ($row['customer_name'] ?? ''));
                                $billingCustomerId = (int) ($row['customer_client_id'] ?? ($billingClientIdByName[mb_strtolower($billingCustomerName, 'UTF-8')] ?? 0));
                                $billingCustomerUrl = $billingCustomerId > 0 ? 'router.php?view=clientes&modo=detalle&id=' . $billingCustomerId : '';
                                $billingDocumentPayload = json_decode((string) ($row['payload_json'] ?? '{}'), true);
                                if (!is_array($billingDocumentPayload)) {
                                    $billingDocumentPayload = [];
                                }
                                $billingPdfPayload = [
                                    'id' => (int) ($row['id'] ?? 0),
                                    'document' => $documentCode,
                                    'type' => (string) ($billingDocumentPayload['doc_type_label'] ?? $billingDocumentPayload['doc_type'] ?? 'Factura'),
                                    'is_test' => $isTest || !empty($billingDocumentPayload['test_document']),
                                    'date' => (string) ($row['issue_date'] ?? ''),
                                    'customer' => (string) ($row['customer_name'] ?? ''),
                                    'tax_id' => (string) ($billingDocumentPayload['customer_tax_id'] ?? ''),
                                    'currency' => (string) ($row['currency'] ?? $billingDocumentPayload['currency'] ?? 'EUR'),
                                    'total' => (float) ($row['total_amount'] ?? 0),
                                    'notes' => (string) ($billingDocumentPayload['notes'] ?? ''),
                                    'lines' => is_array($billingDocumentPayload['lines'] ?? null) ? $billingDocumentPayload['lines'] : [],
                                ];
                                ?>
                                <tr
                                    class="group border-b border-secondary/10 hover:bg-neutral/20 transition-colors"
                                    data-billing-row="1"
                                    data-billing-id="<?php echo (int) ($row['id'] ?? 0); ?>"
                                    data-total="<?php echo (float) ($row['total_amount'] ?? 0); ?>"
                                    data-date="<?php echo s((string) ($row['issue_date'] ?? '')); ?>"
                                    data-status="<?php echo s($statusValue); ?>"
                                    data-fiscal="<?php echo s($fiscalValue); ?>"
                                    data-document="<?php echo s(mb_strtolower($documentCode, 'UTF-8')); ?>"
                                    data-client="<?php echo s(mb_strtolower((string) ($row['customer_name'] ?? ''), 'UTF-8')); ?>"
                                >
                                    <td data-billing-col="document" data-core-list-column="document" class="px-4 py-3">
                                        <div data-core-list-cell="meta">
                                            <p data-core-list-cell="primary" class="font-mono"><?php echo s($documentCode); ?></p>
                                            <p data-core-list-cell="secondary"><?php echo $isDraft ? 'Borrador editable' : ($isTest ? 'Simulación sin validez fiscal' : 'Documento emitido'); ?></p>
                                        </div>
                                    </td>
                                    <td data-billing-col="date" data-core-list-column="date" class="px-4 py-3 text-secondary whitespace-nowrap"><span data-core-list-cell="identifier"><?php echo s((string) ($row['issue_date'] ?? '')); ?></span></td>
                                    <td data-billing-col="client" data-core-list-column="client" class="px-4 py-3 text-secondary"><?php if ($billingCustomerUrl !== ''): ?><a hx-get="<?php echo s($billingCustomerUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s(str_replace('router.php?', 'admin.php?', $billingCustomerUrl)); ?>" class="font-semibold text-primary hover:text-tertiary" title="Abrir ficha del cliente" data-core-hover-card="1" data-hover-entity-type="client" data-hover-entity-id="<?php echo $billingCustomerId; ?>"><?php echo s($billingCustomerName); ?></a><?php else: ?><span><?php echo s($billingCustomerName !== '' ? $billingCustomerName : 'Sin cliente'); ?></span><?php endif; ?></td>
                                    <td data-billing-col="status" data-core-list-column="status" class="px-4 py-3">
                                        <span class="pp-status-pill tracking-wide bg-transparent <?php echo $statusClass; ?>"><?php echo s($statusLabel); ?></span>
                                    </td>
                                    <td data-billing-col="fiscal" data-core-list-column="fiscal" class="px-4 py-3">
                                        <div class="flex flex-col gap-1">
                                            <span class="pp-status-pill tracking-wide bg-transparent <?php echo s($fiscalClassMap[$fiscalValue] ?? 'pp-status-draft'); ?>"><?php echo s($fiscalLabelMap[$fiscalValue] ?? strtoupper($fiscalValue)); ?></span>
                                            <?php if (trim((string) ($hasCancellation ? ($row['cancellation_response_csv'] ?? '') : ($row['verifactu_response_csv'] ?? ''))) !== ''): ?>
                                                <span class="label-mono text-[10px] text-secondary uppercase">CSV <?php echo s((string) ($hasCancellation ? $row['cancellation_response_csv'] : $row['verifactu_response_csv'])); ?></span>
                                            <?php elseif (trim((string) ($hasCancellation ? ($row['cancellation_last_error'] ?? '') : ($row['verifactu_last_error'] ?? ''))) !== ''): ?>
                                                <span class="text-[11px] text-rose-600 line-clamp-2"><?php echo s((string) ($hasCancellation ? $row['cancellation_last_error'] : $row['verifactu_last_error'])); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-billing-col="total" data-core-list-column="total" class="px-4 py-3 text-right font-semibold text-primary whitespace-nowrap"><?php echo number_format((float) ($row['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                                    <td data-billing-col="actions" data-core-list-column="actions" class="px-4 py-3 text-right">
                                        <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                            <button type="button" data-core-document-export-preview="1" data-core-document-export-preview-modal="billing-list-quick-preview" data-core-document-export-preview-type="billing" data-core-document-export-preview-id="<?php echo (int) ($row['id'] ?? 0); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Ver documento">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6.75 9.75-6.75S21.75 12 21.75 12 18.25 18.75 12 18.75 2.25 12 2.25 12Z"/><circle cx="12" cy="12" r="2.75"/></svg>
                                            </button>
                                            <button type="button" data-billing-pdf="<?php echo s((string) json_encode($billingPdfPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Descargar PDF">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3.75v10.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 10.5 3.75 3.75 3.75-3.75"/><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5h15"/></svg>
                                            </button>
                                            <?php if ($isDraft): ?>
                                                <button type="button" hx-get="router.php?view=gestion&section=facturacion&mode=composer&billing_id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=facturacion&mode=composer&billing_id=<?php echo (int) ($row['id'] ?? 0); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Editar">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 3.487 3.651 3.651M18.75 13.5V21H3v-15h7.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 15.75 20.513 1.237a1.5 1.5 0 0 1 2.12 2.121L8.122 17.87 6 18l.128-2.122Z"/></svg>
                                                </button>
                                                <form method="post" hx-post="router.php?view=gestion&section=facturacion&mode=list" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="Se eliminará este borrador fiscal. Esta acción no se puede deshacer." class="inline-flex">
                                                    <input type="hidden" name="_action" value="delete_billing_draft">
                                                    <input type="hidden" name="target_invoice_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar borrador">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5h15"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.75h4.5a.75.75 0 0 1 .75.75V7.5H9V4.5a.75.75 0 0 1 .75-.75Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5 7.5 19.5a1.5 1.5 0 0 0 1.5 1.5h6a1.5 1.5 0 0 0 1.5-1.5l.75-12"/><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 11.25v5.25M13.5 11.25v5.25"/></svg>
                                                    </button>
                                                </form>
                                                <form method="post" hx-post="router.php?view=gestion&section=facturacion" hx-target="#main-content" hx-swap="innerHTML" class="inline-flex">
                                                    <input type="hidden" name="_action" value="issue_billing_draft">
                                                    <input type="hidden" name="target_invoice_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="<?php echo $billingIsTestEnvironment ? 'Crear simulación TST sin validez fiscal' : 'Emitir borrador'; ?>">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12h15"/><path stroke-linecap="round" stroke-linejoin="round" d="m13.5 7.5 6 4.5-6 4.5"/></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!$isDraft && !$isTest && !$hasCancellation && in_array(strtolower((string) ($row['verifactu_status'] ?? '')), ['draft', 'ready', 'retryable_error', 'failed', 'incorrect', 'rejected', 'error'], true)): ?>
                                                <form method="post" hx-post="router.php?view=gestion&section=facturacion" hx-target="#main-content" hx-swap="innerHTML" class="inline-flex">
                                                    <input type="hidden" name="_action" value="submit_billing_invoice">
                                                    <input type="hidden" name="target_invoice_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Encolar envío a AEAT">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 10 3 3 5-6"/></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!$isDraft && !$isTest && !$hasCancellation): ?>
                                                <form method="post" hx-post="router.php?view=gestion&section=facturacion" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="Se creará un borrador rectificativo por diferencias enlazado a esta factura. La factura original no se modificará. ¿Continuar?" class="inline-flex">
                                                    <input type="hidden" name="_action" value="create_billing_rectification">
                                                    <input type="hidden" name="target_invoice_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Crear factura rectificativa">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 6.75h10.75a4.5 4.5 0 0 1 0 9H13.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m7.5 3.75-3 3 3 3"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 17.25H8.75a4.5 4.5 0 0 1 0-9H10.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m16.5 20.25 3-3-3-3"/></svg>
                                                    </button>
                                                </form>
                                                <form method="post" hx-post="router.php?view=gestion&section=facturacion" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="Se generará un Registro de Anulación VERI*FACTU encadenado. La factura original no se borrará ni se modificará. Úsalo solo si la factura debe anularse, no para corregir importes. ¿Continuar?" class="inline-flex">
                                                    <input type="hidden" name="_action" value="cancel_billing_invoice">
                                                    <input type="hidden" name="target_invoice_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Generar registro de anulación">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636a9 9 0 1 0 0 12.728M18.364 5.636V10.5m0-4.864H13.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 9 6 6m0-6-6 6"/></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($hasCancellation && in_array($cancellationRaw, ['ready', 'retryable_error', 'failed', 'rejected'], true)): ?>
                                                <form method="post" hx-post="router.php?view=gestion&section=facturacion" hx-target="#main-content" hx-swap="innerHTML" class="inline-flex">
                                                    <input type="hidden" name="_action" value="submit_billing_cancellation">
                                                    <input type="hidden" name="cancellation_id" value="<?php echo $cancellationId; ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Encolar anulación a AEAT">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 10 3 3 5-6"/></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!$isDraft && !$hasCancellation && \App\Billing\Verifactu\FiscalLifecycleService::runtimeMode() === 'local'): ?>
                                                <form method="post" hx-post="router.php?view=gestion&section=facturacion" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="<?php echo $isTest ? 'Se eliminará esta simulación TST local. ¿Continuar?' : 'Solo se puede revertir la última factura de esta serie local. ¿Continuar?'; ?>" class="inline-flex">
                                                    <input type="hidden" name="_action" value="delete_local_issued_billing_invoice">
                                                    <input type="hidden" name="target_invoice_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="<?php echo $isTest ? 'Eliminar simulación TST local' : 'Revertir última factura local'; ?>">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12a8.25 8.25 0 1 0 2.418-5.832L3.75 8.25M3.75 3.75v4.5h4.5"/></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
        <?php endforeach; ?>
        <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>

        <?php ob_start(); ?>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary">Estado</span>
                    <select name="billing_status" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($billingStatusFilterOptions as $filterValue => $filterLabel): ?>
                            <option value="<?php echo s($filterValue); ?>" <?php echo $billingListStatusFilter === $filterValue ? 'selected' : ''; ?>><?php echo s($filterLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary">Estado fiscal</span>
                    <select name="billing_fiscal" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($billingFiscalFilterOptions as $filterValue => $filterLabel): ?>
                            <option value="<?php echo s($filterValue); ?>" <?php echo $billingListFiscalFilter === $filterValue ? 'selected' : ''; ?>><?php echo s($filterLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
        <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
        <?php
            // CRMUI-040: sin min-w fijo en la tabla; el ancho mínimo real ya lo fijan las columnas
            // (ver ListColumn arriba), que suman ~790px tras compactar chips y celda documento.
            $coreListTableClass = 'w-full text-left border-collapse';
            $coreListTableBodyClass = 'divide-y divide-secondary/10 bg-surface';
            include __DIR__ . '/core_list_complete.php';
        ?>
    <?php endif; ?>

    <?php if ($billingViewMode === 'composer'): ?>
    <section id="billing-composer" class="billing-composer-quick rounded-[1.75rem] border border-secondary/10 bg-surface/95 shadow-[0_24px_70px_-42px_rgba(15,23,42,0.36)] overflow-hidden">
        <form id="billing-composer-form" method="post" hx-post="router.php?view=gestion&section=facturacion" hx-push-url="admin.php?view=gestion&section=facturacion&mode=list" hx-target="#main-content" hx-swap="innerHTML" class="billing-workspace-grid min-w-0" data-doc-config='<?php echo s((string) json_encode($billingDocumentTypeDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>' data-tax-catalog='<?php echo s((string) json_encode($billingTaxCatalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>'>
            <input type="hidden" name="_action" value="save_billing_draft">
            <input type="hidden" name="billing_id" value="<?php echo $billingId > 0 ? (int) $billingId : 0; ?>">
            <input type="hidden" name="lines_json" id="billing-lines-json" value="<?php echo s((string) $billingForm['lines_json']); ?>">
            <input type="hidden" name="series_code" id="billing-series-code" value="<?php echo s((string) $billingForm['series_code']); ?>">
            <input type="hidden" name="invoice_number" id="billing-invoice-number" value="<?php echo s((string) $billingForm['invoice_number']); ?>">
            <input type="hidden" name="currency" id="billing-currency" value="<?php echo s((string) $billingForm['currency']); ?>">
            <input type="hidden" name="template_key" id="billing-template-key" value="<?php echo s((string) $billingForm['template_key']); ?>">
            <input type="hidden" name="tax_rate" id="billing-tax-rate" value="<?php echo s((string) $billingForm['tax_rate']); ?>">
            <input type="hidden" name="irpf_rate" id="billing-irpf-rate" value="<?php echo s((string) $billingForm['irpf_rate']); ?>">

            <section class="billing-new-document" data-billing-new-document x-data="{ optionsOpen: false }">
                <div class="billing-new-document__head"><div><p class="label-mono text-[10px] text-secondary">Facturación</p><h4>Nueva factura</h4><p>Empieza por los conceptos. Los datos fiscales se completan cuando los necesites.</p></div><div class="billing-new-document__actions"><button type="button" @click="optionsOpen=!optionsOpen" x-text="optionsOpen ? 'Cerrar opciones' : 'Opciones'"></button><button type="button" data-billing-new-preview>Vista previa</button></div></div>
                <div class="billing-new-document__context"><label><span>Cliente</span><select class="<?php echo ui_field_classes('select'); ?>" data-billing-new-field="customer_name" data-core-select data-core-select-placeholder="Buscar cliente (opcional)" data-core-select-options-count="12"><option value="">Sin cliente</option><?php foreach ($billingClients as $clientRow): ?><option value="<?php echo s((string) ($clientRow['name'] ?? '')); ?>" <?php echo (string) ($billingForm['customer_name'] ?? '') === (string) ($clientRow['name'] ?? '') ? 'selected' : ''; ?>><?php echo s(trim((string) ($clientRow['name'] ?? '') . ' · ' . (string) ($clientRow['dni'] ?? ''))); ?></option><?php endforeach; ?></select></label><label><span>Documento</span><select class="<?php echo ui_field_classes('select'); ?>" data-billing-new-field="doc_type"><?php foreach ($billingAllowedDocTypes as $docType): ?><option value="<?php echo s($docType); ?>" <?php echo $billingForm['doc_type'] === $docType ? 'selected' : ''; ?>><?php echo s($billingDocTypeLabel($docType)); ?></option><?php endforeach; ?></select></label><label><span>Fecha</span><input class="<?php echo ui_field_classes('text'); ?>" type="text" data-billing-new-field="issue_date" value="<?php echo s((string) $billingForm['issue_date']); ?>" data-core-datepicker data-core-datepicker-clearable="false" data-core-datepicker-presets="today,+1d" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"></label><label><span>Vencimiento</span><input class="<?php echo ui_field_classes('text'); ?>" type="text" data-billing-new-field="due_date" value="<?php echo s((string) $billingForm['due_date']); ?>" data-core-datepicker data-core-datepicker-clearable="false" data-core-datepicker-presets="+7d,+15d,+30d" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" placeholder="Opcional"></label></div>
                <div x-cloak x-show="optionsOpen" x-transition class="billing-new-document__options"><div class="grid gap-3 md:grid-cols-3"><label><span>NIF / CIF</span><input class="<?php echo ui_field_classes('text'); ?>" data-billing-new-field="customer_tax_id" value="<?php echo s((string) $billingForm['customer_tax_id']); ?>"></label><label><span>País</span><input class="<?php echo ui_field_classes('text'); ?>" data-billing-new-field="customer_country" value="<?php echo s((string) $billingForm['customer_country']); ?>"></label><label><span>Forma de pago</span><select class="<?php echo ui_field_classes('select'); ?>" data-billing-new-field="payment_method"><?php foreach (['Transferencia', 'Tarjeta', 'Bizum', 'Efectivo', 'Domiciliacion'] as $paymentMethod): ?><option value="<?php echo s($paymentMethod); ?>" <?php echo $billingForm['payment_method'] === $paymentMethod ? 'selected' : ''; ?>><?php echo s($paymentMethod); ?></option><?php endforeach; ?></select></label><label><span>Dirección fiscal</span><input class="<?php echo ui_field_classes('text'); ?>" data-billing-new-field="customer_address" value="<?php echo s((string) $billingForm['customer_address']); ?>"></label><label><span>Código postal</span><input class="<?php echo ui_field_classes('text'); ?>" data-billing-new-field="customer_zip_code" value="<?php echo s((string) $billingForm['customer_zip_code']); ?>"></label><label><span>Ciudad</span><input class="<?php echo ui_field_classes('text'); ?>" data-billing-new-field="customer_city" value="<?php echo s((string) $billingForm['customer_city']); ?>"></label><label><span>Provincia</span><input class="<?php echo ui_field_classes('text'); ?>" data-billing-new-field="customer_province" value="<?php echo s((string) $billingForm['customer_province']); ?>"></label><label><span>IVA</span><select class="<?php echo ui_field_classes('select'); ?>" data-billing-new-field="tax_key"><?php foreach ($billingIvaOptions as $taxOption): ?><option value="<?php echo s((string) ($taxOption['key'] ?? '')); ?>" <?php echo (string) $billingForm['tax_key'] === (string) ($taxOption['key'] ?? '') ? 'selected' : ''; ?>><?php echo s((string) ($taxOption['name'] ?? 'IVA')); ?></option><?php endforeach; ?></select></label><label><span>IRPF</span><select class="<?php echo ui_field_classes('select'); ?>" data-billing-new-field="irpf_key"><?php foreach ($billingIrpfOptions as $taxOption): ?><option value="<?php echo s((string) ($taxOption['key'] ?? '')); ?>" <?php echo (string) $billingForm['irpf_key'] === (string) ($taxOption['key'] ?? '') ? 'selected' : ''; ?>><?php echo s((string) ($taxOption['name'] ?? 'IRPF')); ?></option><?php endforeach; ?></select></label></div><label class="mt-3 block"><span>Notas</span><textarea class="<?php echo ui_field_classes('textarea'); ?>" data-billing-new-field="notes" rows="3"><?php echo s((string) $billingForm['notes']); ?></textarea></label></div>
                <section class="billing-new-document__lines"><div class="billing-new-document__lines-head"><div><p class="label-mono text-[10px] text-secondary">Líneas de factura</p><p>Añade conceptos, cantidades e importes por línea.</p></div><button type="button" data-billing-new-add-line>+ Línea</button></div><div class="overflow-x-auto"><table><thead><tr><th>Concepto</th><th>Cant.</th><th>Precio</th><th>Total</th><th></th></tr></thead><tbody data-billing-new-lines></tbody></table></div></section>
                <div class="billing-new-document__foot"><p data-billing-new-total>Total: 0,00 EUR</p><div><button type="button" data-billing-new-preview>Vista previa</button><button type="submit" data-billing-new-save>Guardar borrador</button></div></div>
            </section>

            <aside class="billing-editor-pane min-w-0">
                <div class="billing-editor-toolbar">
                    <div>
                        <p class="label-mono text-[10px] uppercase">Facturación</p>
                        <h4 class="billing-editor-title">Nueva factura</h4>
                    </div>
                    <div class="billing-editor-toolbar-pills">
                        <button type="button" data-billing-options-toggle class="billing-editor-pill billing-editor-pill-muted <?php echo ui_badge_skin_classes('accent', 'soft'); ?>" aria-expanded="false">Opciones</button>
                        <button type="button" data-billing-preview-toggle class="billing-editor-pill billing-editor-pill-muted <?php echo ui_badge_skin_classes('accent', 'soft'); ?>" aria-expanded="false">Vista previa</button>
                        <span class="billing-editor-pill <?php echo ui_badge_skin_classes('accent', 'soft'); ?>">Borrador interno</span>
                    </div>
                </div>

                <section class="billing-quick-context" aria-label="Datos rápidos de factura">
                    <label><span>Cliente</span><input class="<?php echo ui_field_classes('text'); ?>" type="text" data-billing-quick-sync="billing-customer-name" list="billing-clients-list" value="<?php echo s((string) $billingForm['customer_name']); ?>" autocomplete="off" placeholder="Buscar cliente (opcional)"></label>
                    <label><span>Documento</span><select class="<?php echo ui_field_classes('select'); ?>" data-billing-quick-sync="billing-doc-type"><?php foreach ($billingAllowedDocTypes as $docType): ?><option value="<?php echo s($docType); ?>" <?php echo $billingForm['doc_type'] === $docType ? 'selected' : ''; ?>><?php echo s($billingDocTypeLabel($docType)); ?></option><?php endforeach; ?></select></label>
                    <label><span>Fecha</span><input class="<?php echo ui_field_classes('text'); ?>" type="text" data-billing-quick-sync="billing-issue-date" value="<?php echo s((string) $billingForm['issue_date']); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"></label>
                    <label><span>Vencimiento</span><input class="<?php echo ui_field_classes('text'); ?>" type="text" data-billing-quick-sync="billing-due-date" value="<?php echo s((string) $billingForm['due_date']); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" placeholder="Opcional"></label>
                </section>

                <div class="billing-editor-stack">
                <section class="billing-editor-card space-y-4" data-composer-block="header">
                    <div class="billing-editor-card-header" data-composer-toggle-block="header" tabindex="0" role="button" title="Click para colapsar o expandir esta sección" aria-expanded="true" aria-controls="billing-block-header-body">
                        <div class="billing-editor-card-heading">
                            <span class="billing-editor-card-index">01</span>
                            <p class="label-mono text-[10px] text-secondary uppercase">Documento</p>
                            <p class="billing-editor-card-title">Cabecera fiscal</p>
                        </div>
                        <div class="billing-editor-card-header-actions">
                            <span class="billing-editor-card-kicker <?php echo ui_badge_skin_classes('inverse', 'soft'); ?>">Serie, numeración y fechas</span>
                        </div>
                    </div>
                    <div class="billing-editor-card-body" id="billing-block-header-body">
                    <div class="flex flex-col gap-4">
                        <label class="space-y-2 text-sm max-w-xl">
                            <span class="label-mono text-[10px] text-secondary uppercase">Tipo</span>
                            <select name="doc_type" id="billing-doc-type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo de documento" class="<?php echo ui_field_classes('select'); ?>">
                                <?php foreach ($billingAllowedDocTypes as $docType): ?>
                                    <option value="<?php echo s($docType); ?>" <?php echo $billingForm['doc_type'] === $docType ? 'selected' : ''; ?>><?php echo s($billingDocTypeLabel($docType)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="space-y-2 text-sm">
                            <span class="label-mono text-[10px] text-secondary uppercase">Numeración gobernada</span>
                            <div class="billing-governed-doc-card">
                                <div class="billing-governed-doc-chip <?php echo ui_badge_skin_classes('accent', 'soft'); ?>">Borrador tipado</div>
                                <div class="billing-governed-doc-main">
                                    <strong id="billing-governed-series"><?php echo s((string) $billingForm['series_code']); ?></strong>
                                    <span id="billing-governed-number"><?php echo s((string) $billingForm['invoice_number']); ?></span>
                                </div>
                                <p class="billing-governed-doc-note"><?php echo $billingIsTestEnvironment ? 'El entorno de pruebas crea simulaciones TST sin validez fiscal: no reserva la numeración real ni remite a AEAT.' : 'Mientras sea borrador usa una línea interna por tipo. La numeración fiscal real se asigna al emitir.'; ?></p>
                            </div>
                        </div>
                        <label class="space-y-2 text-sm max-w-xl">
                            <span class="label-mono text-[10px] text-secondary uppercase">Fecha emisión</span>
                            <input type="text" name="issue_date" id="billing-issue-date" value="<?php echo s((string) $billingForm['issue_date']); ?>" data-core-datepicker data-core-datepicker-presets="today,+1d,clear" data-core-datepicker-placeholder="Selecciona fecha de emisión" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                        <label class="space-y-2 text-sm max-w-xl">
                            <span class="label-mono text-[10px] text-secondary uppercase">
                                Vencimiento
                                <span class="ml-1 inline-flex h-4 w-4 items-center justify-center rounded-full border border-secondary/15 text-[9px] text-secondary core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="Opcional. Si lo dejas vacío, el documento se guarda sin fecha de cobro comprometida." data-tooltip-placement="top">i</span>
                            </span>
                            <input type="text" name="due_date" id="billing-due-date" value="<?php echo s((string) $billingForm['due_date']); ?>" data-core-datepicker data-core-datepicker-presets="+7d,+15d,+30d,clear" data-core-datepicker-placeholder="Selecciona vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                            <span class="billing-editor-field-note">Puedes dejarlo vacío en borradores, albaranes o documentos sin vencimiento pactado.</span>
                        </label>
                    </div>
                    </div>
                </section>

                <section class="billing-editor-card space-y-4" data-composer-block="recipient">
                    <div class="billing-editor-card-header" data-composer-toggle-block="recipient" tabindex="0" role="button" title="Click para colapsar o expandir esta sección" aria-expanded="true" aria-controls="billing-block-recipient-body">
                        <div class="billing-editor-card-heading">
                            <span class="billing-editor-card-index">02</span>
                            <p class="label-mono text-[10px] text-secondary uppercase">Cliente</p>
                            <p class="billing-editor-card-title">Receptor del documento</p>
                        </div>
                        <div class="billing-editor-card-header-actions">
                            <span class="billing-editor-card-kicker <?php echo ui_badge_skin_classes('inverse', 'soft'); ?>">Autocompleta desde CRM</span>
                        </div>
                    </div>
                    <div class="billing-editor-card-body" id="billing-block-recipient-body">
                    <div class="flex flex-col gap-4">
                        <label class="space-y-2 text-sm">
                            <span class="label-mono text-[10px] text-secondary uppercase">Cliente / razón social</span>
                            <div class="billing-client-search-shell">
                                <span class="billing-client-search-icon">⌕</span>
                                <input type="text" name="customer_name" id="billing-customer-name" list="billing-clients-list" value="<?php echo s((string) $billingForm['customer_name']); ?>" class="pl-[2.6rem] <?php echo ui_field_classes('text'); ?>" autocomplete="off" placeholder="Buscar cliente por nombre o razón social">
                            </div>
                            <datalist id="billing-clients-list">
                                <?php foreach ($billingClients as $clientRow): ?>
                                    <option
                                        value="<?php echo s((string) ($clientRow['name'] ?? '')); ?>"
                                        data-tax-id="<?php echo s((string) ($clientRow['dni'] ?? '')); ?>"
                                        data-address="<?php echo s((string) ($clientRow['address'] ?? '')); ?>"
                                        data-zip-code="<?php echo s((string) ($clientRow['zip_code'] ?? '')); ?>"
                                        data-city="<?php echo s((string) ($clientRow['city'] ?? '')); ?>"
                                        data-province="<?php echo s((string) ($clientRow['province'] ?? '')); ?>"
                                        data-country="<?php echo s((string) ($clientRow['country'] ?? 'España')); ?>"
                                        label="<?php echo s(trim((string) ($clientRow['name'] ?? '') . ' · ' . (string) ($clientRow['dni'] ?? ''))); ?>"
                                    ></option>
                                <?php endforeach; ?>
                            </datalist>
                            <span class="billing-editor-field-note">Escribe para autocompletar desde clientes existentes del CRM.</span>
                        </label>
                        <label class="space-y-2 text-sm max-w-xl">
                            <span class="label-mono text-[10px] text-secondary uppercase">NIF / CIF</span>
                            <input type="text" name="customer_tax_id" id="billing-customer-tax-id" value="<?php echo s((string) $billingForm['customer_tax_id']); ?>" data-core-mask="dni_nie" class="<?php echo ui_field_classes('text'); ?> uppercase">
                        </label>
                        <label class="space-y-2 text-sm max-w-xl">
                            <span class="label-mono text-[10px] text-secondary uppercase">País</span>
                            <input type="text" name="customer_country" id="billing-customer-country" value="<?php echo s((string) $billingForm['customer_country']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                        <label class="space-y-2 text-sm">
                            <span class="label-mono text-[10px] text-secondary uppercase">Dirección fiscal</span>
                            <input type="text" name="customer_address" id="billing-customer-address" value="<?php echo s((string) $billingForm['customer_address']); ?>" class="<?php echo ui_field_classes('text'); ?>" placeholder="Calle, número, puerta...">
                        </label>
                        <label class="space-y-2 text-sm max-w-xl">
                            <span class="label-mono text-[10px] text-secondary uppercase">Código postal</span>
                            <input type="text" name="customer_zip_code" id="billing-customer-zip-code" value="<?php echo s((string) $billingForm['customer_zip_code']); ?>" data-core-mask="postal_es" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                        <label class="space-y-2 text-sm max-w-xl">
                            <span class="label-mono text-[10px] text-secondary uppercase">Ciudad</span>
                            <input type="text" name="customer_city" id="billing-customer-city" value="<?php echo s((string) $billingForm['customer_city']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                        <label class="space-y-2 text-sm">
                            <span class="label-mono text-[10px] text-secondary uppercase">Provincia</span>
                            <input type="text" name="customer_province" id="billing-customer-province" value="<?php echo s((string) $billingForm['customer_province']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                        <label class="space-y-2 text-sm">
                            <span class="label-mono text-[10px] text-secondary uppercase">Descripción comercial</span>
                            <input type="text" name="description" id="billing-description" value="<?php echo s((string) $billingForm['description']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                    </div>
                    </div>
                </section>

                <section class="billing-editor-card space-y-4" data-composer-block="lines">
                    <div class="billing-editor-card-header" data-composer-toggle-block="lines" tabindex="0" role="button" title="Click para colapsar o expandir esta sección" aria-expanded="true" aria-controls="billing-block-lines-body">
                        <div class="billing-editor-card-heading">
                            <span class="billing-editor-card-index">03</span>
                            <p class="label-mono text-[10px] text-secondary uppercase">Líneas</p>
                            <p class="billing-editor-card-title">Conceptos y cantidades</p>
                        </div>
                        <div class="billing-editor-card-header-actions">
                            <span class="billing-editor-card-kicker <?php echo ui_badge_skin_classes('inverse', 'soft'); ?>">Editor único + preview viva</span>
                        </div>
                    </div>
                    <div class="billing-editor-card-body" id="billing-block-lines-body">
                    <div class="billing-line-single-editor">
                        <div class="billing-line-single-top">
                            <div>
                                <span class="billing-line-editor-badge <?php echo ui_badge_skin_classes('inverse', 'soft'); ?>" id="billing-line-editor-badge">Nueva línea</span>
                                <p class="billing-line-editor-help">Pulsa en una línea de la vista previa para traerla aquí y actualizarla.</p>
                            </div>
                            <div class="billing-line-single-total" id="billing-line-editor-total">0,00 €</div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-[1.2fr_.35fr_.45fr] gap-3 items-end">
                            <label class="space-y-2 text-sm">
                                <span class="label-mono text-[10px] text-secondary uppercase">
                                    Concepto
                                    <span class="ml-1 inline-flex h-4 w-4 items-center justify-center rounded-full border border-secondary/15 text-[9px] text-secondary core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="Acepta varias líneas. Úsalo para detallar entregables, tramos o condiciones del concepto." data-tooltip-placement="top">i</span>
                                </span>
                                <textarea id="billing-line-description" rows="3" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Descripción del servicio, producto o alcance facturable"></textarea>
                            </label>
                            <label class="space-y-2 text-sm">
                                <span class="label-mono text-[10px] text-secondary uppercase">Cant.</span>
                                <input type="number" min="0.01" step="0.01" id="billing-line-quantity" class="<?php echo ui_field_classes('text'); ?>" value="1">
                            </label>
                            <label class="space-y-2 text-sm">
                                <span class="label-mono text-[10px] text-secondary uppercase">Precio</span>
                                <input type="number" min="0" step="0.01" id="billing-line-unit-price" class="<?php echo ui_field_classes('text'); ?>" value="0.00">
                            </label>
                        </div>
                        <div class="billing-line-editor-inline-meta" id="billing-line-editor-inline-meta">0,00 x 0,00 € = 0,00 €</div>
                        <div class="billing-line-single-actions">
                            <button type="button" id="billing-line-save" class="<?php echo ui_button_classes('primary', 'md'); ?>">Añadir a la vista previa</button>
                            <button type="button" id="billing-line-duplicate" class="<?php echo ui_button_classes('secondary', 'md'); ?>" hidden>Añadir como nueva</button>
                            <button type="button" id="billing-line-reset" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Nueva vacía</button>
                            <button type="button" id="billing-line-delete" class="<?php echo ui_button_classes('danger', 'md'); ?>" hidden>Eliminar cargada</button>
                        </div>
                    </div>
                    </div>
                </section>

                <section class="billing-editor-card space-y-4" data-composer-block="close">
                    <div class="billing-editor-card-header" data-composer-toggle-block="close" tabindex="0" role="button" title="Click para colapsar o expandir esta sección" aria-expanded="true" aria-controls="billing-block-close-body">
                        <div class="billing-editor-card-heading">
                            <span class="billing-editor-card-index">04</span>
                            <p class="label-mono text-[10px] text-secondary uppercase">Importes</p>
                            <p class="billing-editor-card-title">Fiscalidad y cobro</p>
                        </div>
                        <div class="billing-editor-card-header-actions">
                            <span class="billing-editor-card-kicker <?php echo ui_badge_skin_classes('inverse', 'soft'); ?>">IVA, forma de pago y notas</span>
                        </div>
                    </div>
                    <div class="billing-editor-card-body" id="billing-block-close-body">
                    <div class="flex flex-col gap-4">
                    <label class="space-y-2 text-sm max-w-xl">
                        <span class="label-mono text-[10px] text-secondary uppercase">IVA</span>
                        <select name="tax_key" id="billing-tax-key" data-core-select data-core-select-search="false" data-core-select-placeholder="IVA" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($billingIvaOptions as $taxOption): ?>
                                <option
                                    value="<?php echo s((string) ($taxOption['key'] ?? '')); ?>"
                                    data-rate="<?php echo s(number_format((float) ($taxOption['rate'] ?? 0), 2, '.', '')); ?>"
                                    <?php echo (string) $billingForm['tax_key'] === (string) ($taxOption['key'] ?? '') ? 'selected' : ''; ?>
                                ><?php echo s((string) ($taxOption['name'] ?? 'IVA')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-2 text-sm max-w-xl">
                        <span class="label-mono text-[10px] text-secondary uppercase">IRPF</span>
                        <select name="irpf_key" id="billing-irpf-key" data-core-select data-core-select-search="false" data-core-select-placeholder="IRPF" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($billingIrpfOptions as $taxOption): ?>
                                <option
                                    value="<?php echo s((string) ($taxOption['key'] ?? '')); ?>"
                                    data-rate="<?php echo s(number_format((float) ($taxOption['rate'] ?? 0), 2, '.', '')); ?>"
                                    <?php echo (string) $billingForm['irpf_key'] === (string) ($taxOption['key'] ?? '') ? 'selected' : ''; ?>
                                ><?php echo s((string) ($taxOption['name'] ?? 'IRPF')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-2 text-sm max-w-xl">
                        <span class="label-mono text-[10px] text-secondary uppercase">Forma de pago</span>
                        <select name="payment_method" id="billing-payment-method" data-core-select data-core-select-search="false" data-core-select-placeholder="Forma de pago" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach (['Transferencia', 'Tarjeta', 'Bizum', 'Efectivo', 'Domiciliacion'] as $paymentMethod): ?>
                                <option value="<?php echo s($paymentMethod); ?>" <?php echo $billingForm['payment_method'] === $paymentMethod ? 'selected' : ''; ?>><?php echo s($paymentMethod); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-2 text-sm">
                        <span class="label-mono text-[10px] text-secondary uppercase">
                            Notas
                            <span class="ml-1 inline-flex h-4 w-4 items-center justify-center rounded-full border border-secondary/15 text-[9px] text-secondary core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="Se reflejan tal cual en la vista previa del documento. Úsalas para condiciones, observaciones o aclaraciones de cobro." data-tooltip-placement="top">i</span>
                        </span>
                        <textarea name="notes" id="billing-notes" rows="4" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Condiciones de pago, observaciones internas visibles en el documento, notas legales..."><?php echo s((string) $billingForm['notes']); ?></textarea>
                        <div class="billing-editor-field-note flex items-center justify-between gap-3">
                            <span>Vista previa en vivo. Mantén aquí solo texto que deba aparecer realmente en el documento.</span>
                            <span id="billing-notes-counter">0 caracteres</span>
                        </div>
                    </label>
                    </div>
                    </div>
                </section>

                <div class="billing-editor-actions">
                    <?php if ($billingId > 0): ?>
                        <button type="button" hx-get="router.php?view=gestion&section=facturacion" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gestion&section=facturacion" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Nuevo limpio</button>
                    <?php endif; ?>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar borrador</button>
                </div>
                </div>
            </aside>

            <main class="billing-preview-pane min-w-0">
                <div class="billing-preview-sticky mx-auto max-w-[880px]">
                    <div class="billing-preview-topbar">
                        <div class="billing-composer-topmeta billing-preview-customer-context">
                            <div class="billing-composer-topmeta-summary">
                                <span class="billing-composer-topmeta-avatar" id="billing-editor-customer-avatar-top"><?php echo s(mb_strtoupper(mb_substr(trim((string) ($billingForm['customer_name'] ?: 'C')), 0, 1))); ?></span>
                                <div class="min-w-0">
                                    <p id="billing-composer-summary-name" class="billing-composer-topmeta-name"><?php echo s((string) ($billingForm['customer_name'] !== '' ? $billingForm['customer_name'] : 'Cliente pendiente de seleccionar')); ?></p>
                                    <p id="billing-composer-summary-meta" class="billing-composer-topmeta-meta"><?php echo s(trim((string) ($billingForm['customer_tax_id'] ?: 'Sin NIF/CIF') . ' · ' . (string) ($billingForm['customer_country'] ?: 'Sin país'))); ?></p>
                                </div>
                            </div>
                        </div>
                        <div class="billing-preview-topbar-actions">
                            <span class="<?php echo ui_badge_classes('warning', 'soft', 'md', true); ?>">No emitido</span>
                            <button type="button" data-billing-preview-close class="<?php echo ui_button_classes('secondary', 'md', true); ?> ml-2" aria-label="Cerrar vista previa">×</button>
                        </div>
                    </div>
                    <div class="billing-preview-frame">
                    <?php
                    echo BillingDocumentRenderer::render(
                        [
                            'doc_type' => $billingForm['doc_type'],
                            'doc_type_label' => $billingDocTypeLabel((string) $billingForm['doc_type']),
                            'series_code' => $billingForm['series_code'],
                            'invoice_number' => $billingForm['invoice_number'],
                            'issue_date' => $billingForm['issue_date'],
                            'due_date' => $billingForm['due_date'],
                            'customer_name' => $billingForm['customer_name'],
                            'customer_email' => $billingForm['customer_email'],
                            'customer_tax_id' => $billingForm['customer_tax_id'],
                            'customer_address' => $billingForm['customer_address'],
                            'customer_zip_code' => $billingForm['customer_zip_code'],
                            'customer_city' => $billingForm['customer_city'],
                            'customer_province' => $billingForm['customer_province'],
                            'customer_country' => $billingForm['customer_country'],
                            'description' => $billingForm['description'],
                            'notes' => $billingForm['notes'],
                            'payment_method' => $billingForm['payment_method'],
                            'tax_name' => (string) (($billingFindTaxOptionByKey('IVA', (string) $billingForm['tax_key'])['name'] ?? 'IVA')),
                            'tax_rate' => $billingForm['tax_rate'],
                            'irpf_name' => (string) (($billingFindTaxOptionByKey('IRPF', (string) $billingForm['irpf_key'])['name'] ?? 'Sin IRPF')),
                            'irpf_rate' => $billingForm['irpf_rate'],
                        ],
                        $billingBusiness,
                        $billingPreviewLines,
                        $billingRuntime
                    );
                    ?>
                    </div>
                </div>
            </main>
        </form>
    </section>
    <?php
    $coreDocumentPreviewId = 'billing-quick-preview';
    $coreDocumentPreviewTitleHtml = '<p class="core-pines-modal__eyebrow">Vista previa</p><h3 id="billing-quick-preview-title" class="core-pines-modal__title">Borrador de factura</h3>';
    ob_start();
    ?>
    <div class="grid gap-3 md:grid-cols-2"><section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[10px] text-secondary">EMISOR</p><p class="mt-1 font-semibold"><?php echo s((string) ($billingBusiness['legal_name'] ?: $billingBusiness['name'])); ?></p><p class="text-sm text-secondary"><?php echo s((string) ($billingBusiness['tax_id'] ?: 'NIF/CIF pendiente')); ?></p><p class="text-sm text-secondary"><?php echo s((string) ($billingBusiness['address'] ?: 'Dirección fiscal pendiente')); ?></p></section><section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[10px] text-secondary">DESTINATARIO</p><p data-billing-quick-recipient class="mt-1 font-semibold">Sin destinatario</p><p data-billing-quick-recipient-tax class="text-sm text-secondary">NIF/CIF pendiente</p><p data-billing-quick-recipient-address class="text-sm text-secondary">Dirección fiscal pendiente</p></section></div>
    <div class="mt-4 grid gap-2 text-sm sm:grid-cols-3"><p><span class="label-mono text-[10px] text-secondary">DOCUMENTO</span><span data-billing-quick-document class="mt-1 block font-semibold">Factura</span></p><p><span class="label-mono text-[10px] text-secondary">EMISIÓN</span><span data-billing-quick-issue-date class="mt-1 block font-semibold">—</span></p><p><span class="label-mono text-[10px] text-secondary">VENCIMIENTO</span><span data-billing-quick-due-date class="mt-1 block font-semibold">—</span></p></div>
    <div class="mt-5 overflow-x-auto"><table class="w-full min-w-[560px] text-sm"><thead class="border-b border-secondary/15 text-left label-mono text-[10px] uppercase text-secondary"><tr><th class="pb-3">Concepto</th><th class="pb-3 text-right">Cant.</th><th class="pb-3 text-right">Precio</th><th class="pb-3 text-right">Total</th></tr></thead><tbody data-billing-quick-lines></tbody></table></div>
    <dl class="ml-auto mt-5 max-w-sm space-y-2 text-sm"><div class="flex justify-between gap-5"><dt>Base imponible</dt><dd data-billing-quick-subtotal>0,00 EUR</dd></div><div class="flex justify-between gap-5"><dt data-billing-quick-tax-label>IVA</dt><dd data-billing-quick-tax>0,00 EUR</dd></div><div data-billing-quick-irpf-row class="flex justify-between gap-5"><dt data-billing-quick-irpf-label>IRPF</dt><dd data-billing-quick-irpf>−0,00 EUR</dd></div><div class="flex justify-between gap-5 border-t border-secondary/15 pt-2 text-base font-bold"><dt>Total</dt><dd data-billing-quick-total class="text-tertiary">0,00 EUR</dd></div></dl>
    <?php
    $coreDocumentPreviewContentHtml = trim((string) ob_get_clean());
    include __DIR__ . '/core_document_quick_preview.php';
    ?>
    <?php endif; ?>
    <?php if ($billingViewMode === 'list'): ?>
        <?php $coreDocumentExportQuickPreviewId = 'billing-list-quick-preview'; include __DIR__ . '/core_document_export_quick_preview.php'; ?>
    <?php endif; ?>
</section>

<style id="billing-preview-print-styles">
.billing-dashboard-kpi-shell {
    background:
        linear-gradient(180deg, rgba(255,255,255,0.38), rgba(255,255,255,0.22)),
        rgba(255,255,255,0.18);
}
.billing-dashboard-kpi-card {
    background: rgba(255,255,255,0.92);
    box-shadow: 0 18px 38px -34px rgba(15,23,42,0.12);
}
.billing-dashboard-analytics-shell,
.billing-dashboard-side-shell,
.billing-list-table-shell {
    background:
        linear-gradient(180deg, rgba(255,255,255,0.76), rgba(255,255,255,0.64)),
        rgba(255,255,255,0.58);
}
.billing-dashboard-analytics-hero,
.billing-dashboard-side-head,
.billing-list-table-toolbar {
    background: rgba(255,255,255,0.24);
}
.billing-dashboard-kpi-shell,
.billing-dashboard-analytics-shell,
.billing-dashboard-side-shell {
    position: relative;
}
.billing-dashboard-kpi-shell::before,
.billing-dashboard-analytics-shell::before,
.billing-dashboard-side-shell::before,
.billing-list-table-shell::before {
    content: '';
    position: absolute;
    inset: 0;
    background: radial-gradient(circle at top right, rgba(249,115,22,0.08), transparent 28%);
    pointer-events: none;
}
.billing-list-toolbar-btn,
.billing-list-order-box {
    background: rgba(255,255,255,0.94);
}
.billing-list-table-head {
    background: rgba(255,255,255,0.52);
}
.billing-list-table-row {
    background: rgba(255,255,255,0.28);
}
.billing-list-table-row:hover {
    background: rgba(255,255,255,0.62);
}
.billing-list-table-foot {
    background: rgba(255,255,255,0.16);
}
.billing-hero-shell {
    background:
        radial-gradient(circle at top right, rgba(249, 115, 22, 0.10), transparent 30%),
        linear-gradient(180deg, rgba(255,255,255,0.98), rgba(255,247,237,0.94));
}
.billing-workspace-grid {
    display: grid;
    grid-template-columns: 1fr;
}
.billing-composer-quick .billing-preview-pane {
    display: none;
}
.billing-composer-quick.is-preview-open .billing-preview-pane {
    display: block;
    position: fixed;
    inset: 1rem;
    z-index: 140;
    overflow: auto;
    padding: 1rem;
    border: 1px solid rgba(15, 23, 42, 0.14);
    border-radius: 1rem;
    background: color-mix(in srgb, var(--color-surface, #fff) 96%, transparent);
    box-shadow: 0 28px 80px rgba(15, 23, 42, 0.28);
}
.billing-composer-quick.is-preview-open .billing-preview-sticky {
    position: static;
}
.billing-editor-pane {
    padding: 1.1rem;
    background: linear-gradient(180deg, #1e293b 0%, #172033 100%);
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
}
.billing-editor-toolbar {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    padding-bottom: 0.8rem;
    margin-bottom: 1rem;
    border-bottom: 1px solid rgba(148, 163, 184, 0.16);
}
.billing-editor-title {
    margin-top: 0.25rem;
    font-family: Outfit, Inter, sans-serif;
    font-size: 1.35rem;
    line-height: 1;
    font-weight: 700;
    letter-spacing: -0.03em;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
}
.billing-editor-toolbar-pills {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}
.billing-composer-topmeta {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.5rem;
}
.billing-composer-topmeta-summary {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    max-width: 100%;
}
.billing-composer-topmeta-avatar {
    display: inline-flex;
    width: 2.2rem;
    height: 2.2rem;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    border: 1px solid var(--ds-semantic-inverse-accent-border, rgba(249, 115, 22, 0.24));
    background: rgba(249, 115, 22, 0.1);
    color: var(--color-tertiary, #f97316);
    font-weight: 800;
    flex-shrink: 0;
}
.billing-composer-topmeta-name {
    color: var(--color-primary, #0f172a);
    font-size: 0.95rem;
    font-weight: 700;
    line-height: 1.15;
    text-align: right;
}
.billing-composer-topmeta-meta {
    margin-top: 0.2rem;
    color: var(--color-secondary, #64748b);
    font-size: 0.78rem;
    line-height: 1.2;
    text-align: right;
}
.billing-editor-pill {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    padding: 0.55rem 0.85rem;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.16em;
    text-transform: uppercase;
}
.billing-editor-pill-muted {
    border-color: rgba(148, 163, 184, 0.18);
    background: rgba(15, 23, 42, 0.34);
    color: var(--ds-semantic-inverse-content, #cbd5e1);
}
.billing-editor-stack {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}
.billing-editor-rail {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.7rem;
    margin-bottom: 1rem;
}
.billing-editor-rail-step {
    display: flex;
    align-items: flex-start;
    gap: 0.8rem;
    border: 1px solid var(--ds-semantic-inverse-border, rgba(148, 163, 184, 0.14));
    border-radius: 1.15rem;
    background: rgba(255,255,255,0.04);
    padding: 0.9rem 0.95rem;
    min-height: 86px;
}
.billing-editor-rail-step strong {
    display: block;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
    font-size: 0.78rem;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.billing-editor-rail-step span {
    display: block;
    margin-top: 0.24rem;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-size: 0.72rem;
    line-height: 1.45;
}
.billing-editor-rail-step.is-active {
    border-color: rgba(249, 115, 22, 0.32);
    background: linear-gradient(135deg, var(--ds-semantic-inverse-accent-surface, rgba(249, 115, 22, 0.14)), rgba(15, 23, 42, 0.4));
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.06);
}
.billing-editor-rail-index {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    min-width: 2.2rem;
    height: 2.2rem;
    border-radius: 999px;
    border: 1px solid var(--ds-semantic-inverse-accent-border, rgba(249, 115, 22, 0.24));
    background: rgba(249, 115, 22, 0.12);
    color: var(--ds-semantic-inverse-accent-content, #fdba74) !important;
    font-size: 0.7rem !important;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    margin-top: 0.05rem;
    margin-bottom: 0 !important;
}
.billing-editor-overview {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 1rem;
    align-items: stretch;
    border: 1px solid rgba(249, 115, 22, 0.18);
    border-radius: 1.5rem;
    background: linear-gradient(135deg, rgba(30, 41, 59, 0.96), rgba(15, 23, 42, 0.94));
    padding: 1.1rem 1.15rem;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.05);
}
.billing-editor-overview-docline {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.6rem;
    margin-top: 0.45rem;
}
.billing-editor-overview-docnumber {
    font-family: Outfit, Inter, sans-serif;
    font-size: 1.2rem;
    font-weight: 700;
    letter-spacing: -0.03em;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
}
.billing-editor-overview-customer {
    margin-top: 0.7rem;
    color: var(--ds-semantic-inverse-content, #cbd5e1);
    font-size: 0.92rem;
    line-height: 1.45;
}
.billing-editor-overview-metrics {
    display: flex;
    align-items: stretch;
    gap: 0.75rem;
}
.billing-editor-metric {
    min-width: 96px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    border-radius: 1.1rem;
    border: 1px solid var(--ds-semantic-inverse-border, rgba(148, 163, 184, 0.14));
    background: rgba(255,255,255,0.04);
    padding: 0.8rem 0.9rem;
}
.billing-editor-metric-label {
    font-size: 0.68rem;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-weight: 700;
}
.billing-editor-metric strong {
    margin-top: 0.35rem;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
    font-size: 0.98rem;
    font-weight: 800;
}
.billing-editor-metric-total {
    background: var(--ds-semantic-inverse-accent-surface, rgba(249, 115, 22, 0.14));
    border-color: rgba(249, 115, 22, 0.22);
}
.billing-client-search-shell {
    position: relative;
}
.billing-client-search-icon {
    position: absolute;
    top: 50%;
    left: 1rem;
    transform: translateY(-50%);
    color: var(--color-secondary, #64748b);
    pointer-events: none;
    font-size: 0.9rem;
}
/*
 * EL HUECO DEL ICONO VIVE EN EL MARCADO, NO AQUI.
 *
 * Habia aqui `padding-left: 2.6rem !important` y era el ultimo trozo de piel
 * que esta hoja le seguia decidiendo a un campo YA MIGRADO: `!important` gana
 * a `px-3`, que la primitiva emite en `@layer utilities`. MEDIDO en Chromium
 * antes de retirarla, el buscador de cliente salia con 41,6 px de relleno
 * izquierdo y 12 px de derecho mientras el resto de su caja -alto 40, borde,
 * radio y cuerpo- ya salia de `.ui-field`: adopcion a medias.
 *
 * Ahora el hueco lo declara la utilidad `pl-[2.6rem]` en el propio campo, que
 * es donde vive el resto de su geometria. El icono no se mueve.
 */
.billing-editor-field-note {
    display: block;
    margin-top: 0.35rem;
    color: #64748b;
    font-size: 0.75rem;
    line-height: 1.45;
}
.billing-governed-doc-card {
    border-radius: 1.2rem;
    border: 1px solid rgba(249, 115, 22, 0.18);
    background: linear-gradient(180deg, rgba(255,255,255,0.05), rgba(255,255,255,0.02));
    padding: 0.95rem 1rem;
}
.billing-governed-doc-chip {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    padding: 0.35rem 0.6rem;
    font-size: 0.67rem;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}
.billing-governed-doc-main {
    display: flex;
    align-items: baseline;
    gap: 0.75rem;
    margin-top: 0.7rem;
}
.billing-governed-doc-main strong {
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
    font-family: Outfit, Inter, sans-serif;
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: -0.03em;
}
.billing-governed-doc-main span {
    color: var(--ds-semantic-inverse-content, #cbd5e1);
    font-family: 'Fira Code', monospace;
    font-size: 1rem;
    font-weight: 700;
}
.billing-governed-doc-note {
    margin-top: 0.5rem;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-size: 0.76rem;
    line-height: 1.45;
}
.billing-editor-card {
    border: 1px solid var(--ds-semantic-inverse-border, rgba(148, 163, 184, 0.14));
    border-radius: 1.5rem;
    background: linear-gradient(180deg, rgba(15, 23, 42, 0.94), rgba(9, 15, 28, 0.92));
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.03);
    padding: 1.15rem;
}
.billing-editor-governed-card {
    border-color: rgba(249, 115, 22, 0.16);
    background:
        radial-gradient(circle at top right, rgba(249,115,22,0.08), transparent 24%),
        linear-gradient(180deg, rgba(15, 23, 42, 0.94), rgba(9, 15, 28, 0.92));
}
.billing-editor-card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
    cursor: pointer;
    transition: opacity .2s ease;
}
.billing-editor-card-header:hover {
    opacity: 0.96;
}
.billing-editor-card-header:focus-visible {
    outline: 2px solid rgba(249, 115, 22, 0.45);
    outline-offset: 4px;
    border-radius: 1rem;
}
.billing-editor-card-header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    flex-wrap: wrap;
}
.billing-editor-card-heading {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
}
.billing-editor-card-index {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2rem;
    height: 2rem;
    border-radius: 0.75rem;
    background: linear-gradient(180deg, rgba(249,115,22,0.18), rgba(249,115,22,0.08));
    border: 1px solid rgba(249,115,22,0.2);
    color: var(--ds-semantic-inverse-accent-content, #fdba74);
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    flex-shrink: 0;
}
.billing-editor-card-title {
    margin-top: 0.25rem;
    font-size: 0.98rem;
    line-height: 1.25;
    font-weight: 700;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
}
.billing-editor-card-kicker {
    display: inline-flex;
    align-items: center;
    white-space: nowrap;
    border-radius: 999px;
    padding: 0.5rem 0.8rem;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}
.billing-editor-card-body {
    overflow: hidden;
}
.billing-editor-card.is-collapsed .billing-editor-card-body {
    display: none;
}
.billing-editor-card.is-collapsed {
    padding-bottom: 1rem;
}
.billing-editor-card.is-collapsed .billing-editor-card-header {
    margin-bottom: 0;
}
.billing-governed-issuer-shell {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}
.billing-governed-issuer-identity {
    display: flex;
    align-items: center;
    gap: 0.95rem;
    padding-bottom: 0.2rem;
}
.billing-governed-issuer-avatar {
    width: 3rem;
    height: 3rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 1rem;
    background: var(--ds-semantic-inverse-accent-surface, rgba(249, 115, 22, 0.14));
    border: 1px solid rgba(249, 115, 22, 0.22);
    color: var(--ds-semantic-inverse-accent-content, #fdba74);
    font-family: Outfit, Inter, sans-serif;
    font-size: 1rem;
    font-weight: 800;
    flex-shrink: 0;
}
.billing-governed-issuer-logo {
    width: 3.2rem;
    height: 3.2rem;
    object-fit: contain;
    border-radius: 0.9rem;
    background: rgba(255,255,255,0.96);
    padding: 0.45rem;
    flex-shrink: 0;
}
.billing-governed-issuer-meta {
    min-width: 0;
}
.billing-governed-issuer-name {
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
    font-size: 1rem;
    line-height: 1.2;
    font-weight: 700;
}
.billing-governed-issuer-note {
    margin-top: 0.3rem;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-size: 0.76rem;
    line-height: 1.45;
}
.billing-governed-issuer-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.85rem;
}
.billing-governed-issuer-block {
    border-radius: 1.1rem;
    border: 1px solid rgba(148, 163, 184, 0.12);
    background: rgba(255,255,255,0.04);
    padding: 0.95rem;
}
.billing-governed-issuer-label {
    display: block;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-size: 0.66rem;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    font-weight: 700;
}
.billing-governed-issuer-block strong {
    display: block;
    margin-top: 0.55rem;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
    font-size: 0.88rem;
    line-height: 1.35;
    font-weight: 700;
}
.billing-governed-issuer-block p {
    margin-top: 0.35rem;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-size: 0.76rem;
    line-height: 1.5;
}
.billing-governed-issuer-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem;
}
.billing-governed-link {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    border: 1px solid rgba(249, 115, 22, 0.22);
    background: rgba(249, 115, 22, 0.1);
    color: var(--ds-semantic-inverse-accent-content, #fdba74);
    padding: 0.6rem 0.9rem;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    text-decoration: none;
    transition: background 180ms ease, color 180ms ease, border-color 180ms ease;
}
.billing-governed-link:hover {
    background: var(--ds-semantic-inverse-accent, #f97316);
    color: #fff;
    border-color: var(--ds-semantic-inverse-accent, #f97316);
}
.billing-client-hint {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    border-radius: 1.1rem;
    border: 1px dashed rgba(148, 163, 184, 0.18);
    background: rgba(255,255,255,0.03);
    padding: 0.9rem 1rem;
}
.billing-client-card {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    border-radius: 1.2rem;
    border: 1px solid rgba(148, 163, 184, 0.14);
    background: linear-gradient(180deg, rgba(255,255,255,0.04), rgba(255,255,255,0.02));
    padding: 0.95rem 1rem;
}
.billing-client-card-avatar {
    width: 2.8rem;
    height: 2.8rem;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(249, 115, 22, 0.14);
    border: 1px solid rgba(249, 115, 22, 0.22);
    color: #fdba74;
    font-family: Outfit, Inter, sans-serif;
    font-size: 1rem;
    font-weight: 800;
    flex-shrink: 0;
}
.billing-client-card-content {
    min-width: 0;
}
.billing-client-card-name {
    color: var(--color-neutral, #f8fafc);
    font-size: 0.96rem;
    line-height: 1.3;
    font-weight: 700;
}
.billing-client-hint-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 999px;
    background: rgba(249, 115, 22, 0.14);
    color: #fdba74;
    font-size: 0.9rem;
    font-weight: 800;
    flex-shrink: 0;
}
.billing-client-hint-title {
    color: var(--color-neutral, #f8fafc);
    font-size: 0.86rem;
    font-weight: 700;
}
.billing-client-hint-body {
    margin-top: 0.2rem;
    color: #94a3b8;
    font-size: 0.82rem;
    line-height: 1.5;
}
.billing-editor-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.75rem;
    padding-top: 0.25rem;
}
.billing-preview-pane {
    padding: 1rem;
    background:
        radial-gradient(circle at top, rgba(255,255,255,0.92), rgba(248,250,252,0.94) 48%, rgba(241,245,249,0.98));
}
.billing-preview-frame {
    padding: 0.9rem;
    border-radius: 1.35rem;
    background:
        radial-gradient(circle at top right, rgba(249,115,22,0.12), transparent 22%),
        linear-gradient(180deg, rgba(15, 23, 42, 0.98), rgba(30, 41, 59, 0.95));
    box-shadow:
        inset 0 1px 0 rgba(255,255,255,0.05),
        0 32px 64px -52px rgba(15,23,42,0.55);
}
.billing-preview-sticky {
    position: relative;
}
.billing-preview-topbar {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.9rem;
    margin-bottom: 0.7rem;
}
.billing-preview-customer-context {
    margin-left: auto;
}
.billing-preview-topbar-actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}
.billing-preview-print-cta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    border: 1px solid rgba(249,115,22,0.28);
    background: rgba(249,115,22,0.14);
    color: var(--color-surface, #fff);
    padding: 0.78rem 1rem;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.16em;
    text-transform: uppercase;
    cursor: pointer;
    transition: background 180ms ease, border-color 180ms ease, transform 180ms ease;
}
.billing-preview-print-cta:hover {
    background: #f97316;
    border-color: #f97316;
    transform: translateY(-1px);
}
.billing-editor-pane .label-mono,
.billing-editor-pane .text-secondary {
    color: var(--ds-semantic-inverse-content-muted, #94a3b8) !important;
}
.billing-editor-pane .text-primary {
    color: var(--ds-semantic-inverse-content-strong, #f8fafc) !important;
}
.billing-editor-pane input:not(.ui-field),
.billing-editor-pane select:not(.ui-field),
.billing-editor-pane textarea:not(.ui-field) {
    background: var(--ds-semantic-inverse-surface, #0f172a) !important;
    border-color: #334155 !important;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc) !important;
}
.billing-editor-pane input:not(.ui-field)::placeholder,
.billing-editor-pane textarea:not(.ui-field)::placeholder {
    color: #64748b !important;
}
.billing-editor-pane .bg-slate-50\/70,
.billing-editor-pane .bg-white,
.billing-editor-pane .bg-surface {
    background-color: var(--ds-semantic-inverse-surface, #0f172a) !important;
}
.billing-editor-pane .border-secondary\/10 {
    border-color: #334155 !important;
}
.billing-editor-pane button.bg-white,
.billing-editor-pane button.border-secondary\/10.bg-white {
    background: rgba(255,255,255,0.96) !important;
    color: var(--ds-semantic-inverse-surface, #0f172a) !important;
}
.billing-payment-pill {
    margin-top: 1rem;
    font-size: 0.82rem;
    color: #475569;
}
.billing-bank-panel {
    margin-top: 1rem;
    padding: 0.95rem 1rem;
    border-radius: 1rem;
    border: 1px solid rgba(226, 232, 240, 0.9);
    background: linear-gradient(180deg, rgba(248,250,252,0.78), rgba(255,255,255,0.92));
}
.billing-bank-line {
    margin-top: 0.35rem;
    color: #334155;
    font-size: 0.84rem;
    line-height: 1.5;
}
.billing-bank-line strong {
    color: var(--color-primary, #0f172a);
}
.billing-preview-watermark {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%) rotate(-34deg);
    font-size: 7rem;
    font-weight: 900;
    letter-spacing: 0.8rem;
    text-transform: uppercase;
    color: rgba(239, 68, 68, 0.12);
    pointer-events: none;
    user-select: none;
    z-index: 1;
    white-space: nowrap;
}
#billing-preview-paper {
    position: relative;
    overflow: hidden;
}
/* Contrato de compositor: el dominio fiscal conserva sus campos, pero adopta el chrome de Presupuestos. */
.billing-composer-quick .billing-editor-pane {
    padding: 1.25rem;
    color: var(--color-primary, #0f172a);
    background: var(--color-surface, #fff);
}
.billing-composer-quick .billing-editor-toolbar {
    align-items: center;
    padding: 0 0 1rem;
    margin-bottom: 1rem;
    border-bottom-color: color-mix(in srgb, var(--color-secondary, #64748b) 16%, transparent);
}
.billing-composer-quick .billing-editor-title { color: var(--color-primary, #0f172a); }
.billing-composer-quick .billing-editor-pane .label-mono,
.billing-composer-quick .billing-editor-pane .text-secondary { color: var(--color-secondary, #64748b); }
.billing-composer-quick .billing-editor-pane input:not(.ui-field),
.billing-composer-quick .billing-editor-pane select:not(.ui-field),
.billing-composer-quick .billing-editor-pane textarea:not(.ui-field) { background: var(--color-surface, #fff); color: var(--color-primary, #0f172a); }
.billing-composer-quick .billing-editor-card {
    border: 1px solid color-mix(in srgb, var(--color-secondary, #64748b) 15%, transparent);
    background: color-mix(in srgb, var(--color-neutral, #f8fafc) 45%, var(--color-surface, #fff));
    box-shadow: none;
}
.billing-composer-quick .billing-editor-card-header { cursor: default; padding: .8rem 1rem; }
.billing-composer-quick .billing-editor-card-index,
.billing-composer-quick .billing-editor-card-kicker { display: none; }
.billing-composer-quick .billing-editor-card-title { color: var(--color-primary, #0f172a); font-size: .95rem; }
.billing-composer-quick [data-composer-block="header"] .billing-editor-card-body { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: .75rem; }
.billing-composer-quick [data-composer-block="header"] .billing-editor-card-body > div { display: contents; }
.billing-composer-quick [data-composer-block="header"] .billing-governed-doc-card { display: none; }
.billing-composer-quick [data-composer-block="recipient"] .billing-editor-card-body > div { display: grid; grid-template-columns: minmax(0,1fr); gap: .75rem; }
.billing-composer-quick [data-composer-block="recipient"] label:not(:first-child),
.billing-composer-quick [data-composer-block="close"] { display: none; }
.billing-composer-quick.is-options-open [data-composer-block="recipient"] label:not(:first-child),
.billing-composer-quick.is-options-open [data-composer-block="close"] { display: block; }
.billing-composer-quick.is-options-open [data-composer-block="recipient"] .billing-editor-card-body > div,
.billing-composer-quick.is-options-open [data-composer-block="close"] .billing-editor-card-body > div { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .75rem; }
.billing-composer-quick .billing-line-single-editor { border: 0; border-radius: 0; padding: 0; background: transparent; }
.billing-composer-quick .billing-line-single-top,
.billing-composer-quick .billing-line-editor-help { display: none; }
.billing-composer-quick .billing-line-single-actions { margin-top: .75rem; }
.billing-composer-quick .billing-editor-stack > [data-composer-block="header"],
.billing-composer-quick .billing-editor-stack > [data-composer-block="recipient"],
.billing-composer-quick .billing-editor-stack > [data-composer-block="close"] { display: none; }
.billing-composer-quick.is-options-open .billing-editor-stack > [data-composer-block="recipient"],
.billing-composer-quick.is-options-open .billing-editor-stack > [data-composer-block="close"] { display: block; }
.billing-quick-context {
    display: grid;
    grid-template-columns: minmax(220px,1.5fr) repeat(3,minmax(150px,.7fr));
    gap: .75rem;
    padding: 1rem;
    margin-bottom: 1rem;
    border: 1px solid color-mix(in srgb, var(--color-secondary, #64748b) 15%, transparent);
    border-radius: .85rem;
    background: color-mix(in srgb, var(--color-neutral, #f8fafc) 40%, var(--color-surface, #fff));
}
.billing-quick-context label { display: block; min-width: 0; }
.billing-quick-context span { display:block; margin-bottom:.3rem; font-size:.65rem; font-weight:700; letter-spacing:.1em; text-transform:uppercase; color:var(--color-secondary,#64748b); }
.billing-quick-context input:not(.ui-field),.billing-quick-context select:not(.ui-field) { width:100%; height:2.5rem; padding:0 .75rem; border:1px solid color-mix(in srgb, var(--color-secondary,#64748b) 22%, transparent); border-radius:.4rem; background:var(--color-surface,#fff); color:var(--color-primary,#0f172a); font-size:.9rem; }
.billing-composer-quick [data-composer-block="lines"] { overflow: hidden; background: var(--color-surface,#fff); }
.billing-composer-quick [data-composer-block="lines"] .billing-editor-card-header { padding: .85rem 1rem; background:color-mix(in srgb,var(--color-neutral, #f8fafc) 50%,var(--color-surface,#fff)); border-bottom:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 15%,transparent); }
.billing-composer-quick [data-composer-block="lines"] .billing-editor-card-body { padding: 1rem; }
.billing-composer-quick [data-composer-block="lines"] .grid { grid-template-columns:minmax(0,1.5fr) 130px 150px; gap:.75rem; }
.billing-composer-quick .billing-editor-actions { padding-top:1rem; border-top:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 15%,transparent); }
@media (max-width: 760px) { .billing-quick-context { grid-template-columns:1fr; } .billing-composer-quick [data-composer-block="lines"] .grid { grid-template-columns:1fr; } }
.billing-composer-quick .billing-editor-pane { display:none; }
.billing-new-document { grid-column:1 / -1; padding:1.25rem; min-width:0; background:var(--color-surface,#fff); }
.billing-new-document__head { display:flex; align-items:flex-end; justify-content:space-between; gap:1rem; padding-bottom:1rem; border-bottom:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 15%,transparent); }
.billing-new-document__head h4 { margin:.2rem 0; color:var(--color-primary,#0f172a); font-size:1.35rem; font-weight:800; }
.billing-new-document__head p:last-child { margin:0; color:var(--color-secondary,#64748b); font-size:.9rem; }
.billing-new-document__actions,.billing-new-document__foot>div { display:flex; flex-wrap:wrap; gap:.5rem; }
.billing-new-document button { height:2.5rem; padding:0 1rem; border:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 20%,transparent); border-radius:.4rem; background:var(--color-surface,#fff); color:var(--color-primary,#0f172a); font-size:.75rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; }
.billing-new-document .core-datepicker-presets { display:flex; flex-wrap:wrap; gap:.35rem; margin-top:.35rem; }
.billing-new-document .core-datepicker-presets button { height:1.65rem; padding:0 .45rem; border-radius:.35rem; font-size:.62rem; letter-spacing:.04em; }
.billing-new-document [data-billing-new-save] { border-color:var(--color-tertiary,#16a36a); background:var(--color-tertiary,#16a36a); color:var(--color-surface, #fff); }
.billing-new-document__context,.billing-new-document__options { display:grid; grid-template-columns:minmax(230px,1.4fr) repeat(3,minmax(140px,.7fr)); gap:.75rem; padding:1rem; margin-top:1rem; border:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 15%,transparent); border-radius:.85rem; background:color-mix(in srgb,var(--color-neutral,#f8fafc) 40%,var(--color-surface,#fff)); }
.billing-new-document label span { display:block; margin-bottom:.3rem; font-size:.65rem; font-weight:700; letter-spacing:.1em; text-transform:uppercase; color:var(--color-secondary,#64748b); }
.billing-new-document input:not(.ui-field),.billing-new-document select:not(.ui-field),.billing-new-document textarea:not(.ui-field) { box-sizing:border-box; width:100%; min-height:2.5rem; padding:.55rem .75rem; border:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 22%,transparent); border-radius:.4rem; background:var(--color-surface,#fff); color:var(--color-primary,#0f172a); font-size:.9rem; }
.billing-new-document__options { display:block; }
.billing-new-document__options[hidden] { display:none; }
.billing-new-document__lines { margin-top:1rem; overflow:hidden; border:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 15%,transparent); border-radius:.85rem; }
.billing-new-document__lines-head { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding:.85rem 1rem; border-bottom:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 15%,transparent); background:color-mix(in srgb,var(--color-neutral,#f8fafc) 45%,var(--color-surface,#fff)); }
.billing-new-document__lines-head p { margin:.15rem 0 0; color:var(--color-secondary,#64748b); font-size:.85rem; }
.billing-new-document__lines table { width:100%; min-width:760px; border-collapse:collapse; }
.billing-new-document__lines th { padding:.8rem 1rem; text-align:left; font-size:.72rem; font-weight:700; color:var(--color-primary,#0f172a); }
.billing-new-document__lines td { padding:.65rem 1rem; border-top:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 12%,transparent); }
.billing-new-document__lines td:last-child,.billing-new-document__lines th:last-child { width:50px; text-align:right; }
.billing-new-document__lines input:not(.ui-field) { min-height:2.35rem; }
.billing-new-document__foot { display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-top:1rem; padding-top:1rem; border-top:1px solid color-mix(in srgb,var(--color-secondary,#64748b) 15%,transparent); }
.billing-new-document__foot>p { margin:0; font-weight:800; color:var(--color-primary,#0f172a); }
@media (max-width:900px) { .billing-new-document__context { grid-template-columns:1fr 1fr; } }
@media (max-width:640px) { .billing-new-document { padding:1rem; } .billing-new-document__head,.billing-new-document__foot { align-items:stretch; flex-direction:column; } .billing-new-document__context { grid-template-columns:1fr; } }
@media (min-width: 1280px) {
.billing-workspace-grid {
        grid-template-columns: minmax(390px, 0.78fr) minmax(520px, 1.22fr);
        align-items: start;
    }
    .billing-editor-pane {
        border-right: 1px solid rgba(148, 163, 184, 0.12);
    }
    .billing-preview-sticky {
        position: sticky;
        top: 0.8rem;
    }
}
.billing-composer-quick .billing-workspace-grid {
    grid-template-columns: minmax(0, 1fr);
}
#billing-preview-paper.billing-template-hero {
    background:
        radial-gradient(circle at top right, rgba(249, 115, 22, 0.12), transparent 26%),
        linear-gradient(180deg, rgba(255,255,255,0.96), rgba(255,247,237,0.92));
}
#billing-preview-paper.billing-template-hero header {
    border-bottom-color: rgba(249, 115, 22, 0.18);
}
#billing-preview-paper.billing-template-hero #billing-preview-total {
    color: #ea580c;
}
#billing-preview-paper.billing-template-hero #billing-preview-doc-type {
    background: #ea580c;
    border-color: #ea580c;
    color: var(--color-surface, #fff);
}
#billing-preview-paper.billing-template-hero section.overflow-hidden {
    border-color: rgba(249, 115, 22, 0.14);
}
.invoice-container.invoice-detailed {
    font-family: Inter, Arial, sans-serif;
    color: var(--color-primary, #0f172a);
    width: min(100%, 720px);
    min-height: 980px;
    margin: 0 auto;
    border-radius: 1.35rem !important;
}
.billing-print-monogram {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 68px;
    height: 68px;
    border-radius: 1rem;
    background: rgba(249, 115, 22, 0.1);
    color: #ea580c;
    font-family: Outfit, Inter, sans-serif;
    font-size: 1.8rem;
    font-weight: 700;
    margin-bottom: 0.75rem;
}
.billing-print-logo {
    max-width: 170px;
    max-height: 70px;
    object-fit: contain;
    margin-bottom: 0.75rem;
}
.invoice-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 2rem;
    margin-bottom: 1.75rem;
}
.brand-col {
    width: 42%;
}
.header-right {
    width: 58%;
}
.header-bar {
    width: 100%;
    height: 7px;
    border-radius: 999px;
    background: linear-gradient(90deg, #111827 0%, #334155 28%, #c2410c 72%, #f97316 100%);
    margin-bottom: 1.15rem;
}
.header-date {
    font-size: 3.35rem;
    line-height: 1;
    font-weight: 800;
    letter-spacing: -0.05em;
    color: #f97316;
    text-align: right;
}
.header-note {
    margin-top: 0.45rem;
    font-size: 0.85rem;
    color: var(--color-secondary, #64748b);
    text-align: right;
}
.header-meta-row {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 0.5rem;
    margin-top: 0.7rem;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--color-primary, #0f172a);
    text-transform: uppercase;
}
.meta-separator {
    color: #cbd5e1;
}
.header-contact-info {
    font-size: 0.82rem;
    color: var(--color-secondary, #64748b);
    line-height: 1.55;
    white-space: pre-line;
}
.info-total-section {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 0.85fr);
    gap: 2rem;
    align-items: start;
    margin-bottom: 1.5rem;
}
.company-info-block {
    border-left: 4px solid var(--color-primary, #0f172a);
    padding-left: 1rem;
}
.company-name {
    font-size: 1.24rem;
    line-height: 1.2;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: -0.03em;
    color: var(--color-primary, #0f172a);
}
.company-details {
    white-space: pre-line;
    margin-top: 0.5rem;
    color: #334155;
    line-height: 1.55;
}
.sayin-label {
    margin-bottom: 0.5rem;
    font-size: 0.72rem;
    letter-spacing: 0.2em;
    text-transform: uppercase;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-weight: 700;
}
.customer-name-right {
    font-size: 1.1rem;
    line-height: 1.2;
    font-weight: 800;
    text-transform: uppercase;
    color: var(--color-primary, #0f172a);
}
.customer-address-right {
    margin-top: 0.45rem;
    white-space: pre-line;
    color: #475569;
    line-height: 1.6;
}
.billing-preview-description-block {
    margin: 0 0 1.5rem;
    padding: 1.1rem 1.15rem;
    border-radius: 1.1rem;
    background: linear-gradient(180deg, rgba(248,250,252,0.96), rgba(255,255,255,1));
    border: 1px solid rgba(226,232,240,0.92);
    font-size: 1.02rem;
    line-height: 1.65;
    color: #334155;
}
.billing-preview-repeat-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}
.billing-preview-repeat-meta {
    display: flex;
    align-items: center;
    gap: 1rem;
    font-size: 0.8rem;
    color: var(--color-secondary, #64748b);
    font-weight: 600;
    text-transform: uppercase;
}
.items-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
}
.items-table thead .header-repeat-row td {
    border-bottom: 1px solid #6366f1;
    padding-bottom: 8px;
    padding-top: 10px;
    background-color: var(--color-neutral, #f8fafc);
}
.items-table thead .table-header-row th {
    padding: 0.85rem 0.5rem;
    border-bottom: 2px solid var(--color-primary, #0f172a);
    font-size: 0.76rem;
    font-weight: 800;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: var(--color-primary, #0f172a);
}
.items-table tbody td {
    padding: 0.85rem 0.5rem;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.86rem;
    vertical-align: top;
}
.items-table tbody tr:nth-child(even) {
    background: #fafafa;
}
.items-table .th-desc,
.items-table tbody td:first-child {
    text-align: left;
    width: 55%;
}
.items-table .th-qty,
.items-table tbody td:nth-child(2) {
    text-align: center;
    width: 15%;
}
.items-table .th-price,
.items-table tbody td:nth-child(3),
.items-table .th-total,
.items-table tbody td:nth-child(4) {
    text-align: right;
    width: 15%;
}
.totals-section {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(280px, 0.75fr);
    gap: 2rem;
    align-items: start;
    margin-top: 1.75rem;
}
.notes-col {
    padding-top: 0.2rem;
}
.notes-content {
    white-space: pre-line;
    line-height: 1.6;
    color: #475569;
}
.totals-table {
    width: 100%;
    border-collapse: collapse;
}
.totals-table tr th,
.totals-table tr td {
    padding: 0.7rem 0;
    border-bottom: 1px solid #e2e8f0;
}
.totals-table tr th {
    text-align: left;
    font-size: 0.76rem;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--color-secondary, #64748b);
}
.totals-table tr td {
    text-align: right;
    font-size: 1rem;
    font-weight: 700;
    color: var(--color-primary, #0f172a);
}
.totals-table .total-row th,
.totals-table .total-row td {
    padding-top: 1rem;
    border-bottom: none;
    color: var(--color-primary, #0f172a);
    font-size: 1.18rem;
}
.invoice-footer {
    margin-top: 2.2rem;
    padding-top: 1rem;
    border-top: 1px solid #e2e8f0;
}
.footer-info {
    font-size: 0.86rem;
    color: var(--color-secondary, #64748b);
}
.billing-footer-note {
    margin-top: 0.7rem;
    font-size: 0.82rem;
    line-height: 1.6;
    color: #475569;
    white-space: pre-line;
}
.billing-line-editor-card {
    border: 1px solid var(--ds-semantic-inverse-border, rgba(148, 163, 184, 0.14));
    border-radius: 1.25rem;
    background: linear-gradient(180deg, rgba(15, 23, 42, 0.82), rgba(15, 23, 42, 0.72));
    padding: 1rem;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.03);
}
.billing-lines-head {
    display: none;
}
.billing-line-editor-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 0.9rem;
}
.billing-line-editor-badge {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    padding: 0.4rem 0.7rem;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.16em;
    text-transform: uppercase;
}
.billing-line-editor-total {
    min-width: 108px;
    border-radius: 1rem;
    border: 1px solid rgba(148, 163, 184, 0.16);
    background: rgba(255,255,255,0.08);
    padding: 0.8rem 0.9rem;
    text-align: right;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--ds-semantic-inverse-content-strong, #f8fafc);
}
.billing-editor-add-line {
    cursor: pointer;
}
.billing-line-editor-inline-meta {
    margin-top: 0.7rem;
    color: #64748b;
    font-size: 0.73rem;
    line-height: 1.4;
    text-align: right;
}
.billing-line-single-editor {
    border: 1px solid rgba(148, 163, 184, 0.14);
    border-radius: 1.25rem;
    background: linear-gradient(180deg, rgba(15, 23, 42, 0.82), rgba(15, 23, 42, 0.72));
    padding: 1rem;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.03);
}
.billing-line-single-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 0.9rem;
}
.billing-line-editor-help {
    margin-top: 0.45rem;
    color: var(--ds-semantic-inverse-content-muted, #94a3b8);
    font-size: 0.76rem;
    line-height: 1.45;
}
.billing-line-single-total {
    min-width: 108px;
    border-radius: 1rem;
    border: 1px solid rgba(148, 163, 184, 0.16);
    background: rgba(255,255,255,0.08);
    padding: 0.8rem 0.9rem;
    text-align: right;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--color-neutral, #f8fafc);
}
.billing-line-single-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    justify-content: flex-end;
    margin-top: 0.9rem;
}
.billing-preview-line-row {
    cursor: pointer;
    transition: background .18s ease, transform .18s ease;
}
.billing-preview-line-row:hover {
    background: rgba(249, 115, 22, 0.06);
}
.billing-preview-line-row.is-active {
    background: rgba(249, 115, 22, 0.10);
}
.billing-preview-line-empty td {
    color: #94a3b8;
    text-align: center !important;
    font-style: italic;
}
@media (min-width: 900px) {
    .billing-lines-head {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(88px, 0.35fr) minmax(108px, 0.45fr) minmax(108px, auto);
        gap: 0.75rem;
        padding: 0 0.4rem;
        color: var(--color-secondary, #64748b);
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.16em;
        text-transform: uppercase;
    }
}
@media (max-width: 1279px) {
    .billing-preview-frame {
        padding: 1rem;
    }
    .invoice-container.invoice-detailed {
        min-height: auto;
    }
}
@media (max-width: 900px) {
    .billing-editor-rail {
        grid-template-columns: 1fr 1fr;
    }
    .billing-line-single-top {
        flex-direction: column;
        align-items: flex-start;
    }
    .billing-governed-issuer-grid {
        grid-template-columns: 1fr;
    }
    .billing-editor-overview,
    .billing-editor-overview-metrics {
        grid-template-columns: 1fr;
        display: grid;
    }
    .billing-editor-overview-metrics {
        gap: 0.6rem;
    }
    .billing-editor-toolbar,
    .billing-editor-card-header,
    .billing-preview-topbar,
    .billing-governed-issuer-identity,
    .billing-preview-repeat-row,
    .billing-preview-repeat-meta,
    .invoice-header {
        flex-direction: column;
        align-items: flex-start;
    }
    .billing-composer-topmeta {
        align-items: flex-start;
    }
    .billing-composer-topmeta-name,
    .billing-composer-topmeta-meta {
        text-align: left;
    }
    .brand-col,
    .header-right {
        width: 100%;
    }
    .header-date,
    .header-note,
    .header-meta-row {
        text-align: left;
        justify-content: flex-start;
    }
    .info-total-section,
    .totals-section {
        grid-template-columns: 1fr;
    }
    .billing-editor-card-kicker {
        white-space: normal;
    }
}
@media (max-width: 640px) {
    .billing-editor-pane,
    .billing-preview-pane {
        padding: 1rem;
    }
    .billing-editor-rail {
        grid-template-columns: 1fr;
    }
    .billing-preview-frame {
        padding: 0.7rem;
        border-radius: 1.4rem;
    }
    .invoice-container.invoice-detailed {
        width: 100%;
        border-radius: 1.1rem !important;
    }
    .header-date {
        font-size: 2.3rem;
    }
}
@media print {
    @page {
        size: A4;
        margin: 10mm;
    }
    html, body {
        background: var(--color-surface, #fff) !important;
    }
    body * {
        visibility: hidden !important;
    }
    #billing-preview-paper, #billing-preview-paper * {
        visibility: visible !important;
    }
    #billing-preview-paper {
        position: static !important;
        width: auto !important;
        min-height: auto !important;
        margin: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        border: none !important;
        padding: 0 !important;
    }
}

</style>

<script data-fragment-script="gestion-facturacion-charts-v1">
(() => {
    if (!window.CRMECharts || typeof window.CRMECharts.autoMount !== 'function') {
        return;
    }
    const root = document.getElementById('main-content');
    if (!root) {
        return;
    }
    window.CRMECharts.autoMount(root);
})();
</script>
<script data-fragment-script="gestion-facturacion-new-document-v1">
(() => {
    const form = document.getElementById('billing-composer-form');
    const shell = document.querySelector('[data-billing-new-document]');
    if (!(form instanceof HTMLFormElement) || !(shell instanceof HTMLElement)) return;
    if (shell.dataset.billingNewDocumentMounted === '1') return;
    shell.dataset.billingNewDocumentMounted = '1';
    const templateBusiness = <?php echo json_encode($billingBusiness, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const templateRuntime = <?php echo json_encode($billingRuntime, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const templateSnapshot = <?php echo json_encode(DocumentTemplateCatalog::snapshot((string) $billingForm['template_key'], $billingBusiness, $billingRuntime), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const docTypeDefaults = <?php echo json_encode($billingDocumentTypeDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const linesBody = shell.querySelector('[data-billing-new-lines]');
    const money = (value) => new Intl.NumberFormat('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value || 0));
    const readLines = () => Array.from(linesBody.querySelectorAll('[data-billing-new-line]')).map((row) => ({ description: String(row.querySelector('[data-line-description]')?.value || '').trim(), quantity: Math.max(.01, Number(row.querySelector('[data-line-quantity]')?.value || 1) || 1), unit_price: String(row.querySelector('[data-line-price]')?.value || '0') })).filter((line) => line.description !== '');
    const renderTotal = () => { const total = readLines().reduce((sum, line) => sum + line.quantity * Number(line.unit_price || 0), 0); shell.querySelector('[data-billing-new-total]').textContent = 'Total: ' + money(total) + ' EUR'; };
    const addLine = (line = {}) => { const row = document.createElement('tr'); row.dataset.billingNewLine = '1'; row.innerHTML = '<td><input class="<?php echo ui_field_classes('text'); ?>" data-line-description placeholder="Descripción del servicio, producto o alcance facturable"></td><td><input class="<?php echo ui_field_classes('text'); ?>" data-line-quantity type="number" min="0.01" step="0.01" value="1"></td><td><input class="<?php echo ui_field_classes('text'); ?>" data-line-price type="number" min="0" step="0.01" value="0"></td><td data-line-total>0,00 EUR</td><td><button type="button" data-billing-new-remove-line aria-label="Eliminar línea">×</button></td>'; const description = row.querySelector('[data-line-description]'); description.value = String(line.description || ''); description.addEventListener('keydown', (event) => { if (event.key !== 'Enter') return; event.preventDefault(); addLine(); refresh(); linesBody.lastElementChild?.querySelector('[data-line-description]')?.focus(); }); row.querySelector('[data-line-quantity]').value = String(line.quantity || 1); row.querySelector('[data-line-price]').value = String(line.unit_price || '0'); linesBody.appendChild(row); };
    const refresh = () => { linesBody.querySelectorAll('[data-billing-new-line]').forEach((row) => { const qty = Number(row.querySelector('[data-line-quantity]').value || 0); const price = Number(row.querySelector('[data-line-price]').value || 0); row.querySelector('[data-line-total]').textContent = money(qty * price) + ' EUR'; }); renderTotal(); };
    const syncField = (field) => { const target = document.getElementById('billing-' + String(field.dataset.billingNewField || '').replaceAll('_', '-')); if (!target) return; target.value = field.value; target.dispatchEvent(new Event('input', { bubbles: true })); target.dispatchEvent(new Event('change', { bubbles: true })); };
    let initial = []; try { initial = JSON.parse(document.getElementById('billing-lines-json')?.value || '[]'); } catch (_) {};
    initial = Array.isArray(initial) ? initial.filter((line) => String((line && line.description) || '').trim() !== '') : [];
    linesBody.replaceChildren();
    (initial.length ? initial : [{}]).forEach(addLine); refresh();
    const quickValue = (id) => String(document.getElementById(id)?.value || '').trim();
    const quickText = (selector, value) => { const target = document.querySelector('#billing-quick-preview ' + selector); if (target) target.textContent = value; };
    const quickDate = (value) => { const parts = String(value || '').split('-'); return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : (value || '—'); };
    const quickTax = (id, fallback) => { const field = document.getElementById(id); const option = field instanceof HTMLSelectElement ? field.selectedOptions[0] : null; const rate = Number(option?.dataset?.rate || document.getElementById(id.replace(/-key$/, '-rate'))?.value || 0); return { label: String(option?.textContent || fallback).trim() || fallback, rate: Number.isFinite(rate) ? rate : 0 }; };
    const openQuickPreview = () => {
        const modal = document.getElementById('billing-quick-preview');
        if (!(modal instanceof HTMLElement) || typeof window.CorePines?.openModal !== 'function') return;
        const currency = quickValue('billing-currency') || 'EUR';
        const moneyWithCurrency = (amount) => money(amount) + ' ' + currency;
        const lines = readLines();
        const subtotal = lines.reduce((sum, line) => sum + Number(line.quantity || 0) * Number(line.unit_price || 0), 0);
        const tax = quickTax('billing-tax-key', 'IVA');
        const irpf = quickTax('billing-irpf-key', 'IRPF');
        const taxAmount = subtotal * tax.rate / 100;
        const irpfAmount = subtotal * irpf.rate / 100;
        const body = modal.querySelector('[data-billing-quick-lines]');
        if (body) {
            body.replaceChildren();
            lines.forEach((line) => {
                const row = document.createElement('tr'); row.className = 'border-b border-secondary/10';
                [line.description || 'Concepto pendiente', String(line.quantity || 0), moneyWithCurrency(line.unit_price), moneyWithCurrency(Number(line.quantity || 0) * Number(line.unit_price || 0))].forEach((value, index) => { const cell = document.createElement('td'); cell.className = 'py-3' + (index ? ' text-right' : '') + (index === 3 ? ' font-semibold' : ''); cell.textContent = value; row.appendChild(cell); });
                body.appendChild(row);
            });
            if (!lines.length) { const row = document.createElement('tr'); const cell = document.createElement('td'); cell.colSpan = 4; cell.className = 'py-4 text-secondary'; cell.textContent = 'Sin conceptos todavía.'; row.appendChild(cell); body.appendChild(row); }
        }
        const customerAddress = [quickValue('billing-customer-address'), [quickValue('billing-customer-zip-code'), quickValue('billing-customer-city')].filter(Boolean).join(' '), quickValue('billing-customer-province'), quickValue('billing-customer-country')].filter(Boolean).join(', ');
        quickText('[data-billing-quick-recipient]', quickValue('billing-customer-name') || 'Sin destinatario');
        quickText('[data-billing-quick-recipient-tax]', quickValue('billing-customer-tax-id') || 'NIF/CIF pendiente');
        quickText('[data-billing-quick-recipient-address]', customerAddress || 'Dirección fiscal pendiente');
        quickText('[data-billing-quick-document]', quickValue('billing-doc-type') || 'Factura');
        quickText('[data-billing-quick-issue-date]', quickDate(quickValue('billing-issue-date')));
        quickText('[data-billing-quick-due-date]', quickDate(quickValue('billing-due-date')));
        quickText('[data-billing-quick-subtotal]', moneyWithCurrency(subtotal));
        quickText('[data-billing-quick-tax-label]', `${tax.label} (${tax.rate.toLocaleString('es-ES')}%)`);
        quickText('[data-billing-quick-tax]', moneyWithCurrency(taxAmount));
        quickText('[data-billing-quick-irpf-label]', `${irpf.label} (${irpf.rate.toLocaleString('es-ES')}%)`);
        quickText('[data-billing-quick-irpf]', '−' + moneyWithCurrency(irpfAmount));
        quickText('[data-billing-quick-total]', moneyWithCurrency(subtotal + taxAmount - irpfAmount));
        const irpfRow = modal.querySelector('[data-billing-quick-irpf-row]'); if (irpfRow) irpfRow.hidden = irpf.rate <= 0;
        window.CorePines.openModal(modal);
    };
    shell.addEventListener('input', (event) => { const target = event.target; if (!(target instanceof HTMLElement)) return; if (target.matches('[data-billing-new-field]')) syncField(target); if (target.closest('[data-billing-new-line]')) refresh(); });
    shell.addEventListener('change', (event) => { const target = event.target; if (target instanceof HTMLElement && target.matches('[data-billing-new-field]')) syncField(target); });
    shell.addEventListener('click', (event) => { const trigger = event.target.closest('button'); if (!trigger) return; if (trigger.matches('[data-billing-new-add-line]')) { addLine(); refresh(); return; } if (trigger.matches('[data-billing-new-remove-line]')) { trigger.closest('[data-billing-new-line]')?.remove(); if (!linesBody.children.length) addLine(); refresh(); return; } if (trigger.matches('[data-billing-new-options]')) { const panel = shell.querySelector('[data-billing-new-options-panel]'); panel.hidden = !panel.hidden; trigger.textContent = panel.hidden ? 'Opciones' : 'Cerrar opciones'; return; } if (trigger.matches('[data-billing-new-preview]')) { openQuickPreview(); return; } });
    window.openBillingTemplatePreview = () => shell.querySelector('[data-billing-new-preview]')?.click();
    form.addEventListener('submit', () => { const state = window.__gestionFacturacionComposer; if (state?.replaceLines) state.replaceLines(readLines()); shell.querySelectorAll('[data-billing-new-field]').forEach(syncField); }, true);
    document.addEventListener('click', (event) => {
        const composer = document.getElementById('billing-composer');
        if (!composer?.classList.contains('is-preview-open')) return;
        if (event.target.closest('[data-billing-preview-close]')) { composer.classList.remove('is-preview-open'); return; }
        const pane = event.target.closest('.billing-preview-pane');
        if (pane && !event.target.closest('.billing-preview-sticky')) composer.classList.remove('is-preview-open');
    });
    if (window.CoreSelect?.mount) window.CoreSelect.mount(shell);
    if (window.CoreDatepicker?.mount) window.CoreDatepicker.mount(shell);
})();
</script>

<script data-fragment-script="gestion-facturacion-pdf-v1">
(() => {
    if (window.__billingPdfBound) return;
    window.__billingPdfBound = true;

    const loadJsPdf = () => {
        if (window.jspdf && window.jspdf.jsPDF) return Promise.resolve(window.jspdf.jsPDF);
        if (window.__billingJsPdfLoading) return window.__billingJsPdfLoading;
        window.__billingJsPdfLoading = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'assets/vendor/jspdf/jspdf.umd.min.js?v=1';
            script.onload = () => window.jspdf && window.jspdf.jsPDF ? resolve(window.jspdf.jsPDF) : reject(new Error('No se pudo inicializar el generador PDF.'));
            script.onerror = () => reject(new Error('No se pudo cargar el generador PDF.'));
            document.head.appendChild(script);
        });
        return window.__billingJsPdfLoading;
    };

    const euro = (value, currency) => new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: String(currency || 'EUR').toUpperCase(),
    }).format(Number(value || 0));

    document.addEventListener('click', async (event) => {
        const trigger = event.target.closest('[data-billing-pdf]');
        if (!(trigger instanceof HTMLElement)) return;
        event.preventDefault();
        let payload;
        try {
            payload = JSON.parse(trigger.dataset.billingPdf || '{}');
        } catch (_) {
            window.alert('No se pudieron leer los datos del documento.');
            return;
        }
        if (Number(payload.id || 0) > 0) {
            if (!window.DocumentTemplateEngine) throw new Error('No se pudo cargar el motor de documentos.');
            await window.DocumentTemplateEngine.open('billing', Number(payload.id));
            return;
        }

        try {
            const JsPdf = await loadJsPdf();
            const doc = new JsPdf({ unit: 'mm', format: 'a4' });
            const width = doc.internal.pageSize.getWidth();
            const height = doc.internal.pageSize.getHeight();
            const margin = 18;
            let y = 24;
            const ensureSpace = (needed) => {
                if (y + needed <= height - 20) return;
                doc.addPage();
                y = 22;
            };
            const write = (text, options = {}) => {
                const size = options.size || 10;
                const x = options.x || margin;
                const maxWidth = options.maxWidth || width - (margin * 2);
                doc.setFont('helvetica', options.bold ? 'bold' : 'normal');
                doc.setFontSize(size);
                doc.setTextColor(...(options.color || [15, 23, 42]));
                const lines = doc.splitTextToSize(String(text || ''), maxWidth);
                ensureSpace(lines.length * (size * 0.48) + 3);
                doc.text(lines, x, y);
                y += lines.length * (size * 0.48) + (options.gap || 3);
            };

            write(payload.type || 'Factura', { size: 19, bold: true, gap: 2 });
            write(payload.document || ('Documento #' + (payload.id || '')), { size: 11, color: [71, 85, 105], gap: 9 });
            write('Fecha: ' + (payload.date || '—'), { size: 10, gap: 1 });
            write('Cliente: ' + (payload.customer || 'Sin cliente'), { size: 10, gap: payload.tax_id ? 1 : 7 });
            if (payload.tax_id) write('NIF/CIF: ' + payload.tax_id, { size: 10, gap: 7 });

            doc.setDrawColor(203, 213, 225);
            doc.line(margin, y, width - margin, y);
            y += 7;
            const lines = Array.isArray(payload.lines) ? payload.lines : [];
            if (lines.length === 0) {
                write('Sin líneas detalladas disponibles.', { color: [100, 116, 139], gap: 6 });
            } else {
                lines.forEach((line) => {
                    const description = line.description || line.concept || 'Concepto';
                    const quantity = Number(line.quantity || 1);
                    const unitPrice = Number(line.unit_price || line.amount || 0);
                    const total = Number(line.line_total || (quantity * unitPrice));
                    write(description, { bold: true, size: 10, gap: 1 });
                    write(quantity + ' × ' + euro(unitPrice, payload.currency) + ' · ' + euro(total, payload.currency), { size: 9, color: [71, 85, 105], gap: 5 });
                });
            }
            doc.setDrawColor(15, 23, 42);
            doc.line(margin, y, width - margin, y);
            y += 9;
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(14);
            doc.setTextColor(15, 23, 42);
            doc.text('Total: ' + euro(payload.total, payload.currency), width - margin, y, { align: 'right' });
            if (payload.notes) {
                y += 13;
                write('Notas', { size: 10, bold: true, gap: 1 });
                write(payload.notes, { size: 9, color: [71, 85, 105] });
            }
            const filename = String(payload.document || ('documento-' + (payload.id || '')))
                .replace(/[^a-z0-9_-]+/gi, '-')
                .replace(/^-+|-+$/g, '') || 'documento';
            doc.save(filename + '.pdf');
        } catch (error) {
            console.error(error);
            window.alert(error && error.message ? error.message : 'No se pudo generar el PDF.');
        }
    });
})();
</script>

<script data-fragment-script="gestion-facturacion-composer-v1">
(() => {
    const root = document.getElementById('main-content');
    if (!root) return;
    const state = window.__gestionFacturacionComposer = window.__gestionFacturacionComposer || {
        lines: [],
        activeLine: null,
        activeIndex: -1,
    };

    const createEmptyLine = () => ({
        description: '',
        quantity: 1,
        unit_price: '0.00',
    });

    const parseInitialLines = () => {
        const field = document.getElementById('billing-lines-json');
        if (!(field instanceof HTMLInputElement)) return [];
        try {
            const parsed = JSON.parse(field.value || '[]');
            if (Array.isArray(parsed) && parsed.length > 0) {
                return parsed.map((row) => ({
                    description: String((row && row.description) || ''),
                    quantity: Number((row && row.quantity) || 1) || 1,
                    unit_price: String((row && row.unit_price) || '0.00'),
                }));
            }
        } catch (_) {}
        return [];
    };
    state.lines = parseInitialLines();
    state.activeLine = createEmptyLine();
    state.activeIndex = -1;
    state.docConfig = (() => {
        const form = document.getElementById('billing-composer-form');
        if (!(form instanceof HTMLFormElement)) return {};
        try {
            const parsed = JSON.parse(form.dataset.docConfig || '{}');
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (_) {
            return {};
        }
    })();
    state.taxCatalog = (() => {
        const form = document.getElementById('billing-composer-form');
        if (!(form instanceof HTMLFormElement)) return {};
        try {
            const parsed = JSON.parse(form.dataset.taxCatalog || '[]');
            if (!Array.isArray(parsed)) {
                return {};
            }
            return parsed.reduce((acc, row) => {
                const key = String((row && row.key) || '').trim();
                if (!key) {
                    return acc;
                }
                const parsedRate = Number(String((row && row.rate) || '0').replace(',', '.'));
                acc[key] = {
                    key,
                    type: String((row && row.type) || '').trim().toUpperCase(),
                    name: String((row && row.name) || '').trim(),
                    rate: Number.isFinite(parsedRate) ? parsedRate : 0,
                };
                return acc;
            }, {});
        } catch (_) {
            return {};
        }
    })();

    const euros = (value) => new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(Number(value || 0));
    const numberField = (value) => {
        const parsed = Number(String(value || '0').replace(',', '.'));
        return Number.isFinite(parsed) ? parsed : 0;
    };
    const prettyPercent = (value) => {
        const fixed = numberField(value).toFixed(2);
        return fixed.endsWith('.00') ? fixed.slice(0, -3) : fixed;
    };
    const formatDateDisplay = (value) => {
        if (!value) return '';
        const parts = String(value).split('-');
        if (parts.length !== 3) return String(value);
        return `${parts[2]}/${parts[1]}/${parts[0]}`;
    };
    const getInitials = (value) => {
        const clean = String(value || '').trim();
        if (!clean) return 'C';
        const parts = clean.split(/\s+/).filter(Boolean).slice(0, 2);
        return parts.map((part) => part.charAt(0)).join('').toUpperCase();
    };
    const updateTextareaAutoSize = (field) => {
        if (!(field instanceof HTMLTextAreaElement)) {
            return;
        }
        field.style.height = 'auto';
        field.style.height = `${Math.max(field.scrollHeight, 96)}px`;
    };
    const updateNotesCounter = () => {
        const notes = document.getElementById('billing-notes');
        const counter = document.getElementById('billing-notes-counter');
        if (!(notes instanceof HTMLTextAreaElement) || !(counter instanceof HTMLElement)) {
            return;
        }
        const total = String(notes.value || '').trim().length;
        counter.textContent = `${total} caracter${total === 1 ? '' : 'es'}`;
        updateTextareaAutoSize(notes);
    };
    const syncHiddenField = () => {
        const field = document.getElementById('billing-lines-json');
        if (field instanceof HTMLInputElement) {
            field.value = JSON.stringify(state.lines);
        }
    };
    const hydrateLineEditorFields = () => {
        const description = document.getElementById('billing-line-description');
        const quantity = document.getElementById('billing-line-quantity');
        const unitPrice = document.getElementById('billing-line-unit-price');
        if (description instanceof HTMLInputElement || description instanceof HTMLTextAreaElement) {
            description.value = String(state.activeLine?.description || '');
            updateTextareaAutoSize(description);
        }
        if (quantity instanceof HTMLInputElement) {
            quantity.value = String(state.activeLine?.quantity ?? 1);
        }
        if (unitPrice instanceof HTMLInputElement) {
            unitPrice.value = String(state.activeLine?.unit_price ?? '0.00');
        }
    };
    const readLineEditorFields = () => {
        const description = document.getElementById('billing-line-description');
        const quantity = document.getElementById('billing-line-quantity');
        const unitPrice = document.getElementById('billing-line-unit-price');
        return {
            description: description instanceof HTMLInputElement || description instanceof HTMLTextAreaElement ? String(description.value || '') : '',
            quantity: quantity instanceof HTMLInputElement ? Math.max(0.01, numberField(quantity.value || '1')) : 1,
            unit_price: unitPrice instanceof HTMLInputElement ? String(unitPrice.value || '0.00') : '0.00',
        };
    };
    const setActiveLine = (line, index = -1, keepFields = false) => {
        state.activeLine = {
            description: String((line && line.description) || ''),
            quantity: Number((line && line.quantity) || 1) || 1,
            unit_price: String((line && line.unit_price) || '0.00'),
        };
        state.activeIndex = index;
        if (!keepFields) {
            hydrateLineEditorFields();
        }
    };
    const clearActiveLine = () => {
        setActiveLine(createEmptyLine(), -1);
    };
    const commitActiveLine = () => {
        const draft = readLineEditorFields();
        if (!draft.description.trim() || numberField(draft.unit_price) <= 0) {
            return false;
        }
        if (state.activeIndex >= 0 && state.lines[state.activeIndex]) {
            state.lines[state.activeIndex] = draft;
        } else {
            state.lines.push(draft);
        }
        return true;
    };
    const getPreviewLines = () => {
        const previewLines = state.lines.map((line) => ({
            description: String((line && line.description) || ''),
            quantity: Number((line && line.quantity) || 1) || 1,
            unit_price: String((line && line.unit_price) || '0.00'),
        }));
        if (state.activeIndex >= 0 && previewLines[state.activeIndex]) {
            previewLines[state.activeIndex] = {
                description: String((state.activeLine && state.activeLine.description) || ''),
                quantity: Number((state.activeLine && state.activeLine.quantity) || 1) || 1,
                unit_price: String((state.activeLine && state.activeLine.unit_price) || '0.00'),
            };
        }
        return previewLines;
    };
    const getComposerFieldValue = (field) => {
        if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement) {
            return String(field.value || '');
        }
        if (!(field instanceof HTMLElement)) {
            return '';
        }
        return String(field.getAttribute('data-value') || '');
    };
    const getTaxMeta = (field, fallbackInput, fallbackLabel) => {
        const key = getComposerFieldValue(field);
        const option = state.taxCatalog?.[key];
        const rateFromCatalog = option && typeof option === 'object' ? numberField(option.rate || 0) : null;
        const rate = rateFromCatalog !== null
            ? rateFromCatalog
            : (fallbackInput instanceof HTMLInputElement ? numberField(fallbackInput.value || '0') : 0);
        const label = option && typeof option === 'object'
            ? String(option.name || fallbackLabel || '').trim()
            : String(fallbackLabel || '').trim();
        return {
            key,
            rate,
            label: label || fallbackLabel,
        };
    };
    const getDocTypeMeta = (field) => {
        const docTypeKey = String(getComposerFieldValue(field) || 'FACTURA').trim() || 'FACTURA';
        const config = state.docConfig?.[docTypeKey];
        if (config && typeof config === 'object') {
            return {
                key: docTypeKey,
                label: String(config.label || docTypeKey).trim() || docTypeKey,
                series_code: String(config.series_code || 'FRA').trim() || 'FRA',
                start_number: String(config.start_number || '0001').trim() || '0001',
                draft_series_code: `BO-${String(config.series_code || 'FRA').trim() || 'FRA'}`,
            };
        }
        return {
            key: docTypeKey,
            label: docTypeKey,
            series_code: 'FRA',
            start_number: '0001',
            draft_series_code: 'BO-FRA',
        };
    };
    const syncFiscalSelectors = () => {
        const taxKey = document.getElementById('billing-tax-key');
        const taxRate = document.getElementById('billing-tax-rate');
        const irpfKey = document.getElementById('billing-irpf-key');
        const irpfRate = document.getElementById('billing-irpf-rate');
        if (taxKey instanceof HTMLSelectElement && taxRate instanceof HTMLInputElement) {
            taxRate.value = getTaxMeta(taxKey, taxRate, 'IVA').rate.toFixed(2);
        }
        if (irpfKey instanceof HTMLSelectElement && irpfRate instanceof HTMLInputElement) {
            irpfRate.value = getTaxMeta(irpfKey, irpfRate, 'IRPF').rate.toFixed(2);
        }
        if (taxKey instanceof HTMLElement && taxRate instanceof HTMLInputElement && !(taxKey instanceof HTMLSelectElement)) {
            taxRate.value = getTaxMeta(taxKey, taxRate, 'IVA').rate.toFixed(2);
        }
        if (irpfKey instanceof HTMLElement && irpfRate instanceof HTMLInputElement && !(irpfKey instanceof HTMLSelectElement)) {
            irpfRate.value = getTaxMeta(irpfKey, irpfRate, 'IRPF').rate.toFixed(2);
        }
    };
    const syncDocTypeFields = () => {
        const docType = document.getElementById('billing-doc-type');
        const series = document.getElementById('billing-series-code');
        const invoiceNumber = document.getElementById('billing-invoice-number');
        if (!(docType instanceof HTMLElement) || !(series instanceof HTMLInputElement) || !(invoiceNumber instanceof HTMLInputElement)) return;
        const selectedDocType = getDocTypeMeta(docType);
        series.value = selectedDocType.draft_series_code;
        if (!invoiceNumber.dataset.docType) {
            invoiceNumber.dataset.docType = selectedDocType.key;
            if (!invoiceNumber.value.trim()) {
                invoiceNumber.value = '0001';
            }
            return;
        }
        if (!invoiceNumber.value.trim() || invoiceNumber.dataset.docType !== selectedDocType.key) {
            invoiceNumber.value = '0001';
        }
        invoiceNumber.dataset.docType = selectedDocType.key;
    };

    const renderLineEditor = () => {
        const badge = document.getElementById('billing-line-editor-badge');
        const total = document.getElementById('billing-line-editor-total');
        const inlineMeta = document.getElementById('billing-line-editor-inline-meta');
        const saveBtn = document.getElementById('billing-line-save');
        const duplicateBtn = document.getElementById('billing-line-duplicate');
        const deleteBtn = document.getElementById('billing-line-delete');
        const line = state.activeLine || createEmptyLine();
        const qty = numberField(line.quantity);
        const unitPrice = numberField(line.unit_price);
        const lineTotal = qty * unitPrice;
        if (badge instanceof HTMLElement) {
            badge.textContent = state.activeIndex >= 0 ? `Editando línea ${state.activeIndex + 1}` : 'Nueva línea';
        }
        if (total instanceof HTMLElement) {
            total.textContent = euros(lineTotal);
        }
        if (inlineMeta instanceof HTMLElement) {
            inlineMeta.textContent = `${qty.toFixed(2)} x ${euros(unitPrice)} = ${euros(lineTotal)}`;
        }
        if (saveBtn instanceof HTMLButtonElement) {
            saveBtn.textContent = state.activeIndex >= 0 ? 'Actualizar línea' : 'Añadir a la vista previa';
        }
        if (duplicateBtn instanceof HTMLButtonElement) {
            duplicateBtn.hidden = state.activeIndex < 0;
        }
        if (deleteBtn instanceof HTMLButtonElement) {
            deleteBtn.hidden = state.activeIndex < 0;
        }
    };

    const renderPreview = () => {
        const docType = document.getElementById('billing-doc-type');
        const series = document.getElementById('billing-series-code');
        const invoiceNumber = document.getElementById('billing-invoice-number');
        const issueDate = document.getElementById('billing-issue-date');
        const dueDate = document.getElementById('billing-due-date');
        const customerName = document.getElementById('billing-customer-name');
        const customerTaxId = document.getElementById('billing-customer-tax-id');
        const customerAddress = document.getElementById('billing-customer-address');
        const customerZipCode = document.getElementById('billing-customer-zip-code');
        const customerCity = document.getElementById('billing-customer-city');
        const customerProvince = document.getElementById('billing-customer-province');
        const customerCountry = document.getElementById('billing-customer-country');
        const description = document.getElementById('billing-description');
        const notes = document.getElementById('billing-notes');
        const paymentMethod = document.getElementById('billing-payment-method');
        const taxKey = document.getElementById('billing-tax-key');
        const taxRate = document.getElementById('billing-tax-rate');
        const irpfKey = document.getElementById('billing-irpf-key');
        const irpfRate = document.getElementById('billing-irpf-rate');
        const templateKey = document.getElementById('billing-template-key');
        const previewPaper = document.getElementById('billing-preview-paper');
        const previewItems = document.getElementById('billing-preview-items');

        if (!(previewItems instanceof HTMLElement)) return;

        let subtotal = 0;
        const previewLines = getPreviewLines();
        previewItems.innerHTML = '';
        if (previewLines.length === 0) {
            const emptyRow = document.createElement('tr');
            emptyRow.className = 'billing-preview-line-empty';
            emptyRow.innerHTML = '<td colspan="4" class="px-4 py-5">Todavía no hay conceptos añadidos.</td>';
            previewItems.appendChild(emptyRow);
        }
        previewLines.forEach((line, index) => {
            const qty = numberField(line.quantity);
            const unitPrice = numberField(line.unit_price);
            const total = qty * unitPrice;
            subtotal += total;
            const row = document.createElement('tr');
            row.className = `billing-preview-line-row${state.activeIndex === index ? ' is-active' : ''}`;
            row.setAttribute('data-preview-line-index', String(index));
            row.innerHTML = `
                <td class="px-4 py-3 text-primary">${line.description || 'Concepto pendiente'}</td>
                <td class="px-4 py-3 text-center text-secondary">${qty.toFixed(2)}</td>
                <td class="px-4 py-3 text-right text-secondary">${euros(unitPrice)}</td>
                <td class="px-4 py-3 text-right text-primary font-semibold">${euros(total)}</td>
            `;
            previewItems.appendChild(row);
        });

        const selectedTax = getTaxMeta(taxKey, taxRate, 'IVA');
        const selectedIrpf = getTaxMeta(irpfKey, irpfRate, 'IRPF');
        const taxValue = selectedTax.rate;
        const irpfValue = selectedIrpf.rate;
        const tax = subtotal * (taxValue / 100);
        const irpf = subtotal * (irpfValue / 100);
        const total = subtotal + tax - irpf;
        const setText = (id, value) => {
            const node = document.getElementById(id);
            if (node) node.textContent = value;
        };
        const setVisibility = (id, visible) => {
            const node = document.getElementById(id);
            if (node instanceof HTMLElement) {
                node.style.display = visible ? '' : 'none';
            }
        };
        const selectedDocType = getDocTypeMeta(docType);
        const docTypeValue = selectedDocType.label;
        const docNumberValue = `${series instanceof HTMLInputElement ? series.value || 'A' : 'A'}-${invoiceNumber instanceof HTMLInputElement ? invoiceNumber.value || '0001' : '0001'}`;
        const issueDateValue = issueDate instanceof HTMLInputElement ? issueDate.value : '';
        const customerTaxIdValue = customerTaxId instanceof HTMLInputElement ? customerTaxId.value.trim() : '';
        const customerAddressValue = customerAddress instanceof HTMLInputElement ? customerAddress.value.trim() : '';
        const customerZipCodeValue = customerZipCode instanceof HTMLInputElement ? customerZipCode.value.trim() : '';
        const customerCityValue = customerCity instanceof HTMLInputElement ? customerCity.value.trim() : '';
        const customerProvinceValue = customerProvince instanceof HTMLInputElement ? customerProvince.value.trim() : '';
        const customerCountryValue = customerCountry instanceof HTMLInputElement ? customerCountry.value.trim() : '';
        const customerAddressExtraValue = [customerZipCodeValue, customerCityValue].filter(Boolean).join(', ');
        const customerAddressMetaValue = [customerAddressExtraValue, customerProvinceValue, customerCountryValue].filter(Boolean).join(', ');
        setText('billing-preview-doc-type', docTypeValue);
        setText('billing-preview-doc-type-repeat', docTypeValue);
        setText('billing-preview-number', docNumberValue);
        setText('billing-preview-number-repeat', docNumberValue);
        setText('billing-preview-date', formatDateDisplay(issueDateValue));
        setText('billing-preview-date-repeat', formatDateDisplay(issueDateValue));
        setText('billing-preview-due-date', formatDateDisplay(dueDate instanceof HTMLInputElement ? dueDate.value : ''));
        const dueWrap = document.getElementById('billing-preview-due-wrap');
        if (dueWrap instanceof HTMLElement) {
            dueWrap.style.display = dueDate instanceof HTMLInputElement && dueDate.value ? '' : 'none';
        }
        setText('billing-preview-customer-name', customerName instanceof HTMLInputElement && customerName.value ? customerName.value : 'Cliente');
        setText('billing-preview-customer-tax-id', customerTaxIdValue ? `NIF: ${customerTaxIdValue}` : '');
        setText('billing-preview-customer-address', customerAddressValue);
        setText('billing-preview-customer-address-extra', customerAddressMetaValue);
        setText('billing-preview-repeat-client', customerTaxIdValue);
        setVisibility('billing-preview-customer-tax-id', customerTaxIdValue !== '');
        setVisibility('billing-preview-customer-address', customerAddressValue !== '');
        setVisibility('billing-preview-customer-address-extra', customerAddressMetaValue !== '');
        setText('billing-preview-description', description instanceof HTMLInputElement ? description.value : '');
        setText('billing-preview-notes', notes instanceof HTMLTextAreaElement && notes.value ? notes.value : 'Sin notas añadidas.');
        setText('billing-preview-payment-method', paymentMethod instanceof HTMLSelectElement ? paymentMethod.value : 'Transferencia');
        setText('billing-preview-subtotal', euros(subtotal));
        setText('billing-preview-tax', euros(tax));
        setText('billing-preview-irpf', `-${euros(irpf)}`);
        setText('billing-preview-total', euros(total));
        setText(
            'billing-preview-tax-label',
            `${selectedTax.label} (${prettyPercent(taxValue)}%)`
        );
        setText(
            'billing-preview-irpf-label',
            `${selectedIrpf.label} (${prettyPercent(irpfValue)}%)`
        );
        const irpfRow = document.getElementById('billing-preview-irpf-row');
        if (irpfRow instanceof HTMLElement) {
            irpfRow.style.display = irpfValue > 0 ? '' : 'none';
        }
        setText('billing-editor-doc-type-chip', selectedDocType.label);
        setText('billing-editor-doc-number', docNumberValue);
        setText('billing-governed-series', series instanceof HTMLInputElement ? series.value || 'A' : 'A');
        setText('billing-governed-number', invoiceNumber instanceof HTMLInputElement ? invoiceNumber.value || '0001' : '0001');
        const customerSummary = customerName instanceof HTMLInputElement && customerName.value ? customerName.value : 'Cliente pendiente de seleccionar';
        const customerSummaryMeta = `${customerTaxIdValue || 'Sin NIF/CIF'} · ${customerCountryValue || 'Sin país'}`;
        setText('billing-composer-summary-name', customerSummary);
        setText('billing-composer-summary-meta', customerSummaryMeta);
        setText('billing-editor-customer-avatar-top', getInitials(customerName instanceof HTMLInputElement ? customerName.value : ''));
        if (previewPaper instanceof HTMLElement) {
            let watermark = previewPaper.querySelector('.billing-preview-watermark');
            const isDraft = true;
            if (isDraft && !watermark) {
                watermark = document.createElement('div');
                watermark.className = 'billing-preview-watermark';
                watermark.textContent = 'BORRADOR';
                previewPaper.appendChild(watermark);
            } else if (!isDraft && watermark) {
                watermark.remove();
            }
        }
        if (previewPaper instanceof HTMLElement) {
            const templateValue = templateKey instanceof HTMLInputElement || templateKey instanceof HTMLSelectElement ? templateKey.value : 'detailed';
            previewPaper.classList.toggle('billing-template-detailed', templateValue === 'detailed');
            previewPaper.classList.toggle('billing-template-hero', templateValue === 'hero');
        }
    };

    let composerRecalcFrame = null;
    const scheduleComposerRecalc = () => {
        if (composerRecalcFrame !== null) {
            window.cancelAnimationFrame(composerRecalcFrame);
        }
        composerRecalcFrame = window.requestAnimationFrame(() => {
            composerRecalcFrame = null;
            syncFiscalSelectors();
            syncDocTypeFields();
            renderLineEditor();
            renderPreview();
        });
    };

    const rerender = () => {
        syncDocTypeFields();
        syncFiscalSelectors();
        syncHiddenField();
        hydrateLineEditorFields();
        renderLineEditor();
        renderPreview();
        updateNotesCounter();
    };

    const collapsedStorageKey = 'crm.billingComposerCollapsedBlocks.v1';
    const readCollapsedState = () => {
        try {
            const raw = window.localStorage.getItem(collapsedStorageKey);
            if (!raw) {
                return {};
            }
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (error) {
            return {};
        }
    };

    const writeCollapsedState = (nextState) => {
        try {
            window.localStorage.setItem(collapsedStorageKey, JSON.stringify(nextState));
        } catch (error) {
        }
    };

    const setBlockCollapsed = (blockName, collapsed) => {
        const card = document.querySelector(`[data-composer-block="${blockName}"]`);
        const toggle = document.querySelector(`[data-composer-toggle-block="${blockName}"]`);
        if (!(card instanceof HTMLElement) || !(toggle instanceof HTMLElement)) {
            return;
        }
        card.classList.toggle('is-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggle.setAttribute('title', collapsed ? 'Click para expandir esta sección' : 'Click para colapsar esta sección');
        const nextState = readCollapsedState();
        nextState[blockName] = collapsed;
        writeCollapsedState(nextState);
    };

    const hydrateClientFieldsFromDatalist = (rawName) => {
        const list = document.getElementById('billing-clients-list');
        if (!(list instanceof HTMLDataListElement)) return;
        const normalized = String(rawName || '').trim().toLowerCase();
        if (normalized === '') return;
        const match = Array.from(list.options).find((option) => String(option.value || '').trim().toLowerCase() === normalized);
        if (!match) return;
        const taxIdField = document.getElementById('billing-customer-tax-id');
        const addressField = document.getElementById('billing-customer-address');
        const zipCodeField = document.getElementById('billing-customer-zip-code');
        const cityField = document.getElementById('billing-customer-city');
        const provinceField = document.getElementById('billing-customer-province');
        const countryField = document.getElementById('billing-customer-country');
        if (taxIdField instanceof HTMLInputElement && !taxIdField.value.trim()) {
            taxIdField.value = String(match.dataset.taxId || '');
        }
        if (addressField instanceof HTMLInputElement && !addressField.value.trim()) {
            addressField.value = String(match.dataset.address || '');
        }
        if (zipCodeField instanceof HTMLInputElement && !zipCodeField.value.trim()) {
            zipCodeField.value = String(match.dataset.zipCode || '');
        }
        if (cityField instanceof HTMLInputElement && !cityField.value.trim()) {
            cityField.value = String(match.dataset.city || '');
        }
        if (provinceField instanceof HTMLInputElement && !provinceField.value.trim()) {
            provinceField.value = String(match.dataset.province || '');
        }
        if (countryField instanceof HTMLInputElement && !countryField.value.trim()) {
            countryField.value = String(match.dataset.country || 'España');
        }
    };

    if (root.dataset.billingComposerBound !== '1') {
        root.dataset.billingComposerBound = '1';
        root.addEventListener('click', (event) => {
            const saveLineBtn = event.target instanceof Element ? event.target.closest('#billing-line-save') : null;
            if (saveLineBtn) {
                if (!commitActiveLine()) {
                    return;
                }
                clearActiveLine();
                rerender();
                return;
            }
            const duplicateLineBtn = event.target instanceof Element ? event.target.closest('#billing-line-duplicate') : null;
            if (duplicateLineBtn) {
                const draft = readLineEditorFields();
                if (!draft.description.trim()) {
                    return;
                }
                state.lines.push(draft);
                setActiveLine(draft, -1);
                rerender();
                return;
            }
            const deleteLineBtn = event.target instanceof Element ? event.target.closest('#billing-line-delete') : null;
            if (deleteLineBtn) {
                if (state.activeIndex >= 0 && state.lines[state.activeIndex]) {
                    state.lines.splice(state.activeIndex, 1);
                }
                clearActiveLine();
                rerender();
                return;
            }
            const resetLineBtn = event.target instanceof Element ? event.target.closest('#billing-line-reset') : null;
            if (resetLineBtn) {
                clearActiveLine();
                rerender();
                return;
            }
            const previewLineBtn = event.target instanceof Element ? event.target.closest('[data-preview-line-index]') : null;
            if (previewLineBtn instanceof HTMLElement) {
                const index = Number(previewLineBtn.getAttribute('data-preview-line-index') || '-1');
                if (index >= 0 && state.lines[index]) {
                    setActiveLine(state.lines[index], index);
                    rerender();
                }
                return;
            }
            const toggleBtn = event.target instanceof Element ? event.target.closest('[data-billing-composer-toggle="1"]') : null;
            if (toggleBtn) {
                const composer = document.getElementById('billing-composer');
                if (composer instanceof HTMLElement) {
                    composer.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                return;
            }
            const collapseBtn = event.target instanceof Element ? event.target.closest('[data-composer-toggle-block]') : null;
            if (collapseBtn instanceof HTMLElement) {
                const blockName = String(collapseBtn.getAttribute('data-composer-toggle-block') || '').trim();
                if (blockName !== '') {
                    const expanded = collapseBtn.getAttribute('aria-expanded') !== 'false';
                    setBlockCollapsed(blockName, expanded);
                }
                return;
            }
        });

        root.addEventListener('keydown', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) {
                return;
            }
            const collapseHeader = target.closest('[data-composer-toggle-block]');
            if (!(collapseHeader instanceof HTMLElement)) {
                return;
            }
            if (target !== collapseHeader && target.closest('button, a, input, select, textarea')) {
                return;
            }
            if (event.key !== 'Enter' && event.key !== ' ') {
                return;
            }
            event.preventDefault();
            const blockName = String(collapseHeader.getAttribute('data-composer-toggle-block') || '').trim();
            if (blockName === '') {
                return;
            }
            const expanded = collapseHeader.getAttribute('aria-expanded') !== 'false';
            setBlockCollapsed(blockName, expanded);
        });

        root.addEventListener('submit', (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || form.id !== 'billing-composer-form') {
                return;
            }
            // Persist the line currently being edited even if the user saves directly.
            commitActiveLine();
            syncHiddenField();
        }, true);

	    root.addEventListener('input', (event) => {
	        const target = event.target;
	        if (!(target instanceof HTMLElement)) return;
	        const quickTarget = target.closest('[data-billing-quick-sync]');
	        if (quickTarget instanceof HTMLInputElement || quickTarget instanceof HTMLSelectElement) {
	            const original = document.getElementById(String(quickTarget.dataset.billingQuickSync || ''));
	            if (original instanceof HTMLInputElement || original instanceof HTMLSelectElement) {
	                original.value = quickTarget.value;
	                original.dispatchEvent(new Event('input', { bubbles: true }));
	            }
	        }
            if (target.id === 'billing-line-description' || target.id === 'billing-line-quantity' || target.id === 'billing-line-unit-price') {
                state.activeLine = readLineEditorFields();
                if (target.id === 'billing-line-description' && target instanceof HTMLTextAreaElement) {
                    updateTextareaAutoSize(target);
                }
                renderLineEditor();
                renderPreview();
                return;
            }
            if (target.closest('#billing-composer')) {
                if (target.id === 'billing-notes' && target instanceof HTMLTextAreaElement) {
                    updateNotesCounter();
                }
                if (target.id === 'billing-customer-name' && target instanceof HTMLInputElement) {
                    hydrateClientFieldsFromDatalist(target.value);
                }
                syncFiscalSelectors();
                syncDocTypeFields();
                renderPreview();
            }
        });

	    root.addEventListener('change', (event) => {
	        const target = event.target;
	        if (!(target instanceof HTMLElement)) return;
	        const quickTarget = target.closest('[data-billing-quick-sync]');
	        if (quickTarget instanceof HTMLInputElement || quickTarget instanceof HTMLSelectElement) {
	            const original = document.getElementById(String(quickTarget.dataset.billingQuickSync || ''));
	            if (original instanceof HTMLInputElement || original instanceof HTMLSelectElement) {
	                original.value = quickTarget.value;
	                original.dispatchEvent(new Event('change', { bubbles: true }));
	            }
	        }
            if (target.closest('#billing-composer')) {
                if (target.id === 'billing-customer-name' && target instanceof HTMLInputElement) {
                    hydrateClientFieldsFromDatalist(target.value);
                }
                if (target.id === 'billing-notes' && target instanceof HTMLTextAreaElement) {
                    updateNotesCounter();
                }
                syncFiscalSelectors();
                syncDocTypeFields();
                if (target.id === 'billing-line-description' || target.id === 'billing-line-quantity' || target.id === 'billing-line-unit-price') {
                    state.activeLine = readLineEditorFields();
                    if (target.id === 'billing-line-description' && target instanceof HTMLTextAreaElement) {
                        updateTextareaAutoSize(target);
                    }
                    renderLineEditor();
                }
                renderPreview();
            }
	    });

	    root.addEventListener('click', (event) => {
	        const optionsToggle = event.target.closest('[data-billing-options-toggle]');
	        if (optionsToggle) {
	            event.preventDefault();
	            const composer = document.getElementById('billing-composer');
	            if (!composer) return;
	            const opened = composer.classList.toggle('is-options-open');
	            optionsToggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
	            optionsToggle.textContent = opened ? 'Cerrar opciones' : 'Opciones';
	            return;
	        }
	        const toggle = event.target.closest('[data-billing-preview-toggle]');
	        if (!toggle) return;
	        event.preventDefault();
	        if (typeof window.openBillingTemplatePreview === 'function') {
	            window.openBillingTemplatePreview();
	            return;
	        }
	        const composer = document.getElementById('billing-composer');
	        if (!composer) return;
	        const opened = composer.classList.toggle('is-preview-open');
	        toggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
	        toggle.textContent = opened ? 'Cerrar vista previa' : 'Vista previa';
	    });

        ['billing-tax-key', 'billing-irpf-key', 'billing-doc-type', 'billing-payment-method'].forEach((id) => {
            const field = document.getElementById(id);
            if (!(field instanceof HTMLSelectElement)) {
                return;
            }
            ['change', 'input', 'blur'].forEach((eventName) => {
                field.addEventListener(eventName, scheduleComposerRecalc);
            });
        });
    }

    state.replaceLines = (lines) => {
        state.lines = Array.isArray(lines) ? lines.map((line) => ({ description: String((line && line.description) || ''), quantity: Math.max(.01, Number((line && line.quantity) || 1) || 1), unit_price: String((line && line.unit_price) || '0.00') })) : [];
        state.activeIndex = -1;
        state.activeLine = createEmptyLine();
        syncHiddenField();
        renderLineEditor();
        renderPreview();
    };
    rerender();
    updateNotesCounter();
    updateTextareaAutoSize(document.getElementById('billing-line-description'));
    const persistedCollapsedState = readCollapsedState();
    ['header', 'recipient', 'lines', 'close'].forEach((blockName) => {
        setBlockCollapsed(blockName, !!persistedCollapsedState[blockName]);
    });
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
})();
</script>
