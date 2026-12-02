<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$service = (string) file_get_contents($root . '/src/Cache/RuntimeCacheMaintenanceService.php');
$action = (string) file_get_contents($root . '/actions/configuracion_seguridad/clear_runtime_cache.php');
$router = (string) file_get_contents($root . '/router.php');
$view = (string) file_get_contents($root . '/views/configuracion_seguridad.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($service, 'app_cache()->clear()'), 'La purga reutiliza la caché PSR-16 del tenant.');
$assert(str_contains($service, 'SchemaMetadataCache::invalidate()'), 'La purga invalida metadatos de esquema.');
$assert(str_contains($service, "function_exists('apcu_clear_cache')") && str_contains($service, "function_exists('opcache_reset')"), 'La purga cubre APCu y OPCache cuando están disponibles.');
$assert(!str_contains($service, 'storage/media') && !str_contains($service, 'session_destroy'), 'La purga no toca medios ni sesiones web.');
$assert(str_contains($action, 'app_verify_same_origin_request()') && str_contains($action, 'app_csrf_validate'), 'La acción exige origen válido y CSRF.');
$assert(str_contains($action, "'configuracion_seguridad.ver'") && str_contains($action, '$cacheIsAdmin'), 'La acción exige permiso de Seguridad y grupo administrador.');
$assert(str_contains($action, 'audit_log_staff_action') && str_contains($action, 'app_log()->notice'), 'La acción queda auditada y registrada.');
$assert(str_contains($router, "'clear_runtime_cache'") && str_contains($router, 'clear_runtime_cache.php'), 'El router despacha la acción de purga protegida.');
$assert(str_contains($view, 'data-security-runtime-cache-open="1"') && str_contains($view, 'security-runtime-cache-modal'), 'Seguridad ofrece CTA y modal CorePines de confirmación.');
$assert(str_contains($view, 'hx-target="#config-seccion"') && str_contains($view, 'confirm_runtime_cache_clear'), 'La acción conserva Config SPA y confirmación explícita.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
