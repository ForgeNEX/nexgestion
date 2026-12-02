<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/mensajes.php - Campañas Email

require_once __DIR__ . '/../actions/mensajes/_dispatch_utils.php';
require_once __DIR__ . '/../src/Mail/campaign_mailer.php';

$filters = require __DIR__ . '/../actions/mensajes/get_filters.php';
$message_ok = null;
$message_error = '';
$campaign_id = 0;
$audience_estimate = null;
$campaign_status = '';
$attachments_count = 0;
$message_result_type = '';
$template_id = 0;
if (isset($message_action_result) && is_array($message_action_result)) {
    $message_ok = (bool) ($message_action_result['ok'] ?? false);
    $message_error = trim((string) ($message_action_result['error'] ?? ''));
    if ($message_ok === false && $message_error === '') {
        $message_error = 'No se pudo completar la operación.';
    }
    $campaign_id = (int) ($message_action_result['campaign_id'] ?? 0);
    $audience_estimate = isset($message_action_result['audience_estimate']) ? (int) $message_action_result['audience_estimate'] : null;
    $campaign_status = (string) ($message_action_result['status'] ?? '');
    $attachments_count = (int) ($message_action_result['attachments_count'] ?? 0);
    $message_result_type = (string) ($message_action_result['result_type'] ?? '');
    $template_id = (int) ($message_action_result['template_id'] ?? 0);
}

$posted_subject = trim((string) ($_POST['subject'] ?? ($_GET['subject'] ?? '')));
$posted_content = trim((string) ($_POST['content'] ?? ($_GET['content'] ?? '')));
$posted_template_id = (int) ($_POST['template_id'] ?? ($_GET['template_id'] ?? $template_id));
$posted_filter_province = trim((string) ($_GET['filter_province'] ?? ($_POST['filter_province'] ?? '')));
$posted_filter_city = trim((string) ($_GET['filter_city'] ?? ($_POST['filter_city'] ?? '')));
$posted_scheduled_at = trim((string) ($_POST['scheduled_at'] ?? ''));
$posted_schedule_mode = strtolower(trim((string) ($_POST['schedule_mode'] ?? '')));
if ($posted_schedule_mode === '') {
    $posted_schedule_mode = $posted_scheduled_at !== '' ? 'schedule' : 'now';
}
if (!in_array($posted_schedule_mode, ['now', 'schedule'], true)) {
    $posted_schedule_mode = 'now';
}
$posted_template = strtolower(trim((string) ($_POST['template_key'] ?? ($_GET['template_key'] ?? 'standard'))));
if (!in_array($posted_template, ['standard', 'offer', 'newsletter'], true)) {
    $posted_template = 'standard';
}
$posted_delivery_provider = strtolower(trim((string) ($_POST['delivery_provider'] ?? ($_GET['delivery_provider'] ?? 'default'))));
if (!in_array($posted_delivery_provider, ['default', 'brevo'], true)) {
    $posted_delivery_provider = 'default';
}
$posted_drip_rate = (int) ($_POST['drip_rate'] ?? 5);
if ($posted_drip_rate < 1 || $posted_drip_rate > 60) {
    $posted_drip_rate = 5;
}
$posted_tags = $_POST['tags'] ?? [];
if (!is_array($posted_tags)) {
    $posted_tags = [];
}
if (isset($_GET['tags'])) {
    $getTags = $_GET['tags'];
    if (!is_array($getTags)) {
        $getTags = [$getTags];
    }
    $posted_tags = $getTags;
}
if (!is_array($posted_tags)) {
    $posted_tags = [];
}
$posted_tags = array_map(static fn($v): string => strtolower(trim((string) $v)), $posted_tags);

$liveAudienceEstimate = (int) ($filters['audience_total'] ?? 0);
try {
    $liveAudienceEstimate = count(mensajes_build_recipients($pdo, [
        'province' => $posted_filter_province,
        'city' => $posted_filter_city,
        'tags' => $posted_tags,
        'template' => $posted_template,
        'delivery_provider' => $posted_delivery_provider,
    ]));
} catch (Throwable $e) {
    $liveAudienceEstimate = (int) ($filters['audience_total'] ?? 0);
}

$campaignViewMode = strtolower(trim((string) ($_GET['modo'] ?? ($_POST['modo'] ?? 'lista'))));
if (!in_array($campaignViewMode, ['lista', 'crear'], true)) {
    $campaignViewMode = 'lista';
}
if ($campaignViewMode !== 'crear') {
    require __DIR__ . '/partials/campaigns_email_dashboard.php';
    return;
}

$campaignDeliverySettings = campaign_mailer_load_settings($pdo);
$campaignDeliveryMode = (string) ($campaignDeliverySettings['mode'] ?? 'disabled');
$customBrevoSettings = is_array($campaignDeliverySettings['custom_brevo'] ?? null) ? $campaignDeliverySettings['custom_brevo'] : [];
$campaignWebhookBrevo = is_array($campaignDeliverySettings['webhooks']['brevo'] ?? null) ? $campaignDeliverySettings['webhooks']['brevo'] : [];
$deliveryDefault = (string) ($campaignDeliverySettings['resolved_provider'] ?? 'brevo');
if ($deliveryDefault !== 'brevo') {
    $deliveryDefault = 'brevo';
}
$brevoEnabled = (bool) ($customBrevoSettings['enabled'] ?? false);
$brevoApiKeyMasked = (bool) ($customBrevoSettings['api_key_masked'] ?? false);
$brevoSenderName = trim((string) ($customBrevoSettings['sender_name'] ?? ''));
$brevoSenderEmail = trim((string) ($customBrevoSettings['sender_email'] ?? ''));
$brevoConfigured = (bool) ($customBrevoSettings['available'] ?? false);
if ($posted_delivery_provider === 'default') {
    $posted_delivery_provider = $deliveryDefault;
}

