<?php

declare(strict_types=1);

/**
 * Contrato estático: las notificaciones operativas no dependen de que cada
 * módulo implemente su propio SMTP. Deben atravesar helpers.php y el
 * transporte directo auditado.
 */
function notification_email_contract_assert(bool $condition, string $message): void
{
    if ($condition) {
        return;
    }

    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__);
$helpers = (string) file_get_contents($root . '/helpers.php');
$job = (string) file_get_contents($root . '/src/Jobs/SendQueuedEmailJob.php');
$coreChat = (string) file_get_contents($root . '/actions/corechat/_common.php');

notification_email_contract_assert(
    str_contains($helpers, 'function app_notification_send_email_delivery'),
    'helpers.php debe exponer el canal común de email para notificaciones.'
);
notification_email_contract_assert(
    str_contains($helpers, 'app_notification_send_email_delivery($pdo, $notificationId'),
    'app_notify debe delegar el email al canal común.'
);
notification_email_contract_assert(
    str_contains($helpers, 'app_notification_record_email_delivery') && str_contains($helpers, "'sending', \$source"),
    'la notificación-email debe registrar su estado antes del envío directo.'
);
notification_email_contract_assert(
    str_contains($helpers, "app_notification_update_email_delivery(\$pdo, \$deliveryId, 'accepted'") && str_contains($helpers, "app_notification_update_email_delivery(\$pdo, \$deliveryId, 'failed'"),
    'el envío directo debe persistir un resultado de entrega terminal.'
);
notification_email_contract_assert(
    str_contains($job, "status = 'accepted'") && str_contains($job, "status = 'retrying'"),
    'el worker legado debe poder terminar los jobs históricos pendientes.'
);
notification_email_contract_assert(
    str_contains($coreChat, 'smtp_mailer_transactional_send('),
    'CoreChat debe usar el transporte SMTP transaccional.'
);

echo "outbound_notification_email_contract_test: OK\n";
