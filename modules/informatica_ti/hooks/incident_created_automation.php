<?php
declare(strict_types=1);

return static function (mixed $payload): void {
    if (!function_exists('app_module_automation') || !is_array($payload)) {
        return;
    }

    $clientId = (int) ($payload['client_id'] ?? 0);
    $clientName = trim((string) ($payload['client_name'] ?? ''));
    $incidentId = (int) ($payload['incident_id'] ?? 0);
    $title = trim((string) ($payload['title'] ?? 'Incidencia IT'));
    $priority = trim((string) ($payload['priority'] ?? 'media'));
    $slaTargetAt = trim((string) ($payload['sla_target_at'] ?? ''));
    $isHigh = in_array($priority, ['alta', 'critica'], true);

    $actions = [
        [
            'type' => 'notify_bell',
            'notify_type' => $isHigh ? 'warning' : 'info',
            'message' => 'Nueva incidencia IT: {{incident_title}} ({{client_name}}).',
            'href' => 'router.php?view=it_mantenimiento',
            'source' => 'informatica_ti',
        ],
        [
            'type' => 'create_note',
            'title' => 'Incidencia IT: ' . $title,
            'content' => 'Prioridad: ' . $priority . ($slaTargetAt !== '' ? (' | SLA: ' . $slaTargetAt) : ''),
            'category' => 'IT',
            'client_id' => $clientId > 0 ? $clientId : null,
            'source_module' => 'informatica_ti',
            'source_ref' => $incidentId > 0 ? ('incident:' . $incidentId) : 'incident',
            'automation_key' => $incidentId > 0 ? ('it:incident:' . $incidentId . ':created') : '',
        ],
    ];

    if ($slaTargetAt !== '' && $clientId > 0) {
        $actions[] = [
            'type' => 'create_task',
            'title' => 'Seguimiento incidencia IT: ' . $title,
            'description' => 'Control de SLA para incidencia IT.',
            'status' => 'por_hacer',
            'priority' => $isHigh ? 'alta' : 'media',
            'due_at' => substr($slaTargetAt, 0, 10),
            'client_id' => $clientId,
            'source_type' => 'automation_it_incident_sla_followup',
            'source_id' => $incidentId,
            'existing_task_policy' => 'escalate',
            'escalation_due_minutes' => 1440,
        ];
    }

    app_module_automation()->executeActions($actions, [
        'client_id' => $clientId,
        'client_name' => $clientName,
        'incident_title' => $title,
        'priority' => $priority,
        'sla_target_at' => $slaTargetAt,
    ]);
};
