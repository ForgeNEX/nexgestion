<?php

declare(strict_types=1);

function direct_transactional_mail_assert(bool $condition, string $message): void
{
    if ($condition) {
        return;
    }

    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__);
$formLink = (string) file_get_contents($root . '/actions/formularios/send_public_link_email.php');
$smtp = (string) file_get_contents($root . '/src/Mail/smtp_mailer.php');

direct_transactional_mail_assert(
    str_contains($formLink, 'smtp_mailer_transactional_send(') && !str_contains($formLink, 'campaign_mailer_send('),
    'Un enlace público de formulario es transaccional y no puede usar el mailer de campañas.'
);
direct_transactional_mail_assert(
    str_contains($smtp, "CRM_SMTP_CONNECT_TIMEOUT_SECONDS', 5") && str_contains($smtp, "CRM_SMTP_COMMAND_TIMEOUT_SECONDS', 5"),
    'SMTP directo debe tener timeouts de conexión y comando acotados y configurables.'
);

echo "direct_transactional_mail_contract_test: OK\n";
