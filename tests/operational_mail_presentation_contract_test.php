<?php

declare(strict_types=1);

function operational_mail_presentation_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__);
$files = [
    'src/Automation/ReminderCron.php',
    'actions/corechat/_common.php',
    'src/Triggers/TriggerEngine.php',
    'modules/taller_reparaciones/actions/_notify.php',
    'modules/proveedores/actions/send_email.php',
    'modules/contracts/actions/send_signature_link.php',
    'contracts_sign.php',
    'portal.php',
    'api/resources/PortalResource.php',
];

foreach ($files as $file) {
    $contents = (string) file_get_contents($root . '/' . $file);
    operational_mail_presentation_assert(
        str_contains($contents, 'system_mail_render('),
        $file . ' debe renderizar los correos operativos con la plantilla estándar.'
    );
}

foreach (['src/Automation/ReminderCron.php', 'actions/corechat/_common.php', 'src/Triggers/TriggerEngine.php'] as $file) {
    $contents = (string) file_get_contents($root . '/' . $file);
    operational_mail_presentation_assert(
        !str_contains($contents, 'function_exists(\'smtp_mailer_queue\')'),
        $file . ' no debe bloquear el correo directo por el runtime legado de cola.'
    );
}

echo "operational_mail_presentation_contract_test: OK\n";