$campaignTemplates = [];
$recentCampaigns = [];
$previewCampaign = null;
$previewCampaignId = (int) ($_GET['preview_campaign_id'] ?? 0);
$reuseCampaignId = (int) ($_GET['reuse_campaign_id'] ?? 0);
$useTemplateId = (int) ($_GET['use_template_id'] ?? 0);
try {
    $stmtTpl = $pdo->query("
        SELECT id, name, kind, subject, content, created_at, updated_at
        FROM email_campaign_templates
        ORDER BY updated_at DESC, id DESC
        LIMIT 100
    ");
    if ($stmtTpl) {
        $campaignTemplates = $stmtTpl->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    $campaignTemplates = [];
}
try {
    $stmtRecent = $pdo->query("
        SELECT id, subject, status, created_at, scheduled_at, template_snapshot_subject, template_snapshot_content, delivery_provider
        FROM email_campaigns
        ORDER BY id DESC
        LIMIT 20
    ");
    if ($stmtRecent) {
        $recentCampaigns = $stmtRecent->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    $recentCampaigns = [];
}

if ($useTemplateId > 0) {
    foreach ($campaignTemplates as $tpl) {
        if ((int) ($tpl['id'] ?? 0) !== $useTemplateId) {
            continue;
        }
        if ($posted_subject === '') {
            $posted_subject = trim((string) ($tpl['subject'] ?? ''));
        }
        if ($posted_content === '') {
            $posted_content = trim((string) ($tpl['content'] ?? ''));
        }
        $posted_template_id = $useTemplateId;
        break;
    }
}
if ($reuseCampaignId > 0) {
    foreach ($recentCampaigns as $campaignRow) {
        if ((int) ($campaignRow['id'] ?? 0) !== $reuseCampaignId) {
            continue;
        }
        $snapshotSubject = trim((string) ($campaignRow['template_snapshot_subject'] ?? ''));
        $snapshotContent = trim((string) ($campaignRow['template_snapshot_content'] ?? ''));
        if ($posted_subject === '') {
            $posted_subject = $snapshotSubject !== '' ? $snapshotSubject : trim((string) ($campaignRow['subject'] ?? ''));
        }
        if ($posted_content === '') {
            $posted_content = $snapshotContent;
        }
        $providerValue = strtolower(trim((string) ($campaignRow['delivery_provider'] ?? 'default')));
        if (in_array($providerValue, ['brevo', 'default'], true)) {
            $posted_delivery_provider = $providerValue === 'default' ? $posted_delivery_provider : $providerValue;
        }
        break;
    }
}
if ($previewCampaignId > 0) {
    foreach ($recentCampaigns as $campaignRow) {
        if ((int) ($campaignRow['id'] ?? 0) !== $previewCampaignId) {
            continue;
        }
        $previewCampaign = $campaignRow;
        break;
    }
}

$previewSnapshotSubject = '';
$previewSnapshotHtml = '';
if (is_array($previewCampaign)) {
    $previewSnapshotSubject = trim((string) ($previewCampaign['template_snapshot_subject'] ?? ''));
    if ($previewSnapshotSubject === '') {
        $previewSnapshotSubject = trim((string) ($previewCampaign['subject'] ?? 'Sin asunto'));
    }
    $previewSnapshotHtml = trim((string) ($previewCampaign['template_snapshot_content'] ?? ''));
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500">
<?php if ($message_ok === true): ?>
        <div class="mb-6 bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">
                <?php if ($message_result_type === 'delivery_provider_saved'): ?>
                    Proveedor de campañas guardado correctamente.
                <?php elseif ($message_result_type === 'template_saved'): ?>
                    Plantilla guardada correctamente.
                <?php elseif ($message_result_type === 'template_deleted'): ?>
                    Plantilla eliminada correctamente.
                <?php elseif ($message_result_type === 'campaign_dispatched'): ?>
                    Campaña despachada<?php echo $campaign_id > 0 ? (' (#' . $campaign_id . ')') : ''; ?>.
                    <?php if ($audience_estimate !== null): ?>En cola: <?php echo $audience_estimate; ?> envíos.<?php endif; ?>
                    <?php if ($campaign_status !== ''): ?>Estado: <?php echo s($campaign_status); ?>.<?php endif; ?>
                <?php elseif ($message_result_type === 'campaign_paused'): ?>
                    Campaña pausada<?php echo $campaign_id > 0 ? (' (#' . $campaign_id . ')') : ''; ?>.
                <?php elseif ($message_result_type === 'campaign_resumed'): ?>
                    Campaña reanudada<?php echo $campaign_id > 0 ? (' (#' . $campaign_id . ')') : ''; ?>.
                    <?php if ($campaign_status !== ''): ?>Estado: <?php echo s($campaign_status); ?>.<?php endif; ?>
                <?php elseif ($message_result_type === 'campaign_cancelled'): ?>
                    Campaña cancelada<?php echo $campaign_id > 0 ? (' (#' . $campaign_id . ')') : ''; ?>.
                <?php else: ?>
                    Campaña email guardada<?php echo $campaign_id > 0 ? (' (#' . $campaign_id . ')') : ''; ?>.
                    <?php if ($audience_estimate !== null): ?>Audiencia estimada: <?php echo $audience_estimate; ?> contactos.<?php endif; ?>
                    <?php if ($campaign_status !== ''): ?>Estado: <?php echo s($campaign_status); ?>.<?php endif; ?>
                    <?php if ($attachments_count > 0): ?>Adjuntos: <?php echo $attachments_count; ?>.<?php endif; ?>
                <?php endif; ?>
            </p>
        </div>
    <?php elseif ($message_error !== ''): ?>
        <div class="mb-6 bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s($message_error); ?></p>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-8">
        <div>
            <a href="router.php?view=mensajes" hx-get="router.php?view=mensajes" hx-target="#main-content" hx-swap="innerHTML" class="inline-flex items-center gap-2 text-sm text-secondary hover:text-primary mb-3">
                <span aria-hidden="true">←</span>
                Volver al listado
            </a>
            <p class="label-mono text-secondary mb-1">Protocolo de comunicación</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Campañas Email</h2>
        </div>
    </div>

    <div class="bg-surface p-4 rounded-lg border border-secondary/10 shadow-xs mb-8 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="label-mono text-[10px] text-secondary uppercase">Método default:</span>
            <span class="<?php echo ui_badge_classes('slate', 'soft', 'sm'); ?>"><?php echo strtoupper($deliveryDefault); ?></span>
            <span class="<?php echo ui_badge_classes($brevoConfigured ? 'emerald' : 'amber', 'soft', 'sm'); ?>">Brevo <?php echo $brevoConfigured ? 'configurado' : 'pendiente'; ?></span>
        </div>
        <button
            type="button"
            id="campaign-configure-delivery-open"
            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
        >
            Configurar envío
        </button>
    </div>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-4 mb-6">
        <article class="bg-surface border border-secondary/10 rounded-2xl p-5 xl:col-span-2">
            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Workspace de campaña</p>
            <h3 class="font-display text-xl font-bold tracking-tight text-primary">Redacción guiada</h3>
            <p class="text-sm text-secondary mt-2">Flujo fijo para redactar, segmentar, programar y lanzar campañas sin widgets reordenables.</p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-2xl p-5">
            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Audiencia actual</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $audience_estimate !== null ? $audience_estimate : $liveAudienceEstimate; ?></p>
            <p class="text-xs text-secondary mt-2">Contactos con email valido segun filtros.</p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-2xl p-5">
            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Vista previa</p>
            <?php if (is_array($previewCampaign)): ?>
                <p class="text-sm font-semibold text-primary truncate"><?php echo s($previewSnapshotSubject); ?></p>
                <p class="text-xs text-secondary mt-2">Snapshot cargado desde la campaña #<?php echo (int) ($previewCampaign['id'] ?? 0); ?>.</p>
            <?php else: ?>
                <p class="text-sm font-semibold text-primary">Editor en vivo</p>
                <p class="text-xs text-secondary mt-2">La preview se abre en modal para no competir con la redacción.</p>
            <?php endif; ?>
        </article>
    </div>

    <form id="campaigns-form" x-data="{ showFilters: false }" hx-post="router.php?view=mensajes&action=save_campaign" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" enctype="multipart/form-data" class="space-y-6">
        <input type="hidden" name="dispatch_now" id="dispatch-now-input" value="0">
        <input type="hidden" name="modo" value="crear">
        <input type="hidden" name="template_id" value="<?php echo $posted_template_id > 0 ? $posted_template_id : 0; ?>">
        <input type="hidden" name="delivery_provider" value="<?php echo s($posted_delivery_provider); ?>">

        <div id="campaign-layout" class="grid grid-cols-1 xl:grid-cols-[1.35fr_.9fr] gap-6">
            <div class="space-y-6">
                <article class="bg-surface p-5 rounded-2xl border border-secondary/10 shadow-xs">
                    <div class="flex items-center justify-between gap-2">
                        <p class="label-mono text-[10px] text-tertiary uppercase font-bold">Segmentación</p>
                        <button type="button" @click="showFilters=!showFilters" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                            <span x-show="!showFilters">Mostrar filtros</span>
                            <span x-show="showFilters">Ocultar filtros</span>
                        </button>
                    </div>
                    <div id="campaign-filters" x-show="showFilters" x-cloak class="mt-4 space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="label-mono text-[9px] text-secondary block mb-1">Provincia</label>
                                <select name="filter_province" data-core-select data-core-select-placeholder="Provincia" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="">TODAS LAS PROVINCIAS</option>
                                    <?php foreach ($filters['provinces'] as $province): ?>
                                        <option value="<?php echo s($province); ?>" <?php echo $posted_filter_province === $province ? 'selected' : ''; ?>><?php echo s($province); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="label-mono text-[9px] text-secondary block mb-1">Localidad</label>
                                <select name="filter_city" data-core-select data-core-select-placeholder="Ciudad" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="">TODAS LAS LOCALIDADES</option>
                                    <?php foreach ($filters['cities'] as $city): ?>
                                        <option value="<?php echo s($city); ?>" <?php echo $posted_filter_city === $city ? 'selected' : ''; ?>><?php echo s($city); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">Etiquetas / Segmento</label>
                            <div class="flex flex-wrap gap-2">
                                <label class="flex items-center gap-2 bg-neutral px-2 py-1 rounded-xs border border-secondary/10 cursor-pointer hover:border-tertiary transition-all">
                                    <input type="checkbox" name="tags[]" value="tienda" class="<?php echo ui_field_classes('choice'); ?>" <?php echo in_array('tienda', $posted_tags, true) ? 'checked' : ''; ?>>
                                    <span class="label-mono text-[8px] uppercase">Tienda Online</span>
                                </label>
                                <label class="flex items-center gap-2 bg-neutral px-2 py-1 rounded-xs border border-secondary/10 cursor-pointer hover:border-tertiary transition-all">
                                    <input type="checkbox" name="tags[]" value="particulares" class="<?php echo ui_field_classes('choice'); ?>" <?php echo in_array('particulares', $posted_tags, true) ? 'checked' : ''; ?>>
                                    <span class="label-mono text-[8px] uppercase">Particulares</span>
                                </label>
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-2">
                            <button
                                type="button"
                                @click="showFilters=false"
                                hx-get="router.php?view=mensajes&modo=crear"
                                hx-target="#main-content"
                                hx-include="#campaign-filters"
                                class="<?php echo ui_button_classes('primary', 'sm'); ?>"
                            >
                                Aplicar y ocultar
                            </button>
                        </div>
                    </div>
                </article>

                <article x-data="{ editorTab: 'compose' }" class="bg-surface p-6 rounded-2xl border border-secondary/10 shadow-xs space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <p class="label-mono text-[10px] text-tertiary uppercase font-bold">Editor de mensaje</p>
                    <div class="ui-selectable-track inline-flex items-center gap-1 rounded-md border border-secondary/20 p-1">
                        <button type="button" @click="editorTab='compose'" :aria-pressed="editorTab==='compose'" class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[9px] uppercase transition-colors">Redacción</button>
                        <button type="button" @click="editorTab='templates'" :aria-pressed="editorTab==='templates'" class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[9px] uppercase transition-colors">Plantillas</button>
                    </div>
                </div>
                <input type="hidden" id="template-key-input" name="template_key" value="<?php echo s($posted_template); ?>">

                <div x-show="editorTab==='templates'" class="space-y-3">
                    <div id="campaign-template-tools" class="space-y-3">
                        <div class="flex items-center gap-2">
                        <select id="use-template-select" name="use_template_id" data-core-select data-core-select-placeholder="Usar plantilla" class="flex-1 <?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                            <option value="0">Seleccionar plantilla...</option>
                            <?php foreach ($campaignTemplates as $tpl): ?>
                                <?php $tid = (int) ($tpl['id'] ?? 0); ?>
                                <option value="<?php echo $tid; ?>"><?php echo s((string) ($tpl['name'] ?? ('Plantilla #' . $tid))); ?> · <?php echo s(strtoupper((string) ($tpl['kind'] ?? 'html'))); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button
                            type="button"
                            hx-get="router.php?view=mensajes&modo=crear"
                            hx-target="#main-content"
                            hx-include="#use-template-select"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                        >Usar</button>
                        </div>
                    <div class="space-y-2">
                        <input type="hidden" name="template_id" value="<?php echo $posted_template_id > 0 ? $posted_template_id : 0; ?>">
                        <input type="hidden" name="subject" value="<?php echo s($posted_subject); ?>">
                        <input type="hidden" name="content" value="<?php echo s($posted_content); ?>">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <input type="text" name="template_name" placeholder="Nombre plantilla" class="md:col-span-2 <?php echo ui_field_classes('text'); ?>">
                            <select name="template_kind" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo de plantilla" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="html">HTML</option>
                                <option value="text">Texto</option>
                            </select>
                        </div>
                        <button
                            type="button"
                            hx-post="router.php?view=mensajes&action=save_template"
                            hx-target="#main-content"
                            hx-include="#campaign-template-tools"
                            class="<?php echo ui_button_classes('primary', 'sm'); ?>"
                        >Guardar como plantilla</button>
                    </div>
                    <?php if (!empty($campaignTemplates)): ?>
                        <div class="pt-2 border-t border-secondary/10 space-y-1 max-h-40 overflow-y-auto pr-1">
                            <?php foreach ($campaignTemplates as $tpl): ?>
                                <?php $tid = (int) ($tpl['id'] ?? 0); ?>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="label-mono text-[9px] text-primary truncate"><?php echo s((string) ($tpl['name'] ?? ('Plantilla #' . $tid))); ?></span>
                                    <button
                                        type="button"
                                        hx-post="router.php?view=mensajes&action=delete_template"
                                        hx-target="#main-content"
                                        hx-vals='{"template_id":"<?php echo $tid; ?>"}'
                                        hx-confirm="¿Eliminar plantilla?"
                                        class="<?php echo ui_button_classes('danger', 'sm'); ?>"
                                    >Borrar</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    </div>
                </div>

                <div x-show="editorTab==='compose'">
                <div>
                    <div class="flex crm-mobile-row items-center justify-between gap-2 mb-1">
                        <label class="label-mono text-[9px] text-secondary block">Asunto del Correo</label>
                    </div>
                    <input id="campaign-subject-input" type="text" name="subject" value="<?php echo s($posted_subject); ?>" placeholder="Escriba el asunto..." class="<?php echo ui_field_classes('text'); ?>">
                </div>

                <div>
                    <div class="flex crm-mobile-row items-center justify-between gap-2 mb-1">
                        <label class="label-mono text-[9px] text-secondary block">Cuerpo del Mensaje (HTML)</label>
                        <div class="flex crm-mobile-row items-center gap-2">
                            <button type="button" id="campaign-preview-open" class="<?php echo ui_button_classes('secondary', 'sm'); ?> crm-mobile-fill">Vista previa</button>
                        </div>
                    </div>
                    <textarea id="campaign-content-input" name="content" rows="10" class="text-[10px] <?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?>" placeholder="<html>...</html>"><?php echo s($posted_content); ?></textarea>
                </div>

                <!-- Attachments -->
                <div class="pt-2 space-y-2">
                    <label class="label-mono text-[9px] text-secondary block mb-1">Adjuntos (máximo 5 archivos, 10 MB cada uno)</label>
                    <input id="campaign-attachments" type="file" name="attachments[]" multiple accept=".pdf,.png,.jpg,.jpeg,.gif,.webp,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx" data-core-filepond data-core-filepond-accepted=".pdf,.png,.jpg,.jpeg,.gif,.webp,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx" class="<?php echo ui_field_classes('file'); ?>">
                    <p id="campaign-attachments-list" class="label-mono text-[8px] text-secondary">Sin archivos seleccionados.</p>
                </div>
                </div>
                </article>

                <article class="bg-surface p-5 rounded-2xl border border-secondary/10 shadow-xs">
                    <p class="label-mono text-[10px] text-tertiary mb-3 uppercase font-bold">Recursos</p>
                    <button type="button" id="campaign-history-open" class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full">
                        Historial y reutilización
                    </button>
                    <div class="mt-4 bg-neutral/50 p-4 rounded-lg border border-secondary/10">
                    <p class="label-mono text-[9px] text-secondary mb-3 uppercase">Estado de cola</p>
                    <div class="flex items-center justify-between mb-2">
                        <span class="label-mono text-[8px] text-primary">Campañas pendientes</span>
                        <span class="label-mono text-[8px] font-bold"><?php echo (int) ($filters['queue_pending'] ?? 0); ?></span>
                    </div>
                    <div class="flex items-center justify-between mt-2">
                        <span class="label-mono text-[8px] text-primary">Campañas totales</span>
                        <span class="label-mono text-[8px] font-bold"><?php echo (int) ($filters['campaigns_total'] ?? 0); ?></span>
                    </div>
                    <div class="w-full bg-secondary/10 h-[2px]"></div>
                    <?php if ($campaign_id > 0): ?>
                        <button
                            type="button"
                            hx-post="router.php?view=mensajes&action=dispatch_campaign"
                            hx-target="#main-content"
                            hx-vals='{"campaign_id":"<?php echo (int) $campaign_id; ?>"}'
                            class="mt-4 w-full py-2 rounded-md border border-tertiary/30 text-tertiary label-mono text-[10px] uppercase hover:bg-tertiary/10 transition-all"
                        >
                            Reintentar despacho campaña #<?php echo $campaign_id; ?>
                        </button>
                    <?php endif; ?>
                    </div>
                </article>
            </div>

            <div class="space-y-6">
            <article class="bg-primary p-6 rounded-2xl text-white relative overflow-hidden group">
                <div class="relative z-10">
                    <p class="label-mono text-[9px] text-secondary mb-2 uppercase">Resumen</p>
                    <h4 class="text-xl font-display font-bold mb-1">AUDIENCIA ESTIMADA</h4>
                    <p class="text-3xl font-display font-bold text-tertiary"><?php echo $audience_estimate !== null ? $audience_estimate : $liveAudienceEstimate; ?></p>
                    <p class="label-mono text-[8px] text-secondary mt-4">CONTACTOS CON EMAIL VÁLIDO</p>
                    <div class="mt-5 space-y-2">
                        <div class="flex items-center justify-between gap-3">
                            <span class="label-mono text-[8px] text-secondary uppercase">Canal</span>
                            <span class="label-mono text-[9px] text-white/90 uppercase"><?php echo s($posted_delivery_provider); ?></span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="label-mono text-[8px] text-secondary uppercase">Ritmo</span>
                            <span class="label-mono text-[9px] text-white/90"><?php echo (int) $posted_drip_rate; ?>/min</span>
                        </div>
                    </div>
                </div>
                <div class="absolute top-0 right-0 w-24 h-24 border-r border-t border-white/5 m-2 group-hover:scale-110 transition-transform"></div>
            </article>

            <article class="bg-surface p-6 rounded-2xl border border-secondary/10 shadow-xs space-y-6">
                <p class="label-mono text-[10px] text-tertiary mb-2 uppercase font-bold">Lógica de ejecución</p>
                
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Ritmo de goteo</label>
                    <div class="flex items-center gap-3">
                        <input id="campaign-drip-rate" type="range" name="drip_rate" min="1" max="60" value="<?php echo $posted_drip_rate; ?>" class="flex-1 accent-tertiary">
                        <span id="campaign-drip-rate-label" class="label-mono text-[10px] text-primary font-bold"><?php echo $posted_drip_rate; ?>/min</span>
                    </div>
                    <p class="text-[8px] text-secondary label-mono mt-1">Velocidad de envío para evitar spam.</p>
                </div>

                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Programación</label>
                    <div class="space-y-3">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-xs border border-secondary/10 cursor-pointer hover:border-tertiary transition-all">
                                <input type="radio" name="schedule_mode" value="now" class="<?php echo ui_field_classes('choice'); ?>" <?php echo $posted_schedule_mode === 'now' ? 'checked' : ''; ?>>
                                <span class="label-mono text-[9px] text-primary uppercase">Enviar ahora</span>
                            </label>
                            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-xs border border-secondary/10 cursor-pointer hover:border-tertiary transition-all">
                                <input type="radio" name="schedule_mode" value="schedule" class="<?php echo ui_field_classes('choice'); ?>" <?php echo $posted_schedule_mode === 'schedule' ? 'checked' : ''; ?>>
                                <span class="label-mono text-[9px] text-primary uppercase">Programar envío</span>
                            </label>
                        </div>
                        <div id="campaign-scheduled-wrap" class="<?php echo $posted_schedule_mode === 'schedule' ? '' : 'hidden'; ?>">
                            <input id="campaign-scheduled-at" type="text" name="scheduled_at" value="<?php echo s($posted_scheduled_at); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Programar envío" class="<?php echo ui_field_classes('text'); ?>">
                            <p class="text-[8px] text-secondary label-mono mt-1">Si eliges programación, la campaña quedará en cola para esa fecha.</p>
                        </div>
                    </div>
                </div>

                <div class="pt-6 border-t border-neutral">
                    <button type="submit" data-dispatch-now="1" class="<?php echo ui_button_classes('primary', 'md'); ?> w-full">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                        Iniciar Campaña
                    </button>
                    <button type="submit" data-dispatch-now="0" class="<?php echo ui_button_classes('secondary', 'md'); ?> mt-2 w-full">
                        Guardar borrador
                    </button>
                    <p class="text-[8px] text-secondary label-mono mt-4 text-center leading-relaxed">
                        AL INICIAR, EL SISTEMA SEGUIRÁ EL PROTOCOLO DE GOTEO CONFIGURADO.
                    </p>
                </div>
            </article>
            </div>
        </div>

    </form>
</div>

<div id="campaign-delivery-modal" class="hidden fixed inset-0 z-[400]">
    <div class="absolute inset-0 bg-primary/45 backdrop-blur-xs" data-modal-backdrop="1"></div>
    <div class="relative h-full w-full flex items-center justify-center p-4">
        <div data-modal-panel="1" class="w-full max-w-4xl bg-surface border border-secondary/20 rounded-lg shadow-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-3">
                <div>
                    <h3 class="font-display font-bold tracking-tight text-primary uppercase">Configurar envío</h3>
                    <p class="text-xs text-secondary mt-1">Conecta la cuenta de campañas de tu empresa. El CRM controla el goteo y los resultados.</p>
                </div>
                <button type="button" id="campaign-configure-delivery-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">×</button>
            </div>
            <form hx-post="router.php?view=mensajes&action=save_delivery_provider" hx-target="#main-content" hx-swap="innerHTML" class="p-4 space-y-4">
                <input type="hidden" name="modo" value="crear">
                <div class="space-y-4">
                        <div class="flex flex-wrap items-end justify-between gap-3 rounded-xl border border-secondary/10 bg-neutral/30 px-4 py-3">
                            <div>
                                <p class="label-mono text-[10px] text-secondary uppercase">Estado de campañas</p>
                                <p class="mt-1 text-sm text-secondary">Mantén el proveedor conectado o desactiva temporalmente los envíos.</p>
                            </div>
                            <select id="campaign-create-mode-select" name="campaign_delivery_mode" class="min-w-[220px] <?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                                <option value="custom_brevo" <?php echo $campaignDeliveryMode === 'custom_brevo' ? 'selected' : ''; ?>>Proveedor conectado</option>
                                <option value="disabled" <?php echo $campaignDeliveryMode === 'disabled' ? 'selected' : ''; ?>>Desactivar campañas</option>
                            </select>
                        </div>
                        <section data-create-channel-panel="custom_brevo" class="rounded-2xl border border-secondary/10 bg-neutral/40 p-5 space-y-3">
                            <div class="rounded-2xl border border-tertiary/20 bg-tertiary/5 p-4">
                                <p class="label-mono text-[10px] text-tertiary uppercase">Configuración en 3 pasos</p>
                                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div class="rounded-xl border border-tertiary/15 bg-surface/80 p-3">
                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-tertiary text-xs font-bold text-white">1</span>
                                        <p class="mt-2 text-sm font-semibold text-primary">Verifica el remitente</p>
                                        <p class="mt-1 text-xs leading-relaxed text-secondary">Confirma por email la dirección desde la que enviarás.</p>
                                    </div>
                                    <div class="rounded-xl border border-tertiary/15 bg-surface/80 p-3">
                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-tertiary text-xs font-bold text-white">2</span>
                                        <p class="mt-2 text-sm font-semibold text-primary">Crea una API key</p>
                                        <p class="mt-1 text-xs leading-relaxed text-secondary">Genera una clave de envío en tu cuenta Brevo.</p>
                                    </div>
                                    <div class="rounded-xl border border-tertiary/15 bg-surface/80 p-3">
                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-tertiary text-xs font-bold text-white">3</span>
                                        <p class="mt-2 text-sm font-semibold text-primary">Guarda y prueba</p>
                                        <p class="mt-1 text-xs leading-relaxed text-secondary">Pega la clave y los datos del remitente para activar campañas.</p>
                                    </div>
                                </div>
                                <p class="mt-3 text-xs text-secondary">La autenticación DNS mejora la entregabilidad, pero puedes empezar con la verificación por email.</p>
                            </div>
                            <label class="flex items-center gap-2 text-sm text-primary">
                                <input type="checkbox" name="campaign_brevo_enabled" value="1" class="<?php echo ui_field_classes('choice'); ?>" <?php echo $brevoEnabled ? 'checked' : ''; ?>>
                                Activar proveedor de campañas
                            </label>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1 uppercase">API key</label>
                                <input type="password" name="campaign_brevo_api_key" value="" placeholder="<?php echo $brevoApiKeyMasked ? 'Guardada (dejar vacío para mantener)' : 'Pega tu API key'; ?>" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1 uppercase">Nombre remitente</label>
                                    <input type="text" name="campaign_brevo_sender_name" value="<?php echo s($brevoSenderName); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1 uppercase">Email remitente</label>
                                    <input type="email" name="campaign_brevo_sender_email" value="<?php echo s($brevoSenderEmail); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </div>
                            </div>
                            <?php if (($campaignWebhookBrevo['url'] ?? '') !== '' && ($campaignWebhookBrevo['header_value'] ?? '') !== ''): ?>
                                <details class="rounded-xl border border-secondary/10 bg-surface px-4 py-3">
                                    <summary class="cursor-pointer text-sm font-semibold text-primary">Configuración avanzada: eventos de entrega</summary>
                                    <p class="mt-3 text-xs leading-relaxed text-secondary">Opcional. Añádelo en Brevo si quieres que el CRM reciba entregas, aperturas, clics, rebotes y bajas automáticamente.</p>
                                    <div class="mt-3 space-y-3">
                                        <div>
                                            <p class="text-xs text-secondary mb-1">URL</p>
                                            <input type="text" readonly value="<?php echo s((string) ($campaignWebhookBrevo['url'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                        </div>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                            <div>
                                                <p class="text-xs text-secondary mb-1">Header</p>
                                                <input type="text" readonly value="<?php echo s((string) ($campaignWebhookBrevo['header_name'] ?? 'X-Crm-Webhook-Secret')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                            </div>
                                            <div>
                                                <p class="text-xs text-secondary mb-1">Secret</p>
                                                <input type="text" readonly value="<?php echo s((string) ($campaignWebhookBrevo['header_value'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                            </div>
                                        </div>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </section>
                        <section data-create-channel-panel="disabled" class="rounded-2xl border border-secondary/10 bg-neutral/40 p-5">
                            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Campañas desactivadas</p>
                            <p class="text-sm text-secondary">El modulo queda sin canal por defecto hasta que vuelvas a elegir Brevo.</p>
                        </section>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-secondary/10">
                    <button type="button" id="campaign-configure-delivery-cancel" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="campaign-preview-modal" class="hidden fixed inset-0 z-[400]">
    <div class="absolute inset-0 bg-primary/45 backdrop-blur-xs" data-modal-backdrop="1"></div>
    <div class="relative h-full w-full flex items-center justify-center p-4">
        <div data-modal-panel="1" class="w-full max-w-[800px] bg-surface border border-secondary/20 rounded-lg shadow-xl overflow-hidden" style="max-height:92vh;">
            <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-3">
                <div>
                    <h3 id="campaign-preview-title" class="font-display font-bold tracking-tight text-primary uppercase">Vista previa de correo</h3>
                    <p id="campaign-preview-caption" class="text-xs text-secondary mt-1">Se muestra en una capa aparte para mantener el foco del editor.</p>
                </div>
                <button type="button" id="campaign-preview-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">×</button>
            </div>
            <div class="p-4 bg-neutral/40 overflow-auto" style="max-height:calc(92vh - 78px);">
                <div class="mx-auto w-full max-w-[720px] bg-white border border-secondary/10 rounded-md shadow-xs overflow-hidden">
                    <iframe id="campaign-preview-frame" class="w-full bg-white" style="height:80vh; min-height:680px; border:0;"></iframe>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="campaign-history-modal" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-primary/45 backdrop-blur-xs" data-modal-backdrop="1"></div>
    <div class="relative h-full w-full flex items-center justify-center p-4">
        <div data-modal-panel="1" class="w-full max-w-3xl bg-surface border border-secondary/20 rounded-lg shadow-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-3">
                <h3 class="font-display font-bold tracking-tight text-primary uppercase">Historial reciente y reutilización</h3>
                <button type="button" id="campaign-history-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">×</button>
            </div>
            <div class="p-4 max-h-[70vh] overflow-y-auto space-y-2">
                <?php foreach ($recentCampaigns as $campaignRow): ?>
                    <?php $cid = (int) ($campaignRow['id'] ?? 0); ?>
                    <div class="bg-neutral/40 border border-secondary/10 rounded-md p-3">
                        <p class="label-mono text-[9px] text-primary">#<?php echo $cid; ?> · <?php echo s((string) ($campaignRow['status'] ?? 'draft')); ?> · <?php echo s((string) ($campaignRow['delivery_provider'] ?? 'default')); ?></p>
                        <p class="text-xs text-primary font-semibold truncate"><?php echo s((string) ($campaignRow['subject'] ?? 'Sin asunto')); ?></p>
                        <div class="flex items-center gap-2 mt-2">
                            <a hx-get="router.php?view=mensajes&modo=crear&preview_campaign_id=<?php echo $cid; ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Preview</a>
                            <a hx-get="router.php?view=mensajes&modo=crear&reuse_campaign_id=<?php echo $cid; ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Reutilizar</a>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($recentCampaigns)): ?>
                    <p class="label-mono text-[9px] text-secondary">Sin campañas recientes.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
(() => {
    const mountCampaignEnhancers = (scope = document) => {
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.CoreSelect.mount(scope);
        }
        if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
            window.CoreFilePond.mount(scope);
        }
    };
    mountCampaignEnhancers(document);

    const deliveryModal = document.getElementById('campaign-delivery-modal');
    const deliveryModalHome = deliveryModal?.parentNode ? document.createComment('campaign-delivery-modal-home') : null;
    if (deliveryModal && deliveryModalHome) {
        deliveryModal.parentNode?.insertBefore(deliveryModalHome, deliveryModal);
    }
    const mountDeliveryModal = () => {
        if (deliveryModal && deliveryModal.parentElement !== document.body) {
            document.body.appendChild(deliveryModal);
        }
    };
    const restoreDeliveryModal = () => {
        if (deliveryModal && deliveryModalHome?.parentNode) {
            deliveryModalHome.parentNode.insertBefore(deliveryModal, deliveryModalHome.nextSibling);
        }
    };
    const openDeliveryModal = () => {
        if (!deliveryModal) return;
        mountDeliveryModal();
        deliveryModal.classList.remove('hidden');
        requestAnimationFrame(() => mountCampaignEnhancers(deliveryModal));
    };
    const closeDeliveryModal = () => {
        if (!deliveryModal) return;
        deliveryModal.classList.add('hidden');
        restoreDeliveryModal();
    };
    document.getElementById('campaign-configure-delivery-open')?.addEventListener('click', openDeliveryModal);
    document.getElementById('campaign-configure-delivery-close')?.addEventListener('click', closeDeliveryModal);
    document.getElementById('campaign-configure-delivery-cancel')?.addEventListener('click', closeDeliveryModal);
    deliveryModal?.querySelector('form[hx-post*="save_delivery_provider"]')?.addEventListener('htmx:beforeRequest', closeDeliveryModal);
    const createModeSelect = document.getElementById('campaign-create-mode-select');
    const createChannelPanels = Array.from(deliveryModal?.querySelectorAll('[data-create-channel-panel]') || []);
    const syncCreateChannelPanels = () => {
        const mode = createModeSelect instanceof HTMLSelectElement ? createModeSelect.value : '';
        createChannelPanels.forEach((panel) => {
            const visible = panel.getAttribute('data-create-channel-panel') === mode;
            panel.classList.toggle('hidden', !visible);
        });
    };
    createModeSelect?.addEventListener('change', syncCreateChannelPanels);
    syncCreateChannelPanels();

    const previewModal = document.getElementById('campaign-preview-modal');
    const previewFrame = document.getElementById('campaign-preview-frame');
    const previewTitle = document.getElementById('campaign-preview-title');
    const previewCaption = document.getElementById('campaign-preview-caption');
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
    const subjectInput = document.getElementById('campaign-subject-input');
    const contentInput = document.getElementById('campaign-content-input');
    const persistedPreviewSubject = <?php echo json_encode($previewSnapshotSubject, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const persistedPreviewHtml = <?php echo json_encode($previewSnapshotHtml, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const renderPreviewDocument = (subject, html) => {
        if (!previewModal || !previewFrame) return;
        const doc = previewFrame.contentDocument || previewFrame.contentWindow?.document;
        if (doc) {
            doc.open();
            const frameHtml = html !== ''
                ? html
                : '<p style="font-family:Arial,sans-serif;padding:16px">Sin contenido para previsualizar.</p>';
            doc.write(
                '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
                + '<body style="margin:0;padding:24px;background:#f4f6f8;">'
                + '<div style="max-width:680px;margin:0 auto;background:#ffffff;min-height:100vh;">'
                + frameHtml
                + '</div></body></html>'
            );
            doc.close();
        }
        if (previewTitle) {
            previewTitle.textContent = subject !== '' ? `Vista previa: ${subject}` : 'Vista previa de correo';
        }
        if (previewCaption) {
            previewCaption.textContent = html !== '' ? 'Render del contenido listo para validar antes de enviar.' : 'No hay contenido HTML disponible para renderizar.';
        }
    };
    const openPreviewModal = () => {
        const html = (contentInput instanceof HTMLTextAreaElement ? contentInput.value : '').trim();
        const subject = (subjectInput instanceof HTMLInputElement ? subjectInput.value : '').trim();
        renderPreviewDocument(subject, html);
        mountPreviewModal();
        previewModal.classList.remove('hidden');
    };
    const closePreviewModal = () => {
        previewModal?.classList.add('hidden');
        restorePreviewModal();
    };
    document.getElementById('campaign-preview-open')?.addEventListener('click', openPreviewModal);
    document.getElementById('campaign-preview-close')?.addEventListener('click', closePreviewModal);
    if (persistedPreviewHtml !== '' || persistedPreviewSubject !== '') {
        renderPreviewDocument(persistedPreviewSubject, persistedPreviewHtml);
        mountPreviewModal();
        previewModal?.classList.remove('hidden');
    }

    const historyModal = document.getElementById('campaign-history-modal');
    const openHistoryModal = () => {
        historyModal?.classList.remove('hidden');
        if (historyModal) {
            requestAnimationFrame(() => mountCampaignEnhancers(historyModal));
        }
    };
    const closeHistoryModal = () => historyModal?.classList.add('hidden');
    document.getElementById('campaign-history-open')?.addEventListener('click', openHistoryModal);
    document.getElementById('campaign-history-close')?.addEventListener('click', closeHistoryModal);

    const attachInput = document.getElementById('campaign-attachments');
    const attachList = document.getElementById('campaign-attachments-list');
    attachInput?.addEventListener('change', () => {
        if (!attachList) return;
        const files = Array.from(attachInput.files || []);
        if (files.length === 0) {
            attachList.textContent = 'Sin archivos seleccionados.';
            return;
        }
        attachList.textContent = files.map((f) => f.name).join(' · ');
    });

    const dripRate = document.getElementById('campaign-drip-rate');
    const dripRateLabel = document.getElementById('campaign-drip-rate-label');
    const syncDripRate = () => {
        if (!dripRate || !dripRateLabel) return;
        dripRateLabel.textContent = `${dripRate.value}/min`;
    };
    dripRate?.addEventListener('input', syncDripRate);
    syncDripRate();

    const scheduleWrap = document.getElementById('campaign-scheduled-wrap');
    const scheduledAtInput = document.getElementById('campaign-scheduled-at');
    const scheduleModeInputs = Array.from(document.querySelectorAll('input[name="schedule_mode"]'));
    const syncScheduleMode = () => {
        const selected = scheduleModeInputs.find((input) => input.checked);
        const mode = selected ? selected.value : 'now';
        const isScheduled = mode === 'schedule';
        if (scheduleWrap) {
            scheduleWrap.classList.toggle('hidden', !isScheduled);
        }
        if (scheduledAtInput) {
            scheduledAtInput.disabled = !isScheduled;
            if (!isScheduled) {
                scheduledAtInput.value = '';
            }
        }
    };
    scheduleModeInputs.forEach((input) => input.addEventListener('change', syncScheduleMode));
    syncScheduleMode();

    const dispatchNowInput = document.getElementById('dispatch-now-input');
    document.querySelectorAll('[data-dispatch-now]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!dispatchNowInput) return;
            dispatchNowInput.value = btn.getAttribute('data-dispatch-now') === '1' ? '1' : '0';
        });
    });
})();
</script>
