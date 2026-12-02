<?php
declare(strict_types=1);

use App\Automation\ModuleLifecycleCollector;
return static function (mixed $collector, mixed $runtime = null): void {
    if (!$collector instanceof ModuleLifecycleCollector) {
        return;
    }
    if (!isset($GLOBALS['pdo']) || !($GLOBALS['pdo'] instanceof PDO)) {
        return;
    }
    /** @var PDO $pdo */
    $pdo = $GLOBALS['pdo'];

    $limit = 200;
    $today = new DateTimeImmutable('today');
    if (is_array($runtime) && isset($runtime['limit'])) {
        $limit = max(1, (int) $runtime['limit']);
    }

    try {
        $warningStmt = $pdo->query('SELECT warning_days FROM recurrent_service_settings ORDER BY id ASC LIMIT 1');
        $warningDays = (int) ($warningStmt ? $warningStmt->fetchColumn() : 30);
        if ($warningDays <= 0) {
            $warningDays = 30;
        }

        $stmt = $pdo->prepare('
            SELECT s.id, s.client_id, s.service_name, s.expires_at, s.status, s.created_by, c.name AS client_name, c.email AS client_email
            FROM recurrent_services s
            INNER JOIN clients c ON c.id = s.client_id
            WHERE s.status = :status
              AND s.expires_at IS NOT NULL
            ORDER BY s.expires_at ASC
            LIMIT ' . max(1, $limit)
        );
        $stmt->execute([':status' => 'activo']);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $serviceId = (int) ($row['id'] ?? 0);
            $clientId = (int) ($row['client_id'] ?? 0);
            $serviceName = (string) ($row['service_name'] ?? 'Servicio');
            $clientName = (string) ($row['client_name'] ?? '');
            $clientEmail = strtolower(trim((string) ($row['client_email'] ?? '')));
            $expiresAt = (string) ($row['expires_at'] ?? '');
            $ownerId = (int) ($row['created_by'] ?? 0);
            if ($serviceId <= 0 || trim($expiresAt) === '') {
                continue;
            }
            $expiryDate = DateTimeImmutable::createFromFormat('Y-m-d', substr($expiresAt, 0, 10));
            if (!$expiryDate instanceof DateTimeImmutable) {
                continue;
            }
            $warningDate = $expiryDate->modify('-' . $warningDays . ' days');

            $collector->addDeadline([
                'event_key' => 'servicios_recurrentes.expiry',
                'entity_id' => $serviceId,
                'due_at' => $expiresAt,
                'context' => [
                    'service_name' => $serviceName,
                    'client_name' => $clientName,
                    'client_email' => $clientEmail,
                    'client_id' => $clientId,
                    'expires_at' => $expiresAt,
                    'warning_days' => $warningDays,
                ],
                'actions_due_today' => [
                    [
                        'type' => 'notify_bell',
                        'notify_type' => 'info',
                        'user_id' => $ownerId > 0 ? $ownerId : null,
                        'message' => 'Servicio vence hoy: {{service_name}} ({{client_name}})',
                        'href' => 'router.php?view=servicios_panel',
                        'source' => 'servicios_recurrentes.cron',
                    ],
                    [
                        'type' => 'create_task',
                        'title' => 'Renovar servicio hoy: {{service_name}}',
                        'description' => 'Cliente: {{client_name}}',
                        'status' => 'por_hacer',
                        'priority' => 'media',
                        'due_at' => '{{expires_at}}',
                        'client_id' => '{{client_id}}',
                        'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
                        'source_type' => 'automation_recurrent_service_followup',
                        'source_id' => $serviceId,
                        'existing_task_policy' => 'escalate',
                        'escalation_due_minutes' => 1440,
                    ],
                    [
                        'type' => 'send_email',
                        'to_email' => '{{client_email}}',
                        'to_name' => '{{client_name}}',
                        'subject' => '[' . APP_NAME . '] Tu servicio vence hoy: {{service_name}}',
                        'eyebrow' => 'Servicios recurrentes',
                        'title' => 'Tu servicio vence hoy',
                        'lead' => 'Te avisamos de que el servicio {{service_name}} vence hoy. Si necesitas renovar o revisar condiciones, ponte en contacto con el equipo.',
                        'cta_label' => 'Abrir portal',
                        'cta_url' => app_absolute_url('portal.php', $pdo),
                        'summary_rows' => [
                            ['label' => 'Servicio', 'value' => '{{service_name}}'],
                            ['label' => 'Cliente', 'value' => '{{client_name}}'],
                            ['label' => 'Vencimiento', 'value' => '{{expires_at}}'],
                        ],
                        'footer_text' => 'Puedes acceder al portal del cliente para revisar tus servicios o abrir una solicitud de renovación.',
                        'priority' => 5,
                    ],
                ],
                'actions_overdue' => [
                    [
                        'type' => 'notify_bell',
                        'notify_type' => 'warning',
                        'user_id' => $ownerId > 0 ? $ownerId : null,
                        'message' => 'Servicio vencido: {{service_name}} ({{client_name}})',
                        'href' => 'router.php?view=servicios_panel',
                        'source' => 'servicios_recurrentes.cron',
                    ],
                    [
                        'type' => 'create_task',
                        'title' => 'Servicio vencido: {{service_name}}',
                        'description' => 'Cliente: {{client_name}}',
                        'status' => 'por_hacer',
                        'priority' => 'alta',
                        'due_at' => '{{expires_at}}',
                        'client_id' => '{{client_id}}',
                        'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
                        'source_type' => 'automation_recurrent_service_followup',
                        'source_id' => $serviceId,
                        'existing_task_policy' => 'escalate',
                        'escalation_due_minutes' => 1440,
                    ],
                    [
                        'type' => 'send_email',
                        'to_email' => '{{client_email}}',
                        'to_name' => '{{client_name}}',
                        'subject' => '[' . APP_NAME . '] Tu servicio ha vencido: {{service_name}}',
                        'eyebrow' => 'Servicios recurrentes',
                        'title' => 'Servicio vencido',
                        'lead' => 'El servicio {{service_name}} ya ha superado su fecha de vencimiento. Contacta con el equipo para renovarlo cuanto antes.',
                        'cta_label' => 'Acceder al portal',
                        'cta_url' => app_absolute_url('portal.php', $pdo),
                        'summary_rows' => [
                            ['label' => 'Servicio', 'value' => '{{service_name}}'],
                            ['label' => 'Cliente', 'value' => '{{client_name}}'],
                            ['label' => 'Vencimiento', 'value' => '{{expires_at}}'],
                        ],
                        'footer_text' => 'Si el servicio ya se renovó por otro canal, ignora este mensaje.',
                        'priority' => 4,
                    ],
                ],
            ]);

            if ($warningDate >= $today) {
                $collector->addDeadline([
                    'event_key' => 'servicios_recurrentes.warning',
                    'entity_id' => $serviceId,
                    'due_at' => $warningDate->format('Y-m-d'),
                    'context' => [
                        'service_name' => $serviceName,
                        'client_name' => $clientName,
                        'client_email' => $clientEmail,
                        'client_id' => $clientId,
                        'expires_at' => $expiresAt,
                        'warning_days' => $warningDays,
                    ],
                    'actions_due_today' => [
                        [
                            'type' => 'notify_bell',
                            'notify_type' => 'warning',
                            'user_id' => $ownerId > 0 ? $ownerId : null,
                            'message' => 'Servicio próximo a vencer en {{warning_days}}d: {{service_name}} ({{client_name}})',
                            'href' => 'router.php?view=servicios_panel&status=por_vencer',
                            'source' => 'servicios_recurrentes.cron',
                        ],
                        [
                            'type' => 'create_task',
                            'title' => 'Revisar renovación: {{service_name}}',
                            'description' => 'Cliente: {{client_name}} | Vence: {{expires_at}}',
                            'status' => 'por_hacer',
                            'priority' => 'media',
                            'due_at' => '{{expires_at}}',
                            'client_id' => '{{client_id}}',
                            'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
                            'source_type' => 'automation_recurrent_service_followup',
                            'source_id' => $serviceId,
                            'existing_task_policy' => 'escalate',
                            'escalation_due_minutes' => 1440,
                        ],
                        [
                            'type' => 'send_email',
                            'to_email' => '{{client_email}}',
                            'to_name' => '{{client_name}}',
                            'subject' => '[' . APP_NAME . '] Recordatorio: {{service_name}} vence en {{warning_days}} días',
                            'eyebrow' => 'Servicios recurrentes',
                            'title' => 'Recordatorio de renovación',
                            'lead' => 'Tu servicio {{service_name}} vencerá dentro de {{warning_days}} días. Te recomendamos revisarlo con tiempo.',
                            'cta_label' => 'Ver mis servicios',
                            'cta_url' => app_absolute_url('portal.php', $pdo),
                            'summary_rows' => [
                                ['label' => 'Servicio', 'value' => '{{service_name}}'],
                                ['label' => 'Cliente', 'value' => '{{client_name}}'],
                                ['label' => 'Vencimiento', 'value' => '{{expires_at}}'],
                            ],
                            'footer_text' => 'Si ya has gestionado la renovación, no hace falta hacer nada más.',
                            'priority' => 6,
                        ],
                    ],
                    'actions_overdue' => [],
                ]);
            }
        }
    } catch (Throwable $e) {
        error_log('Servicios recurrentes lifecycle collect error: ' . $e->getMessage());
    }
};
