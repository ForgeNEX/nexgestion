<?php
declare(strict_types=1);

function transactional_mail_routing_assert(bool $condition, string $message): void
{
    if ($condition) {
        return;
    }

    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__);
$invitations = (string) file_get_contents($root . '/src/Auth/invitations.php');
$activityNotifications = (string) file_get_contents($root . '/src/Notifications/core_activity_notifications.php');
$notificationContract = (string) file_get_contents($root . '/docs/notification-delivery-contract.md');

transactional_mail_routing_assert(
    str_contains($invitations, 'SELECT id, name, client_type, lifecycle_stage FROM clients') && !str_contains($invitations, 'Ya existe un cliente con ese email.'),
    'Una invitación de cliente existente debe reutilizar su cuenta en lugar de rechazarla.'
);
transactional_mail_routing_assert(
    str_contains($activityNotifications, "string \$delivery = 'urgent'") && str_contains($activityNotifications, "'delivery' => \$delivery"),
    'Los avisos operativos multiusuario deben solicitar entrega urgente por defecto y permitir in_app explícito.'
);
transactional_mail_routing_assert(
    str_contains($notificationContract, 'no depende de cron, workers ni colas'),
    'El contrato debe documentar el transporte transaccional directo.'
);

echo "transactional_mail_routing_contract_test: OK\n";
