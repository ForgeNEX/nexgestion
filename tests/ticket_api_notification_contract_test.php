<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$resource = (string) file_get_contents($root . '/api/resources/TicketsResource.php');
$notifications = (string) file_get_contents($root . '/src/Tickets/ticket_notifications.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($resource, "tickets_notify_new_from_client(\$this->pdo, \$ticketId, \$subject, \$name, \$email);"), 'La API debe invocar la notificación tras crear el ticket.');
$assert(str_contains($resource, 'La API creó el ticket pero falló su notificación.'), 'La API no debe silenciar fallos de notificación.');
$assert(str_contains($notifications, "NOT IN ('inactive', 'inactivo')"), 'Los usuarios inactivos deben excluirse con ambos estados soportados.');
$assert(str_contains($notifications, 'Iniciando notificaciones de nuevo ticket.'), 'El flujo debe dejar una traza de inicio.');
$assert(str_contains($notifications, 'tickets_notification_staff_recipients'), 'El ticket debe resolver administradores, responsable y staff del cliente.');
$assert(str_contains($notifications, 'tickets_notification_email_context'), 'El ticket debe aportar un contexto útil al correo urgente.');
$assert(str_contains($notifications, "'email_detail_label' => 'Último mensaje del cliente'"), 'El correo de ticket debe incluir el último mensaje como detalle seguro.');
$assert(str_contains($notifications, "'delivery' => 'urgent'"), 'Los avisos accionables de ticket deben solicitar correo directo al core.');
$assert(str_contains($notifications, 'No se pudo notificar a un integrante por nuevo ticket.'), 'Un destinatario fallido debe quedar aislado y trazado.');
$assert(str_contains($notifications, 'No se pudo enviar el acuse de nuevo ticket al cliente.'), 'El acuse al cliente debe quedar aislado y trazado.');

echo "ticket_api_notification_contract_test: OK\n";
