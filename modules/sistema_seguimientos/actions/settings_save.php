<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$clave = trim((string)gpc_post('clave', ''));
$valor = (string)gpc_post('valor', '');
if ($clave === '') return ['ok' => false, 'error' => 'Clave requerida.'];

$allowed = [
    'default_phone_prefix', 'whatsapp_group_endpoint', 'reminders_default_days_before',
    'confetti_on_conversion', 'kanban_default_view', 'api_key',
    'ai_enabled','ai_classify_enabled','ai_draft_enabled','ai_summary_enabled','ai_enrichment_enabled','ai_best_channel_enabled',
    'crm_export_provider','crm_export_token','crm_export_endpoint','crm_export_pipedrive_domain',
    'crm_inbound_token',
    'crm_oauth_redirect_uri',
    'nav_display_mode',
];
$isOAuthSetting = str_starts_with($clave, 'crm_oauth_hubspot_') || str_starts_with($clave, 'crm_oauth_pipedrive_');
if (!$isOAuthSetting && !in_array($clave, $allowed, true)) return ['ok' => false, 'error' => 'Ajuste no permitido.'];

gpc_set_setting($pdo, $clave, $valor);
// Mantener pestaña activa según ajuste
$_GET['tab'] = str_starts_with($clave, 'ai_') ? 'ai'
    : ($clave === 'whatsapp_group_endpoint' || $clave === 'reminders_default_days_before' ? 'notifications'
    : ((str_starts_with($clave, 'crm_export') || $isOAuthSetting || $clave === 'crm_oauth_redirect_uri') ? 'integrations'
    : ($clave === 'nav_display_mode' || $clave === 'kanban_default_view' ? 'navigation'
    : 'general')));
return ['ok' => true, 'message' => 'Ajuste guardado.'];
