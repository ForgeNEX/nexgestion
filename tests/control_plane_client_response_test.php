<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Marketplace/ControlPlaneClient.php';

use App\Marketplace\ControlPlaneClient;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$client = new ControlPlaneClient('https://panel.example.test', 'crm-test', 'secret');
$decodeResponse = new ReflectionMethod(ControlPlaneClient::class, 'decodeResponse');
$result = $decodeResponse->invoke(
    $client,
    '<!doctype html><title>500 Internal Server Error</title><p>traceback /opt/control-plane</p>',
    ['HTTP/1.1 500 INTERNAL SERVER ERROR'],
    'El Panel no respondió a la adquisición del módulo.',
);

$error = (string) ($result['error'] ?? '');
$assert(($result['ok'] ?? true) === false, 'Una respuesta HTML debe fallar.');
$assert(str_contains($error, 'HTTP/1.1 500 INTERNAL SERVER ERROR'), 'La respuesta conserva el estado HTTP para diagnóstico.');
$assert(!str_contains(strtolower($error), '<!doctype'), 'La respuesta no expone HTML interno del Panel.');
$assert(!str_contains(strtolower($error), 'traceback'), 'La respuesta no expone diagnósticos internos del Panel.');

fwrite(STDOUT, "OK control plane client response\n");
