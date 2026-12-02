<?php
/**
 * Requiere:
 * - $entityDocumentsEntityType: client|prospect
 * - $entityDocumentsEntityId: int
 * - $entityDocumentsGroupId: int
 * - $entityDocumentsMailActionBase: string (opcional)
 * - $pdo: PDO
 */

$entityDocumentsEntityType = strtolower(trim((string) ($entityDocumentsEntityType ?? '')));
$entityDocumentsEntityId = (int) ($entityDocumentsEntityId ?? 0);
$entityDocumentsGroupId = (int) ($entityDocumentsGroupId ?? 0);
$entityDocumentsMailActionBase = trim((string) ($entityDocumentsMailActionBase ?? ''));
$entityDocumentsRelatedProspectIds = array_values(array_unique(array_filter(array_map('intval', is_array($entityDocumentsRelatedProspectIds ?? null) ? $entityDocumentsRelatedProspectIds : []))));

if (!in_array($entityDocumentsEntityType, ['client', 'prospect'], true) || $entityDocumentsEntityId <= 0 || !($pdo instanceof PDO)) {
    return;
}

$entityDocumentsRows = [];
$entityDocumentsProposalCount = 0;
$entityDocumentsBudgetCount = 0;
$entityDocumentsInvoiceCount = 0;
$entityDocumentsProposalItemsById = [];
$entityDocumentsBudgetItemsById = [];
$entityDocumentsProposalMailStatsById = [];
$entityDocumentsBudgetMailStatsById = [];
$entityInvoiceRows = [];
$entityDocumentsJsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
$entityDocumentsDefaultTerms = 'Este presupuesto, al ser aceptado, requiere el abono del 50% antes de comenzar los trabajos y el 50% restante a la finalización. El pago se realizará mediante transferencia bancaria al IBAN indicado por la empresa. La validez de este documento queda sujeta a la fecha indicada y a la disponibilidad de recursos.';
$entityDocumentsNormalizeTaxId = static function (?string $value): string {
    $normalized = strtoupper(trim((string) $value));
    $normalized = preg_replace('/[^A-Z0-9]/', '', $normalized) ?? '';
    return $normalized;
};

