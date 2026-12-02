<?php
/** @var PDO $pdo */

$coreBillingClientId = (int) ($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$coreBillingIsPortal = (($module_mount_context ?? '') === 'client_portal');
$coreBillingRows = [];

$coreBillingFormatMoney = static function ($value): string {
    return number_format((float) $value, 2, ',', '.') . ' EUR';
};
$coreBillingFormatDate = static function (?string $value): string {
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y', $ts) : '-';
};
$coreBillingStatusMeta = static function (string $status, string $fiscalStatus): array {
    $status = strtolower(trim($status));
    $fiscalStatus = strtolower(trim($fiscalStatus));

    if ($status === 'draft') {
        return ['label' => 'Borrador', 'class' => ui_badge_classes('special', 'soft', 'sm')];
    }
    if (in_array($fiscalStatus, ['error', 'failed', 'incorrect', 'rejected'], true)) {
        return ['label' => 'Error fiscal', 'class' => ui_badge_classes('danger', 'soft', 'sm')];
    }
    if (in_array($fiscalStatus, ['submitted', 'accepted', 'correct'], true)) {
        return ['label' => 'Emitida', 'class' => ui_badge_classes('success', 'soft', 'sm')];
    }
    return ['label' => 'Pendiente envío', 'class' => ui_badge_classes('warning', 'soft', 'sm')];
};
$coreBillingBuildPortalUrl = static function (array $overrides = [], array $remove = []): string {
    $params = $_GET;
    foreach (['portal_billing_download', 'portal_commercial_ok', 'portal_commercial_error'] as $dropKey) {
        unset($params[$dropKey]);
    }
    foreach ($remove as $dropKey) {
        unset($params[$dropKey]);
    }
    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    $query = http_build_query($params);
    return 'portal.php' . ($query !== '' ? '?' . $query : '');
};
$coreBillingNormalizeFiscalId = static function ($value): string {
    return strtoupper((string) preg_replace('/[^A-Z0-9]/', '', trim((string) $value)));
};

$coreBillingClientRow = null;
try {
    if ($coreBillingClientId > 0) {
        $stmtClient = $pdo->prepare('SELECT * FROM clients WHERE id = :id LIMIT 1');
        $stmtClient->execute([':id' => $coreBillingClientId]);
        $coreBillingClientRow = $stmtClient->fetch(PDO::FETCH_ASSOC) ?: null;
    }
} catch (Throwable $e) {
    $coreBillingClientRow = null;
}

$coreBillingClientFiscalIds = [];
foreach ([
    $coreBillingClientRow['dni'] ?? null,
    $coreBillingClientRow['nif'] ?? null,
    $module_mount_client['dni'] ?? null,
    $module_mount_client['nif'] ?? null,
] as $coreBillingRawId) {
    $coreBillingNormalized = $coreBillingNormalizeFiscalId($coreBillingRawId);
    if ($coreBillingNormalized !== '') {
        $coreBillingClientFiscalIds[$coreBillingNormalized] = true;
    }
}
$coreBillingClientFiscalIds = array_keys($coreBillingClientFiscalIds);
$coreBillingClientEmail = strtolower(trim((string) ($coreBillingClientRow['email'] ?? $module_mount_client['email'] ?? '')));
$coreBillingClientName = mb_strtolower(trim((string) ($coreBillingClientRow['name'] ?? $module_mount_client['name'] ?? '')), 'UTF-8');

$coreBillingBelongsToClient = static function (array $invoiceRow) use ($coreBillingClientFiscalIds, $coreBillingClientEmail, $coreBillingClientName, $coreBillingNormalizeFiscalId): bool {
    $invoiceFiscalId = $coreBillingNormalizeFiscalId($invoiceRow['customer_tax_id'] ?? '');
    if ($invoiceFiscalId !== '' && in_array($invoiceFiscalId, $coreBillingClientFiscalIds, true)) {
        return true;
    }

    $payload = json_decode((string) ($invoiceRow['payload_json'] ?? '{}'), true);
    if (!is_array($payload)) {
        $payload = [];
    }

    $payloadEmail = strtolower(trim((string) ($payload['customer_email'] ?? '')));
    if ($payloadEmail !== '' && $coreBillingClientEmail !== '' && hash_equals($coreBillingClientEmail, $payloadEmail)) {
        return true;
    }

    $invoiceName = mb_strtolower(trim((string) ($invoiceRow['customer_name'] ?? '')), 'UTF-8');
    if ($invoiceFiscalId === '' && $payloadEmail === '' && $invoiceName !== '' && $coreBillingClientName !== '' && hash_equals($coreBillingClientName, $invoiceName)) {
        return true;
    }

    return false;
};

if ($coreBillingClientId > 0) {
    try {
        $stmtInvoices = $pdo->query("
            SELECT *
            FROM billing_invoices
            WHERE source_module = 'crm_core'
              AND status <> 'draft'
            ORDER BY issue_date DESC, id DESC
            LIMIT 200
        ");
        $invoiceCandidates = $stmtInvoices ? ($stmtInvoices->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($invoiceCandidates as $invoiceRow) {
            if ($coreBillingBelongsToClient($invoiceRow)) {
                $coreBillingRows[] = $invoiceRow;
            }
            if (count($coreBillingRows) >= 12) {
                break;
            }
        }
    } catch (Throwable $e) {
        $coreBillingRows = [];
    }
}
?>
<section data-portal-interactive="<?php echo $coreBillingIsPortal ? '1' : '0'; ?>" class="bg-white border border-slate-200 rounded-lg overflow-hidden">
    <header class="flex items-center justify-between gap-3 px-4 py-3 border-b border-slate-200 bg-slate-50">
        <div>
            <p class="text-sm font-semibold text-slate-900">Facturas</p>
            <p class="text-xs text-slate-500">Facturas emitidas al cliente. Desde portal solo se permite su descarga o visualización.</p>
        </div>
        <?php if (!$coreBillingIsPortal): ?>
            <a
                href="router.php?view=gestion&section=facturacion"
                hx-get="router.php?view=gestion&section=facturacion"
                hx-target="#main-content"
                hx-swap="innerHTML"
                hx-push-url="admin.php?view=gestion&section=facturacion"
                class="bg-white hover:bg-slate-100 <?php echo ui_badge_classes('neutral', 'soft', 'lg'); ?>"
            >Abrir facturación</a>
        <?php endif; ?>
    </header>

    <div class="p-4">
        <?php if ($coreBillingRows === []): ?>
            <p class="rounded-lg border border-dashed border-slate-300 px-4 py-6 text-sm text-slate-500 text-center">No hay facturas emitidas vinculadas a este cliente.</p>
        <?php else: ?>
            <div class="space-y-3">
                <?php foreach ($coreBillingRows as $invoiceRow): ?>
                    <?php
                    $invoiceId = (int) ($invoiceRow['id'] ?? 0);
                    $statusMeta = $coreBillingStatusMeta((string) ($invoiceRow['status'] ?? 'draft'), (string) ($invoiceRow['verifactu_status'] ?? 'draft'));
                    $downloadUrl = $coreBillingIsPortal
                        ? $coreBillingBuildPortalUrl(['portal_billing_download' => $invoiceId])
                        : 'router.php?view=gestion&section=facturacion&download_billing_draft=' . $invoiceId;
                    ?>
                    <article class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-slate-900"><?php echo s((string) ($invoiceRow['series_code'] ?? 'FAC') . '-' . (string) ($invoiceRow['invoice_number'] ?? '')); ?></span>
                                    <span class="<?php echo s($statusMeta['class']); ?>">
                                        <?php echo s($statusMeta['label']); ?>
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    Fecha <?php echo s($coreBillingFormatDate((string) ($invoiceRow['issue_date'] ?? ''))); ?>
                                    · Total <?php echo s($coreBillingFormatMoney($invoiceRow['total_amount'] ?? 0)); ?>
                                    <?php if (trim((string) ($invoiceRow['customer_name'] ?? '')) !== ''): ?>
                                        · <?php echo s((string) $invoiceRow['customer_name']); ?>
                                    <?php endif; ?>
                                </p>
                                <?php if (trim((string) ($invoiceRow['description'] ?? '')) !== ''): ?>
                                    <p class="mt-2 text-sm text-slate-700"><?php echo s((string) $invoiceRow['description']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="flex items-center gap-2">
                                <a
                                    href="<?php echo s($downloadUrl); ?>"
                                    <?php echo $coreBillingIsPortal ? 'target="_blank" rel="noopener noreferrer"' : 'target="_blank" rel="noopener noreferrer"'; ?>
                                    class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                                >Ver / descargar</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
