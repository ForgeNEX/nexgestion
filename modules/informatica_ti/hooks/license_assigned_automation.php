<?php
declare(strict_types=1);

return static function (mixed $payload): void {
    if (!function_exists('app_module_automation')) {
        return;
    }
    if (!is_array($payload)) {
        return;
    }

    $clientId = (int) ($payload['client_id'] ?? 0);
    $clientName = trim((string) ($payload['client_name'] ?? ''));
    $licenseName = trim((string) ($payload['license_name'] ?? 'Licencia'));
    $expiresAt = trim((string) ($payload['expires_at'] ?? ''));
    $assignedBy = (int) ($payload['created_by_user_id'] ?? 0);
    $recordId = (int) ($payload['client_license_id'] ?? 0);

    $actions = [];
    $actions[] = [
        'type' => 'notify_bell',
        'user_id' => $assignedBy,
        'notify_type' => 'success',
        'message' => 'Licencia "{{license_name}}" asignada a {{client_name}}.',
        'href' => 'router.php?view=it_licencias',
        'source' => 'informatica_ti',
    ];

    if ($clientId > 0 && $expiresAt !== '') {
        $taskTitle = 'Revisar vencimiento licencia: ' . $licenseName;
        $taskDescription = 'Cliente: ' . ($clientName !== '' ? $clientName : ('#' . $clientId)) . "\n" .
            'Vencimiento: ' . $expiresAt . "\n" .
            'Origen: IT Licencias';

        $actions[] = [
            'type' => 'create_task',
            'title' => $taskTitle,
            'description' => $taskDescription,
            'status' => 'por_hacer',
            'priority' => 'media',
            'due_at' => $expiresAt,
            'client_id' => $clientId,
            'created_by_user_id' => $assignedBy,
            'source_type' => 'automation_it_license_followup',
            'source_id' => $recordId,
            'existing_task_policy' => 'escalate',
            'escalation_due_minutes' => 1440,
        ];

        $actions[] = [
            'type' => 'create_note',
            'title' => 'Seguimiento licencia: ' . $licenseName,
            'content' => 'Se registró licencia con vencimiento el ' . $expiresAt . '.',
            'category' => 'IT',
            'client_id' => $clientId,
            'created_by_user_id' => $assignedBy,
            'source_module' => 'informatica_ti',
            'source_ref' => $recordId > 0 ? ('client_license:' . $recordId) : 'client_license',
            'automation_key' => $recordId > 0 ? ('it:license:' . $recordId . ':assigned') : '',
        ];

        $actions[] = [
            'type' => 'create_calendar_event',
            'event_type' => 'reminder',
            'title' => 'Vence licencia: ' . $licenseName,
            'description' => 'Cliente: ' . ($clientName !== '' ? $clientName : ('#' . $clientId)),
            'start_at' => $expiresAt . ' 09:00:00',
            'end_at' => $expiresAt . ' 09:30:00',
            'color' => 'amber',
            'status' => 'active',
            'context' => 'client',
            'context_id' => $clientId,
            'client_id' => $clientId,
            'owner_user_id' => $assignedBy,
            'automation_key' => $recordId > 0 ? ('it:license:' . $recordId . ':expiry') : '',
        ];
    }

    app_module_automation()->executeActions($actions, [
        'client_id' => $clientId,
        'client_name' => $clientName,
        'license_name' => $licenseName,
        'expires_at' => $expiresAt,
    ]);
};