try {
    require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
    require_once __DIR__ . '/../../src/Mail/MailMonitoringService.php';

    $params = [
        ':proposal_entity_id' => $entityDocumentsEntityId,
        ':budget_entity_id' => $entityDocumentsEntityId,
    ];
    $proposalBaseFilter = $entityDocumentsGroupId > 0 ? 'p.group_id = :proposal_gid AND ' : '';
    $budgetBaseFilter = $entityDocumentsGroupId > 0 ? 'b.group_id = :budget_gid AND ' : '';
    if ($entityDocumentsGroupId > 0) {
        $params[':proposal_gid'] = $entityDocumentsGroupId;
        $params[':budget_gid'] = $entityDocumentsGroupId;
    }
    if ($entityDocumentsEntityType === 'client') {
        $proposalWhere = $proposalBaseFilter . 'p.client_id = :proposal_entity_id';
        $budgetWhere = $budgetBaseFilter . 'b.client_id = :budget_entity_id';
        if ($entityDocumentsRelatedProspectIds !== []) {
            $proposalPh = [];
            $budgetPh = [];
            foreach ($entityDocumentsRelatedProspectIds as $idx => $relatedProspectId) {
                $proposalKey = ':p_rp' . $idx;
                $budgetKey = ':b_rp' . $idx;
                $proposalPh[] = $proposalKey;
                $budgetPh[] = $budgetKey;
                $params[$proposalKey] = $relatedProspectId;
                $params[$budgetKey] = $relatedProspectId;
            }
            $proposalWhere .= ' OR (' . $proposalBaseFilter . 'p.prospect_id IN (' . implode(',', $proposalPh) . '))';
            $budgetWhere .= ' OR (' . $budgetBaseFilter . 'b.prospect_id IN (' . implode(',', $budgetPh) . '))';
        }
    } else {
        $proposalWhere = $proposalBaseFilter . 'p.prospect_id = :proposal_entity_id';
        $budgetWhere = $budgetBaseFilter . 'b.prospect_id = :budget_entity_id';
    }
    $sql = "
        SELECT
            'proposal' AS doc_type,
            p.id,
            p.title,
            p.status,
            p.total,
            p.currency,
            p.valid_until,
            p.created_at,
            p.description,
            p.footer_terms
        FROM core_proposals p
        WHERE {$proposalWhere}

        UNION ALL

        SELECT
            'budget' AS doc_type,
            b.id,
            b.title,
            b.status,
            b.total,
            b.currency,
            b.valid_until,
            b.created_at,
            b.description,
            b.footer_terms
        FROM core_budgets b
        WHERE {$budgetWhere}

        ORDER BY created_at DESC, id DESC
        LIMIT 12
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $entityDocumentsRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $entityDocumentsProposalIds = [];
    $entityDocumentsBudgetIds = [];

    if ($entityDocumentsRows !== []) {
        foreach ($entityDocumentsRows as $entityDocumentsRow) {
            if ((string) ($entityDocumentsRow['doc_type'] ?? '') === 'proposal') {
                $entityDocumentsProposalCount++;
                $entityDocumentsProposalIds[] = (int) ($entityDocumentsRow['id'] ?? 0);
            } elseif ((string) ($entityDocumentsRow['doc_type'] ?? '') === 'budget') {
                $entityDocumentsBudgetCount++;
                $entityDocumentsBudgetIds[] = (int) ($entityDocumentsRow['id'] ?? 0);
            }
        }
    }

    if ($entityDocumentsProposalIds !== []) {
        $ph = implode(',', array_fill(0, count($entityDocumentsProposalIds), '?'));
        $stmtItems = $pdo->prepare("SELECT * FROM core_proposal_items WHERE proposal_id IN ($ph) ORDER BY proposal_id ASC, sort_order ASC, id ASC");
        $stmtItems->execute($entityDocumentsProposalIds);
        foreach (($stmtItems->fetchAll(PDO::FETCH_ASSOC) ?: []) as $item) {
            $docId = (int) ($item['proposal_id'] ?? 0);
            if (!isset($entityDocumentsProposalItemsById[$docId])) {
                $entityDocumentsProposalItemsById[$docId] = [];
            }
            $entityDocumentsProposalItemsById[$docId][] = $item;
        }
    }

    if ($entityDocumentsBudgetIds !== []) {
        $ph = implode(',', array_fill(0, count($entityDocumentsBudgetIds), '?'));
        $stmtItems = $pdo->prepare("SELECT * FROM core_budget_items WHERE budget_id IN ($ph) ORDER BY budget_id ASC, sort_order ASC, id ASC");
        $stmtItems->execute($entityDocumentsBudgetIds);
        foreach (($stmtItems->fetchAll(PDO::FETCH_ASSOC) ?: []) as $item) {
            $docId = (int) ($item['budget_id'] ?? 0);
            if (!isset($entityDocumentsBudgetItemsById[$docId])) {
                $entityDocumentsBudgetItemsById[$docId] = [];
            }
            $entityDocumentsBudgetItemsById[$docId][] = $item;
        }
    }

    if (($entityDocumentsProposalIds !== [] || $entityDocumentsBudgetIds !== []) && $entityDocumentsMailActionBase !== '') {
        $entityDocumentsMailService = new \App\Mail\MailMonitoringService($pdo);
        if ($entityDocumentsProposalIds !== []) {
            $entityDocumentsProposalMailStatsById = $entityDocumentsMailService->getThreadStatsForEntities('proposal', $entityDocumentsProposalIds, 2);
        }
        if ($entityDocumentsBudgetIds !== []) {
            $entityDocumentsBudgetMailStatsById = $entityDocumentsMailService->getThreadStatsForEntities('budget', $entityDocumentsBudgetIds, 2);
        }
    }

    $entityTaxId = '';
    if ($entityDocumentsEntityType === 'client') {
        $entityTaxStmt = $pdo->prepare('SELECT COALESCE(dni, "") FROM clients WHERE id = :id LIMIT 1');
        $entityTaxStmt->execute([':id' => $entityDocumentsEntityId]);
        $entityTaxId = $entityDocumentsNormalizeTaxId((string) ($entityTaxStmt->fetchColumn() ?: ''));
    } else {
        $entityTaxStmt = $pdo->prepare('SELECT COALESCE(dni, "") FROM prospects WHERE id = :id LIMIT 1');
        $entityTaxStmt->execute([':id' => $entityDocumentsEntityId]);
        $entityTaxId = $entityDocumentsNormalizeTaxId((string) ($entityTaxStmt->fetchColumn() ?: ''));
    }

    if ($entityTaxId !== '') {
        $billingTableExists = false;
        try {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $tableStmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $tableStmt->execute([':name' => 'billing_invoices']);
                $billingTableExists = (bool) $tableStmt->fetchColumn();
            } else {
                $tableStmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                $tableStmt->execute([':name' => 'billing_invoices']);
                $billingTableExists = ((int) $tableStmt->fetchColumn()) > 0;
            }
        } catch (Throwable $e) {
            $billingTableExists = false;
        }

        if ($billingTableExists) {
            $invoiceStmt = $pdo->prepare("
                SELECT
                    id,
                    series_code,
                    invoice_number,
                    issue_date,
                    operation_date,
                    currency,
                    status,
                    verifactu_status,
                    customer_name,
                    customer_tax_id,
                    description,
                    total_amount
                FROM billing_invoices
                WHERE UPPER(REPLACE(REPLACE(REPLACE(COALESCE(customer_tax_id, ''), ' ', ''), '-', ''), '.', '')) = :tax_id
                ORDER BY COALESCE(issue_date, operation_date, created_at) DESC, id DESC
                LIMIT 12
            ");
            $invoiceStmt->execute([':tax_id' => $entityTaxId]);
            $entityInvoiceRows = $invoiceStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $entityDocumentsInvoiceCount = count($entityInvoiceRows);
        }
    }
} catch (Throwable $e) {
    $entityDocumentsRows = [];
    $entityInvoiceRows = [];
}

