<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$result = gpc_dispatch_to_whatsapp($pdo, [
    'prospect_id' => 0,
    'kind'        => 'test',
    'title'       => 'Prueba de canal WhatsApp',
    'body'        => 'Mensaje de verificación enviado desde NEXGestion.',
    'severity'    => 'info',
]);
$_GET['tab'] = 'notifications';
if ($result['ok']) {
    return ['ok' => true, 'message' => 'Endpoint respondió OK (HTTP ' . ($result['http_code'] ?: '—') . ').'];
}
return ['ok' => false, 'error' => 'No se pudo entregar (' . $result['error'] . ($result['http_code'] ? ', HTTP ' . $result['http_code'] : '') . ').'];
