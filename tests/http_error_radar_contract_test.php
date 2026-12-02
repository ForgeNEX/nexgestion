<?php
declare(strict_types=1);

require_once __DIR__ . '/smoke/http_error_radar.php';

$assertions = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$assertions, &$failures): void {
    $assertions++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(radar_normalize_base_url('https://CRM.example.test/app/') === 'https://crm.example.test/app', 'Normaliza base URL, host y barra final.');
$assert(radar_resolve_url('https://crm.example.test/app/login.php', '../assets/app.css') === 'https://crm.example.test/app/../assets/app.css', 'Resuelve assets relativos sin salir de la base de origen.');
$assert(radar_resolve_url('https://crm.example.test/app/login.php', '/assets/app.css') === 'https://crm.example.test/assets/app.css', 'Resuelve assets absolutos del mismo origen.');
$assert(radar_is_same_origin('https://crm.example.test/app', 'https://crm.example.test/assets/app.css'), 'Reconoce mismo origen.');
$assert(!radar_is_same_origin('https://crm.example.test/app', 'https://cdn.example.test/app.css'), 'No sigue assets de otro origen.');

$assets = radar_extract_asset_urls(
    '<link rel="stylesheet" href="/assets/app.css"><script src="js/app.js"></script><img srcset="/a.png 1x, https://cdn.example.test/b.png 2x"><a href="/ignore">x</a><img src="data:image/png;base64,x">',
    'https://crm.example.test/app/page.php'
);
$assert($assets === [
    'https://crm.example.test/a.png',
    'https://crm.example.test/app/js/app.js',
    'https://crm.example.test/assets/app.css',
], 'Extrae solo assets locales desde etiquetas de recursos.');

$validJson = [
    'headers' => ['content-type' => 'application/json; charset=utf-8', 'x-request-id' => 'req-1', 'x-correlation-id' => 'radar-1'],
    'body' => '{"ok":true,"request_id":"req-1"}',
];
$assert(radar_json_contract_issues($validJson, false, 'radar-1') === [], 'Acepta contrato JSON con IDs de trazabilidad.');
$invalidError = [
    'headers' => ['content-type' => 'text/html'],
    'body' => '{}',
];
$issues = radar_json_contract_issues($invalidError, true, 'radar-1');
$assert(in_array('Content-Type no es JSON', $issues, true) && in_array('payload de error sin ok=false y mensaje controlado', $issues, true), 'Detecta JSON/error sin contrato.');

$htmlTextId = [
    'headers' => ['content-type' => 'text/html; charset=utf-8'],
    'body' => '<p>ID de solicitud: radar-404</p>',
];
$assert(radar_html_error_contract_issues($htmlTextId) === [], 'Acepta ID visible como texto con dos puntos.');

$htmlSemanticId = [
    'headers' => ['content-type' => 'text/html; charset=utf-8'],
    'body' => '<dl><dt>ID de solicitud</dt><dd id="request-id">radar-500</dd></dl>',
];
$assert(radar_html_error_contract_issues($htmlSemanticId) === [], 'Acepta ID visible en markup semántico dt/dd.');

$htmlHeaderId = [
    'headers' => ['content-type' => 'text/html; charset=utf-8', 'X-Request-Id' => 'radar-header'],
    'body' => '<p>Error controlado</p>',
];
$assert(radar_html_error_contract_issues($htmlHeaderId) === [], 'Acepta ID transportado en X-Request-Id.');

$htmlWithoutId = [
    'headers' => ['content-type' => 'text/html; charset=utf-8', 'x-request-id' => '   '],
    'body' => '<p>ID de solicitud:</p>',
];
$assert(in_array('página de error sin ID de solicitud visible', radar_html_error_contract_issues($htmlWithoutId), true), 'Rechaza error HTML sin valor de ID real.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo 'http_error_radar_contract_test: OK (' . $assertions . " assertions).\n";
