<?php
declare(strict_types=1);

return static function (mixed $payload): void {
    if (!function_exists('app_module_automation') || !is_array($payload)) {
        return;
    }

    $clientId = (int) ($payload['client_id'] ?? 0);
    $serviceName = trim((string) ($payload['service_name'] ?? 'Servicio'));
    $newExpiresAt = trim((string) ($payload['new_expires_at'] ?? ''));
    $ownerId = (int) ($payload['created_by_user_id'] ?? 0);
    $serviceId = (int) ($payload['service_id'] ?? 0);

    app_module_automation()->executeActions([
        [
            'type' => 'notify_bell',
            'notify_type' => 'success',
            'user_id' => $ownerId > 0 ? $ownerId : null,
            'message' => 'Servicio renovado: {{service_name}} (nuevo vencimiento {{new_expires_at}})',
            'href' => 'router.php?view=servicios_panel',
            'source' => 'servicios_recurrentes',
        ],
        [
            'type' => 'create_note',
            'title' => 'Servicio renovado',
            'content' => 'Servicio: {{service_name}} | Nuevo vencimiento: {{new_expires_at}}',
            'category' => 'Servicios',
            'client_id' => $clientId > 0 ? $clientId : null,
            'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
            'source_module' => 'servicios_recurrentes',
            'source_ref' => $serviceId > 0 ? ('service:' . $serviceId . ':renewed') : '',
            'automation_key' => $serviceId > 0 ? ('servicios_recurrentes:service:' . $serviceId . ':renewed') : '',
        ],
    ], [
        'service_name' => $serviceName,
        'new_expires_at' => $newExpiresAt,
        'client_id' => $clientId,
        'service_id' => $serviceId,
        'automation_event_key' => $serviceId > 0 ? ('servicios_recurrentes:service:' . $serviceId . ':renewed') : '',
    ]);
};
