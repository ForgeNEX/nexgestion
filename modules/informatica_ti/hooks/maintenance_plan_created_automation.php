<?php
declare(strict_types=1);

return static function (mixed $payload): void {
    if (!function_exists('app_module_automation') || !is_array($payload)) {
        return;
    }

    $clientId = (int) ($payload['client_id'] ?? 0);
    $clientName = trim((string) ($payload['client_name'] ?? ''));
    $planTitle = trim((string) ($payload['plan_title'] ?? 'Plan de mantenimiento'));
    $nextRunAt = trim((string) ($payload['next_run_at'] ?? ''));
    $ownerId = (int) ($payload['owner_user_id'] ?? 0);
    $planId = (int) ($payload['plan_id'] ?? 0);

    $actions = [
        [
            'type' => 'notify_bell',
            'notify_type' => 'info',
            'user_id' => $ownerId > 0 ? $ownerId : null,
            'message' => 'Plan IT "{{plan_title}}" creado para {{client_name}}.',
            'href' => 'router.php?view=it_mantenimiento',
            'source' => 'informatica_ti',
        ],
    ];

    if ($nextRunAt !== '' && $clientId > 0) {
        $actions[] = [
            'type' => 'create_calendar_event',
            'event_type' => 'maintenance',
            'title' => 'Mantenimiento: ' . $planTitle,
            'description' => 'Cliente: ' . ($clientName !== '' ? $clientName : ('#' . $clientId)),
            'start_at' => $nextRunAt . ' 09:00:00',
            'end_at' => $nextRunAt . ' 10:00:00',
            'color' => 'indigo',
            'status' => 'active',
            'context' => 'client',
            'context_id' => $clientId,
            'client_id' => $clientId,
            'owner_user_id' => $ownerId > 0 ? $ownerId : null,
            'automation_key' => $planId > 0 ? ('it:maintenance_plan:' . $planId . ':calendar') : '',
        ];
        $actions[] = [
            'type' => 'create_note',
            'title' => 'Plan IT programado: ' . $planTitle,
            'content' => 'Próxima ejecución: ' . $nextRunAt,
            'category' => 'IT',
            'client_id' => $clientId,
            'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
            'source_module' => 'informatica_ti',
            'source_ref' => $planId > 0 ? ('maintenance_plan:' . $planId) : 'maintenance_plan',
            'automation_key' => $planId > 0 ? ('it:maintenance_plan:' . $planId . ':note') : '',
        ];
    }

    app_module_automation()->executeActions($actions, [
        'client_id' => $clientId,
        'client_name' => $clientName,
        'plan_title' => $planTitle,
        'next_run_at' => $nextRunAt,
    ]);
};
