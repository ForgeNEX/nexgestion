<?php
/**
 * Utilidades internas del módulo externo Zulip Notifications.
 *
 * El módulo no guarda la API key en zulip_settings. El secreto se conserva en
 * el SecretVault del core bajo zulip.authorization y solo se resuelve dentro
 * del job de integración.
 */

if (!defined('ZULIP_MODULE_SLUG')) {
    define('ZULIP_MODULE_SLUG', 'zulip');
}

if (!defined('ZULIP_TRIGGER_EVENT')) {
    define('ZULIP_TRIGGER_EVENT', 'zulip.ticket.created');
}

if (!defined('ZULIP_ENDPOINT_NAME')) {
    define('ZULIP_ENDPOINT_NAME', 'Zulip · Ticket creado');
}

if (!defined('ZULIP_TRIGGER_NAME')) {
    define('ZULIP_TRIGGER_NAME', 'Zulip: notificar ticket creado');
}

/** @return array<string, scalar|null> */
function zulip_default_settings(): array
{
    return [
        'id' => 1,
        'base_url' => '',
        'bot_email' => '',
        'channel' => '',
        'enabled' => 0,
        'webhook_endpoint_id' => 0,
        'trigger_id' => 0,
        'last_queued_at' => null,
        'last_error' => null,
        'created_at' => null,
        'updated_at' => null,
    ];
}

/** @return array<string, scalar|null> */
function zulip_get_settings(PDO $pdo): array
{
    $settings = zulip_default_settings();
    try {
        $row = $pdo->query('SELECT * FROM zulip_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            $settings = array_merge($settings, $row);
        }
    } catch (Throwable) {
        // El panel puede renderizarse antes de aplicar la migración del módulo.
    }
    return $settings;
}

function zulip_table_exists(PDO $pdo, string $table): bool
{
    if (preg_match('/^[a-z0-9_]+$/', $table) !== 1) {
        return false;
    }

    try {
        $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
        return true;
    } catch (Throwable) {
        return false;
    }
}

/** @return array{ok:bool,error:?string,tables:array<int,string>} */
function zulip_core_bridge_status(PDO $pdo): array
{
    $required = [
        'core_triggers',
        'webhook_endpoints',
        'webhook_deliveries',
        'jobs',
        'core_integration_secrets',
        'core_integration_logs',
    ];
    $missing = [];
    foreach ($required as $table) {
        if (!zulip_table_exists($pdo, $table)) {
            $missing[] = $table;
        }
    }

    return [
        'ok' => $missing === [],
        'error' => $missing === [] ? null : 'Faltan migraciones del core: ' . implode(', ', $missing) . '.',
        'tables' => $missing,
    ];
}

/**
 * Normaliza una URL de instalación Zulip, no la URL completa de la API.
 * HTTP solo se permite en hosts locales para evitar credenciales en claro.
 */
function zulip_normalize_base_url(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        throw new InvalidArgumentException('La URL de Zulip es obligatoria.');
    }
    if (!preg_match('#^https?://#i', $raw)) {
        $raw = 'https://' . $raw;
    }

    $parts = parse_url($raw);
    if (!is_array($parts)) {
        throw new InvalidArgumentException('La URL de Zulip no es válida.');
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower(trim((string) ($parts['host'] ?? '')));
    $port = isset($parts['port']) ? (int) $parts['port'] : 0;
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        throw new InvalidArgumentException('Usa una URL http(s) válida para la instalación de Zulip.');
    }
    if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        throw new InvalidArgumentException('La URL de Zulip debe usar HTTPS.');
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        throw new InvalidArgumentException('La URL no debe incluir usuario, contraseña, query ni fragmento.');
    }
    if ($port < 0 || $port > 65535) {
        throw new InvalidArgumentException('El puerto de Zulip no es válido.');
    }

    $path = rtrim((string) ($parts['path'] ?? ''), '/');
    $path = (string) preg_replace('#/api/v1(?:/messages)?$#i', '', $path);
    $path = $path === '/' ? '' : rtrim($path, '/');
    $hostForUrl = str_contains($host, ':') && !str_starts_with($host, '[') ? '[' . $host . ']' : $host;
    $portSuffix = $port > 0 ? ':' . $port : '';

    return $scheme . '://' . $hostForUrl . $portSuffix . $path;
}

