<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// src/Audit/audit.php - utilidades de auditoría del núcleo

function audit_request_ip(): string
{
    $candidates = [
        (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''),
        (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ];
    foreach ($candidates as $candidate) {
        $candidate = trim($candidate);
        if ($candidate === '') {
            continue;
        }
        if (str_contains($candidate, ',')) {
            $parts = explode(',', $candidate);
            $candidate = trim((string) ($parts[0] ?? ''));
        }
        if ($candidate !== '') {
            return substr($candidate, 0, 64);
        }
    }
    return '';
}

function audit_request_user_agent(): string
{
    return substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255);
}

function audit_sanitize_payload(array $payload): array
{
    $sensitive = [
        'password',
        'password_hash',
        'smtp_password',
        'imap_password',
        'ai_api_key',
        'captcha_secret_key',
        'token',
        'secret',
    ];
    $result = [];
    foreach ($payload as $key => $value) {
        $key = (string) $key;
        if ($key === '') {
            continue;
        }
        $lowerKey = strtolower($key);
        if (in_array($lowerKey, $sensitive, true)) {
            continue;
        }

        if (is_scalar($value) || $value === null) {
            $result[$key] = is_string($value) ? mb_substr($value, 0, 300) : $value;
            continue;
        }

        if (is_array($value)) {
            $result[$key] = '[array]';
            continue;
        }

        $result[$key] = '[object]';
    }
    return $result;
}

function audit_extract_resource_id(array $payload): ?string
{
    $keys = ['id', 'client_id', 'prospect_id', 'task_id', 'group_id', 'slug', 'label_id', 'endpoint_id'];
    foreach ($keys as $key) {
        if (!array_key_exists($key, $payload)) {
            continue;
        }
        $value = trim((string) $payload[$key]);
        if ($value !== '') {
            return mb_substr($value, 0, 120);
        }
    }
    return null;
}

