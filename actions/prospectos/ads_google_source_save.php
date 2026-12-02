<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Integration/GoogleAdsLeads.php';

prospect_ads_google_ensure_tables($pdo);

$sourceId = (int) ($_POST['source_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$googleFormId = trim((string) ($_POST['google_form_id'] ?? ''));
$googleCampaignId = trim((string) ($_POST['google_campaign_id'] ?? ''));
$defaultStatus = strtolower(trim((string) ($_POST['default_prospect_status'] ?? 'nuevo')));
$defaultTagsText = trim((string) ($_POST['default_tags_text'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$isActive = isset($_POST['is_active']) && (string) $_POST['is_active'] === '1' ? 1 : 0;
$autoCreate = isset($_POST['auto_create']) && (string) $_POST['auto_create'] === '1' ? 1 : 0;

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre interno de la fuente es obligatorio.'];
}
if (!in_array($defaultStatus, prospect_ads_google_allowed_prospect_statuses(), true)) {
    $defaultStatus = 'nuevo';
}

try {
    if ($sourceId > 0) {
        $stmt = $pdo->prepare("
            UPDATE core_ads_lead_sources
            SET name = :name,
                google_form_id = :google_form_id,
                google_campaign_id = :google_campaign_id,
                is_active = :is_active,
                auto_create = :auto_create,
                default_prospect_status = :default_prospect_status,
                default_tags_text = :default_tags_text,
                notes = :notes,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':name' => $name,
            ':google_form_id' => $googleFormId !== '' ? $googleFormId : null,
            ':google_campaign_id' => $googleCampaignId !== '' ? $googleCampaignId : null,
            ':is_active' => $isActive,
            ':auto_create' => $autoCreate,
            ':default_prospect_status' => $defaultStatus,
            ':default_tags_text' => $defaultTagsText !== '' ? $defaultTagsText : null,
            ':notes' => $notes !== '' ? $notes : null,
            ':id' => $sourceId,
        ]);
        return ['ok' => true, 'error' => null, 'ads_google_flash' => 'Fuente Google Ads actualizada.'];
    }

    $generated = prospect_ads_google_generate_key();
    $stmt = $pdo->prepare("
        INSERT INTO core_ads_lead_sources (
            provider, name, webhook_key_prefix, webhook_key_hash, google_form_id, google_campaign_id,
            is_active, auto_create, default_prospect_status, default_tags_text, notes, created_at, updated_at
        ) VALUES (
            'google_ads', :name, :webhook_key_prefix, :webhook_key_hash, :google_form_id, :google_campaign_id,
            :is_active, :auto_create, :default_prospect_status, :default_tags_text, :notes, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ");
    $stmt->execute([
        ':name' => $name,
        ':webhook_key_prefix' => $generated['prefix'],
        ':webhook_key_hash' => $generated['hash'],
        ':google_form_id' => $googleFormId !== '' ? $googleFormId : null,
        ':google_campaign_id' => $googleCampaignId !== '' ? $googleCampaignId : null,
        ':is_active' => $isActive,
        ':auto_create' => $autoCreate,
        ':default_prospect_status' => $defaultStatus,
        ':default_tags_text' => $defaultTagsText !== '' ? $defaultTagsText : null,
        ':notes' => $notes !== '' ? $notes : null,
    ]);

    return [
        'ok' => true,
        'error' => null,
        'ads_google_flash' => 'Fuente Google Ads creada. Copia la clave ahora; no se volverá a mostrar.',
        'ads_google_new_key' => $generated['key'],
    ];
} catch (Throwable $e) {
    error_log('ads_google_source_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la fuente Google Ads.'];
}