function zulip_api_url(string $baseUrl, string $resource): string
{
    return rtrim($baseUrl, '/') . '/api/v1/' . ltrim($resource, '/');
}

function zulip_get_authorization(PDO $pdo): ?string
{
    try {
        if (!function_exists('app_secret_vault')) {
            return null;
        }
        $value = app_secret_vault()->get(ZULIP_MODULE_SLUG, 'authorization');
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    } catch (Throwable) {
        return null;
    }
}

function zulip_save_settings(PDO $pdo, array $settings): void
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $sql = <<<'SQL'
INSERT INTO zulip_settings
    (id, base_url, bot_email, channel, enabled, webhook_endpoint_id, trigger_id, last_queued_at, last_error, created_at, updated_at)
VALUES
    (1, :base_url, :bot_email, :channel, :enabled, :webhook_endpoint_id, :trigger_id, :last_queued_at, :last_error, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
ON CONFLICT(id) DO UPDATE SET
    base_url = excluded.base_url,
    bot_email = excluded.bot_email,
    channel = excluded.channel,
    enabled = excluded.enabled,
    webhook_endpoint_id = excluded.webhook_endpoint_id,
    trigger_id = excluded.trigger_id,
    last_queued_at = excluded.last_queued_at,
    last_error = excluded.last_error,
    updated_at = CURRENT_TIMESTAMP
SQL;
    } else {
        $sql = <<<'SQL'
INSERT INTO zulip_settings
    (id, base_url, bot_email, channel, enabled, webhook_endpoint_id, trigger_id, last_queued_at, last_error, created_at, updated_at)
VALUES
    (1, :base_url, :bot_email, :channel, :enabled, :webhook_endpoint_id, :trigger_id, :last_queued_at, :last_error, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
ON DUPLICATE KEY UPDATE
    base_url = VALUES(base_url),
    bot_email = VALUES(bot_email),
    channel = VALUES(channel),
    enabled = VALUES(enabled),
    webhook_endpoint_id = VALUES(webhook_endpoint_id),
    trigger_id = VALUES(trigger_id),
    last_queued_at = VALUES(last_queued_at),
    last_error = VALUES(last_error),
    updated_at = CURRENT_TIMESTAMP
SQL;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':base_url' => (string) ($settings['base_url'] ?? ''),
        ':bot_email' => (string) ($settings['bot_email'] ?? ''),
        ':channel' => (string) ($settings['channel'] ?? ''),
        ':enabled' => (int) ($settings['enabled'] ?? 0) === 1 ? 1 : 0,
        ':webhook_endpoint_id' => max(0, (int) ($settings['webhook_endpoint_id'] ?? 0)) ?: null,
        ':trigger_id' => max(0, (int) ($settings['trigger_id'] ?? 0)) ?: null,
        ':last_queued_at' => $settings['last_queued_at'] ?? null,
        ':last_error' => $settings['last_error'] ?? null,
    ]);
}

