<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/companion.php';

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

    try {
        it_companion_maintenance_tick($pdo);
    } catch (Throwable $e) {
        error_log('IT lifecycle collect companion maintenance error: ' . $e->getMessage());
    }

    $limit = 200;
    if (is_array($runtime) && isset($runtime['limit'])) {
        $limit = max(1, (int) $runtime['limit']);
    }

    try {
        $stmt = $pdo->prepare('
            SELECT l.id, l.client_id, l.expires_at, l.created_by, c.name AS client_name, cat.software_name
            FROM mod_it_client_licenses l
            INNER JOIN clients c ON c.id = l.client_id
            INNER JOIN mod_it_license_catalog cat ON cat.id = l.catalog_id
            WHERE l.status = :status
              AND l.expires_at IS NOT NULL
            ORDER BY l.expires_at ASC
            LIMIT ' . max(1, $limit)
        );
        $stmt->execute([':status' => 'activa']);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $licenseId = (int) ($row['id'] ?? 0);
            $clientId = (int) ($row['client_id'] ?? 0);
            $clientName = (string) ($row['client_name'] ?? '');
            $licenseName = (string) ($row['software_name'] ?? 'Licencia');
            $expiresAt = (string) ($row['expires_at'] ?? '');
            $ownerId = (int) ($row['created_by'] ?? 0);
            if ($licenseId <= 0 || trim($expiresAt) === '') {
                continue;
            }
            $collector->addDeadline([
                'event_key' => 'it.license.expiry',
                'entity_id' => $licenseId,
                'due_at' => $expiresAt,
                'context' => [
                    'client_id' => $clientId,
                    'client_name' => $clientName,
                    'license_name' => $licenseName,
                    'expires_at' => $expiresAt,
                ],
                'actions_due_today' => [
                    [
                        'type' => 'notify_bell',
                        'notify_type' => 'info',
                        'user_id' => $ownerId > 0 ? $ownerId : null,
                        'message' => 'Licencia vence hoy: {{license_name}} ({{client_name}})',
                        'href' => 'router.php?view=it_licencias',
                        'source' => 'informatica_ti.cron',
                    ],
                    [
                        'type' => 'create_task',
                        'title' => 'Licencia vence hoy: {{license_name}}',
                        'description' => 'Cliente: {{client_name}}',
                        'status' => 'por_hacer',
                        'priority' => 'media',
                        'due_at' => '{{expires_at}}',
                        'client_id' => $clientId > 0 ? $clientId : null,
                        'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
                        'source_type' => 'automation_it_license_followup',
                        'source_id' => $licenseId,
                        'existing_task_policy' => 'escalate',
                        'escalation_due_minutes' => 1440,
                    ],
                ],
                'actions_overdue' => [
                    [
                        'type' => 'notify_bell',
                        'notify_type' => 'warning',
                        'user_id' => $ownerId > 0 ? $ownerId : null,
                        'message' => 'Licencia vencida: {{license_name}} ({{client_name}})',
                        'href' => 'router.php?view=it_licencias',
                        'source' => 'informatica_ti.cron',
                    ],
                    [
                        'type' => 'create_task',
                        'title' => 'Licencia vencida: {{license_name}}',
                        'description' => 'Cliente: {{client_name}}',
                        'status' => 'por_hacer',
                        'priority' => 'alta',
                        'due_at' => '{{expires_at}}',
                        'client_id' => $clientId > 0 ? $clientId : null,
                        'created_by_user_id' => $ownerId > 0 ? $ownerId : null,
                        'source_type' => 'automation_it_license_followup',
                        'source_id' => $licenseId,
                        'existing_task_policy' => 'escalate',
                        'escalation_due_minutes' => 1440,
                    ],
                ],
            ]);
        }
    } catch (Throwable $e) {
        error_log('IT lifecycle collect licenses error: ' . $e->getMessage());
    }

    try {
        $stmt = $pdo->prepare('
            SELECT i.id, i.client_id, i.title, i.sla_target_at, i.status, c.name AS client_name
            FROM mod_it_incidents i
            INNER JOIN clients c ON c.id = i.client_id
            WHERE i.status IN (:s1, :s2)
              AND i.sla_target_at IS NOT NULL
            ORDER BY i.sla_target_at ASC
            LIMIT ' . max(1, $limit)
        );
        $stmt->execute([':s1' => 'abierta', ':s2' => 'en_progreso']);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $incidentId = (int) ($row['id'] ?? 0);
            $clientId = (int) ($row['client_id'] ?? 0);
            $clientName = (string) ($row['client_name'] ?? '');
            $title = (string) ($row['title'] ?? 'Incidencia');
            $slaTargetAt = (string) ($row['sla_target_at'] ?? '');
            if ($incidentId <= 0 || trim($slaTargetAt) === '') {
                continue;
            }
            $collector->addDeadline([
                'event_key' => 'it.incident.sla',
                'entity_id' => $incidentId,
                'due_at' => $slaTargetAt,
                'context' => [
                    'client_id' => $clientId,
                    'client_name' => $clientName,
                    'incident_title' => $title,
                    'sla_target_at' => $slaTargetAt,
                ],
                'actions_due_today' => [
                    [
                        'type' => 'notify_bell',
                        'notify_type' => 'info',
                        'message' => 'SLA vence hoy: {{incident_title}} ({{client_name}})',
                        'href' => 'router.php?view=it_mantenimiento',
                        'source' => 'informatica_ti.cron',
                    ],
                    [
                        'type' => 'create_task',
                        'title' => 'SLA vence hoy: {{incident_title}}',
                        'description' => 'Cliente: {{client_name}}',
                        'status' => 'por_hacer',
                        'priority' => 'media',
                        'due_at' => '{{sla_target_at}}',
                        'client_id' => $clientId > 0 ? $clientId : null,
                        'source_type' => 'automation_it_incident_sla_followup',
                        'source_id' => $incidentId,
                        'existing_task_policy' => 'escalate',
                        'escalation_due_minutes' => 1440,
                    ],
                ],
                'actions_overdue' => [
                    [
                        'type' => 'notify_bell',
                        'notify_type' => 'warning',
                        'message' => 'SLA vencido: {{incident_title}} ({{client_name}})',
                        'href' => 'router.php?view=it_mantenimiento',
                        'source' => 'informatica_ti.cron',
                    ],
                    [
                        'type' => 'create_task',
                        'title' => 'SLA vencido: {{incident_title}}',
                        'description' => 'Cliente: {{client_name}}',
                        'status' => 'por_hacer',
                        'priority' => 'alta',
                        'due_at' => '{{sla_target_at}}',
                        'client_id' => $clientId > 0 ? $clientId : null,
                        'source_type' => 'automation_it_incident_sla_followup',
                        'source_id' => $incidentId,
                        'existing_task_policy' => 'escalate',
                        'escalation_due_minutes' => 1440,
                    ],
                ],
            ]);
        }
    } catch (Throwable $e) {
        error_log('IT lifecycle collect incidents error: ' . $e->getMessage());
    }
};
