<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
require_once __DIR__ . '/DocsAccess.php';
api_docs_bootstrap('json');

$specPath = __DIR__ . '/external-openapi.json';
if (!is_file($specPath)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'OpenAPI no encontrado'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$payload = file_get_contents($specPath);
if ($payload === false) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'No se pudo leer OpenAPI'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$openapi = json_decode($payload, true);
if (!is_array($openapi)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'OpenAPI inválido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$inherits = trim((string) ($openapi['x-inherits'] ?? ''));
if ($inherits !== '') {
    $basePath = __DIR__ . '/' . basename($inherits);
    $base = is_file($basePath) ? json_decode((string) file_get_contents($basePath), true) : null;
    if (!is_array($base)) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'OpenAPI base inválido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    foreach ((array) ($openapi['paths'] ?? []) as $path => $operations) {
        $base['paths'][$path] = array_merge((array) ($base['paths'][$path] ?? []), (array) $operations);
    }
    $openapi = $base;
}
unset($openapi['x-inherits']);
$payload = json_encode($openapi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
if ($payload === false) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'No se pudo generar OpenAPI'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
echo $payload;
