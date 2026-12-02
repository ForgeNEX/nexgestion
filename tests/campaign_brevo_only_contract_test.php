<?php

declare(strict_types=1);

function campaign_brevo_only_assert(bool $condition, string $message): void
{
    if ($condition) {
        return;
    }

    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__);
$mailer = (string) file_get_contents($root . '/src/Mail/campaign_mailer.php');
$job = (string) file_get_contents($root . '/src/Jobs/MailCampaignJob.php');
$providerAction = (string) file_get_contents($root . '/actions/mensajes/save_delivery_provider.php');
$dashboard = (string) file_get_contents($root . '/views/partials/campaigns_email_dashboard.php');
$dispatcher = (string) file_get_contents($root . '/actions/mensajes/_dispatch_utils.php');
$campaignEditor = (string) file_get_contents($root . '/views/mensajes.php');

campaign_brevo_only_assert(
    str_contains($mailer, "['default', 'brevo']") && str_contains($mailer, 'Las campañas solo se envían mediante Brevo.'),
    'El mailer de campañas debe rechazar SMTP y otros proveedores.'
);
campaign_brevo_only_assert(
    !str_contains($mailer, 'smtp_mailer_send('),
    'Las campañas no pueden invocar SMTP.'
);
campaign_brevo_only_assert(
    str_contains($job, "['default', 'brevo']"),
    'El job de campañas solo puede aceptar Brevo.'
);
campaign_brevo_only_assert(
    str_contains($providerAction, 'Las campañas solo admiten Brevo como proveedor de envío.'),
    'La configuración de campañas debe bloquear SMTP y otros proveedores.'
);
campaign_brevo_only_assert(
    !str_contains($mailer, 'platform_brevo') && !str_contains($mailer, 'CAMPAIGN_BREVO_DEFAULT_'),
    'Las campañas no pueden resolver ni cargar credenciales gestionadas por plataforma.'
);
campaign_brevo_only_assert(
    !str_contains($providerAction, 'platform_brevo') && !str_contains($dashboard, 'platform_brevo'),
    'La interfaz y la acción de campañas no pueden volver a ofrecer un canal gestionado por plataforma.'
);
campaign_brevo_only_assert(
    str_contains($dispatcher, 'campaign_mailer_resolve_provider') && str_contains($dispatcher, 'Configura tu proveedor de campañas antes de enviar.'),
    'El despacho debe detenerse antes de crear entregas si la cuenta del cliente no está configurada.'
);
campaign_brevo_only_assert(
    str_contains($campaignEditor, 'Configuración avanzada: eventos de entrega') && str_contains($dashboard, 'Configuración avanzada: eventos de entrega'),
    'El webhook debe estar disponible como configuración avanzada en ambas vistas de campañas.'
);
campaign_brevo_only_assert(
    str_contains($campaignEditor, "htmx:beforeRequest") && str_contains($campaignEditor, 'closeDeliveryModal'),
    'Al guardar un proveedor, el modal portado debe cerrarse antes del intercambio HTMX.'
);

echo "campaign_brevo_only_contract_test: OK\n";
