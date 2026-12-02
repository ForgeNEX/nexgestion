<?php
declare(strict_types=1);

return static function (mixed $payload): void {
    if (!function_exists('app_module_automation') || !is_array($payload)) {
        return;
    }

    $clientId = (int) ($payload['client_id'] ?? 0);
    $clientName = trim((string) ($payload['client_name'] ?? ''));
    $serviceName = trim((string) ($payload['service_name'] ?? 'Servicio'));
    $expiresAt = trim((string) ($payload['expires_at'] ?? ''));
    $ownerId = (int) ($payload['created_by_user_id'] ?? 0);
    $serviceId = (int) ($payload['service_id'] ?? 0);

    app_module_automation()->executeActions([
        [
            'type' => 'notify_bell',
            'notify_type' => 'success',
            'user_id' => $ownerId > 0 ? $ownerId : null,
            'message' => 'Servicio creado: {{service_name}} para {{client_name}}',
            'href' => 'router.php?view=servicios_panel',
            'source' => 'servicios_recurrentes',
        ],
        [
            'type' => 'create_note',
            'title' => 'Servicio recurrente creado',
            'content' => 'Servicio: {{service_name}} | Vence: {{expires_at}}',
            'category' => 'Servicios',
            'client_id' => $clientId > 0 ? $clientId : null,
            'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
            'source_module' => 'servicios_recurrentes',
            'source_ref' => $serviceId > 0 ? ('service:' . $serviceId . ':created') : '',
            'automation_key' => $serviceId > 0 ? ('servicios_recurrentes:service:' . $serviceId . ':created') : '',
        ],
    ], [
        'client_name' => $clientName,
        'service_name' => $serviceName,
        'expires_at' => $expiresAt,
        'client_id' => $clientId,
        'service_id' => $serviceId,
        'automation_event_key' => $serviceId > 0 ? ('servicios_recurrentes:service:' . $serviceId . ':created') : '',
    ]);
};
