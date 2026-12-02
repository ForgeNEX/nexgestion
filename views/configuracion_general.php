<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_general.php
require_once __DIR__ . '/../src/Mail/smtp_mailer.php';
require_once __DIR__ . '/partials/config_ui.php';
require_once __DIR__ . '/../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../src/Mail/MailboxConfigService.php';
require_once __DIR__ . '/../src/Mail/MailMonitoringService.php';

$general_action_ok = null;
$general_action_error = null;
$canManageGeneralConfig = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.gestionar', $current_group_id);
if (isset($general_action_result) && is_array($general_action_result)) {
    $general_action_ok = $general_action_result['ok'] ?? false;
    $general_action_error = $general_action_result['error'] ?? null;
}
$general_result_type = (string) ($general_action_result['result_type'] ?? '');

$settings = [
    'business_name' => '',
    'business_legal_name' => '',
    'business_tax_id' => '',
    'business_email' => '',
    'business_phone' => '',
    'business_website' => '',
    'business_privacy_policy_url' => '',
    'business_country' => 'España',
    'business_postal_code' => '',
    'business_address' => '',
    'business_logo_path' => '',
    'smtp_mode' => '',
    'smtp_host' => '',
    'smtp_enabled' => '0',
    'smtp_port' => '587',
    'smtp_encryption' => 'tls',
    'smtp_username' => '',
    'smtp_password' => '',
    'smtp_from_name' => '',
    'smtp_from_email' => '',
    'imap_enabled' => '0',
    'imap_host' => '',
    'imap_port' => '993',
    'imap_encryption' => 'ssl',
    'imap_username' => '',
    'imap_password' => '',
    'imap_mailbox' => 'INBOX',
    'imap_validate_cert' => '1',
    'imap_poll_minutes' => '5',
    'imap_ticket_department' => 'Soporte',
    'imap_ticket_priority' => 'normal',
    'imap_default_owner_user_id' => '0',
    'imap_owner_rules_json' => '',
    'imap_mark_seen' => '1',
    'imap_max_per_run' => '25',
    'captcha_provider' => 'none',
    'captcha_site_key' => '',
    'captcha_secret_key' => '',
    'captcha_enforced_staff' => '0',
    'captcha_enforced_portal' => '0',
    'google_client_signup_enabled' => '0',
    'public_rate_limit_read_per_min' => '180',
    'public_rate_limit_write_per_min' => '30',
    'contracts_sign_max_failed_attempts' => '5',
    'contracts_sign_rate_get_ip' => '80',
    'contracts_sign_rate_get_token' => '40',
    'contracts_sign_rate_post_token' => '8',
    'contracts_sign_rate_window_seconds' => '300',
];

try {
    $keys = array_keys($settings);
    $quoted = array_map(static fn (string $k): string => "'" . str_replace("'", "''", $k) . "'", $keys);
    $sql = "SELECT `key`, `value` FROM settings WHERE `key` IN (" . implode(', ', $quoted) . ")";
    $stmt = $pdo->query($sql);
    if ($stmt) {
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $k = (string) ($row['key'] ?? '');
            if (array_key_exists($k, $settings)) {
                $settings[$k] = (string) ($row['value'] ?? '');
            }
        }
    }
} catch (Throwable $e) {
    // noop
}

