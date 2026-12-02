<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$url    = trim((string)gpc_post('url', ''));
$secret = trim((string)gpc_post('secret', '')) ?: null;
$events = (array)($_POST['events'] ?? []);
if (!filter_var($url, FILTER_VALIDATE_URL)) return ['ok' => false, 'error' => 'URL inválida.'];
$valid = array_keys(gpc_webhook_events_catalog());
$events = array_values(array_intersect($events, $valid));
if (!$events) return ['ok' => false, 'error' => 'Selecciona al menos un evento.'];
try {
    $pdo->prepare('INSERT INTO mod_gpc_webhooks (url, events_json, secret) VALUES (?,?,?)')
        ->execute([$url, json_encode($events, JSON_UNESCAPED_UNICODE), $secret]);
    $_GET['tab'] = 'webhooks';
    return ['ok' => true, 'message' => 'Webhook registrado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()];
}