/** @return array{endpoint_id:int,trigger_id:int} */
function zulip_sync_core_bridge(PDO $pdo, array $settings, int $actorUserId): array
{
    $status = zulip_core_bridge_status($pdo);
    if (!$status['ok']) {
        throw new RuntimeException((string) $status['error']);
    }
    if ($actorUserId <= 0) {
        throw new RuntimeException('Usuario de configuración inválido.');
    }

    $callbackUrl = app_absolute_url(app_public_url('zulip/ticket-created'), $pdo);
    $active = (int) ($settings['enabled'] ?? 0) === 1 ? 1 : 0;
    $endpointId = max(0, (int) ($settings['webhook_endpoint_id'] ?? 0));
    $endpoint = null;
    if ($endpointId > 0) {
        $stmt = $pdo->prepare('SELECT id, name, secret FROM webhook_endpoints WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $endpointId]);
        $candidate = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($candidate) && (string) ($candidate['name'] ?? '') === ZULIP_ENDPOINT_NAME) {
            $endpoint = $candidate;
        }
    }
    if (!is_array($endpoint)) {
        $stmt = $pdo->prepare('SELECT id, name, secret FROM webhook_endpoints WHERE name = :name ORDER BY id DESC LIMIT 1');
        $stmt->execute([':name' => ZULIP_ENDPOINT_NAME]);
        $endpoint = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $endpointSecret = is_array($endpoint) ? trim((string) ($endpoint['secret'] ?? '')) : '';
    if ($endpointSecret === '') {
        $endpointSecret = bin2hex(random_bytes(32));
    }
    $events = json_encode(['ticket.created', ZULIP_TRIGGER_EVENT], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (is_array($endpoint) && (int) ($endpoint['id'] ?? 0) > 0) {
        $endpointId = (int) $endpoint['id'];
        $stmt = $pdo->prepare('UPDATE webhook_endpoints SET name = :name, url = :url, secret = :secret, events = :events, is_active = :is_active WHERE id = :id');
        $stmt->execute([
            ':name' => ZULIP_ENDPOINT_NAME,
            ':url' => $callbackUrl,
            ':secret' => $endpointSecret,
            ':events' => $events,
            ':is_active' => $active,
            ':id' => $endpointId,
        ]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO webhook_endpoints (name, url, secret, events, is_active, created_by) VALUES (:name, :url, :secret, :events, :is_active, :created_by)');
        $stmt->execute([
            ':name' => ZULIP_ENDPOINT_NAME,
            ':url' => $callbackUrl,
            ':secret' => $endpointSecret,
            ':events' => $events,
            ':is_active' => $active,
            ':created_by' => $actorUserId,
        ]);
        $endpointId = (int) $pdo->lastInsertId();
    }

    $triggerId = max(0, (int) ($settings['trigger_id'] ?? 0));
    $trigger = null;
    if ($triggerId > 0) {
        $stmt = $pdo->prepare('SELECT id, name FROM core_triggers WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $triggerId]);
        $candidate = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($candidate) && (string) ($candidate['name'] ?? '') === ZULIP_TRIGGER_NAME) {
            $trigger = $candidate;
        }
    }
    if (!is_array($trigger)) {
        $stmt = $pdo->prepare('SELECT id, name FROM core_triggers WHERE name = :name ORDER BY id DESC LIMIT 1');
        $stmt->execute([':name' => ZULIP_TRIGGER_NAME]);
        $trigger = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $actionParams = json_encode(['event' => ZULIP_TRIGGER_EVENT], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (is_array($trigger) && (int) ($trigger['id'] ?? 0) > 0) {
        $triggerId = (int) $trigger['id'];
        $stmt = $pdo->prepare('UPDATE core_triggers SET name = :name, event = :event, condition_json = NULL, action = :action, action_params_json = :params, priority = :priority, is_system = 0, is_active = :is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([
            ':name' => ZULIP_TRIGGER_NAME,
            ':event' => 'ticket.created',
            ':action' => 'fire_webhook',
            ':params' => $actionParams,
            ':priority' => 25,
            ':is_active' => $active,
            ':id' => $triggerId,
        ]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active) VALUES (:name, :event, NULL, :action, :params, :priority, 0, :is_active)');
        $stmt->execute([
            ':name' => ZULIP_TRIGGER_NAME,
            ':event' => 'ticket.created',
            ':action' => 'fire_webhook',
            ':params' => $actionParams,
            ':priority' => 25,
            ':is_active' => $active,
        ]);
        $triggerId = (int) $pdo->lastInsertId();
    }

    return ['endpoint_id' => $endpointId, 'trigger_id' => $triggerId];
}

function zulip_escape_markdown(string $value): string
{
    return str_replace(
        ['\\', '`', '*', '_', '[', ']'],
        ['\\\\', '\\`', '\\*', '\\_', '\\[', '\\]'],
        trim($value)
    );
}

/** @return array{ticket_id:int,message:string} */
function zulip_build_ticket_notification(array $context, ?PDO $pdo = null): array
{
    $ticket = is_array($context['ticket'] ?? null) ? $context['ticket'] : [];
    $ticketId = max(0, (int) ($context['ticket_id'] ?? $ticket['id'] ?? 0));
    if ($ticketId <= 0) {
        throw new InvalidArgumentException('El evento no contiene un ticket válido.');
    }

    $subject = trim((string) ($context['ticket_subject'] ?? $ticket['subject'] ?? ''));
    $client = trim((string) ($context['ticket_client_name'] ?? $ticket['client_name'] ?? $ticket['guest_name'] ?? $context['guest_name'] ?? ''));
    $priority = strtolower(trim((string) ($context['ticket_priority'] ?? $context['priority'] ?? $ticket['priority'] ?? 'normal')));
    $status = strtolower(trim((string) ($context['ticket_status'] ?? $ticket['status'] ?? 'open')));
    $priorityLabels = [
        'low' => 'Baja',
        'normal' => 'Normal',
        'high' => 'Alta',
        'urgent' => 'Urgente',
    ];
    $statusLabels = [
        'open' => 'Abierto',
        'pending' => 'Pendiente',
        'answered' => 'Respondido',
        'closed' => 'Cerrado',
        'resolved' => 'Resuelto',
    ];
    $subject = $subject !== '' ? $subject : 'Sin asunto';
    $client = $client !== '' ? $client : 'Sin identificar';
    $priority = $priorityLabels[$priority] ?? ucfirst($priority !== '' ? $priority : 'Normal');
    $status = $statusLabels[$status] ?? ucfirst($status !== '' ? $status : 'Abierto');
    $ticketUrl = $pdo instanceof PDO
        ? app_absolute_url('router.php?view=tickets_view&id=' . rawurlencode((string) $ticketId), $pdo)
        : 'router.php?view=tickets_view&id=' . rawurlencode((string) $ticketId);

    $message = implode("\n", [
        '**Nuevo ticket #' . $ticketId . '**',
        '**Asunto:** ' . zulip_escape_markdown($subject),
        '**Cliente:** ' . zulip_escape_markdown($client),
        '**Prioridad:** ' . zulip_escape_markdown($priority),
        '**Estado:** ' . zulip_escape_markdown($status),
        '[Ver ticket en CRM](' . $ticketUrl . ')',
    ]);

    return ['ticket_id' => $ticketId, 'message' => $message];
}

/** @return array<string, mixed> */
function zulip_context_from_webhook(array $payload): array
{
    $event = strtolower(trim((string) ($payload['event'] ?? '')));
    $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
    if ($event === ZULIP_TRIGGER_EVENT) {
        return is_array($data['context'] ?? null) ? $data['context'] : [];
    }
    if ($event !== 'ticket.created') {
        return [];
    }

    $ticket = is_array($data['ticket'] ?? null) ? $data['ticket'] : [];
    return [
        'ticket_id' => (int) ($ticket['id'] ?? 0),
        'ticket' => $ticket,
        'ticket_subject' => (string) ($ticket['subject'] ?? ''),
        'ticket_client_name' => (string) ($ticket['client_name'] ?? $ticket['guest_name'] ?? ''),
        'ticket_priority' => (string) ($ticket['priority'] ?? 'normal'),
        'ticket_status' => (string) ($ticket['status'] ?? 'open'),
    ];
}

/** @return array{queued:bool,duplicate:bool,job_id:int,ticket_id:int} */
function zulip_queue_ticket_notification(PDO $pdo, array $context): array
{
    $settings = zulip_get_settings($pdo);
    if ((int) ($settings['enabled'] ?? 0) !== 1) {
        throw new RuntimeException('Las notificaciones de Zulip están desactivadas.');
    }
    $authorization = zulip_get_authorization($pdo);
    if ($authorization === null) {
        throw new RuntimeException('La API key de Zulip no está configurada.');
    }
    $baseUrl = trim((string) ($settings['base_url'] ?? ''));
    $channel = trim((string) ($settings['channel'] ?? ''));
    if ($baseUrl === '' || $channel === '') {
        throw new RuntimeException('La configuración de Zulip está incompleta.');
    }

    $notification = zulip_build_ticket_notification($context, $pdo);
    $ticketId = $notification['ticket_id'];
    $requestId = 'zulip_ticket_' . $ticketId;
    $startedTransaction = false;
    try {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $insertSql = $driver === 'sqlite'
            ? 'INSERT OR IGNORE INTO zulip_ticket_notifications (ticket_id, request_id, status) VALUES (:ticket_id, :request_id, :status)'
            : 'INSERT IGNORE INTO zulip_ticket_notifications (ticket_id, request_id, status) VALUES (:ticket_id, :request_id, :status)';
        $stmt = $pdo->prepare($insertSql);
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':request_id' => $requestId,
            ':status' => 'queued',
        ]);
        if ($stmt->rowCount() === 0) {
            if ($startedTransaction) {
                $pdo->commit();
            }
            $existing = $pdo->prepare('SELECT job_id FROM zulip_ticket_notifications WHERE ticket_id = :ticket_id LIMIT 1');
            $existing->execute([':ticket_id' => $ticketId]);
            return [
                'queued' => false,
                'duplicate' => true,
                'job_id' => (int) ($existing->fetchColumn() ?: 0),
                'ticket_id' => $ticketId,
            ];
        }

        $jobId = app_integrations()->dispatchExternalCall(
            ZULIP_MODULE_SLUG,
            'ticket.created',
            zulip_api_url($baseUrl, 'messages'),
            [
                'method' => 'POST',
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'type' => 'stream',
                    'to' => $channel,
                    'topic' => 'CRM · Tickets',
                    'content' => $notification['message'],
                ],
                'secret_refs' => [
                    'Authorization' => 'authorization',
                ],
                'timeout_sec' => 10,
                'connect_timeout_sec' => 5,
                'retries' => 2,
                'verify_ssl' => true,
                'request_id' => $requestId,
            ],
            'default'
        );
        if ($jobId <= 0) {
            throw new RuntimeException('No se pudo encolar el envío a Zulip.');
        }

        $pdo->prepare('UPDATE zulip_ticket_notifications SET job_id = :job_id, updated_at = CURRENT_TIMESTAMP WHERE ticket_id = :ticket_id')->execute([
            ':job_id' => $jobId,
            ':ticket_id' => $ticketId,
        ]);
        zulip_save_settings($pdo, array_merge($settings, [
            'last_queued_at' => date('Y-m-d H:i:s'),
            'last_error' => null,
        ]));
        if ($startedTransaction) {
            $pdo->commit();
        }

        return ['queued' => true, 'duplicate' => false, 'job_id' => $jobId, 'ticket_id' => $ticketId];
    } catch (Throwable $exception) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function zulip_set_last_error(PDO $pdo, string $message): void
{
    try {
        $settings = zulip_get_settings($pdo);
        zulip_save_settings($pdo, array_merge($settings, [
            'last_error' => mb_substr(trim($message), 0, 1000, 'UTF-8'),
        ]));
    } catch (Throwable) {
        // No se puede convertir un fallo de notificación en un fallo de ticket.
    }
}
