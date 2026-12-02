<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
require_once __DIR__ . '/DocsAccess.php';
api_docs_bootstrap('html');

require_once dirname(__DIR__) . '/helpers.php';
$scriptDir = str_replace('\\', '/', (string) dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/api/docs.php')));
$scriptDir = rtrim($scriptDir, '/');
if ($scriptDir === '') {
    $scriptDir = '/api';
}
$openapiUrl = $scriptDir . '/openapi.php';
?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>CRM API Docs</title>
  <style>
    body { margin: 0; font-family: system-ui, sans-serif; background: #f7f7fb; }
    header { padding: 12px 18px; border-bottom: 1px solid #e5e7eb; background: #fff; }
    h1 { margin: 0; font-size: 18px; }
    .meta { font-size: 12px; color: #6b7280; margin-top: 4px; }
    #redoc-container { min-height: calc(100vh - 60px); }
  </style>
</head>
<body>
  <header>
    <h1>CRM API v1</h1>
    <div class="meta">OpenAPI: <code><?php echo s($openapiUrl); ?></code></div>
  </header>
  <div id="redoc-container"></div>
  <script src="<?php echo s(app_path('assets/vendor/redoc/redoc.standalone.js?v=1')); ?>"></script>
  <script>
    Redoc.init('<?php echo s($openapiUrl); ?>', {
      expandResponses: '200,201',
      hideDownloadButton: false
    }, document.getElementById('redoc-container'));
  </script>
</body>
</html>