function audit_write(PDO $pdo, array $data): void
{
    try {
        $stmt = $pdo->prepare('
            INSERT INTO core_audit_log (
                actor_type,
                actor_user_id,
                actor_client_id,
                actor_label,
                event_type,
                event_name,
                resource_type,
                resource_id,
                ip_address,
                user_agent,
                metadata,
                created_at
            ) VALUES (
                :actor_type,
                :actor_user_id,
                :actor_client_id,
                :actor_label,
                :event_type,
                :event_name,
                :resource_type,
                :resource_id,
                :ip_address,
                :user_agent,
                :metadata,
                CURRENT_TIMESTAMP
            )
        ');

        $metadata = $data['metadata'] ?? null;
        if (is_array($metadata)) {
            $metadata = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (!is_string($metadata)) {
            $metadata = null;
        }

        $stmt->execute([
            ':actor_type' => mb_substr((string) ($data['actor_type'] ?? 'system'), 0, 20),
            ':actor_user_id' => isset($data['actor_user_id']) ? (int) $data['actor_user_id'] : null,
            ':actor_client_id' => isset($data['actor_client_id']) ? (int) $data['actor_client_id'] : null,
            ':actor_label' => mb_substr((string) ($data['actor_label'] ?? ''), 0, 190),
            ':event_type' => mb_substr((string) ($data['event_type'] ?? 'general'), 0, 50),
            ':event_name' => mb_substr((string) ($data['event_name'] ?? 'event'), 0, 120),
            ':resource_type' => mb_substr((string) ($data['resource_type'] ?? ''), 0, 120),
            ':resource_id' => mb_substr((string) ($data['resource_id'] ?? ''), 0, 120),
            ':ip_address' => audit_request_ip(),
            ':user_agent' => audit_request_user_agent(),
            ':metadata' => $metadata,
        ]);
    } catch (Throwable $e) {
        error_log('Audit write error: ' . $e->getMessage());
    }
}

function audit_log_staff_login_attempt(PDO $pdo, string $email, bool $success, ?int $userId = null): void
{
    audit_write($pdo, [
        'actor_type' => 'staff',
        'actor_user_id' => $userId,
        'actor_label' => mb_substr($email, 0, 190),
        'event_type' => 'auth',
        'event_name' => $success ? 'staff.login.success' : 'staff.login.failed',
        'resource_type' => 'users',
        'resource_id' => $userId !== null ? (string) $userId : '',
        'metadata' => ['email' => mb_substr($email, 0, 190)],
    ]);
}

function audit_log_staff_logout(PDO $pdo, ?int $userId, ?string $email = null): void
{
    audit_write($pdo, [
        'actor_type' => 'staff',
        'actor_user_id' => $userId,
        'actor_label' => $email ?? '',
        'event_type' => 'auth',
        'event_name' => 'staff.logout',
        'resource_type' => 'users',
        'resource_id' => $userId !== null ? (string) $userId : '',
    ]);
}

function audit_log_staff_action(PDO $pdo, int $userId, ?int $groupId, string $view, string $action, array $payload = []): void
{
    $resourceId = audit_extract_resource_id($payload);
    audit_write($pdo, [
        'actor_type' => 'staff',
        'actor_user_id' => $userId,
        'actor_label' => mb_substr(trim((string) ($_SESSION['user_name'] ?? $_SESSION['user_email'] ?? '')), 0, 190),
        'event_type' => 'object_action',
        'event_name' => mb_substr(strtolower(trim($view . '.' . $action)), 0, 120),
        'resource_type' => mb_substr(strtolower(trim($view)), 0, 120),
        'resource_id' => $resourceId ?? '',
        'metadata' => [
            'group_id' => $groupId,
            'action' => mb_substr($action, 0, 120),
            'payload' => audit_sanitize_payload($payload),
        ],
    ]);
}

function audit_log_client_login_attempt(PDO $pdo, string $email, bool $success, ?int $clientId = null): void
{
    audit_write($pdo, [
        'actor_type' => 'client',
        'actor_client_id' => $clientId,
        'actor_label' => mb_substr($email, 0, 190),
        'event_type' => 'auth',
        'event_name' => $success ? 'client.login.success' : 'client.login.failed',
        'resource_type' => 'clients',
        'resource_id' => $clientId !== null ? (string) $clientId : '',
        'metadata' => ['email' => mb_substr($email, 0, 190)],
    ]);
}

function audit_log_client_logout(PDO $pdo, ?int $clientId, ?string $email = null): void
{
    audit_write($pdo, [
        'actor_type' => 'client',
        'actor_client_id' => $clientId,
        'actor_label' => $email ?? '',
        'event_type' => 'auth',
        'event_name' => 'client.logout',
        'resource_type' => 'clients',
        'resource_id' => $clientId !== null ? (string) $clientId : '',
    ]);
}

function audit_collect_request_payload(string $method): array
{
    $method = strtoupper(trim($method));
    if ($method === 'POST') {
        return is_array($_POST) ? $_POST : [];
    }

    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '')));
    $rawBody = (string) file_get_contents('php://input');
    $rawBody = trim($rawBody);
    if ($rawBody === '') {
        return [];
    }

    if (str_contains($contentType, 'application/json')) {
        $decoded = json_decode($rawBody, true);
        return is_array($decoded) ? $decoded : [];
    }

    if (str_contains($contentType, 'application/x-www-form-urlencoded')) {
        $parsed = [];
        parse_str($rawBody, $parsed);
        return is_array($parsed) ? $parsed : [];
    }

    return ['raw_body' => mb_substr($rawBody, 0, 1000)];
}

function audit_log_staff_request(
    PDO $pdo,
    int $userId,
    ?int $groupId,
    string $userLabel,
    string $view,
    string $action,
    string $method,
    array $payload = []
): void {
    $normalizedView = mb_substr(strtolower(trim($view !== '' ? $view : 'unknown')), 0, 120);
    $normalizedAction = mb_substr(strtolower(trim($action !== '' ? $action : $method)), 0, 120);
    $normalizedMethod = mb_substr(strtoupper(trim($method)), 0, 10);
    $resourceId = audit_extract_resource_id($payload);

    audit_write($pdo, [
        'actor_type' => 'staff',
        'actor_user_id' => $userId,
        'actor_label' => mb_substr(trim($userLabel), 0, 190),
        'event_type' => 'request_mutation',
        'event_name' => mb_substr($normalizedView . '.' . $normalizedAction, 0, 120),
        'resource_type' => $normalizedView,
        'resource_id' => $resourceId ?? '',
        'metadata' => [
            'group_id' => $groupId,
            'method' => $normalizedMethod,
            'action' => $normalizedAction,
            'payload' => audit_sanitize_payload($payload),
        ],
    ]);
}

