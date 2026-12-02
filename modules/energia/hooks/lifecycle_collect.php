<?php
declare(strict_types=1);

use App\Automation\ModuleLifecycleCollector;

require_once __DIR__ . '/../actions/_common.php';

return static function (mixed $collector, mixed $runtime = null): void {
    if (!$collector instanceof ModuleLifecycleCollector) {
        return;
    }
    if (!isset($GLOBALS['pdo']) || !($GLOBALS['pdo'] instanceof PDO)) {
        return;
    }
    /** @var PDO $pdo */
    $pdo = $GLOBALS['pdo'];

    $settings = energia_renewal_alert_settings($pdo);
    $contractAutomationSettings = energia_contract_automation_settings($pdo);
    if (empty($settings['enabled'])) {
        return;
    }

    $limit = 200;
    if (is_array($runtime) && isset($runtime['limit'])) {
        $limit = max(1, min(1000, (int) $runtime['limit']));
    }

    try {
        $snapshot = energia_renewal_alert_snapshot($pdo, [], (int) ($settings['lead_days'] ?? 30), $limit);
        foreach (($snapshot['rows'] ?? []) as $row) {
            $contractId = (int) ($row['id'] ?? 0);
            $dueAt = trim((string) (($row['renewal']['due_date'] ?? '')));
            if ($contractId <= 0 || $dueAt === '') {
                continue;
            }

            $clientId = (int) ($row['client_id'] ?? 0);
            $ownerUserId = (int) ($row['owner_user_id'] ?? 0);
            $contractRef = trim((string) ($row['contrato_ref'] ?? ''));
            $clientName = trim((string) ($row['cliente_nombre'] ?? ''));
            $service = trim((string) ($row['servicio'] ?? ''));
            $alertLeadDays = max(0, (int) ($settings['lead_days'] ?? 30));
            $windowStartAt = $dueAt;
            if ($alertLeadDays > 0) {
                try {
                    $windowStartAt = (new DateTimeImmutable($dueAt))->modify('-' . $alertLeadDays . ' days')->format('Y-m-d');
                } catch (Throwable $e) {
                    $windowStartAt = $dueAt;
                }
            }

            $context = energia_contract_automation_context($contractId, $row, $ownerUserId, 0) + [
                'due_at' => $dueAt,
                'renewal_due_at' => $dueAt,
                'window_start_at' => $windowStartAt,
            ];

            $escalationDays = array_values(array_unique(array_filter(array_merge(
                (array) ($settings['escalation_days'] ?? []),
                [$alertLeadDays]
            ), static fn(int $days): bool => $days > 0)));
            rsort($escalationDays, SORT_NUMERIC);
            foreach ($escalationDays as $daysBeforeDue) {
                try {
                    $escalationAt = (new DateTimeImmutable($dueAt))->modify('-' . $daysBeforeDue . ' days')->format('Y-m-d');
                } catch (Throwable $e) {
                    continue;
                }
                $isFinalReminder = $daysBeforeDue <= 1;
                $isNearReminder = $daysBeforeDue <= 7;
                $message = $isFinalReminder
                    ? 'Renovación vence mañana: {{contract_ref}} ({{client_name}})'
                    : ('Renovación vence en ' . $daysBeforeDue . ' días: {{contract_ref}} ({{client_name}})');
                $actions = energia_contract_notification_actions(
                    $pdo,
                    $context,
                    $message,
                    $isNearReminder ? 'warning' : 'info',
                    $isFinalReminder ? 'urgent' : 'in_app',
                    $contractAutomationSettings
                );
                // Una única tarea se crea en el primer umbral. El resto de
                // escalones sirve para recordar, no para llenar el backlog.
                if (!empty($settings['create_task']) && $daysBeforeDue === max($escalationDays)) {
                    $actions[] = [
                        'type' => 'create_task',
                        'title' => 'Preparar renovación de {{contract_ref}}',
                        'description' => 'Cliente: {{client_name}} · Servicio: {{service}} · Vence el {{renewal_due_at}}',
                        'status' => 'por_hacer',
                        'priority' => 'media',
                        'due_at' => '{{renewal_due_at}}',
                        'client_id' => $clientId > 0 ? $clientId : null,
                        'created_by_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
                        'source_type' => 'automation_energia_contract_followup',
                        'source_id' => $contractId,
                        'existing_task_policy' => 'escalate',
                        'escalation_due_minutes' => 1440,
                    ];
                }
                $collector->addDeadline([
                    'event_key' => 'energia.contract.renewal.escalation.' . $daysBeforeDue,
                    'entity_id' => $contractId,
                    'due_at' => $escalationAt,
                    'context' => $context,
                    'actions_due_today' => $actions,
                    // Un umbral se entrega una sola vez. El cron no reenvía
                    // correos diarios si se ejecuta después de la fecha.
                    'actions_overdue' => [],
                ]);
            }

            $actionsDueToday = energia_contract_notification_actions($pdo, $context, 'Renovación vence hoy: {{contract_ref}} ({{client_name}})', 'info', 'in_app', $contractAutomationSettings);
            // El aviso crítico se emite una sola vez al transicionar a
            // Vencido. No programamos acciones overdue repetibles.
            $actionsOverdue = [];
            $expiredNow = false;
            if ((int) (($row['renewal']['days_remaining'] ?? 0)) < 0) {
                $expiredNow = energia_mark_contract_expired($pdo, $row, !empty($row['renewal_chain']['has_active_child']));
                // El cambio automático ya emite la alerta urgente una única vez;
                // no duplicamos la campana cuando el cron procesa este mismo hito.
                if ($expiredNow) {
                    $actionsOverdue = [];
                }
            }

            if (!empty($settings['create_task'])) {
                $actionsDueToday[] = [
                    'type' => 'create_task',
                    'title' => 'Renovar hoy contrato {{contract_ref}}',
                    'description' => 'Cliente: {{client_name}} · Servicio: {{service}}',
                    'status' => 'por_hacer',
                    'priority' => 'media',
                    'due_at' => '{{due_at}}',
                    'client_id' => $clientId > 0 ? $clientId : null,
                    'created_by_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
                    'source_type' => 'automation_energia_contract_followup',
                    'source_id' => $contractId,
                    'existing_task_policy' => 'escalate',
                    'escalation_due_minutes' => 1440,
                ];
            }

            $collector->addDeadline([
                'event_key' => 'energia.contract.renewal.due',
                'entity_id' => $contractId,
                'due_at' => $dueAt,
                'context' => $context,
                'actions_due_today' => $actionsDueToday,
                'actions_overdue' => $actionsOverdue,
            ]);
        }
    } catch (Throwable $e) {
        error_log('Energia lifecycle collect renewals error: ' . $e->getMessage());
    }
};
