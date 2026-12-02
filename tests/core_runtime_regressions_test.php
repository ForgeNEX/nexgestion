<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$env = getenv();
if (!is_array($env)) {
    $env = [];
}
$env['DB_DRIVER'] = 'sqlite';
$env['DB_PATH'] = sys_get_temp_dir() . '/nexgestion-config-precedence.sqlite';
$env['APP_ENV'] = 'testing';
$process = proc_open(
    [PHP_BINARY, '-r', 'require ' . var_export($root . '/config.php', true) . '; echo app_env("DB_DRIVER") . "|" . app_env("APP_ENV");'],
    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    $root,
    $env
);
$configOutput = '';
if (is_resource($process)) {
    $configOutput = trim((string) stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
}
$assert($configOutput === 'sqlite|testing', 'Las variables del proceso prevalecen sobre .env');

$dashboard = (string) file_get_contents($root . '/actions/dashboard/stats.php');
$assert(
    str_contains($dashboard, ':today_start_overdue')
        && str_contains($dashboard, ':today_start_today'),
    'Dashboard no reutiliza placeholders PDO con prepares nativos'
);

$helpers = (string) file_get_contents($root . '/helpers.php');
$emailDeliveryFunction = '';
if (preg_match('/function app_notification_update_email_delivery\b[\s\S]*?\n}/', $helpers, $match) === 1) {
    $emailDeliveryFunction = (string) ($match[0] ?? '');
}
$assert(
    $emailDeliveryFunction !== ''
        && str_contains($emailDeliveryFunction, 'delivered_at')
        && !str_contains($emailDeliveryFunction, 'accepted_at'),
    'La entrega email usa la columna real delivered_at'
);

$gate = (string) file_get_contents($root . '/actions/_http_gate.php');
$assert(
    str_contains($gate, "'usuarios/profile.php'")
        && str_contains($gate, "'configuracion_usuarios.ver'")
        && str_contains($gate, "'usuarios.ver'"),
    'El perfil de usuario directo tiene permisos declarados'
);

$webhookPath = $root . '/nexgestion/webhook.php';
$webhook = is_file($webhookPath) ? (string) file_get_contents($webhookPath) : '';
$assert(
    $webhook !== ''
        && str_contains($webhook, 'REQUEST_METHOD')
        && str_contains($webhook, "handleWebhook('stripe'"),
    'El webhook Stripe de nexgestion existe y conserva su contrato POST firmado'
);

$manifest = json_decode((string) file_get_contents($root . '/modules/energia/manifest.json'), true);
$invalidIcons = [];
foreach ((array) ($manifest['views'] ?? []) as $view) {
    if (strtolower(trim((string) ($view['icon'] ?? ''))) === 'chart') {
        $invalidIcons[] = (string) ($view['id'] ?? 'unknown');
    }
}
$assert($invalidIcons === [], 'Las vistas de Energia usan iconos Lucide validos');

exit($failures > 0 ? 1 : 0);
