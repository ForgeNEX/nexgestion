<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$projectRoot = dirname($root, 2);
if (!defined('APP_CRYPTO_KEY')) {
    define('APP_CRYPTO_KEY', str_repeat('z', 32));
}
require_once $projectRoot . '/vendor/autoload.php';
require_once $projectRoot . '/helpers.php';
require_once $root . '/lib.php';

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$GLOBALS['pdo'] = $pdo;
$_SERVER['HTTP_HOST'] = 'crm.test';
$_SERVER['REQUEST_SCHEME'] = 'https';

$sql = [
    file_get_contents($root . '/db/install.sqlite.sql'),
    'CREATE TABLE core_triggers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, event TEXT, condition_json TEXT, action TEXT, action_params_json TEXT, priority INTEGER, is_system INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT)',
    'CREATE TABLE webhook_endpoints (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, url TEXT, secret TEXT, events TEXT, is_active INTEGER, created_by INTEGER, created_at TEXT, last_triggered_at TEXT)',
    'CREATE TABLE webhook_deliveries (id INTEGER PRIMARY KEY AUTOINCREMENT, endpoint_id INTEGER, event TEXT, payload TEXT, status TEXT, response_code INTEGER, response_body TEXT, attempts INTEGER, next_retry_at TEXT, created_at TEXT)',
    'CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT, payload TEXT, attempts INTEGER DEFAULT 0, max_attempts INTEGER DEFAULT 3, available_at TEXT, reserved_at TEXT, failed_at TEXT, created_at TEXT)',
    'CREATE TABLE core_integration_secrets (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT NOT NULL, secret_key TEXT NOT NULL, secret_value_enc TEXT NOT NULL, created_by_user_id INTEGER, updated_by_user_id INTEGER, created_at TEXT, updated_at TEXT)',
    'CREATE UNIQUE INDEX uq_core_integration_secret ON core_integration_secrets(provider, secret_key)',
    'CREATE TABLE core_integration_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT, operation TEXT, endpoint TEXT, method TEXT, status_code INTEGER, is_success INTEGER, attempt INTEGER, duration_ms INTEGER, error_message TEXT, response_excerpt TEXT, request_id TEXT, created_at TEXT)',
];
foreach ($sql as $statement) {
    if (!is_string($statement) || trim($statement) === '') {
        throw new RuntimeException('SQL de integración vacío.');
    }
    $pdo->exec($statement);
}

zulip_save_settings($pdo, [
    'base_url' => 'https://zulip.example.com',
    'bot_email' => 'bot@zulip.example.com',
    'channel' => 'soporte',
    'enabled' => 1,
    'last_error' => null,
]);
app_secret_vault()->put('zulip', 'authorization', 'Basic ' . base64_encode('bot@zulip.example.com:secret'), 7);
$bridge = zulip_sync_core_bridge($pdo, zulip_get_settings($pdo), 7);
if ($bridge['endpoint_id'] <= 0 || $bridge['trigger_id'] <= 0) {
    throw new RuntimeException('El puente core no creó sus identificadores.');
}
$triggerRow = $pdo->query('SELECT event, action, action_params_json, is_active FROM core_triggers LIMIT 1')->fetch();
$endpointRow = $pdo->query('SELECT events, is_active FROM webhook_endpoints LIMIT 1')->fetch();
$endpointEvents = json_decode((string) ($endpointRow['events'] ?? ''), true);
$triggerParams = json_decode((string) ($triggerRow['action_params_json'] ?? ''), true);
if (($triggerRow['event'] ?? '') !== 'ticket.created' || ($triggerRow['action'] ?? '') !== 'fire_webhook' || ($triggerParams['event'] ?? '') !== ZULIP_TRIGGER_EVENT || (int) ($triggerRow['is_active'] ?? 0) !== 1) {
    throw new RuntimeException('El trigger core de Zulip no cumple el contrato.');
}
if (!is_array($endpointEvents) || !in_array('ticket.created', $endpointEvents, true) || !in_array(ZULIP_TRIGGER_EVENT, $endpointEvents, true) || (int) ($endpointRow['is_active'] ?? 0) !== 1) {
    throw new RuntimeException('El endpoint core de Zulip no cumple el contrato.');
}

$context = [
    'ticket_id' => 17,
    'ticket_subject' => 'Consulta de prueba',
    'ticket_client_name' => 'Cliente Demo',
    'ticket_priority' => 'high',
    'ticket_status' => 'open',
];
$first = zulip_queue_ticket_notification($pdo, $context);
$second = zulip_queue_ticket_notification($pdo, $context);
if (!$first['queued'] || $first['duplicate'] || !$second['duplicate']) {
    throw new RuntimeException('La deduplicación del ticket no cumple el contrato.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn() !== 1) {
    throw new RuntimeException('Debe existir exactamente un job para el ticket.');
}
$jobPayload = json_decode((string) $pdo->query('SELECT payload FROM jobs LIMIT 1')->fetchColumn(), true);
$assertedSecretRef = $jobPayload['data']['secret_refs']['Authorization'] ?? null;
if ($assertedSecretRef !== 'authorization') {
    throw new RuntimeException('El job no referencia el secreto del vault.');
}

fwrite(STDOUT, "OK: integración SQLite de Zulip verificada.\n");
