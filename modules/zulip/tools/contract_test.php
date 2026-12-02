<?php
declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true);
$assert(is_array($manifest), 'manifest.json debe ser JSON válido.');
$assert(($manifest['slug'] ?? '') === 'zulip', 'El slug del manifiesto debe ser zulip.');
$assert(($manifest['public_endpoints'][0]['file'] ?? '') === 'public/webhook.php', 'El endpoint público debe usar public/webhook.php.');
$assert(in_array('POST', (array) ($manifest['public_endpoints'][0]['methods'] ?? []), true), 'El endpoint público debe aceptar POST.');

foreach ([
    'lib.php',
    'actions/_guard.php',
    'actions/save_settings.php',
    'actions/test_connection.php',
    'views/panel.php',
    'public/webhook.php',
    'db/install.sqlite.sql',
    'db/install.mysql.sql',
    'db/uninstall.sqlite.sql',
    'db/uninstall.mysql.sql',
] as $relative) {
    $assert(is_file($moduleRoot . '/' . $relative), 'Falta el archivo requerido: ' . $relative);
}

$lib = (string) file_get_contents($moduleRoot . '/lib.php');
$endpoint = (string) file_get_contents($moduleRoot . '/public/webhook.php');
$assert(str_contains($lib, "app_integrations()->dispatchExternalCall"), 'El envío debe usar IntegrationDispatcher.');
$assert(str_contains($lib, "'secret_refs' =>"), 'La llamada encolada debe resolver el secreto desde SecretVault.');
$assert(str_contains($endpoint, 'hash_hmac'), 'El endpoint debe verificar HMAC.');
$assert(str_contains($endpoint, 'hash_equals'), 'El endpoint debe comparar la firma de forma constante.');
$assert(!str_contains($endpoint, "modules/zulip/public/webhook.php"), 'El endpoint no debe fijar una URL física pública.');

require_once $moduleRoot . '/lib.php';
$assert(zulip_normalize_base_url('https://zulip.example.com/api/v1/') === 'https://zulip.example.com', 'La URL base debe eliminar el sufijo de API.');
$assert(zulip_normalize_base_url('http://localhost:9999') === 'http://localhost:9999', 'HTTP local debe estar permitido para desarrollo.');
try {
    zulip_normalize_base_url('http://zulip.example.com');
    $assert(false, 'HTTP remoto debe ser rechazado.');
} catch (InvalidArgumentException) {
    $assert(true, 'HTTP remoto rechazado.');
}
$notification = zulip_build_ticket_notification([
    'ticket_id' => 42,
    'ticket_subject' => 'Asunto *sensible*',
    'ticket_client_name' => 'Cliente [Demo]',
    'ticket_priority' => 'high',
    'ticket_status' => 'open',
]);
$assert($notification['ticket_id'] === 42, 'El resumen debe conservar el ticket_id.');
$assert(str_contains($notification['message'], 'Nuevo ticket #42'), 'El resumen debe incluir el número.');
$assert(!str_contains($notification['message'], 'ticket_message'), 'El resumen no debe incluir el mensaje del ticket.');

if ($failures !== []) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "OK: contrato de Zulip verificado.\n");