if ($entityDocumentsRows === [] && $entityInvoiceRows === []) {
    return;
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Documentos comerciales y facturación</h3>
            <p class="label-mono text-[10px] text-secondary">Histórico vinculado al perfil</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($entityDocumentsProposalCount > 0): ?>
                <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Propuestas: <?php echo (int) $entityDocumentsProposalCount; ?></span>
            <?php endif; ?>
            <?php if ($entityDocumentsBudgetCount > 0): ?>
                <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Presupuestos: <?php echo (int) $entityDocumentsBudgetCount; ?></span>
            <?php endif; ?>
            <?php if ($entityDocumentsInvoiceCount > 0): ?>
                <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Facturas: <?php echo (int) $entityDocumentsInvoiceCount; ?></span>
            <?php endif; ?>
            <button
                type="button"
                hx-get="router.php?view=propuestas_presupuestos"
                hx-target="#main-content"
                class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
            >Abrir módulo</button>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
        <?php foreach ($entityDocumentsRows as $entityDocumentsRow): ?>
            <?php
            $entityDocumentsType = (string) ($entityDocumentsRow['doc_type'] ?? 'proposal');
            $entityDocumentsIsBudget = $entityDocumentsType === 'budget';
            $entityDocumentsTypeLabel = $entityDocumentsIsBudget ? 'Presupuesto' : 'Propuesta';
            $entityDocumentsTypeClass = $entityDocumentsIsBudget
                ? ui_badge_classes('success', 'soft', 'sm')
                : ui_badge_classes('info', 'soft', 'sm');
            $entityDocumentsStatus = strtolower(trim((string) ($entityDocumentsRow['status'] ?? 'draft')));
            $entityDocumentsStatusMap = [
                'draft' => ['Borrador', ui_badge_classes('neutral', 'soft', 'sm')],
                'sent' => ['Enviado', ui_badge_classes('warning', 'soft', 'sm')],
                'accepted' => ['Aceptado', ui_badge_classes('success', 'soft', 'sm')],
                'rejected' => ['Rechazado', ui_badge_classes('danger', 'soft', 'sm')],
                'cancelled' => ['Anulado', ui_badge_classes('neutral', 'soft', 'sm')],
            ];
            [$entityDocumentsStatusLabel, $entityDocumentsStatusClass] = $entityDocumentsStatusMap[$entityDocumentsStatus] ?? ['Estado', ui_badge_classes('neutral', 'soft', 'sm')];
            $entityDocumentsDocId = (int) ($entityDocumentsRow['id'] ?? 0);
            $entityDocumentsItems = $entityDocumentsIsBudget ? ($entityDocumentsBudgetItemsById[$entityDocumentsDocId] ?? []) : ($entityDocumentsProposalItemsById[$entityDocumentsDocId] ?? []);
            $entityDocumentsMailStats = $entityDocumentsIsBudget
                ? ($entityDocumentsBudgetMailStatsById[$entityDocumentsDocId] ?? ['total' => 0, 'needs_reply' => 0, 'latest_message_at' => '', 'samples' => []])
                : ($entityDocumentsProposalMailStatsById[$entityDocumentsDocId] ?? ['total' => 0, 'needs_reply' => 0, 'latest_message_at' => '', 'samples' => []]);
            $entityDocumentsPayload = [
                'id' => $entityDocumentsDocId,
                'docType' => $entityDocumentsType,
                'title' => (string) ($entityDocumentsRow['title'] ?? ''),
                'status' => (string) ($entityDocumentsRow['status'] ?? ''),
                'total' => number_format((float) ($entityDocumentsRow['total'] ?? 0), 2, ',', '.'),
                'currency' => (string) ($entityDocumentsRow['currency'] ?? 'EUR'),
                'client' => '',
                'validUntil' => (string) ($entityDocumentsRow['valid_until'] ?? ''),
                'description' => (string) ($entityDocumentsRow['description'] ?? ''),
                'footerTerms' => trim((string) ($entityDocumentsRow['footer_terms'] ?? '')) !== '' ? (string) ($entityDocumentsRow['footer_terms'] ?? '') : $entityDocumentsDefaultTerms,
                'items' => array_map(static function (array $it): array {
                    return [
                        'concept' => (string) ($it['concept'] ?? ''),
                        'qty' => (float) ($it['qty'] ?? 0),
                        'unit_price' => (float) ($it['unit_price'] ?? 0),
                        'tax_percent' => (float) ($it['tax_percent'] ?? 0),
                        'line_discount_pct' => (float) ($it['line_discount_pct'] ?? 0),
                        'line_total' => (float) ($it['line_total'] ?? 0),
                    ];
                }, $entityDocumentsItems),
            ];
            $entityDocumentsPayloadJson = json_encode($entityDocumentsPayload, $entityDocumentsJsonFlags);
            ?>
            <article class="rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="<?php echo s($entityDocumentsTypeClass); ?>"><?php echo s($entityDocumentsTypeLabel); ?></span>
                            <span class="<?php echo s($entityDocumentsStatusClass); ?>"><?php echo s($entityDocumentsStatusLabel); ?></span>
                        </div>
                        <p class="text-sm font-semibold text-primary"><?php echo s((string) ($entityDocumentsRow['title'] ?? ($entityDocumentsTypeLabel . ' #' . (int) ($entityDocumentsRow['id'] ?? 0)))); ?></p>
                    </div>
                    <span class="label-mono text-[10px] text-secondary">#<?php echo (int) ($entityDocumentsRow['id'] ?? 0); ?></span>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Importe</p>
                        <p class="text-sm font-semibold text-primary"><?php echo number_format((float) ($entityDocumentsRow['total'] ?? 0), 2, ',', '.'); ?> <?php echo s((string) ($entityDocumentsRow['currency'] ?? 'EUR')); ?></p>
                    </div>
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Válida hasta</p>
                        <p class="text-sm text-primary"><?php echo s((string) (($entityDocumentsRow['valid_until'] ?? '') !== '' ? $entityDocumentsRow['valid_until'] : 'Sin fecha')); ?></p>
                    </div>
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Creada</p>
                        <p class="text-sm text-primary"><?php echo s((string) (($entityDocumentsRow['created_at'] ?? '') !== '' ? $entityDocumentsRow['created_at'] : 'Sin fecha')); ?></p>
                    </div>
                </div>
                <?php if ((int) ($entityDocumentsMailStats['total'] ?? 0) > 0): ?>
                    <div class="rounded-lg border border-secondary/10 bg-white/70 p-3 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-1 rounded-md label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Hilos: <?php echo (int) ($entityDocumentsMailStats['total'] ?? 0); ?></span>
                                <?php if ((int) ($entityDocumentsMailStats['needs_reply'] ?? 0) > 0): ?>
                                    <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Pendientes: <?php echo (int) ($entityDocumentsMailStats['needs_reply'] ?? 0); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (trim((string) ($entityDocumentsMailStats['latest_message_at'] ?? '')) !== ''): ?>
                                <span class="label-mono text-[9px] text-secondary">Último: <?php echo s(date('d/m/Y H:i', strtotime((string) $entityDocumentsMailStats['latest_message_at']))); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($entityDocumentsMailStats['samples']) && is_array($entityDocumentsMailStats['samples'])): ?>
                            <div class="space-y-2">
                                <?php foreach ($entityDocumentsMailStats['samples'] as $mailThreadSample): ?>
                                    <?php
                                    $mailThreadSampleUrl = $entityDocumentsMailActionBase . '&action=mail_thread_detail&thread_id=' . (int) ($mailThreadSample['id'] ?? 0);
                                    $mailThreadSampleSubject = (string) (($mailThreadSample['subject'] ?? '') !== '' ? $mailThreadSample['subject'] : 'Hilo de correo');
                                    ?>
                                    <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between rounded-md border border-secondary/10 bg-neutral/40 px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-primary truncate"><?php echo s($mailThreadSampleSubject); ?></p>
                                            <p class="label-mono text-[9px] text-secondary">
                                                <?php echo s((string) ($mailThreadSample['mailbox_name'] ?? 'Buzón')); ?> ·
                                                <?php echo (int) ($mailThreadSample['message_count'] ?? 0); ?> mensajes
                                                <?php if (trim((string) ($mailThreadSample['latest_inbound_from'] ?? '')) !== ''): ?>
                                                    · <?php echo s((string) $mailThreadSample['latest_inbound_from']); ?>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            data-mail-thread-open="1"
                                            data-mail-thread-id="<?php echo (int) ($mailThreadSample['id'] ?? 0); ?>"
                                            data-mail-thread-subject="<?php echo s($mailThreadSampleSubject); ?>"
                                            data-mail-thread-url="<?php echo s($mailThreadSampleUrl); ?>"
                                            class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                                        >Abrir correo</button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" data-entity-doc-preview="<?php echo s((string) $entityDocumentsPayloadJson); ?>">
                        Ver
                    </button>
                    <button type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" data-entity-doc-pdf="<?php echo s((string) $entityDocumentsPayloadJson); ?>">
                        PDF
                    </button>
                </div>
            </article>
        <?php endforeach; ?>

        <?php foreach ($entityInvoiceRows as $invoiceRow): ?>
            <?php
            $invoiceId = (int) ($invoiceRow['id'] ?? 0);
            $invoiceStatus = strtolower(trim((string) ($invoiceRow['status'] ?? 'draft')));
            $invoiceFiscalStatus = strtolower(trim((string) ($invoiceRow['verifactu_status'] ?? 'draft')));
            $invoiceStatusMap = [
                'draft' => ['Borrador', ui_badge_classes('neutral', 'soft', 'sm')],
                'issued' => ['Emitida', ui_badge_classes('success', 'soft', 'sm')],
                'cancelled' => ['Anulada', ui_badge_classes('danger', 'soft', 'sm')],
            ];
            [$invoiceStatusLabel, $invoiceStatusClass] = $invoiceStatusMap[$invoiceStatus] ?? [ucfirst($invoiceStatus), ui_badge_classes('neutral', 'soft', 'sm')];
            $invoiceFiscalMap = [
                'draft' => ['Fiscal draft', ui_badge_classes('neutral', 'soft', 'sm')],
                'ready' => ['Lista AEAT', ui_badge_classes('info', 'soft', 'sm')],
                'submitted' => ['AEAT enviada', ui_badge_classes('info', 'soft', 'sm')],
                'accepted' => ['AEAT OK', ui_badge_classes('success', 'soft', 'sm')],
                'correct' => ['AEAT OK', ui_badge_classes('success', 'soft', 'sm')],
                'error' => ['AEAT error', ui_badge_classes('danger', 'soft', 'sm')],
                'incorrect' => ['AEAT error', ui_badge_classes('danger', 'soft', 'sm')],
                'rejected' => ['AEAT rechazada', ui_badge_classes('danger', 'soft', 'sm')],
                'failed' => ['AEAT fallida', ui_badge_classes('danger', 'soft', 'sm')],
            ];
            [$invoiceFiscalLabel, $invoiceFiscalClass] = $invoiceFiscalMap[$invoiceFiscalStatus] ?? [strtoupper($invoiceFiscalStatus !== '' ? $invoiceFiscalStatus : 'draft'), ui_badge_classes('neutral', 'soft', 'sm')];
            $invoiceRef = trim((string) ($invoiceRow['series_code'] ?? '')) . '-' . trim((string) ($invoiceRow['invoice_number'] ?? ''));
            $invoiceOpenUrl = 'router.php?view=gestion&section=facturacion&mode=' . ($invoiceStatus === 'draft' ? 'composer&billing_id=' . $invoiceId : 'list');
            ?>
            <article class="rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Factura</span>
                            <span class="<?php echo s($invoiceStatusClass); ?>"><?php echo s($invoiceStatusLabel); ?></span>
                            <span class="<?php echo s($invoiceFiscalClass); ?>"><?php echo s($invoiceFiscalLabel); ?></span>
                        </div>
                        <p class="text-sm font-semibold text-primary"><?php echo s($invoiceRef !== '-' ? $invoiceRef : ('Factura #' . $invoiceId)); ?></p>
                    </div>
                    <span class="label-mono text-[10px] text-secondary">#<?php echo $invoiceId; ?></span>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Importe</p>
                        <p class="text-sm font-semibold text-primary"><?php echo number_format((float) ($invoiceRow['total_amount'] ?? 0), 2, ',', '.'); ?> <?php echo s((string) ($invoiceRow['currency'] ?? 'EUR')); ?></p>
                    </div>
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Emisión</p>
                        <p class="text-sm text-primary"><?php echo s((string) (($invoiceRow['issue_date'] ?? '') !== '' ? $invoiceRow['issue_date'] : 'Sin fecha')); ?></p>
                    </div>
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Cliente fiscal</p>
                        <p class="text-sm text-primary"><?php echo s((string) (($invoiceRow['customer_name'] ?? '') !== '' ? $invoiceRow['customer_name'] : 'Sin nombre')); ?></p>
                    </div>
                </div>
                <?php $invoiceDescription = trim((string) ($invoiceRow['description'] ?? '')); ?>
                <?php if ($invoiceDescription !== ''): ?>
                    <p class="text-xs text-secondary whitespace-pre-wrap"><?php echo s($invoiceDescription); ?></p>
                <?php endif; ?>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        hx-get="<?php echo s($invoiceOpenUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                    >Abrir facturación</button>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php if (!defined('ENTITY_DOCUMENTS_PREVIEW_UI')): define('ENTITY_DOCUMENTS_PREVIEW_UI', true); ?>
