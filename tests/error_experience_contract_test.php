<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$assertions = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$assertions, &$failures): void {
    $assertions++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$renderer = (string) file_get_contents($root . '/src/Http/ErrorResponse.php');
$page = (string) file_get_contents($root . '/error.php');
$handler = (string) file_get_contents($root . '/error_handler.php');
$report = (string) file_get_contents($root . '/actions/errors/report.php');
$session = (string) file_get_contents($root . '/actions/security/session.php');
$runtime = (string) file_get_contents($root . '/assets/js/core-error-experience.js');
$apache = (string) file_get_contents($root . '/.htaccess');
$nginxErrors = (string) file_get_contents($root . '/docker/nginx/70-error-pages.conf');
$dockerfile = (string) file_get_contents($root . '/Dockerfile');

$assert(str_contains($renderer, 'crm_error_request_id') && str_contains($renderer, 'X-Correlation-Id'), 'El renderer mantiene request_id y correlation_id para errores API.');
$assert(str_contains($renderer, 'crm_error_validate_report_token') && str_contains($renderer, 'hash_hmac'), 'Los reportes usan una firma temporal no configurable desde el cliente.');
$assert(str_contains($page, 'Copiar diagnóstico') && str_contains($page, 'Reportar este problema'), 'La pantalla ofrece copiar diagnóstico y reportar problema.');
$assert(str_contains($page, 'data-crm-error-root="1"'), 'La pantalla HTMX declara un fragmento seguro identificable por el runtime.');
$assert(str_contains($handler, "ini_set('display_errors', '0')") && str_contains($handler, 'trace'), 'Los detalles completos se registran internamente sin mostrarse al usuario.');
$assert(str_contains($handler, "PHP_SAPI === 'cli'") && str_contains($handler, 'crm_error_fail_cli'), 'El manejador global conserva salida y código de error propios de CLI sin renderizar HTML.');
$assert(str_contains($report, "bugs@forgenex.com") && str_contains($report, 'app_rate_limit_allow') && str_contains($report, 'app_verify_same_origin_request'), 'El endpoint limita, valida origen y usa el buzón interno previsto.');
$assert(str_contains($session, 'crm_error_render') && str_contains($session, '!crm_error_wants_json'), 'La sesión caducada conserva JSON para clientes y muestra pantalla para navegador.');
$assert(str_contains($session, "\$payload['request_id']") && str_contains($session, "header('X-Correlation-Id: '"), 'Los errores JSON de sesión conservan request_id y correlation_id sin romper su payload específico.');
$assert(str_contains($session, '$sessionStateBeforeAuth') && str_contains($session, "'idle_timeout_expired'"), 'La sesión conserva la causa de expiración por inactividad antes de que auth_logout destruya su estado.');
$assert(str_contains($runtime, 'detail.shouldSwap = true') && str_contains($runtime, 'htmx:responseError'), 'El runtime HTMX intercambia errores controlados y evita dejar JSON crudo en pantalla.');
$assert(str_contains($renderer, "403 => ['title' => 'Acceso no permitido'") && str_contains($page, 'Error <?= $escape($status) ?>'), 'El contrato de aplicación tiene catálogo y pantalla visual para 403.');
$assert(str_contains($apache, 'ErrorDocument 403 error.php?code=403'), 'Apache delega los 403 nativos al manejador común sin perder el código HTTP.');
$assert(str_contains($nginxErrors, 'error_page 403 /error.php?code=403;'), 'Nginx delega los 403 nativos al manejador común sin perder el código HTTP.');
$assert(str_contains($dockerfile, 'COPY docker/nginx/70-error-pages.conf /etc/nginx/server-opts.d/70-error-pages.conf'), 'La imagen Docker instala la configuración de páginas de error.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo 'Error experience contract OK (' . $assertions . " assertions).\n";