function audit_humanize_actor_type(string $actorType): string
{
    return [
        'staff' => 'Personal',
        'client' => 'Cliente',
        'system' => 'Sistema',
        'external' => 'Externo',
        'api' => 'Agente / API',
    ][strtolower(trim($actorType))] ?? audit_humanize_token($actorType, 'Actor');
}

function audit_humanize_resource(string $resourceType): string
{
    $normalized = strtolower(trim($resourceType));
    $aliases = [
        'client' => 'Cliente',
        'clients' => 'Cliente',
        'clientes' => 'Cliente',
        'prospect' => 'Prospecto',
        'prospects' => 'Prospecto',
        'prospectos' => 'Prospecto',
        'task' => 'Tarea',
        'tasks' => 'Tarea',
        'tareas' => 'Tarea',
        'ticket' => 'Ticket',
        'tickets' => 'Ticket',
        'tickets_view' => 'Ticket',
        'note' => 'Nota',
        'notes' => 'Nota',
        'notas' => 'Nota',
        'calendar_event' => 'Evento de calendario',
        'calendar_events' => 'Evento de calendario',
        'calendario' => 'Calendario',
        'user' => 'Usuario',
        'users' => 'Usuario',
        'usuarios' => 'Usuario',
        'api' => 'API',
        'agent' => 'Agente',
        'agent/memory' => 'Memoria del agente',
        'media' => 'Archivo',
        'configuracion_api' => 'Configuración API',
        'configuracion_agentes' => 'Agentes',
        'configuracion_auditoria' => 'Auditoría',
        'configuracion_grupos' => 'Grupos',
        'configuracion_seguridad' => 'Seguridad',
    ];

    return $aliases[$normalized] ?? audit_humanize_token($resourceType, 'Recurso');
}

function audit_humanize_token(string $value, string $fallback = ''): string
{
    $value = strtolower(trim($value));
    if ($value === '') {
        return $fallback;
    }

    $labels = [
        'auth' => 'acceso',
        'object_action' => 'acción sobre una entidad',
        'request_mutation' => 'cambio desde una pantalla',
        'api_request' => 'solicitud API',
        'memory' => 'memoria del agente',
        'read' => 'consulta',
        'write' => 'guardado',
        'update' => 'actualización',
        'delete' => 'eliminación',
        'create' => 'creación',
        'success' => 'correcto',
        'failed' => 'fallido',
        'unknown' => 'desconocido',
    ];
    if (isset($labels[$value])) {
        return $labels[$value];
    }

    $parts = preg_split('/[._\/-]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $parts = array_map(static function (string $part) use ($labels): string {
        return $labels[$part] ?? $part;
    }, $parts);
    $label = trim(implode(' ', $parts));

    return $label !== '' ? ucfirst($label) : $fallback;
}