$imapAssignableUsers = [];
try {
    foreach ([
        'SELECT id, name, email FROM users WHERE LOWER(COALESCE(status, \'active\')) = \'active\' ORDER BY name ASC LIMIT 2000',
        'SELECT id, name, email FROM users WHERE COALESCE(is_active, 1) = 1 ORDER BY name ASC LIMIT 2000',
        'SELECT id, name, email FROM users ORDER BY name ASC LIMIT 2000',
    ] as $sql) {
        try {
            $stmtUsers = $pdo->query($sql);
            $rows = $stmtUsers ? ($stmtUsers->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            if ($rows !== []) {
                $imapAssignableUsers = array_values(array_filter(array_map(static function (array $row): array {
                    return [
                        'id' => (int) ($row['id'] ?? 0),
                        'name' => trim((string) ($row['name'] ?? '')),
                        'email' => trim((string) ($row['email'] ?? '')),
                    ];
                }, $rows), static fn (array $row): bool => (int) ($row['id'] ?? 0) > 0));
                break;
            }
        } catch (Throwable) {
            continue;
        }
    }
} catch (Throwable) {
    $imapAssignableUsers = [];
}

$imapDemoOwnerSupportId = max(0, (int) ($imapAssignableUsers[0]['id'] ?? 0));
$imapDemoOwnerBillingId = max(0, (int) ($imapAssignableUsers[1]['id'] ?? $imapDemoOwnerSupportId));
$imapDemoOwnerSalesId = max(0, (int) ($imapAssignableUsers[2]['id'] ?? $imapDemoOwnerBillingId));
$imapDemoOwnerSupportId = $imapDemoOwnerSupportId > 0 ? $imapDemoOwnerSupportId : 7;
$imapDemoOwnerBillingId = $imapDemoOwnerBillingId > 0 ? $imapDemoOwnerBillingId : 12;
$imapDemoOwnerSalesId = $imapDemoOwnerSalesId > 0 ? $imapDemoOwnerSalesId : $imapDemoOwnerSupportId;

$smtpEnvDefaults = smtp_mailer_env_defaults();
$smtpPlatformManagedKey = trim((string) ($smtpEnvDefaults['password'] ?? '')) !== '';
$smtpPlatformAvailable = smtp_mailer_has_platform_defaults($smtpEnvDefaults);
$smtpStoredMode = trim((string) ($settings['smtp_mode'] ?? ''));
$smtpStoredHost = trim((string) ($settings['smtp_host'] ?? ''));
$smtpStoredPort = trim((string) ($settings['smtp_port'] ?? ''));
$smtpStoredEncryption = trim((string) ($settings['smtp_encryption'] ?? ''));
$smtpStoredUsername = trim((string) ($settings['smtp_username'] ?? ''));
$smtpStoredPasswordMasked = trim((string) ($settings['smtp_password'] ?? '')) !== '';
$smtpStoredFromName = trim((string) ($settings['smtp_from_name'] ?? ''));
$smtpStoredFromEmail = trim((string) ($settings['smtp_from_email'] ?? ''));
$smtpViewMap = [
    'smtp_mode' => $smtpStoredMode,
    'smtp_enabled' => trim((string) ($settings['smtp_enabled'] ?? '0')),
    'smtp_host' => $smtpStoredHost,
    'smtp_port' => $smtpStoredPort,
    'smtp_encryption' => $smtpStoredEncryption,
    'smtp_username' => $smtpStoredUsername,
    'smtp_password' => trim((string) ($settings['smtp_password'] ?? '')),
    'smtp_from_name' => $smtpStoredFromName,
    'smtp_from_email' => $smtpStoredFromEmail,
];
$smtpResolvedMode = smtp_mailer_resolve_mode($smtpViewMap, $smtpEnvDefaults);
if ($smtpResolvedMode === 'platform') {
    $settings['smtp_enabled'] = '1';
    $settings['smtp_host'] = trim((string) ($smtpEnvDefaults['host'] ?? ''));
    $settings['smtp_port'] = trim((string) (($smtpEnvDefaults['port'] ?? '') !== '' ? $smtpEnvDefaults['port'] : '587'));
    $settings['smtp_encryption'] = strtolower(trim((string) (($smtpEnvDefaults['encryption'] ?? '') !== '' ? $smtpEnvDefaults['encryption'] : 'tls')));
    $settings['smtp_username'] = trim((string) ($smtpEnvDefaults['username'] ?? ''));
    $settings['smtp_from_name'] = trim((string) ($smtpEnvDefaults['from_name'] ?? ''));
    $settings['smtp_from_email'] = trim((string) ($smtpEnvDefaults['from_email'] ?? ''));
}
$settings['smtp_mode'] = $smtpResolvedMode;

$logoPath = trim((string) ($settings['business_logo_path'] ?? ''));
$smtpModeLabel = match ((string) ($settings['smtp_mode'] ?? 'disabled')) {
    'platform' => 'Plataforma',
    'custom' => 'Propio',
    default => 'Off',
};
$smtpModeMeta = match ((string) ($settings['smtp_mode'] ?? 'disabled')) {
    'platform' => 'SMTP transaccional inyectado por el tenant.',
    'custom' => 'Credenciales propias guardadas en base de datos.',
    default => 'Notificaciones de correo desactivadas.',
};
$captchaProviderLabel = strtolower(trim((string) ($settings['captcha_provider'] ?? 'none'))) === 'turnstile' ? 'Turnstile' : 'Base';
$imapEnabled = ((string) ($settings['imap_enabled'] ?? '0')) === '1';
$configSection = strtolower(trim((string) ($_GET['section'] ?? 'configuracion_general')));
$allowedConfigSections = ['configuracion_general', 'configuracion_correo'];
if (!in_array($configSection, $allowedConfigSections, true)) {
    $configSection = 'configuracion_general';
}
$showGeneralSections = $configSection === 'configuracion_general';
$showCorreoSections = $configSection === 'configuracion_correo';
$correoTab = strtolower(trim((string) ($_GET['correo_tab'] ?? 'dashboard')));
$allowedCorreoTabs = ['dashboard', 'configuracion'];
if (!in_array($correoTab, $allowedCorreoTabs, true)) {
    $correoTab = 'dashboard';
}
$showCorreoDashboard = $showCorreoSections && $correoTab === 'dashboard';
$showCorreoConfig = $showCorreoSections && $correoTab === 'configuracion';
$appVersionLabel = trim((string) APP_VERSION);
$assetVersionLabel = trim((string) app_env('ASSET_VERSION', ''));
$assetVersionShort = $assetVersionLabel !== '' ? mb_substr($assetVersionLabel, 0, 32) : 'Sin sello';
$operationalMailbox = null;
$recentMailSyncRuns = [];
$recentMailThreads = [];
$imapOwnerRulesDemo = json_encode([
    [
        'department' => 'Soporte',
        'from_domain' => 'acme.com',
        'owner_user_id' => $imapDemoOwnerSupportId,
    ],
    [
        'subject_contains' => 'factura',
        'owner_user_id' => $imapDemoOwnerBillingId,
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
$imapOwnerRulePresets = [
    'soporte' => [
        'label' => 'Soporte',
        'description' => 'Correos técnicos o incidencias por dominio o departamento.',
        'json' => json_encode([
            [
                'department' => 'Soporte',
                'from_domain' => 'acme.com',
                'owner_user_id' => $imapDemoOwnerSupportId,
            ],
            [
                'subject_contains' => 'incidencia',
                'owner_user_id' => $imapDemoOwnerSupportId,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
    ],
    'facturacion' => [
        'label' => 'Facturación',
        'description' => 'Facturas, pagos, cobros o abonos por asunto o remitente.',
        'json' => json_encode([
            [
                'subject_contains' => 'factura',
                'owner_user_id' => $imapDemoOwnerBillingId,
            ],
            [
                'from_email' => 'facturacion@acme.com',
                'owner_user_id' => $imapDemoOwnerBillingId,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
    ],
    'comercial' => [
        'label' => 'Comercial',
        'description' => 'Presupuestos, propuestas o leads que deben ir a ventas.',
        'json' => json_encode([
            [
                'subject_contains' => 'presupuesto',
                'owner_user_id' => $imapDemoOwnerSalesId,
            ],
            [
                'subject_contains' => 'propuesta',
                'owner_user_id' => $imapDemoOwnerSalesId,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
    ],
];

if ($showCorreoSections) {
    try {
        $mailboxConfigService = new \App\Mail\MailboxConfigService($pdo);
        $operationalMailbox = $mailboxConfigService->ensureDefaultMailboxFromLegacySettings();
        $mailMonitoringService = new \App\Mail\MailMonitoringService($pdo);
        $recentMailSyncRuns = $mailMonitoringService->getRecentSyncRuns(6);
        $recentMailThreads = $mailMonitoringService->getRecentThreads(8);
    } catch (Throwable) {
        $operationalMailbox = null;
        $recentMailSyncRuns = [];
        $recentMailThreads = [];
    }
}

$imapRuntimeAvailable = $operationalMailbox !== null
    && trim((string) ($operationalMailbox['imap_host'] ?? '')) !== ''
    && trim((string) ($operationalMailbox['imap_username'] ?? '')) !== '';

if ($showCorreoSections) {
    $moduleHeroTitle = 'CORREO';
    $moduleHeroDescription = $showCorreoDashboard
        ? 'Supervisión del buzón operativo IMAP, sincronizaciones y hilos recientes persistidos en el core.'
        : 'Separa el SMTP transaccional del CRM del buzón IMAP real usado por la bandeja operativa y agentica.';
    $moduleHeroActionsHtml = '';
} else {
    $moduleHeroTitle = 'GENERAL';
    $moduleHeroDescription = 'Negocio, seguridad pública y parámetros base del tenant.';
    $moduleHeroActionsHtml = '';
}
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div class="mt-4 space-y-6">
    <?php if ($showCorreoSections): ?>
        <section class="rounded-[1.5rem] border border-secondary/10 bg-surface/80 p-3">
            <?php /* La pista la pinta el contenedor: la tarjeta de arriba es blanca y `segment` marca en blanco. */ ?>
            <div class="ui-selectable-track flex flex-wrap items-center gap-1 rounded-2xl p-1">
                <?php
                $correoTabs = [
                    'dashboard' => 'Dashboard',
                    'configuracion' => 'Configuración',
                ];
                ?>
                <?php foreach ($correoTabs as $correoTabKey => $correoTabLabel): ?>
                    <?php $correoTabActive = $correoTab === $correoTabKey; ?>
                    <button
                        type="button"
                        data-correo-tab="<?php echo s($correoTabKey); ?>"
                        hx-get="router.php?view=configuracion_general&section=<?php echo urlencode($configSection); ?>&correo_tab=<?php echo urlencode($correoTabKey); ?>"
                        hx-target="#config-seccion"
                        hx-swap="innerHTML"
                        hx-push-url="admin.php?view=configuracion&section=<?php echo urlencode($configSection); ?>&correo_tab=<?php echo urlencode($correoTabKey); ?>"
                        <?php echo ui_selected_attribute($correoTabActive, 'selected'); ?>
                        class="<?php echo ui_selectable_classes('segment'); ?> px-4 py-2 rounded-2xl label-mono text-[10px] uppercase tracking-[0.24em] transition-all"
                    >
                        <?php echo s($correoTabLabel); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!$showCorreoSections || $showCorreoDashboard): ?>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <?php if ($showCorreoSections): ?>
            <?php echo crm_config_ui_stat_card('SMTP', $smtpModeLabel, $smtpModeMeta, $settings['smtp_mode'] === 'disabled' ? 'text-secondary' : 'text-primary'); ?>
            <?php echo crm_config_ui_stat_card('IMAP', $imapEnabled ? 'Activo' : 'Pausado', $imapEnabled ? 'Ingesta operativa de correo a tickets habilitada.' : 'Buzón de entrada a tickets desactivado.', $imapEnabled ? 'text-tertiary' : 'text-secondary'); ?>
            <?php echo crm_config_ui_stat_card('Buzón', trim((string) ($settings['imap_mailbox'] !== '' ? $settings['imap_mailbox'] : 'INBOX')), 'Carpeta vigilada para la entrada agentica y operativa.'); ?>
            <?php echo crm_config_ui_stat_card('Sondeo', trim((string) ($settings['imap_poll_minutes'] !== '' ? $settings['imap_poll_minutes'] : '5')) . ' min', 'Cadencia de lectura de correo entrante.'); ?>
        <?php else: ?>
            <?php echo crm_config_ui_stat_card('Negocio', trim((string) ($settings['business_name'] !== '' ? $settings['business_name'] : APP_NAME)), 'Identidad comercial activa del tenant.'); ?>
            <?php echo crm_config_ui_stat_card('Versión CRM', $appVersionLabel !== '' ? $appVersionLabel : 'N/D', 'Versión monotónica del build cargado en esta instancia.'); ?>
            <?php echo crm_config_ui_stat_card('Revisión assets', $assetVersionShort, $assetVersionLabel !== '' ? $assetVersionLabel : 'Sin revisión de recursos sellada todavía.'); ?>
            <?php echo crm_config_ui_stat_card('Captcha', $captchaProviderLabel, 'Protección de acceso público del CRM.', $captchaProviderLabel === 'Turnstile' ? 'text-tertiary' : 'text-secondary'); ?>
            <?php echo crm_config_ui_stat_card('Lectura pública', trim((string) ($settings['public_rate_limit_read_per_min'] ?? '180')) . ' rpm', 'Límite GET expuesto por IP.'); ?>
            <?php echo crm_config_ui_stat_card('Firma contratos', trim((string) ($settings['contracts_sign_max_failed_attempts'] ?? '5')) . ' intentos', 'Protección de firma pública y abuso por token.'); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">

    <?php if ($general_action_ok === true || $general_action_error): ?>
        <?php
        $generalToastMessage = 'Configuración guardada correctamente.';
        if ($general_result_type === 'imap_test') {
            $generalToastMessage = 'IMAP OK: carpeta '
                . (string) ($general_action_result['imap_mailbox'] ?? 'INBOX')
                . ' · mensajes ' . (int) ($general_action_result['imap_messages'] ?? 0)
                . ' · no leídos ' . (int) ($general_action_result['imap_unseen'] ?? 0) . '.';
        } elseif ($general_result_type === 'mail_sync') {
            $generalToastMessage = 'Sincronización IMAP OK: buzones '
                . (int) ($general_action_result['mailboxes_ok'] ?? 0) . '/' . (int) ($general_action_result['mailboxes_total'] ?? 0)
                . ' · procesados ' . (int) ($general_action_result['processed'] ?? 0)
                . ' · hilos ' . (int) ($general_action_result['created_threads'] ?? 0)
                . ' · mensajes ' . (int) ($general_action_result['created_messages'] ?? 0)
                . ' · omitidos ' . (int) ($general_action_result['skipped'] ?? 0)
                . ' · UID ' . (int) ($general_action_result['last_uid'] ?? 0) . '.';
        }
        if ($general_action_error) {
            $generalToastMessage = (string) $general_action_error;
        }
        ?>
        <script>
        (function () {
            const type = <?php echo json_encode($general_action_error ? 'error' : 'success', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const message = <?php echo json_encode($generalToastMessage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            if (window.CorePines && typeof window.CorePines.toast === 'function') {
                window.CorePines.toast({ type, message });
            }
        })();
        </script>
    <?php endif; ?>

    <form
        hx-post="router.php?view=configuracion_general&section=<?php echo urlencode($configSection); ?>&correo_tab=<?php echo urlencode($correoTab); ?>&action=save_general"
        hx-target="#config-seccion"
        hx-swap="innerHTML"
        hx-encoding="multipart/form-data"
        enctype="multipart/form-data"
        class="space-y-6"
    >
        <?php if ($showGeneralSections): ?>
        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Datos del negocio</h4>
                <?php echo crm_config_ui_tooltip('Define identidad fiscal y comercial usada por contratos, facturación y comunicaciones del tenant.'); ?>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Nombre comercial</label>
                    <input type="text" name="business_name" value="<?php echo s($settings['business_name']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Razón social</label>
                    <input type="text" name="business_legal_name" value="<?php echo s($settings['business_legal_name']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">CIF/NIF</label>
                    <input type="text" name="business_tax_id" value="<?php echo s($settings['business_tax_id']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Teléfono</label>
                    <input type="text" name="business_phone" value="<?php echo s($settings['business_phone']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Email</label>
                    <input type="email" name="business_email" value="<?php echo s($settings['business_email']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Sitio web</label>
                    <input type="url" name="business_website" value="<?php echo s($settings['business_website']); ?>" placeholder="https://..." class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Política de privacidad<?php echo crm_config_ui_tooltip('URL pública usada en formularios expuestos para el consentimiento RGPD y tratamiento de datos.'); ?></label>
                    <input type="url" name="business_privacy_policy_url" value="<?php echo s($settings['business_privacy_policy_url']); ?>" placeholder="https://..." class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">País</label>
                    <input type="text" name="business_country" value="<?php echo s($settings['business_country']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Código postal<?php echo crm_config_ui_tooltip('Se usa para mostrar el tiempo local en la barra superior cuando este tema lo permite.'); ?></label>
                    <input type="text" name="business_postal_code" value="<?php echo s($settings['business_postal_code']); ?>" maxlength="12" autocomplete="postal-code" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Dirección</label>
                    <input type="text" name="business_address" value="<?php echo s($settings['business_address']); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
            </div>
            <div class="border-t border-secondary/10 pt-4">
                <label class="label-mono text-[10px] text-secondary block mb-2">Logo<?php echo crm_config_ui_tooltip('SVG o PNG, máximo 5 MB. Se reutiliza en documentos, PDFs y vistas previas. Los SVG pueden adaptarse al tema activo.'); ?></label>
                <?php if ($logoPath !== ''): ?>
                    <div class="mb-3 flex items-center gap-3">
                        <img src="<?php echo s($logoPath); ?>" alt="Logo negocio" class="w-16 h-16 object-contain rounded-md border border-secondary/20 bg-surface p-1">
                        <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
                            <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="business_logo_delete" value="1">
                            Eliminar logo actual
                        </label>
                    </div>
                <?php endif; ?>
                <input type="file" name="business_logo" accept=".svg,.png,image/svg+xml,image/png" data-core-filepond data-core-filepond-accepted=".svg,.png,image/svg+xml,image/png" class="<?php echo ui_field_classes('file'); ?>">
            </div>
        </section>
        <?php endif; ?>

        <?php if ($showCorreoConfig): ?>
        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">SMTP</h4>
                <?php echo crm_config_ui_tooltip('Canal solo transaccional para avisos, tickets y notificaciones del CRM. No crea buzón de entrada, no se sincroniza por IMAP y no alimenta la bandeja agentica.'); ?>
            </div>
            <?php if ($smtpPlatformAvailable): ?>
                <div class="rounded-2xl border border-emerald-500/20 bg-emerald-500/8 px-4 py-3">
                    <p class="label-mono text-[10px] text-emerald-700">SMTP transaccional disponible por plataforma para notificaciones del CRM.</p>
                </div>
            <?php endif; ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <label class="border border-secondary/10 rounded-md p-4 space-y-2 cursor-pointer">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="radio" name="smtp_mode" value="platform" <?php echo $settings['smtp_mode'] === 'platform' ? 'checked' : ''; ?> <?php echo !$smtpPlatformAvailable ? 'disabled' : ''; ?>>
                    <span class="block font-display font-bold text-primary uppercase tracking-tight">Usar plataforma</span>
                    <span class="block text-xs text-secondary">Usa el SMTP inyectado en el tenant por `.env.override`.</span>
                </label>
                <label class="border border-secondary/10 rounded-md p-4 space-y-2 cursor-pointer">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="radio" name="smtp_mode" value="custom" <?php echo $settings['smtp_mode'] === 'custom' ? 'checked' : ''; ?>>
                    <span class="block font-display font-bold text-primary uppercase tracking-tight">Usar SMTP propio</span>
                    <span class="block text-xs text-secondary">Usa las credenciales guardadas en la base del tenant.</span>
                </label>
                <label class="border border-secondary/10 rounded-md p-4 space-y-2 cursor-pointer">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="radio" name="smtp_mode" value="disabled" <?php echo $settings['smtp_mode'] === 'disabled' ? 'checked' : ''; ?>>
                    <span class="block font-display font-bold text-primary uppercase tracking-tight">Desactivar SMTP</span>
                    <span class="block text-xs text-secondary">No se enviarán notificaciones por este canal.</span>
                </label>
            </div>
            <div data-smtp-platform-panel class="<?php echo $settings['smtp_mode'] === 'platform' ? '' : 'hidden'; ?>">
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-4 space-y-2">
                    <p class="label-mono text-[10px] text-secondary">Modo plataforma</p>
                    <p class="text-sm font-semibold text-primary">El tenant usa el SMTP transaccional gestionado por plataforma.</p>
                    <p class="text-xs text-secondary">Las credenciales técnicas no se exponen aquí porque no representan un buzón del cliente ni una cuenta IMAP reutilizable.</p>
                </div>
            </div>
            <div data-smtp-custom-panel class="grid grid-cols-1 md:grid-cols-2 gap-4 <?php echo $settings['smtp_mode'] === 'custom' ? '' : 'hidden'; ?>">
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Host SMTP</label>
                    <input type="text" name="smtp_host" value="<?php echo s($smtpStoredHost); ?>" placeholder="smtp.tudominio.com" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Puerto</label>
                    <input type="number" min="1" max="65535" name="smtp_port" value="<?php echo s($smtpStoredPort !== '' ? $smtpStoredPort : '587'); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Cifrado</label>
                    <select name="smtp_encryption" data-core-select data-core-select-search="false" data-core-select-placeholder="Cifrado SMTP" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="none" <?php echo $smtpStoredEncryption === 'none' ? 'selected' : ''; ?>>Sin cifrado</option>
                        <option value="ssl" <?php echo $smtpStoredEncryption === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                        <option value="tls" <?php echo ($smtpStoredEncryption === 'tls' || $smtpStoredEncryption === '') ? 'selected' : ''; ?>>TLS</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Usuario SMTP</label>
                    <input type="text" name="smtp_username" value="<?php echo s($smtpStoredUsername); ?>" placeholder="usuario@tudominio.com" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Contraseña SMTP<?php echo crm_config_ui_tooltip('Si dejas el campo vacío, se conserva la clave actual del SMTP propio.'); ?></label>
                    <input type="password" name="smtp_password" placeholder="<?php echo $smtpStoredPasswordMasked ? '•••••••• (dejar vacío para conservar)' : 'Contraseña'; ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Nombre remitente</label>
                    <input type="text" name="smtp_from_name" value="<?php echo s($smtpStoredFromName); ?>" placeholder="Mi empresa" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Email remitente</label>
                    <input type="email" name="smtp_from_email" value="<?php echo s($smtpStoredFromEmail); ?>" placeholder="noreply@tudominio.com" class="<?php echo ui_field_classes('text'); ?>">
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($showGeneralSections): ?>
        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Protección contra bots en el acceso</h4>
                <?php echo crm_config_ui_tooltip('Protege accesos staff y portal. Honeypot y rate-limit siguen activos siempre como capa base.'); ?>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Proveedor captcha</label>
                    <?php $captchaProvider = strtolower(trim((string) ($settings['captcha_provider'] ?? 'none'))); ?>
                    <select name="captcha_provider" data-core-select data-core-select-search="false" data-core-select-placeholder="Proveedor captcha" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="none" <?php echo $captchaProvider === 'none' ? 'selected' : ''; ?>>Sin comprobación adicional</option>
                        <option value="turnstile" <?php echo $captchaProvider === 'turnstile' ? 'selected' : ''; ?>>Cloudflare Turnstile</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Site Key</label>
                    <input type="text" name="captcha_site_key" value="<?php echo s((string) ($settings['captcha_site_key'] ?? '')); ?>" placeholder="0x4AAAAA..." class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Secret Key</label>
                    <input type="password" name="captcha_secret_key" placeholder="<?php echo ((string) ($settings['captcha_secret_key'] ?? '')) !== '' ? '•••••••• (dejar vacío para conservar)' : '0x4AAAAA...'; ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div class="md:col-span-2 space-y-2">
                    <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
                        <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="captcha_enforced_staff" value="1" <?php echo ((string) ($settings['captcha_enforced_staff'] ?? '0')) === '1' ? 'checked' : ''; ?>>
                        Exigir captcha en login staff
                    </label>
                    <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
                        <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="captcha_enforced_portal" value="1" <?php echo ((string) ($settings['captcha_enforced_portal'] ?? '0')) === '1' ? 'checked' : ''; ?>>
                        Exigir captcha en login portal cliente
                    </label>
                </div>
            </div>
        </section>

        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-3 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Acceso Google del portal</h4>
                <?php echo crm_config_ui_tooltip('Permite que una persona sin cuenta de portal previa se registre como cliente al iniciar con Google. Las cuentas staff nunca se crean ni se enlazan por correo.'); ?>
            </div>
            <label class="inline-flex items-start gap-2 label-mono text-[10px] text-secondary">
                <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="google_client_signup_enabled" value="1" <?php echo ((string) ($settings['google_client_signup_enabled'] ?? '0')) === '1' ? 'checked' : ''; ?>>
                <span>Permitir registro de nuevos clientes con Google</span>
            </label>
            <p class="text-xs text-secondary">Desactivado por defecto. Con esta opción desmarcada, Google sólo abre cuentas de portal existentes y activas.</p>
        </section>

        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Límite de peticiones públicas</h4>
                <?php echo crm_config_ui_tooltip('Limita tráfico en aliases públicos del router para lecturas y escrituras expuestas.'); ?>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Lectura pública (GET) req/min por IP</label>
                    <input type="number" min="10" max="5000" name="public_rate_limit_read_per_min" value="<?php echo s((string) ($settings['public_rate_limit_read_per_min'] ?? '180')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Escritura pública (POST/PUT/PATCH/DELETE) req/min por IP</label>
                    <input type="number" min="5" max="1000" name="public_rate_limit_write_per_min" value="<?php echo s((string) ($settings['public_rate_limit_write_per_min'] ?? '30')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($showCorreoDashboard): ?>
        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Operación del buzón</h4>
                <?php echo crm_config_ui_tooltip('Estado operativo del mailbox interno proyectado desde la configuración IMAP real. El SMTP transaccional no crea bandeja ni sirve como origen de esta vista.'); ?>
            </div>
            <?php if (!$imapRuntimeAvailable): ?>
                <div class="rounded-2xl border border-amber-500/20 bg-amber-500/8 px-4 py-3">
                    <p class="label-mono text-[10px] text-amber-700">Sin IMAP operativo configurado.</p>
                    <p class="mt-1 text-sm text-amber-800">La bandeja agentica solo funciona con un buzón IMAP real del cliente. El SMTP transaccional de plataforma sirve para enviar avisos, pero no puede leerse ni sincronizarse como correo entrante.</p>
                </div>
            <?php endif; ?>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">Buzón runtime</p>
                    <p class="mt-1 text-sm font-semibold text-primary"><?php echo s(trim((string) ($operationalMailbox['name'] ?? 'Sin proyectar'))); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">Estado</p>
                    <p class="mt-1 text-sm font-semibold <?php echo !empty($operationalMailbox['is_active']) ? 'text-tertiary' : 'text-secondary'; ?>">
                        <?php echo !empty($operationalMailbox['is_active']) ? 'Activo' : 'No disponible'; ?>
                    </p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">Último UID</p>
                    <p class="mt-1 text-sm font-semibold text-primary"><?php echo (int) ($operationalMailbox['last_uid'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">Última sync</p>
                    <p class="mt-1 text-sm font-semibold text-primary">
                        <?php
                        $lastSyncAt = trim((string) ($operationalMailbox['last_sync_at'] ?? ''));
                        echo s($lastSyncAt !== '' ? date('d/m/Y H:i', strtotime($lastSyncAt)) : 'Nunca');
                        ?>
                    </p>
                </div>
            </div>
            <?php if ($operationalMailbox !== null): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                        <p class="label-mono text-[10px] text-secondary">Cuenta IMAP</p>
                        <p class="mt-1 text-sm font-semibold text-primary"><?php echo s(trim((string) ($operationalMailbox['imap_username'] ?? 'Sin usuario'))); ?></p>
                        <p class="mt-1 text-xs text-secondary"><?php echo s(trim((string) ($operationalMailbox['imap_host'] ?? ''))); ?> · <?php echo s(trim((string) ($operationalMailbox['imap_mailbox'] ?? 'INBOX'))); ?></p>
                    </div>
                    <div class="rounded-2xl border <?php echo trim((string) ($operationalMailbox['last_error'] ?? '')) !== '' ? 'border-red-500/20 bg-red-500/5' : 'border-secondary/10 bg-neutral'; ?> px-4 py-3">
                        <p class="label-mono text-[10px] <?php echo trim((string) ($operationalMailbox['last_error'] ?? '')) !== '' ? 'text-red-700' : 'text-secondary'; ?>">Último error</p>
                        <p class="mt-1 text-sm <?php echo trim((string) ($operationalMailbox['last_error'] ?? '')) !== '' ? 'text-red-700' : 'text-primary'; ?>">
                            <?php echo s(trim((string) ($operationalMailbox['last_error'] ?? '')) !== '' ? (string) $operationalMailbox['last_error'] : 'Sin errores registrados'); ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($canManageGeneralConfig && $imapRuntimeAvailable): ?>
                <div class="flex justify-end">
                    <button
                        type="button"
                        hx-post="router.php?view=configuracion_general&section=<?php echo urlencode($configSection); ?>&correo_tab=dashboard&action=mail_sync_now"
                        hx-target="#config-seccion"
                        hx-swap="innerHTML"
                        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                    >Sincronizar ahora</button>
                </div>
            <?php endif; ?>
        </section>

        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Últimas sincronizaciones</h4>
                <?php echo crm_config_ui_tooltip('Histórico inmediato de ejecuciones del sincronizador IMAP operativo del core. Sirve para detectar si el runtime está trayendo correo nuevo, si se están omitiendo mensajes o si un buzón ha entrado en error.'); ?>
            </div>
            <?php if ($recentMailSyncRuns === []): ?>
                <div class="rounded-2xl border border-dashed border-secondary/20 bg-neutral px-4 py-5 text-sm text-secondary">
                    Aún no hay ejecuciones registradas del sincronizador IMAP.
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($recentMailSyncRuns as $syncRun): ?>
                        <?php
                        $syncOk = (string) ($syncRun['status'] ?? '') === 'ok';
                        $syncFinishedAt = trim((string) ($syncRun['finished_at'] ?? ''));
                        ?>
                        <article class="rounded-2xl border <?php echo $syncOk ? 'border-secondary/10 bg-neutral' : 'border-red-500/20 bg-red-500/5'; ?> px-4 py-3">
                            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                <div class="space-y-1">
                                    <p class="label-mono text-[10px] text-secondary uppercase"><?php echo s((string) ($syncRun['mailbox_name'] ?? 'Buzón')); ?> · <?php echo s((string) ($syncRun['mode'] ?? 'incremental')); ?></p>
                                    <p class="text-sm font-semibold <?php echo $syncOk ? 'text-primary' : 'text-red-700'; ?>">
                                        <?php echo $syncOk ? 'Sincronización completada' : 'Sincronización con error'; ?>
                                    </p>
                                    <p class="text-xs text-secondary">
                                        Procesados <?php echo (int) ($syncRun['processed_count'] ?? 0); ?> ·
                                        hilos <?php echo (int) ($syncRun['created_threads'] ?? 0); ?> ·
                                        mensajes <?php echo (int) ($syncRun['created_messages'] ?? 0); ?> ·
                                        omitidos <?php echo (int) ($syncRun['skipped_count'] ?? 0); ?> ·
                                        UID <?php echo (int) ($syncRun['last_uid_before'] ?? 0); ?> → <?php echo (int) ($syncRun['last_uid_after'] ?? 0); ?>
                                    </p>
                                    <?php if (trim((string) ($syncRun['error_text'] ?? '')) !== ''): ?>
                                        <p class="text-xs text-red-700"><?php echo s((string) $syncRun['error_text']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="text-xs text-secondary whitespace-nowrap">
                                    <?php echo s($syncFinishedAt !== '' ? date('d/m/Y H:i', strtotime($syncFinishedAt)) : 'Sin fecha'); ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Hilos recientes</h4>
                <?php echo crm_config_ui_tooltip('Lectura rápida del dominio de correo paralelo al pipeline de tickets. Muestra qué conversaciones existen ya en el core y si alguna queda pendiente de respuesta para futuras automatizaciones agenticas.'); ?>
            </div>
            <?php if ($recentMailThreads === []): ?>
                <div class="rounded-2xl border border-dashed border-secondary/20 bg-neutral px-4 py-5 text-sm text-secondary">
                    Todavía no hay hilos de correo persistidos en el core.
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    <?php foreach ($recentMailThreads as $thread): ?>
                        <?php
                        $threadNeedsReply = !empty($thread['needs_reply']);
                        $threadLastAt = trim((string) ($thread['last_message_at'] ?? ''));
                        $threadEntityType = trim((string) ($thread['primary_entity_type'] ?? ''));
                        $threadEntityId = (int) ($thread['primary_entity_id'] ?? 0);
                        $mailThreadDetailUrl = 'router.php?view=configuracion_general&section=' . urlencode($configSection) . '&correo_tab=dashboard&action=mail_thread_detail&thread_id=' . (int) ($thread['id'] ?? 0);
                        ?>
                        <article class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-4 space-y-2">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="label-mono text-[10px] text-secondary uppercase"><?php echo s((string) ($thread['mailbox_name'] ?? 'Buzón')); ?> · hilo #<?php echo (int) ($thread['id'] ?? 0); ?></p>
                                    <h5 class="text-sm font-semibold text-primary"><?php echo s((string) (($thread['subject'] ?? '') !== '' ? $thread['subject'] : 'Sin asunto')); ?></h5>
                                </div>
                                <span class="uppercase tracking-[0.18em] <?php echo ui_badge_classes($threadNeedsReply ? 'amber' : 'emerald', 'soft', 'sm'); ?>">
                                    <?php echo $threadNeedsReply ? 'Requiere respuesta' : 'Estable'; ?>
                                </span>
                            </div>
                            <p class="text-xs text-secondary">
                                <?php echo s((string) ($thread['direction_summary'] ?? 'mixed')); ?> ·
                                <?php echo s((string) ($thread['status'] ?? 'open')); ?> ·
                                <?php echo (int) ($thread['message_count'] ?? 0); ?> mensajes
                            </p>
                            <?php if (trim((string) ($thread['latest_inbound_from'] ?? '')) !== ''): ?>
                                <p class="text-xs text-secondary">Último remitente inbound: <?php echo s((string) $thread['latest_inbound_from']); ?></p>
                            <?php endif; ?>
                            <p class="text-xs text-secondary">
                                Entidad: <?php echo s($threadEntityType !== '' ? $threadEntityType : 'sin enlazar'); ?><?php echo $threadEntityId > 0 ? ' #' . $threadEntityId : ''; ?> ·
                                última actividad <?php echo s($threadLastAt !== '' ? date('d/m/Y H:i', strtotime($threadLastAt)) : 'sin fecha'); ?>
                            </p>
                            <div class="pt-1">
                                <button
                                    type="button"
                                    data-mail-thread-open="1"
                                    data-mail-thread-id="<?php echo (int) ($thread['id'] ?? 0); ?>"
                                    data-mail-thread-subject="<?php echo s((string) (($thread['subject'] ?? '') !== '' ? $thread['subject'] : 'Hilo de correo')); ?>"
                                    data-mail-thread-url="<?php echo s($mailThreadDetailUrl); ?>"
                                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                                >Abrir hilo</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <script>
        (function () {
            if (window.__crmMailThreadSlideoverBound) {
                return;
            }
            window.__crmMailThreadSlideoverBound = true;

            document.addEventListener('click', function (event) {
                var trigger = event.target instanceof Element ? event.target.closest('[data-mail-thread-open="1"]') : null;
                if (!trigger) {
                    return;
                }
                event.preventDefault();

                var url = String(trigger.getAttribute('data-mail-thread-url') || '').trim();
                var title = String(trigger.getAttribute('data-mail-thread-subject') || 'Hilo de correo').trim();
                if (!url || !window.CorePines || typeof window.CorePines.openSlideover !== 'function') {
                    return;
                }

                window.CorePines.openSlideover({
                    title: title,
                    html: '<div class="rounded-2xl border border-secondary/10 bg-surface/80 px-4 py-5 text-sm text-secondary">Cargando hilo...</div>'
                });

                fetch(url, {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (response) { return response.text(); })
                    .then(function (html) {
                        window.CorePines.openSlideover({
                            title: title,
                            html: html
                        });
                    })
                    .catch(function () {
                        window.CorePines.openSlideover({
                            title: title,
                            html: '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-5 text-sm text-red-700">No se pudo cargar el hilo de correo.</div>'
                        });
                    });
            });

            document.addEventListener('submit', function (event) {
                var form = event.target instanceof HTMLFormElement ? event.target : null;
                if (!form) {
                    return;
                }
                var isReplyForm = form.getAttribute('data-mail-thread-reply-form') === '1';
                if (!isReplyForm) {
                    return;
                }
                event.preventDefault();

                var title = String(form.getAttribute('data-mail-thread-title') || 'Hilo de correo').trim();
                var formData = new FormData(form);
                var loadingText = 'Enviando respuesta...';
                var errorText = 'No se pudo enviar la respuesta del hilo.';

                window.CorePines.openSlideover({
                    title: title,
                    html: '<div class="rounded-2xl border border-secondary/10 bg-surface/80 px-4 py-5 text-sm text-secondary">' + loadingText + '</div>'
                });

                fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (response) { return response.text(); })
                    .then(function (html) {
                        window.CorePines.openSlideover({
                            title: title,
                            html: html
                        });
                    })
                    .catch(function () {
                        window.CorePines.openSlideover({
                            title: title,
                            html: '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-5 text-sm text-red-700">' + errorText + '</div>'
                        });
                    });
            });
        })();
        </script>
        <script>
        (function () {
            function syncSmtpPanels(scope) {
                var root = scope || document;
                var checked = root.querySelector('input[name="smtp_mode"]:checked');
                var mode = checked ? String(checked.value || '').toLowerCase() : '';
                var platformPanel = root.querySelector('[data-smtp-platform-panel]');
                var customPanel = root.querySelector('[data-smtp-custom-panel]');
                if (platformPanel) {
                    platformPanel.classList.toggle('hidden', mode !== 'platform');
                }
                if (customPanel) {
                    customPanel.classList.toggle('hidden', mode !== 'custom');
                }
            }

            document.addEventListener('change', function (event) {
                var target = event.target;
                if (!(target instanceof HTMLInputElement) || target.name !== 'smtp_mode') {
                    return;
                }
                syncSmtpPanels(target.closest('form') || document);
            });

            document.addEventListener('htmx:afterSwap', function () {
                syncSmtpPanels(document);
            });

            syncSmtpPanels(document);
        })();
        </script>
        <?php endif; ?>

        <?php if ($showCorreoConfig): ?>
        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Del buzón a tickets</h4>
                <?php echo crm_config_ui_tooltip('Ingiere correo entrante y lo convierte en tickets operativos. Ajusta buzón, seguridad y volumen por ciclo.'); ?>
            </div>
            <div>
                <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="imap_enabled" value="1" <?php echo ((string) ($settings['imap_enabled'] ?? '0')) === '1' ? 'checked' : ''; ?>>
                    Activar ingestión de correo entrante a tickets
                </label>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Host IMAP</label>
                    <input type="text" name="imap_host" value="<?php echo s((string) ($settings['imap_host'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Puerto</label>
                    <input type="number" min="1" max="65535" name="imap_port" value="<?php echo s((string) ($settings['imap_port'] !== '' ? $settings['imap_port'] : '993')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Cifrado</label>
                    <select name="imap_encryption" data-core-select data-core-select-search="false" data-core-select-placeholder="Cifrado IMAP" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="none" <?php echo ((string) ($settings['imap_encryption'] ?? 'ssl')) === 'none' ? 'selected' : ''; ?>>Sin cifrado</option>
                        <option value="ssl" <?php echo ((string) ($settings['imap_encryption'] ?? 'ssl')) === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                        <option value="tls" <?php echo ((string) ($settings['imap_encryption'] ?? 'ssl')) === 'tls' ? 'selected' : ''; ?>>TLS</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Validar el certificado del servidor</label>
                    <select name="imap_validate_cert" data-core-select data-core-select-search="false" data-core-select-placeholder="Validar certificado" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="1" <?php echo ((string) ($settings['imap_validate_cert'] ?? '1')) === '1' ? 'selected' : ''; ?>>Sí</option>
                        <option value="0" <?php echo ((string) ($settings['imap_validate_cert'] ?? '1')) === '0' ? 'selected' : ''; ?>>No (solo pruebas)</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Usuario IMAP</label>
                    <input type="text" name="imap_username" value="<?php echo s((string) ($settings['imap_username'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Contraseña IMAP</label>
                    <input type="password" name="imap_password" placeholder="<?php echo ((string) ($settings['imap_password'] ?? '')) !== '' ? '•••••••• (dejar vacío para conservar)' : 'Contraseña'; ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Carpeta</label>
                    <input type="text" name="imap_mailbox" value="<?php echo s((string) ($settings['imap_mailbox'] !== '' ? $settings['imap_mailbox'] : 'INBOX')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Intervalo sondeo (min)</label>
                    <input type="number" min="1" max="120" name="imap_poll_minutes" value="<?php echo s((string) ($settings['imap_poll_minutes'] !== '' ? $settings['imap_poll_minutes'] : '5')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Departamento ticket</label>
                    <input type="text" name="imap_ticket_department" value="<?php echo s((string) ($settings['imap_ticket_department'] !== '' ? $settings['imap_ticket_department'] : 'Soporte')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Prioridad ticket</label>
                    <select name="imap_ticket_priority" data-core-select data-core-select-search="false" data-core-select-placeholder="Prioridad ticket" class="<?php echo ui_field_classes('select'); ?>">
                        <?php $imapPriority = strtolower((string) ($settings['imap_ticket_priority'] ?? 'normal')); ?>
                        <option value="low" <?php echo $imapPriority === 'low' ? 'selected' : ''; ?>>Baja</option>
                        <option value="normal" <?php echo $imapPriority === 'normal' ? 'selected' : ''; ?>>Normal</option>
                        <option value="high" <?php echo $imapPriority === 'high' ? 'selected' : ''; ?>>Alta</option>
                        <option value="urgent" <?php echo $imapPriority === 'urgent' ? 'selected' : ''; ?>>Urgente</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Responsable IMAP por defecto<?php echo crm_config_ui_tooltip('El CRM intenta primero reutilizar el último responsable activo detectado en tickets, interacciones, tareas o notas del cliente. Si no encuentra nadie, usa esta alternativa.'); ?></label>
                    <select name="imap_default_owner_user_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Resolver desde histórico o elegir usuario" class="<?php echo ui_field_classes('select'); ?>">
                        <?php $imapDefaultOwnerUserId = max(0, (int) ($settings['imap_default_owner_user_id'] ?? 0)); ?>
                        <option value="0" <?php echo $imapDefaultOwnerUserId === 0 ? 'selected' : ''; ?>>Sin fallback fijo</option>
                        <?php foreach ($imapAssignableUsers as $imapUser): ?>
                            <?php $imapUserId = (int) ($imapUser['id'] ?? 0); ?>
                            <?php if ($imapUserId <= 0) { continue; } ?>
                            <?php $imapUserLabel = trim((string) ($imapUser['name'] ?? '')) !== '' ? (string) $imapUser['name'] : ('Usuario #' . $imapUserId); ?>
                            <?php $imapUserEmail = trim((string) ($imapUser['email'] ?? '')); ?>
                            <option value="<?php echo $imapUserId; ?>" <?php echo $imapDefaultOwnerUserId === $imapUserId ? 'selected' : ''; ?>>
                                <?php echo s($imapUserEmail !== '' ? ($imapUserLabel . ' · ' . $imapUserEmail) : $imapUserLabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Reglas de responsable IMAP (JSON)<?php echo crm_config_ui_tooltip('Sirve para asignar automáticamente el responsable de tickets entrantes antes de aplicar el histórico del CRM. Cada regla se evalúa en orden y la primera coincidencia válida gana.'); ?></label>
                    <div class="mb-3 rounded-2xl border border-secondary/10 bg-neutral px-4 py-4 space-y-3">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                            <div class="space-y-1">
                                <p class="text-sm font-semibold text-primary">Guía rápida del formato</p>
                                <p class="text-xs text-secondary">Usa un array JSON. Cada bloque define una condición y el `owner_user_id` que debe recibir el correo.</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ($imapOwnerRulePresets as $imapPresetKey => $imapPreset): ?>
                                    <button
                                        type="button"
                                        data-imap-rules-demo-apply="1"
                                        data-imap-rules-demo-target="imap_owner_rules_json"
                                        data-imap-rules-demo-preset="<?php echo s((string) $imapPresetKey); ?>"
                                        class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                    ><?php echo s((string) ($imapPreset['label'] ?? $imapPresetKey)); ?></button>
                                <?php endforeach; ?>
                                <button
                                    type="button"
                                    data-imap-rules-demo-apply="1"
                                    data-imap-rules-demo-target="imap_owner_rules_json"
                                    data-imap-rules-demo-preset="general"
                                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                                >Demo general</button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 text-xs">
                            <?php foreach ($imapOwnerRulePresets as $imapPresetKey => $imapPreset): ?>
                                <div class="rounded-2xl border border-secondary/10 bg-surface/70 px-3 py-3 space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="label-mono text-[10px] text-secondary uppercase"><?php echo s((string) ($imapPreset['label'] ?? $imapPresetKey)); ?></p>
                                        <button
                                            type="button"
                                            data-imap-rules-demo-apply="1"
                                            data-imap-rules-demo-target="imap_owner_rules_json"
                                            data-imap-rules-demo-preset="<?php echo s((string) $imapPresetKey); ?>"
                                            class="text-[11px] text-primary"
                                        >Usar</button>
                                    </div>
                                    <p class="text-secondary"><?php echo s((string) ($imapPreset['description'] ?? '')); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 text-xs text-secondary">
                            <div class="rounded-2xl border border-secondary/10 bg-surface/70 px-3 py-3">
                                <p class="label-mono text-[10px] text-secondary uppercase mb-2">Campo</p>
                                <p>`department`</p>
                                <p>`from_email`</p>
                                <p>`from_domain`</p>
                                <p>`subject_contains`</p>
                                <p>`client_id`</p>
                            </div>
                            <div class="rounded-2xl border border-secondary/10 bg-surface/70 px-3 py-3">
                                <p class="label-mono text-[10px] text-secondary uppercase mb-2">Uso</p>
                                <p>Departamento de destino</p>
                                <p>Correo exacto del remitente</p>
                                <p>Dominio del remitente</p>
                                <p>Texto presente en el asunto</p>
                                <p>Cliente CRM concreto</p>
                            </div>
                            <div class="rounded-2xl border border-secondary/10 bg-surface/70 px-3 py-3">
                                <p class="label-mono text-[10px] text-secondary uppercase mb-2">Importante</p>
                                <p>Siempre incluye `owner_user_id`.</p>
                                <p>La primera regla que encaja se aplica.</p>
                                <p>El ID del responsable debe existir y estar activo.</p>
                            </div>
                        </div>
                        <div class="rounded-2xl border border-secondary/10 bg-surface/70 px-3 py-3">
                            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Ejemplo real</p>
                            <pre class="overflow-auto text-[11px] text-primary whitespace-pre-wrap font-mono"><?php echo s((string) $imapOwnerRulesDemo); ?></pre>
                        </div>
                    </div>
                    <textarea id="imap_owner_rules_json" name="imap_owner_rules_json" rows="7" placeholder='[{"from_domain":"acme.com","owner_user_id":7}]' class="<?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?> text-xs"><?php echo s((string) ($settings['imap_owner_rules_json'] ?? '')); ?></textarea>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Marcar como leído al ingerir</label>
                    <select name="imap_mark_seen" data-core-select data-core-select-search="false" data-core-select-placeholder="Marcar leído" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="1" <?php echo ((string) ($settings['imap_mark_seen'] ?? '1')) === '1' ? 'selected' : ''; ?>>Sí</option>
                        <option value="0" <?php echo ((string) ($settings['imap_mark_seen'] ?? '1')) === '0' ? 'selected' : ''; ?>>No</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Máx. correos por ciclo</label>
                    <input type="number" min="1" max="200" name="imap_max_per_run" value="<?php echo s((string) ($settings['imap_max_per_run'] !== '' ? $settings['imap_max_per_run'] : '25')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
            </div>
            <div class="flex justify-end">
                <?php if ($canManageGeneralConfig): ?>
                    <button type="submit" name="imap_test" value="1" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Probar IMAP</button>
                <?php endif; ?>
            </div>
        </section>
        <script>
        (function () {
            if (window.__crmImapRulesDemoBound) {
                return;
            }
            window.__crmImapRulesDemoBound = true;

            document.addEventListener('click', function (event) {
                var trigger = event.target instanceof Element ? event.target.closest('[data-imap-rules-demo-apply="1"]') : null;
                if (!trigger) {
                    return;
                }
                var targetId = String(trigger.getAttribute('data-imap-rules-demo-target') || '').trim();
                if (!targetId) {
                    return;
                }
                var textarea = document.getElementById(targetId);
                if (!(textarea instanceof HTMLTextAreaElement)) {
                    return;
                }
                var presetKey = String(trigger.getAttribute('data-imap-rules-demo-preset') || 'general').trim();
                var presetMap = <?php echo json_encode(array_map(static fn(array $preset): string => (string) ($preset['json'] ?? ''), $imapOwnerRulePresets), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                textarea.value = presetMap[presetKey] || <?php echo json_encode((string) $imapOwnerRulesDemo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
                textarea.focus();
            });
        })();
        </script>
        <?php endif; ?>

        <?php if ($showGeneralSections): ?>
        <section class="border border-secondary/10 rounded-[1.5rem] p-5 space-y-4 bg-surface/70">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Firma pública de contratos</h4>
                <?php echo crm_config_ui_tooltip('Refuerza la firma externa con límites de intentos y ventanas de abuso por IP y token.'); ?>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Máximo intentos fallidos por enlace</label>
                    <input type="number" min="1" max="20" name="contracts_sign_max_failed_attempts" value="<?php echo s((string) ($settings['contracts_sign_max_failed_attempts'] ?? '5')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Ventana del límite (segundos)</label>
                    <input type="number" min="60" max="3600" name="contracts_sign_rate_window_seconds" value="<?php echo s((string) ($settings['contracts_sign_rate_window_seconds'] ?? '300')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">GET por IP en ventana</label>
                    <input type="number" min="10" max="1000" name="contracts_sign_rate_get_ip" value="<?php echo s((string) ($settings['contracts_sign_rate_get_ip'] ?? '80')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Lecturas por token en la ventana</label>
                    <input type="number" min="5" max="400" name="contracts_sign_rate_get_token" value="<?php echo s((string) ($settings['contracts_sign_rate_get_token'] ?? '40')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Firmas por token en la ventana</label>
                    <input type="number" min="2" max="100" name="contracts_sign_rate_post_token" value="<?php echo s((string) ($settings['contracts_sign_rate_post_token'] ?? '8')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
            </div>
        </section>
        <?php endif; ?>

        <div class="flex justify-end">
            <?php if ($canManageGeneralConfig): ?>
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar ajustes</button>
            <?php else: ?>
                <p class="text-sm text-secondary">Necesitas el permiso `configuracion_general.gestionar` para guardar o probar esta configuración.</p>
            <?php endif; ?>
        </div>
    </form>
    </div>
</div>

<script>
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
    if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
        window.CoreFilePond.mount(document);
    }
})();
</script>
