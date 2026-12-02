<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) { $failures++; }
};

$guard = (string) file_get_contents($baseDir . '/actions/notifications/_guard.php');
$markAll = (string) file_get_contents($baseDir . '/actions/notifications/mark_all_read.php');
$markOne = (string) file_get_contents($baseDir . '/actions/notifications/mark_read.php');
$shell = (string) file_get_contents($baseDir . '/admin.php');
$httpGate = (string) file_get_contents($baseDir . '/actions/_http_gate.php');

$assert(str_contains($guard, 'app_csrf_validate'), 'Las mutaciones de notificaciones validan el token CSRF de sesión.');
$assert(str_contains($markAll, 'notification_require_csrf_request()'), 'Marcar todas las notificaciones reutiliza la guarda CSRF estable.');
$assert(str_contains($markOne, 'notification_require_csrf_request()'), 'Marcar una notificación reutiliza la guarda CSRF estable.');
$assert(str_contains($httpGate, "'notifications/mark_all_read.php'"), 'La puerta HTTP permite el marcado masivo con sesión autenticada.');
$assert(str_contains($httpGate, "'notifications/mark_read.php'"), 'La puerta HTTP permite el marcado individual con sesión autenticada.');
$assert(str_contains($shell, 'void markAllNotificationsRead();'), 'Abrir la campana confirma la lectura de los avisos visibles.');
$assert(str_contains($shell, '.catch(showNotificationReadError)'), 'La UI no silencia los errores al marcar avisos individuales.');
$assert(str_contains($shell, 'const toRouterViewUrl = function (url)'), 'La navegación de notificaciones normaliza vistas internas al router de fragmentos.');
$assert(str_contains($shell, 'const routerHref = toRouterViewUrl(itemOrUrl.getAttribute(\'data-notification-href\'))'), 'Las notificaciones ya renderizadas no cargan admin.php dentro del contenido HTMX.');
$assert(str_contains($shell, 'const routerHref = toRouterViewUrl(payload.href);'), 'Las notificaciones recibidas en vivo usan también el router de fragmentos.');
$assert(str_contains((string) file_get_contents($baseDir . '/views/topbar_icons.php'), '$itemRouterHref'), 'La campana renderiza desde servidor un href HTMX canónico hacia router.php.');
$assert(str_contains($shell, 'navigator.serviceWorker.ready.then(function (registration)') && str_contains($shell, 'registration.showNotification(title, notificationOptions)'), 'Los avisos en primer plano usan el Service Worker cuando está disponible.');
$assert(str_contains($shell, 'href: toAdminViewUrl(href)') && str_contains($shell, 'const showNotificationFallback = function ()'), 'El aviso nativo recibe una URL documental y el fallback conserva la navegación del shell.');
$assert(!str_contains($shell, 'markAllVisibleItemsAsRead();\n                setBadgeCount(0);\n                postJson(url, {}).catch'), 'La UI no finge que el marcado masivo se guardó antes de la respuesta.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