function audit_humanize_event(string $eventName, string $eventType = '', string $resourceType = ''): string
{
    $event = strtolower(trim($eventName));
    $exact = [
        'staff.login.success' => 'Inició sesión',
        'staff.login.failed' => 'Intentó iniciar sesión sin éxito',
        'staff.logout' => 'Cerró sesión',
        'client.login.success' => 'El cliente inició sesión',
        'client.login.failed' => 'El cliente intentó iniciar sesión sin éxito',
        'client.logout' => 'El cliente cerró sesión',
        'memory.read' => 'Consultó la memoria del agente',
        'memory.write' => 'Guardó memoria del agente',
        'memory.update' => 'Actualizó memoria del agente',
        'memory.delete' => 'Eliminó memoria del agente',
    ];
    if (isset($exact[$event])) {
        return $exact[$event];
    }

    $parts = preg_split('/[.\/]+/', $event, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if ($eventType === 'api_request' && $parts !== []) {
        $method = strtolower((string) array_shift($parts));
        if (in_array('agent', $parts, true) || in_array('actions', $parts, true)) {
            return 'Ejecutó una acción agentica';
        }
        $subject = $resourceType !== '' ? audit_humanize_resource($resourceType) : audit_humanize_token(implode(' ', $parts), 'recurso');
        return match ($method) {
            'get' => 'Consultó ' . $subject,
            'post' => 'Ejecutó una operación sobre ' . $subject,
            'put', 'patch' => 'Actualizó ' . $subject,
            'delete' => 'Eliminó ' . $subject,
            default => 'Interactuó con ' . $subject,
        };
    }

    $action = strtolower((string) array_pop($parts));
    $subject = $resourceType !== ''
        ? audit_humanize_resource($resourceType)
        : audit_humanize_token(implode(' ', $parts), 'la entidad');
    $actionLabels = [
        'create' => 'Creó',
        'created' => 'Creó',
        'add' => 'Añadió',
        'update' => 'Actualizó',
        'updated' => 'Actualizó',
        'save' => 'Guardó cambios en',
        'saved' => 'Guardó cambios en',
        'delete' => 'Eliminó',
        'deleted' => 'Eliminó',
        'remove' => 'Retiró',
        'assign' => 'Asignó',
        'unassign' => 'Retiró la asignación de',
        'complete' => 'Completó',
        'close' => 'Cerró',
        'reopen' => 'Reabrió',
        'reply' => 'Respondió en',
        'convert' => 'Convirtió',
        'export' => 'Exportó',
        'toggle' => 'Cambió el estado de',
        'update_status' => 'Cambió el estado de',
        'update_followup_status' => 'Actualizó el seguimiento de',
        'add_interaction' => 'Registró una interacción en',
        'add_note' => 'Añadió una nota a',
        'interaction_to_task' => 'Convirtió una interacción en tarea de',
        'assign_staff' => 'Asignó personal a',
        'assign_tag' => 'Añadió una etiqueta a',
        'remove_tag' => 'Quitó una etiqueta de',
        'bulk_delete' => 'Eliminó en bloque en',
        'toggle_portal_login' => 'Cambió el acceso al portal de',
        'activity_quick' => 'Consultó la actividad de',
        'apply_permission_template' => 'Aplicó una plantilla de permisos a',
    ];
    if (isset($actionLabels[$action])) {
        return $actionLabels[$action] . ' ' . $subject;
    }

    return 'Realizó ' . audit_humanize_token($action, 'una acción') . ' sobre ' . $subject;
}

function audit_resource_url(string $resourceType, string $resourceId): string
{
    $id = trim($resourceId);
    if ($id === '' || preg_match('/^\d+$/', $id) !== 1) {
        return '';
    }

    return match (strtolower(trim($resourceType))) {
        'client', 'clients', 'clientes' => 'admin.php?view=clientes&modo=detalle&id=' . rawurlencode($id),
        'prospect', 'prospects', 'prospectos' => 'admin.php?view=prospectos&modo=detalle&id=' . rawurlencode($id),
        'task', 'tasks', 'tareas' => 'admin.php?view=tareas&modo=lista&reset_view=1&task_id=' . rawurlencode($id),
        'ticket', 'tickets', 'tickets_view' => 'admin.php?view=tickets_view&id=' . rawurlencode($id),
        default => '',
    };
}

function audit_resource_descriptor(string $resourceType, string $resourceId): array
{
    $label = audit_humanize_resource($resourceType);
    $id = trim($resourceId);
    return [
        'label' => $label,
        'title' => $id !== '' ? $label . ' #' . $id : $label,
        'url' => audit_resource_url($resourceType, $id),
    ];
}

function audit_agent_resource_descriptor(string $resource): array
{
    $parts = array_values(array_filter(explode('/', trim($resource, '/')), static fn (string $part): bool => $part !== ''));
    $resourceType = (string) ($parts[0] ?? $resource);
    $resourceId = (string) ($parts[1] ?? '');
    if ($resourceType === 'agent' && ($parts[1] ?? '') === 'memory') {
        return audit_resource_descriptor('agent/memory', '');
    }
    return audit_resource_descriptor($resourceType, $resourceId);
}

function audit_agent_activity_summary(array $activity): string
{
    $resource = audit_agent_resource_descriptor((string) ($activity['resource'] ?? ''));
    return audit_humanize_event(
        (string) ($activity['event_type'] ?? ''),
        'agent_activity',
        (string) ($resource['label'] ?? '')
    );
}

