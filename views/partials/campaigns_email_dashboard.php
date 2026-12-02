<?php
/**
 * Dashboard principal de campañas email.
 * Muestra listado, estado operativo y la configuración aislada del canal.
 */

require_once __DIR__ . '/../../src/Mail/campaign_mailer.php';

$campaignSettings = campaign_mailer_load_settings($pdo);
$campaignMode = (string) ($campaignSettings['mode'] ?? 'disabled');
$campaignBrevo = is_array($campaignSettings['custom_brevo'] ?? null) ? $campaignSettings['custom_brevo'] : [];
$campaignWebhookBrevo = is_array($campaignSettings['webhooks']['brevo'] ?? null) ? $campaignSettings['webhooks']['brevo'] : [];

$statusFilter = strtolower(trim((string) ($_GET['estado'] ?? '')));
$query = trim((string) ($_GET['q'] ?? ''));
$sort = strtolower(trim((string) ($_GET['sort'] ?? 'id_desc')));
$perPage = (int) ($_GET['per_page'] ?? 25);
$page = (int) ($_GET['page'] ?? 1);
$validStatuses = ['draft', 'scheduled', 'processing', 'paused', 'cancelled', 'sent', 'failed'];
$validSorts = [
    'id_desc' => 'c.id DESC',
    'created_desc' => 'c.created_at DESC, c.id DESC',
    'scheduled_desc' => 'COALESCE(c.scheduled_at, c.created_at) DESC, c.id DESC',
    'scheduled_asc' => 'COALESCE(c.scheduled_at, c.created_at) ASC, c.id ASC',
    'status_asc' => 'c.status ASC, c.id DESC',
];
if (!isset($validSorts[$sort])) {
    $sort = 'id_desc';
}
if (!in_array($perPage, [10, 25, 50, 100], true)) {
    $perPage = 25;
}
if ($page < 1) {
    $page = 1;
}
$where = [];
$params = [];
if ($statusFilter !== '' && in_array($statusFilter, $validStatuses, true)) {
    $where[] = 'c.status = :status';
    $params[':status'] = $statusFilter;
}
if ($query !== '') {
    $where[] = 'c.subject LIKE :query';
    $params[':query'] = '%' . $query . '%';
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countSql = "
    SELECT COUNT(*)
    FROM email_campaigns c
    {$whereSql}
";
try {
    $stmtCampaignCount = $pdo->prepare($countSql);
    $stmtCampaignCount->execute($params);
    $campaignsTotal = (int) ($stmtCampaignCount->fetchColumn() ?: 0);
} catch (Throwable $e) {
    $campaignsTotal = 0;
}
$pagesTotal = max(1, (int) ceil($campaignsTotal / $perPage));
if ($page > $pagesTotal) {
    $page = $pagesTotal;
}
$offset = max(0, ($page - 1) * $perPage);

$listSql = "
    SELECT
        c.id,
        c.subject,
        c.status,
        c.created_at,
        c.scheduled_at,
        c.delivery_provider,
        c.template_snapshot_subject,
        c.template_snapshot_content,
        COALESCE(d.total_deliveries, 0) AS total_deliveries,
        COALESCE(d.sent_deliveries, 0) AS sent_deliveries,
        COALESCE(d.failed_deliveries, 0) AS failed_deliveries
    FROM email_campaigns c
    LEFT JOIN (
        SELECT
            campaign_id,
            COUNT(*) AS total_deliveries,
            SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_deliveries,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_deliveries
        FROM email_campaign_deliveries
        GROUP BY campaign_id
    ) d ON d.campaign_id = c.id
    {$whereSql}
    ORDER BY {$validSorts[$sort]}
    LIMIT :limit OFFSET :offset
";
try {
    $stmtCampaignList = $pdo->prepare($listSql);
    foreach ($params as $paramKey => $paramValue) {
        $stmtCampaignList->bindValue($paramKey, $paramValue);
    }
    $stmtCampaignList->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmtCampaignList->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtCampaignList->execute();
    $campaignRows = $stmtCampaignList->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $campaignRows = [];
}

$campaignPreviewMap = [];
foreach ($campaignRows as $campaignRow) {
    $rowId = (int) ($campaignRow['id'] ?? 0);
    if ($rowId <= 0) {
        continue;
    }
    $rowProvider = strtolower(trim((string) ($campaignRow['delivery_provider'] ?? 'default')));
    $campaignPreviewMap[$rowId] = [
        'subject' => trim((string) (($campaignRow['template_snapshot_subject'] ?? '') !== '' ? $campaignRow['template_snapshot_subject'] : ($campaignRow['subject'] ?? ''))),
        'html' => trim((string) ($campaignRow['template_snapshot_content'] ?? '')),
        'status' => strtolower(trim((string) ($campaignRow['status'] ?? 'draft'))),
        'provider_label' => 'Brevo',
        'created_at' => trim((string) ($campaignRow['created_at'] ?? '')),
        'scheduled_at' => trim((string) ($campaignRow['scheduled_at'] ?? '')),
    ];
}

try {
    $statusRows = $pdo->query("
        SELECT status, COUNT(*) AS total
        FROM email_campaigns
        GROUP BY status
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $statusRows = [];
}
$statusCountMap = ['draft' => 0, 'scheduled' => 0, 'processing' => 0, 'paused' => 0, 'cancelled' => 0, 'sent' => 0, 'failed' => 0];
foreach ($statusRows as $statusRow) {
    $rawStatus = strtolower(trim((string) ($statusRow['status'] ?? '')));
    if (array_key_exists($rawStatus, $statusCountMap)) {
        $statusCountMap[$rawStatus] = (int) ($statusRow['total'] ?? 0);
    }
}

$deliveryStatusMap = ['pending' => 0, 'sent' => 0, 'failed' => 0, 'cancelled' => 0];
try {
    $deliveryStatusRows = $pdo->query("
        SELECT status, COUNT(*) AS total
        FROM email_campaign_deliveries
        GROUP BY status
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $deliveryStatusRows = [];
}
foreach ($deliveryStatusRows as $deliveryStatusRow) {
    $rawStatus = strtolower(trim((string) ($deliveryStatusRow['status'] ?? '')));
    if (array_key_exists($rawStatus, $deliveryStatusMap)) {
        $deliveryStatusMap[$rawStatus] = (int) ($deliveryStatusRow['total'] ?? 0);
    }
}

try {
    $deliveryIssueRows = $pdo->query("
        SELECT
            d.campaign_id,
            d.recipient_email,
            d.status,
            d.last_error,
            d.provider_key,
            d.provider_message_id,
            d.provider_trace_summary,
            d.updated_at,
            c.subject
        FROM email_campaign_deliveries d
        INNER JOIN email_campaigns c ON c.id = d.campaign_id
        WHERE d.last_error IS NOT NULL
          AND TRIM(d.last_error) <> ''
        ORDER BY COALESCE(d.updated_at, d.created_at) DESC, d.id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $deliveryIssueRows = [];
}

try {
    $deliveryRecentRows = $pdo->query("
        SELECT
            d.campaign_id,
            d.recipient_email,
            d.status,
            d.provider_key,
            d.provider_message_id,
            d.provider_trace_summary,
            d.sent_at,
            d.updated_at,
            c.subject
        FROM email_campaign_deliveries d
        INNER JOIN email_campaigns c ON c.id = d.campaign_id
        WHERE d.status IN ('sent', 'pending')
        ORDER BY COALESCE(d.sent_at, d.updated_at, d.created_at) DESC, d.id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $deliveryRecentRows = [];
}

try {
    $deliveryWebhookRows = $pdo->query("
        SELECT
            e.campaign_id,
            e.recipient_email,
            e.provider_message_id,
            e.event_key,
            e.summary,
            e.event_at,
            c.subject
        FROM email_campaign_delivery_events e
        INNER JOIN email_campaigns c ON c.id = e.campaign_id
        ORDER BY COALESCE(e.event_at, e.created_at) DESC, e.id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $deliveryWebhookRows = [];
}

try {
    $deliverySuppressionSummary = $pdo->query("
        SELECT
            COUNT(*) AS total_active,
            SUM(CASE WHEN reason_key = 'unsubscribed' THEN 1 ELSE 0 END) AS unsubscribed_count,
            SUM(CASE WHEN reason_key = 'spam_complaint' THEN 1 ELSE 0 END) AS spam_count,
            SUM(CASE WHEN reason_key IN ('hard_bounce', 'invalid_email', 'blocked') THEN 1 ELSE 0 END) AS delivery_block_count
        FROM email_campaign_suppressions
        WHERE is_active = 1
    ")->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $deliverySuppressionSummary = [];
}

try {
    $deliverySuppressionRows = $pdo->query("
        SELECT
            email,
            reason_key,
            source_provider,
            source_event,
            source_campaign_id,
            notes,
            updated_at
        FROM email_campaign_suppressions
        WHERE is_active = 1
        ORDER BY updated_at DESC, id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $deliverySuppressionRows = [];
}

try {
    $deliveryCampaignRows = $pdo->query("
        SELECT
            c.id,
            c.subject,
            c.status,
            c.delivery_provider,
            c.created_at,
            c.scheduled_at,
            COALESCE(d.total_deliveries, 0) AS total_deliveries,
            COALESCE(d.sent_deliveries, 0) AS sent_deliveries,
            COALESCE(d.failed_deliveries, 0) AS failed_deliveries,
            COALESCE(d.pending_deliveries, 0) AS pending_deliveries
        FROM email_campaigns c
        LEFT JOIN (
            SELECT
                campaign_id,
                COUNT(*) AS total_deliveries,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_deliveries,
                SUM(CASE WHEN status IN ('failed', 'cancelled') THEN 1 ELSE 0 END) AS failed_deliveries,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_deliveries
            FROM email_campaign_deliveries
            GROUP BY campaign_id
        ) d ON d.campaign_id = c.id
        ORDER BY COALESCE(c.scheduled_at, c.created_at) DESC, c.id DESC
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $deliveryCampaignRows = [];
}

$modeLabelMap = [
    'custom_brevo' => 'Proveedor conectado',
    'disabled' => 'Desactivado',
];
$modeToneMap = [
    'custom_brevo' => ui_badge_classes('info', 'soft', 'sm'),
    'disabled' => ui_badge_classes('danger', 'soft', 'sm'),
];
$providerLabelMap = [
    'brevo' => 'Brevo',
    'default' => 'Brevo',
    '' => 'Sin proveedor',
];
$statusLabelMap = [
    'draft' => 'Borrador',
    'scheduled' => 'Programada',
    'processing' => 'Enviando',
    'paused' => 'Pausada',
    'cancelled' => 'Cancelada',
    'sent' => 'Enviada',
    'failed' => 'Con fallos',
];
$statusToneMap = [
    'draft' => ui_badge_classes('neutral', 'soft', 'sm'),
    'scheduled' => ui_badge_classes('info', 'soft', 'sm'),
    'processing' => ui_badge_classes('warning', 'soft', 'sm'),
    'paused' => ui_badge_classes('special', 'soft', 'sm'),
    'cancelled' => ui_badge_classes('danger', 'soft', 'sm'),
    'sent' => ui_badge_classes('success', 'soft', 'sm'),
    'failed' => ui_badge_classes('danger', 'soft', 'sm'),
];

$successMessage = '';
if ($message_ok === true) {
    if ($message_result_type === 'delivery_provider_saved') {
        $successMessage = 'Proveedor de campañas actualizado correctamente.';
    } elseif ($message_result_type === 'campaign_dispatched') {
        $successMessage = 'Campaña encolada para envío.';
    } elseif ($message_result_type === 'campaign_paused') {
        $successMessage = 'Campaña pausada correctamente.';
    } elseif ($message_result_type === 'campaign_resumed') {
        $successMessage = 'Campaña reanudada correctamente.';
    } elseif ($message_result_type === 'campaign_cancelled') {
        $successMessage = 'Campaña cancelada correctamente.';
    } else {
        $successMessage = 'Operación completada correctamente.';
    }
}

$campaignModeUi = in_array($campaignMode, ['custom_brevo', 'disabled'], true)
    ? $campaignMode
    : 'disabled';

$campaignGridColumnsDefault = [
    'campaign' => true,
    'status' => true,
    'scheduled' => true,
    'provider' => true,
    'deliveries' => true,
    'actions' => true,
];

ob_start();
?>
    <button type="button" id="campaign-dashboard-delivery-open" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Entrega</button>
    <a href="router.php?view=mensajes&modo=crear" hx-get="router.php?view=mensajes&modo=crear" hx-target="#main-content" hx-swap="innerHTML" class="<?php echo ui_button_classes('primary', 'md'); ?>">Nueva campaña</a>
<?php
$moduleHeroActionsHtml = trim((string) ob_get_clean());
$moduleHeroKey = 'notas';
$moduleHeroTitle = 'Campañas';
$moduleHeroDescription = 'Operativa de envíos masivos, control de estado y gestión del canal marketing.';
$moduleHeroOnCanvas = true;
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($successMessage !== ''): ?>
        <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/5 px-4 py-3 text-sm text-emerald-700"><?php echo s($successMessage); ?></div>
    <?php elseif ($message_error !== ''): ?>
        <div class="rounded-xl border border-red-500/20 bg-red-500/5 px-4 py-3 text-sm text-red-700"><?php echo s($message_error); ?></div>
    <?php endif; ?>

    <?php include __DIR__ . '/module_hero.php'; ?>

    <section class="bg-surface border border-secondary/10 rounded-lg p-3 space-y-3 min-w-0">
        <div class="flex flex-wrap items-center gap-2 min-w-0">
            <span class="inline-flex items-center rounded-md px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($modeLabelMap[$campaignModeUi] ?? 'Desactivado'); ?></span>
            <span class="inline-flex items-center rounded-md px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Borradores <?php echo (int) $statusCountMap['draft']; ?></span>
            <span class="inline-flex items-center rounded-md px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Programadas <?php echo (int) $statusCountMap['scheduled']; ?></span>
            <span class="inline-flex items-center rounded-md px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Enviando <?php echo (int) $statusCountMap['processing']; ?></span>
            <span class="inline-flex items-center rounded-md px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Enviadas <?php echo (int) $statusCountMap['sent']; ?></span>
        </div>
    </section>

    <div class="space-y-6">
        <?php
            /*
             * GRUPOS DE FILTRO DECLARADOS.
             *
             * Estado es un DESPLEGABLE por la regla y sin excepcion: siete
             * estados de campana mas la opcion neutra son ocho, muy por encima
             * del corte de seis. Con ocho chips el panel necesitaria tres
             * filas y dejaria de leerse de un vistazo.
             */
            /* core-table-filter-groups:campaigns:inicio */
            $campaignStatusOptions = [['value' => '', 'label' => 'Todos los estados', 'selected' => false]];
            foreach ($statusLabelMap as $statusValue => $statusLabel) {
                $campaignStatusOptions[] = [
                    'value' => (string) $statusValue,
                    'label' => (string) $statusLabel,
                    'selected' => $statusFilter === $statusValue,
                ];
            }
            $tableFilterGroups = [
                [
                    // Filtro de cliente: el boton "Aplicar" lee este `id` y
                    // arma la navegacion (`estado=`). No hay `name` porque no
                    // lo recoge ningun formulario.
                    'label' => 'Estado',
                    'parameter' => 'campaign-grid-filter-status',
                    'options' => $campaignStatusOptions,
                    'field' => [
                        'id' => 'campaign-grid-filter-status',
                        'class' => 'bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden',
                        'attributes' => [
                            'data-core-select' => true,
                            'data-core-select-search' => 'false',
                            'data-core-select-placeholder' => 'Estado',
                        ],
                    ],
                ],
            ];
            /* core-table-filter-groups:campaigns:fin */
        ?>
        <?php ob_start(); ?>
            <?php // SALIDA DE ESCAPE: el buscador y el boton "Aplicar" no son conjuntos de opciones. ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-2">
                <input type="hidden" name="modo" value="lista">
                <input type="text" id="campaign-grid-filter-query" value="<?php echo s($query); ?>" placeholder="Buscar asunto..." class="xl:col-span-2 <?php echo ui_field_classes('text'); ?>">
                <button type="button" id="campaign-grid-filter-apply" class="<?php echo ui_button_classes('primary', 'md'); ?>">Aplicar</button>
            </div>
        <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
        <?php
            $tableFiltersId = 'campaign-filters';
            $tableFiltersClass = 'hidden w-full min-w-0 overflow-x-hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
            include __DIR__ . '/core_table_filters_panel.php';
        ?>

        <section class="space-y-4 min-w-0">
            <?php ob_start(); ?>
                <div class="flex flex-wrap gap-3">
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-campaign-col-toggle="campaign" checked> Campaña</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-campaign-col-toggle="status" checked> Estado</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-campaign-col-toggle="scheduled" checked> Programada</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-campaign-col-toggle="provider" checked> Proveedor</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-campaign-col-toggle="deliveries" checked> Entregas</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-campaign-col-toggle="actions" checked> Acciones</label>
                </div>
            <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
            <div class="mb-3 flex flex-wrap items-center justify-end gap-2 min-w-0">
                        <button type="button" id="campaign-grid-filter" aria-expanded="false" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Filtros</button>
                        <select id="campaign-grid-sort" data-core-select data-core-select-search="false" data-core-select-placeholder="Orden" class="crm-mobile-fill <?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                        <option value="id_desc" <?php echo $sort === 'id_desc' ? 'selected' : ''; ?>>Orden: ID desc</option>
                        <option value="created_desc" <?php echo $sort === 'created_desc' ? 'selected' : ''; ?>>Orden: recientes</option>
                        <option value="scheduled_desc" <?php echo $sort === 'scheduled_desc' ? 'selected' : ''; ?>>Orden: programadas desc</option>
                        <option value="scheduled_asc" <?php echo $sort === 'scheduled_asc' ? 'selected' : ''; ?>>Orden: programadas asc</option>
                        <option value="status_asc" <?php echo $sort === 'status_asc' ? 'selected' : ''; ?>>Orden: estado</option>
                        </select>
                        <button type="button" id="campaign-grid-columns" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Columnas</button>
            </div>
            <?php
                $tableColumnsId = 'campaign-columns-panel';
                $tableColumnsClass = 'hidden mb-4 bg-surface border border-secondary/10 rounded-md p-3';
                include __DIR__ . '/core_table_columns_panel.php';
            ?>

            <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden min-w-0">
            <div class="overflow-x-auto min-w-0">
                <table class="w-full text-left border-collapse min-w-[980px] lg:min-w-[1140px] text-sm">
                    <thead>
                        <tr class="bg-neutral/50 border-b border-secondary/10">
                            <th data-grid-col="campaign" class="px-5 py-3 label-mono text-secondary">Campaña</th>
                            <th data-grid-col="status" class="px-5 py-3 label-mono text-secondary">Estado</th>
                            <th data-grid-col="scheduled" class="px-5 py-3 label-mono text-secondary">Programada</th>
                            <th data-grid-col="provider" class="px-5 py-3 label-mono text-secondary">Proveedor</th>
                            <th data-grid-col="deliveries" class="px-5 py-3 label-mono text-secondary">Entregas</th>
                            <th data-grid-col="actions" class="px-5 py-3 label-mono text-secondary text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if ($campaignRows === []): ?>
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-secondary">No hay campañas para los filtros actuales.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($campaignRows as $campaignRow): ?>
                            <?php
                            $rowId = (int) ($campaignRow['id'] ?? 0);
                            $rowStatus = strtolower(trim((string) ($campaignRow['status'] ?? 'draft')));
                            $rowProvider = strtolower(trim((string) ($campaignRow['delivery_provider'] ?? 'default')));
                            $providerLabel = 'Brevo';
                            $rowScheduledAt = trim((string) ($campaignRow['scheduled_at'] ?? ''));
                            ?>
                            <tr class="group hover:bg-neutral/30 transition-all duration-200">
                                <td data-grid-col="campaign" class="px-5 py-4 align-top">
                                    <a href="router.php?view=mensajes&modo=crear&reuse_campaign_id=<?php echo $rowId; ?>" hx-get="router.php?view=mensajes&modo=crear&reuse_campaign_id=<?php echo $rowId; ?>" hx-target="#main-content" hx-swap="innerHTML" class="font-semibold text-primary hover:text-tertiary">
                                        <?php echo s((string) ($campaignRow['subject'] ?? 'Sin asunto')); ?>
                                    </a>
                                    <p class="mt-1 text-xs text-secondary">#<?php echo $rowId; ?> · creada <?php echo s((string) ($campaignRow['created_at'] ?? '')); ?></p>
                                </td>
                                <td data-grid-col="status" class="px-5 py-4 align-top">
                                    <span class="<?php echo s($statusToneMap[$rowStatus] ?? $statusToneMap['draft']); ?>">
                                        <?php echo s($statusLabelMap[$rowStatus] ?? strtoupper($rowStatus)); ?>
                                    </span>
                                </td>
                                <td data-grid-col="scheduled" class="px-5 py-4 align-top text-secondary">
                                    <?php echo $rowScheduledAt !== '' ? s($rowScheduledAt) : 'Sin programar'; ?>
                                </td>
                                <td data-grid-col="provider" class="px-5 py-4 align-top text-secondary"><?php echo s($providerLabel); ?></td>
                                <td data-grid-col="deliveries" class="px-5 py-4 align-top text-secondary">
                                    <span class="font-semibold text-primary"><?php echo (int) ($campaignRow['sent_deliveries'] ?? 0); ?></span> enviadas
                                    <span class="mx-1 text-secondary/40">/</span>
                                    <span><?php echo (int) ($campaignRow['total_deliveries'] ?? 0); ?></span> total
                                    <?php if ((int) ($campaignRow['failed_deliveries'] ?? 0) > 0): ?>
                                        <p class="mt-1 text-xs text-red-600"><?php echo (int) ($campaignRow['failed_deliveries'] ?? 0); ?> con fallo</p>
                                    <?php endif; ?>
                                </td>
                                <td data-grid-col="actions" class="px-5 py-4 align-top">
                                    <div class="flex flex-wrap items-center justify-end gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                        <button type="button" data-campaign-preview-open="<?php echo $rowId; ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Preview">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                        </button>
                                        <a href="router.php?view=mensajes&modo=crear&reuse_campaign_id=<?php echo $rowId; ?>" hx-get="router.php?view=mensajes&modo=crear&reuse_campaign_id=<?php echo $rowId; ?>" hx-target="#main-content" hx-swap="innerHTML" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Editar">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                        </a>
                                        <?php if (!in_array($rowStatus, ['processing', 'sent', 'cancelled'], true)): ?>
                                            <form hx-post="router.php?view=mensajes&action=dispatch_campaign" hx-target="#main-content" hx-swap="innerHTML">
                                                <input type="hidden" name="campaign_id" value="<?php echo $rowId; ?>">
                                                <button type="submit" class="w-8 h-8 inline-flex items-center justify-center rounded-md border border-tertiary/30 text-tertiary hover:bg-tertiary/10 transition-colors" title="Enviar">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (in_array($rowStatus, ['scheduled', 'processing'], true)): ?>
                                            <form hx-post="router.php?view=mensajes&action=control_campaign" hx-target="#main-content" hx-swap="innerHTML">
                                                <input type="hidden" name="campaign_id" value="<?php echo $rowId; ?>">
                                                <input type="hidden" name="operation" value="pause">
                                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Pausar">
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M5 4h3v12H5V4zm7 0h3v12h-3V4z"></path></svg>
                                                </button>
                                            </form>
                                        <?php elseif ($rowStatus === 'paused'): ?>
                                            <form hx-post="router.php?view=mensajes&action=control_campaign" hx-target="#main-content" hx-swap="innerHTML">
                                                <input type="hidden" name="campaign_id" value="<?php echo $rowId; ?>">
                                                <input type="hidden" name="operation" value="resume">
                                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Reanudar">
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M6 4l10 6-10 6V4z"></path></svg>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (in_array($rowStatus, ['draft', 'scheduled', 'processing', 'paused', 'failed'], true)): ?>
                                            <form hx-post="router.php?view=mensajes&action=control_campaign" hx-target="#main-content" hx-swap="innerHTML">
                                                <input type="hidden" name="campaign_id" value="<?php echo $rowId; ?>">
                                                <input type="hidden" name="operation" value="cancel">
                                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Cancelar">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            </div>

            <div class="mt-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                <p class="label-mono text-[10px] text-secondary">Mostrando <?php echo (int) count($campaignRows); ?> campañas · Vista paginada</p>
                <div class="flex items-center gap-2">
                    <label class="label-mono text-[10px] text-secondary">Por página</label>
                    <select id="campaign-grid-per-page" data-core-select data-core-select-search="false" data-core-select-placeholder="Por página" class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                        <option value="10" <?php echo $perPage === 10 ? 'selected' : ''; ?>>10</option>
                        <option value="25" <?php echo $perPage === 25 ? 'selected' : ''; ?>>25</option>
                        <option value="50" <?php echo $perPage === 50 ? 'selected' : ''; ?>>50</option>
                        <option value="100" <?php echo $perPage === 100 ? 'selected' : ''; ?>>100</option>
                    </select>
                    <button type="button" id="campaign-grid-prev" class="border-secondary/20 <?php echo $page > 1 ? 'text-primary hover:text-tertiary' : 'text-secondary/40'; ?>" <?php echo $page > 1 ? '' : 'disabled'; ?>>Anterior</button>
                    <span class="label-mono text-[10px] text-secondary">Página <?php echo (int) $page; ?>/<?php echo (int) $pagesTotal; ?></span>
                    <button type="button" id="campaign-grid-next" class="border-secondary/20 <?php echo $page < $pagesTotal ? 'text-primary hover:text-tertiary' : 'text-secondary/40'; ?>" <?php echo $page < $pagesTotal ? '' : 'disabled'; ?>>Siguiente</button>
                </div>
            </div>
        </section>

    </div>
</div>

<div id="campaign-dashboard-delivery-modal" class="hidden fixed inset-0 z-[400]">
    <div class="absolute inset-0 bg-primary/45 backdrop-blur-xs" data-campaign-dashboard-delivery-backdrop="1"></div>
    <div class="relative flex min-h-full items-center justify-center p-4">
        <div class="w-full max-w-6xl overflow-hidden rounded-2xl border border-secondary/15 bg-surface shadow-2xl">
            <div class="flex items-center justify-between border-b border-secondary/10 px-5 py-4">
                <div>
                    <h3 class="font-display text-xl font-bold uppercase tracking-tight text-primary">Entrega</h3>
                    <p class="text-sm text-secondary">Trazas internas del CRM para campañas, entregas recientes e incidencias del canal activo.</p>
                </div>
                <button type="button" id="campaign-dashboard-delivery-close" class="<?php echo ui_button_classes('secondary', 'md', true); ?>">×</button>
            </div>
            <div class="max-h-[85vh] overflow-y-auto p-5 space-y-5">
                <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)]">
                    <aside class="space-y-4">
                        <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-5">
                            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Canal activo</p>
                            <div class="flex items-center justify-between gap-3">
                                <span class="<?php echo s($modeToneMap[$campaignModeUi] ?? $modeToneMap['disabled']); ?>">
                                    <?php echo s($modeLabelMap[$campaignModeUi] ?? 'Desactivado'); ?>
                                </span>
                                <button type="button" id="campaign-dashboard-delivery-config-open" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Editar canal</button>
                            </div>
                            <p class="mt-3 text-sm text-secondary">Consulta el estado, las entregas y las incidencias de tus campañas.</p>
                            <p class="mt-4 text-xs text-secondary">La trazabilidad se consolida desde los eventos del proveedor de campañas.</p>
                        </div>
                        <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                            <p class="label-mono text-[10px] text-secondary uppercase mb-3">Resumen rápido</p>
                            <dl class="space-y-3 text-sm">
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-secondary">Campañas enviando</dt>
                                    <dd class="font-semibold text-primary"><?php echo (int) $statusCountMap['processing']; ?></dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-secondary">Pausadas</dt>
                                    <dd class="font-semibold text-primary"><?php echo (int) $statusCountMap['paused']; ?></dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-secondary">Entregas fallidas</dt>
                                    <dd class="font-semibold text-primary"><?php echo (int) ($deliveryStatusMap['failed'] + $deliveryStatusMap['cancelled']); ?></dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-secondary">Pendientes</dt>
                                    <dd class="font-semibold text-primary"><?php echo (int) $deliveryStatusMap['pending']; ?></dd>
                                </div>
                            </dl>
                        </div>
                    </aside>
                    <div class="space-y-4 min-w-0">
                        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <?php
                            $campaignDeliveryKpiCards = [
                                ['id' => 'campaign_delivery_pending', 'label' => 'Pendientes', 'value' => (string) (int) $deliveryStatusMap['pending']],
                                ['id' => 'campaign_delivery_sent', 'label' => 'Enviadas', 'value' => (string) (int) $deliveryStatusMap['sent']],
                                ['id' => 'campaign_delivery_failed', 'label' => 'Con fallo', 'value' => (string) (int) $deliveryStatusMap['failed']],
                                ['id' => 'campaign_delivery_cancelled', 'label' => 'Canceladas', 'value' => (string) (int) $deliveryStatusMap['cancelled']],
                            ];
                            foreach ($campaignDeliveryKpiCards as $coreKpiCard):
                                $coreKpiCard['surface'] = true;
                                include __DIR__ . '/core_kpi_card.php';
                            endforeach;
                            unset($coreKpiCard, $campaignDeliveryKpiCards);
                            ?>
                        </div>

                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <section class="rounded-2xl border border-secondary/10 bg-surface p-4 min-w-0">
                                <div class="flex items-center justify-between gap-3 mb-3">
                                    <div>
                                        <p class="label-mono text-[10px] text-secondary uppercase mb-1">Incidencias recientes</p>
                                        <p class="text-sm text-secondary">Ultimos errores o rechazos registrados por entrega.</p>
                                    </div>
                                </div>
                                <div class="space-y-3">
                                    <?php if ($deliveryIssueRows === []): ?>
                                        <div class="rounded-xl border border-dashed border-secondary/15 bg-neutral/20 px-4 py-4 text-sm text-secondary">No hay incidencias recientes.</div>
                                    <?php else: ?>
                                        <?php foreach ($deliveryIssueRows as $issueRow): ?>
                                            <?php $issueProvider = strtolower(trim((string) ($issueRow['provider_key'] ?? ''))); ?>
                                            <article class="rounded-xl border border-secondary/10 bg-neutral/20 px-4 py-4">
                                                <div class="flex items-start justify-between gap-3">
                                                    <div class="min-w-0">
                                                        <p class="truncate text-sm font-semibold text-primary"><?php echo s((string) ($issueRow['subject'] ?? 'Campaña')); ?></p>
                                                        <p class="text-xs text-secondary">#<?php echo (int) ($issueRow['campaign_id'] ?? 0); ?> · <?php echo s((string) ($issueRow['recipient_email'] ?? '')); ?></p>
                                                        <p class="mt-1 text-xs text-secondary"><?php echo s($providerLabelMap[$issueProvider] ?? strtoupper($issueProvider)); ?><?php echo trim((string) ($issueRow['provider_message_id'] ?? '')) !== '' ? (' · ' . s((string) ($issueRow['provider_message_id'] ?? ''))) : ''; ?></p>
                                                    </div>
                                                    <span class="<?php echo s($statusToneMap['failed']); ?>">
                                                        <?php echo s($statusLabelMap[strtolower((string) ($issueRow['status'] ?? 'failed'))] ?? 'Con fallo'); ?>
                                                    </span>
                                                </div>
                                                <?php if (trim((string) ($issueRow['provider_trace_summary'] ?? '')) !== ''): ?>
                                                    <p class="mt-3 text-xs text-secondary"><?php echo s((string) ($issueRow['provider_trace_summary'] ?? '')); ?></p>
                                                <?php endif; ?>
                                                <p class="mt-3 text-sm text-secondary line-clamp-3"><?php echo s((string) ($issueRow['last_error'] ?? '')); ?></p>
                                                <p class="mt-2 text-xs text-secondary"><?php echo s((string) ($issueRow['updated_at'] ?? '')); ?></p>
                                            </article>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </section>

                            <section class="rounded-2xl border border-secondary/10 bg-surface p-4 min-w-0">
                                <div class="mb-3">
                                    <p class="label-mono text-[10px] text-secondary uppercase mb-1">Actividad reciente</p>
                                    <p class="text-sm text-secondary">Ultimas entregas registradas por el módulo.</p>
                                </div>
                                <div class="space-y-3">
                                    <?php if ($deliveryRecentRows === []): ?>
                                        <div class="rounded-xl border border-dashed border-secondary/15 bg-neutral/20 px-4 py-4 text-sm text-secondary">Todavía no hay entregas recientes.</div>
                                    <?php else: ?>
                                        <?php foreach ($deliveryRecentRows as $recentRow): ?>
                                            <?php $recentStatus = strtolower(trim((string) ($recentRow['status'] ?? 'pending'))); ?>
                                            <?php $recentProvider = strtolower(trim((string) ($recentRow['provider_key'] ?? ''))); ?>
                                            <article class="rounded-xl border border-secondary/10 bg-neutral/20 px-4 py-4">
                                                <div class="flex items-start justify-between gap-3">
                                                    <div class="min-w-0">
                                                        <p class="truncate text-sm font-semibold text-primary"><?php echo s((string) ($recentRow['subject'] ?? 'Campaña')); ?></p>
                                                        <p class="text-xs text-secondary">#<?php echo (int) ($recentRow['campaign_id'] ?? 0); ?> · <?php echo s((string) ($recentRow['recipient_email'] ?? '')); ?></p>
                                                        <p class="mt-1 text-xs text-secondary"><?php echo s($providerLabelMap[$recentProvider] ?? strtoupper($recentProvider)); ?><?php echo trim((string) ($recentRow['provider_message_id'] ?? '')) !== '' ? (' · ' . s((string) ($recentRow['provider_message_id'] ?? ''))) : ''; ?></p>
                                                    </div>
                                                    <span class="<?php echo s($recentStatus === 'sent' ? $statusToneMap['sent'] : $statusToneMap['scheduled']); ?>">
                                                        <?php echo $recentStatus === 'sent' ? 'Enviada' : 'Pendiente'; ?>
                                                    </span>
                                                </div>
                                                <?php if (trim((string) ($recentRow['provider_trace_summary'] ?? '')) !== ''): ?>
                                                    <p class="mt-3 text-xs text-secondary"><?php echo s((string) ($recentRow['provider_trace_summary'] ?? '')); ?></p>
                                                <?php endif; ?>
                                                <p class="mt-2 text-xs text-secondary"><?php echo s((string) (($recentRow['sent_at'] ?? '') !== '' ? $recentRow['sent_at'] : ($recentRow['updated_at'] ?? ''))); ?></p>
                                            </article>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </section>
                        </div>

                        <section class="rounded-2xl border border-secondary/10 bg-surface p-4 min-w-0">
                            <div class="mb-3">
                                <p class="label-mono text-[10px] text-secondary uppercase mb-1">Eventos webhook Brevo</p>
                                <p class="text-sm text-secondary">Eventos externos sincronizados desde Brevo para aperturas, clicks, entregas y rebotes.</p>
                            </div>
                            <div class="space-y-3">
                                <?php if ($deliveryWebhookRows === []): ?>
                                    <div class="rounded-xl border border-dashed border-secondary/15 bg-neutral/20 px-4 py-4 text-sm text-secondary">Todavía no han entrado eventos webhook externos.</div>
                                <?php else: ?>
                                    <?php foreach ($deliveryWebhookRows as $webhookRow): ?>
                                        <article class="rounded-xl border border-secondary/10 bg-neutral/20 px-4 py-4">
                                            <div class="flex items-start justify-between gap-3">
                                                <div class="min-w-0">
                                                    <p class="truncate text-sm font-semibold text-primary"><?php echo s((string) ($webhookRow['subject'] ?? 'Campaña')); ?></p>
                                                    <p class="text-xs text-secondary">#<?php echo (int) ($webhookRow['campaign_id'] ?? 0); ?> · <?php echo s((string) ($webhookRow['recipient_email'] ?? '')); ?></p>
                                                    <?php if (trim((string) ($webhookRow['provider_message_id'] ?? '')) !== ''): ?>
                                                        <p class="mt-1 text-xs text-secondary"><?php echo s((string) ($webhookRow['provider_message_id'] ?? '')); ?></p>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold <?php echo ui_badge_skin_classes('neutral'); ?>">
                                                    <?php echo s(strtolower(trim((string) ($webhookRow['event_key'] ?? 'evento')))); ?>
                                                </span>
                                            </div>
                                            <?php if (trim((string) ($webhookRow['summary'] ?? '')) !== ''): ?>
                                                <p class="mt-3 text-sm text-secondary"><?php echo s((string) ($webhookRow['summary'] ?? '')); ?></p>
                                            <?php endif; ?>
                                            <p class="mt-2 text-xs text-secondary"><?php echo s((string) ($webhookRow['event_at'] ?? '')); ?></p>
                                        </article>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </section>

                        <section class="rounded-2xl border border-secondary/10 bg-surface p-4 min-w-0">
                            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="label-mono text-[10px] text-secondary uppercase mb-1">Cumplimiento y bajas</p>
                                    <p class="text-sm text-secondary">Supresiones activas aplicadas de forma inviolable antes de cada envío.</p>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 min-w-[240px]">
                                    <div class="rounded-xl border border-secondary/10 bg-neutral/20 px-3 py-3">
                                        <p class="label-mono text-[9px] text-secondary uppercase">Activas</p>
                                        <p class="mt-2 text-xl font-semibold text-primary"><?php echo (int) ($deliverySuppressionSummary['total_active'] ?? 0); ?></p>
                                    </div>
                                    <div class="rounded-xl border border-secondary/10 bg-neutral/20 px-3 py-3">
                                        <p class="label-mono text-[9px] text-secondary uppercase">Bajas</p>
                                        <p class="mt-2 text-xl font-semibold text-primary"><?php echo (int) ($deliverySuppressionSummary['unsubscribed_count'] ?? 0); ?></p>
                                    </div>
                                    <div class="rounded-xl border border-secondary/10 bg-neutral/20 px-3 py-3">
                                        <p class="label-mono text-[9px] text-secondary uppercase">Spam / rebote</p>
                                        <p class="mt-2 text-xl font-semibold text-primary"><?php echo (int) (($deliverySuppressionSummary['spam_count'] ?? 0) + ($deliverySuppressionSummary['delivery_block_count'] ?? 0)); ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="space-y-3">
                                <?php if ($deliverySuppressionRows === []): ?>
                                    <div class="rounded-xl border border-dashed border-secondary/15 bg-neutral/20 px-4 py-4 text-sm text-secondary">Todavía no hay supresiones activas registradas.</div>
                                <?php else: ?>
                                    <?php foreach ($deliverySuppressionRows as $suppressionRow): ?>
                                        <article class="rounded-xl border border-secondary/10 bg-neutral/20 px-4 py-4">
                                            <div class="flex items-start justify-between gap-3">
                                                <div class="min-w-0">
                                                    <p class="truncate text-sm font-semibold text-primary"><?php echo s((string) ($suppressionRow['email'] ?? '')); ?></p>
                                                    <p class="text-xs text-secondary">
                                                        <?php echo s(strtolower(trim((string) ($suppressionRow['reason_key'] ?? 'manual')))); ?>
                                                        <?php if ((int) ($suppressionRow['source_campaign_id'] ?? 0) > 0): ?>
                                                            · campaña #<?php echo (int) ($suppressionRow['source_campaign_id'] ?? 0); ?>
                                                        <?php endif; ?>
                                                        <?php if (trim((string) ($suppressionRow['source_provider'] ?? '')) !== ''): ?>
                                                            · <?php echo s((string) ($suppressionRow['source_provider'] ?? '')); ?>
                                                        <?php endif; ?>
                                                    </p>
                                                </div>
                                                <span class="<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>">
                                                    Bloqueado
                                                </span>
                                            </div>
                                            <?php if (trim((string) ($suppressionRow['notes'] ?? '')) !== ''): ?>
                                                <p class="mt-3 text-sm text-secondary"><?php echo s((string) ($suppressionRow['notes'] ?? '')); ?></p>
                                            <?php endif; ?>
                                            <p class="mt-2 text-xs text-secondary"><?php echo s((string) ($suppressionRow['updated_at'] ?? '')); ?></p>
                                        </article>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </section>

                        <section class="rounded-2xl border border-secondary/10 bg-surface p-4 min-w-0">
                            <div class="mb-3">
                                <p class="label-mono text-[10px] text-secondary uppercase mb-1">Campañas recientes</p>
                                <p class="text-sm text-secondary">Ultimos lotes con su estado, proveedor y volumen interno de entrega.</p>
                            </div>
                            <div class="overflow-x-auto min-w-0">
                                <table class="w-full min-w-[760px] text-sm">
                                    <thead>
                                        <tr class="border-b border-secondary/10 text-left">
                                            <th class="px-3 py-3 label-mono text-secondary">Campaña</th>
                                            <th class="px-3 py-3 label-mono text-secondary">Estado</th>
                                            <th class="px-3 py-3 label-mono text-secondary">Proveedor</th>
                                            <th class="px-3 py-3 label-mono text-secondary">Volumen</th>
                                            <th class="px-3 py-3 label-mono text-secondary">Fecha</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-secondary/10">
                                        <?php if ($deliveryCampaignRows === []): ?>
                                            <tr>
                                                <td colspan="5" class="px-3 py-6 text-secondary">No hay campañas recientes.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($deliveryCampaignRows as $deliveryCampaignRow): ?>
                                                <?php
                                                $deliveryCampaignStatus = strtolower(trim((string) ($deliveryCampaignRow['status'] ?? 'draft')));
                                                $deliveryCampaignProvider = strtolower(trim((string) ($deliveryCampaignRow['delivery_provider'] ?? 'default')));
                                                $deliveryCampaignProviderLabel = 'Brevo';
                                                ?>
                                                <tr>
                                                    <td class="px-3 py-3 align-top">
                                                        <p class="font-semibold text-primary"><?php echo s((string) ($deliveryCampaignRow['subject'] ?? 'Sin asunto')); ?></p>
                                                        <p class="text-xs text-secondary">#<?php echo (int) ($deliveryCampaignRow['id'] ?? 0); ?></p>
                                                    </td>
                                                    <td class="px-3 py-3 align-top">
                                                        <span class="<?php echo s($statusToneMap[$deliveryCampaignStatus] ?? $statusToneMap['draft']); ?>">
                                                            <?php echo s($statusLabelMap[$deliveryCampaignStatus] ?? 'Borrador'); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-3 py-3 align-top text-secondary"><?php echo s($deliveryCampaignProviderLabel); ?></td>
                                                    <td class="px-3 py-3 align-top text-secondary">
                                                        <span class="font-semibold text-primary"><?php echo (int) ($deliveryCampaignRow['sent_deliveries'] ?? 0); ?></span>/<?php echo (int) ($deliveryCampaignRow['total_deliveries'] ?? 0); ?>
                                                        <span class="text-xs text-secondary"> · <?php echo (int) ($deliveryCampaignRow['pending_deliveries'] ?? 0); ?> pendientes · <?php echo (int) ($deliveryCampaignRow['failed_deliveries'] ?? 0); ?> fallos</span>
                                                    </td>
                                                    <td class="px-3 py-3 align-top text-secondary"><?php echo s((string) (($deliveryCampaignRow['scheduled_at'] ?? '') !== '' ? $deliveryCampaignRow['scheduled_at'] : ($deliveryCampaignRow['created_at'] ?? ''))); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="campaign-dashboard-config-modal" class="hidden fixed inset-0 z-[400]">
    <div class="absolute inset-0 bg-primary/45 backdrop-blur-xs" data-campaign-dashboard-backdrop="1"></div>
    <div class="relative flex min-h-full items-center justify-center p-4">
        <div class="w-full max-w-5xl overflow-hidden rounded-2xl border border-secondary/15 bg-surface shadow-2xl">
            <div class="flex items-center justify-between border-b border-secondary/10 px-5 py-4">
                <div>
                    <h3 class="font-display text-xl font-bold uppercase tracking-tight text-primary">Canal de campañas</h3>
                    <p class="text-sm text-secondary">Conecta la cuenta de campañas de tu empresa. El CRM controla el goteo y los resultados; tu proveedor realiza el envío.</p>
                </div>
                <button type="button" id="campaign-dashboard-config-close" class="<?php echo ui_button_classes('secondary', 'md', true); ?>">×</button>
            </div>

            <form hx-post="router.php?view=mensajes&action=save_delivery_provider" hx-target="#main-content" hx-swap="innerHTML" class="space-y-6 p-5">
                <div class="grid grid-cols-1 xl:grid-cols-[280px_minmax(0,1fr)] gap-6">
                    <aside class="space-y-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-2 uppercase">Estado del proveedor</label>
                            <select id="campaign-dashboard-mode-select" name="campaign_delivery_mode" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="custom_brevo" <?php echo $campaignModeUi === 'custom_brevo' ? 'selected' : ''; ?>>Conectar proveedor</option>
                        <option value="disabled" <?php echo $campaignModeUi === 'disabled' ? 'selected' : ''; ?>>Desactivar campañas</option>
                            </select>
                        </div>
                        <div class="rounded-2xl border border-secondary/10 bg-neutral/30 p-4">
                            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Canal activo</p>
                            <span class="<?php echo s($modeToneMap[$campaignModeUi] ?? $modeToneMap['disabled']); ?>">
                                <?php echo s($modeLabelMap[$campaignModeUi] ?? 'Desactivado'); ?>
                            </span>
                            <p class="text-xs text-secondary mt-3">La cuenta y el remitente pertenecen a tu empresa.</p>
                        </div>
                    </aside>

                    <div class="space-y-4">
                    <section data-channel-panel="custom_brevo" class="rounded-2xl border border-secondary/10 bg-neutral/40 p-5 space-y-3">
                        <div>
                            <p class="label-mono text-[10px] text-secondary uppercase mb-1">Conecta tu proveedor</p>
                            <p class="text-sm text-secondary">1. Verifica el email remitente en Brevo. 2. Crea una API key. 3. Pega los datos y guarda. La autenticación DNS mejora la entrega, pero puedes empezar con la verificación por email.</p>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-primary">
                            <input type="checkbox" name="campaign_brevo_enabled" value="1" class="<?php echo ui_field_classes('choice'); ?>" <?php echo ((bool) ($campaignBrevo['enabled'] ?? false)) ? 'checked' : ''; ?>>
                            Activar proveedor de campañas
                        </label>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1 uppercase">API key</label>
                            <input type="password" name="campaign_brevo_api_key" value="" placeholder="<?php echo (bool) ($campaignBrevo['api_key_masked'] ?? false) ? 'Guardada (dejar vacío para mantener)' : 'Pega tu API key'; ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1 uppercase">Nombre remitente</label>
                                <input type="text" name="campaign_brevo_sender_name" value="<?php echo s((string) ($campaignBrevo['sender_name'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1 uppercase">Email remitente</label>
                                <input type="email" name="campaign_brevo_sender_email" value="<?php echo s((string) ($campaignBrevo['sender_email'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                        </div>
                        <?php if (($campaignWebhookBrevo['url'] ?? '') !== '' && ($campaignWebhookBrevo['header_value'] ?? '') !== ''): ?>
                            <details class="rounded-xl border border-secondary/10 bg-surface px-4 py-3">
                                <summary class="cursor-pointer text-sm font-semibold text-primary">Configuración avanzada: eventos de entrega</summary>
                                <p class="mt-3 text-sm text-secondary">Opcional. Configura esta URL en Brevo para sincronizar entregas, aperturas, clics, rebotes y bajas en el CRM.</p>
                                <div class="mt-3 space-y-3">
                                    <div>
                                        <p class="text-xs text-secondary mb-1">URL</p>
                                        <input type="text" readonly value="<?php echo s((string) ($campaignWebhookBrevo['url'] ?? '')); ?>" class="text-xs <?php echo ui_field_classes('text'); ?>">
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <p class="text-xs text-secondary mb-1">Header</p>
                                            <input type="text" readonly value="<?php echo s((string) ($campaignWebhookBrevo['header_name'] ?? 'X-Crm-Webhook-Secret')); ?>" class="text-xs <?php echo ui_field_classes('text'); ?>">
                                        </div>
                                        <div>
                                            <p class="text-xs text-secondary mb-1">Secret</p>
                                            <input type="text" readonly value="<?php echo s((string) ($campaignWebhookBrevo['header_value'] ?? '')); ?>" class="text-xs <?php echo ui_field_classes('text'); ?>">
                                        </div>
                                    </div>
                                </div>
                            </details>
                        <?php endif; ?>
                    </section>
                    <section data-channel-panel="disabled" class="rounded-2xl border border-secondary/10 bg-neutral/40 p-5">
                        <p class="label-mono text-[10px] text-secondary uppercase mb-2">Campañas desactivadas</p>
                        <p class="text-sm text-secondary">No podrás programar ni enviar campañas hasta conectar un proveedor.</p>
                    </section>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-secondary/10 pt-4">
                    <button type="button" id="campaign-dashboard-config-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="campaign-dashboard-preview-modal" class="hidden fixed inset-0 z-[400]">
    <div class="absolute inset-0 bg-primary/50 backdrop-blur-md" data-campaign-preview-backdrop="1"></div>
    <div class="relative flex min-h-full items-center justify-center p-4 lg:p-6">
        <div class="w-full max-w-[920px] overflow-hidden rounded-[28px] border border-secondary/15 bg-surface shadow-2xl">
            <div class="border-b border-secondary/10 px-5 py-4 lg:px-7 lg:py-5">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="label-mono text-[10px] text-secondary uppercase mb-2">Vista previa de campaña</p>
                        <h3 id="campaign-dashboard-preview-title" class="truncate font-display text-2xl font-bold tracking-tight text-primary uppercase">Sin asunto</h3>
                        <p id="campaign-dashboard-preview-caption" class="mt-2 text-sm text-secondary">Render del correo listo para validar antes de enviar.</p>
                    </div>
                    <button type="button" id="campaign-dashboard-preview-close" class="<?php echo ui_button_classes('secondary', 'md', true); ?> shrink-0">×</button>
                </div>
                <div id="campaign-dashboard-preview-meta" class="mt-4 flex flex-wrap items-center gap-2"></div>
            </div>
            <div class="bg-neutral/40 p-3 sm:p-4">
                    <div class="mx-auto max-w-[820px]">
                        <div class="rounded-[24px] border border-secondary/10 bg-[#eef2f6] p-4 lg:p-6 shadow-inner">
                            <div class="mx-auto overflow-hidden rounded-[20px] border border-secondary/10 bg-white shadow-lg">
                                <iframe id="campaign-dashboard-preview-frame" class="block w-full bg-white" style="height:76vh; min-height:720px; border:0;"></iframe>
                            </div>
                        </div>
                    </div>
            </div>
        </div>
    </div>
</div>

<script>
(() => {
    const gridStateKey = 'campaigns_grid_columns_v1';
    const buildGridUrl = (overrides = {}) => {
        const params = new URLSearchParams();
        params.set('view', 'mensajes');
        params.set('modo', 'lista');
        params.set('q', overrides.q ?? <?php echo json_encode($query, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
        params.set('estado', overrides.estado ?? <?php echo json_encode($statusFilter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
        params.set('sort', overrides.sort ?? <?php echo json_encode($sort, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
        params.set('per_page', String(overrides.per_page ?? <?php echo (int) $perPage; ?>));
        params.set('page', String(overrides.page ?? <?php echo (int) $page; ?>));
        return `router.php?${params.toString()}`;
    };

    const applyGridNavigation = (overrides = {}) => {
        if (!(window.htmx && typeof window.htmx.ajax === 'function')) {
            window.location.href = buildGridUrl(overrides);
            return;
        }
        window.htmx.ajax('GET', buildGridUrl(overrides), {
            target: '#main-content',
            swap: 'innerHTML',
        });
    };

    document.getElementById('campaign-grid-sort')?.addEventListener('change', (event) => {
        const target = event.currentTarget;
        if (!(target instanceof HTMLSelectElement)) return;
        applyGridNavigation({ sort: target.value, page: 1 });
    });
    document.getElementById('campaign-grid-per-page')?.addEventListener('change', (event) => {
        const target = event.currentTarget;
        if (!(target instanceof HTMLSelectElement)) return;
        applyGridNavigation({ per_page: target.value, page: 1 });
    });
    document.getElementById('campaign-grid-prev')?.addEventListener('click', () => {
        if (<?php echo (int) $page; ?> <= 1) return;
        applyGridNavigation({ page: <?php echo max(1, $page - 1); ?> });
    });
    document.getElementById('campaign-grid-next')?.addEventListener('click', () => {
        if (<?php echo (int) $page; ?> >= <?php echo (int) $pagesTotal; ?>) return;
        applyGridNavigation({ page: <?php echo min($pagesTotal, $page + 1); ?> });
    });

    const filtersButton = document.getElementById('campaign-grid-filter');
    const filtersPanel = document.getElementById('campaign-filters');
    filtersButton?.addEventListener('click', () => {
        const isHidden = filtersPanel?.classList.toggle('hidden');
        if (filtersButton instanceof HTMLButtonElement) {
            filtersButton.setAttribute('aria-expanded', String(!isHidden));
        }
    });
    document.getElementById('campaign-grid-filter-apply')?.addEventListener('click', () => {
        const qInput = document.getElementById('campaign-grid-filter-query');
        const statusInput = document.getElementById('campaign-grid-filter-status');
        applyGridNavigation({
            q: qInput instanceof HTMLInputElement ? qInput.value.trim() : '',
            estado: statusInput instanceof HTMLSelectElement ? statusInput.value : '',
            page: 1,
        });
    });

    const columnsButton = document.getElementById('campaign-grid-columns');
    const columnsPanel = document.getElementById('campaign-columns-panel');
    columnsButton?.addEventListener('click', () => {
        columnsPanel?.classList.toggle('hidden');
    });

    const defaultColumns = <?php echo json_encode($campaignGridColumnsDefault, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const savedColumns = (() => {
        try {
            const raw = localStorage.getItem(gridStateKey);
            if (!raw) return defaultColumns;
            const parsed = JSON.parse(raw);
            return typeof parsed === 'object' && parsed ? { ...defaultColumns, ...parsed } : defaultColumns;
        } catch (_error) {
            return defaultColumns;
        }
    })();
    const syncColumns = () => {
        Object.entries(savedColumns).forEach(([key, visible]) => {
            document.querySelectorAll(`[data-grid-col="${key}"]`).forEach((node) => {
                node.classList.toggle('hidden', !visible);
            });
            const checkbox = document.querySelector(`[data-campaign-col-toggle="${key}"]`);
            if (checkbox instanceof HTMLInputElement) {
                checkbox.checked = !!visible;
            }
        });
        try {
            localStorage.setItem(gridStateKey, JSON.stringify(savedColumns));
        } catch (_error) {
        }
    };
    document.querySelectorAll('[data-campaign-col-toggle]').forEach((node) => {
        node.addEventListener('change', (event) => {
            const target = event.currentTarget;
            if (!(target instanceof HTMLInputElement)) return;
            const key = target.getAttribute('data-campaign-col-toggle') || '';
            if (!(key in savedColumns)) return;
            savedColumns[key] = target.checked;
            syncColumns();
        });
    });
    syncColumns();

    const previewPayload = <?php echo json_encode($campaignPreviewMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const previewStatusLabels = <?php echo json_encode($statusLabelMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const previewModal = document.getElementById('campaign-dashboard-preview-modal');
    const previewFrame = document.getElementById('campaign-dashboard-preview-frame');
    const previewTitle = document.getElementById('campaign-dashboard-preview-title');
    const previewCaption = document.getElementById('campaign-dashboard-preview-caption');
    const previewMeta = document.getElementById('campaign-dashboard-preview-meta');
    const previewModalHome = previewModal?.parentNode ? document.createComment('campaign-preview-modal-home') : null;
    if (previewModal && previewModalHome) {
        previewModal.parentNode?.insertBefore(previewModalHome, previewModal);
    }

    const mountPreviewModal = () => {
        if (previewModal && previewModal.parentElement !== document.body) {
            document.body.appendChild(previewModal);
        }
    };
    const restorePreviewModal = () => {
        if (previewModal && previewModalHome?.parentNode) {
            previewModalHome.parentNode.insertBefore(previewModal, previewModalHome.nextSibling);
        }
    };

    const renderPreviewFrame = (subject, html) => {
        if (!(previewFrame instanceof HTMLIFrameElement)) {
            return;
        }
        const doc = previewFrame.contentDocument || previewFrame.contentWindow?.document;
        if (!doc) {
            return;
        }
        const payload = html.trim() !== ''
            ? html
            : '<div style="padding:40px;font-family:Arial,sans-serif;color:#475569;"><h2 style="margin:0 0 12px;font-size:20px;color:#0f172a;">Sin contenido HTML</h2><p style="margin:0;font-size:14px;line-height:1.7;">Esta campaña todavía no tiene una instantánea visual guardada.</p></div>';
        doc.open();
        doc.write(
            '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
            '<style>body{margin:0;padding:28px;background:#eef2f6;font-family:Arial,sans-serif;} .crm-preview-shell{max-width:760px;margin:0 auto;} .crm-preview-card{background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 18px 45px rgba(15,23,42,.12);} </style>' +
            '</head><body><div class="crm-preview-shell"><div class="crm-preview-card">' + payload + '</div></div></body></html>'
        );
        doc.close();
        if (previewTitle) {
            previewTitle.textContent = subject !== '' ? `Vista previa: ${subject}` : 'Vista previa de campaña';
        }
    };

    const openPreview = (campaignId) => {
        const preview = previewPayload[String(campaignId)] || null;
        if (!preview || !previewModal) {
            return;
        }
        renderPreviewFrame(String(preview.subject || ''), String(preview.html || ''));
        if (previewCaption) {
            previewCaption.textContent = String(preview.html || '').trim() !== ''
                ? 'Render del correo listo para validar antes de enviar.'
                : 'La campaña no tiene HTML persistido todavía. Solo se muestra una vista base.';
        }
        if (previewMeta) {
            previewMeta.innerHTML = '';
            [preview.provider_label || 'Default', previewStatusLabels[String(preview.status || 'draft')] || 'Borrador'].forEach((item) => {
                const chip = document.createElement('span');
                chip.className = 'inline-flex items-center rounded-full border border-secondary/10 bg-neutral px-3 py-1 text-xs font-semibold text-primary';
                chip.textContent = String(item);
                previewMeta.appendChild(chip);
            });
        }
        mountPreviewModal();
        previewModal.classList.remove('hidden');
    };

    const closePreview = () => {
        previewModal?.classList.add('hidden');
        restorePreviewModal();
    };
    document.querySelectorAll('[data-campaign-preview-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const rawId = button.getAttribute('data-campaign-preview-open') || '0';
            openPreview(parseInt(rawId, 10) || 0);
        });
    });
    document.getElementById('campaign-dashboard-preview-close')?.addEventListener('click', closePreview);

    const deliveryModal = document.getElementById('campaign-dashboard-delivery-modal');
    const openDelivery = () => deliveryModal?.classList.remove('hidden');
    const closeDelivery = () => deliveryModal?.classList.add('hidden');
    document.getElementById('campaign-dashboard-delivery-open')?.addEventListener('click', openDelivery);
    document.getElementById('campaign-dashboard-delivery-close')?.addEventListener('click', closeDelivery);

    const modal = document.getElementById('campaign-dashboard-config-modal');
    if (!modal) return;
    const open = () => modal.classList.remove('hidden');
    const close = () => modal.classList.add('hidden');
    document.getElementById('campaign-dashboard-config-open-inline')?.addEventListener('click', open);
    document.getElementById('campaign-dashboard-delivery-config-open')?.addEventListener('click', () => {
        closeDelivery();
        open();
    });
    document.getElementById('campaign-dashboard-config-close')?.addEventListener('click', close);
    document.getElementById('campaign-dashboard-config-cancel')?.addEventListener('click', close);

    const modeSelect = document.getElementById('campaign-dashboard-mode-select');
    const channelPanels = Array.from(modal.querySelectorAll('[data-channel-panel]'));
    const syncChannelPanels = () => {
        const mode = modeSelect instanceof HTMLSelectElement ? modeSelect.value : '';
        channelPanels.forEach((panel) => {
            const visible = panel.getAttribute('data-channel-panel') === mode;
            panel.classList.toggle('hidden', !visible);
        });
    };
    modeSelect?.addEventListener('change', syncChannelPanels);
    syncChannelPanels();
})();
</script>
