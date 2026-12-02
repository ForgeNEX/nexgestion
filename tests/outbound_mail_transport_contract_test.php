<?php

declare(strict_types=1);

/**
 * Contrato de transporte: ningún módulo debe saltarse el SMTP configurado del
 * tenant con mail(), y los flujos operativos deben usar SMTP directo común.
 */
function outbound_mail_transport_assert(bool $condition, string $message): void
{
    if ($condition) {
        return;
    }

    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__);
$providers = (string) file_get_contents($root . '/modules/proveedores/actions/send_email.php');
$workshop = (string) file_get_contents($root . '/modules/taller_reparaciones/actions/_notify.php');
$signature = (string) file_get_contents($root . '/modules/contracts/actions/send_signature_link.php');

outbound_mail_transport_assert(
    !preg_match('/\\bmail\\s*\\(/', $providers),
    'Proveedores no puede usar mail() porque omite el SMTP y la cola del tenant.'
);
outbound_mail_transport_assert(
    str_contains($providers, 'smtp_mailer_transactional_send('),
    'Los correos de proveedores deben enviarse por SMTP directo.'
);
outbound_mail_transport_assert(
    str_contains($workshop, 'smtp_mailer_transactional_send('),
    'Las notificaciones de taller deben usar el transporte SMTP transaccional.'
);
outbound_mail_transport_assert(
    str_contains($signature, "if (!(\$mail['ok'] ?? false))"),
    'Un enlace de firma no puede devolver éxito si SMTP rechaza el envío inmediato.'
);

echo "outbound_mail_transport_contract_test: OK\n";