<div id="entity-doc-preview-modal" class="hidden fixed inset-0 z-[90] bg-black/45 backdrop-blur-xs p-4">
    <div class="flex min-h-full items-center justify-center">
        <article class="w-full max-w-5xl rounded-xl bg-surface border border-secondary/15 shadow-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/15 flex items-center justify-between">
                <div>
                    <p id="entity-doc-preview-type" class="label-mono text-[10px] text-secondary"></p>
                    <h3 id="entity-doc-preview-title" class="headline-md text-primary"></h3>
                </div>
                <button type="button" id="entity-doc-preview-close" class="btn btn-xs">Cerrar</button>
            </div>
            <div class="p-6 space-y-4 max-h-[72vh] overflow-auto">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="rounded-lg border border-secondary/15 p-3">
                        <div class="label-mono text-[9px] text-secondary">Referencia</div>
                        <div id="entity-doc-preview-id" class="font-semibold text-primary"></div>
                    </div>
                    <div class="rounded-lg border border-secondary/15 p-3">
                        <div class="label-mono text-[9px] text-secondary">Válida hasta</div>
                        <div id="entity-doc-preview-valid" class="font-semibold text-primary"></div>
                    </div>
                    <div class="rounded-lg border border-secondary/15 p-3">
                        <div class="label-mono text-[9px] text-secondary">Total</div>
                        <div id="entity-doc-preview-total" class="font-semibold text-primary"></div>
                    </div>
                </div>
                <div id="entity-doc-preview-description-wrap" class="rounded-lg border border-secondary/15 bg-neutral/20 p-4">
                    <div class="label-mono text-[9px] text-secondary mb-2">Descripción / alcance</div>
                    <p id="entity-doc-preview-description" class="text-sm text-primary whitespace-pre-wrap"></p>
                </div>
                <div class="overflow-x-auto rounded-lg border border-secondary/15">
                    <table class="w-full min-w-[720px] text-sm">
                        <thead class="bg-neutral/60">
                            <tr>
                                <th class="px-3 py-2 text-left">Concepto</th>
                                <th class="px-3 py-2 text-right">Cant.</th>
                                <th class="px-3 py-2 text-right">Precio</th>
                                <th class="px-3 py-2 text-right">Dto. %</th>
                                <th class="px-3 py-2 text-right">IVA</th>
                                <th class="px-3 py-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody id="entity-doc-preview-items"></tbody>
                    </table>
                </div>
                <div class="rounded-lg border border-secondary/15 bg-neutral/20 p-4">
                    <div class="label-mono text-[9px] text-secondary mb-2">Condiciones</div>
                    <p id="entity-doc-preview-terms" class="text-sm text-primary whitespace-pre-wrap"></p>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-secondary/15 flex justify-end gap-2">
                <button type="button" id="entity-doc-preview-pdf" class="btn btn-primary">Exportar PDF</button>
            </div>
        </article>
    </div>
