<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$resource = (string) file_get_contents($baseDir . '/api/resources/PortalResource.php');
$mobile = (string) file_get_contents($baseDir . '/app_android_flutter/lib/features/portal/portal_ticket_detail_screen.dart');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($resource, "require_once __DIR__ . '/../../src/Tickets/ticket_message_renderer.php';"), 'La API Portal reutiliza la frontera de mensajes Tickets.');
$assert(str_contains($resource, "'message_text' => tickets_render_message_text"), 'El detalle Portal expone una representación textual segura por mensaje.');
$assert(str_contains($mobile, "message['message_text']?.toString()"), 'Flutter consume la representación textual segura cuando está disponible.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
