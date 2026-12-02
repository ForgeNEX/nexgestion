<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/helpers.php';

if (app_notification_delivery_includes_email([])) {
    throw new RuntimeException('La entrega por defecto no puede enviar correo.');
}
if (!app_notification_delivery_includes_email(['delivery' => 'urgent'])) {
    throw new RuntimeException('La entrega urgente debe incluir correo.');
}
if (app_notification_delivery_includes_email(['delivery' => 'urgent', 'skip_email' => true])) {
    throw new RuntimeException('skip_email debe prevalecer sobre la urgencia.');
}
if ((app_notification_normalize_meta(['delivery' => 'unknown'])['delivery'] ?? '') !== 'in_app') {
    throw new RuntimeException('Un nivel desconocido debe degradarse a in_app.');
}

$helpers = (string) file_get_contents(dirname(__DIR__) . '/helpers.php');
if (!str_contains($helpers, "smtp_mailer_transactional_send(")) {
    throw new RuntimeException('La entrega urgente debe usar el SMTP transaccional directo.');
}
if (!str_contains($helpers, "'SMTP no disponible o incompleto.'")) {
    throw new RuntimeException('La entrega urgente debe dejar traza fallida si SMTP no está disponible.');
}
if (!str_contains($helpers, "app_notification_update_email_delivery(\$pdo, \$deliveryId, 'failed', \$e->getMessage())")) {
    throw new RuntimeException('Una excepción posterior al registro de entrega debe cerrar el estado como failed.');
}
if (app_notification_email_summary_rows([
    'email_summary_rows' => [['label' => 'Cliente', 'value' => '<script>no</script>']],
]) !== [['label' => 'Cliente', 'value' => '<script>no</script>']]) {
    throw new RuntimeException('El contexto urgente debe conservar datos como texto para que el renderer los escape.');
}
if (app_notification_email_detail(['email_detail' => '  detalle  ']) !== 'detalle') {
    throw new RuntimeException('El detalle urgente debe normalizarse antes de renderizarse.');
}

echo "notification_delivery_contract_test: OK\n";
