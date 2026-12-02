<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $st = $pdo->prepare("SELECT url, secret, events_json FROM mod_gpc_webhooks WHERE id = ? AND enabled = 1 LIMIT 1");
    $st->execute([$id]);
    $hook = $st->fetch(PDO::FETCH_ASSOC);
    if (!$hook) return ['ok' => false, 'error' => 'Webhook no encontrado o desactivado.'];

    $body = json_encode([
        'event'   => 'webhook.test',
        'module'  => 'gestion_prospectos_clientes',
        'sent_at' => date('c'),
        'data'    => ['message' => 'Mensaje de prueba desde NEXGestion'],
    ], JSON_UNESCAPED_UNICODE);
    $headers = "Content-Type: application/json\r\nX-Gpc-Event: webhook.test\r\n";
    if (!empty($hook['secret'])) {
        $sig = hash_hmac('sha256', $body, (string)$hook['secret']);
        $headers .= "X-Gpc-Signature: sha256=$sig\r\n";
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => $headers, 'content' => $body, 'timeout' => 4, 'ignore_errors' => true]]);
    $resp = @file_get_contents((string)$hook['url'], false, $ctx);
    $status = 'no_response';
    if (isset($http_response_header[0]) && preg_match('~HTTP/\S+\s+(\d{3})~', (string)$http_response_header[0], $m)) $status = 'http_' . $m[1];
    elseif ($resp !== false) $status = 'sent';

    $pdo->prepare("UPDATE mod_gpc_webhooks SET last_status = ?, last_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$status, $id]);
    $_GET['tab'] = 'webhooks';
    return ['ok' => $status !== 'no_response', 'message' => 'Resultado: ' . $status];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
