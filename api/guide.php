<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
require_once __DIR__ . '/DocsAccess.php';
api_docs_bootstrap('html');

$guidePath = dirname(__DIR__) . '/docs/api/README.md';
$content = is_file($guidePath) ? (string) file_get_contents($guidePath) : '';
if ($content === '') {
    http_response_code(404);
    echo 'Guía no disponible.';
    exit;
}
?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>CRM API Guide</title>
  <style>
    body { margin: 0; background: #f7f7fb; color: #111827; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .wrap { max-width: 1100px; margin: 0 auto; padding: 24px; }
    pre { white-space: pre-wrap; line-height: 1.55; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; }
    h1 { font-family: system-ui, sans-serif; margin: 0 0 14px; font-size: 22px; }
    .meta { color: #6b7280; font: 12px system-ui, sans-serif; margin-bottom: 16px; }
  </style>
</head>
<body>
  <div class="wrap">
    <h1>Guía API para Módulos</h1>
    <div class="meta">Fuente: <code>docs/api/README.md</code></div>
    <pre><?php echo htmlspecialchars($content, ENT_QUOTES, 'UTF-8'); ?></pre>
  </div>
</body>
</html>