</div>
<script>
(function(){
    if (window.entityDocumentsPreviewInit) return;
    window.entityDocumentsPreviewInit = true;

    const modal = document.getElementById('entity-doc-preview-modal');
    const titleEl = document.getElementById('entity-doc-preview-title');
    const typeEl = document.getElementById('entity-doc-preview-type');
    const idEl = document.getElementById('entity-doc-preview-id');
    const validEl = document.getElementById('entity-doc-preview-valid');
    const totalEl = document.getElementById('entity-doc-preview-total');
    const descWrap = document.getElementById('entity-doc-preview-description-wrap');
    const descEl = document.getElementById('entity-doc-preview-description');
    const itemsEl = document.getElementById('entity-doc-preview-items');
    const termsEl = document.getElementById('entity-doc-preview-terms');
    const closeBtn = document.getElementById('entity-doc-preview-close');
    const pdfBtn = document.getElementById('entity-doc-preview-pdf');
    let currentPayload = null;

    const fmt = (value) => Number(value || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const parsePayload = (button, attr) => {
        const raw = button.getAttribute(attr);
        if (!raw) return null;
        try { return JSON.parse(raw); } catch (_) { return null; }
    };
    const closeModal = () => {
        modal?.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    };
    const openModal = (payload) => {
        if (!modal || !payload) return;
        currentPayload = payload;
        typeEl.textContent = payload.docType === 'budget' ? 'Presupuesto' : 'Propuesta';
        titleEl.textContent = String(payload.title || 'Documento');
        idEl.textContent = '#' + String(payload.id || '-');
        validEl.textContent = String(payload.validUntil || 'Sin fecha');
        totalEl.textContent = `${String(payload.total || '0,00')} ${String(payload.currency || 'EUR')}`;
        const description = String(payload.description || '').trim();
        descWrap.classList.toggle('hidden', description === '');
        descEl.textContent = description;
        termsEl.textContent = String(payload.footerTerms || '');
        itemsEl.innerHTML = '';
        (Array.isArray(payload.items) ? payload.items : []).forEach((item) => {
            const tr = document.createElement('tr');
            tr.className = 'border-t border-secondary/10';
            tr.innerHTML = `
                <td class="px-3 py-2 text-primary">${String(item.concept || '')}</td>
                <td class="px-3 py-2 text-right text-primary">${fmt(item.qty || 0)}</td>
                <td class="px-3 py-2 text-right text-primary">${fmt(item.unit_price || 0)}</td>
                <td class="px-3 py-2 text-right text-primary">${fmt(item.line_discount_pct || 0)}%</td>
                <td class="px-3 py-2 text-right text-primary">${fmt(item.tax_percent || 0)}%</td>
                <td class="px-3 py-2 text-right font-semibold text-primary">${fmt(item.line_total || 0)}</td>
            `;
            itemsEl.appendChild(tr);
        });
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    };

    const loadScriptOnce = (id, src) => new Promise((resolve, reject) => {
        const existing = document.getElementById(id);
        if (existing) {
            if (existing.dataset.loaded === '1') return resolve();
            existing.addEventListener('load', () => resolve(), { once: true });
            existing.addEventListener('error', () => reject(new Error('No se pudo cargar ' + src)), { once: true });
            return;
        }
        const s = document.createElement('script');
        s.id = id;
        s.src = src;
        s.async = true;
        s.addEventListener('load', () => { s.dataset.loaded = '1'; resolve(); }, { once: true });
        s.addEventListener('error', () => reject(new Error('No se pudo cargar ' + src)), { once: true });
        document.head.appendChild(s);
    });
    const ensurePdfDeps = async () => {
        if (window.jspdf && typeof window.jspdf.jsPDF === 'function') return true;
        await loadScriptOnce('entity-doc-jspdf-lib', 'assets/vendor/jspdf/jspdf.umd.min.js?v=1');
        await loadScriptOnce('entity-doc-jspdf-autotable-lib', 'assets/vendor/jspdf/jspdf.plugin.autotable.min.js?v=1');
        return !!(window.jspdf && typeof window.jspdf.jsPDF === 'function');
    };
    const exportPdf = async (payload) => {
        if (!payload) return;
        const business = <?php echo json_encode($business ?? ['name' => 'Mi negocio', 'legal_name' => '', 'tax_id' => '', 'email' => '', 'phone' => '', 'website' => '', 'address' => '', 'logo_path' => ''], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
        const loaded = await ensurePdfDeps();
        if (!loaded) throw new Error('No se pudo cargar el motor PDF.');
        const api = window.jspdf;
        const doc = new api.jsPDF({ unit: 'mm', format: 'a4' });
        const margin = 14;
        const pageW = doc.internal.pageSize.getWidth();
        const pageH = doc.internal.pageSize.getHeight();
        const contentW = pageW - (margin * 2);
        const brand = [32, 47, 55];
        const accent = [215, 223, 235];
        const textMuted = [96, 109, 128];
        let y = 16;
        doc.setFillColor(248, 250, 253);
        doc.rect(0, 0, pageW, 42, 'F');
        doc.setFillColor(brand[0], brand[1], brand[2]);
        doc.rect(margin, 10, 3, 16, 'F');
        doc.setFont('helvetica', 'bold');
        doc.setTextColor(brand[0], brand[1], brand[2]);
        doc.setFontSize(18);
        doc.text(String(business.name || business.legal_name || 'Mi negocio'), margin + 8, 19);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        const rightTop = [];
        if (business.tax_id) rightTop.push('NIF/CIF: ' + String(business.tax_id));
        if (business.phone) rightTop.push('Tel: ' + String(business.phone));
        if (business.email) rightTop.push(String(business.email));
        if (rightTop.length > 0) {
            doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
            doc.text(rightTop.join('  |  '), pageW - margin, 18, { align: 'right' });
        }
        doc.setDrawColor(accent[0], accent[1], accent[2]);
        doc.line(margin, 33, pageW - margin, 33);
        y = 46;
        doc.setFont('helvetica', 'bold');
        doc.setTextColor(brand[0], brand[1], brand[2]);
        doc.setFontSize(23);
        doc.text(String(payload.title || 'Documento'), margin, y);
        y += 5;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(10);
        doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
        doc.text(payload.docType === 'budget' ? 'Presupuesto comercial' : 'Propuesta comercial', margin, y + 3);
        y += 10;
        doc.setFillColor(247, 249, 252);
        doc.roundedRect(margin, y, contentW, 24, 4, 4, 'F');
        doc.setDrawColor(accent[0], accent[1], accent[2]);
        doc.roundedRect(margin, y, contentW, 24, 4, 4, 'S');
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8);
        doc.text('REFERENCIA', margin + 5, y + 7);
        doc.text('VÁLIDA HASTA', margin + 68, y + 7);
        doc.text('TOTAL', pageW - margin - 36, y + 7);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(10);
        doc.text('#' + String(payload.id || '-'), margin + 5, y + 15);
        doc.text(String(payload.validUntil || 'Sin fecha'), margin + 68, y + 15);
        doc.text(`${String(payload.total || '0,00')} ${String(payload.currency || 'EUR')}`, pageW - margin - 5, y + 15, { align: 'right' });
        y += 32;
        const description = String(payload.description || '').trim();
        if (description !== '') {
            const split = doc.splitTextToSize(description, contentW - 12);
            const h = Math.max(16, split.length * 4.5 + 10);
            doc.roundedRect(margin, y, contentW, h, 4, 4, 'S');
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(8);
            doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
            doc.text('DESCRIPCIÓN / ALCANCE', margin + 6, y + 7);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(10);
            doc.setTextColor(brand[0], brand[1], brand[2]);
            doc.text(split, margin + 6, y + 14);
            y += h + 8;
        }
        const body = (Array.isArray(payload.items) ? payload.items : []).map((it) => [
            String(it.concept || ''),
            fmt(it.qty || 0),
            fmt(it.unit_price || 0),
            fmt(it.line_discount_pct || 0) + '%',
            fmt(it.tax_percent || 0) + '%',
            fmt(it.line_total || 0),
        ]);
        if (typeof doc.autoTable === 'function') {
            doc.autoTable({
                startY: y,
                head: [['Concepto', 'Cant.', 'Precio', 'Dto. %', 'IVA', 'Total']],
                body,
                styles: { font: 'helvetica', fontSize: 9, cellPadding: { top: 3, right: 3, bottom: 3, left: 3 }, textColor: brand, lineColor: [230, 235, 242], lineWidth: 0.2 },
                headStyles: { fillColor: brand, textColor: 255, fontStyle: 'bold' },
                alternateRowStyles: { fillColor: [249, 251, 253] },
                columnStyles: { 1: { halign: 'center', cellWidth: 18 }, 2: { halign: 'right', cellWidth: 26 }, 3: { halign: 'right', cellWidth: 24 }, 4: { halign: 'right', cellWidth: 24 }, 5: { halign: 'right', cellWidth: 24 } },
                margin: { left: margin, right: margin }
            });
            y = doc.lastAutoTable && doc.lastAutoTable.finalY ? doc.lastAutoTable.finalY + 8 : y + 8;
        }
        const terms = String(payload.footerTerms || '').trim();
        if (terms !== '') {
            const split = doc.splitTextToSize(terms, contentW - 12);
            const h = Math.max(20, split.length * 4.2 + 12);
            if (y + h > pageH - 28) {
                doc.addPage();
                y = 18;
            }
            doc.roundedRect(margin, y, contentW, h, 4, 4, 'S');
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(13);
            doc.setTextColor(brand[0], brand[1], brand[2]);
            doc.text('Condiciones', margin + 6, y + 8);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(9);
            doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
            doc.text(split, margin + 6, y + 15);
        }
        doc.setDrawColor(230, 234, 241);
        doc.line(margin, pageH - 20, pageW - margin, pageH - 20);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(textMuted[0], textMuted[1], textMuted[2]);
        doc.text(payload.docType === 'budget' ? 'Presupuesto comercial' : 'Propuesta comercial', pageW - margin, pageH - 14, { align: 'right' });
        doc.save(`${payload.docType || 'documento'}-${String(payload.id || 'sin-id')}.pdf`);
    };

    document.addEventListener('click', async (event) => {
        const target = event.target;
        const previewBtn = target instanceof Element ? target.closest('[data-entity-doc-preview]') : null;
        const pdfTrigger = target instanceof Element ? target.closest('[data-entity-doc-pdf]') : null;
        if (previewBtn instanceof HTMLElement) {
            const payload = parsePayload(previewBtn, 'data-entity-doc-preview');
            openModal(payload);
            return;
        }
        if (pdfTrigger instanceof HTMLElement) {
            const payload = parsePayload(pdfTrigger, 'data-entity-doc-pdf');
            if (!payload) return;
            try {
                await exportPdf(payload);
            } catch (error) {
                alert(error instanceof Error ? error.message : 'No se pudo exportar el PDF.');
            }
            return;
        }
        if (target === modal) {
            closeModal();
        }
    });

    closeBtn?.addEventListener('click', closeModal);
    pdfBtn?.addEventListener('click', async () => {
        if (!currentPayload) return;
        try {
            await exportPdf(currentPayload);
        } catch (error) {
            alert(error instanceof Error ? error.message : 'No se pudo exportar el PDF.');
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
})();
</script>
<?php include __DIR__ . '/mail_thread_slideover_bindings.php'; ?>
<?php endif; ?>
